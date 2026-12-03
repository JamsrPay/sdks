package jamsrpay_test

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"sync/atomic"
	"testing"
	"time"

	jamsrpay "github.com/jamsrpay-org/jamsrpay-go"
)

func loadSDKFile(t *testing.T, rel string) []byte {
	t.Helper()
	candidates := []string{
		filepath.Join("..", "..", rel),
		filepath.Join("testdata", "conformance", rel),
	}
	for _, path := range candidates {
		data, err := os.ReadFile(path)
		if err == nil {
			return data
		}
	}
	t.Fatalf("failed reading %s from monorepo or testdata/conformance", rel)
	return nil
}

func TestConformanceFixtures(t *testing.T) {
	t.Run("webhook signatures", func(t *testing.T) {
		var file struct {
			Cases []struct {
				Name              string  `json:"name"`
				Secret            string  `json:"secret"`
				NowTimestamp      int64   `json:"nowTimestamp"`
				ToleranceSeconds  int     `json:"toleranceSeconds"`
				SignatureHeader   string  `json:"signatureHeader"`
				RawBody           string  `json:"rawBody"`
				ExpectedValid     bool    `json:"expectedValid"`
				ExpectedEventType *string `json:"expectedEventType"`
				ExpectedErrorCode *string `json:"expectedErrorCode"`
			} `json:"cases"`
		}
		if err := json.Unmarshal(loadSDKFile(t, "fixtures/webhook-signatures.json"), &file); err != nil {
			t.Fatal(err)
		}
		if len(file.Cases) < 8 {
			t.Fatalf("expected >=8 webhook signature fixtures, got %d", len(file.Cases))
		}

		for _, tc := range file.Cases {
			t.Run(tc.Name, func(t *testing.T) {
				headers := http.Header{"Webhook-Signature": []string{tc.SignatureHeader}}
				ev, err := jamsrpay.ConstructWebhookEvent(
					[]byte(tc.RawBody),
					headers,
					tc.Secret,
					jamsrpay.WithWebhookTolerance(tc.ToleranceSeconds),
					jamsrpay.WithWebhookNowTimestamp(tc.NowTimestamp),
				)
				if tc.ExpectedValid {
					if err != nil {
						t.Fatalf("expected valid webhook, got error: %v", err)
					}
					if tc.ExpectedEventType != nil && ev.Type != *tc.ExpectedEventType {
						t.Fatalf("expected type %s, got %s", *tc.ExpectedEventType, ev.Type)
					}
				} else {
					var wErr *jamsrpay.WebhookError
					if !errors.As(err, &wErr) {
						t.Fatalf("expected *WebhookError, got %T (%v)", err, err)
					}
					if tc.ExpectedErrorCode != nil && wErr.Code != *tc.ExpectedErrorCode {
						t.Fatalf("expected code %s, got %s", *tc.ExpectedErrorCode, wErr.Code)
					}
				}
			})
		}
	})

	t.Run("sign payload roundtrip", func(t *testing.T) {
		body := []byte(`{"type":"invoice.paid","data":{"invoice_id":"inv_1","store_id":"str_1","paid_amount":{"atomic":"10","decimals":6},"status":"PAID"}}`)
		sig, err := jamsrpay.SignWebhookPayload(body, "whsec_test_go", 1764768000)
		if err != nil {
			t.Fatal(err)
		}
		ev, err := jamsrpay.ConstructWebhookEvent(
			body,
			sig,
			"whsec_test_go",
			jamsrpay.WithWebhookNowTimestamp(1764768010),
		)
		if err != nil {
			t.Fatal(err)
		}
		var data jamsrpay.InvoicePaidWebhookData
		if err := json.Unmarshal(ev.Data, &data); err != nil {
			t.Fatal(err)
		}
		if data.InvoiceID != "inv_1" || data.PaidAmount.Atomic != "10" {
			t.Fatalf("unexpected decoded data: %+v", data)
		}
	})

	t.Run("problem details normalization", func(t *testing.T) {
		var file struct {
			Cases []struct {
				Name       string            `json:"name"`
				HTTPStatus int               `json:"httpStatus"`
				Headers    map[string]string `json:"headers"`
				Body       json.RawMessage   `json:"body"`
				Expected   struct {
					Status            int     `json:"status"`
					Code              string  `json:"code"`
					Message           string  `json:"message"`
					Title             *string `json:"title"`
					Type              *string `json:"type"`
					Field             *string `json:"field"`
					RequestID         *string `json:"requestId"`
					Retryable         bool    `json:"retryable"`
					RetryAfterSeconds *int    `json:"retryAfterSeconds"`
				} `json:"expected"`
			} `json:"cases"`
		}
		if err := json.Unmarshal(loadSDKFile(t, "fixtures/problem-details.json"), &file); err != nil {
			t.Fatal(err)
		}

		for _, tc := range file.Cases {
			t.Run(tc.Name, func(t *testing.T) {
				hdr := make(http.Header)
				for k, v := range tc.Headers {
					hdr.Set(k, v)
				}
				err := jamsrpay.NormalizeAPIError(tc.HTTPStatus, hdr, tc.Body)
				if err.Status != tc.Expected.Status || err.Code != tc.Expected.Code || err.Message != tc.Expected.Message || err.Retryable != tc.Expected.Retryable {
					t.Fatalf("mismatch: got %+v expected %+v", err, tc.Expected)
				}
				if (err.Field == nil) != (tc.Expected.Field == nil) || (err.Field != nil && *err.Field != *tc.Expected.Field) {
					t.Fatalf("field mismatch: got %v expected %v", err.Field, tc.Expected.Field)
				}
				if (err.RequestID == nil) != (tc.Expected.RequestID == nil) || (err.RequestID != nil && *err.RequestID != *tc.Expected.RequestID) {
					t.Fatalf("requestId mismatch: got %v expected %v", err.RequestID, tc.Expected.RequestID)
				}
				if (err.RetryAfterSeconds == nil) != (tc.Expected.RetryAfterSeconds == nil) || (err.RetryAfterSeconds != nil && *err.RetryAfterSeconds != *tc.Expected.RetryAfterSeconds) {
					t.Fatalf("retryAfter mismatch: got %v expected %v", err.RetryAfterSeconds, tc.Expected.RetryAfterSeconds)
				}
			})
		}
	})

	t.Run("money string precision", func(t *testing.T) {
		var file struct {
			Cases []struct {
				Name     string          `json:"name"`
				Kind     string          `json:"kind"`
				JSON     json.RawMessage `json:"json"`
				Expected struct {
					Atomic    string  `json:"atomic"`
					Decimals  int     `json:"decimals"`
					Formatted *string `json:"formatted"`
				} `json:"expected"`
			} `json:"cases"`
		}
		if err := json.Unmarshal(loadSDKFile(t, "fixtures/money-serialization.json"), &file); err != nil {
			t.Fatal(err)
		}
		for _, tc := range file.Cases {
			if tc.Kind == "rest_money" {
				var m jamsrpay.Money
				if err := json.Unmarshal(tc.JSON, &m); err != nil {
					t.Fatal(err)
				}
				if m.Atomic != tc.Expected.Atomic || m.Decimals != tc.Expected.Decimals {
					t.Fatalf("unexpected rest money: %+v", m)
				}
			} else {
				var wm jamsrpay.WebhookMoney
				if err := json.Unmarshal(tc.JSON, &wm); err != nil {
					t.Fatal(err)
				}
				if wm.Atomic != tc.Expected.Atomic || wm.Decimals != tc.Expected.Decimals {
					t.Fatalf("unexpected webhook money: %+v", wm)
				}
			}
		}
	})

	t.Run("openapi enum alignment", func(t *testing.T) {
		var spec struct {
			Components struct {
				Schemas map[string]struct {
					Enum []string `json:"enum"`
				} `json:"schemas"`
			} `json:"components"`
		}
		if err := json.Unmarshal(loadSDKFile(t, "specs/public.openapi.json"), &spec); err != nil {
			t.Fatal(err)
		}
		assertSetEqual(t, "AssetID", []string{
			string(jamsrpay.AssetTRX), string(jamsrpay.AssetUSDT), string(jamsrpay.AssetBNB),
			string(jamsrpay.AssetUSDC), string(jamsrpay.AssetDAI), string(jamsrpay.AssetEURC),
			string(jamsrpay.AssetETH), string(jamsrpay.AssetPOL), string(jamsrpay.AssetBTC),
			string(jamsrpay.AssetLTC), string(jamsrpay.AssetSOL),
		}, spec.Components.Schemas["AssetId"].Enum)
		assertSetEqual(t, "NetworkID", []string{
			string(jamsrpay.NetworkTronMainnet), string(jamsrpay.NetworkTronNile),
			string(jamsrpay.NetworkBscMainnet), string(jamsrpay.NetworkBscTestnet),
			string(jamsrpay.NetworkEthMainnet), string(jamsrpay.NetworkEthSepolia),
			string(jamsrpay.NetworkPolMainnet), string(jamsrpay.NetworkPolAmoy),
			string(jamsrpay.NetworkBtcMainnet), string(jamsrpay.NetworkBtcTestnet),
			string(jamsrpay.NetworkLtcMainnet), string(jamsrpay.NetworkLtcTestnet),
			string(jamsrpay.NetworkSolMainnet), string(jamsrpay.NetworkSolDevnet),
		}, spec.Components.Schemas["NetworkId"].Enum)
		assertSetEqual(t, "InvoiceStatus", []string{
			string(jamsrpay.InvoiceStatusAwaitingPayment), string(jamsrpay.InvoiceStatusPaid),
			string(jamsrpay.InvoiceStatusConfirming), string(jamsrpay.InvoiceStatusExpired),
		}, spec.Components.Schemas["InvoiceStatus"].Enum)
		assertSetEqual(t, "PaymentIntentStatus", []string{
			string(jamsrpay.PaymentIntentStatusAwaitingPayment),
			string(jamsrpay.PaymentIntentStatusSucceeded),
			string(jamsrpay.PaymentIntentStatusExpired),
		}, spec.Components.Schemas["PaymentIntentStatus"].Enum)
	})
}

