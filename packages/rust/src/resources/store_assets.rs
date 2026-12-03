use reqwest::Method;

use crate::{
    config::RequestOptions,
    errors::JamsrPayError,
    http::{encode_path_segment, HttpClient},
    types::{ListStoreAssetsResponse, StoreAsset},
};

#[derive(Debug, Clone)]
pub struct StoreAssetsResource {
    http: HttpClient,
}

impl StoreAssetsResource {
    pub(crate) fn new(http: HttpClient) -> Self {
        Self { http }
    }

    pub async fn list(
        &self,
        store_id: &str,
        options: Option<&RequestOptions>,
    ) -> Result<Vec<StoreAsset>, JamsrPayError> {
        let id = encode_path_segment(store_id, "store_id")?;
        let resp: ListStoreAssetsResponse = self
            .http
            .request_json::<(), ListStoreAssetsResponse>(
                Method::GET,
                &format!("/v1/store-assets/{id}"),
                None,
                false,
                false,
                options,
            )
            .await?;
        Ok(resp.store_assets)
    }
}
