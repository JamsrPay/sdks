package jamsrpay

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"
)

const DefaultWebhookToleranceSeconds = 300

// ParsedWebhookSignature holds parsed timestamp and v1 digests from Webhook-Signature.
type ParsedWebhookSignature struct {
	Timestamp  int64
	Signatures [][]byte
}

// WebhookVerifyOption configures webhook verification.
type WebhookVerifyOption func(*webhookVerifyConfig)

type webhookVerifyConfig struct {
	toleranceSeconds int
	hasNowTimestamp  bool
	nowTimestamp     int64
}

// WithWebhookTolerance overrides replay protection age window in seconds (0 disables check).
func WithWebhookTolerance(seconds int) WebhookVerifyOption {
	return func(cfg *webhookVerifyConfig) {
		cfg.toleranceSeconds = seconds
	}
}

// WithWebhookNowTimestamp fixes the current Unix timestamp (seconds) for deterministic testing.
func WithWebhookNowTimestamp(unixSeconds int64) WebhookVerifyOption {
	return func(cfg *webhookVerifyConfig) {
		cfg.hasNowTimestamp = true
		cfg.nowTimestamp = unixSeconds
	}
}

// WebhookEvent represents a verified webhook delivery parsed into type + payload.
type WebhookEvent struct {
	Type string          `json:"type"`
	Data json.RawMessage `json:"data"`
}

type InvoiceCreatedWebhookData struct {
	InvoiceID      string       `json:"invoice_id"`
	StoreID        string       `json:"store_id"`
	Address        string       `json:"address"`
	PayableAmount  WebhookMoney `json:"payable_amount"`
	PaymentAssetID string       `json:"payment_asset_id"`
	ExpiresAt      string       `json:"expires_at"`
}

type InvoicePaymentDetectedWebhookData struct {
	InvoiceID        string                   `json:"invoice_id"`
	StoreID          string                   `json:"store_id"`
	PaidAmount       WebhookMoney             `json:"paid_amount"`
	RemainingAmount  WebhookMoney             `json:"remaining_amount"`
	Status           InvoiceStatus            `json:"status"`
	AdditionalStatus *InvoiceAdditionalStatus `json:"additional_status,omitempty"`
}

type InvoiceConfirmationStartedWebhookData struct {
	InvoiceID string `json:"invoice_id"`
	StoreID   string `json:"store_id"`
}

type InvoicePaidWebhookData struct {
	InvoiceID        string                   `json:"invoice_id"`
	StoreID          string                   `json:"store_id"`
	PaidAmount       WebhookMoney             `json:"paid_amount"`
	Status           InvoiceStatus            `json:"status"`
	AdditionalStatus *InvoiceAdditionalStatus `json:"additional_status,omitempty"`
}

type InvoiceExpiredWebhookData struct {
	InvoiceID string `json:"invoice_id"`
	StoreID   string `json:"store_id"`
}

// WebhooksService groups webhook signature verification helpers under client.Webhooks.
type WebhooksService struct{}

func extractWebhookHeader(headerOrHeaders any) string {
	switch h := headerOrHeaders.(type) {
	case string:
		return strings.TrimSpace(h)
	case http.Header:
		return strings.TrimSpace(h.Get("Webhook-Signature"))
	case map[string]string:
		for k, v := range h {
			if strings.EqualFold(k, "Webhook-Signature") {
				return strings.TrimSpace(v)
			}
		}
	case map[string][]string:
		for k, vals := range h {
			if strings.EqualFold(k, "Webhook-Signature") && len(vals) > 0 {
				return strings.TrimSpace(vals[0])
			}
		}
	}
	return ""
}

// ParseWebhookSignatureHeader parses `t={ts},v1={hex}` header strings.
func ParseWebhookSignatureHeader(headerValue string) (*ParsedWebhookSignature, error) {
	trimmed := strings.TrimSpace(headerValue)
	if trimmed == "" {
		return nil, &WebhookError{
			Code:    WebhookErrSignatureMissing,
			Message: "missing Webhook-Signature header",
		}
	}

	var hasTS bool
	var ts int64
	var sigs [][]byte

	for _, part := range strings.Split(trimmed, ",") {
		eq := strings.IndexByte(part, '=')
		if eq <= 0 {
			continue
		}
		k := strings.TrimSpace(part[:eq])
		v := strings.TrimSpace(part[eq+1:])
		switch k {
		case "t":
			if parsed, err := strconv.ParseInt(v, 10, 64); err == nil && parsed >= 0 {
				ts = parsed
				hasTS = true
			}
		case "v1":
			if len(v) == 64 {
				if raw, err := hex.DecodeString(v); err == nil && len(raw) == sha256.Size {
					sigs = append(sigs, raw)
				}
			}
		}
	}

	if !hasTS || len(sigs) == 0 {
		return nil, &WebhookError{
			Code:    WebhookErrSignatureInvalidFormat,
			Message: "malformed Webhook-Signature header; expected t={unix_timestamp},v1={sha256_hex}",
		}
	}

	return &ParsedWebhookSignature{Timestamp: ts, Signatures: sigs}, nil
}

