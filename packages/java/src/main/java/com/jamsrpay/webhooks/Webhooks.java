package com.jamsrpay.webhooks;

import com.jamsrpay.errors.ConfigException;
import com.jamsrpay.errors.WebhookException;
import com.jamsrpay.internal.Json;
import com.jamsrpay.model.WebhookEvent;
import java.nio.charset.StandardCharsets;
import java.security.InvalidKeyException;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.ArrayList;
import java.util.HexFormat;
import java.util.List;
import java.util.Map;
import java.util.Set;
import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

public final class Webhooks {
    public static final int DEFAULT_TOLERANCE_SECONDS = 300;
    private static final HexFormat HEX = HexFormat.of();
    private static final Set<String> VALID_EVENT_TYPES = Set.of(
            "invoice.created",
            "invoice.payment_detected",
            "invoice.confirmation_started",
            "invoice.paid",
            "invoice.expired"
    );

    public record ParsedSignature(long timestamp, List<byte[]> signatures) {}

    public String signPayload(byte[] rawBody, String secret, long timestamp) {
        return sign(rawBody, secret, timestamp);
    }

    public ParsedSignature verifySignature(
            byte[] rawBody,
            String signatureHeader,
            String secret,
            int toleranceSeconds,
            Long nowTimestamp
    ) {
        return verify(rawBody, signatureHeader, secret, toleranceSeconds, nowTimestamp);
    }

    public WebhookEvent constructEvent(
            byte[] rawBody,
            Map<String, String> headers,
            String secret
    ) {
        return construct(rawBody, headers, secret, DEFAULT_TOLERANCE_SECONDS, null);
    }

    public WebhookEvent constructEvent(
            byte[] rawBody,
            String signatureHeader,
            String secret,
            int toleranceSeconds,
            Long nowTimestamp
    ) {
        return construct(rawBody, signatureHeader, secret, toleranceSeconds, nowTimestamp);
    }

    public static ParsedSignature parseSignatureHeader(String headerValue) {
        String trimmed = headerValue == null ? "" : headerValue.trim();
        if (trimmed.isEmpty()) {
            throw new WebhookException("Missing Webhook-Signature header.", WebhookException.SIGNATURE_MISSING);
        }

        Long timestamp = null;
        List<byte[]> signatures = new ArrayList<>();

        for (String part : trimmed.split(",")) {
            int eq = part.indexOf('=');
            if (eq <= 0) continue;
            String k = part.substring(0, eq).trim();
            String v = part.substring(eq + 1).trim();
            if ("t".equals(k) && !v.isEmpty() && v.chars().allMatch(Character::isDigit)) {
                timestamp = Long.parseLong(v);
            } else if ("v1".equals(k) && v.length() == 64 && v.matches("^[0-9a-fA-F]{64}$")) {
                signatures.add(HEX.parseHex(v));
            }
        }

        if (timestamp == null || signatures.isEmpty()) {
            throw new WebhookException(
                    "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.",
                    WebhookException.SIGNATURE_INVALID_FORMAT
            );
        }

        return new ParsedSignature(timestamp, List.copyOf(signatures));
    }

    public static String sign(byte[] rawBody, String secret, long timestamp) {
        if (secret == null || secret.isEmpty()) {
            throw new ConfigException("Webhook secret cannot be empty.");
        }
        byte[] digest = computeHmac(timestamp, rawBody, secret);
        return "t=" + timestamp + ",v1=" + HEX.formatHex(digest);
    }

    public static ParsedSignature verify(
            byte[] rawBody,
            String signatureHeader,
            String secret,
            int toleranceSeconds,
            Long nowTimestamp
    ) {
        if (secret == null || secret.isEmpty()) {
            throw new ConfigException("Webhook secret cannot be empty.");
        }
        if (toleranceSeconds < 0) {
            throw new ConfigException("toleranceSeconds cannot be negative.");
        }

        ParsedSignature parsed = parseSignatureHeader(signatureHeader);

        if (toleranceSeconds > 0) {
            long now = nowTimestamp != null ? nowTimestamp : (System.currentTimeMillis() / 1000L);
            if (Math.abs(now - parsed.timestamp()) > toleranceSeconds) {
                throw new WebhookException(
                        "Webhook timestamp " + parsed.timestamp() + " exceeds " + toleranceSeconds + "s tolerance.",
                        WebhookException.TIMESTAMP_EXPIRED
                );
            }
        }

        byte[] expected = computeHmac(parsed.timestamp(), rawBody, secret);
        for (byte[] candidate : parsed.signatures()) {
            if (MessageDigest.isEqual(expected, candidate)) {
                return parsed;
            }
        }

        throw new WebhookException(
                "Webhook signature verification failed for all provided v1 signatures.",
                WebhookException.SIGNATURE_MISMATCH
        );
    }

    public static WebhookEvent construct(
            byte[] rawBody,
            Map<String, String> headers,
            String secret,
            int toleranceSeconds,
            Long nowTimestamp
    ) {
        return construct(rawBody, extractHeader(headers), secret, toleranceSeconds, nowTimestamp);
    }

    @SuppressWarnings("unchecked")
    public static WebhookEvent construct(
            byte[] rawBody,
            String signatureHeader,
            String secret,
            int toleranceSeconds,
            Long nowTimestamp
    ) {
        verify(rawBody, signatureHeader, secret, toleranceSeconds, nowTimestamp);

        Map<String, Object> obj;
        try {
            obj = Json.parseObject(new String(rawBody, StandardCharsets.UTF_8));
        } catch (Exception e) {
            throw new WebhookException("Webhook body is not valid JSON: " + e.getMessage(), WebhookException.INVALID_PAYLOAD);
        }

        Object typeObj = obj.get("type");
        Object dataObj = obj.get("data");
        if (!(typeObj instanceof String typeStr) || !VALID_EVENT_TYPES.contains(typeStr) || !(dataObj instanceof Map<?, ?>)) {
            throw new WebhookException(
                    "Webhook JSON payload does not match `{ type, data }` event contract.",
                    WebhookException.INVALID_PAYLOAD
            );
        }

        return new WebhookEvent(typeStr, (Map<String, Object>) dataObj);
    }

    private static String extractHeader(Map<String, String> headers) {
        if (headers == null) return "";
        for (Map.Entry<String, String> e : headers.entrySet()) {
            if (e.getKey() != null && e.getKey().equalsIgnoreCase("webhook-signature")) {
                return e.getValue() == null ? "" : e.getValue();
            }
        }
        return "";
    }

    private static byte[] computeHmac(long timestamp, byte[] rawBody, String secret) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            mac.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            mac.update((timestamp + ".").getBytes(StandardCharsets.UTF_8));
            mac.update(rawBody);
            return mac.doFinal();
        } catch (NoSuchAlgorithmException | InvalidKeyException e) {
            throw new IllegalStateException("HMAC-SHA256 failure", e);
        }
    }
}
