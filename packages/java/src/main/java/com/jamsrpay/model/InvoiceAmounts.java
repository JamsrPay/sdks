package com.jamsrpay.model;

import java.util.Map;

public record InvoiceAmounts(Money pricing, Money payable, Money paid, Money due) {
    @SuppressWarnings("unchecked")
    public static InvoiceAmounts fromMap(Map<String, Object> m) {
        return new InvoiceAmounts(
                m.get("pricing") instanceof Map<?, ?> p ? Money.fromMap((Map<String, Object>) p) : null,
                m.get("payable") instanceof Map<?, ?> p ? Money.fromMap((Map<String, Object>) p) : null,
                m.get("paid") instanceof Map<?, ?> p ? Money.fromMap((Map<String, Object>) p) : null,
                m.get("due") instanceof Map<?, ?> p ? Money.fromMap((Map<String, Object>) p) : null
        );
    }
}
