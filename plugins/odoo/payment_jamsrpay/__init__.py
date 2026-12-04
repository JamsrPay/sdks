from . import controllers
from . import models

try:
    from odoo.addons.payment import reset_payment_provider, setup_provider
except ImportError:  # Allow isolated non-Odoo test imports
    reset_payment_provider = None
    setup_provider = None


def post_init_hook(env):
    if setup_provider:
        setup_provider(env, "jamsrpay")


def uninstall_hook(env):
    if reset_payment_provider:
        reset_payment_provider(env, "jamsrpay")
