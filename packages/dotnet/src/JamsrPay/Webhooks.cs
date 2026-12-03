using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace JamsrPay;

public sealed record ParsedWebhookSignature(long Timestamp, IReadOnlyList<byte[]> Signatures);

public static class JamsrPayWebhooks
{
    public const int DefaultToleranceSeconds = 300;

    private static readonly HashSet<string> ValidEventTypes = new(StringComparer.Ordinal)
    {
        "invoice.created",
        "invoice.payment_detected",
        "invoice.confirmation_started",
        "invoice.paid",
        "invoice.expired"
    };

    public static ParsedWebhookSignature ParseSignatureHeader(string? headerValue)
    {
        var trimmed = headerValue?.Trim() ?? string.Empty;
        if (trimmed.Length == 0)
        {
            throw new JamsrPayWebhookException("Missing Webhook-Signature header.", JamsrPayWebhookException.SignatureMissing);
        }

        long? timestamp = null;
        var signatures = new List<byte[]>();

        foreach (var part in trimmed.Split(','))
        {
            var eq = part.IndexOf('=');
            if (eq <= 0)
            {
                continue;
            }
            var k = part[..eq].Trim();
            var v = part[(eq + 1)..].Trim();
            if (k == "t" && v.Length > 0 && v.All(char.IsAsciiDigit) && long.TryParse(v, out var ts))
            {
                timestamp = ts;
            }
            else if (k == "v1" && v.Length == 64 && v.All(char.IsAsciiHexDigit))
            {
                signatures.Add(Convert.FromHexString(v));
            }
        }

        if (!timestamp.HasValue || signatures.Count == 0)
        {
            throw new JamsrPayWebhookException(
                "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.",
                JamsrPayWebhookException.SignatureInvalidFormat);
        }

        return new ParsedWebhookSignature(timestamp.Value, signatures);
    }

    public static string SignPayload(string rawBody, string secret, long? timestamp = null) =>
        SignPayload(Encoding.UTF8.GetBytes(rawBody), secret, timestamp);

    public static string SignPayload(ReadOnlySpan<byte> rawBody, string secret, long? timestamp = null)
    {
        if (string.IsNullOrEmpty(secret))
        {
            throw new JamsrPayConfigException("Webhook secret cannot be empty.");
        }
        var ts = timestamp ?? DateTimeOffset.UtcNow.ToUnixTimeSeconds();
        var digest = ComputeHmac(ts, rawBody, secret);
        return $"t={ts},v1={Convert.ToHexStringLower(digest)}";
    }

    public static ParsedWebhookSignature VerifySignature(
        string rawBody,
        string? signatureHeader,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null) =>
        VerifySignature(Encoding.UTF8.GetBytes(rawBody), signatureHeader, secret, toleranceSeconds, nowTimestamp);

    public static ParsedWebhookSignature VerifySignature(
        string rawBody,
        IReadOnlyDictionary<string, string> headers,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null) =>
        VerifySignature(Encoding.UTF8.GetBytes(rawBody), ExtractHeader(headers), secret, toleranceSeconds, nowTimestamp);

    public static ParsedWebhookSignature VerifySignature(
        ReadOnlySpan<byte> rawBody,
        string? signatureHeader,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null)
    {
        if (string.IsNullOrEmpty(secret))
        {
            throw new JamsrPayConfigException("Webhook secret cannot be empty.");
        }
        if (toleranceSeconds < 0)
        {
            throw new JamsrPayConfigException("toleranceSeconds cannot be negative.");
        }

        var parsed = ParseSignatureHeader(signatureHeader);

        if (toleranceSeconds > 0)
        {
            var now = nowTimestamp ?? DateTimeOffset.UtcNow.ToUnixTimeSeconds();
            if (Math.Abs(now - parsed.Timestamp) > toleranceSeconds)
            {
                throw new JamsrPayWebhookException(
                    $"Webhook timestamp {parsed.Timestamp} exceeds {toleranceSeconds}s tolerance window (now={now}).",
                    JamsrPayWebhookException.TimestampExpired);
            }
        }

        var expected = ComputeHmac(parsed.Timestamp, rawBody, secret);
        foreach (var candidate in parsed.Signatures)
        {
            if (CryptographicOperations.FixedTimeEquals(expected, candidate))
            {
                return parsed;
            }
        }

        throw new JamsrPayWebhookException(
            "Webhook signature verification failed for all provided v1 signatures.",
            JamsrPayWebhookException.SignatureMismatch);
    }

    public static WebhookEvent ConstructEvent(
        string rawBody,
        string? signatureHeader,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null) =>
        ConstructEvent(Encoding.UTF8.GetBytes(rawBody), signatureHeader, secret, toleranceSeconds, nowTimestamp);

    public static WebhookEvent ConstructEvent(
        string rawBody,
        IReadOnlyDictionary<string, string> headers,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null) =>
        ConstructEvent(Encoding.UTF8.GetBytes(rawBody), ExtractHeader(headers), secret, toleranceSeconds, nowTimestamp);

    public static WebhookEvent ConstructEvent(
        ReadOnlySpan<byte> rawBody,
        string? signatureHeader,
        string secret,
        int toleranceSeconds = DefaultToleranceSeconds,
        long? nowTimestamp = null)
    {
        VerifySignature(rawBody, signatureHeader, secret, toleranceSeconds, nowTimestamp);

        WebhookEvent? ev;
        try
        {
            ev = JsonSerializer.Deserialize<WebhookEvent>(rawBody, HttpTransport.JsonOptions);
        }
        catch (JsonException ex)
        {
            throw new JamsrPayWebhookException($"Webhook body is not valid JSON: {ex.Message}", JamsrPayWebhookException.InvalidPayload);
        }

        if (ev is null || !ValidEventTypes.Contains(ev.Type) || ev.Data.ValueKind != JsonValueKind.Object)
        {
            throw new JamsrPayWebhookException(
                "Webhook JSON payload does not match `{ type, data }` event contract.",
                JamsrPayWebhookException.InvalidPayload);
        }

        return ev;
    }

    private static string? ExtractHeader(IReadOnlyDictionary<string, string> headers)
    {
        foreach (var kv in headers)
        {
            if (string.Equals(kv.Key, "webhook-signature", StringComparison.OrdinalIgnoreCase))
            {
                return kv.Value;
            }
        }
        return null;
    }

    private static byte[] ComputeHmac(long timestamp, ReadOnlySpan<byte> rawBody, string secret)
    {
        var prefix = Encoding.UTF8.GetBytes($"{timestamp}.");
        var payload = new byte[prefix.Length + rawBody.Length];
        prefix.CopyTo(payload, 0);
        rawBody.CopyTo(payload.AsSpan(prefix.Length));
        return HMACSHA256.HashData(Encoding.UTF8.GetBytes(secret), payload);
    }
}
