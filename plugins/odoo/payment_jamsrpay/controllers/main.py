import logging
from werkzeug.exceptions import BadRequest, Forbidden

from jamsrpay import JamsrPayWebhookError, construct_webhook_event
from odoo import http
from odoo.http import request

_logger = logging.getLogger(__name__)


def process_jamsrpay_webhook_payload(provider, raw_body: bytes, headers, now_timestamp=None):
    """Pure testable helper verifying JamsrPay HMAC webhook and reconciling GET /v1/invoices/{id}."""
    secret = (provider.jamsrpay_webhook_secret or "").strip()
    if not secret:
        raise ValueError("JamsrPay webhook secret is not configured.")

    event = construct_webhook_event(
        raw_body=raw_body,
        headers_or_signature=headers,
        secret=secret,
        now_timestamp=now_timestamp,
    )

    client = provider._jamsrpay_make_client()
    invoice = client.invoices.get(event.data.invoice_id)

    pricing_currency = invoice.amounts.pricing.currency if invoice.amounts and invoice.amounts.pricing else None
    pricing_amount = invoice.amounts.pricing.formatted if invoice.amounts and invoice.amounts.pricing else None

    return {
        "event_type": event.type,
        "invoice_id": invoice.id,
        "invoice_status": invoice.status.value if hasattr(invoice.status, "value") else str(invoice.status),
        "payment_intent_id": invoice.payment_intent.id if invoice.payment_intent else None,
        "external_id": invoice.payment_intent.external_id if invoice.payment_intent else None,
        "pricing_currency": pricing_currency,
        "pricing_amount": pricing_amount,
    }


class JamsrPayController(http.Controller):
    _return_url = "/payment/jamsrpay/return"
    _webhook_url = "/payment/jamsrpay/webhook"

    @http.route(_return_url, type="http", auth="public", methods=["GET", "POST"], csrf=False, save_session=False)
    def jamsrpay_return_from_checkout(self, **data):
        return request.redirect("/payment/status")

    @http.route(_webhook_url, type="http", auth="public", methods=["POST"], csrf=False)
    def jamsrpay_webhook(self):
        raw_body = request.httprequest.get_data()
        provider = request.env["payment.provider"].sudo().search([("code", "=", "jamsrpay")], limit=1)
        if not provider:
            raise BadRequest("JamsrPay provider not configured.")

        try:
            notification_data = process_jamsrpay_webhook_payload(
                provider, raw_body, dict(request.httprequest.headers)
            )
            tx_sudo = request.env["payment.transaction"].sudo()._handle_notification_data("jamsrpay", notification_data)
            _logger.info("Processed JamsrPay webhook for tx %s (%s)", tx_sudo.reference, notification_data["event_type"])
        except JamsrPayWebhookError as exc:
            _logger.warning("JamsrPay webhook verification failed: %s", exc)
            raise Forbidden() from exc
        return request.make_json_response({"received": True})
