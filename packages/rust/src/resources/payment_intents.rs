use reqwest::Method;

use crate::{
    config::RequestOptions,
    errors::JamsrPayError,
    http::{encode_path_segment, HttpClient},
    types::{CreatePaymentIntentInput, PaymentIntent},
};

#[derive(Debug, Clone)]
pub struct PaymentIntentsResource {
    http: HttpClient,
}

impl PaymentIntentsResource {
    pub(crate) fn new(http: HttpClient) -> Self {
        Self { http }
    }

    pub async fn create(
        &self,
        input: &CreatePaymentIntentInput,
        options: Option<&RequestOptions>,
    ) -> Result<PaymentIntent, JamsrPayError> {
        self.http
            .request_json(
                Method::POST,
                "/v1/payment-intents",
                Some(input),
                true,
                true,
                options,
            )
            .await
    }

    pub async fn get(
        &self,
        payment_intent_id: &str,
        options: Option<&RequestOptions>,
    ) -> Result<PaymentIntent, JamsrPayError> {
        let id = encode_path_segment(payment_intent_id, "payment_intent_id")?;
        self.http
            .request_json::<(), PaymentIntent>(
                Method::GET,
                &format!("/v1/payment-intents/{id}"),
                None,
                false,
                false,
                options,
            )
            .await
    }
}
