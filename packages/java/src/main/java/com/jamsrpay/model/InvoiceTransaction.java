package com.jamsrpay.model;

import java.util.Map;

public record InvoiceTransaction(
        CryptoTransactionHash transactionId,
        long blockNumber,
        Money amount,
        CryptoAddress fromAddress,
        String createdAt
) {
    @SuppressWarnings("unchecked")
    public static InvoiceTransaction fromMap(Map<String, Object> m) {
        Object ca = m.get("created_at");
        return new InvoiceTransaction(
                m.get("transaction_id") instanceof Map<?, ?> tx ? CryptoTransactionHash.fromMap((Map<String, Object>) tx) : null,
                ((Number) m.get("block_number")).longValue(),
                m.get("amount") instanceof Map<?, ?> amt ? Money.fromMap((Map<String, Object>) amt) : null,
                m.get("from_address") instanceof Map<?, ?> fa ? CryptoAddress.fromMap((Map<String, Object>) fa) : null,
                ca != null ? String.valueOf(ca) : null
        );
    }
}
