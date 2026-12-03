namespace JamsrPay;

public enum JamsrPayEnvironment
{
    Production,
    Sandbox
}

public sealed class JamsrPayClientOptions
{
    public string? ApiKey { get; set; }
    public JamsrPayEnvironment? Environment { get; set; }
    public string? BaseUrl { get; set; }
    public TimeSpan Timeout { get; set; } = TimeSpan.FromSeconds(30);
    public int MaxRetries { get; set; } = 2;
    public bool AutoIdempotency { get; set; } = true;
    public IDictionary<string, string>? DefaultHeaders { get; set; }
    public string? UserAgent { get; set; }
    public HttpMessageHandler? HttpMessageHandler { get; set; }
}

public sealed class RequestOptions
{
    public string? IdempotencyKey { get; set; }
    public TimeSpan? Timeout { get; set; }
    public IDictionary<string, string>? Headers { get; set; }
}

internal sealed class ResolvedClientConfig
{
    public required string? ApiKey { get; init; }
    public required JamsrPayEnvironment Environment { get; init; }
    public required string BaseUrl { get; init; }
    public required TimeSpan Timeout { get; init; }
    public required int MaxRetries { get; init; }
    public required bool AutoIdempotency { get; init; }
    public required IReadOnlyDictionary<string, string> DefaultHeaders { get; init; }
    public required string UserAgent { get; init; }
}

public static class JamsrPayConstants
{
    public const string ProductionBaseUrl = "https://api.jamsrpay.cloud";
    public const string SandboxBaseUrl = "https://api-sandbox.jamsrpay.cloud";
    public const string LiveApiKeyPrefix = "apisec_live_";
    public const string TestApiKeyPrefix = "apisec_test_";
    public const string SdkVersion = "0.1.0";

    public static JamsrPayEnvironment? InferEnvironmentFromApiKey(string? apiKey)
    {
        if (string.IsNullOrEmpty(apiKey))
        {
            return null;
        }
        if (apiKey.StartsWith(LiveApiKeyPrefix, StringComparison.Ordinal))
        {
            return JamsrPayEnvironment.Production;
        }
        if (apiKey.StartsWith(TestApiKeyPrefix, StringComparison.Ordinal))
        {
            return JamsrPayEnvironment.Sandbox;
        }
        return null;
    }

    internal static ResolvedClientConfig Resolve(JamsrPayClientOptions options)
    {
        string? cleanedKey = null;
        if (options.ApiKey is not null)
        {
            var trimmed = options.ApiKey.Trim();
            if (options.ApiKey.Length > 0 && trimmed.Length == 0)
            {
                throw new JamsrPayConfigException("ApiKey cannot be whitespace.");
            }
            if (trimmed.Length > 0)
            {
                cleanedKey = trimmed;
            }
        }

        string? customBaseUrl = null;
        if (options.BaseUrl is not null)
        {
            customBaseUrl = options.BaseUrl.Trim().TrimEnd('/');
            if (customBaseUrl.Length == 0)
            {
                throw new JamsrPayConfigException("BaseUrl cannot be empty or whitespace.");
            }
        }

        var inferred = InferEnvironmentFromApiKey(cleanedKey);
        if (inferred.HasValue && options.Environment.HasValue && inferred.Value != options.Environment.Value && customBaseUrl is null)
        {
            throw new JamsrPayConfigException(
                $"API key prefix implies {inferred.Value}, which conflicts with explicit {options.Environment.Value}.");
        }

        if (cleanedKey is not null && !inferred.HasValue && !options.Environment.HasValue && customBaseUrl is null)
        {
            throw new JamsrPayConfigException(
                "Unrecognized ApiKey prefix. Expected apisec_live_* or apisec_test_*, or specify Environment/BaseUrl.");
        }

        if (options.Timeout <= TimeSpan.Zero)
        {
            throw new JamsrPayConfigException("Timeout must be positive.");
        }
        if (options.MaxRetries < 0)
        {
            throw new JamsrPayConfigException("MaxRetries cannot be negative.");
        }

        var env = options.Environment ?? inferred ?? JamsrPayEnvironment.Production;
        var baseUrl = customBaseUrl ?? (env == JamsrPayEnvironment.Sandbox ? SandboxBaseUrl : ProductionBaseUrl);
        var defaultHeaders = options.DefaultHeaders is not null
            ? new Dictionary<string, string>(options.DefaultHeaders, StringComparer.OrdinalIgnoreCase)
            : new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);

        return new ResolvedClientConfig
        {
            ApiKey = cleanedKey,
            Environment = env,
            BaseUrl = baseUrl,
            Timeout = options.Timeout,
            MaxRetries = options.MaxRetries,
            AutoIdempotency = options.AutoIdempotency,
            DefaultHeaders = defaultHeaders,
            UserAgent = string.IsNullOrWhiteSpace(options.UserAgent) ? $"jamsrpay-dotnet/{SdkVersion}" : options.UserAgent!,
        };
    }
}
