use reqwest::header::HeaderMap;
use serde_json::Value;
use thiserror::Error;

/// Error code constants raised during local webhook verification.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum WebhookErrorCode {
    SignatureMissing,
    SignatureInvalidFormat,
    TimestampExpired,
    SignatureMismatch,
    InvalidPayload,
}

impl WebhookErrorCode {
    pub fn as_str(self) -> &'static str {
        match self {
            WebhookErrorCode::SignatureMissing => "WEBHOOK_SIGNATURE_MISSING",
            WebhookErrorCode::SignatureInvalidFormat => "WEBHOOK_SIGNATURE_INVALID_FORMAT",
            WebhookErrorCode::TimestampExpired => "WEBHOOK_TIMESTAMP_EXPIRED",
            WebhookErrorCode::SignatureMismatch => "WEBHOOK_SIGNATURE_MISMATCH",
            WebhookErrorCode::InvalidPayload => "WEBHOOK_INVALID_PAYLOAD",
        }
    }
}

/// Normalized API error from `billing-service` (RFC 7807 `ProblemDetails`) or `asset/store-service`.
#[derive(Debug, Clone)]
pub struct ApiError {
    pub status: u16,
    pub code: String,
    pub message: String,
    pub title: Option<String>,
    pub detail: Option<String>,
    pub type_uri: Option<String>,
    pub field: Option<String>,
    pub request_id: Option<String>,
    pub retryable: bool,
    pub retry_after_seconds: Option<u64>,
    pub raw_body: Option<Value>,
}

/// Top-level error enum returned across the JamsrPay Rust SDK.
#[derive(Debug, Error)]
pub enum JamsrPayError {
    #[error("configuration error: {0}")]
    Config(String),

    #[error("API error (status={status}, code={code}): {message}", status = .0.status, code = .0.code, message = .0.message)]
    Api(Box<ApiError>),

    #[error("network error (timeout={is_timeout}): {message}")]
    Network { message: String, is_timeout: bool },

    #[error("webhook error ({code:?}): {message}")]
    Webhook {
        code: WebhookErrorCode,
        message: String,
    },
}

pub fn is_retryable_status(status: u16) -> bool {
    status == 409 || status == 429 || status >= 500
}

pub fn parse_retry_after_seconds(header: Option<&str>) -> Option<u64> {
    let trimmed = header?.trim();
    if trimmed.is_empty() {
        return None;
    }
    trimmed.parse::<u64>().ok()
}

fn header_ci<'a>(headers: &'a HeaderMap, name: &str) -> Option<&'a str> {
    headers.get(name).and_then(|v| v.to_str().ok())
}

fn non_empty_str(val: Option<&Value>) -> Option<String> {
    let s = val?.as_str()?;
    if s.trim().is_empty() {
        None
    } else {
        Some(s.to_owned())
    }
}

pub fn normalize_api_error(http_status: u16, headers: &HeaderMap, raw_body: &[u8]) -> ApiError {
    let header_req_id = header_ci(headers, "x-request-id")
        .map(str::trim)
        .filter(|s| !s.is_empty())
        .map(ToOwned::to_owned);
    let retry_after = parse_retry_after_seconds(header_ci(headers, "retry-after"));

    if let Ok(Value::Object(map)) = serde_json::from_slice::<Value>(raw_body) {
        let status = map
            .get("status")
            .and_then(|v| v.as_u64())
            .and_then(|n| u16::try_from(n).ok())
            .unwrap_or(http_status);
        let code = non_empty_str(map.get("code")).unwrap_or_else(|| format!("HTTP_{status}"));
        let title = non_empty_str(map.get("title"));
        let detail = non_empty_str(map.get("detail"));
        let body_msg = non_empty_str(map.get("message"));
        let type_uri = non_empty_str(map.get("type"));
        let field = non_empty_str(map.get("field"));
        let request_id = non_empty_str(map.get("request_id")).or(header_req_id);
        let message = detail
            .clone()
            .or(body_msg)
            .or_else(|| title.clone())
            .unwrap_or_else(|| format!("JamsrPay API error ({status})"));

        return ApiError {
            status,
            code,
            message,
            title,
            detail,
            type_uri,
            field,
            request_id,
            retryable: is_retryable_status(status),
            retry_after_seconds: retry_after,
            raw_body: Some(Value::Object(map)),
        };
    }

    let text = String::from_utf8_lossy(raw_body).trim().to_owned();
    let (message, raw) = if text.is_empty() {
        (format!("JamsrPay API error ({http_status})"), None)
    } else {
        (text.clone(), Some(Value::String(text)))
    };

    ApiError {
        status: http_status,
        code: format!("HTTP_{http_status}"),
        message,
        title: None,
        detail: None,
        type_uri: None,
        field: None,
        request_id: header_req_id,
        retryable: is_retryable_status(http_status),
        retry_after_seconds: retry_after,
        raw_body: raw,
    }
}
