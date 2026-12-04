using System.Net;
using System.Text;
using System.Text.Json;
using JamsrPay;

var sdksRoot = Path.GetFullPath(Path.Combine(AppContext.BaseDirectory, "..", "..", "..", "..", "..", ".."));
if (!Directory.Exists(Path.Combine(sdksRoot, "fixtures")))
{
    sdksRoot = Path.GetFullPath(Path.Combine(Directory.GetCurrentDirectory(), "..", ".."));
}

static JsonDocument LoadSdkJson(string root, string rel)
{
    var full = Path.Combine(root, rel);
    return JsonDocument.Parse(File.ReadAllText(full, Encoding.UTF8));
}

static void Assert(bool condition, string message)
{
    if (!condition)
    {
        throw new InvalidOperationException($"Assertion failed: {message}");
    }
}

static void AssertEqual<T>(T expected, T actual, string message)
{
    if (!EqualityComparer<T>.Default.Equals(expected, actual))
    {
        throw new InvalidOperationException($"Assertion failed ({message}): expected '{expected}', got '{actual}'");
    }
}

// 1. Webhook signature conformance fixtures
using (var doc = LoadSdkJson(sdksRoot, Path.Combine("fixtures", "webhook-signatures.json")))
{
    var cases = doc.RootElement.GetProperty("cases");
    Assert(cases.GetArrayLength() >= 8, "at least 8 webhook fixtures");

    foreach (var c in cases.EnumerateArray())
    {
        var name = c.GetProperty("name").GetString()!;
        var secret = c.GetProperty("secret").GetString()!;
        var nowTs = c.GetProperty("nowTimestamp").GetInt64();
        var tolerance = c.GetProperty("toleranceSeconds").GetInt32();
        var sigHeader = c.GetProperty("signatureHeader").GetString()!;
        var rawBody = c.GetProperty("rawBody").GetString()!;
        var expectedValid = c.GetProperty("expectedValid").GetBoolean();

        if (expectedValid)
        {
            var expectedType = c.GetProperty("expectedEventType").GetString()!;
            var ev = JamsrPayWebhooks.ConstructEvent(
                rawBody,
                new Dictionary<string, string> { ["Webhook-Signature"] = sigHeader },
                secret,
                tolerance,
                nowTs);
            AssertEqual(expectedType, ev.Type, name);
        }
        else
        {
            var expectedCode = c.GetProperty("expectedErrorCode").GetString()!;
            var threw = false;
            try
            {
                JamsrPayWebhooks.ConstructEvent(rawBody, sigHeader, secret, tolerance, nowTs);
            }
            catch (JamsrPayWebhookException ex)
            {
                threw = true;
                AssertEqual(expectedCode, ex.ErrorCode, name);
            }
            Assert(threw, $"expected JamsrPayWebhookException for {name}");
        }
    }

    var body = "{\"type\":\"invoice.expired\",\"data\":{\"invoice_id\":\"inv_1\",\"store_id\":\"str_1\"}}";
    var sig = JamsrPayWebhooks.SignPayload(body, "whsec_test_dotnet", 1764768000);
    var roundtripEv = JamsrPayWebhooks.ConstructEvent(body, sig, "whsec_test_dotnet", 300, 1764768005);
    AssertEqual("invoice.expired", roundtripEv.Type, "signPayload roundtrip");
    Console.WriteLine("PASS: webhook signature conformance fixtures");
}

