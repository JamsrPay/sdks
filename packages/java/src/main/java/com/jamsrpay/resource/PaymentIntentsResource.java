package com.jamsrpay.resource;

import com.jamsrpay.RequestOptions;
import com.jamsrpay.internal.HttpTransport;
import com.jamsrpay.model.CreateInvoiceForPaymentIntentRequest;
import com.jamsrpay.model.CreatePaymentIntentRequest;
import com.jamsrpay.model.Invoice;
import com.jamsrpay.model.PaymentIntent;

public final class PaymentIntentsResource {
    private final HttpTransport http;

    public PaymentIntentsResource(HttpTransport http) {
        this.http = http;
    }

    public PaymentIntent create(CreatePaymentIntentRequest request) {
        return create(request, null);
    }

    public PaymentIntent create(CreatePaymentIntentRequest request, RequestOptions options) {
        return PaymentIntent.fromMap(http.requestJson("POST", "/v1/payment-intents", request.toMap(), true, true, options));
    }

    public PaymentIntent get(String paymentIntentId) {
        return get(paymentIntentId, null);
    }

    public PaymentIntent get(String paymentIntentId, RequestOptions options) {
        String id = HttpTransport.requirePathParam(paymentIntentId, "paymentIntentId");
        return PaymentIntent.fromMap(http.requestJson("GET", "/v1/payment-intents/" + id, null, false, false, options));
    }

    public Invoice createInvoice(String paymentIntentId, CreateInvoiceForPaymentIntentRequest request) {
        return createInvoice(paymentIntentId, request, null);
    }

    public Invoice createInvoice(String paymentIntentId, CreateInvoiceForPaymentIntentRequest request, RequestOptions options) {
        String id = HttpTransport.requirePathParam(paymentIntentId, "paymentIntentId");
        return Invoice.fromMap(http.requestJson("POST", "/v1/payment-intents/" + id + "/invoices", request.toMap(), false, true, options));
    }
}
