package jamsrpay

// String returns a pointer to the given string value.
func String(v string) *string {
	return &v
}

// Environment identifies a JamsrPay deployment environment.
type Environment string

const (
	EnvironmentProduction Environment = "production"
	EnvironmentSandbox    Environment = "sandbox"

	ProductionBaseURL = "https://api.jamsrpay.cloud"
	SandboxBaseURL    = "https://api-sandbox.jamsrpay.cloud"

	LiveAPIKeyPrefix = "apisec_live_"
	TestAPIKeyPrefix = "apisec_test_"

	SDKVersion = "0.1.0"
)

// AssetID identifies a supported payment cryptocurrency.
type AssetID string

const (
	AssetTRX  AssetID = "TRX"
	AssetUSDT AssetID = "USDT"
	AssetBNB  AssetID = "BNB"
	AssetUSDC AssetID = "USDC"
	AssetDAI  AssetID = "DAI"
	AssetEURC AssetID = "EURC"
	AssetETH  AssetID = "ETH"
	AssetPOL  AssetID = "POL"
	AssetBTC  AssetID = "BTC"
	AssetLTC  AssetID = "LTC"
	AssetSOL  AssetID = "SOL"
)

// FiatCurrencyID identifies a supported fiat pricing currency.
type FiatCurrencyID string

const (
	FiatCurrencyUSD FiatCurrencyID = "USD"
	FiatCurrencyEUR FiatCurrencyID = "EUR"
	FiatCurrencyGBP FiatCurrencyID = "GBP"
	FiatCurrencyINR FiatCurrencyID = "INR"
	FiatCurrencyCAD FiatCurrencyID = "CAD"
	FiatCurrencyCHF FiatCurrencyID = "CHF"
	FiatCurrencyHKD FiatCurrencyID = "HKD"
	FiatCurrencyILS FiatCurrencyID = "ILS"
	FiatCurrencyJPY FiatCurrencyID = "JPY"
	FiatCurrencyPHP FiatCurrencyID = "PHP"
)

// NetworkID identifies a blockchain network in canonical SCREAMING_SNAKE_CASE.
type NetworkID string

const (
	NetworkTronMainnet NetworkID = "TRON_MAINNET"
	NetworkTronNile    NetworkID = "TRON_NILE"
	NetworkBscMainnet  NetworkID = "BSC_MAINNET"
	NetworkBscTestnet  NetworkID = "BSC_TESTNET"
	NetworkEthMainnet  NetworkID = "ETH_MAINNET"
	NetworkEthSepolia  NetworkID = "ETH_SEPOLIA"
	NetworkPolMainnet  NetworkID = "POL_MAINNET"
	NetworkPolAmoy     NetworkID = "POL_AMOY"
	NetworkBtcMainnet  NetworkID = "BTC_MAINNET"
	NetworkBtcTestnet  NetworkID = "BTC_TESTNET"
	NetworkLtcMainnet  NetworkID = "LTC_MAINNET"
	NetworkLtcTestnet  NetworkID = "LTC_TESTNET"
	NetworkSolMainnet  NetworkID = "SOL_MAINNET"
	NetworkSolDevnet   NetworkID = "SOL_DEVNET"
)

// InvoiceStatus represents the settlement lifecycle state of an invoice.
type InvoiceStatus string

const (
	InvoiceStatusAwaitingPayment InvoiceStatus = "AWAITING_PAYMENT"
	InvoiceStatusPaid            InvoiceStatus = "PAID"
	InvoiceStatusConfirming      InvoiceStatus = "CONFIRMING"
	InvoiceStatusExpired         InvoiceStatus = "EXPIRED"
)

// InvoiceAdditionalStatus provides secondary payment status details.
type InvoiceAdditionalStatus string

const (
	InvoiceAdditionalStatusOverpaid      InvoiceAdditionalStatus = "OVERPAID"
	InvoiceAdditionalStatusPartiallyPaid InvoiceAdditionalStatus = "PARTIALLY_PAID"
	InvoiceAdditionalStatusMarkedPaid    InvoiceAdditionalStatus = "MARKED_PAID"
)

// PaymentIntentStatus represents the lifecycle state of a payment intent.
type PaymentIntentStatus string

const (
	PaymentIntentStatusAwaitingPayment PaymentIntentStatus = "AWAITING_PAYMENT"
	PaymentIntentStatusSucceeded       PaymentIntentStatus = "SUCCEEDED"
	PaymentIntentStatusExpired         PaymentIntentStatus = "EXPIRED"
)

// AssetType classifies whether an asset is native to its chain or a token.
type AssetType string

const (
	AssetTypeNative AssetType = "NATIVE"
	AssetTypeToken  AssetType = "TOKEN"
)

// AssetStatus indicates platform availability of an asset.
type AssetStatus string

const (
	AssetStatusActive     AssetStatus = "ACTIVE"
	AssetStatusDisabled   AssetStatus = "DISABLED"
	AssetStatusDeprecated AssetStatus = "DEPRECATED"
)

// Money holds exact REST monetary values without floating-point rounding.
type Money struct {
	Currency  string `json:"currency"`
	Decimals  int    `json:"decimals"`
	Atomic    string `json:"atomic"`
	Formatted string `json:"formatted"`
	Display   string `json:"display"`
}

// WebhookMoney holds exact webhook monetary values emitted by webhook-service.
type WebhookMoney struct {
	Atomic    string  `json:"atomic"`
	Decimals  int     `json:"decimals"`
	Formatted *string `json:"formatted,omitempty"`
}

