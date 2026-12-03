from __future__ import annotations

from dataclasses import dataclass, field
from decimal import Decimal
from enum import Enum
from typing import Any, Mapping, Optional, Union


class AssetId(str, Enum):
    TRX = "TRX"
    USDT = "USDT"
    BNB = "BNB"
    USDC = "USDC"
    DAI = "DAI"
    EURC = "EURC"
    ETH = "ETH"
    POL = "POL"
    BTC = "BTC"
    LTC = "LTC"
    SOL = "SOL"


class FiatCurrencyId(str, Enum):
    USD = "USD"
    EUR = "EUR"
    GBP = "GBP"
    INR = "INR"
    CAD = "CAD"
    CHF = "CHF"
    HKD = "HKD"
    ILS = "ILS"
    JPY = "JPY"
    PHP = "PHP"


PricingCurrency = Union[FiatCurrencyId, AssetId, str]


class NetworkId(str, Enum):
    TRON_MAINNET = "TRON_MAINNET"
    TRON_NILE = "TRON_NILE"
    BSC_MAINNET = "BSC_MAINNET"
    BSC_TESTNET = "BSC_TESTNET"
    ETH_MAINNET = "ETH_MAINNET"
    ETH_SEPOLIA = "ETH_SEPOLIA"
    POL_MAINNET = "POL_MAINNET"
    POL_AMOY = "POL_AMOY"
    BTC_MAINNET = "BTC_MAINNET"
    BTC_TESTNET = "BTC_TESTNET"
    LTC_MAINNET = "LTC_MAINNET"
    LTC_TESTNET = "LTC_TESTNET"
    SOL_MAINNET = "SOL_MAINNET"
    SOL_DEVNET = "SOL_DEVNET"


class InvoiceStatus(str, Enum):
    AWAITING_PAYMENT = "AWAITING_PAYMENT"
    PAID = "PAID"
    CONFIRMING = "CONFIRMING"
    EXPIRED = "EXPIRED"


class InvoiceAdditionalStatus(str, Enum):
    OVERPAID = "OVERPAID"
    PARTIALLY_PAID = "PARTIALLY_PAID"
    MARKED_PAID = "MARKED_PAID"


class PaymentIntentStatus(str, Enum):
    AWAITING_PAYMENT = "AWAITING_PAYMENT"
    SUCCEEDED = "SUCCEEDED"
    EXPIRED = "EXPIRED"


class AssetType(str, Enum):
    NATIVE = "NATIVE"
    TOKEN = "TOKEN"


class AssetStatus(str, Enum):
    ACTIVE = "ACTIVE"
    DISABLED = "DISABLED"
    DEPRECATED = "DEPRECATED"


def _enum_val(v: Any) -> str:
    return v.value if isinstance(v, Enum) else str(v)


@dataclass(frozen=True)
class Money:
    currency: str
    decimals: int
    atomic: str
    formatted: str
    display: str

    def as_decimal(self) -> Decimal:
        """Exact Decimal parsed from `formatted`."""
        return Decimal(self.formatted)

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> Money:
        return cls(
            currency=str(data["currency"]),
            decimals=int(data["decimals"]),
            atomic=str(data["atomic"]),
            formatted=str(data["formatted"]),
            display=str(data["display"]),
        )


@dataclass(frozen=True)
class WebhookMoney:
    atomic: str
    decimals: int
    formatted: Optional[str] = None

    def as_decimal(self) -> Decimal:
        """Exact Decimal parsed from `formatted` or computed from `atomic` and `decimals`."""
        if self.formatted is not None:
            return Decimal(self.formatted)
        return Decimal(self.atomic).scaleb(-self.decimals)

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> WebhookMoney:
        raw_fmt = data.get("formatted")
        return cls(
            atomic=str(data["atomic"]),
            decimals=int(data["decimals"]),
            formatted=str(raw_fmt) if raw_fmt is not None else None,
        )


@dataclass(frozen=True)
class CryptoAddress:
    address: str
    explorer_url: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> CryptoAddress:
        return cls(
            address=str(data["address"]),
            explorer_url=data.get("explorer_url"),
        )


