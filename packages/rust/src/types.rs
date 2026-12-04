use serde::{Deserialize, Serialize};

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "UPPERCASE")]
pub enum AssetId {
    Trx,
    Usdt,
    Bnb,
    Usdc,
    Dai,
    Eurc,
    Eth,
    Pol,
    Btc,
    Ltc,
    Sol,
}

impl AssetId {
    pub fn as_str(self) -> &'static str {
        match self {
            AssetId::Trx => "TRX",
            AssetId::Usdt => "USDT",
            AssetId::Bnb => "BNB",
            AssetId::Usdc => "USDC",
            AssetId::Dai => "DAI",
            AssetId::Eurc => "EURC",
            AssetId::Eth => "ETH",
            AssetId::Pol => "POL",
            AssetId::Btc => "BTC",
            AssetId::Ltc => "LTC",
            AssetId::Sol => "SOL",
        }
    }
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "UPPERCASE")]
pub enum FiatCurrencyId {
    Usd,
    Eur,
    Gbp,
    Inr,
    Cad,
    Chf,
    Hkd,
    Ils,
    Jpy,
    Php,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(untagged)]
pub enum PricingCurrency {
    Fiat(FiatCurrencyId),
    Crypto(AssetId),
}

impl From<FiatCurrencyId> for PricingCurrency {
    fn from(value: FiatCurrencyId) -> Self {
        PricingCurrency::Fiat(value)
    }
}

