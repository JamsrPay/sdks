(function () {
  var registry = window.wc && window.wc.wcBlocksRegistry;
  var settingsApi = window.wc && window.wc.wcSettings;
  var el = window.wp && window.wp.element && window.wp.element.createElement;
  var decodeEntities = window.wp && window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities;

  if (!registry || !settingsApi || !el) {
    return;
  }

  var settings = settingsApi.getSetting("jamsrpay_data", {});
  var title = (decodeEntities ? decodeEntities(settings.title || "") : settings.title) || "Pay with Crypto (JamsrPay)";
  var description = (decodeEntities ? decodeEntities(settings.description || "") : settings.description) ||
    "Pay securely with cryptocurrency via JamsrPay.";

  function Content() {
    return el("div", null, description);
  }

  registry.registerPaymentMethod({
    name: "jamsrpay",
    label: el("span", null, title),
    content: el(Content, null),
    edit: el(Content, null),
    canMakePayment: function () {
      return true;
    },
    ariaLabel: title,
    supports: {
      features: settings.supports || ["products"],
    },
  });
})();
