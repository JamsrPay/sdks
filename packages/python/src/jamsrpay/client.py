from __future__ import annotations

import time
from typing import Any, Callable, Mapping, Optional

from .config import (
    DEFAULT_MAX_RETRIES,
    DEFAULT_TIMEOUT_SECONDS,
    SyncTransport,
    resolve_client_config,
)
from .http import HttpClient
from .resources.assets import AssetsResource, AsyncAssetsResource
from .resources.invoices import AsyncInvoicesResource, InvoicesResource
from .resources.payment_intents import AsyncPaymentIntentsResource, PaymentIntentsResource
from .resources.store_assets import AsyncStoreAssetsResource, StoreAssetsResource
from .webhooks import webhooks


class JamsrPay:
    """Synchronous JamsrPay API client."""

    def __init__(
        self,
        *,
        api_key: Optional[str] = None,
        environment: Optional[str] = None,
        base_url: Optional[str] = None,
        timeout_seconds: float = DEFAULT_TIMEOUT_SECONDS,
        max_retries: int = DEFAULT_MAX_RETRIES,
        auto_idempotency: bool = True,
        default_headers: Optional[Mapping[str, str]] = None,
        user_agent: Optional[str] = None,
        transport: Optional[SyncTransport] = None,
        sleep_fn: Callable[[float], Any] = time.sleep,
    ) -> None:
        resolved = resolve_client_config(
            api_key=api_key,
            environment=environment,
            base_url=base_url,
            timeout_seconds=timeout_seconds,
            max_retries=max_retries,
            auto_idempotency=auto_idempotency,
            default_headers=default_headers,
            user_agent=user_agent,
        )
        self.environment = resolved.environment
        self.base_url = resolved.base_url
        self.webhooks = webhooks

        http = HttpClient(resolved, transport=transport, sleep_fn=sleep_fn)
        self.invoices = InvoicesResource(http)
        self.payment_intents = PaymentIntentsResource(http)
        self.assets = AssetsResource(http)
        self.store_assets = StoreAssetsResource(http)

    def __enter__(self) -> JamsrPay:
        return self

    def __exit__(self, *_args: object) -> None:
        return None


class AsyncJamsrPay:
    """Asynchronous JamsrPay API client compatible with `asyncio`."""

    def __init__(
        self,
        *,
        api_key: Optional[str] = None,
        environment: Optional[str] = None,
        base_url: Optional[str] = None,
        timeout_seconds: float = DEFAULT_TIMEOUT_SECONDS,
        max_retries: int = DEFAULT_MAX_RETRIES,
        auto_idempotency: bool = True,
        default_headers: Optional[Mapping[str, str]] = None,
        user_agent: Optional[str] = None,
        transport: Optional[SyncTransport] = None,
        sleep_fn: Callable[[float], Any] = time.sleep,
    ) -> None:
        self._sync = JamsrPay(
            api_key=api_key,
            environment=environment,
            base_url=base_url,
            timeout_seconds=timeout_seconds,
            max_retries=max_retries,
            auto_idempotency=auto_idempotency,
            default_headers=default_headers,
            user_agent=user_agent,
            transport=transport,
            sleep_fn=sleep_fn,
        )
        self.environment = self._sync.environment
        self.base_url = self._sync.base_url
        self.webhooks = webhooks
        self.invoices = AsyncInvoicesResource(self._sync.invoices)
        self.payment_intents = AsyncPaymentIntentsResource(self._sync.payment_intents)
        self.assets = AsyncAssetsResource(self._sync.assets)
        self.store_assets = AsyncStoreAssetsResource(self._sync.store_assets)

    async def __aenter__(self) -> AsyncJamsrPay:
        return self

    async def __aexit__(self, *_args: object) -> None:
        return None
