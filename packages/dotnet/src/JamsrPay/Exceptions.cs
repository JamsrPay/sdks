using System.Globalization;
using System.Net.Http.Headers;
using System.Text.Json;

namespace JamsrPay;

public class JamsrPayException : Exception
{
    public string ErrorCode { get; }

    public JamsrPayException(string message, string errorCode = "JAMSRPAY_ERROR", Exception? innerException = null)
        : base(message, innerException)
    {
        ErrorCode = errorCode;
    }
}

public sealed class JamsrPayConfigException : JamsrPayException
{
    public JamsrPayConfigException(string message, string errorCode = "CONFIG_ERROR")
        : base(message, errorCode)
    {
    }
}

public sealed class JamsrPayNetworkException : JamsrPayException
{
    public bool IsTimeout { get; }

    public JamsrPayNetworkException(string message, bool isTimeout = false, Exception? innerException = null)
        : base(message, isTimeout ? "REQUEST_TIMEOUT" : "NETWORK_ERROR", innerException)
    {
        IsTimeout = isTimeout;
    }
}

public sealed class JamsrPayWebhookException : JamsrPayException
{
    public const string SignatureMissing = "WEBHOOK_SIGNATURE_MISSING";
    public const string SignatureInvalidFormat = "WEBHOOK_SIGNATURE_INVALID_FORMAT";
    public const string TimestampExpired = "WEBHOOK_TIMESTAMP_EXPIRED";
    public const string SignatureMismatch = "WEBHOOK_SIGNATURE_MISMATCH";
    public const string InvalidPayload = "WEBHOOK_INVALID_PAYLOAD";

    public JamsrPayWebhookException(string message, string errorCode)
        : base(message, errorCode)
    {
    }
}

public sealed class JamsrPayApiException : JamsrPayException
{
    public int HttpStatus { get; }
    public string? Title { get; }
    public string? Detail { get; }
    public string? Type { get; }
    public string? Field { get; }
    public string? RequestId { get; }
    public bool Retryable { get; }
    public int? RetryAfterSeconds { get; }
    public string? RawBody { get; }

    public JamsrPayApiException(
        string message,
        int httpStatus,
        string errorCode,
        string? title = null,
        string? detail = null,
        string? type = null,
        string? field = null,
        string? requestId = null,
        bool? retryable = null,
        int? retryAfterSeconds = null,
        string? rawBody = null)
        : base(message, errorCode)
    {
        HttpStatus = httpStatus;
        Title = title;
        Detail = detail;
        Type = type;
        Field = field;
        RequestId = requestId;
        Retryable = retryable ?? IsRetryableStatus(httpStatus);
        RetryAfterSeconds = retryAfterSeconds;
        RawBody = rawBody;
    }

    public static bool IsRetryableStatus(int status) => status == 409 || status == 429 || status >= 500;

    public static int? ParseRetryAfterSeconds(string? header)
    {
        if (string.IsNullOrWhiteSpace(header))
        {
            return null;
        }
        var trimmed = header.Trim();
        if (int.TryParse(trimmed, NumberStyles.None, CultureInfo.InvariantCulture, out var secs))
        {
            return secs;
        }
        if (DateTimeOffset.TryParse(trimmed, CultureInfo.InvariantCulture, DateTimeStyles.AssumeUniversal, out var dt))
        {
            var delta = (int)Math.Ceiling((dt - DateTimeOffset.UtcNow).TotalSeconds);
            return Math.Max(0, delta);
        }
        return null;
    }

    public static JamsrPayApiException FromResponse(int httpStatus, HttpResponseHeaders headers, string rawBody)
    {
        var dict = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
        foreach (var h in headers)
        {
            dict[h.Key] = string.Join(",", h.Value);
        }
        return FromResponse(httpStatus, dict, rawBody);
    }

    public static JamsrPayApiException FromResponse(
        int httpStatus,
        IReadOnlyDictionary<string, string> headers,
        string rawBody)
    {
        var headerReqId = NonEmpty(GetHeaderCI(headers, "x-request-id"));
        var retryAfter = ParseRetryAfterSeconds(GetHeaderCI(headers, "retry-after"));

        if (!string.IsNullOrWhiteSpace(rawBody))
        {
            try
            {
                using var doc = JsonDocument.Parse(rawBody);
                if (doc.RootElement.ValueKind == JsonValueKind.Object)
                {
                    var root = doc.RootElement;
                    var status = root.TryGetProperty("status", out var statusEl) && statusEl.TryGetInt32(out var s)
                        ? s
                        : httpStatus;
                    var code = GetStr(root, "code") ?? $"HTTP_{status}";
                    var title = GetStr(root, "title");
                    var detail = GetStr(root, "detail");
                    var bodyMsg = GetStr(root, "message");
                    var typeUri = GetStr(root, "type");
                    var field = GetStr(root, "field");
                    var requestId = GetStr(root, "request_id") ?? headerReqId;
                    var msg = detail ?? bodyMsg ?? title ?? $"JamsrPay API error ({status})";

                    return new JamsrPayApiException(
                        msg, status, code, title, detail, typeUri, field, requestId,
                        IsRetryableStatus(status), retryAfter, rawBody);
                }
            }
            catch (JsonException)
            {
                // Fall back to plain text response body.
            }
        }

        var text = NonEmpty(rawBody);
        return new JamsrPayApiException(
            text ?? $"JamsrPay API error ({httpStatus})",
            httpStatus,
            $"HTTP_{httpStatus}",
            requestId: headerReqId,
            retryable: IsRetryableStatus(httpStatus),
            retryAfterSeconds: retryAfter,
            rawBody: string.IsNullOrEmpty(rawBody) ? null : rawBody);
    }

    private static string? GetHeaderCI(IReadOnlyDictionary<string, string> headers, string name)
    {
        foreach (var kv in headers)
        {
            if (string.Equals(kv.Key, name, StringComparison.OrdinalIgnoreCase))
            {
                return kv.Value;
            }
        }
        return null;
    }

    private static string? GetStr(JsonElement obj, string prop)
    {
        if (!obj.TryGetProperty(prop, out var el) || el.ValueKind != JsonValueKind.String)
        {
            return null;
        }
        return NonEmpty(el.GetString());
    }

    private static string? NonEmpty(string? s) => string.IsNullOrWhiteSpace(s) ? null : s;
}
