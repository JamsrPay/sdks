package com.jamsrpay.model;

import java.util.LinkedHashMap;
import java.util.Map;

public record CreateInvoiceRequest(
        String pricingAmount,
        String pricingCurrency,
        AssetId assetId,
        NetworkId networkId,
        String redirectUrl,
        String externalId
) {
    public Map<String, Object> toMap() {
        Map<String, Object> map = new LinkedHashMap<>();
        map.put("pricing_amount", pricingAmount);
        map.put("pricing_currency", pricingCurrency);
        map.put("asset_id", assetId.name());
        map.put("network_id", networkId.name());
        if (redirectUrl != null) {
            map.put("redirect_url", redirectUrl);
        }
        if (externalId != null) {
            map.put("external_id", externalId);
        }
        return map;
    }

    public static Builder builder() {
        return new Builder();
    }

    public static final class Builder {
        private String pricingAmount;
        private String pricingCurrency;
        private AssetId assetId;
        private NetworkId networkId;
        private String redirectUrl;
        private String externalId;

        public Builder pricingAmount(String v) { this.pricingAmount = v; return this; }
        public Builder pricingCurrency(FiatCurrencyId v) { this.pricingCurrency = v.name(); return this; }
        public Builder pricingCurrency(AssetId v) { this.pricingCurrency = v.name(); return this; }
        public Builder assetId(AssetId v) { this.assetId = v; return this; }
        public Builder networkId(NetworkId v) { this.networkId = v; return this; }
        public Builder redirectUrl(String v) { this.redirectUrl = v; return this; }
        public Builder externalId(String v) { this.externalId = v; return this; }
        public CreateInvoiceRequest build() {
            return new CreateInvoiceRequest(pricingAmount, pricingCurrency, assetId, networkId, redirectUrl, externalId);
        }
    }
}
