from __future__ import annotations

import math
from dataclasses import dataclass, field
from typing import Callable, Mapping, Optional, Protocol

Environment = str  # "production" | "sandbox"

ENVIRONMENT_BASE_URLS: dict[str, str] = {
    "production": "https://api.jamsrpay.cloud",
    "sandbox": "https://api-sandbox.jamsrpay.cloud",
}

LIVE_API_KEY_PREFIX = "apisec_live_"
TEST_API_KEY_PREFIX = "apisec_test_"

DEFAULT_TIMEOUT_SECONDS = 30.0
DEFAULT_MAX_RETRIES = 2
SDK_VERSION = "0.1.0"


@dataclass(frozen=True)
class HttpRequest:
    method: str
    url: str
    headers: dict[str, str]
    body: Optional[bytes]
    timeout_seconds: float


@dataclass(frozen=True)
class HttpResponse:
    status: int
    headers: Mapping[str, str]
    body: bytes


@dataclass(frozen=True)
class StreamResponse:
    status: int
    headers: Mapping[str, str]
    chunks: object  # Iterable[bytes] or AsyncIterable[bytes]
    close: Callable[[], None] = field(default=lambda: None)


class SyncTransport(Protocol):
    def send(self, request: HttpRequest) -> HttpResponse: ...

    def stream(self, request: HttpRequest) -> StreamResponse: ...


@dataclass(frozen=True)
class RequestOptions:
    """Per-request execution overrides."""

    idempotency_key: Optional[str] = None
    timeout_seconds: Optional[float] = None
    headers: Optional[Mapping[str, str]] = None


@dataclass(frozen=True)
class ResolvedClientConfig:
    api_key: Optional[str]
    environment: str
    base_url: str
    timeout_seconds: float
    max_retries: int
    auto_idempotency: bool
    default_headers: dict[str, str]
    user_agent: str


def infer_environment_from_api_key(api_key: str) -> Optional[str]:
    """Infers `'production'` or `'sandbox'` from `apisec_live_*` / `apisec_test_*`."""
    if api_key.startswith(LIVE_API_KEY_PREFIX):
        return "production"
    if api_key.startswith(TEST_API_KEY_PREFIX):
        return "sandbox"
    return None


def resolve_client_config(
    *,
    api_key: Optional[str] = None,
    environment: Optional[str] = None,
    base_url: Optional[str] = None,
    timeout_seconds: float = DEFAULT_TIMEOUT_SECONDS,
    max_retries: int = DEFAULT_MAX_RETRIES,
    auto_idempotency: bool = True,
    default_headers: Optional[Mapping[str, str]] = None,
    user_agent: Optional[str] = None,
) -> ResolvedClientConfig:
    from .errors import JamsrPayConfigError

    cleaned_key: Optional[str] = None
    if api_key is not None:
        cleaned_key = api_key.strip()
        if not cleaned_key:
            raise JamsrPayConfigError("api_key cannot be empty or whitespace.")

    if environment is not None and environment not in ENVIRONMENT_BASE_URLS:
        raise JamsrPayConfigError(
            f"Unsupported environment {environment!r}. Expected 'production' or 'sandbox'."
        )

    cleaned_base_url: Optional[str] = None
    if base_url is not None:
        cleaned_base_url = base_url.strip().rstrip("/")
        if not cleaned_base_url:
            raise JamsrPayConfigError("base_url cannot be empty or whitespace.")

    inferred = (
        infer_environment_from_api_key(cleaned_key)
        if cleaned_key is not None
        else None
    )

    if (
        inferred is not None
        and environment is not None
        and inferred != environment
        and cleaned_base_url is None
    ):
        raise JamsrPayConfigError(
            f"API key prefix implies {inferred!r} environment, which conflicts with explicit environment {environment!r}. Pass matching credentials or specify base_url explicitly."
        )

    if (
        cleaned_key is not None
        and inferred is None
        and environment is None
        and cleaned_base_url is None
    ):
        raise JamsrPayConfigError(
            f"Unrecognized api_key prefix. Expected '{LIVE_API_KEY_PREFIX}*' or '{TEST_API_KEY_PREFIX}*', or specify 'environment' or 'base_url' explicitly."
        )

    resolved_env = environment or inferred or "production"
    resolved_base_url = cleaned_base_url or ENVIRONMENT_BASE_URLS[resolved_env]

    if (
        isinstance(timeout_seconds, bool)
        or not isinstance(timeout_seconds, (int, float))
        or not math.isfinite(timeout_seconds)
        or timeout_seconds <= 0
    ):
        raise JamsrPayConfigError("timeout_seconds must be a positive finite number.")

    if isinstance(max_retries, bool) or not isinstance(max_retries, int) or max_retries < 0:
        raise JamsrPayConfigError("max_retries must be a non-negative integer.")

    return ResolvedClientConfig(
        api_key=cleaned_key,
        environment=resolved_env,
        base_url=resolved_base_url,
        timeout_seconds=float(timeout_seconds),
        max_retries=max_retries,
        auto_idempotency=auto_idempotency,
        default_headers=dict(default_headers or {}),
        user_agent=user_agent or f"jamsrpay-python/{SDK_VERSION}",
    )
