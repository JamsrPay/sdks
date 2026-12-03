package com.jamsrpay.model;

import java.util.Map;

public record CryptoAddress(String address, String explorerUrl) {
    public static CryptoAddress fromMap(Map<String, Object> m) {
        Object exp = m.get("explorer_url");
        return new CryptoAddress(String.valueOf(m.get("address")), exp != null ? String.valueOf(exp) : null);
    }
}
