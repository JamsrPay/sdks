package com.jamsrpay.model;

import java.util.Map;

public record InvoicePaymentIntent(String id, String externalId, String redirectUrl) {
    public static InvoicePaymentIntent fromMap(Map<String, Object> m) {
        Object ext = m.get("external_id");
        Object red = m.get("redirect_url");
        return new InvoicePaymentIntent(
                String.valueOf(m.get("id")),
                ext != null ? String.valueOf(ext) : null,
                red != null ? String.valueOf(red) : null
        );
    }
}
