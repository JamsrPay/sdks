package com.jamsrpay;

public enum Environment {
    PRODUCTION("https://api.jamsrpay.cloud"),
    SANDBOX("https://api-sandbox.jamsrpay.cloud");

    private final String baseUrl;

    Environment(String baseUrl) {
        this.baseUrl = baseUrl;
    }

    public String baseUrl() {
        return baseUrl;
    }
}
