from __future__ import annotations

from datetime import datetime, timezone
from email.utils import parsedate_to_datetime
from typing import Any, Mapping, Optional


def is_retryable_status(status: int) -> bool:
    """Returns True for HTTP statuses eligible for retry (409, 429, 5xx)."""
    return status == 409 or status == 429 or status >= 500


def parse_retry_after_seconds(value: Optional[str]) -> Optional[int]:
    if not value:
        return None
    trimmed = value.strip()
    if trimmed.isdigit():
        return int(trimmed)
    try:
        dt = parsedate_to_datetime(trimmed)
        if dt.tzinfo is None:
            dt = dt.replace(tzinfo=timezone.utc)
        delta = dt.timestamp() - datetime.now(timezone.utc).timestamp()
        return max(0, int(-(-delta // 1)))
    except Exception:
        return None


def _get_header_ci(headers: Mapping[str, str], target: str) -> Optional[str]:
    lower = target.lower()
    for key, val in headers.items():
        if key.lower() == lower:
            return val
    return None


def _non_empty_str(value: Any) -> Optional[str]:
    if isinstance(value, str) and value.strip():
        return value
    return None


class JamsrPayError(Exception):
    """Base exception for all JamsrPay SDK errors."""

    def __init__(self, message: str, code: str = "JAMSRPAY_ERROR") -> None:
        super().__init__(message)
        self.message = message
        self.code = code


class JamsrPayConfigError(JamsrPayError):
    """Raised when SDK configuration, credentials, or arguments are invalid."""

    def __init__(self, message: str, code: str = "CONFIG_ERROR") -> None:
        super().__init__(message, code)


class JamsrPayApiError(JamsrPayError):
    """Raised when the JamsrPay HTTP API returns a non-2xx response."""

    def __init__(
        self,
        *,
        message: str,
        status: int,
        code: str,
        title: Optional[str] = None,
        detail: Optional[str] = None,
        type_uri: Optional[str] = None,
        field: Optional[str] = None,
        request_id: Optional[str] = None,
        retryable: Optional[bool] = None,
        retry_after_seconds: Optional[int] = None,
        raw_body: Any = None,
    ) -> None:
        super().__init__(message, code)
        self.status = status
        self.title = title
        self.detail = detail
        self.type = type_uri
        self.field = field
        self.request_id = request_id
        self.retryable = is_retryable_status(status) if retryable is None else retryable
        self.retry_after_seconds = retry_after_seconds
        self.raw_body = raw_body


class JamsrPayNetworkError(JamsrPayError):
    """Raised on network failures, timeouts, or malformed/interrupted SSE streams."""

    def __init__(
        self,
        message: str,
        *,
        is_timeout: bool = False,
        cause: Optional[BaseException] = None,
    ) -> None:
        super().__init__(
            message,
            code="REQUEST_TIMEOUT" if is_timeout else "NETWORK_ERROR",
        )
        self.is_timeout = is_timeout
        if cause is not None:
            self.__cause__ = cause


class JamsrPayWebhookError(JamsrPayError):
    """Raised when local webhook signature or payload validation fails."""

    def __init__(self, message: str, code: str) -> None:
        super().__init__(message, code)


def normalize_api_error(
    *,
    http_status: int,
    headers: Mapping[str, str],
    body: Any,
) -> JamsrPayApiError:
    """Normalizes billing RFC 7807 ProblemDetails and asset/store ApiErrorPayload."""
    header_req_id = _non_empty_str(_get_header_ci(headers, "x-request-id"))
    retry_after = parse_retry_after_seconds(_get_header_ci(headers, "retry-after"))

    if isinstance(body, Mapping):
        raw_status = body.get("status")
        status = (
            raw_status
            if isinstance(raw_status, int) and not isinstance(raw_status, bool)
            else http_status
        )
        code = _non_empty_str(body.get("code")) or f"HTTP_{status}"
        title = _non_empty_str(body.get("title"))
        detail = _non_empty_str(body.get("detail"))
        body_message = _non_empty_str(body.get("message"))
        type_uri = _non_empty_str(body.get("type"))
        field_name = _non_empty_str(body.get("field"))
        request_id = _non_empty_str(body.get("request_id")) or header_req_id
        message = detail or body_message or title or f"JamsrPay API error ({status})"

        return JamsrPayApiError(
            message=message,
            status=status,
            code=code,
            title=title,
            detail=detail,
            type_uri=type_uri,
            field=field_name,
            request_id=request_id,
            retryable=is_retryable_status(status),
            retry_after_seconds=retry_after,
            raw_body=body,
        )

    text_body = _non_empty_str(body)
    return JamsrPayApiError(
        message=text_body or f"JamsrPay API error ({http_status})",
        status=http_status,
        code=f"HTTP_{http_status}",
        request_id=header_req_id,
        retryable=is_retryable_status(http_status),
        retry_after_seconds=retry_after,
        raw_body=body,
    )