impl From<AssetId> for PricingCurrency {
    fn from(value: AssetId) -> Self {
        PricingCurrency::Crypto(value)
    }
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum NetworkId {
    TronMainnet,
    TronNile,
    BscMainnet,
    BscTestnet,
    EthMainnet,
    EthSepolia,
    PolMainnet,
    PolAmoy,
    BtcMainnet,
    BtcTestnet,
    LtcMainnet,
    LtcTestnet,
    SolMainnet,
    SolDevnet,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum InvoiceStatus {
    AwaitingPayment,
    Paid,
    Confirming,
    Expired,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum InvoiceAdditionalStatus {
    Overpaid,
    PartiallyPaid,
    MarkedPaid,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum PaymentIntentStatus {
    AwaitingPayment,
    Succeeded,
    Expired,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum AssetType {
    Native,
    Token,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum AssetStatus {
    Active,
    Disabled,
    Deprecated,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Money {
    pub currency: String,
    pub decimals: i32,
    pub atomic: String,
    pub formatted: String,
    pub display: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct WebhookMoney {
    pub atomic: String,
    pub decimals: i32,
    #[serde(default, skip_serializing_if = "Option::is_none")]
    pub formatted: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct CryptoAddress {
    pub address: String,
    #[serde(default, skip_serializing_if = "Option::is_none")]
    pub explorer_url: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct CryptoTransactionHash {
    pub hash: String,
    #[serde(default, skip_serializing_if = "Option::is_none")]
    pub explorer_url: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ExchangeRate {
    pub rate: String,
    pub from_currency: String,
    pub to_currency: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct StoreBranding {
    pub id: String,
    pub display_name: String,
    #[serde(default, skip_serializing_if = "Option::is_none")]
    pub logo_url: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ConfirmationDetails {
    pub required: i64,
    pub received: i64,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceAmounts {
    #[serde(default)]
    pub pricing: Option<Money>,
    #[serde(default)]
    pub payable: Option<Money>,
    #[serde(default)]
    pub paid: Option<Money>,
    #[serde(default)]
    pub due: Option<Money>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoicePaymentIntent {
    pub id: String,
    #[serde(default)]
    pub external_id: Option<String>,
    #[serde(default)]
    pub redirect_url: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceTransaction {
    #[serde(default)]
    pub transaction_id: Option<CryptoTransactionHash>,
    pub block_number: i64,
    #[serde(default)]
    pub amount: Option<Money>,
    #[serde(default)]
    pub from_address: Option<CryptoAddress>,
    #[serde(default)]
    pub created_at: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Invoice {
    pub id: String,
    pub store_id: String,
    #[serde(default)]
    pub payment_intent: Option<InvoicePaymentIntent>,
    #[serde(default)]
    pub address: Option<CryptoAddress>,
    #[serde(default)]
    pub amounts: Option<InvoiceAmounts>,
    #[serde(default)]
    pub exchange_rate: Option<ExchangeRate>,
    pub status: InvoiceStatus,
    #[serde(default)]
    pub additional_status: Option<InvoiceAdditionalStatus>,
    pub asset_id: AssetId,
    pub network_id: NetworkId,
    #[serde(default)]
    pub created_at: Option<String>,
    #[serde(default)]
    pub expires_at: Option<String>,
    pub transactions: Vec<InvoiceTransaction>,
    #[serde(default)]
    pub confirmations: Option<ConfirmationDetails>,
    pub checkout_url: String,
    #[serde(default)]
    pub store: Option<StoreBranding>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct CreateInvoiceInput {
    pub pricing_amount: String,
    pub pricing_currency: PricingCurrency,
    pub asset_id: AssetId,
    pub network_id: NetworkId,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub redirect_url: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub external_id: Option<String>,
}

impl CreateInvoiceInput {
    pub fn new(
        pricing_amount: impl Into<String>,
        pricing_currency: impl Into<PricingCurrency>,
        asset_id: AssetId,
        network_id: NetworkId,
    ) -> Self {
        Self {
            pricing_amount: pricing_amount.into(),
            pricing_currency: pricing_currency.into(),
            asset_id,
            network_id,
            redirect_url: None,
            external_id: None,
        }
    }

    pub fn with_redirect_url(mut self, url: impl Into<String>) -> Self {
        self.redirect_url = Some(url.into());
        self
    }

    pub fn with_external_id(mut self, external_id: impl Into<String>) -> Self {
        self.external_id = Some(external_id.into());
        self
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceRealtimeEvent {
    pub invoice_id: String,
    pub status: InvoiceStatus,
    #[serde(default)]
    pub additional_status: Option<InvoiceAdditionalStatus>,
    #[serde(default)]
    pub paid_amount: Option<Money>,
    #[serde(default)]
    pub remaining_amount: Option<Money>,
    #[serde(default)]
    pub timestamp: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct PaymentIntent {
    pub id: String,
    pub store_id: String,
    #[serde(default)]
    pub external_id: Option<String>,
    #[serde(default)]
    pub pricing_amount: Option<Money>,
    pub pricing_currency: PricingCurrency,
    #[serde(default)]
    pub redirect_url: Option<String>,
    #[serde(default)]
    pub created_at: Option<String>,
    #[serde(default)]
    pub expires_at: Option<String>,
    pub status: PaymentIntentStatus,
    pub checkout_url: String,
    #[serde(default)]
    pub payment_title: Option<String>,
    #[serde(default)]
    pub description: Option<String>,
    #[serde(default)]
    pub store: Option<StoreBranding>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct CreatePaymentIntentInput {
    pub pricing_amount: String,
    pub pricing_currency: PricingCurrency,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub external_id: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub redirect_url: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub payment_title: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub description: Option<String>,
}

impl CreatePaymentIntentInput {
    pub fn new(
        pricing_amount: impl Into<String>,
        pricing_currency: impl Into<PricingCurrency>,
    ) -> Self {
        Self {
            pricing_amount: pricing_amount.into(),
            pricing_currency: pricing_currency.into(),
            external_id: None,
            redirect_url: None,
            payment_title: None,
            description: None,
        }
    }

    pub fn with_external_id(mut self, external_id: impl Into<String>) -> Self {
        self.external_id = Some(external_id.into());
        self
    }

    pub fn with_redirect_url(mut self, url: impl Into<String>) -> Self {
        self.redirect_url = Some(url.into());
        self
    }

    pub fn with_payment_title(mut self, title: impl Into<String>) -> Self {
        self.payment_title = Some(title.into());
        self
    }

    pub fn with_description(mut self, description: impl Into<String>) -> Self {
        self.description = Some(description.into());
        self
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct CreateInvoiceForPaymentInput {
    pub asset_id: AssetId,
    pub network_id: NetworkId,
}

impl CreateInvoiceForPaymentInput {
    pub fn new(asset_id: AssetId, network_id: NetworkId) -> Self {
        Self {
            asset_id,
            network_id,
        }
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Asset {
    pub id: AssetId,
    pub symbol: String,
    pub name: String,
    #[serde(rename = "type")]
    pub asset_type: AssetType,
    pub status: AssetStatus,
    pub logo: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ListAssetsResponse {
    pub assets: Vec<Asset>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct StoreAsset {
    pub asset_id: AssetId,
    pub network_id: NetworkId,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ListStoreAssetsResponse {
    pub store_assets: Vec<StoreAsset>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceCreatedWebhookData {
    pub invoice_id: String,
    pub store_id: String,
    pub address: String,
    pub payable_amount: WebhookMoney,
    pub payment_asset_id: String,
    pub expires_at: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoicePaymentDetectedWebhookData {
    pub invoice_id: String,
    pub store_id: String,
    pub paid_amount: WebhookMoney,
    pub remaining_amount: WebhookMoney,
    pub status: InvoiceStatus,
    #[serde(default)]
    pub additional_status: Option<InvoiceAdditionalStatus>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceConfirmationStartedWebhookData {
    pub invoice_id: String,
    pub store_id: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoicePaidWebhookData {
    pub invoice_id: String,
    pub store_id: String,
    pub paid_amount: WebhookMoney,
    pub status: InvoiceStatus,
    #[serde(default)]
    pub additional_status: Option<InvoiceAdditionalStatus>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct InvoiceExpiredWebhookData {
    pub invoice_id: String,
    pub store_id: String,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
#[serde(tag = "type", content = "data")]
pub enum WebhookEvent {
    #[serde(rename = "invoice.created")]
    InvoiceCreated(InvoiceCreatedWebhookData),
    #[serde(rename = "invoice.payment_detected")]
    InvoicePaymentDetected(InvoicePaymentDetectedWebhookData),
    #[serde(rename = "invoice.confirmation_started")]
    InvoiceConfirmationStarted(InvoiceConfirmationStartedWebhookData),
    #[serde(rename = "invoice.paid")]
    InvoicePaid(InvoicePaidWebhookData),
    #[serde(rename = "invoice.expired")]
    InvoiceExpired(InvoiceExpiredWebhookData),
}

impl WebhookEvent {
    pub fn event_type(&self) -> &'static str {
        match self {
            WebhookEvent::InvoiceCreated(_) => "invoice.created",
            WebhookEvent::InvoicePaymentDetected(_) => "invoice.payment_detected",
            WebhookEvent::InvoiceConfirmationStarted(_) => "invoice.confirmation_started",
            WebhookEvent::InvoicePaid(_) => "invoice.paid",
            WebhookEvent::InvoiceExpired(_) => "invoice.expired",
        }
    }
}
