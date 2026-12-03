package com.jamsrpay.model;

import java.util.Map;

public record InvoiceRealtimeEvent(
        String invoiceId,
        InvoiceStatus status,
        InvoiceAdditionalStatus additionalStatus,
        Money paidAmount,
        Money remainingAmount,
        String timestamp
) {
    @SuppressWarnings("unchecked")
    public static InvoiceRealtimeEvent fromMap(Map<String, Object> m) {
        Object addStatus = m.get("additional_status");
        Object ts = m.get("timestamp");
        return new InvoiceRealtimeEvent(
                String.valueOf(m.get("invoice_id")),
                InvoiceStatus.valueOf(String.valueOf(m.get("status"))),
                addStatus != null ? InvoiceAdditionalStatus.valueOf(String.valueOf(addStatus)) : null,
                m.get("paid_amount") instanceof Map<?, ?> pa ? Money.fromMap((Map<String, Object>) pa) : null,
                m.get("remaining_amount") instanceof Map<?, ?> ra ? Money.fromMap((Map<String, Object>) ra) : null,
                ts != null ? String.valueOf(ts) : null
        );
    }
}
