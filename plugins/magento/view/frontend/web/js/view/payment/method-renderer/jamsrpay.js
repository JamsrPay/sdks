define([
  "Magento_Checkout/js/view/payment/default",
  "mage/url"
], function (Component, url) {
  "use strict";
  return Component.extend({
    defaults: {
      template: "JamsrPay_Gateway/payment/jamsrpay",
      redirectAfterPlaceOrder: false
    },
    afterPlaceOrder: function () {
      var cfg = (window.checkoutConfig && window.checkoutConfig.payment && window.checkoutConfig.payment.jamsrpay) || {};
      window.location.replace(cfg.redirectUrl || url.build("jamsrpay/checkout/redirect"));
    }
  });
});
