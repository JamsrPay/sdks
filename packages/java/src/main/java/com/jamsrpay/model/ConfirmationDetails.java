package com.jamsrpay.model;

import java.util.Map;

public record ConfirmationDetails(long required, long received) {
    public static ConfirmationDetails fromMap(Map<String, Object> m) {
        return new ConfirmationDetails(
                ((Number) m.get("required")).longValue(),
                ((Number) m.get("received")).longValue()
        );
    }
}
