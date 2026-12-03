use std::time::Duration;

use reqwest::{
    header::{HeaderMap, HeaderName, HeaderValue},
    Method, Response,
};
use serde::{de::DeserializeOwned, Serialize};
use uuid::Uuid;

use crate::{
    config::{RequestOptions, ResolvedClientConfig},
    errors::{is_retryable_status, normalize_api_error, JamsrPayError},
};

const MAX_IDEMPOTENCY_KEY_LENGTH: usize = 256;
const MAX_RETRY_DELAY: Duration = Duration::from_secs(30);
const BASE_RETRY_DELAY_MS: u64 = 250;

pub fn encode_path_segment(value: &str, name: &str) -> Result<String, JamsrPayError> {
    let trimmed = value.trim();
    if trimmed.is_empty() {
        return Err(JamsrPayError::Config(format!(
            "{name} is required and cannot be empty"
        )));
    }
    let encoded: String = url::form_urlencoded::byte_serialize(trimmed.as_bytes()).collect();
    // byte_serialize encodes spaces as '+', restore '%20' for path segments.
    Ok(encoded.replace('+', "%20"))
}

fn retry_delay(attempt: u32, retry_after_seconds: Option<u64>) -> Duration {
    if let Some(secs) = retry_after_seconds {
        return Duration::from_secs(secs).min(MAX_RETRY_DELAY);
    }
    let mult = 1u64.checked_shl(attempt.min(10)).unwrap_or(1024);
    Duration::from_millis(BASE_RETRY_DELAY_MS.saturating_mul(mult)).min(MAX_RETRY_DELAY)
}

#[derive(Debug, Clone)]
pub struct HttpClient {
    inner: reqwest::Client,
    config: ResolvedClientConfig,
}

impl HttpClient {
    pub fn new(config: ResolvedClientConfig) -> Result<Self, JamsrPayError> {
        let mut builder = reqwest::Client::builder();
        if config.no_proxy {
            builder = builder.no_proxy();
        }
        let inner = builder
            .build()
            .map_err(|e| JamsrPayError::Config(format!("failed building HTTP client: {e}")))?;
        Ok(Self { inner, config })
    }

    pub async fn request_json<B, T>(
        &self,
        method: Method,
        path: &str,
        body: Option<&B>,
        requires_auth: bool,
        supports_idempotency: bool,
        options: Option<&RequestOptions>,
    ) -> Result<T, JamsrPayError>
    where
        B: Serialize + ?Sized,
        T: DeserializeOwned,
    {
        let resp = self
            .execute(
                method.clone(),
                path,
                body,
                "application/json",
                requires_auth,
                supports_idempotency,
                options,
                true,
            )
            .await?;

        let raw = resp.bytes().await.map_err(|e| JamsrPayError::Network {
            message: format!("failed reading response body: {e}"),
            is_timeout: e.is_timeout(),
        })?;

        serde_json::from_slice(&raw).map_err(|e| JamsrPayError::Network {
            message: format!("failed parsing JSON from {method} {path}: {e}"),
            is_timeout: false,
        })
    }

    pub async fn request_stream(
        &self,
        path: &str,
        options: Option<&RequestOptions>,
    ) -> Result<Response, JamsrPayError> {
        self.execute::<serde_json::Value>(
            Method::GET,
            path,
            None,
            "text/event-stream",
            false,
            false,
            options,
            false,
        )
        .await
    }

