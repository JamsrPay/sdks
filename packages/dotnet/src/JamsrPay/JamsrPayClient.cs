namespace JamsrPay;

public sealed class JamsrPayClient : IDisposable
{
    private readonly HttpTransport _http;

    public JamsrPayEnvironment Environment { get; }
    public string BaseUrl { get; }
    public InvoicesResource Invoices { get; }
    public PaymentIntentsResource PaymentIntents { get; }
    public AssetsResource Assets { get; }
    public StoreAssetsResource StoreAssets { get; }

    public JamsrPayClient(string? apiKey = null)
        : this(new JamsrPayClientOptions { ApiKey = apiKey })
    {
    }

    public JamsrPayClient(JamsrPayClientOptions options)
    {
        ArgumentNullException.ThrowIfNull(options);
        var resolved = JamsrPayConstants.Resolve(options);
        Environment = resolved.Environment;
        BaseUrl = resolved.BaseUrl;

        _http = new HttpTransport(resolved, options.HttpMessageHandler);
        Invoices = new InvoicesResource(_http);
        PaymentIntents = new PaymentIntentsResource(_http);
        Assets = new AssetsResource(_http);
        StoreAssets = new StoreAssetsResource(_http);
    }

    public void Dispose() => _http.Dispose();
}
