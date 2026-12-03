# JamsrPay (.NET SDK)

Official zero-dependency C# / .NET SDK for the **JamsrPay** cryptocurrency payment gateway (`System.Net.Http`, `System.Text.Json`, `IAsyncEnumerable<T>` SSE streaming, `CryptographicOperations.FixedTimeEquals` webhook verification).

## Quick Start

```csharp
using JamsrPay;

using var client = new JamsrPayClient(Environment.GetEnvironmentVariable("JAMSRPAY_API_KEY"));

var intent = await client.PaymentIntents.CreateAsync(new CreatePaymentIntentRequest
{
    PricingAmount = "49.99",
    PricingCurrency = "USD",
    PaymentTitle = "Order #1042",
});

var invoice = await client.PaymentIntents.CreateInvoiceAsync(intent.Id, new CreateInvoiceForPaymentIntentRequest
{
    AssetId = AssetId.USDT,
    NetworkId = NetworkId.TRON_MAINNET,
});
```

## SSE & Webhook Verification

```csharp
await foreach (var ev in client.Invoices.StreamEventsAsync(invoice.Id))
{
    Console.WriteLine($"{ev.Status} {ev.PaidAmount?.Display}");
}

var webhookEvent = JamsrPayWebhooks.ConstructEvent(rawBody, signatureHeader, webhookSecret);
```

## Build & Test

```bash
dotnet build --no-restore
dotnet run --project tests/JamsrPay.Tests --no-restore
```
