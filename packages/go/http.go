package jamsrpay

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math/big"
	"net"
	"net/http"
	"net/url"
	"strings"
	"time"
)

const (
	defaultTimeout        = 30 * time.Second
	defaultMaxRetries     = 2
	maxIdempotencyKeyLen  = 256
	maxRetryDelay         = 30 * time.Second
	baseRetryDelay        = 250 * time.Millisecond
)

// RequestOption customizes a single HTTP API call.
type RequestOption func(*requestConfig)

type requestConfig struct {
	idempotencyKey *string
	headers        http.Header
	timeout        *time.Duration
}

// WithIdempotencyKey sets the `Idempotency-Key` header (1..=256 characters).
func WithIdempotencyKey(key string) RequestOption {
	return func(rc *requestConfig) {
		rc.idempotencyKey = &key
	}
}

// WithRequestHeader sets a custom header for a single API request.
func WithRequestHeader(key, value string) RequestOption {
	return func(rc *requestConfig) {
		if rc.headers == nil {
			rc.headers = make(http.Header)
		}
		rc.headers.Set(key, value)
	}
}

// WithRequestTimeout overrides the client timeout for a single API request.
func WithRequestTimeout(d time.Duration) RequestOption {
	return func(rc *requestConfig) {
		rc.timeout = &d
	}
}

func requirePathParam(value, name string) (string, error) {
	trimmed := strings.TrimSpace(value)
	if trimmed == "" {
		return "", &ConfigError{
			Code:    "CONFIG_ERROR",
			Message: fmt.Sprintf("%s is required and cannot be empty", name),
		}
	}
	return url.PathEscape(trimmed), nil
}

func newUUIDv4() (string, error) {
	var b [16]byte
	if _, err := rand.Read(b[:]); err != nil {
		return "", err
	}
	b[6] = (b[6] & 0x0f) | 0x40
	b[8] = (b[8] & 0x3f) | 0x80
	return fmt.Sprintf("%08x-%04x-%04x-%04x-%012x",
		b[0:4], b[4:6], b[6:8], b[8:10], b[10:16]), nil
}

func isTimeoutErr(err error) bool {
	if errors.Is(err, context.DeadlineExceeded) {
		return true
	}
	var netErr net.Error
	return errors.As(err, &netErr) && netErr.Timeout()
}

func retryDelay(attempt int, retryAfterSeconds *int) time.Duration {
	if retryAfterSeconds != nil && *retryAfterSeconds >= 0 {
		d := time.Duration(*retryAfterSeconds) * time.Second
		if d > maxRetryDelay {
			return maxRetryDelay
		}
		return d
	}
	d := baseRetryDelay << attempt
	if d > maxRetryDelay {
		d = maxRetryDelay
	}
	var jitter time.Duration
	if n, err := rand.Int(rand.Reader, big.NewInt(100)); err == nil {
		jitter = time.Duration(n.Int64()) * time.Millisecond
	}
	if d+jitter > maxRetryDelay {
		return maxRetryDelay
	}
	return d + jitter
}

func sleepContext(ctx context.Context, d time.Duration) error {
	if d <= 0 {
		return nil
	}
	timer := time.NewTimer(d)
	defer timer.Stop()
	select {
	case <-ctx.Done():
		return &NetworkError{
			Code:      "NETWORK_ERROR",
			Message:   "request aborted by context",
			IsTimeout: errors.Is(ctx.Err(), context.DeadlineExceeded),
			Cause:     ctx.Err(),
		}
	case <-timer.C:
		return nil
	}
}

type httpTransport struct {
	client          *http.Client
	apiKey          string
	baseURL         string
	timeout         time.Duration
	maxRetries      int
	autoIdempotency bool
	userAgent       string
	defaultHeaders  http.Header
}

func (t *httpTransport) requestJSON(
	ctx context.Context,
	method string,
	path string,
	body any,
	requiresAuth bool,
	supportsIdempotency bool,
	out any,
	opts ...RequestOption,
) error {
	resp, err := t.execute(ctx, method, path, body, "application/json", requiresAuth, supportsIdempotency, opts...)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode == http.StatusNoContent {
		return nil
	}
	raw, err := io.ReadAll(resp.Body)
	if err != nil {
		return &NetworkError{
			Code:      "NETWORK_ERROR",
			Message:   fmt.Sprintf("failed reading response body: %v", err),
			IsTimeout: isTimeoutErr(err),
			Cause:     err,
		}
	}
	if len(bytes.TrimSpace(raw)) == 0 || out == nil {
		return nil
	}
	if err := json.Unmarshal(raw, out); err != nil {
		return &NetworkError{
			Code:    "NETWORK_ERROR",
			Message: fmt.Sprintf("failed decoding JSON response from %s %s: %v", method, path, err),
			Cause:   err,
		}
	}
	return nil
}

func (t *httpTransport) requestStream(
	ctx context.Context,
	path string,
	opts ...RequestOption,
) (*http.Response, error) {
	return t.execute(ctx, http.MethodGet, path, nil, "text/event-stream", false, false, opts...)
}

