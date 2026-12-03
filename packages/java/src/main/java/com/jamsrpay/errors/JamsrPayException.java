package com.jamsrpay.errors;

public class JamsrPayException extends RuntimeException {
    private static final long serialVersionUID = 1L;
    private final String code;

    public JamsrPayException(String message, String code) {
        super(message);
        this.code = code;
    }

    public JamsrPayException(String message, String code, Throwable cause) {
        super(message, cause);
        this.code = code;
    }

    public String getCode() {
        return code;
    }
}
