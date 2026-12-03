package com.jamsrpay.model;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;

public record Invoice(
        String id,
        String storeId,
        InvoicePaymentIntent paymentIntent,
        CryptoAddress address,
        InvoiceAmounts amounts,
        ExchangeRate exchangeRate,
        InvoiceStatus status,
        InvoiceAdditionalStatus additionalStatus,
        AssetId assetId,
        NetworkId networkId,
        String createdAt,
        String expiresAt,
        List<InvoiceTransaction> transactions,
        ConfirmationDetails confirmations,
        String checkoutUrl,
        StoreBranding store
) {
    @SuppressWarnings("unchecked")
    public static Invoice fromMap(Map<String, Object> m) {
        List<InvoiceTransaction> txs = new ArrayList<>();
        if (m.get("transactions") instanceof List<?> rawList) {
            for (Object item : rawList) {
                if (item instanceof Map<?, ?> txMap) {
                    txs.add(InvoiceTransaction.fromMap((Map<String, Object>) txMap));
                }
            }
        }
        Object addStatus = m.get("additional_status");
        Object createdAt = m.get("created_at");
        Object expiresAt = m.get("expires_at");

        return new Invoice(
                String.valueOf(m.get("id")),
                String.valueOf(m.get("store_id")),
                m.get("payment_intent") instanceof Map<?, ?> pi ? InvoicePaymentIntent.fromMap((Map<String, Object>) pi) : null,
                m.get("address") instanceof Map<?, ?> addr ? CryptoAddress.fromMap((Map<String, Object>) addr) : null,
                m.get("amounts") instanceof Map<?, ?> amt ? InvoiceAmounts.fromMap((Map<String, Object>) amt) : null,
                m.get("exchange_rate") instanceof Map<?, ?> er ? ExchangeRate.fromMap((Map<String, Object>) er) : null,
                InvoiceStatus.valueOf(String.valueOf(m.get("status"))),
                addStatus != null ? InvoiceAdditionalStatus.valueOf(String.valueOf(addStatus)) : null,
                AssetId.valueOf(String.valueOf(m.get("asset_id"))),
                NetworkId.valueOf(String.valueOf(m.get("network_id"))),
                createdAt != null ? String.valueOf(createdAt) : null,
                expiresAt != null ? String.valueOf(expiresAt) : null,
                List.copyOf(txs),
                m.get("confirmations") instanceof Map<?, ?> conf ? ConfirmationDetails.fromMap((Map<String, Object>) conf) : null,
                String.valueOf(m.get("checkout_url")),
                m.get("store") instanceof Map<?, ?> st ? StoreBranding.fromMap((Map<String, Object>) st) : null
        );
    }
}