// SignWebhookPayload computes a `t={ts},v1={hex}` header for testing/simulation.
func SignWebhookPayload(rawBody []byte, secret string, timestamp int64) (string, error) {
	if secret == "" {
		return "", &ConfigError{Code: "CONFIG_ERROR", Message: "webhook secret cannot be empty"}
	}
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(strconv.FormatInt(timestamp, 10)))
	mac.Write([]byte{'.'})
	mac.Write(rawBody)
	return fmt.Sprintf("t=%d,v1=%s", timestamp, hex.EncodeToString(mac.Sum(nil))), nil
}

// VerifyWebhookSignature validates HMAC-SHA256 signature and timestamp window against rawBody bytes.
func VerifyWebhookSignature(
	rawBody []byte,
	headerOrHeaders any,
	secret string,
	opts ...WebhookVerifyOption,
) (*ParsedWebhookSignature, error) {
	if secret == "" {
		return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "webhook secret cannot be empty"}
	}

	cfg := webhookVerifyConfig{toleranceSeconds: DefaultWebhookToleranceSeconds}
	for _, opt := range opts {
		if opt != nil {
			opt(&cfg)
		}
	}
	if cfg.toleranceSeconds < 0 {
		return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "toleranceSeconds cannot be negative"}
	}

	headerVal := extractWebhookHeader(headerOrHeaders)
	parsed, err := ParseWebhookSignatureHeader(headerVal)
	if err != nil {
		return nil, err
	}

	if cfg.toleranceSeconds > 0 {
		nowTS := time.Now().Unix()
		if cfg.hasNowTimestamp {
			nowTS = cfg.nowTimestamp
		}
		diff := nowTS - parsed.Timestamp
		if diff < 0 {
			diff = -diff
		}
		if diff > int64(cfg.toleranceSeconds) {
			return nil, &WebhookError{
				Code:    WebhookErrTimestampExpired,
				Message: fmt.Sprintf("webhook timestamp %d exceeds %ds tolerance window (now=%d)", parsed.Timestamp, cfg.toleranceSeconds, nowTS),
			}
		}
	}

	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(strconv.FormatInt(parsed.Timestamp, 10)))
	mac.Write([]byte{'.'})
	mac.Write(rawBody)
	expected := mac.Sum(nil)

	for _, candidate := range parsed.Signatures {
		if hmac.Equal(expected, candidate) {
			return parsed, nil
		}
	}

	return nil, &WebhookError{
		Code:    WebhookErrSignatureMismatch,
		Message: "webhook signature mismatch",
	}
}

// ConstructWebhookEvent verifies rawBody signature and parses the envelope into WebhookEvent.
func ConstructWebhookEvent(
	rawBody []byte,
	headerOrHeaders any,
	secret string,
	opts ...WebhookVerifyOption,
) (*WebhookEvent, error) {
	if _, err := VerifyWebhookSignature(rawBody, headerOrHeaders, secret, opts...); err != nil {
		return nil, err
	}

	var ev WebhookEvent
	if err := json.Unmarshal(rawBody, &ev); err != nil {
		return nil, &WebhookError{
			Code:    WebhookErrInvalidPayload,
			Message: fmt.Sprintf("invalid webhook JSON payload: %v", err),
		}
	}

	switch ev.Type {
	case "invoice.created",
		"invoice.payment_detected",
		"invoice.confirmation_started",
		"invoice.paid",
		"invoice.expired":
	default:
		return nil, &WebhookError{
			Code:    WebhookErrInvalidPayload,
			Message: fmt.Sprintf("unsupported webhook event type %q", ev.Type),
		}
	}

	trimmedData := strings.TrimSpace(string(ev.Data))
	if len(trimmedData) == 0 || trimmedData[0] != '{' {
		return nil, &WebhookError{
			Code:    WebhookErrInvalidPayload,
			Message: "webhook payload missing valid `data` object",
		}
	}

	return &ev, nil
}

func (w *WebhooksService) ParseHeader(headerValue string) (*ParsedWebhookSignature, error) {
	return ParseWebhookSignatureHeader(headerValue)
}

func (w *WebhooksService) SignPayload(rawBody []byte, secret string, timestamp int64) (string, error) {
	return SignWebhookPayload(rawBody, secret, timestamp)
}

func (w *WebhooksService) VerifySignature(rawBody []byte, headerOrHeaders any, secret string, opts ...WebhookVerifyOption) (*ParsedWebhookSignature, error) {
	return VerifyWebhookSignature(rawBody, headerOrHeaders, secret, opts...)
}

func (w *WebhooksService) ConstructEvent(rawBody []byte, headerOrHeaders any, secret string, opts ...WebhookVerifyOption) (*WebhookEvent, error) {
	return ConstructWebhookEvent(rawBody, headerOrHeaders, secret, opts...)
}
