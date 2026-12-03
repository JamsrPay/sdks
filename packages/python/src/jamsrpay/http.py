from __future__ import annotations

import json
import random
import socket
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from typing import Any, Iterator, Mapping, Optional

from .config import (
    HttpRequest,
    HttpResponse,
    RequestOptions,
    ResolvedClientConfig,
    StreamResponse,
    SyncTransport,
)
from .errors import (
    JamsrPayConfigError,
    JamsrPayNetworkError,
    is_retryable_status,
    normalize_api_error,
)

MAX_IDEMPOTENCY_KEY_LENGTH = 256
MAX_RETRY_DELAY_SECONDS = 30.0
BASE_RETRY_DELAY_SECONDS = 0.25


def require_path_param(value: str, name: str) -> str:
    trimmed = value.strip()
    if not trimmed:
        raise JamsrPayConfigError(f"{name} is required and cannot be empty.")
    return urllib.parse.quote(trimmed, safe="")


def _build_url(
    base_url: str, path: str, query: Optional[Mapping[str, Optional[str]]] = None
) -> str:
    normalized = path if path.startswith("/") else f"/{path}"
    url = f"{base_url}{normalized}"
    if query:
        filtered = {k: v for k, v in query.items() if v is not None}
        if filtered:
            url = f"{url}?{urllib.parse.urlencode(filtered)}"
    return url


def _is_timeout_error(exc: BaseException) -> bool:
    if isinstance(exc, (TimeoutError, socket.timeout)):
        return True
    if isinstance(exc, urllib.error.URLError) and isinstance(
        exc.reason, (TimeoutError, socket.timeout)
    ):
        return True
    return "timed out" in str(exc).lower()


class UrllibSyncTransport:
    """Zero-dependency HTTP transport backed by Python stdlib `urllib.request`."""

    def send(self, request: HttpRequest) -> HttpResponse:
        req = urllib.request.Request(
            url=request.url,
            data=request.body,
            headers=dict(request.headers),
            method=request.method,
        )
        try:
            with urllib.request.urlopen(req, timeout=request.timeout_seconds) as resp:
                return HttpResponse(
                    status=resp.status,
                    headers=dict(resp.headers.items()),
                    body=resp.read(),
                )
        except urllib.error.HTTPError as err:
            raw_body = err.read()
            headers = dict(err.headers.items()) if err.headers else {}
            status = err.code
            err.close()
            return HttpResponse(status=status, headers=headers, body=raw_body)
        except urllib.error.URLError as err:
            raise JamsrPayNetworkError(
                f"Network request failed ({request.method} {request.url}): {err.reason}",
                is_timeout=_is_timeout_error(err),
                cause=err,
            ) from err
        except (TimeoutError, socket.timeout, OSError) as err:
            raise JamsrPayNetworkError(
                f"Network request failed ({request.method} {request.url}): {err}",
                is_timeout=_is_timeout_error(err),
                cause=err,
            ) from err

    def stream(self, request: HttpRequest) -> StreamResponse:
        req = urllib.request.Request(
            url=request.url,
            data=request.body,
            headers=dict(request.headers),
            method=request.method,
        )
        try:
            resp = urllib.request.urlopen(req, timeout=request.timeout_seconds)
        except urllib.error.HTTPError as err:
            raw_body = err.read()
            headers = dict(err.headers.items()) if err.headers else {}
            status = err.code
            err.close()
            return StreamResponse(
                status=status,
                headers=headers,
                chunks=iter([raw_body]) if raw_body else iter(()),
            )
        except urllib.error.URLError as err:
            raise JamsrPayNetworkError(
                f"Network stream failed ({request.method} {request.url}): {err.reason}",
                is_timeout=_is_timeout_error(err),
                cause=err,
            ) from err
        except (TimeoutError, socket.timeout, OSError) as err:
            raise JamsrPayNetworkError(
                f"Network stream failed ({request.method} {request.url}): {err}",
                is_timeout=_is_timeout_error(err),
                cause=err,
            ) from err

        headers = dict(resp.headers.items())

        def iter_chunks() -> Iterator[bytes]:
            try:
                while True:
                    # Prefer readline() for SSE framing so buffered urllib sockets emit each line promptly.
                    chunk = resp.readline()
                    if not chunk:
                        break
                    yield chunk
            except (TimeoutError, socket.timeout, OSError) as exc:
                raise JamsrPayNetworkError(
                    f"SSE stream read failed: {exc}",
                    is_timeout=_is_timeout_error(exc),
                    cause=exc,
                ) from exc
            finally:
                resp.close()

        return StreamResponse(
            status=resp.status,
            headers=headers,
            chunks=iter_chunks(),
            close=resp.close,
        )


def _decode_error_body(raw_body: bytes) -> Any:
    if not raw_body:
        return None
    text = raw_body.decode("utf-8", errors="replace")
    try:
        return json.loads(text)
    except json.JSONDecodeError:
        return text


def _compute_retry_delay_seconds(attempt: int, retry_after: Optional[int]) -> float:
    if retry_after is not None and retry_after >= 0:
        return min(float(retry_after), MAX_RETRY_DELAY_SECONDS)
    exp = min(BASE_RETRY_DELAY_SECONDS * (2**attempt), MAX_RETRY_DELAY_SECONDS)
    jitter = random.random() * 0.1
    return min(exp + jitter, MAX_RETRY_DELAY_SECONDS)


