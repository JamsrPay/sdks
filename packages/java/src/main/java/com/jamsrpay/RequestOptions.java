package com.jamsrpay;

import java.time.Duration;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.Map;

public final class RequestOptions {
    private final String idempotencyKey;
    private final Duration timeout;
    private final Map<String, String> headers;

    private RequestOptions(Builder builder) {
        this.idempotencyKey = builder.idempotencyKey;
        this.timeout = builder.timeout;
        this.headers = Collections.unmodifiableMap(new LinkedHashMap<>(builder.headers));
    }

    public String idempotencyKey() { return idempotencyKey; }
    public Duration timeout() { return timeout; }
    public Map<String, String> headers() { return headers; }

    public static Builder builder() { return new Builder(); }

    public static final class Builder {
        private String idempotencyKey;
        private Duration timeout;
        private final Map<String, String> headers = new LinkedHashMap<>();

        public Builder idempotencyKey(String key) { this.idempotencyKey = key; return this; }
        public Builder timeout(Duration timeout) { this.timeout = timeout; return this; }
        public Builder header(String k, String v) { this.headers.put(k, v); return this; }
        public RequestOptions build() { return new RequestOptions(this); }
    }
}
