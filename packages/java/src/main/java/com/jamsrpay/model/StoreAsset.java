package com.jamsrpay.model;

import java.util.Map;

public record StoreAsset(AssetId assetId, NetworkId networkId) {
    public static StoreAsset fromMap(Map<String, Object> m) {
        return new StoreAsset(
                AssetId.valueOf(String.valueOf(m.get("asset_id"))),
                NetworkId.valueOf(String.valueOf(m.get("network_id")))
        );
    }
}
