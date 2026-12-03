package com.jamsrpay.model;

import java.util.Map;

public record Asset(
        AssetId id,
        String symbol,
        String name,
        AssetType type,
        AssetStatus status,
        String logo
) {
    public static Asset fromMap(Map<String, Object> m) {
        return new Asset(
                AssetId.valueOf(String.valueOf(m.get("id"))),
                String.valueOf(m.get("symbol")),
                String.valueOf(m.get("name")),
                AssetType.valueOf(String.valueOf(m.get("type"))),
                AssetStatus.valueOf(String.valueOf(m.get("status"))),
                String.valueOf(m.get("logo"))
        );
    }
}
