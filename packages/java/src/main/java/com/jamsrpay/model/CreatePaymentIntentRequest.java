package com.jamsrpay.model;

import java.util.LinkedHashMap;
import java.util.Map;

public record CreatePaymentIntentRequest(
        String pricingCurrency,
        String pricingAmount,
        String externalId,
        String redirectUrl,
        String paymentTitle,
        String description
) {
    public Map<String, Object> toMap() {
        Map<String, Object> map = new LinkedHashMap<>();
        map.put("pricing_currency", pricingCurrency);
        map.put("pricing_amount", pricingAmount);
        if (externalId != null) map.put("external_id", externalId);
        if (redirectUrl != null) map.put("redirect_url", redirectUrl);
        if (paymentTitle != null) map.put("payment_title", paymentTitle);
        if (description != null) map.put("description", description);
        return map;
    }

    public static Builder builder() {
        return new Builder();
    }

    public static final class Builder {
        private String pricingCurrency;
        private String pricingAmount;
        private String externalId;
        private String redirectUrl;
        private String paymentTitle;
        private String description;

        public Builder pricingCurrency(FiatCurrencyId v) { this.pricingCurrency = v.name(); return this; }
        public Builder pricingCurrency(AssetId v) { this.pricingCurrency = v.name(); return this; }
        public Builder pricingAmount(String v) { this.pricingAmount = v; return this; }
        public Builder externalId(String v) { this.externalId = v; return this; }
        public Builder redirectUrl(String v) { this.redirectUrl = v; return this; }
        public Builder paymentTitle(String v) { this.paymentTitle = v; return this; }
        public Builder description(String v) { this.description = v; return this; }
        public CreatePaymentIntentRequest build() {
            return new CreatePaymentIntentRequest(pricingCurrency, pricingAmount, externalId, redirectUrl, paymentTitle, description);
        }
    }
}
