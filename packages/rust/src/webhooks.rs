use std::time::{SystemTime, UNIX_EPOCH};

use hmac::{Hmac, Mac};
use reqwest::header::HeaderMap;
use sha2::Sha256;

use crate::{
    errors::{JamsrPayError, WebhookErrorCode},
    types::WebhookEvent,
};

type HmacSha256 = Hmac<Sha256>;

pub const DEFAULT_WEBHOOK_TOLERANCE_SECONDS: u64 = 300;

#[derive(Debug, Clone, PartialEq, Eq)]
pub struct ParsedWebhookSignature {
    pub timestamp: i64,
    pub signatures: Vec<[u8; 32]>,
}

/// Parses `t={unix_timestamp},v1={sha256_hex}` from `Webhook-Signature`.
pub fn parse_webhook_signature_header(
    header_value: &str,
) -> Result<ParsedWebhookSignature, JamsrPayError> {
    let trimmed = header_value.trim();
    if trimmed.is_empty() {
        return Err(JamsrPayError::Webhook {
            code: WebhookErrorCode::SignatureMissing,
            message: "Missing Webhook-Signature header.".to_owned(),
        });
    }

    let mut timestamp: Option<i64> = None;
    let mut signatures: Vec<[u8; 32]> = Vec::new();

    for part in trimmed.split(',') {
        let Some((k, v)) = part.split_once('=') else {
            continue;
        };
        let key = k.trim();
        let val = v.trim();
        if key == "t" && !val.is_empty() && val.bytes().all(|b| b.is_ascii_digit()) {
            if let Ok(parsed) = val.parse::<i64>() {
                timestamp = Some(parsed);
            }
        } else if key == "v1" && val.len() == 64 {
            if let Ok(decoded) = hex::decode(val) {
                if let Ok(arr) = <[u8; 32]>::try_from(decoded.as_slice()) {
                    signatures.push(arr);
                }
            }
        }
    }

    match (timestamp, signatures.is_empty()) {
        (Some(ts), false) => Ok(ParsedWebhookSignature {
            timestamp: ts,
            signatures,
        }),
        _ => Err(JamsrPayError::Webhook {
            code: WebhookErrorCode::SignatureInvalidFormat,
            message:
                "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`."
                    .to_owned(),
        }),
    }
}

/// Generates a `Webhook-Signature` header value for tests/simulations.
pub fn sign_webhook_payload(
    raw_body: &[u8],
    secret: &str,
    timestamp: i64,
) -> Result<String, JamsrPayError> {
    if secret.is_empty() {
        return Err(JamsrPayError::Config(
            "webhook secret cannot be empty".to_owned(),
        ));
    }
    let mut mac = HmacSha256::new_from_slice(secret.as_bytes())
        .map_err(|e| JamsrPayError::Config(format!("invalid HMAC key: {e}")))?;
    mac.update(timestamp.to_string().as_bytes());
    mac.update(b".");
    mac.update(raw_body);
    let sig = hex::encode(mac.finalize().into_bytes());
    Ok(format!("t={timestamp},v1={sig}"))
}

/// Extracts `Webhook-Signature` case-insensitively from `HeaderMap`.
pub fn extract_signature_from_headers(headers: &HeaderMap) -> String {
    headers
        .get("webhook-signature")
        .and_then(|v| v.to_str().ok())
        .map(str::trim)
        .unwrap_or("")
        .to_owned()
}

/// Verifies `Webhook-Signature` against raw HTTP body bytes using constant-time HMAC comparison.
pub fn verify_webhook_signature(
    raw_body: &[u8],
    signature_header: &str,
    secret: &str,
    tolerance_seconds: u64,
    now_timestamp: Option<i64>,
) -> Result<ParsedWebhookSignature, JamsrPayError> {
    if secret.is_empty() {
        return Err(JamsrPayError::Config(
            "webhook secret cannot be empty".to_owned(),
        ));
    }

    let parsed = parse_webhook_signature_header(signature_header)?;

    if tolerance_seconds > 0 {
        let now_ts = now_timestamp.unwrap_or_else(|| {
            SystemTime::now()
                .duration_since(UNIX_EPOCH)
                .map(|d| d.as_secs() as i64)
                .unwrap_or(0)
        });
        let diff = now_ts.abs_diff(parsed.timestamp);
        if diff > tolerance_seconds {
            return Err(JamsrPayError::Webhook {
                code: WebhookErrorCode::TimestampExpired,
                message: format!(
                    "Webhook timestamp {} is outside the {}s tolerance window (now={}).",
                    parsed.timestamp, tolerance_seconds, now_ts
                ),
            });
        }
    }

    for candidate in &parsed.signatures {
        let mut mac = HmacSha256::new_from_slice(secret.as_bytes())
            .map_err(|e| JamsrPayError::Config(format!("invalid HMAC key: {e}")))?;
        mac.update(parsed.timestamp.to_string().as_bytes());
        mac.update(b".");
        mac.update(raw_body);
        if mac.verify_slice(candidate).is_ok() {
            return Ok(parsed);
        }
    }

    Err(JamsrPayError::Webhook {
        code: WebhookErrorCode::SignatureMismatch,
        message: "Webhook signature verification failed for all provided v1 signatures.".to_owned(),
    })
}

/// Verifies signature and deserializes the payload into [`WebhookEvent`].
pub fn construct_webhook_event(
    raw_body: &[u8],
    signature_header: &str,
    secret: &str,
    tolerance_seconds: u64,
    now_timestamp: Option<i64>,
) -> Result<WebhookEvent, JamsrPayError> {
    verify_webhook_signature(
        raw_body,
        signature_header,
        secret,
        tolerance_seconds,
        now_timestamp,
    )?;

    serde_json::from_slice::<WebhookEvent>(raw_body).map_err(|e| JamsrPayError::Webhook {
        code: WebhookErrorCode::InvalidPayload,
        message: format!("Invalid JamsrPay webhook JSON payload: {e}"),
    })
}
