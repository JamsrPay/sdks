use reqwest::Method;

use crate::{
    config::RequestOptions,
    errors::JamsrPayError,
    http::{encode_path_segment, HttpClient},
    sse::InvoiceEventStream,
    types::{CreateInvoiceForPaymentInput, CreateInvoiceInput, Invoice},
};

#[derive(Debug, Clone)]
pub struct InvoicesResource {
    http: HttpClient,
}

impl InvoicesResource {
    pub(crate) fn new(http: HttpClient) -> Self {
        Self { http }
    }

    pub async fn create(
        &self,
        input: &CreateInvoiceInput,
        options: Option<&RequestOptions>,
    ) -> Result<Invoice, JamsrPayError> {
        self.http
            .request_json(
                Method::POST,
                "/v1/invoices",
                Some(input),
                true,
                true,
                options,
            )
            .await
    }

    pub async fn create_for_payment(
        &self,
        payment_intent_id: &str,
        input: &CreateInvoiceForPaymentInput,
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

    pub async fn get(
        &self,
        invoice_id: &str,
        options: Option<&RequestOptions>,
    ) -> Result<Invoice, JamsrPayError> {
        let id = encode_path_segment(invoice_id, "invoice_id")?;
        self.http
            .request_json::<(), Invoice>(
                Method::GET,
                &format!("/v1/invoices/{id}"),
                None,
                false,
                false,
                options,
            )
            .await
    }

    pub async fn stream_events(
        &self,
        invoice_id: &str,
        options: Option<&RequestOptions>,
    ) -> Result<InvoiceEventStream, JamsrPayError> {
        let id = encode_path_segment(invoice_id, "invoice_id")?;
        let resp = self
            .http
            .request_stream(&format!("/v1/invoices/{id}/events"), options)
            .await?;
        Ok(InvoiceEventStream::new(resp))
    }
}
