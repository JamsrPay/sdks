from __future__ import annotations

import asyncio
from typing import Optional

from ..config import RequestOptions
from ..http import HttpClient, require_path_param
from ..types import StoreAsset


class StoreAssetsResource:
    """Synchronous store-enabled payment asset and network pair lookup."""

    def __init__(self, http: HttpClient) -> None:
        self._http = http

    def list(
        self,
        store_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> list[StoreAsset]:
        encoded = require_path_param(store_id, "store_id")
        data = self._http.request_json(
            method="GET",
            path=f"/v1/store-assets/{encoded}",
            requires_auth=False,
            options=options,
        )
        return [StoreAsset.from_dict(item) for item in data.get("store_assets", [])]


class AsyncStoreAssetsResource:
    """Asynchronous store-enabled payment asset and network pair lookup."""

    def __init__(self, sync_resource: StoreAssetsResource) -> None:
        self._sync = sync_resource

    async def list(
        self,
        store_id: str,
        *,
        options: Optional[RequestOptions] = None,
    ) -> list[StoreAsset]:
        return await asyncio.to_thread(self._sync.list, store_id, options=options)
