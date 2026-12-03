package jamsrpay

import (
	"context"
	"net/http"
)

type PaymentIntentsService struct {
	http *httpTransport
}

func (s *PaymentIntentsService) Create(
	ctx context.Context,
	params CreatePaymentIntentParams,
	opts ...RequestOption,
) (*PaymentIntent, error) {
	var out PaymentIntent
	if err := s.http.requestJSON(ctx, http.MethodPost, "/v1/payment-intents", params, true, true, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *PaymentIntentsService) Get(
	ctx context.Context,
	paymentIntentID string,
	opts ...RequestOption,
) (*PaymentIntent, error) {
	id, err := requirePathParam(paymentIntentID, "paymentIntentID")
	if err != nil {
		return nil, err
	}
	var out PaymentIntent
	if err := s.http.requestJSON(ctx, http.MethodGet, "/v1/payment-intents/"+id, nil, false, false, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *PaymentIntentsService) CreateInvoice(
	ctx context.Context,
	paymentIntentID string,
	params CreateInvoiceForPaymentIntentParams,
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
