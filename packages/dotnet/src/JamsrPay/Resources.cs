using System.Runtime.CompilerServices;

namespace JamsrPay;

public sealed class InvoicesResource
{
    private readonly HttpTransport _http;

    internal InvoicesResource(HttpTransport http) => _http = http;

    public Task<Invoice> CreateAsync(
        CreateInvoiceRequest request,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default) =>
        _http.RequestJsonAsync<Invoice>(HttpMethod.Post, "/v1/invoices", request, true, true, options, cancellationToken);

    public Task<Invoice> GetAsync(
        string invoiceId,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(invoiceId, nameof(invoiceId));
        return _http.RequestJsonAsync<Invoice>(HttpMethod.Get, $"/v1/invoices/{id}", null, false, false, options, cancellationToken);
    }

    public async IAsyncEnumerable<InvoiceRealtimeEvent> StreamEventsAsync(
        string invoiceId,
        RequestOptions? options = null,
        [EnumeratorCancellation] CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(invoiceId, nameof(invoiceId));
        using var resp = await _http.RequestStreamAsync($"/v1/invoices/{id}/events", options, cancellationToken).ConfigureAwait(false);
        await foreach (var ev in SseParser.ReadInvoiceEventsAsync(resp, cancellationToken).ConfigureAwait(false))
        {
            yield return ev;
        }
    }
}

public sealed class PaymentIntentsResource
{
    private readonly HttpTransport _http;

    internal PaymentIntentsResource(HttpTransport http) => _http = http;

    public Task<PaymentIntent> CreateAsync(
        CreatePaymentIntentRequest request,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default) =>
        _http.RequestJsonAsync<PaymentIntent>(HttpMethod.Post, "/v1/payment-intents", request, true, true, options, cancellationToken);

    public Task<PaymentIntent> GetAsync(
        string paymentIntentId,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(paymentIntentId, nameof(paymentIntentId));
        return _http.RequestJsonAsync<PaymentIntent>(HttpMethod.Get, $"/v1/payment-intents/{id}", null, false, false, options, cancellationToken);
    }

    public Task<Invoice> CreateInvoiceAsync(
        string paymentIntentId,
        CreateInvoiceForPaymentIntentRequest request,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(paymentIntentId, nameof(paymentIntentId));
        return _http.RequestJsonAsync<Invoice>(HttpMethod.Post, $"/v1/payment-intents/{id}/invoices", request, false, true, options, cancellationToken);
    }
}

public sealed class AssetsResource
{
    private readonly HttpTransport _http;

    internal AssetsResource(HttpTransport http) => _http = http;

    public async Task<IReadOnlyList<Asset>> ListAsync(
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var resp = await _http.RequestJsonAsync<ListAssetsResponse>(HttpMethod.Get, "/v1/assets", null, false, false, options, cancellationToken).ConfigureAwait(false);
        return resp.Assets;
    }

    public Task<Asset> GetAsync(
        AssetId assetId,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default) =>
        GetAsync(assetId.ToString(), options, cancellationToken);

    public Task<Asset> GetAsync(
        string assetId,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(assetId, nameof(assetId));
        return _http.RequestJsonAsync<Asset>(HttpMethod.Get, $"/v1/assets/{id}", null, false, false, options, cancellationToken);
    }
}

public sealed class StoreAssetsResource
{
    private readonly HttpTransport _http;

    internal StoreAssetsResource(HttpTransport http) => _http = http;

    public async Task<IReadOnlyList<StoreAsset>> ListAsync(
        string storeId,
        RequestOptions? options = null,
        CancellationToken cancellationToken = default)
    {
        var id = HttpTransport.RequirePathParam(storeId, nameof(storeId));
        var resp = await _http.RequestJsonAsync<ListStoreAssetsResponse>(HttpMethod.Get, $"/v1/store-assets/{id}", null, false, false, options, cancellationToken).ConfigureAwait(false);
        return resp.StoreAssets;
    }
}
