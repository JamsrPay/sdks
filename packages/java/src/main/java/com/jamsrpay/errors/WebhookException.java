package com.jamsrpay.errors;

public final class WebhookException extends JamsrPayException {
    private static final long serialVersionUID = 1L;
    public static final String SIGNATURE_MISSING = "WEBHOOK_SIGNATURE_MISSING";
    public static final String SIGNATURE_INVALID_FORMAT = "WEBHOOK_SIGNATURE_INVALID_FORMAT";
    public static final String TIMESTAMP_EXPIRED = "WEBHOOK_TIMESTAMP_EXPIRED";
    public static final String SIGNATURE_MISMATCH = "WEBHOOK_SIGNATURE_MISMATCH";
    public static final String INVALID_PAYLOAD = "WEBHOOK_INVALID_PAYLOAD";

    public WebhookException(String message, String code) {
        super(message, code);
    }
}
