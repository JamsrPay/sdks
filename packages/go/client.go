package jamsrpay

import (
	"fmt"
	"net/http"
	"strings"
	"time"
)

// Client is the JamsrPay REST & webhook client.
type Client struct {
	Invoices       *InvoicesService
	PaymentIntents *PaymentIntentsService
	Assets         *AssetsService
	StoreAssets    *StoreAssetsService
	Webhooks       *WebhooksService

	Environment Environment
	BaseURL     string
}

type clientOptions struct {
	environment     *Environment
	baseURL         *string
	timeout         time.Duration
	maxRetries      int
	autoIdempotency bool
	httpClient      *http.Client
	defaultHeaders  http.Header
	userAgent       string
}

// ClientOption configures NewClient.
type ClientOption func(*clientOptions)

func WithEnvironment(env Environment) ClientOption {
	return func(c *clientOptions) {
		c.environment = &env
	}
}

func WithBaseURL(baseURL string) ClientOption {
	return func(c *clientOptions) {
		c.baseURL = &baseURL
	}
}

func WithTimeout(d time.Duration) ClientOption {
	return func(c *clientOptions) {
		c.timeout = d
	}
}

func WithMaxRetries(n int) ClientOption {
	return func(c *clientOptions) {
		c.maxRetries = n
	}
}

func WithAutoIdempotency(enabled bool) ClientOption {
	return func(c *clientOptions) {
		c.autoIdempotency = enabled
	}
}

func WithHTTPClient(hc *http.Client) ClientOption {
	return func(c *clientOptions) {
		c.httpClient = hc
	}
}

func WithDefaultHeader(key, value string) ClientOption {
	return func(c *clientOptions) {
		if c.defaultHeaders == nil {
			c.defaultHeaders = make(http.Header)
		}
		c.defaultHeaders.Set(key, value)
	}
}

func WithUserAgent(ua string) ClientOption {
	return func(c *clientOptions) {
		c.userAgent = ua
	}
}

// InferEnvironmentFromAPIKey determines environment from `apisec_live_*` or `apisec_test_*`.
func InferEnvironmentFromAPIKey(apiKey string) (Environment, bool) {
	if strings.HasPrefix(apiKey, LiveAPIKeyPrefix) {
		return EnvironmentProduction, true
	}
	if strings.HasPrefix(apiKey, TestAPIKeyPrefix) {
		return EnvironmentSandbox, true
	}
	return "", false
}

// NewClient constructs a configured *Client. Pass `""` as apiKey for unauthenticated public routes.
func NewClient(apiKey string, opts ...ClientOption) (*Client, error) {
	cfg := clientOptions{
		timeout:         defaultTimeout,
		maxRetries:      defaultMaxRetries,
		autoIdempotency: true,
		userAgent:       "jamsrpay-go/" + SDKVersion,
	}
	for _, opt := range opts {
		if opt != nil {
			opt(&cfg)
		}
	}

	if cfg.timeout <= 0 {
		return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "timeout must be positive"}
	}
	if cfg.maxRetries < 0 {
		return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "maxRetries must be non-negative"}
	}

	trimmedKey := strings.TrimSpace(apiKey)
	if apiKey != "" && trimmedKey == "" {
		return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "apiKey cannot be whitespace"}
	}

	inferredEnv, hasInferred := InferEnvironmentFromAPIKey(trimmedKey)

	var customBaseURL string
	if cfg.baseURL != nil {
		customBaseURL = strings.TrimRight(strings.TrimSpace(*cfg.baseURL), "/")
		if customBaseURL == "" {
			return nil, &ConfigError{Code: "CONFIG_ERROR", Message: "baseURL cannot be empty"}
		}
	}

	if cfg.environment != nil && *cfg.environment != EnvironmentProduction && *cfg.environment != EnvironmentSandbox {
		return nil, &ConfigError{
			Code:    "CONFIG_ERROR",
			Message: fmt.Sprintf("unsupported environment %q", *cfg.environment),
		}
	}

	if hasInferred && cfg.environment != nil && inferredEnv != *cfg.environment && customBaseURL == "" {
		return nil, &ConfigError{
			Code:    "CONFIG_ERROR",
			Message: fmt.Sprintf("API key prefix implies %q environment which conflicts with explicit %q", inferredEnv, *cfg.environment),
		}
	}

	if trimmedKey != "" && !hasInferred && cfg.environment == nil && customBaseURL == "" {
		return nil, &ConfigError{
			Code:    "CONFIG_ERROR",
			Message: "unrecognized apiKey prefix; expected apisec_live_* or apisec_test_*, or set WithEnvironment / WithBaseURL",
		}
	}

	env := EnvironmentProduction
	if cfg.environment != nil {
		env = *cfg.environment
	} else if hasInferred {
		env = inferredEnv
	}

	baseURL := customBaseURL
	if baseURL == "" {
		if env == EnvironmentSandbox {
			baseURL = SandboxBaseURL
		} else {
			baseURL = ProductionBaseURL
		}
	}

	hc := cfg.httpClient
	if hc == nil {
		hc = &http.Client{}
	}

	transport := &httpTransport{
		client:          hc,
		apiKey:          trimmedKey,
		baseURL:         baseURL,
		timeout:         cfg.timeout,
		maxRetries:      cfg.maxRetries,
		autoIdempotency: cfg.autoIdempotency,
		userAgent:       cfg.userAgent,
		defaultHeaders:  cfg.defaultHeaders,
	}

	return &Client{
		Invoices:       &InvoicesService{http: transport},
		PaymentIntents: &PaymentIntentsService{http: transport},
		Assets:         &AssetsService{http: transport},
		StoreAssets:    &StoreAssetsService{http: transport},
		Webhooks:       &WebhooksService{},
		Environment:    env,
		BaseURL:        baseURL,
	}, nil
}