@dataclass(frozen=True)
class CryptoTransactionHash:
    hash: str
    explorer_url: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> CryptoTransactionHash:
        return cls(
            hash=str(data["hash"]),
            explorer_url=data.get("explorer_url"),
        )


@dataclass(frozen=True)
class ExchangeRate:
    rate: str
    from_currency: str
    to_currency: str

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> ExchangeRate:
        return cls(
            rate=str(data["rate"]),
            from_currency=str(data["from_currency"]),
            to_currency=str(data["to_currency"]),
        )


@dataclass(frozen=True)
class StoreBranding:
    id: str
    display_name: str
    logo_url: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> StoreBranding:
        return cls(
            id=str(data["id"]),
            display_name=str(data["display_name"]),
            logo_url=data.get("logo_url"),
        )


@dataclass(frozen=True)
class ConfirmationDetails:
    required: int
    received: int

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> ConfirmationDetails:
        return cls(required=int(data["required"]), received=int(data["received"]))


@dataclass(frozen=True)
class InvoiceAmounts:
    pricing: Optional[Money] = None
    payable: Optional[Money] = None
    paid: Optional[Money] = None
    due: Optional[Money] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> InvoiceAmounts:
        return cls(
            pricing=Money.from_dict(data["pricing"]) if data.get("pricing") else None,
            payable=Money.from_dict(data["payable"]) if data.get("payable") else None,
            paid=Money.from_dict(data["paid"]) if data.get("paid") else None,
            due=Money.from_dict(data["due"]) if data.get("due") else None,
        )


@dataclass(frozen=True)
class InvoicePaymentIntent:
    id: str
    external_id: Optional[str] = None
    redirect_url: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> InvoicePaymentIntent:
        return cls(
            id=str(data["id"]),
            external_id=data.get("external_id"),
            redirect_url=data.get("redirect_url"),
        )


@dataclass(frozen=True)
class InvoiceTransaction:
    block_number: int
    transaction_id: Optional[CryptoTransactionHash] = None
    amount: Optional[Money] = None
    from_address: Optional[CryptoAddress] = None
    created_at: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> InvoiceTransaction:
        return cls(
            block_number=int(data["block_number"]),
            transaction_id=(
                CryptoTransactionHash.from_dict(data["transaction_id"])
                if data.get("transaction_id")
                else None
            ),
            amount=Money.from_dict(data["amount"]) if data.get("amount") else None,
            from_address=(
                CryptoAddress.from_dict(data["from_address"])
                if data.get("from_address")
                else None
            ),
            created_at=data.get("created_at"),
        )


@dataclass(frozen=True)
class Invoice:
    id: str
    store_id: str
    status: str
    asset_id: str
    network_id: str
    checkout_url: str
    payment_intent: Optional[InvoicePaymentIntent] = None
    address: Optional[CryptoAddress] = None
    amounts: Optional[InvoiceAmounts] = None
    exchange_rate: Optional[ExchangeRate] = None
    additional_status: Optional[str] = None
    created_at: Optional[str] = None
    expires_at: Optional[str] = None
    transactions: list[InvoiceTransaction] = field(default_factory=list)
    confirmations: Optional[ConfirmationDetails] = None
    store: Optional[StoreBranding] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> Invoice:
        return cls(
            id=str(data["id"]),
            store_id=str(data["store_id"]),
            status=str(data["status"]),
            asset_id=str(data["asset_id"]),
            network_id=str(data["network_id"]),
            checkout_url=str(data["checkout_url"]),
            payment_intent=(
                InvoicePaymentIntent.from_dict(data["payment_intent"])
                if data.get("payment_intent")
                else None
            ),
            address=(
                CryptoAddress.from_dict(data["address"])
                if data.get("address")
                else None
            ),
            amounts=(
                InvoiceAmounts.from_dict(data["amounts"])
                if data.get("amounts")
                else None
            ),
            exchange_rate=(
                ExchangeRate.from_dict(data["exchange_rate"])
                if data.get("exchange_rate")
                else None
            ),
            additional_status=data.get("additional_status"),
            created_at=data.get("created_at"),
            expires_at=data.get("expires_at"),
            transactions=[
                InvoiceTransaction.from_dict(tx) for tx in data.get("transactions", [])
            ],
            confirmations=(
                ConfirmationDetails.from_dict(data["confirmations"])
                if data.get("confirmations")
                else None
            ),
            store=(
                StoreBranding.from_dict(data["store"]) if data.get("store") else None
            ),
        )


