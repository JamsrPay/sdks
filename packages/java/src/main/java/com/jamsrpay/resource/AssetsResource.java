package com.jamsrpay.resource;

import com.jamsrpay.RequestOptions;
import com.jamsrpay.internal.HttpTransport;
import com.jamsrpay.model.Asset;
import com.jamsrpay.model.AssetId;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

public final class AssetsResource {
    private final HttpTransport http;

    public AssetsResource(HttpTransport http) {
        this.http = http;
    }

    public List<Asset> list() {
        return list(null);
    }

    @SuppressWarnings("unchecked")
    public List<Asset> list(RequestOptions options) {
        Map<String, Object> body = http.requestJson("GET", "/v1/assets", null, false, false, options);
        List<Asset> out = new ArrayList<>();
        if (body.get("assets") instanceof List<?> raw) {
            for (Object item : raw) {
                if (item instanceof Map<?, ?> m) {
                    out.add(Asset.fromMap((Map<String, Object>) m));
                }
            }
        }
        return List.copyOf(out);
    }

    public Asset get(AssetId assetId) {
        return get(assetId, null);
    }

    public Asset get(AssetId assetId, RequestOptions options) {
        if (assetId == null) {
            throw new IllegalArgumentException("assetId is required.");
        }
        String id = HttpTransport.requirePathParam(assetId.name(), "assetId");
        return Asset.fromMap(http.requestJson("GET", "/v1/assets/" + id, null, false, false, options));
    }
}
