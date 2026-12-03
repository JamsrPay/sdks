package com.jamsrpay.internal;

import com.jamsrpay.ClientConfig;
import com.jamsrpay.RequestOptions;
import com.jamsrpay.errors.ApiException;
import com.jamsrpay.errors.ConfigException;
import com.jamsrpay.errors.NetworkException;
import java.io.IOException;
import java.io.InputStream;
import java.net.URI;
import java.net.URLEncoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.net.http.HttpTimeoutException;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.ThreadLocalRandom;

public final class HttpTransport {
    private static final int MAX_IDEMPOTENCY_KEY_LEN = 256;
    private static final long MAX_RETRY_DELAY_MS = 30_000L;

    private final ClientConfig config;
    private final HttpClient client;

    public HttpTransport(ClientConfig config) {
        this.config = config;
        this.client = config.httpClient != null
                ? config.httpClient
                : HttpClient.newBuilder().connectTimeout(Duration.ofSeconds(10)).build();
    }

    public static String requirePathParam(String value, String name) {
        String trimmed = value == null ? "" : value.trim();
        if (trimmed.isEmpty()) {
            throw new ConfigException(name + " is required and cannot be empty.");
        }
        return URLEncoder.encode(trimmed, StandardCharsets.UTF_8).replace("+", "%20");
    }

    public Map<String, Object> requestJson(
            String method,
            String path,
            Map<String, Object> body,
            boolean requiresAuth,
            boolean supportsIdempotency,
            RequestOptions options
    ) {
        HttpResponse<String> resp = execute(
                method,
                path,
                body,
                "application/json",
                requiresAuth,
                supportsIdempotency,
                options,
                HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8),
                true
        );

        String raw = resp.body();
        if (raw == null || raw.isBlank()) {
            return Map.of();
        }
        try {
            return Json.parseObject(raw);
        } catch (Exception e) {
            throw new NetworkException("Failed decoding JSON from " + method + " " + path + ": " + e.getMessage(), false, e);
        }
    }

    public HttpResponse<InputStream> requestStream(String path, RequestOptions options) {
        return execute(
                "GET",
                path,
                null,
                "text/event-stream",
                false,
                false,
                options,
                HttpResponse.BodyHandlers.ofInputStream(),
                false
        );
    }

    private <T> HttpResponse<T> execute(
            String method,
            String path,
            Map<String, Object> body,
            String accept,
            boolean requiresAuth,
            boolean supportsIdempotency,
            RequestOptions options,
            HttpResponse.BodyHandler<T> handler,
            boolean applyTimeout
    ) {
        if (requiresAuth && config.apiKey == null) {
            throw new ConfigException("An API key is required for " + method + " " + path + ".");
        }

        Duration timeout = options != null && options.timeout() != null ? options.timeout() : config.timeout;
        if (timeout.isZero() || timeout.isNegative()) {
            throw new ConfigException("timeout must be positive");
        }

        String idemKey = null;
        if (options != null && options.idempotencyKey() != null) {
            String explicit = options.idempotencyKey();
            if (explicit.isEmpty() || explicit.length() > MAX_IDEMPOTENCY_KEY_LEN) {
                throw new ConfigException("idempotencyKey must be between 1 and " + MAX_IDEMPOTENCY_KEY_LEN + " characters");
            }
            idemKey = explicit;
        } else if (supportsIdempotency && config.autoIdempotency) {
            idemKey = UUID.randomUUID().toString();
        }

        boolean canRetry = "GET".equals(method) || idemKey != null;
        int maxAttempts = canRetry ? (1 + config.maxRetries) : 1;

        String normalizedPath = path.startsWith("/") ? path : "/" + path;
        URI uri = URI.create(config.baseUrl + normalizedPath);
        String serializedBody = body != null ? Json.stringify(body) : null;

        for (int attempt = 0; attempt < maxAttempts; attempt++) {
            HttpRequest.Builder reqBuilder = HttpRequest.newBuilder(uri)
                    .header("Accept", accept)
                    .header("User-Agent", config.userAgent);

            if (applyTimeout) {
                reqBuilder.timeout(timeout);
            }
            for (Map.Entry<String, String> e : config.defaultHeaders.entrySet()) {
                reqBuilder.header(e.getKey(), e.getValue());
            }
            if (config.apiKey != null) {
                reqBuilder.header("x-api-key", config.apiKey);
            }
            if (idemKey != null) {
                reqBuilder.header("Idempotency-Key", idemKey);
            }
            if (options != null) {
                for (Map.Entry<String, String> e : options.headers().entrySet()) {
                    reqBuilder.header(e.getKey(), e.getValue());
                }
            }
            if (serializedBody != null) {
                reqBuilder.header("Content-Type", "application/json");
                reqBuilder.method(method, HttpRequest.BodyPublishers.ofString(serializedBody, StandardCharsets.UTF_8));
            } else {
                reqBuilder.method(method, HttpRequest.BodyPublishers.noBody());
            }

            try {
                HttpResponse<T> resp = client.send(reqBuilder.build(), handler);
                int status = resp.statusCode();
                if (status >= 200 && status < 300) {
                    return resp;
                }

                String errBody = readErrorBody(resp.body());
                ApiException apiErr = ApiException.fromResponse(status, resp.headers().map(), errBody);
                if (canRetry && attempt + 1 < maxAttempts && ApiException.isRetryableStatus(status)) {
                    sleepQuietly(computeRetryDelayMs(attempt, apiErr.getRetryAfterSeconds()));
                    continue;
                }
                throw apiErr;
            } catch (InterruptedException e) {
                Thread.currentThread().interrupt();
                throw new NetworkException("Request interrupted (" + method + " " + path + ")", false, e);
            } catch (IOException e) {
                boolean isTimeout = e instanceof HttpTimeoutException;
                NetworkException netErr = new NetworkException("Network request failed (" + method + " " + path + "): " + e.getMessage(), isTimeout, e);
                if (canRetry && attempt + 1 < maxAttempts) {
                    sleepQuietly(computeRetryDelayMs(attempt, null));
                    continue;
                }
                throw netErr;
            }
        }

        throw new NetworkException("Request failed after " + maxAttempts + " attempt(s).", false);
    }

    private static String readErrorBody(Object body) {
        if (body == null) return "";
        if (body instanceof String s) return s;
        if (body instanceof InputStream in) {
            try (in) {
                return new String(in.readAllBytes(), StandardCharsets.UTF_8);
            } catch (IOException ignored) {
                return "";
            }
        }
        return String.valueOf(body);
    }

    private static long computeRetryDelayMs(int attempt, Integer retryAfterSeconds) {
        if (retryAfterSeconds != null && retryAfterSeconds >= 0) {
            return Math.min(retryAfterSeconds * 1000L, MAX_RETRY_DELAY_MS);
        }
        long exp = Math.min(250L << Math.min(attempt, 10), MAX_RETRY_DELAY_MS);
        long jitter = ThreadLocalRandom.current().nextLong(100);
        return Math.min(exp + jitter, MAX_RETRY_DELAY_MS);
    }

    private static void sleepQuietly(long ms) {
        if (ms <= 0) return;
        try {
            Thread.sleep(ms);
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
            throw new NetworkException("Retry wait interrupted", false, e);
        }
    }
}
