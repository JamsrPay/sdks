package jamsrpay

import (
	"encoding/json"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"
)

// ConfigError indicates invalid SDK configuration, credentials, or parameters.
type ConfigError struct {
	Code    string
	Message string
}

func (e *ConfigError) Error() string {
	return e.Message
}

// APIError normalizes RFC 7807 ProblemDetails (billing-service) and ApiErrorPayload (asset/store).
type APIError struct {
	Status            int
	Code              string
	Message           string
	Title             *string
	Detail            *string
	Type              *string
	Field             *string
	RequestID         *string
	Retryable         bool
	RetryAfterSeconds *int
	RawBody           any
}

func (e *APIError) Error() string {
	return fmt.Sprintf("jamsrpay api error (status=%d, code=%s): %s", e.Status, e.Code, e.Message)
}

// NetworkError represents transport failures, timeouts, or SSE framing errors.
type NetworkError struct {
	Code      string
	Message   string
	IsTimeout bool
	Cause     error
}

func (e *NetworkError) Error() string {
	return e.Message
}

func (e *NetworkError) Unwrap() error {
	return e.Cause
}

// WebhookError indicates local webhook signature or payload validation failure.
type WebhookError struct {
	Code    string
	Message string
}

func (e *WebhookError) Error() string {
	return e.Message
}

const (
	WebhookErrSignatureMissing       = "WEBHOOK_SIGNATURE_MISSING"
	WebhookErrSignatureInvalidFormat = "WEBHOOK_SIGNATURE_INVALID_FORMAT"
	WebhookErrTimestampExpired       = "WEBHOOK_TIMESTAMP_EXPIRED"
	WebhookErrSignatureMismatch      = "WEBHOOK_SIGNATURE_MISMATCH"
	WebhookErrInvalidPayload         = "WEBHOOK_INVALID_PAYLOAD"
)

// IsRetryableStatus returns true for 409, 429, and 5xx HTTP statuses.
func IsRetryableStatus(status int) bool {
	return status == http.StatusConflict || status == http.StatusTooManyRequests || status >= 500
}

// ParseRetryAfterSeconds parses integer seconds or an HTTP date Retry-After header.
func ParseRetryAfterSeconds(header string) *int {
	trimmed := strings.TrimSpace(header)
	if trimmed == "" {
		return nil
	}
	if n, err := strconv.Atoi(trimmed); err == nil && n >= 0 {
		return &n
	}
	if t, err := http.ParseTime(trimmed); err == nil {
		secs := int(time.Until(t).Seconds() + 0.999)
		if secs < 0 {
			secs = 0
		}
		return &secs
	}
	return nil
}

func nonEmptyStr(v any) *string {
	s, ok := v.(string)
	if !ok || strings.TrimSpace(s) == "" {
		return nil
	}
	return &s
}

// NormalizeAPIError parses ProblemDetails or ApiErrorPayload JSON into *APIError.
func NormalizeAPIError(httpStatus int, headers http.Header, rawBody []byte) *APIError {
	var headerReqID *string
	if headers != nil {
		if rid := strings.TrimSpace(headers.Get("X-Request-Id")); rid != "" {
			headerReqID = &rid
		}
	}

	var retryAfter *int
	if headers != nil {
		retryAfter = ParseRetryAfterSeconds(headers.Get("Retry-After"))
	}

	trimmed := strings.TrimSpace(string(rawBody))
	if trimmed != "" {
		var bodyMap map[string]any
		if err := json.Unmarshal(rawBody, &bodyMap); err == nil && bodyMap != nil {
			status := httpStatus
			if rawStatus, ok := bodyMap["status"].(float64); ok {
				status = int(rawStatus)
			}
			code := fmt.Sprintf("HTTP_%d", status)
			if c := nonEmptyStr(bodyMap["code"]); c != nil {
				code = *c
			}
			title := nonEmptyStr(bodyMap["title"])
			detail := nonEmptyStr(bodyMap["detail"])
			bodyMsg := nonEmptyStr(bodyMap["message"])
			typeURI := nonEmptyStr(bodyMap["type"])
			field := nonEmptyStr(bodyMap["field"])
			reqID := nonEmptyStr(bodyMap["request_id"])
			if reqID == nil {
				reqID = headerReqID
			}

			msg := fmt.Sprintf("JamsrPay API error (%d)", status)
			switch {
			case detail != nil:
				msg = *detail
			case bodyMsg != nil:
				msg = *bodyMsg
			case title != nil:
				msg = *title
			}

			return &APIError{
				Status:            status,
				Code:              code,
				Message:           msg,
				Title:             title,
				Detail:            detail,
				Type:              typeURI,
				Field:             field,
				RequestID:         reqID,
				Retryable:         IsRetryableStatus(status),
				RetryAfterSeconds: retryAfter,
				RawBody:           bodyMap,
			}
		}
	}

	msg := fmt.Sprintf("JamsrPay API error (%d)", httpStatus)
	var rawVal any
	if trimmed != "" {
		msg = trimmed
		rawVal = trimmed
	}

	return &APIError{
		Status:            httpStatus,
		Code:              fmt.Sprintf("HTTP_%d", httpStatus),
		Message:           msg,
		RequestID:         headerReqID,
		Retryable:         IsRetryableStatus(httpStatus),
		RetryAfterSeconds: retryAfter,
		RawBody:           rawVal,
	}
}