// 2. ProblemDetails & ApiErrorPayload conformance fixtures
using (var doc = LoadSdkJson(sdksRoot, Path.Combine("fixtures", "problem-details.json")))
{
    foreach (var c in doc.RootElement.GetProperty("cases").EnumerateArray())
    {
        var name = c.GetProperty("name").GetString()!;
        var httpStatus = c.GetProperty("httpStatus").GetInt32();
        var hdrs = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
        foreach (var prop in c.GetProperty("headers").EnumerateObject())
        {
            hdrs[prop.Name] = prop.Value.GetString()!;
        }
        var rawBody = c.GetProperty("body").GetRawText();
        var err = JamsrPayApiException.FromResponse(httpStatus, hdrs, rawBody);
        var exp = c.GetProperty("expected");

        AssertEqual(exp.GetProperty("status").GetInt32(), err.HttpStatus, name + " status");
        AssertEqual(exp.GetProperty("code").GetString(), err.ErrorCode, name + " code");
        AssertEqual(exp.GetProperty("message").GetString(), err.Message, name + " message");
        AssertEqual(exp.GetProperty("title").GetString(), err.Title, name + " title");
        AssertEqual(exp.GetProperty("type").GetString(), err.Type, name + " type");
        var expField = exp.TryGetProperty("field", out var fEl) && fEl.ValueKind == JsonValueKind.String ? fEl.GetString() : null;
        AssertEqual(expField, err.Field, name + " field");
        AssertEqual(exp.GetProperty("requestId").GetString(), err.RequestId, name + " requestId");
        AssertEqual(exp.GetProperty("retryable").GetBoolean(), err.Retryable, name + " retryable");
        int? expRetryAfter = exp.GetProperty("retryAfterSeconds").ValueKind == JsonValueKind.Number
            ? exp.GetProperty("retryAfterSeconds").GetInt32()
            : null;
        AssertEqual(expRetryAfter, err.RetryAfterSeconds, name + " retryAfter");
    }
    Console.WriteLine("PASS: problem details normalization fixtures");
}

// 3. Money & OpenAPI enum alignment
using (var moneyDoc = LoadSdkJson(sdksRoot, Path.Combine("fixtures", "money-serialization.json")))
{
    foreach (var c in moneyDoc.RootElement.GetProperty("cases").EnumerateArray())
    {
        var raw = c.GetProperty("json").GetRawText();
        var expAtomic = c.GetProperty("expected").GetProperty("atomic").GetString()!;
        if (c.GetProperty("kind").GetString() == "rest_money")
        {
            var m = JsonSerializer.Deserialize<Money>(raw)!;
            AssertEqual(expAtomic, m.Atomic, "rest money atomic");
        }
        else
        {
            var wm = JsonSerializer.Deserialize<WebhookMoney>(raw)!;
            AssertEqual(expAtomic, wm.Atomic, "webhook money atomic");
        }
    }
}

using (var specDoc = LoadSdkJson(sdksRoot, Path.Combine("specs", "public.openapi.json")))
{
    var schemas = specDoc.RootElement.GetProperty("components").GetProperty("schemas");
    static HashSet<string> EnumSet<T>() where T : struct, Enum =>
        Enum.GetNames<T>().ToHashSet(StringComparer.Ordinal);
    static HashSet<string> SpecSet(JsonElement s, string name) =>
        s.GetProperty(name).GetProperty("enum").EnumerateArray().Select(x => x.GetString()!).ToHashSet(StringComparer.Ordinal);

    Assert(EnumSet<AssetId>().SetEquals(SpecSet(schemas, "AssetId")), "AssetId");
    Assert(EnumSet<FiatCurrencyId>().SetEquals(SpecSet(schemas, "FiatCurrencyId")), "FiatCurrencyId");
    Assert(EnumSet<NetworkId>().SetEquals(SpecSet(schemas, "NetworkId")), "NetworkId");
    Assert(EnumSet<InvoiceStatus>().SetEquals(SpecSet(schemas, "InvoiceStatus")), "InvoiceStatus");
    Assert(EnumSet<InvoiceAdditionalStatus>().SetEquals(SpecSet(schemas, "InvoiceAdditionalStatus")), "InvoiceAdditionalStatus");
    Assert(EnumSet<PaymentIntentStatus>().SetEquals(SpecSet(schemas, "PaymentIntentStatus")), "PaymentIntentStatus");
    Assert(EnumSet<AssetType>().SetEquals(SpecSet(schemas, "AssetTypeDto")), "AssetType");
    Assert(EnumSet<AssetStatus>().SetEquals(SpecSet(schemas, "AssetStatusDto")), "AssetStatus");
    Console.WriteLine("PASS: money precision & OpenAPI enum alignment");
}

