{
    "name": "Payment Provider: JamsrPay",
    "version": "17.0.0.1.0",
    "category": "Accounting/Payment Providers",
    "sequence": 350,
    "summary": "Accept cryptocurrency payments via JamsrPay hosted checkout and HMAC-verified webhooks.",
    "author": "JamsrPay",
    "website": "https://jamsrpay.cloud",
    "depends": ["payment"],
    "external_dependencies": {
        "python": ["jamsrpay"],
    },
    "data": [
        "views/payment_provider_views.xml",
        "views/payment_jamsrpay_templates.xml",
        "data/payment_method_data.xml",
        "data/payment_provider_data.xml",
    ],
    "post_init_hook": "post_init_hook",
    "uninstall_hook": "uninstall_hook",
    "license": "MIT",
}