func assertSetEqual(t *testing.T, name string, got, want []string) {
	t.Helper()
	if len(got) != len(want) {
		t.Fatalf("%s length mismatch: got %v want %v", name, got, want)
	}
	m := make(map[string]bool, len(want))
	for _, w := range want {
		m[w] = true
	}
	for _, g := range got {
		if !m[g] {
			t.Fatalf("%s unexpected value %q (want %v)", name, g, want)
		}
	}
}

func TestConfigAndClientEndToEnd(t *testing.T) {
	live, err := jamsrpay.NewClient("apisec_live_abc")
	if err != nil || live.Environment != jamsrpay.EnvironmentProduction || live.BaseURL != jamsrpay.ProductionBaseURL {
		t.Fatalf("unexpected live client: %+v err=%v", live, err)
	}

	sandbox, err := jamsrpay.NewClient("apisec_test_xyz")
	if err != nil || sandbox.Environment != jamsrpay.EnvironmentSandbox || sandbox.BaseURL != jamsrpay.SandboxBaseURL {
		t.Fatalf("unexpected sandbox client: %+v err=%v", sandbox, err)
	}

	if _, err := jamsrpay.NewClient("apisec_test_123", jamsrpay.WithEnvironment(jamsrpay.EnvironmentProduction)); err == nil {
		t.Fatal("expected prefix mismatch ConfigError")
	}

	if _, err := jamsrpay.NewClient("bad_prefix"); err == nil {
		t.Fatal("expected unrecognized prefix ConfigError")
	}

	var attempts atomic.Int32
	var seenKeys [2]string

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.Method == http.MethodPost && r.URL.Path == "/v1/invoices":
			idx := attempts.Add(1)
			seenKeys[idx-1] = r.Header.Get("Idempotency-Key")
			if idx == 1 {
				w.Header().Set("Retry-After", "0")
				w.WriteHeader(http.StatusConflict)
				fmt.Fprint(w, `{"title":"Conflict","status":409,"detail":"In progress","code":"IDEMPOTENCY_IN_PROGRESS"}`)
				return
			}
			w.WriteHeader(http.StatusCreated)
			fmt.Fprint(w, `{"id":"inv_1","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"USDT","network_id":"TRON_MAINNET","transactions":[],"checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}`)
		case r.Method == http.MethodPost && r.URL.Path == "/v1/payment-intents":
			w.WriteHeader(http.StatusCreated)
			fmt.Fprint(w, `{"id":"pi_1","store_id":"str_1","pricing_currency":"USD","status":"AWAITING_PAYMENT","checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}`)
		case r.Method == http.MethodPost && r.URL.Path == "/v1/payment-intents/pi_1/invoices":
			w.WriteHeader(http.StatusCreated)
			fmt.Fprint(w, `{"id":"inv_2","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"BTC","network_id":"BTC_TESTNET","transactions":[],"checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}`)
		case r.Method == http.MethodGet && r.URL.Path == "/v1/assets":
			fmt.Fprint(w, `{"assets":[{"id":"USDT","symbol":"USDT","name":"Tether","type":"TOKEN","status":"ACTIVE","logo":"https://cdn.jamsrpay.cloud/assets/usdt.svg"}]}`)
		case r.Method == http.MethodGet && r.URL.Path == "/v1/store-assets/store_123":
			fmt.Fprint(w, `{"store_assets":[{"asset_id":"USDT","network_id":"TRON_MAINNET"}]}`)
		case r.Method == http.MethodGet && r.URL.Path == "/v1/invoices/inv_1/events":
			w.Header().Set("Content-Type", "text/event-stream")
			flusher, _ := w.(http.Flusher)
			fmt.Fprint(w, ": keep-alive\n\n")
			fmt.Fprint(w, "event: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\n")
			if flusher != nil {
				flusher.Flush()
			}
			fmt.Fprint(w, "event: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n")
		default:
			w.WriteHeader(http.StatusNotFound)
			fmt.Fprint(w, `{"code":"NOT_FOUND","message":"Route not found"}`)
		}
	}))
	defer srv.Close()

	client, err := jamsrpay.NewClient("apisec_test_secret", jamsrpay.WithBaseURL(srv.URL), jamsrpay.WithTimeout(5*time.Second))
	if err != nil {
		t.Fatal(err)
	}

	ctx := context.Background()
	inv, err := client.Invoices.Create(ctx, jamsrpay.CreateInvoiceParams{
		PricingAmount:   "100.50",
		PricingCurrency: string(jamsrpay.FiatCurrencyUSD),
		AssetID:         jamsrpay.AssetUSDT,
		NetworkID:       jamsrpay.NetworkTronMainnet,
	})
	if err != nil {
		t.Fatal(err)
	}
	if inv.ID != "inv_1" || seenKeys[0] == "" || seenKeys[0] != seenKeys[1] {
		t.Fatalf("unexpected retry idempotency state: inv=%+v keys=%v", inv, seenKeys)
	}

	intent, err := client.PaymentIntents.Create(ctx, jamsrpay.CreatePaymentIntentParams{
		PricingCurrency: "USD",
		PricingAmount:   "49.99",
		PaymentTitle:    jamsrpay.String("Order #49"),
	})
	if err != nil || intent.ID != "pi_1" {
		t.Fatalf("unexpected intent: %+v err=%v", intent, err)
	}

	publicClient, err := jamsrpay.NewClient("", jamsrpay.WithBaseURL(srv.URL), jamsrpay.WithEnvironment(jamsrpay.EnvironmentSandbox))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := publicClient.Invoices.Create(ctx, jamsrpay.CreateInvoiceParams{}); err == nil {
		t.Fatal("expected ConfigError without apiKey")
	}

	inv2, err := publicClient.PaymentIntents.CreateInvoice(ctx, "pi_1", jamsrpay.CreateInvoiceForPaymentIntentParams{
		AssetID:   jamsrpay.AssetBTC,
		NetworkID: jamsrpay.NetworkBtcTestnet,
	})
	if err != nil || inv2.ID != "inv_2" {
		t.Fatalf("unexpected intent invoice: %+v err=%v", inv2, err)
	}

	assets, err := publicClient.Assets.List(ctx)
	if err != nil || len(assets) != 1 || assets[0].ID != jamsrpay.AssetUSDT {
		t.Fatalf("unexpected assets: %+v err=%v", assets, err)
	}

	storeAssets, err := publicClient.StoreAssets.List(ctx, "store_123")
	if err != nil || len(storeAssets) != 1 || storeAssets[0].NetworkID != jamsrpay.NetworkTronMainnet {
		t.Fatalf("unexpected store assets: %+v err=%v", storeAssets, err)
	}

	stream, err := publicClient.Invoices.StreamEvents(ctx, "inv_1")
	if err != nil {
		t.Fatal(err)
	}
	defer stream.Close()

	var statuses []jamsrpay.InvoiceStatus
	for stream.Next() {
		statuses = append(statuses, stream.Event().Status)
	}
	if stream.Err() != nil {
		t.Fatal(stream.Err())
	}
	if len(statuses) != 2 || statuses[0] != jamsrpay.InvoiceStatusConfirming || statuses[1] != jamsrpay.InvoiceStatusPaid {
		t.Fatalf("unexpected SSE statuses: %v", statuses)
	}
}
