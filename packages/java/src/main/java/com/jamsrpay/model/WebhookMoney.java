package com.jamsrpay.model;

import java.math.BigDecimal;
import java.util.Map;

public record WebhookMoney(
        String atomic,
        int decimals,
        String formatted
) {
    public BigDecimal asBigDecimal() {
        if (formatted != null) {
            return new BigDecimal(formatted);
        }
        return new BigDecimal(atomic).movePointLeft(decimals);
    }

    public static WebhookMoney fromMap(Map<String, Object> m) {
        Object fmt = m.get("formatted");
        return new WebhookMoney(
                String.valueOf(m.get("atomic")),
                ((Number) m.get("decimals")).intValue(),
                fmt != null ? String.valueOf(fmt) : null
        );
    }
}
