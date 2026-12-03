package com.jamsrpay.model;

import java.util.Map;

public record CryptoTransactionHash(String hash, String explorerUrl) {
    public static CryptoTransactionHash fromMap(Map<String, Object> m) {
        Object exp = m.get("explorer_url");
        return new CryptoTransactionHash(String.valueOf(m.get("hash")), exp != null ? String.valueOf(exp) : null);
    }
}
