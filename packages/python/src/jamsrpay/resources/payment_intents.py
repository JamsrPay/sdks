from __future__ import annotations

import asyncio
from typing import Any, Optional

from ..config import RequestOptions
from ..http import HttpClient, require_path_param
from ..types import Invoice, PaymentIntent, _enum_val


class PaymentIntentsResource:
    """Synchronous checkout payment intent operations."""

    def __init__(self, http: HttpClient) -> None:
        self._http = http

    def create(
        self,
        *,
        pricing_amount: str,
        pricing_currency: Any,
        external_id: Optional[str] = None,
        redirect_url: Optional[str] = None,
        payment_title: Optional[str] = None,
        description: Optional[str] = None,
        options: Optional[RequestOptions] = None,
    ) -> PaymentIntent:
        payload: dict[str, Any] = {
            "pricing_amount": pricing_amount,
            "pricing_currency": _enum_val(pricing_currency),
        }
        if external_id is not None:
            payload["external_id"] = external_id
        if redirect_url is not None:
            payload["redirect_url"] = redirect_url
        if payment_title is not None:
            payload["payment_title"] = payment_title
        if description is not None:
            payload["description"] = description

        data = self._http.request_json(
            method="POST",
            path="/v1/payment-intents",
            body=payload,
            requires_auth=True,
            supports_idempotency=True,
            options=options,
        )
        return PaymentIntent.from_dict(data)

    def get(
        self,
        payment_intent_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> PaymentIntent:
        encoded = require_path_param(payment_intent_id, "payment_intent_id")
        data = self._http.request_json(
            method="GET",
            path=f"/v1/payment-intents/{encoded}",
            requires_auth=False,
            options=options,
        )
        return PaymentIntent.from_dict(data)

    def create_invoice(
        self,
        payment_intent_id: str,
        *,
        asset_id: Any,
        network_id: Any,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        encoded = require_path_param(payment_intent_id, "payment_intent_id")
        data = self._http.request_json(
            method="POST",
            path=f"/v1/payment-intents/{encoded}/invoices",
            body={
                "asset_id": _enum_val(asset_id),
                "network_id": _enum_val(network_id),
            },
            requires_auth=False,
            supports_idempotency=True,
            options=options,
        )
        return Invoice.from_dict(data)


class AsyncPaymentIntentsResource:
    """Asynchronous checkout payment intent operations."""

    def __init__(self, sync_resource: PaymentIntentsResource) -> None:
        self._sync = sync_resource

    async def create(
        self,
        *,
        pricing_amount: str,
        pricing_currency: Any,
        external_id: Optional[str] = None,
        redirect_url: Optional[str] = None,
        payment_title: Optional[str] = None,
        description: Optional[str] = None,
        options: Optional[RequestOptions] = None,
    ) -> PaymentIntent:
        return await asyncio.to_thread(
            self._sync.create,
            pricing_amount=pricing_amount,
            pricing_currency=pricing_currency,
            external_id=external_id,
            redirect_url=redirect_url,
            payment_title=payment_title,
            description=description,
            options=options,
        )

    async def get(
        self,
        payment_intent_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> PaymentIntent:
        return await asyncio.to_thread(
            self._sync.get, payment_intent_id, options=options
        )

    async def create_invoice(
        self,
        payment_intent_id: str,
        *,
        asset_id: Any,
        network_id: Any,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        return await asyncio.to_thread(
            self._sync.create_invoice,
            payment_intent_id,
            asset_id=asset_id,
            network_id=network_id,
            options=options,
        )
