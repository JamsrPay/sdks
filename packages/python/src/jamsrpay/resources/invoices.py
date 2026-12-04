from __future__ import annotations

import asyncio
from typing import Any, AsyncIterator, Iterator, Optional

from ..config import RequestOptions
from ..http import HttpClient, require_path_param
from ..sse import iter_sse_json_stream
from ..types import (
    AssetId,
    Invoice,
    InvoiceRealtimeEvent,
    NetworkId,
    PricingCurrency,
    _enum_val,
)


def _build_create_invoice_payload(
    *,
    pricing_amount: str,
    pricing_currency: PricingCurrency,
    asset_id: AssetId,
    network_id: NetworkId,
    redirect_url: Optional[str] = None,
    external_id: Optional[str] = None,
) -> dict[str, Any]:
    payload: dict[str, Any] = {
        "pricing_amount": pricing_amount,
        "pricing_currency": _enum_val(pricing_currency),
        "asset_id": _enum_val(asset_id),
        "network_id": _enum_val(network_id),
    }
    if redirect_url is not None:
        payload["redirect_url"] = redirect_url
    if external_id is not None:
        payload["external_id"] = external_id
    return payload


class InvoicesResource:
    """Synchronous invoice operations."""

    def __init__(self, http: HttpClient) -> None:
        self._http = http

    def create(
        self,
        *,
        pricing_amount: str,
        pricing_currency: PricingCurrency,
        asset_id: AssetId,
        network_id: NetworkId,
        redirect_url: Optional[str] = None,
        external_id: Optional[str] = None,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        data = self._http.request_json(
            method="POST",
            path="/v1/invoices",
            body=_build_create_invoice_payload(
                pricing_amount=pricing_amount,
                pricing_currency=pricing_currency,
                asset_id=asset_id,
                network_id=network_id,
                redirect_url=redirect_url,
                external_id=external_id,
            ),
            requires_auth=True,
            supports_idempotency=True,
            options=options,
        )
        return Invoice.from_dict(data)

    def create_for_payment(
        self,
        payment_intent_id: str,
        *,
        asset_id: AssetId,
        network_id: NetworkId,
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

    def get(
        self,
        invoice_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        encoded = require_path_param(invoice_id, "invoice_id")
        data = self._http.request_json(
            method="GET",
            path=f"/v1/invoices/{encoded}",
            requires_auth=False,
            options=options,
        )
        return Invoice.from_dict(data)

    def stream_events(
        self,
        invoice_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> Iterator[InvoiceRealtimeEvent]:
        encoded = require_path_param(invoice_id, "invoice_id")
        stream_resp = self._http.request_stream(
            method="GET",
            path=f"/v1/invoices/{encoded}/events",
            options=options,
        )
        return iter_sse_json_stream(stream_resp, InvoiceRealtimeEvent.from_dict)


class AsyncInvoicesResource:
    """Asynchronous invoice operations backed by asyncio thread offload."""

    def __init__(self, sync_resource: InvoicesResource) -> None:
        self._sync = sync_resource

    async def create(
        self,
        *,
        pricing_amount: str,
        pricing_currency: PricingCurrency,
        asset_id: AssetId,
        network_id: NetworkId,
        redirect_url: Optional[str] = None,
        external_id: Optional[str] = None,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        return await asyncio.to_thread(
            self._sync.create,
            pricing_amount=pricing_amount,
            pricing_currency=pricing_currency,
            asset_id=asset_id,
            network_id=network_id,
            redirect_url=redirect_url,
            external_id=external_id,
            options=options,
        )

    async def create_for_payment(
        self,
        payment_intent_id: str,
        *,
        asset_id: AssetId,
        network_id: NetworkId,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        return await asyncio.to_thread(
            self._sync.create_for_payment,
            payment_intent_id,
            asset_id=asset_id,
            network_id=network_id,
            options=options,
        )

    async def get(
        self,
        invoice_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> Invoice:
        return await asyncio.to_thread(self._sync.get, invoice_id, options=options)

    async def stream_events(
        self,
        invoice_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> AsyncIterator[InvoiceRealtimeEvent]:
        iterator = await asyncio.to_thread(
            self._sync.stream_events, invoice_id, options=options
        )
        sentinel = object()
        try:
            while True:
                item = await asyncio.to_thread(next, iterator, sentinel)
                if item is sentinel:
                    break
                yield item  # type: ignore[misc]
        finally:
            close_fn = getattr(iterator, "close", None)
            if callable(close_fn):
                close_fn()