@dataclass(frozen=True)
class InvoiceRealtimeEvent:
    invoice_id: str
    status: str
    additional_status: Optional[str] = None
    paid_amount: Optional[Money] = None
    remaining_amount: Optional[Money] = None
    timestamp: Optional[str] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> InvoiceRealtimeEvent:
        return cls(
            invoice_id=str(data["invoice_id"]),
            status=str(data["status"]),
            additional_status=data.get("additional_status"),
            paid_amount=(
                Money.from_dict(data["paid_amount"])
                if data.get("paid_amount")
                else None
            ),
            remaining_amount=(
                Money.from_dict(data["remaining_amount"])
                if data.get("remaining_amount")
                else None
            ),
            timestamp=data.get("timestamp"),
        )


@dataclass(frozen=True)
class PaymentIntent:
    id: str
    store_id: str
    pricing_currency: str
    status: str
    checkout_url: str
    external_id: Optional[str] = None
    pricing_amount: Optional[Money] = None
    redirect_url: Optional[str] = None
    created_at: Optional[str] = None
    expires_at: Optional[str] = None
    payment_title: Optional[str] = None
    description: Optional[str] = None
    store: Optional[StoreBranding] = None

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> PaymentIntent:
        return cls(
            id=str(data["id"]),
            store_id=str(data["store_id"]),
            pricing_currency=str(data["pricing_currency"]),
            status=str(data["status"]),
            checkout_url=str(data["checkout_url"]),
            external_id=data.get("external_id"),
            pricing_amount=(
                Money.from_dict(data["pricing_amount"])
                if data.get("pricing_amount")
                else None
            ),
            redirect_url=data.get("redirect_url"),
            created_at=data.get("created_at"),
            expires_at=data.get("expires_at"),
            payment_title=data.get("payment_title"),
            description=data.get("description"),
            store=(
                StoreBranding.from_dict(data["store"]) if data.get("store") else None
            ),
        )


@dataclass(frozen=True)
class Asset:
    id: str
    symbol: str
    name: str
    type: str
    status: str
    logo: str

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> Asset:
        return cls(
            id=str(data["id"]),
            symbol=str(data["symbol"]),
            name=str(data["name"]),
            type=str(data["type"]),
            status=str(data["status"]),
            logo=str(data["logo"]),
        )


@dataclass(frozen=True)
class StoreAsset:
    asset_id: str
    network_id: str

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> StoreAsset:
        return cls(
            asset_id=str(data["asset_id"]),
            network_id=str(data["network_id"]),
        )


@dataclass(frozen=True)
class InvoiceCreatedWebhookData:
    invoice_id: str
    store_id: str
    address: str
    payable_amount: WebhookMoney
    payment_asset_id: str
    expires_at: str


@dataclass(frozen=True)
class InvoicePaymentDetectedWebhookData:
    invoice_id: str
    store_id: str
    paid_amount: WebhookMoney
    remaining_amount: WebhookMoney
    status: str
    additional_status: Optional[str] = None


@dataclass(frozen=True)
class InvoiceConfirmationStartedWebhookData:
    invoice_id: str
    store_id: str


@dataclass(frozen=True)
class InvoicePaidWebhookData:
    invoice_id: str
    store_id: str
    paid_amount: WebhookMoney
    status: str
    additional_status: Optional[str] = None


@dataclass(frozen=True)
class InvoiceExpiredWebhookData:
    invoice_id: str
    store_id: str


WebhookEventData = Union[
    InvoiceCreatedWebhookData,
    InvoicePaymentDetectedWebhookData,
    InvoiceConfirmationStartedWebhookData,
    InvoicePaidWebhookData,
    InvoiceExpiredWebhookData,
]


@dataclass(frozen=True)
class WebhookEvent:
    type: str
    data: WebhookEventData
    raw: dict[str, Any] = field(repr=False)
