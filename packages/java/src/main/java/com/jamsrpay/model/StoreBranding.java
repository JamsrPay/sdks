package com.jamsrpay.model;

import java.util.Map;

public record StoreBranding(String id, String displayName, String logoUrl) {
    public static StoreBranding fromMap(Map<String, Object> m) {
        Object logo = m.get("logo_url");
        return new StoreBranding(
                String.valueOf(m.get("id")),
                String.valueOf(m.get("display_name")),
                logo != null ? String.valueOf(logo) : null
        );
    }
}
