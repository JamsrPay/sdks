from __future__ import annotations

import asyncio
from typing import Any, Optional

from ..config import RequestOptions
from ..http import HttpClient, require_path_param
from ..types import Asset, AssetId, _enum_val


class AssetsResource:
    """Synchronous platform cryptocurrency asset discovery."""

    def __init__(self, http: HttpClient) -> None:
        self._http = http

    def list(self, *, options: Optional[RequestOptions] = None) -> list[Asset]:
        data = self._http.request_json(
            method="GET",
            path="/v1/assets",
            requires_auth=False,
            options=options,
        )
        return [Asset.from_dict(item) for item in data.get("assets", [])]

    def get(
        self,
        asset_id: AssetId,
        *,
        options: Optional[RequestOptions] = None,
    ) -> Asset:
        encoded = require_path_param(_enum_val(asset_id), "asset_id")
        data = self._http.request_json(
            method="GET",
            path=f"/v1/assets/{encoded}",
            requires_auth=False,
            options=options,
        )
        return Asset.from_dict(data)


class AsyncAssetsResource:
    """Asynchronous platform cryptocurrency asset discovery."""

    def __init__(self, sync_resource: AssetsResource) -> None:
        self._sync = sync_resource

    async def list(self, *, options: Optional[RequestOptions] = None) -> list[Asset]:
        return await asyncio.to_thread(self._sync.list, options=options)

    async def get(
        self,
        asset_id: AssetId,
        *,
        options: Optional[RequestOptions] = None,
    ) -> Asset:
        return await asyncio.to_thread(self._sync.get, asset_id, options=options)
