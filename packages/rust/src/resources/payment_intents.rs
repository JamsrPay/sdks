use reqwest::Method;

use crate::{
    config::RequestOptions,
    errors::JamsrPayError,
    http::{encode_path_segment, HttpClient},
    types::{
        CreateInvoiceForPaymentIntentInput, CreatePaymentIntentInput, Invoice, PaymentIntent,
    },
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

    pub async fn create_invoice(
        &self,
        payment_intent_id: &str,
        input: &CreateInvoiceForPaymentIntentInput,
        options: Option<&RequestOptions>,
    ) -> Result<Invoice, JamsrPayError> {
        let id = encode_path_segment(payment_intent_id, "payment_intent_id")?;
        self.http
            .request_json(
                Method::POST,
                &format!("/v1/payment-intents/{id}/invoices"),
                Some(input),
                false,
                true,
                options,
            )
            .await
    }
}