// 4. Client config, retries, resources, and SSE
using (var live = new JamsrPayClient("apisec_live_abc"))
{
    AssertEqual(JamsrPayEnvironment.Production, live.Environment, "live env");
    AssertEqual(JamsrPayConstants.ProductionBaseUrl, live.BaseUrl, "live url");
}
using (var sb = new JamsrPayClient("apisec_test_xyz"))
{
    AssertEqual(JamsrPayEnvironment.Sandbox, sb.Environment, "sandbox env");
    AssertEqual(JamsrPayConstants.SandboxBaseUrl, sb.BaseUrl, "sandbox url");
}

var mismatchThrew = false;
try
{
    _ = new JamsrPayClient(new JamsrPayClientOptions { ApiKey = "apisec_test_1", Environment = JamsrPayEnvironment.Production });
}
catch (JamsrPayConfigException)
{
    mismatchThrew = true;
}
Assert(mismatchThrew, "mismatch throws JamsrPayConfigException");

var handler = new StubHttpMessageHandler();
using var client = new JamsrPayClient(new JamsrPayClientOptions
{
    ApiKey = "apisec_test_dotnet",
    HttpMessageHandler = handler,
});

var inv = await client.Invoices.CreateAsync(new CreateInvoiceRequest
{
    PricingAmount = "100.50",
    PricingCurrency = "USD",
    AssetId = AssetId.USDT,
    NetworkId = NetworkId.TRON_MAINNET,
});
AssertEqual("inv_1", inv.Id, "invoice after 409 retry");
AssertEqual(2, handler.InvoiceAttempts, "retried once on 409");
AssertEqual(handler.IdempotencyKeys[0], handler.IdempotencyKeys[1], "same idempotency key on retry");

var intent = await client.PaymentIntents.CreateAsync(new CreatePaymentIntentRequest
{
    PricingAmount = "49.99",
    PricingCurrency = "USD",
});
AssertEqual("pi_1", intent.Id, "payment intent created");

using var publicClient = new JamsrPayClient(new JamsrPayClientOptions
{
    Environment = JamsrPayEnvironment.Sandbox,
    HttpMessageHandler = handler,
});

var authThrew = false;
try
{
    await publicClient.Invoices.CreateAsync(new CreateInvoiceRequest
    {
        PricingAmount = "10",
        PricingCurrency = "USD",
        AssetId = AssetId.USDT,
        NetworkId = NetworkId.TRON_MAINNET,
    });
}
catch (JamsrPayConfigException)
{
    authThrew = true;
}
Assert(authThrew, "public client rejects CreateAsync before HTTP");

var piInv = await publicClient.Invoices.CreateForPaymentAsync("pi_1", new CreateInvoiceForPaymentRequest
{
    AssetId = AssetId.BTC,
    NetworkId = NetworkId.BTC_TESTNET,
});
AssertEqual("inv_2", piInv.Id, "createForPayment on invoice resource");

var assets = await publicClient.Assets.ListAsync();
AssertEqual(AssetId.USDT, assets[0].Id, "assets list");

var usdt = await publicClient.Assets.GetAsync(AssetId.USDT);
AssertEqual("Tether", usdt.Name, "assets get");

var storeAssets = await publicClient.StoreAssets.ListAsync("store_123");
AssertEqual(NetworkId.TRON_MAINNET, storeAssets[0].NetworkId, "store assets list");

var statuses = new List<InvoiceStatus>();
await foreach (var ev in publicClient.Invoices.StreamEventsAsync("inv_1"))
{
    statuses.Add(ev.Status);
}
AssertEqual(2, statuses.Count, "SSE event count");
AssertEqual(InvoiceStatus.CONFIRMING, statuses[0], "SSE event 1");
AssertEqual(InvoiceStatus.PAID, statuses[1], "SSE event 2");
Console.WriteLine("PASS: client config, retries, resources, and SSE");
Console.WriteLine("\nAll 4 .NET test suites passed.");

