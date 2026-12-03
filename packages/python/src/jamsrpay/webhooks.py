from __future__ import annotations

import hashlib
import hmac
import json
import math
import re
import time
from dataclasses import dataclass
from typing import Any, Mapping, Optional, Sequence, Union

from .errors import JamsrPayConfigError, JamsrPayWebhookError
from .types import (
    InvoiceConfirmationStartedWebhookData,
    InvoiceCreatedWebhookData,
    InvoiceExpiredWebhookData,
    InvoicePaidWebhookData,
    InvoicePaymentDetectedWebhookData,
    WebhookEvent,
    WebhookEventData,
    WebhookMoney,
)

DEFAULT_WEBHOOK_TOLERANCE_SECONDS = 300
_HEX_64_RE = re.compile(r"^[0-9a-fA-F]{64}$")

WebhookHeaderSource = Union[str, Mapping[str, Union[str, Sequence[str]]]]


@dataclass(frozen=True)
class ParsedWebhookSignature:
    timestamp: int
    signatures: list[str]


def _extract_signature_header(source: WebhookHeaderSource) -> str:
    if isinstance(source, str):
        return source.strip()
    if isinstance(source, Mapping):
        for key, value in source.items():
            if key.lower() == "webhook-signature":
                if isinstance(value, str):
                    return value.strip()
                if isinstance(value, Sequence) and value and isinstance(value[0], str):
                    return value[0].strip()
    return ""


def parse_webhook_signature_header(header_value: str) -> ParsedWebhookSignature:
    trimmed = header_value.strip()
    if not trimmed:
        raise JamsrPayWebhookError(
            "Missing Webhook-Signature header.",
            "WEBHOOK_SIGNATURE_MISSING",
        )

    timestamp: Optional[int] = None
    signatures: list[str] = []

    for part in trimmed.split(","):
        if "=" not in part:
            continue
        key, val = part.split("=", 1)
        key = key.strip()
        val = val.strip()
        if key == "t" and val.isdigit():
            timestamp = int(val)
        elif key == "v1" and _HEX_64_RE.match(val):
            signatures.append(val.lower())

    if timestamp is None or not signatures:
        raise JamsrPayWebhookError(
            "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.",
            "WEBHOOK_SIGNATURE_INVALID_FORMAT",
        )

    return ParsedWebhookSignature(timestamp=timestamp, signatures=signatures)


def _to_bytes(raw_body: Union[bytes, bytearray, str]) -> bytes:
    if isinstance(raw_body, (bytes, bytearray)):
        return bytes(raw_body)
    return raw_body.encode("utf-8")


def sign_webhook_payload(
    *,
    raw_body: Union[bytes, bytearray, str],
    secret: str,
    timestamp: Optional[int] = None,
) -> str:
    """Computes `Webhook-Signature` (`t={ts},v1={hex}`) over `{ts}.{raw_body}`."""
    if not secret:
        raise JamsrPayConfigError("Webhook secret cannot be empty.")
    ts = int(time.time()) if timestamp is None else int(timestamp)
    body_bytes = _to_bytes(raw_body)
    signed_payload = f"{ts}.".encode("utf-8") + body_bytes
    digest = hmac.new(secret.encode("utf-8"), signed_payload, hashlib.sha256).hexdigest()
    return f"t={ts},v1={digest}"


def verify_webhook_signature(
    raw_body: Union[bytes, bytearray, str],
    headers_or_signature: WebhookHeaderSource,
    secret: str,
    *,
    tolerance_seconds: int = DEFAULT_WEBHOOK_TOLERANCE_SECONDS,
    now_timestamp: Optional[int] = None,
) -> ParsedWebhookSignature:
    """Verifies HMAC-SHA256 `Webhook-Signature` against the exact raw HTTP body bytes."""
    if not secret:
        raise JamsrPayConfigError("Webhook secret cannot be empty.")
    if (
        isinstance(tolerance_seconds, bool)
        or not isinstance(tolerance_seconds, (int, float))
        or not math.isfinite(tolerance_seconds)
        or tolerance_seconds < 0
    ):
        raise JamsrPayConfigError(
            "tolerance_seconds must be a non-negative finite number."
        )

    header_value = _extract_signature_header(headers_or_signature)
    parsed = parse_webhook_signature_header(header_value)

    if tolerance_seconds > 0:
        now_ts = int(time.time()) if now_timestamp is None else int(now_timestamp)
        if abs(now_ts - parsed.timestamp) > tolerance_seconds:
            raise JamsrPayWebhookError(
                f"Webhook timestamp {parsed.timestamp} is outside the {tolerance_seconds}s tolerance window (now={now_ts}).",
                "WEBHOOK_TIMESTAMP_EXPIRED",
            )

    body_bytes = _to_bytes(raw_body)
    signed_payload = f"{parsed.timestamp}.".encode("utf-8") + body_bytes
    expected = hmac.new(
        secret.encode("utf-8"),
        signed_payload,
        hashlib.sha256,
    ).hexdigest()

    for candidate in parsed.signatures:
        if hmac.compare_digest(expected, candidate):
            return parsed

    raise JamsrPayWebhookError(
        "Webhook signature verification failed for all provided v1 signatures.",
        "WEBHOOK_SIGNATURE_MISMATCH",
    )


