use reqwest::Method;

use crate::{
    config::RequestOptions,
    errors::JamsrPayError,
    http::{encode_path_segment, HttpClient},
    types::{Asset, AssetId, ListAssetsResponse},
};

#[derive(Debug, Clone)]
pub struct AssetsResource {
    http: HttpClient,
}

impl AssetsResource {
    pub(crate) fn new(http: HttpClient) -> Self {
        Self { http }
    }

    pub async fn list(
        &self,
        options: Option<&RequestOptions>,
    ) -> Result<Vec<Asset>, JamsrPayError> {
        let resp: ListAssetsResponse = self
            .http
            .request_json::<(), ListAssetsResponse>(
                Method::GET,
                "/v1/assets",
                None,
                false,
                false,
                options,
            )
            .await?;
        Ok(resp.assets)
    }

    pub async fn get(
        &self,
        asset_id: AssetId,
        options: Option<&RequestOptions>,
    ) -> Result<Asset, JamsrPayError> {
        self.get_by_str(asset_id.as_str(), options).await
    }

    pub async fn get_by_str(
        &self,
        asset_id: &str,
        options: Option<&RequestOptions>,
    ) -> Result<Asset, JamsrPayError> {
        let id = encode_path_segment(asset_id, "asset_id")?;
        self.http
            .request_json::<(), Asset>(
                Method::GET,
                &format!("/v1/assets/{id}"),
                None,
                false,
                false,
                options,
            )
            .await
    }
}