internal sealed class StubHttpMessageHandler : HttpMessageHandler
{
    public int InvoiceAttempts { get; private set; }
    public List<string?> IdempotencyKeys { get; } = new();

    protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
    {
        var path = request.RequestUri!.AbsolutePath;
        if (request.Method == HttpMethod.Post && path == "/v1/invoices")
        {
            InvoiceAttempts++;
            var key = request.Headers.TryGetValues("Idempotency-Key", out var vals) ? vals.FirstOrDefault() : null;
            IdempotencyKeys.Add(key);
            if (InvoiceAttempts == 1)
            {
                var conflict = new HttpResponseMessage(HttpStatusCode.Conflict)
                {
                    Content = new StringContent(
                        "{\"status\":409,\"title\":\"Conflict\",\"detail\":\"In flight\",\"code\":\"IDEMPOTENCY_IN_PROGRESS\"}",
                        Encoding.UTF8,
                        "application/problem+json")
                };
                conflict.Headers.TryAddWithoutValidation("Retry-After", "0");
                return Task.FromResult(conflict);
            }
            return Task.FromResult(Json(HttpStatusCode.Created, "{\"id\":\"inv_1\",\"store_id\":\"str_1\",\"status\":\"AWAITING_PAYMENT\",\"asset_id\":\"USDT\",\"network_id\":\"TRON_MAINNET\",\"transactions\":[],\"checkout_url\":\"x\"}"));
        }

        if (request.Method == HttpMethod.Post && path == "/v1/payment-intents")
        {
            return Task.FromResult(Json(HttpStatusCode.Created, "{\"id\":\"pi_1\",\"store_id\":\"str_1\",\"pricing_currency\":\"USD\",\"status\":\"AWAITING_PAYMENT\",\"checkout_url\":\"x\"}"));
        }

        if (request.Method == HttpMethod.Post && path == "/v1/payment-intents/pi_1/invoices")
        {
            return Task.FromResult(Json(HttpStatusCode.Created, "{\"id\":\"inv_2\",\"store_id\":\"str_1\",\"status\":\"AWAITING_PAYMENT\",\"asset_id\":\"BTC\",\"network_id\":\"BTC_TESTNET\",\"transactions\":[],\"checkout_url\":\"x\"}"));
        }

        if (path == "/v1/assets")
        {
            return Task.FromResult(Json(HttpStatusCode.OK, "{\"assets\":[{\"id\":\"USDT\",\"symbol\":\"USDT\",\"name\":\"Tether\",\"type\":\"TOKEN\",\"status\":\"ACTIVE\",\"logo\":\"x\"}]}"));
        }

        if (path == "/v1/assets/USDT")
        {
            return Task.FromResult(Json(HttpStatusCode.OK, "{\"id\":\"USDT\",\"symbol\":\"USDT\",\"name\":\"Tether\",\"type\":\"TOKEN\",\"status\":\"ACTIVE\",\"logo\":\"x\"}"));
        }

        if (path == "/v1/store-assets/store_123")
        {
            return Task.FromResult(Json(HttpStatusCode.OK, "{\"store_assets\":[{\"asset_id\":\"USDT\",\"network_id\":\"TRON_MAINNET\"}]}"));
        }

        if (path == "/v1/invoices/inv_1/events")
        {
            var sse = ": keep-alive\n\nevent: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\nevent: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n";
            var resp = new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent(sse, Encoding.UTF8, "text/event-stream")
            };
            return Task.FromResult(resp);
        }

        return Task.FromResult(Json(HttpStatusCode.NotFound, "{\"code\":\"NOT_FOUND\",\"message\":\"Not found\"}"));
    }

    private static HttpResponseMessage Json(HttpStatusCode code, string json) =>
        new(code) { Content = new StringContent(json, Encoding.UTF8, "application/json") };
}
