# jamsrpay (Ruby SDK)

Official zero-dependency Ruby SDK for the **JamsrPay** cryptocurrency payment gateway (`Ruby >= 2.6`).

## Installation

```ruby
gem "jamsrpay"
```

## Quick Start

```ruby
require "jamsrpay"

client = JamsrPay::Client.new(api_key: ENV.fetch("JAMSRPAY_API_KEY"))

intent = client.payment_intents.create(
  pricing_amount: "49.99",
  pricing_currency: JamsrPay::FiatCurrencyId::USD,
  payment_title: "Order #1042"
)

invoice = client.payment_intents.create_invoice(
  intent["id"],
  asset_id: JamsrPay::AssetId::USDT,
  network_id: JamsrPay::NetworkId::TRON_MAINNET
)
```

## Webhook Verification

```ruby
event = JamsrPay::Webhooks.construct_event(
  raw_body: request.raw_post,
  headers_or_signature: request.headers,
  secret: ENV.fetch("JAMSRPAY_WEBHOOK_SECRET")
)
```

## Running Tests

```bash
ruby -Ilib -Itest test/run_all.rb
```
