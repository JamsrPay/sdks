using System.Text.Json;
using System.Text.Json.Serialization;

namespace JamsrPay;

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum AssetId
{
    TRX, USDT, BNB, USDC, DAI, EURC, ETH, POL, BTC, LTC, SOL
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum FiatCurrencyId
{
    USD, EUR, GBP, INR, CAD, CHF, HKD, ILS, JPY, PHP
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum NetworkId
{
    TRON_MAINNET,
    TRON_NILE,
    BSC_MAINNET,
    BSC_TESTNET,
    ETH_MAINNET,
    ETH_SEPOLIA,
    POL_MAINNET,
    POL_AMOY,
    BTC_MAINNET,
    BTC_TESTNET,
    LTC_MAINNET,
    LTC_TESTNET,
    SOL_MAINNET,
    SOL_DEVNET
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum InvoiceStatus
{
    AWAITING_PAYMENT,
    PAID,
    CONFIRMING,
    EXPIRED
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum InvoiceAdditionalStatus
{
    OVERPAID,
    PARTIALLY_PAID,
    MARKED_PAID
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum PaymentIntentStatus
{
    AWAITING_PAYMENT,
    SUCCEEDED,
    EXPIRED
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum AssetType
{
    NATIVE,
    TOKEN
}

[JsonConverter(typeof(JsonStringEnumConverter))]
public enum AssetStatus
{
    ACTIVE,
    DISABLED,
    DEPRECATED
}

public sealed record Money(
    [property: JsonPropertyName("currency")] string Currency,
    [property: JsonPropertyName("decimals")] int Decimals,
    [property: JsonPropertyName("atomic")] string Atomic,
    [property: JsonPropertyName("formatted")] string Formatted,
    [property: JsonPropertyName("display")] string Display);

public sealed record WebhookMoney(
    [property: JsonPropertyName("atomic")] string Atomic,
    [property: JsonPropertyName("decimals")] int Decimals,
    [property: JsonPropertyName("formatted")] string? Formatted);

public sealed record CryptoAddress(
    [property: JsonPropertyName("address")] string Address,
    [property: JsonPropertyName("explorer_url")] string? ExplorerUrl);

public sealed record CryptoTransactionHash(
    [property: JsonPropertyName("hash")] string Hash,
    [property: JsonPropertyName("explorer_url")] string? ExplorerUrl);

public sealed record ExchangeRate(
    [property: JsonPropertyName("rate")] string Rate,
    [property: JsonPropertyName("from_currency")] string FromCurrency,
    [property: JsonPropertyName("to_currency")] string ToCurrency);

public sealed record StoreBranding(
    [property: JsonPropertyName("id")] string Id,
    [property: JsonPropertyName("display_name")] string DisplayName,
    [property: JsonPropertyName("logo_url")] string? LogoUrl);

public sealed record ConfirmationDetails(
    [property: JsonPropertyName("required")] long Required,
    [property: JsonPropertyName("received")] long Received);

public sealed record InvoiceAmounts(
    [property: JsonPropertyName("pricing")] Money? Pricing,
    [property: JsonPropertyName("payable")] Money? Payable,
    [property: JsonPropertyName("paid")] Money? Paid,
    [property: JsonPropertyName("due")] Money? Due);

public sealed record InvoicePaymentIntent(
    [property: JsonPropertyName("id")] string Id,
    [property: JsonPropertyName("external_id")] string? ExternalId,
    [property: JsonPropertyName("redirect_url")] string? RedirectUrl);

public sealed record InvoiceTransaction(
    [property: JsonPropertyName("transaction_id")] CryptoTransactionHash? TransactionId,
    [property: JsonPropertyName("block_number")] long BlockNumber,
    [property: JsonPropertyName("amount")] Money? Amount,
    [property: JsonPropertyName("from_address")] CryptoAddress? FromAddress,
    [property: JsonPropertyName("created_at")] string? CreatedAt);

public sealed record Invoice(
    [property: JsonPropertyName("id")] string Id,
    [property: JsonPropertyName("store_id")] string StoreId,
    [property: JsonPropertyName("payment_intent")] InvoicePaymentIntent? PaymentIntent,
    [property: JsonPropertyName("address")] CryptoAddress? Address,
    [property: JsonPropertyName("amounts")] InvoiceAmounts? Amounts,
    [property: JsonPropertyName("exchange_rate")] ExchangeRate? ExchangeRate,
    [property: JsonPropertyName("status")] InvoiceStatus Status,
    [property: JsonPropertyName("additional_status")] InvoiceAdditionalStatus? AdditionalStatus,
    [property: JsonPropertyName("asset_id")] AssetId AssetId,
    [property: JsonPropertyName("network_id")] NetworkId NetworkId,
    [property: JsonPropertyName("created_at")] string? CreatedAt,
    [property: JsonPropertyName("expires_at")] string? ExpiresAt,
    [property: JsonPropertyName("transactions")] IReadOnlyList<InvoiceTransaction> Transactions,
    [property: JsonPropertyName("confirmations")] ConfirmationDetails? Confirmations,
    [property: JsonPropertyName("checkout_url")] string CheckoutUrl,
    [property: JsonPropertyName("store")] StoreBranding? Store);

public sealed class CreateInvoiceRequest
{
    [JsonPropertyName("pricing_amount")]
    public required string PricingAmount { get; set; }

    [JsonPropertyName("pricing_currency")]
    public required string PricingCurrency { get; set; }

    [JsonPropertyName("asset_id")]
    public required AssetId AssetId { get; set; }

    [JsonPropertyName("network_id")]
    public required NetworkId NetworkId { get; set; }

    [JsonPropertyName("redirect_url")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? RedirectUrl { get; set; }

    [JsonPropertyName("external_id")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? ExternalId { get; set; }
}

public sealed record InvoiceRealtimeEvent(
    [property: JsonPropertyName("invoice_id")] string InvoiceId,
    [property: JsonPropertyName("status")] InvoiceStatus Status,
    [property: JsonPropertyName("additional_status")] InvoiceAdditionalStatus? AdditionalStatus,
    [property: JsonPropertyName("paid_amount")] Money? PaidAmount,
    [property: JsonPropertyName("remaining_amount")] Money? RemainingAmount,
    [property: JsonPropertyName("timestamp")] string? Timestamp);

public sealed record PaymentIntent(
    [property: JsonPropertyName("id")] string Id,
    [property: JsonPropertyName("store_id")] string StoreId,
    [property: JsonPropertyName("external_id")] string? ExternalId,
    [property: JsonPropertyName("pricing_amount")] Money? PricingAmount,
    [property: JsonPropertyName("pricing_currency")] string PricingCurrency,
    [property: JsonPropertyName("redirect_url")] string? RedirectUrl,
    [property: JsonPropertyName("created_at")] string? CreatedAt,
    [property: JsonPropertyName("expires_at")] string? ExpiresAt,
    [property: JsonPropertyName("status")] PaymentIntentStatus Status,
    [property: JsonPropertyName("checkout_url")] string CheckoutUrl,
    [property: JsonPropertyName("payment_title")] string? PaymentTitle,
    [property: JsonPropertyName("description")] string? Description,
    [property: JsonPropertyName("store")] StoreBranding? Store);

public sealed class CreatePaymentIntentRequest
{
    [JsonPropertyName("pricing_currency")]
    public required string PricingCurrency { get; set; }

    [JsonPropertyName("pricing_amount")]
    public required string PricingAmount { get; set; }

    [JsonPropertyName("external_id")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? ExternalId { get; set; }

    [JsonPropertyName("redirect_url")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? RedirectUrl { get; set; }

    [JsonPropertyName("payment_title")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? PaymentTitle { get; set; }

    [JsonPropertyName("description")]
    [JsonIgnore(Condition = JsonIgnoreCondition.WhenWritingNull)]
    public string? Description { get; set; }
}

public sealed class CreateInvoiceForPaymentIntentRequest
{
    [JsonPropertyName("asset_id")]
    public required AssetId AssetId { get; set; }

    [JsonPropertyName("network_id")]
    public required NetworkId NetworkId { get; set; }
}

public sealed record Asset(
    [property: JsonPropertyName("id")] AssetId Id,
    [property: JsonPropertyName("symbol")] string Symbol,
    [property: JsonPropertyName("name")] string Name,
    [property: JsonPropertyName("type")] AssetType Type,
    [property: JsonPropertyName("status")] AssetStatus Status,
    [property: JsonPropertyName("logo")] string Logo);

public sealed record ListAssetsResponse(
    [property: JsonPropertyName("assets")] IReadOnlyList<Asset> Assets);

public sealed record StoreAsset(
    [property: JsonPropertyName("asset_id")] AssetId AssetId,
    [property: JsonPropertyName("network_id")] NetworkId NetworkId);

public sealed record ListStoreAssetsResponse(
    [property: JsonPropertyName("store_assets")] IReadOnlyList<StoreAsset> StoreAssets);

public sealed record WebhookEvent(
    [property: JsonPropertyName("type")] string Type,
    [property: JsonPropertyName("data")] JsonElement Data);
