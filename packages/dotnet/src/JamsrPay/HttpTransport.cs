using System.Net.Http.Headers;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace JamsrPay;

internal sealed class HttpTransport : IDisposable
{
    private const int MaxIdempotencyKeyLen = 256;
    private static readonly TimeSpan MaxRetryDelay = TimeSpan.FromSeconds(30);
    private readonly HttpClient _http;
    private readonly ResolvedClientConfig _config;
    private readonly bool _ownsClient;

    internal static readonly JsonSerializerOptions JsonOptions = new(JsonSerializerDefaults.Web);

    public HttpTransport(ResolvedClientConfig config, HttpMessageHandler? customHandler = null)
    {
        _config = config;
        _ownsClient = customHandler is null;
        _http = customHandler is not null
            ? new HttpClient(customHandler, disposeHandler: false)
            : new HttpClient();
    }

    public static string RequirePathParam(string value, string name)
    {
        var trimmed = value?.Trim() ?? string.Empty;
        if (trimmed.Length == 0)
        {
            throw new JamsrPayConfigException($"{name} is required and cannot be empty.");
        }
        return Uri.EscapeDataString(trimmed);
    }

    public async Task<T> RequestJsonAsync<T>(
        HttpMethod method,
        string path,
        object? body,
        bool requiresAuth,
        bool supportsIdempotency,
        RequestOptions? options,
        CancellationToken cancellationToken)
    {
        using var resp = await ExecuteAsync(
            method, path, body, "application/json", requiresAuth, supportsIdempotency, options,
            HttpCompletionOption.ResponseContentRead, cancellationToken).ConfigureAwait(false);

        var raw = await resp.Content.ReadAsStringAsync(cancellationToken).ConfigureAwait(false);
        if (string.IsNullOrWhiteSpace(raw))
        {
            return default!;
        }

        try
        {
            return JsonSerializer.Deserialize<T>(raw, JsonOptions)
                ?? throw new JamsrPayNetworkException($"Received null JSON payload from {method} {path}.");
        }
        catch (JsonException ex)
        {
            throw new JamsrPayNetworkException($"Failed decoding JSON from {method} {path}: {ex.Message}", innerException: ex);
        }
    }

    public Task<HttpResponseMessage> RequestStreamAsync(
        string path,
        RequestOptions? options,
        CancellationToken cancellationToken)
    {
        return ExecuteAsync(
            HttpMethod.Get, path, null, "text/event-stream", false, false, options,
            HttpCompletionOption.ResponseHeadersRead, cancellationToken);
    }

