define([
  "uiComponent",
  "Magento_Checkout/js/model/payment/renderer-list"
], function (Component, rendererList) {
  "use strict";
  rendererList.push({
    type: "jamsrpay",
    component: "JamsrPay_Gateway/js/view/payment/method-renderer/jamsrpay"
  });
  return Component.extend({});
});
