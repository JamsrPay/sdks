package com.jamsrpay.model;

import java.util.Map;

public record PaymentIntent(
        String id,
        String storeId,
        String externalId,
        Money pricingAmount,
        String pricingCurrency,
        String redirectUrl,
        String createdAt,
        String expiresAt,
        PaymentIntentStatus status,
        String checkoutUrl,
        String paymentTitle,
        String description,
        StoreBranding store
) {
    @SuppressWarnings("unchecked")
    public static PaymentIntent fromMap(Map<String, Object> m) {
        Object ext = m.get("external_id");
        Object red = m.get("redirect_url");
        Object ca = m.get("created_at");
        Object ea = m.get("expires_at");
        Object pt = m.get("payment_title");
        Object desc = m.get("description");
        return new PaymentIntent(
                String.valueOf(m.get("id")),
                String.valueOf(m.get("store_id")),
                ext != null ? String.valueOf(ext) : null,
                m.get("pricing_amount") instanceof Map<?, ?> pa ? Money.fromMap((Map<String, Object>) pa) : null,
                String.valueOf(m.get("pricing_currency")),
                red != null ? String.valueOf(red) : null,
                ca != null ? String.valueOf(ca) : null,
                ea != null ? String.valueOf(ea) : null,
                PaymentIntentStatus.valueOf(String.valueOf(m.get("status"))),
                String.valueOf(m.get("checkout_url")),
                pt != null ? String.valueOf(pt) : null,
                desc != null ? String.valueOf(desc) : null,
                m.get("store") instanceof Map<?, ?> st ? StoreBranding.fromMap((Map<String, Object>) st) : null
        );
    }
}
