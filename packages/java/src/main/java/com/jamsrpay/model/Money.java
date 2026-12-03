package com.jamsrpay.model;

import java.math.BigDecimal;
import java.util.Map;

public record Money(
        String currency,
        int decimals,
        String atomic,
        String formatted,
        String display
) {
    public BigDecimal asBigDecimal() {
        return new BigDecimal(formatted);
    }

    public static Money fromMap(Map<String, Object> m) {
        return new Money(
                String.valueOf(m.get("currency")),
                ((Number) m.get("decimals")).intValue(),
                String.valueOf(m.get("atomic")),
                String.valueOf(m.get("formatted")),
                String.valueOf(m.get("display"))
        );
    }
}