def _parse_webhook_event_data(event_type: str, data: Mapping[str, Any]) -> WebhookEventData:
    if event_type == "invoice.created":
        return InvoiceCreatedWebhookData(
            invoice_id=str(data["invoice_id"]),
            store_id=str(data["store_id"]),
            address=str(data["address"]),
            payable_amount=WebhookMoney.from_dict(data["payable_amount"]),
            payment_asset_id=str(data["payment_asset_id"]),
            expires_at=str(data["expires_at"]),
        )
    if event_type == "invoice.payment_detected":
        return InvoicePaymentDetectedWebhookData(
            invoice_id=str(data["invoice_id"]),
            store_id=str(data["store_id"]),
            paid_amount=WebhookMoney.from_dict(data["paid_amount"]),
            remaining_amount=WebhookMoney.from_dict(data["remaining_amount"]),
            status=str(data["status"]),
            additional_status=data.get("additional_status"),
        )
    if event_type == "invoice.confirmation_started":
        return InvoiceConfirmationStartedWebhookData(
            invoice_id=str(data["invoice_id"]),
            store_id=str(data["store_id"]),
        )
    if event_type == "invoice.paid":
        return InvoicePaidWebhookData(
            invoice_id=str(data["invoice_id"]),
            store_id=str(data["store_id"]),
            paid_amount=WebhookMoney.from_dict(data["paid_amount"]),
            status=str(data["status"]),
            additional_status=data.get("additional_status"),
        )
    if event_type == "invoice.expired":
        return InvoiceExpiredWebhookData(
            invoice_id=str(data["invoice_id"]),
            store_id=str(data["store_id"]),
        )
    raise JamsrPayWebhookError(
        f"Unsupported webhook event type: {event_type!r}.",
        "WEBHOOK_INVALID_PAYLOAD",
    )


def construct_webhook_event(
    raw_body: Union[bytes, bytearray, str],
    headers_or_signature: WebhookHeaderSource,
    secret: str,
    *,
    tolerance_seconds: int = DEFAULT_WEBHOOK_TOLERANCE_SECONDS,
    now_timestamp: Optional[int] = None,
) -> WebhookEvent:
    """Verifies `Webhook-Signature` and parses the JSON body into a typed `WebhookEvent`."""
    verify_webhook_signature(
        raw_body,
        headers_or_signature,
        secret,
        tolerance_seconds=tolerance_seconds,
        now_timestamp=now_timestamp,
    )

    body_bytes = _to_bytes(raw_body)
    try:
        parsed = json.loads(body_bytes.decode("utf-8"))
    except (UnicodeDecodeError, json.JSONDecodeError) as exc:
        raise JamsrPayWebhookError(
            f"Webhook body is not valid JSON: {exc}",
            "WEBHOOK_INVALID_PAYLOAD",
        ) from exc

    if (
        not isinstance(parsed, dict)
        or not isinstance(parsed.get("type"), str)
        or not isinstance(parsed.get("data"), dict)
    ):
        raise JamsrPayWebhookError(
            "Webhook JSON payload does not match expected `{ type, data }` event structure.",
            "WEBHOOK_INVALID_PAYLOAD",
        )

    try:
        typed_data = _parse_webhook_event_data(parsed["type"], parsed["data"])
    except JamsrPayWebhookError:
        raise
    except (KeyError, TypeError, ValueError) as exc:
        raise JamsrPayWebhookError(
            f"Malformed webhook event data fields: {exc}",
            "WEBHOOK_INVALID_PAYLOAD",
        ) from exc

    return WebhookEvent(type=parsed["type"], data=typed_data, raw=parsed)


class WebhooksHelper:
    """Namespace attached as `client.webhooks`."""

    parse_header = staticmethod(parse_webhook_signature_header)
    sign_payload = staticmethod(sign_webhook_payload)
    verify_signature = staticmethod(verify_webhook_signature)
    construct_event = staticmethod(construct_webhook_event)


webhooks = WebhooksHelper()
