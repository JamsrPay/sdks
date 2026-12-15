package com.jamsrpay;

public enum Environment {
    PRODUCTION("https://api.jamsrpay.com"),
    SANDBOX("https://api-sandbox.jamsrpay.com");

    private final String baseUrl;

    Environment(String baseUrl) {
        this.baseUrl = baseUrl;
    }

    public String baseUrl() {
        return baseUrl;
    }
}
