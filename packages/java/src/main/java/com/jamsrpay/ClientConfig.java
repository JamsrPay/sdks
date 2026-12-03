package com.jamsrpay;

import com.jamsrpay.errors.ConfigException;
import java.net.http.HttpClient;
import java.time.Duration;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.Map;

public final class ClientConfig {
    public static final String LIVE_API_KEY_PREFIX = "apisec_live_";
    public static final String TEST_API_KEY_PREFIX = "apisec_test_";
    public static final Duration DEFAULT_TIMEOUT = Duration.ofSeconds(30);
    public static final int DEFAULT_MAX_RETRIES = 2;
    public static final String SDK_VERSION = "0.1.0";

    public final String apiKey;
    public final Environment environment;
    public final String baseUrl;
    public final Duration timeout;
    public final int maxRetries;
    public final boolean autoIdempotency;
    public final Map<String, String> defaultHeaders;
    public final String userAgent;
    public final HttpClient httpClient;

    private ClientConfig(
            String apiKey,
            Environment environment,
            String baseUrl,
            Duration timeout,
            int maxRetries,
            boolean autoIdempotency,
            Map<String, String> defaultHeaders,
            String userAgent,
            HttpClient httpClient
    ) {
        this.apiKey = apiKey;
        this.environment = environment;
        this.baseUrl = baseUrl;
        this.timeout = timeout;
        this.maxRetries = maxRetries;
        this.autoIdempotency = autoIdempotency;
        this.defaultHeaders = defaultHeaders;
        this.userAgent = userAgent;
        this.httpClient = httpClient;
    }

    public static Environment inferEnvironmentFromApiKey(String apiKey) {
        if (apiKey == null) return null;
        if (apiKey.startsWith(LIVE_API_KEY_PREFIX)) return Environment.PRODUCTION;
        if (apiKey.startsWith(TEST_API_KEY_PREFIX)) return Environment.SANDBOX;
        return null;
    }

    public static Builder builder() { return new Builder(); }

    public static final class Builder {
        private String apiKey;
        private Environment environment;
        private String baseUrl;
        private Duration timeout = DEFAULT_TIMEOUT;
        private int maxRetries = DEFAULT_MAX_RETRIES;
        private boolean autoIdempotency = true;
        private final Map<String, String> defaultHeaders = new LinkedHashMap<>();
        private String userAgent = "jamsrpay-java/" + SDK_VERSION;
        private HttpClient httpClient;

        public Builder apiKey(String apiKey) { this.apiKey = apiKey; return this; }
        public Builder environment(Environment environment) { this.environment = environment; return this; }
        public Builder baseUrl(String baseUrl) { this.baseUrl = baseUrl; return this; }
        public Builder timeout(Duration timeout) { this.timeout = timeout; return this; }
        public Builder maxRetries(int maxRetries) { this.maxRetries = maxRetries; return this; }
        public Builder autoIdempotency(boolean autoIdempotency) { this.autoIdempotency = autoIdempotency; return this; }
        public Builder defaultHeader(String key, String value) { this.defaultHeaders.put(key, value); return this; }
        public Builder userAgent(String userAgent) { this.userAgent = userAgent; return this; }
        public Builder httpClient(HttpClient httpClient) { this.httpClient = httpClient; return this; }

        public ClientConfig resolve() {
            String cleanedKey = null;
            if (apiKey != null) {
                String trimmed = apiKey.trim();
                if (!apiKey.isEmpty() && trimmed.isEmpty()) {
                    throw new ConfigException("apiKey cannot be whitespace");
                }
                if (!trimmed.isEmpty()) {
                    cleanedKey = trimmed;
                }
            }

            String customBaseUrl = null;
            if (baseUrl != null) {
                customBaseUrl = baseUrl.trim().replaceAll("/+$", "");
                if (customBaseUrl.isEmpty()) {
                    throw new ConfigException("baseUrl cannot be empty or whitespace");
                }
            }

            Environment inferred = inferEnvironmentFromApiKey(cleanedKey);
            if (inferred != null && environment != null && inferred != environment && customBaseUrl == null) {
                throw new ConfigException("API key prefix implies " + inferred + ", which conflicts with explicit " + environment);
            }
            if (cleanedKey != null && inferred == null && environment == null && customBaseUrl == null) {
                throw new ConfigException("Unrecognized apiKey prefix. Expected apisec_live_* or apisec_test_*, or specify environment/baseUrl.");
            }
            if (timeout == null || timeout.isZero() || timeout.isNegative()) {
                throw new ConfigException("timeout must be positive");
            }
            if (maxRetries < 0) {
                throw new ConfigException("maxRetries cannot be negative");
            }

            Environment resolvedEnv = environment != null ? environment : (inferred != null ? inferred : Environment.PRODUCTION);
            String resolvedBase = customBaseUrl != null ? customBaseUrl : resolvedEnv.baseUrl();

            return new ClientConfig(
                    cleanedKey,
                    resolvedEnv,
                    resolvedBase,
                    timeout,
                    maxRetries,
                    autoIdempotency,
                    Collections.unmodifiableMap(new LinkedHashMap<>(defaultHeaders)),
                    userAgent,
                    httpClient
            );
        }
    }
}
