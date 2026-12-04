package jamsrpay

import (
	"context"
	"net/http"
)

type InvoicesService struct {
	http *httpTransport
}

func (s *InvoicesService) Create(
	ctx context.Context,
	params CreateInvoiceParams,
	opts ...RequestOption,
) (*Invoice, error) {
	var out Invoice
	if err := s.http.requestJSON(ctx, http.MethodPost, "/v1/invoices", params, true, true, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *InvoicesService) CreateForPayment(
	ctx context.Context,
	paymentIntentID string,
	params CreateInvoiceForPaymentParams,
	opts ...RequestOption,
) (*Invoice, error) {
	id, err := requirePathParam(paymentIntentID, "paymentIntentID")
	if err != nil {
		return nil, err
	}
	var out Invoice
	if err := s.http.requestJSON(ctx, http.MethodPost, "/v1/payment-intents/"+id+"/invoices", params, false, true, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *InvoicesService) Get(
	ctx context.Context,
	invoiceID string,
	opts ...RequestOption,
) (*Invoice, error) {
	id, err := requirePathParam(invoiceID, "invoiceID")
	if err != nil {
		return nil, err
	}
	var out Invoice
	if err := s.http.requestJSON(ctx, http.MethodGet, "/v1/invoices/"+id, nil, false, false, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *InvoicesService) StreamEvents(
	ctx context.Context,
	invoiceID string,
	opts ...RequestOption,
) (*InvoiceEventStream, error) {
	id, err := requirePathParam(invoiceID, "invoiceID")
	if err != nil {
		return nil, err
	}
	resp, err := s.http.requestStream(ctx, "/v1/invoices/"+id+"/events", opts...)
	if err != nil {
		return nil, err
	}
	return newInvoiceEventStream(resp), nil
}