type CryptoAddress struct {
	Address     string  `json:"address"`
	ExplorerURL *string `json:"explorer_url,omitempty"`
}

type CryptoTransactionHash struct {
	Hash        string  `json:"hash"`
	ExplorerURL *string `json:"explorer_url,omitempty"`
}

type ExchangeRate struct {
	Rate         string `json:"rate"`
	FromCurrency string `json:"from_currency"`
	ToCurrency   string `json:"to_currency"`
}

type StoreBranding struct {
	ID          string  `json:"id"`
	DisplayName string  `json:"display_name"`
	LogoURL     *string `json:"logo_url,omitempty"`
}

type ConfirmationDetails struct {
	Required int64 `json:"required"`
	Received int64 `json:"received"`
}

type InvoiceAmounts struct {
	Pricing *Money `json:"pricing,omitempty"`
	Payable *Money `json:"payable,omitempty"`
	Paid    *Money `json:"paid,omitempty"`
	Due     *Money `json:"due,omitempty"`
}

type InvoicePaymentIntent struct {
	ID          string  `json:"id"`
	ExternalID  *string `json:"external_id,omitempty"`
	RedirectURL *string `json:"redirect_url,omitempty"`
}

type InvoiceTransaction struct {
	TransactionID *CryptoTransactionHash `json:"transaction_id,omitempty"`
	BlockNumber   int64                  `json:"block_number"`
	Amount        *Money                 `json:"amount,omitempty"`
	FromAddress   *CryptoAddress         `json:"from_address,omitempty"`
	CreatedAt     *string                `json:"created_at,omitempty"`
}

type Invoice struct {
	ID               string                   `json:"id"`
	StoreID          string                   `json:"store_id"`
	PaymentIntent    *InvoicePaymentIntent    `json:"payment_intent,omitempty"`
	Address          *CryptoAddress           `json:"address,omitempty"`
	Amounts          *InvoiceAmounts          `json:"amounts,omitempty"`
	ExchangeRate     *ExchangeRate            `json:"exchange_rate,omitempty"`
	Status           InvoiceStatus            `json:"status"`
	AdditionalStatus *InvoiceAdditionalStatus `json:"additional_status,omitempty"`
	AssetID          AssetID                  `json:"asset_id"`
	NetworkID        NetworkID                `json:"network_id"`
	CreatedAt        *string                  `json:"created_at,omitempty"`
	ExpiresAt        *string                  `json:"expires_at,omitempty"`
	Transactions     []InvoiceTransaction     `json:"transactions"`
	Confirmations    *ConfirmationDetails     `json:"confirmations,omitempty"`
	CheckoutURL      string                   `json:"checkout_url"`
	Store            *StoreBranding           `json:"store,omitempty"`
}

type CreateInvoiceParams struct {
	PricingAmount   string    `json:"pricing_amount"`
	PricingCurrency string    `json:"pricing_currency"`
	AssetID         AssetID   `json:"asset_id"`
	NetworkID       NetworkID `json:"network_id"`
	RedirectURL     *string   `json:"redirect_url,omitempty"`
	ExternalID      *string   `json:"external_id,omitempty"`
}

type InvoiceRealtimeEvent struct {
	InvoiceID        string                   `json:"invoice_id"`
	Status           InvoiceStatus            `json:"status"`
	AdditionalStatus *InvoiceAdditionalStatus `json:"additional_status,omitempty"`
	PaidAmount       *Money                   `json:"paid_amount,omitempty"`
	RemainingAmount  *Money                   `json:"remaining_amount,omitempty"`
	Timestamp        *string                  `json:"timestamp,omitempty"`
}

type PaymentIntent struct {
	ID              string              `json:"id"`
	StoreID         string              `json:"store_id"`
	ExternalID      *string             `json:"external_id,omitempty"`
	PricingAmount   *Money              `json:"pricing_amount,omitempty"`
	PricingCurrency string              `json:"pricing_currency"`
	RedirectURL     *string             `json:"redirect_url,omitempty"`
	CreatedAt       *string             `json:"created_at,omitempty"`
	ExpiresAt       *string             `json:"expires_at,omitempty"`
	Status          PaymentIntentStatus `json:"status"`
	CheckoutURL     string              `json:"checkout_url"`
	PaymentTitle    *string             `json:"payment_title,omitempty"`
	Description     *string             `json:"description,omitempty"`
	Store           *StoreBranding      `json:"store,omitempty"`
}

type CreatePaymentIntentParams struct {
	PricingCurrency string  `json:"pricing_currency"`
	PricingAmount   string  `json:"pricing_amount"`
	ExternalID      *string `json:"external_id,omitempty"`
	RedirectURL     *string `json:"redirect_url,omitempty"`
	PaymentTitle    *string `json:"payment_title,omitempty"`
	Description     *string `json:"description,omitempty"`
}

type CreateInvoiceForPaymentIntentParams struct {
	AssetID   AssetID   `json:"asset_id"`
	NetworkID NetworkID `json:"network_id"`
}

type Asset struct {
	ID     AssetID     `json:"id"`
	Symbol string      `json:"symbol"`
	Name   string      `json:"name"`
	Type   AssetType   `json:"type"`
	Status AssetStatus `json:"status"`
	Logo   string      `json:"logo"`
}

type ListAssetsResponse struct {
	Assets []Asset `json:"assets"`
}

type StoreAsset struct {
	AssetID   AssetID   `json:"asset_id"`
	NetworkID NetworkID `json:"network_id"`
}

type ListStoreAssetsResponse struct {
	StoreAssets []StoreAsset `json:"store_assets"`
}
