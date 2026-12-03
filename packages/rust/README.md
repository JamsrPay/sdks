# jamsrpay (Rust SDK)

Official async Rust SDK for the **JamsrPay** cryptocurrency payment gateway (`tokio` + `reqwest`).

## Quick Start

```rust
use jamsrpay::{AssetId, CreateInvoiceInput, FiatCurrencyId, JamsrPay, NetworkId};

#[tokio::main]
async fn main() -> Result<(), Box<dyn std::error::Error>> {
    let client = JamsrPay::new("apisec_test_your_key")?;

    let invoice = client
        .invoices()
        .create(
            &CreateInvoiceInput::new(
                "100.50",
                FiatCurrencyId::Usd,
                AssetId::Usdt,
                NetworkId::TronMainnet,
            )
            .with_external_id("order_1042"),
            None,
        )
        .await?;

    println!("Checkout URL: {}", invoice.checkout_url);
    Ok(())
}
```

## Running Tests

```bash
RUSTC_WRAPPER="" cargo test --offline
```