class HttpClient:
    """Sync HTTP client handling auth, idempotency keys, retries, and error normalization."""

    def __init__(
        self,
        config: ResolvedClientConfig,
        transport: Optional[SyncTransport] = None,
        *,
        sleep_fn: Any = time.sleep,
    ) -> None:
        self._config = config
        self._transport: SyncTransport = transport or UrllibSyncTransport()
        self._sleep = sleep_fn

    def request_json(
        self,
        *,
        method: str,
        path: str,
        query: Optional[Mapping[str, Optional[str]]] = None,
        body: Any = None,
        requires_auth: bool = False,
        supports_idempotency: bool = False,
        options: Optional[RequestOptions] = None,
    ) -> Any:
        headers, url, serialized_body, idempotency_key, timeout_seconds = (
            self._prepare_request(
                method=method,
                path=path,
                query=query,
                body=body,
                requires_auth=requires_auth,
                supports_idempotency=supports_idempotency,
                accept="application/json",
                options=options,
            )
        )

        can_retry = method == "GET" or idempotency_key is not None
        max_attempts = 1 + self._config.max_retries if can_retry else 1

        for attempt in range(max_attempts):
            req = HttpRequest(
                method=method,
                url=url,
                headers=headers,
                body=serialized_body,
                timeout_seconds=timeout_seconds,
            )
            try:
                resp = self._transport.send(req)
            except JamsrPayNetworkError:
                if can_retry and attempt + 1 < max_attempts:
                    self._sleep(_compute_retry_delay_seconds(attempt, None))
                    continue
                raise

            if 200 <= resp.status < 300:
                if resp.status == 204 or not resp.body:
                    return None
                try:
                    return json.loads(resp.body.decode("utf-8"))
                except (UnicodeDecodeError, json.JSONDecodeError) as exc:
                    raise JamsrPayNetworkError(
                        f"Failed to parse JSON response from {method} {path}: {exc}",
                        cause=exc,
                    ) from exc

            api_err = normalize_api_error(
                http_status=resp.status,
                headers=resp.headers,
                body=_decode_error_body(resp.body),
            )
            if (
                can_retry
                and attempt + 1 < max_attempts
                and is_retryable_status(resp.status)
            ):
                self._sleep(
                    _compute_retry_delay_seconds(attempt, api_err.retry_after_seconds)
                )
                continue
            raise api_err

        raise JamsrPayNetworkError(
            f"Request failed after {max_attempts} attempt(s)."
        )

    def request_stream(
        self,
        *,
        method: str,
        path: str,
        options: Optional[RequestOptions] = None,
    ) -> StreamResponse:
        headers, url, serialized_body, _key, timeout_seconds = self._prepare_request(
            method=method,
            path=path,
            query=None,
            body=None,
            requires_auth=False,
            supports_idempotency=False,
            accept="text/event-stream",
            options=options,
        )
        req = HttpRequest(
            method=method,
            url=url,
            headers=headers,
            body=serialized_body,
            timeout_seconds=timeout_seconds,
        )
        stream_resp = self._transport.stream(req)
        if 200 <= stream_resp.status < 300:
            return stream_resp

        raw_bytes = b""
        try:
            raw_bytes = b"".join(stream_resp.chunks)  # type: ignore[arg-type]
        finally:
            stream_resp.close()

        raise normalize_api_error(
            http_status=stream_resp.status,
            headers=stream_resp.headers,
            body=_decode_error_body(raw_bytes),
        )

    def _prepare_request(
        self,
        *,
        method: str,
        path: str,
        query: Optional[Mapping[str, Optional[str]]],
        body: Any,
        requires_auth: bool,
        supports_idempotency: bool,
        accept: str,
        options: Optional[RequestOptions],
    ) -> tuple[dict[str, str], str, Optional[bytes], Optional[str], float]:
        if requires_auth and not self._config.api_key:
            raise JamsrPayConfigError(
                f"An API key is required for {method} {path}. Pass api_key in JamsrPay client config."
            )

        timeout_seconds = (
            options.timeout_seconds
            if options and options.timeout_seconds is not None
            else self._config.timeout_seconds
        )
        if isinstance(timeout_seconds, bool) or timeout_seconds <= 0:
            raise JamsrPayConfigError("timeout_seconds must be positive.")

        idempotency_key: Optional[str] = None
        if options and options.idempotency_key is not None:
            if (
                len(options.idempotency_key) == 0
                or len(options.idempotency_key) > MAX_IDEMPOTENCY_KEY_LENGTH
            ):
                raise JamsrPayConfigError(
                    f"idempotency_key must be between 1 and {MAX_IDEMPOTENCY_KEY_LENGTH} characters."
                )
            idempotency_key = options.idempotency_key
        elif supports_idempotency and self._config.auto_idempotency:
            idempotency_key = str(uuid.uuid4())

        headers = dict(self._config.default_headers)
        headers["Accept"] = accept
        headers["User-Agent"] = self._config.user_agent
        if self._config.api_key:
            headers["x-api-key"] = self._config.api_key
        if idempotency_key is not None:
            headers["Idempotency-Key"] = idempotency_key
        if options and options.headers:
            headers.update(options.headers)

        serialized_body: Optional[bytes] = None
        if body is not None:
            headers["Content-Type"] = "application/json"
            serialized_body = json.dumps(body).encode("utf-8")

        url = _build_url(self._config.base_url, path, query)
        return headers, url, serialized_body, idempotency_key, float(timeout_seconds)
