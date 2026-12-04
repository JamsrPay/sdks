package com.jamsrpay.resource;

import com.jamsrpay.RequestOptions;
import com.jamsrpay.internal.HttpTransport;
import com.jamsrpay.model.CreateInvoiceForPaymentRequest;
import com.jamsrpay.model.CreateInvoiceRequest;
import com.jamsrpay.model.Invoice;
import com.jamsrpay.sse.InvoiceEventStream;
import java.io.InputStream;
import java.net.http.HttpResponse;

public final class InvoicesResource {
    private final HttpTransport http;

    public InvoicesResource(HttpTransport http) {
        this.http = http;
    }

    public Invoice create(CreateInvoiceRequest request) {
        return create(request, null);
    }

    public Invoice create(CreateInvoiceRequest request, RequestOptions options) {
        return Invoice.fromMap(http.requestJson("POST", "/v1/invoices", request.toMap(), true, true, options));
    }

    public Invoice createForPayment(String paymentIntentId, CreateInvoiceForPaymentRequest request) {
        return createForPayment(paymentIntentId, request, null);
    }

    public Invoice createForPayment(String paymentIntentId, CreateInvoiceForPaymentRequest request, RequestOptions options) {
        String id = HttpTransport.requirePathParam(paymentIntentId, "paymentIntentId");
        return Invoice.fromMap(http.requestJson("POST", "/v1/payment-intents/" + id + "/invoices", request.toMap(), false, true, options));
    }

    public Invoice get(String invoiceId) {
        return get(invoiceId, null);
    }

    public Invoice get(String invoiceId, RequestOptions options) {
        String id = HttpTransport.requirePathParam(invoiceId, "invoiceId");
        return Invoice.fromMap(http.requestJson("GET", "/v1/invoices/" + id, null, false, false, options));
    }

    public InvoiceEventStream streamEvents(String invoiceId) {
        return streamEvents(invoiceId, null);
    }

    public InvoiceEventStream streamEvents(String invoiceId, RequestOptions options) {
        String id = HttpTransport.requirePathParam(invoiceId, "invoiceId");
        HttpResponse<InputStream> resp = http.requestStream("/v1/invoices/" + id + "/events", options);
        return new InvoiceEventStream(resp.body());
    }
}
