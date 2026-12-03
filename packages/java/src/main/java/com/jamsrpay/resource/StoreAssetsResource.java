package com.jamsrpay.resource;

import com.jamsrpay.RequestOptions;
import com.jamsrpay.internal.HttpTransport;
import com.jamsrpay.model.StoreAsset;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

public final class StoreAssetsResource {
    private final HttpTransport http;

    public StoreAssetsResource(HttpTransport http) {
        this.http = http;
    }

    public List<StoreAsset> list(String storeId) {
        return list(storeId, null);
    }

    @SuppressWarnings("unchecked")
    public List<StoreAsset> list(String storeId, RequestOptions options) {
        String id = HttpTransport.requirePathParam(storeId, "storeId");
        Map<String, Object> body = http.requestJson("GET", "/v1/store-assets/" + id, null, false, false, options);
        List<StoreAsset> out = new ArrayList<>();
        if (body.get("store_assets") instanceof List<?> raw) {
            for (Object item : raw) {
                if (item instanceof Map<?, ?> m) {
                    out.add(StoreAsset.fromMap((Map<String, Object>) m));
                }
            }
        }
        return List.copyOf(out);
    }
}