    #[allow(clippy::too_many_arguments)]
    async fn execute<B: Serialize + ?Sized>(
        &self,
        method: Method,
        path: &str,
        body: Option<&B>,
        accept: &str,
        requires_auth: bool,
        supports_idempotency: bool,
        options: Option<&RequestOptions>,
        apply_timeout: bool,
    ) -> Result<Response, JamsrPayError> {
        if requires_auth && self.config.api_key.is_none() {
            return Err(JamsrPayError::Config(format!(
                "an API key is required for {method} {path}"
            )));
        }

        let timeout = options
            .and_then(|o| o.timeout)
            .unwrap_or(self.config.timeout);
        if timeout.is_zero() {
            return Err(JamsrPayError::Config(
                "request timeout must be greater than zero".to_owned(),
            ));
        }

        let idempotency_key = match options.and_then(|o| o.idempotency_key.as_deref()) {
            Some(explicit) => {
                if explicit.is_empty() || explicit.len() > MAX_IDEMPOTENCY_KEY_LENGTH {
                    return Err(JamsrPayError::Config(format!(
                        "idempotency_key must be between 1 and {MAX_IDEMPOTENCY_KEY_LENGTH} bytes"
                    )));
                }
                Some(explicit.to_owned())
            }
            None if supports_idempotency && self.config.auto_idempotency => {
                Some(Uuid::new_v4().to_string())
            }
            None => None,
        };

        let can_retry = method == Method::GET || idempotency_key.is_some();
        let max_attempts = if can_retry {
            1 + self.config.max_retries
        } else {
            1
        };

        let normalized_path = if path.starts_with('/') {
            path.to_owned()
        } else {
            format!("/{path}")
        };
        let url = format!("{}{}", self.config.base_url, normalized_path);

        let serialized = match body {
            Some(val) => Some(serde_json::to_vec(val).map_err(|e| {
                JamsrPayError::Config(format!("failed serializing request body: {e}"))
            })?),
            None => None,
        };

        let mut base_headers = HeaderMap::new();
        for (k, v) in &self.config.default_headers {
            base_headers.insert(k.clone(), v.clone());
        }
        base_headers.insert(
            HeaderName::from_static("accept"),
            HeaderValue::from_str(accept).map_err(|e| JamsrPayError::Config(e.to_string()))?,
        );
        base_headers.insert(
            HeaderName::from_static("user-agent"),
            HeaderValue::from_str(&self.config.user_agent)
                .map_err(|e| JamsrPayError::Config(e.to_string()))?,
        );
        if let Some(ref key) = self.config.api_key {
            base_headers.insert(
                HeaderName::from_static("x-api-key"),
                HeaderValue::from_str(key).map_err(|e| JamsrPayError::Config(e.to_string()))?,
            );
        }
        if let Some(ref idem) = idempotency_key {
            base_headers.insert(
                HeaderName::from_static("idempotency-key"),
                HeaderValue::from_str(idem).map_err(|e| JamsrPayError::Config(e.to_string()))?,
            );
        }
        if serialized.is_some() {
            base_headers.insert(
                HeaderName::from_static("content-type"),
                HeaderValue::from_static("application/json"),
            );
        }
        if let Some(opts) = options {
            for (k, v) in &opts.headers {
                base_headers.insert(k.clone(), v.clone());
            }
        }

        for attempt in 0..max_attempts {
            let mut req = self
                .inner
                .request(method.clone(), &url)
                .headers(base_headers.clone());
            if apply_timeout {
                req = req.timeout(timeout);
            }
            if let Some(ref bytes) = serialized {
                req = req.body(bytes.clone());
            }

            match req.send().await {
                Ok(resp) if resp.status().is_success() => return Ok(resp),
                Ok(resp) => {
                    let status = resp.status().as_u16();
                    let resp_headers = resp.headers().clone();
                    let err_bytes = resp.bytes().await.unwrap_or_default();
                    let api_err = normalize_api_error(status, &resp_headers, &err_bytes);
                    if can_retry && attempt + 1 < max_attempts && is_retryable_status(status) {
                        tokio::time::sleep(retry_delay(attempt, api_err.retry_after_seconds)).await;
                        continue;
                    }
                    return Err(JamsrPayError::Api(Box::new(api_err)));
                }
                Err(err) => {
                    let net_err = JamsrPayError::Network {
                        message: format!("network request failed ({method} {path}): {err}"),
                        is_timeout: err.is_timeout(),
                    };
                    if can_retry && attempt + 1 < max_attempts {
                        tokio::time::sleep(retry_delay(attempt, None)).await;
                        continue;
                    }
                    return Err(net_err);
                }
            }
        }

        Err(JamsrPayError::Network {
            message: format!("request failed after {max_attempts} attempt(s)"),
            is_timeout: false,
        })
    }
}
