from decimal import Decimal
import logging
from werkzeug import urls

from jamsrpay import RequestOptions
from odoo import _, models
from odoo.exceptions import ValidationError

_logger = logging.getLogger(__name__)


class PaymentTransaction(models.Model):
    _inherit = "payment.transaction"

    def _get_specific_rendering_values(self, processing_values):
        res = super()._get_specific_rendering_values(processing_values)
        if self.provider_code != "jamsrpay":
            return res

        base_url = self.provider_id.get_base_url()
        return_url = urls.url_join(base_url, "/payment/jamsrpay/return")
        amount_str = format(Decimal(str(self.amount)).normalize(), "f")
        if "." in amount_str:
            amount_str = amount_str.rstrip("0").rstrip(".")

        client = self.provider_id._jamsrpay_make_client()
        intent = client.payment_intents.create(
            pricing_amount=amount_str,
            pricing_currency=self.currency_id.name,
            external_id=self.reference,
            redirect_url=return_url,
            payment_title=f"Odoo {self.reference}",
            options=RequestOptions(idempotency_key=f"odoo_{self.reference}_{amount_str}_{self.currency_id.name}"),
        )

        self.provider_reference = intent.id
        return {"api_url": intent.checkout_url}

    def _get_tx_from_notification_data(self, provider_code, notification_data):
        tx = super()._get_tx_from_notification_data(provider_code, notification_data)
        if provider_code != "jamsrpay" or len(tx) == 1:
            return tx

        reference = notification_data.get("external_id")
        if not reference:
            raise ValidationError("JamsrPay: " + _("Missing external_id transaction reference."))

        tx = self.search([("reference", "=", reference), ("provider_code", "=", "jamsrpay")])
        if not tx:
            raise ValidationError("JamsrPay: " + _("No transaction found matching reference %s.", reference))
        return tx

    def _process_notification_data(self, notification_data):
        super()._process_notification_data(notification_data)
        if self.provider_code != "jamsrpay":
            return

        pricing_currency = (notification_data.get("pricing_currency") or "").upper()
        pricing_amount = notification_data.get("pricing_amount")
        if pricing_currency and pricing_currency != self.currency_id.name.upper():
            raise ValidationError(
                f"JamsrPay currency mismatch: expected {self.currency_id.name}, got {pricing_currency}."
            )
        if pricing_amount is not None:
            if Decimal(str(pricing_amount)) < Decimal(str(self.amount)):
                raise ValidationError(
                    f"JamsrPay underpaid pricing amount: expected >= {self.amount}, got {pricing_amount}."
                )

        invoice_id = notification_data.get("invoice_id")
        if invoice_id:
            self.provider_reference = invoice_id

        event_type = notification_data.get("event_type")
        invoice_status = notification_data.get("invoice_status")

        if event_type == "invoice.paid" and invoice_status == "PAID":
            self._set_done()
        elif event_type in ("invoice.payment_detected", "invoice.confirmation_started"):
            if self.state not in ("done", "authorized"):
                self._set_pending()
        elif event_type == "invoice.expired" and invoice_status == "EXPIRED":
            if self.state not in ("done", "authorized"):
                self._set_canceled()
        else:
            _logger.info("Unhandled JamsrPay event %s (status=%s) for %s", event_type, invoice_status, self.reference)