    private async Task<HttpResponseMessage> ExecuteAsync(
        HttpMethod method,
        string path,
        object? body,
        string accept,
        bool requiresAuth,
        bool supportsIdempotency,
        RequestOptions? options,
        HttpCompletionOption completionOption,
        CancellationToken cancellationToken)
    {
        if (requiresAuth && string.IsNullOrEmpty(_config.ApiKey))
        {
            throw new JamsrPayConfigException($"An API key is required for {method} {path}.");
        }

        var timeout = options?.Timeout ?? _config.Timeout;
        if (timeout <= TimeSpan.Zero)
        {
            throw new JamsrPayConfigException("Timeout must be positive.");
        }

        string? idemKey = null;
        if (options?.IdempotencyKey is not null)
        {
            if (options.IdempotencyKey.Length == 0 || options.IdempotencyKey.Length > MaxIdempotencyKeyLen)
            {
                throw new JamsrPayConfigException($"IdempotencyKey must be between 1 and {MaxIdempotencyKeyLen} characters.");
            }
            idemKey = options.IdempotencyKey;
        }
        else if (supportsIdempotency && _config.AutoIdempotency)
        {
            idemKey = Guid.NewGuid().ToString();
        }

        var canRetry = method == HttpMethod.Get || idemKey is not null;
        var maxAttempts = canRetry ? (1 + _config.MaxRetries) : 1;
        var normalizedPath = path.StartsWith('/') ? path : "/" + path;
        var url = _config.BaseUrl + normalizedPath;
        var serializedBody = body is not null ? JsonSerializer.Serialize(body, JsonOptions) : null;

        for (var attempt = 0; attempt < maxAttempts; attempt++)
        {
            cancellationToken.ThrowIfCancellationRequested();

            using var req = new HttpRequestMessage(method, url);
            foreach (var kv in _config.DefaultHeaders)
            {
                req.Headers.TryAddWithoutValidation(kv.Key, kv.Value);
            }
            req.Headers.Accept.Clear();
            req.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue(accept));
            req.Headers.TryAddWithoutValidation("User-Agent", _config.UserAgent);
            if (!string.IsNullOrEmpty(_config.ApiKey))
            {
                req.Headers.TryAddWithoutValidation("x-api-key", _config.ApiKey);
            }
            if (idemKey is not null)
            {
                req.Headers.TryAddWithoutValidation("Idempotency-Key", idemKey);
            }
            if (options?.Headers is not null)
            {
                foreach (var kv in options.Headers)
                {
                    req.Headers.Remove(kv.Key);
                    req.Headers.TryAddWithoutValidation(kv.Key, kv.Value);
                }
            }
            if (serializedBody is not null)
            {
                req.Content = new StringContent(serializedBody, Encoding.UTF8, "application/json");
            }

            using var timeoutCts = completionOption == HttpCompletionOption.ResponseContentRead
                ? CancellationTokenSource.CreateLinkedTokenSource(cancellationToken)
                : null;
            timeoutCts?.CancelAfter(timeout);
            var effectiveToken = timeoutCts?.Token ?? cancellationToken;

            HttpResponseMessage resp;
            try
            {
                resp = await _http.SendAsync(req, completionOption, effectiveToken).ConfigureAwait(false);
            }
            catch (OperationCanceledException ex) when (!cancellationToken.IsCancellationRequested)
            {
                var timeoutErr = new JamsrPayNetworkException($"Request timed out after {timeout.TotalMilliseconds}ms ({method} {path}).", isTimeout: true, innerException: ex);
                if (canRetry && attempt + 1 < maxAttempts)
                {
                    await Task.Delay(ComputeRetryDelay(attempt, null), cancellationToken).ConfigureAwait(false);
                    continue;
                }
                throw timeoutErr;
            }
            catch (HttpRequestException ex)
            {
                var netErr = new JamsrPayNetworkException($"Network request failed ({method} {path}): {ex.Message}", isTimeout: false, innerException: ex);
                if (canRetry && attempt + 1 < maxAttempts)
                {
                    await Task.Delay(ComputeRetryDelay(attempt, null), cancellationToken).ConfigureAwait(false);
                    continue;
                }
                throw netErr;
            }

            if (resp.IsSuccessStatusCode)
            {
                return resp;
            }

            var status = (int)resp.StatusCode;
            var errBody = await resp.Content.ReadAsStringAsync(cancellationToken).ConfigureAwait(false);
            var apiErr = JamsrPayApiException.FromResponse(status, resp.Headers, errBody);
            resp.Dispose();

            if (canRetry && attempt + 1 < maxAttempts && JamsrPayApiException.IsRetryableStatus(status))
            {
                await Task.Delay(ComputeRetryDelay(attempt, apiErr.RetryAfterSeconds), cancellationToken).ConfigureAwait(false);
                continue;
            }
            throw apiErr;
        }

        throw new JamsrPayNetworkException($"Request failed after {maxAttempts} attempt(s).");
    }

    private static TimeSpan ComputeRetryDelay(int attempt, int? retryAfterSeconds)
    {
        if (retryAfterSeconds.HasValue && retryAfterSeconds.Value >= 0)
        {
            var explicitDelay = TimeSpan.FromSeconds(retryAfterSeconds.Value);
            return explicitDelay > MaxRetryDelay ? MaxRetryDelay : explicitDelay;
        }
        var ms = Math.Min(250 * Math.Pow(2, attempt), MaxRetryDelay.TotalMilliseconds);
        var jitter = RandomNumberGenerator.GetInt32(0, 100);
        return TimeSpan.FromMilliseconds(Math.Min(ms + jitter, MaxRetryDelay.TotalMilliseconds));
    }

    public void Dispose()
    {
        if (_ownsClient)
        {
            _http.Dispose();
        }
    }
}