func (t *httpTransport) execute(
	ctx context.Context,
	method string,
	path string,
	body any,
	accept string,
	requiresAuth bool,
	supportsIdempotency bool,
	opts ...RequestOption,
) (*http.Response, error) {
	if ctx == nil {
		ctx = context.Background()
	}
	if requiresAuth && t.apiKey == "" {
		return nil, &ConfigError{
			Code:    "CONFIG_ERROR",
			Message: fmt.Sprintf("an API key is required for %s %s", method, path),
		}
	}

	var rc requestConfig
	for _, opt := range opts {
		if opt != nil {
			opt(&rc)
		}
	}

	timeout := t.timeout
	if rc.timeout != nil {
		if *rc.timeout <= 0 {
			return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "request timeout must be positive"}
		}
		timeout = *rc.timeout
	}

	var idemKey string
	if rc.idempotencyKey != nil {
		if len(*rc.idempotencyKey) == 0 || len(*rc.idempotencyKey) > maxIdempotencyKeyLen {
			return nil, &ConfigError{
				Code:    "CONFIG_ERROR",
				Message: fmt.Sprintf("idempotencyKey must be between 1 and %d characters", maxIdempotencyKeyLen),
			}
		}
		idemKey = *rc.idempotencyKey
	} else if supportsIdempotency && t.autoIdempotency {
		generated, err := newUUIDv4()
		if err != nil {
			return nil, err
		}
		idemKey = generated
	}

	canRetry := method == http.MethodGet || idemKey != ""
	maxAttempts := 1
	if canRetry {
		maxAttempts += t.maxRetries
	}

	var serialized []byte
	if body != nil {
		var err error
		serialized, err = json.Marshal(body)
		if err != nil {
			return nil, &ConfigError{
				Code:    "CONFIG_ERROR",
				Message: fmt.Sprintf("failed encoding request payload: %v", err),
			}
		}
	}

	normalizedPath := path
	if !strings.HasPrefix(normalizedPath, "/") {
		normalizedPath = "/" + normalizedPath
	}
	fullURL := t.baseURL + normalizedPath

	for attempt := 0; attempt < maxAttempts; attempt++ {
		if err := ctx.Err(); err != nil {
			return nil, &NetworkError{
				Code:      "NETWORK_ERROR",
				Message:   fmt.Sprintf("request canceled before send: %v", err),
				IsTimeout: errors.Is(err, context.DeadlineExceeded),
				Cause:     err,
			}
		}

		attemptCtx := ctx
		var cancel context.CancelFunc
		if accept != "text/event-stream" {
			attemptCtx, cancel = context.WithTimeout(ctx, timeout)
		}

		var bodyReader io.Reader
		if serialized != nil {
			bodyReader = bytes.NewReader(serialized)
		}

		req, err := http.NewRequestWithContext(attemptCtx, method, fullURL, bodyReader)
		if err != nil {
			if cancel != nil {
				cancel()
			}
			return nil, &ConfigError{
				Code:    "CONFIG_ERROR",
				Message: fmt.Sprintf("invalid request URL %q: %v", fullURL, err),
			}
		}

		for k, vals := range t.defaultHeaders {
			for _, v := range vals {
				req.Header.Add(k, v)
			}
		}
		req.Header.Set("Accept", accept)
		req.Header.Set("User-Agent", t.userAgent)
		if t.apiKey != "" {
			req.Header.Set("x-api-key", t.apiKey)
		}
		if idemKey != "" {
			req.Header.Set("Idempotency-Key", idemKey)
		}
		if serialized != nil {
			req.Header.Set("Content-Type", "application/json")
		}
		for k, vals := range rc.headers {
			for _, v := range vals {
				req.Header.Set(k, v)
			}
		}

		resp, err := t.client.Do(req)
		if err != nil {
			if cancel != nil {
				cancel()
			}
			if ctx.Err() != nil {
				return nil, &NetworkError{
					Code:      "NETWORK_ERROR",
					Message:   fmt.Sprintf("request aborted (%s %s): %v", method, path, ctx.Err()),
					IsTimeout: errors.Is(ctx.Err(), context.DeadlineExceeded),
					Cause:     err,
				}
			}
			timedOut := isTimeoutErr(err)
			netErr := &NetworkError{
				Code:      "NETWORK_ERROR",
				Message:   fmt.Sprintf("network request failed (%s %s): %v", method, path, err),
				IsTimeout: timedOut,
				Cause:     err,
			}
			if timedOut {
				netErr.Code = "REQUEST_TIMEOUT"
			}
			if canRetry && attempt+1 < maxAttempts {
				if sleepErr := sleepContext(ctx, retryDelay(attempt, nil)); sleepErr != nil {
					return nil, sleepErr
				}
				continue
			}
			return nil, netErr
		}

		if resp.StatusCode >= 200 && resp.StatusCode < 300 {
			if cancel != nil {
				// Wrap body close so per-request timeout stays active until caller finishes reading body.
				resp.Body = &cancelClosingReader{ReadCloser: resp.Body, cancel: cancel}
			}
			return resp, nil
		}

		errBytes, _ := io.ReadAll(resp.Body)
		resp.Body.Close()
		if cancel != nil {
			cancel()
		}
		apiErr := NormalizeAPIError(resp.StatusCode, resp.Header, errBytes)
		if canRetry && attempt+1 < maxAttempts && IsRetryableStatus(resp.StatusCode) {
			if sleepErr := sleepContext(ctx, retryDelay(attempt, apiErr.RetryAfterSeconds)); sleepErr != nil {
				return nil, sleepErr
			}
			continue
		}
		return nil, apiErr
	}

	return nil, &NetworkError{
		Code:    "NETWORK_ERROR",
		Message: fmt.Sprintf("request failed after %d attempt(s)", maxAttempts),
	}
}

type cancelClosingReader struct {
	io.ReadCloser
	cancel context.CancelFunc
}

func (r *cancelClosingReader) Close() error {
	err := r.ReadCloser.Close()
	r.cancel()
	return err
}
