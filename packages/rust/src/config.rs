use std::time::Duration;

use reqwest::header::HeaderMap;

use crate::errors::JamsrPayError;

pub const PRODUCTION_BASE_URL: &str = "https://api.jamsrpay.cloud";
pub const SANDBOX_BASE_URL: &str = "https://api-sandbox.jamsrpay.cloud";

pub const LIVE_API_KEY_PREFIX: &str = "apisec_live_";
pub const TEST_API_KEY_PREFIX: &str = "apisec_test_";

pub const DEFAULT_TIMEOUT: Duration = Duration::from_secs(30);
pub const DEFAULT_MAX_RETRIES: u32 = 2;
pub const SDK_VERSION: &str = env!("CARGO_PKG_VERSION");

/// Deployment environment targeted by [`JamsrPay`](crate::JamsrPay).
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Environment {
    Production,
    Sandbox,
}

impl Environment {
    pub fn base_url(self) -> &'static str {
        match self {
            Environment::Production => PRODUCTION_BASE_URL,
            Environment::Sandbox => SANDBOX_BASE_URL,
        }
    }
}

/// Infers `Production` or `Sandbox` from `apisec_live_*` / `apisec_test_*`.
pub fn infer_environment_from_api_key(api_key: &str) -> Option<Environment> {
    if api_key.starts_with(LIVE_API_KEY_PREFIX) {
        Some(Environment::Production)
    } else if api_key.starts_with(TEST_API_KEY_PREFIX) {
        Some(Environment::Sandbox)
    } else {
        None
    }
}

/// Per-request overrides for SDK API calls.
#[derive(Debug, Clone, Default)]
pub struct RequestOptions {
    pub idempotency_key: Option<String>,
    pub timeout: Option<Duration>,
    pub headers: HeaderMap,
}

impl RequestOptions {
    pub fn with_idempotency_key(mut self, key: impl Into<String>) -> Self {
        self.idempotency_key = Some(key.into());
        self
    }

    pub fn with_timeout(mut self, timeout: Duration) -> Self {
        self.timeout = Some(timeout);
        self
    }
}

/// Client construction configuration.
#[derive(Debug, Clone)]
pub struct ClientConfig {
    pub api_key: Option<String>,
    pub environment: Option<Environment>,
    pub base_url: Option<String>,
    pub timeout: Duration,
    pub max_retries: u32,
    pub auto_idempotency: bool,
    pub default_headers: HeaderMap,
    pub user_agent: String,
    pub no_proxy: bool,
}

impl Default for ClientConfig {
    fn default() -> Self {
        Self {
            api_key: None,
            environment: None,
            base_url: None,
            timeout: DEFAULT_TIMEOUT,
            max_retries: DEFAULT_MAX_RETRIES,
            auto_idempotency: true,
            default_headers: HeaderMap::new(),
            user_agent: format!("jamsrpay-rust/{SDK_VERSION}"),
            no_proxy: false,
        }
    }
}

/// Resolved runtime configuration validated during client construction.
#[derive(Debug, Clone)]
pub struct ResolvedClientConfig {
    pub api_key: Option<String>,
    pub environment: Environment,
    pub base_url: String,
    pub timeout: Duration,
    pub max_retries: u32,
    pub auto_idempotency: bool,
    pub default_headers: HeaderMap,
    pub user_agent: String,
    pub no_proxy: bool,
}

pub fn resolve_client_config(config: ClientConfig) -> Result<ResolvedClientConfig, JamsrPayError> {
    let cleaned_key = match config.api_key {
        Some(raw) => {
            let trimmed = raw.trim().to_owned();
            if trimmed.is_empty() {
                return Err(JamsrPayError::Config(
                    "api_key cannot be empty or whitespace".to_owned(),
                ));
            }
            Some(trimmed)
        }
        None => None,
    };

    let inferred = cleaned_key
        .as_deref()
        .and_then(infer_environment_from_api_key);

    let custom_base_url = match config.base_url {
        Some(raw) => {
            let trimmed = raw.trim().trim_end_matches('/').to_owned();
            if trimmed.is_empty() {
                return Err(JamsrPayError::Config(
                    "base_url cannot be empty or whitespace".to_owned(),
                ));
            }
            Some(trimmed)
        }
        None => None,
    };

    if let (Some(inf), Some(exp)) = (inferred, config.environment) {
        if inf != exp && custom_base_url.is_none() {
            return Err(JamsrPayError::Config(format!(
                "API key prefix implies {inf:?} environment, which conflicts with explicit {exp:?}"
            )));
        }
    }

    if cleaned_key.is_some()
        && inferred.is_none()
        && config.environment.is_none()
        && custom_base_url.is_none()
    {
        return Err(JamsrPayError::Config(
            "Unrecognized api_key prefix. Expected apisec_live_* or apisec_test_*, or set environment/base_url explicitly.".to_owned(),
        ));
    }

    if config.timeout.is_zero() {
        return Err(JamsrPayError::Config(
            "timeout must be greater than zero".to_owned(),
        ));
    }

    let environment = config
        .environment
        .or(inferred)
        .unwrap_or(Environment::Production);

    let base_url = custom_base_url.unwrap_or_else(|| environment.base_url().to_owned());

    Ok(ResolvedClientConfig {
        api_key: cleaned_key,
        environment,
        base_url,
        timeout: config.timeout,
        max_retries: config.max_retries,
        auto_idempotency: config.auto_idempotency,
        default_headers: config.default_headers,
        user_agent: config.user_agent,
        no_proxy: config.no_proxy,
    })
}
