package com.jamsrpay.errors;

public final class ConfigException extends JamsrPayException {
    private static final long serialVersionUID = 1L;

    public ConfigException(String message) {
        super(message, "CONFIG_ERROR");
    }
}
