package com.jamsrpay.model;

import java.util.Map;

public record ExchangeRate(String rate, String fromCurrency, String toCurrency) {
    public static ExchangeRate fromMap(Map<String, Object> m) {
        return new ExchangeRate(
                String.valueOf(m.get("rate")),
                String.valueOf(m.get("from_currency")),
                String.valueOf(m.get("to_currency"))
        );
    }
}
