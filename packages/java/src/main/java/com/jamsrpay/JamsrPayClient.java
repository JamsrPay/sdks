package com.jamsrpay;

import com.jamsrpay.internal.HttpTransport;
import com.jamsrpay.resource.AssetsResource;
import com.jamsrpay.resource.InvoicesResource;
import com.jamsrpay.resource.PaymentIntentsResource;
import com.jamsrpay.resource.StoreAssetsResource;
import com.jamsrpay.webhooks.Webhooks;

public final class JamsrPayClient {
    private final Environment environment;
    private final String baseUrl;
    private final InvoicesResource invoices;
    private final PaymentIntentsResource paymentIntents;
    private final AssetsResource assets;
    private final StoreAssetsResource storeAssets;
    private final Webhooks webhooks = new Webhooks();

    public JamsrPayClient(String apiKey) {
        this(ClientConfig.builder().apiKey(apiKey).resolve());
    }

    public JamsrPayClient(ClientConfig config) {
        this.environment = config.environment;
        this.baseUrl = config.baseUrl;
        HttpTransport http = new HttpTransport(config);
        this.invoices = new InvoicesResource(http);
        this.paymentIntents = new PaymentIntentsResource(http);
        this.assets = new AssetsResource(http);
        this.storeAssets = new StoreAssetsResource(http);
    }

    public static ClientConfigBuilder builder() {
        return new ClientConfigBuilder();
    }

    public Environment environment() { return environment; }
    public String baseUrl() { return baseUrl; }
    public InvoicesResource invoices() { return invoices; }
    public PaymentIntentsResource paymentIntents() { return paymentIntents; }
    public AssetsResource assets() { return assets; }
    public StoreAssetsResource storeAssets() { return storeAssets; }
    public Webhooks webhooks() { return webhooks; }

    public static final class ClientConfigBuilder {
        private final ClientConfig.Builder inner = ClientConfig.builder();

        public ClientConfigBuilder apiKey(String apiKey) { inner.apiKey(apiKey); return this; }
        public ClientConfigBuilder environment(Environment env) { inner.environment(env); return this; }
        public ClientConfigBuilder baseUrl(String baseUrl) { inner.baseUrl(baseUrl); return this; }
        public ClientConfigBuilder timeout(java.time.Duration timeout) { inner.timeout(timeout); return this; }
        public ClientConfigBuilder maxRetries(int maxRetries) { inner.maxRetries(maxRetries); return this; }
        public ClientConfigBuilder autoIdempotency(boolean auto) { inner.autoIdempotency(auto); return this; }
        public ClientConfigBuilder defaultHeader(String k, String v) { inner.defaultHeader(k, v); return this; }
        public ClientConfigBuilder userAgent(String ua) { inner.userAgent(ua); return this; }
        public ClientConfigBuilder httpClient(java.net.http.HttpClient hc) { inner.httpClient(hc); return this; }
        public JamsrPayClient build() { return new JamsrPayClient(inner.resolve()); }
    }
}
