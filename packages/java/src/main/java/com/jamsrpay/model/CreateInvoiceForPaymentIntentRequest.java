package com.jamsrpay.model;

import java.util.LinkedHashMap;
import java.util.Map;

public record CreateInvoiceForPaymentIntentRequest(AssetId assetId, NetworkId networkId) {
    public Map<String, Object> toMap() {
        Map<String, Object> map = new LinkedHashMap<>();
        map.put("asset_id", assetId.name());
        map.put("network_id", networkId.name());
        return map;
    }
}
