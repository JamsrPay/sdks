# jamsrpay-go

Official zero-dependency Go SDK for the **JamsrPay** cryptocurrency payment gateway (`github.com/jamsrpay-org/jamsrpay-go`).

## Installation

```bash
go get github.com/jamsrpay-org/jamsrpay-go
```

## Quick Start

```go
client, err := jamsrpay.NewClient(os.Getenv("JAMSRPAY_API_KEY"))
if err != nil {
	log.Fatal(err)
}

intent, err := client.PaymentIntents.Create(ctx, jamsrpay.CreatePaymentIntentParams{
	PricingAmount:   "49.99",
	PricingCurrency: jamsrpay.FiatCurrencyUSD,
	PaymentTitle:    jamsrpay.String("Order #1042"),
})

invoice, err := client.PaymentIntents.CreateInvoice(ctx, intent.ID, jamsrpay.CreateInvoiceForPaymentIntentParams{
	AssetID:   jamsrpay.AssetUSDT,
	NetworkID: jamsrpay.NetworkTronMainnet,
})
```

## SSE Streaming & Webhook Verification

```go
stream, err := client.Invoices.StreamEvents(ctx, invoice.ID)
if err != nil {
	log.Fatal(err)
}
defer stream.Close()

for stream.Next() {
	ev := stream.Event()
	fmt.Println(ev.Status)
}

// Verify incoming webhook payload:
event, err := client.Webhooks.ConstructEvent(rawBody, r.Header, os.Getenv("JAMSRPAY_WEBHOOK_SECRET"))
```

## Testing

```bash
go test -v ./...
```
