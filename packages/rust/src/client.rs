use crate::{
    config::{resolve_client_config, ClientConfig, Environment},
    errors::JamsrPayError,
    http::HttpClient,
    resources::{
        assets::AssetsResource, invoices::InvoicesResource,
        payment_intents::PaymentIntentsResource, store_assets::StoreAssetsResource,
    },
};

/// Official JamsrPay API client.
#[derive(Debug, Clone)]
pub struct JamsrPay {
    environment: Environment,
    base_url: String,
    invoices: InvoicesResource,
    payment_intents: PaymentIntentsResource,
    assets: AssetsResource,
    store_assets: StoreAssetsResource,
}

impl JamsrPay {
    /// Creates a client using an API key (`apisec_live_*` -> Production, `apisec_test_*` -> Sandbox).
    pub fn new(api_key: impl Into<String>) -> Result<Self, JamsrPayError> {
        Self::with_config(ClientConfig {
            api_key: Some(api_key.into()),
            ..ClientConfig::default()
        })
    }

    /// Creates an unauthenticated public client targeting `environment`.
    pub fn public(environment: Environment) -> Result<Self, JamsrPayError> {
        Self::with_config(ClientConfig {
            environment: Some(environment),
            ..ClientConfig::default()
        })
    }

    /// Creates a client from an explicit [`ClientConfig`].
    pub fn with_config(config: ClientConfig) -> Result<Self, JamsrPayError> {
        let resolved = resolve_client_config(config)?;
        let environment = resolved.environment;
        let base_url = resolved.base_url.clone();
        let http = HttpClient::new(resolved)?;

        Ok(Self {
            environment,
            base_url,
            invoices: InvoicesResource::new(http.clone()),
            payment_intents: PaymentIntentsResource::new(http.clone()),
            assets: AssetsResource::new(http.clone()),
            store_assets: StoreAssetsResource::new(http),
        })
    }

    pub fn environment(&self) -> Environment {
        self.environment
    }

    pub fn base_url(&self) -> &str {
        &self.base_url
    }

    pub fn invoices(&self) -> &InvoicesResource {
        &self.invoices
    }

    pub fn payment_intents(&self) -> &PaymentIntentsResource {
        &self.payment_intents
    }

    pub fn assets(&self) -> &AssetsResource {
        &self.assets
    }

    pub fn store_assets(&self) -> &StoreAssetsResource {
        &self.store_assets
    }
}
