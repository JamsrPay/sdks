package com.jamsrpay.errors;

public final class NetworkException extends JamsrPayException {
    private static final long serialVersionUID = 1L;
    private final boolean timeout;

    public NetworkException(String message, boolean timeout) {
        super(message, timeout ? "REQUEST_TIMEOUT" : "NETWORK_ERROR");
        this.timeout = timeout;
    }

    public NetworkException(String message, boolean timeout, Throwable cause) {
        super(message, timeout ? "REQUEST_TIMEOUT" : "NETWORK_ERROR", cause);
        this.timeout = timeout;
    }

    public boolean isTimeout() {
        return timeout;
    }
}
