from jamsrpay import JamsrPay
from odoo import fields, models

SUPPORTED_CURRENCIES = (
    "USD", "EUR", "GBP", "INR", "CAD", "CHF", "HKD", "ILS", "JPY", "PHP",
    "TRX", "USDT", "BNB", "USDC", "DAI", "EURC", "ETH", "POL", "BTC", "LTC", "SOL",
)


class PaymentProvider(models.Model):
    _inherit = "payment.provider"

    code = fields.Selection(
        selection_add=[("jamsrpay", "JamsrPay")],
        ondelete={"jamsrpay": "set default"},
    )
    jamsrpay_api_key = fields.Char(
        string="JamsrPay API Secret Key",
        required_if_provider="jamsrpay",
        groups="base.group_system",
    )
    jamsrpay_webhook_secret = fields.Char(
        string="JamsrPay Webhook Signing Secret",
        required_if_provider="jamsrpay",
        groups="base.group_system",
    )
    jamsrpay_custom_base_url = fields.Char(
        string="Custom API Base URL (Optional)",
        groups="base.group_system",
    )

    def _get_supported_currencies(self):
        supported = super()._get_supported_currencies()
        if self.code == "jamsrpay":
            supported = supported.filtered(lambda c: c.name in SUPPORTED_CURRENCIES)
        return supported

    def _jamsrpay_make_client(self) -> JamsrPay:
        self.ensure_one()
        env = "sandbox" if getattr(self, "state", "enabled") == "test" else "production"
        base_url = (self.jamsrpay_custom_base_url or "").strip() or None
        return JamsrPay(
            api_key=(self.jamsrpay_api_key or "").strip(),
            environment=env if not (self.jamsrpay_api_key or "").strip().startswith(("apisec_live_", "apisec_test_")) else None,
            base_url=base_url,
        )
