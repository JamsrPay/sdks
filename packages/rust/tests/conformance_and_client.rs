use std::{collections::HashSet, path::PathBuf, sync::Arc};

use jamsrpay::{
    construct_webhook_event, normalize_api_error, sign_webhook_payload, AssetId, AssetStatus,
    AssetType, ClientConfig, CreateInvoiceForPaymentIntentInput, CreateInvoiceInput,
    CreatePaymentIntentInput, Environment, FiatCurrencyId, InvoiceAdditionalStatus, InvoiceStatus,
    JamsrPay, JamsrPayError, Money, NetworkId, PaymentIntentStatus, WebhookMoney,
    PRODUCTION_BASE_URL, SANDBOX_BASE_URL,
};
use reqwest::header::HeaderMap;
use serde::Deserialize;
use serde_json::Value;
use tokio::{
    io::{AsyncReadExt, AsyncWriteExt},
    net::TcpListener,
    sync::Mutex,
};

fn sdks_root() -> PathBuf {
    PathBuf::from(env!("CARGO_MANIFEST_DIR"))
        .parent()
        .unwrap()
        .parent()
        .unwrap()
        .to_path_buf()
}

fn load_json<T: for<'de> Deserialize<'de>>(rel: &str) -> T {
    let raw = std::fs::read_to_string(sdks_root().join(rel)).unwrap();
    serde_json::from_str(&raw).unwrap()
}

#[derive(Deserialize)]
struct WebhookFixtureFile {
    cases: Vec<WebhookFixtureCase>,
}

#[derive(Deserialize)]
#[serde(rename_all = "camelCase")]
struct WebhookFixtureCase {
    name: String,
    secret: String,
    now_timestamp: i64,
    tolerance_seconds: u64,
    signature_header: String,
    raw_body: String,
    expected_valid: bool,
    expected_event_type: Option<String>,
    expected_error_code: Option<String>,
}

#[derive(Deserialize)]
struct ProblemFixtureFile {
    cases: Vec<ProblemFixtureCase>,
}

#[derive(Deserialize)]
#[serde(rename_all = "camelCase")]
struct ProblemFixtureCase {
    name: String,
    http_status: u16,
    headers: std::collections::HashMap<String, String>,
    body: Value,
    expected: ExpectedProblem,
}

#[derive(Deserialize)]
#[serde(rename_all = "camelCase")]
struct ExpectedProblem {
    status: u16,
    code: String,
    message: String,
    title: Option<String>,
    #[serde(rename = "type")]
    type_uri: Option<String>,
    field: Option<String>,
    request_id: Option<String>,
    retryable: bool,
    retry_after_seconds: Option<u64>,
}

#[derive(Deserialize)]
struct MoneyFixtureFile {
    cases: Vec<MoneyFixtureCase>,
}

#[derive(Deserialize)]
struct MoneyFixtureCase {
    name: String,
    kind: String,
    json: Value,
    expected: Value,
}

#[test]
fn test_webhook_signature_fixtures() {
    let file: WebhookFixtureFile = load_json("fixtures/webhook-signatures.json");
    assert!(file.cases.len() >= 8);

    for case in file.cases {
        let res = construct_webhook_event(
            case.raw_body.as_bytes(),
            &case.signature_header,
            &case.secret,
            case.tolerance_seconds,
            Some(case.now_timestamp),
        );
        if case.expected_valid {
            let ev = res.unwrap_or_else(|e| panic!("case {} failed: {e}", case.name));
            assert_eq!(Some(ev.event_type().to_owned()), case.expected_event_type);
        } else {
            match res.unwrap_err() {
                JamsrPayError::Webhook { code, .. } => {
                    assert_eq!(
                        Some(code.as_str().to_owned()),
                        case.expected_error_code,
                        "case {}",
                        case.name
                    );
                }
                other => panic!("case {}: unexpected error {other:?}", case.name),
            }
        }
    }

    let payload = br#"{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}"#;
    let sig = sign_webhook_payload(payload, "whsec_test_rs", 1764768000).unwrap();
    let ev =
        construct_webhook_event(payload, &sig, "whsec_test_rs", 300, Some(1764768010)).unwrap();
    assert_eq!(ev.event_type(), "invoice.expired");
}

#[test]
fn test_problem_details_and_money_and_openapi_enums() {
    let problems: ProblemFixtureFile = load_json("fixtures/problem-details.json");
    for case in problems.cases {
        let mut hmap = HeaderMap::new();
        for (k, v) in &case.headers {
            hmap.insert(
                reqwest::header::HeaderName::from_bytes(k.as_bytes()).unwrap(),
                reqwest::header::HeaderValue::from_str(v).unwrap(),
            );
        }
        let raw = serde_json::to_vec(&case.body).unwrap();
        let err = normalize_api_error(case.http_status, &hmap, &raw);
        assert_eq!(err.status, case.expected.status, "{}", case.name);
        assert_eq!(err.code, case.expected.code, "{}", case.name);
        assert_eq!(err.message, case.expected.message, "{}", case.name);
        assert_eq!(err.title, case.expected.title, "{}", case.name);
        assert_eq!(err.type_uri, case.expected.type_uri, "{}", case.name);
        assert_eq!(err.field, case.expected.field, "{}", case.name);
        assert_eq!(err.request_id, case.expected.request_id, "{}", case.name);
        assert_eq!(err.retryable, case.expected.retryable, "{}", case.name);
        assert_eq!(
            err.retry_after_seconds, case.expected.retry_after_seconds,
            "{}",
            case.name
        );
    }

    let money_file: MoneyFixtureFile = load_json("fixtures/money-serialization.json");
    for case in money_file.cases {
        if case.kind == "rest_money" {
            let parsed: Money = serde_json::from_value(case.json).unwrap();
            assert_eq!(parsed.atomic, case.expected["atomic"], "{}", case.name);
            assert_eq!(
                parsed.formatted, case.expected["formatted"],
                "{}",
                case.name
            );
        } else {
            let parsed: WebhookMoney = serde_json::from_value(case.json).unwrap();
            assert_eq!(parsed.atomic, case.expected["atomic"], "{}", case.name);
        }
    }

    let spec: Value = load_json("specs/public.openapi.json");
    let schemas = &spec["components"]["schemas"];

    let check_enum = |schema_name: &str, values: Vec<Value>| {
        let spec_set: HashSet<String> = schemas[schema_name]["enum"]
            .as_array()
            .unwrap()
            .iter()
            .map(|v| v.as_str().unwrap().to_owned())
            .collect();
        let sdk_set: HashSet<String> = values
            .into_iter()
            .map(|v| v.as_str().unwrap().to_owned())
            .collect();
        assert_eq!(sdk_set, spec_set, "mismatch for {schema_name}");
    };

    check_enum(
        "AssetId",
        vec![
            AssetId::Trx,
            AssetId::Usdt,
            AssetId::Bnb,
            AssetId::Usdc,
            AssetId::Dai,
            AssetId::Eurc,
            AssetId::Eth,
            AssetId::Pol,
            AssetId::Btc,
            AssetId::Ltc,
            AssetId::Sol,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
    check_enum(
        "NetworkId",
        vec![
            NetworkId::TronMainnet,
            NetworkId::TronNile,
            NetworkId::BscMainnet,
            NetworkId::BscTestnet,
            NetworkId::EthMainnet,
            NetworkId::EthSepolia,
            NetworkId::PolMainnet,
            NetworkId::PolAmoy,
            NetworkId::BtcMainnet,
            NetworkId::BtcTestnet,
            NetworkId::LtcMainnet,
            NetworkId::LtcTestnet,
            NetworkId::SolMainnet,
            NetworkId::SolDevnet,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
    check_enum(
        "InvoiceStatus",
        vec![
            InvoiceStatus::AwaitingPayment,
            InvoiceStatus::Paid,
            InvoiceStatus::Confirming,
            InvoiceStatus::Expired,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
    check_enum(
        "InvoiceAdditionalStatus",
        vec![
            InvoiceAdditionalStatus::Overpaid,
            InvoiceAdditionalStatus::PartiallyPaid,
            InvoiceAdditionalStatus::MarkedPaid,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
    check_enum(
        "PaymentIntentStatus",
        vec![
            PaymentIntentStatus::AwaitingPayment,
            PaymentIntentStatus::Succeeded,
            PaymentIntentStatus::Expired,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
    check_enum(
        "AssetTypeDto",
        vec![AssetType::Native, AssetType::Token]
            .into_iter()
            .map(|v| serde_json::to_value(v).unwrap())
            .collect(),
    );
    check_enum(
        "AssetStatusDto",
        vec![
            AssetStatus::Active,
            AssetStatus::Disabled,
            AssetStatus::Deprecated,
        ]
        .into_iter()
        .map(|v| serde_json::to_value(v).unwrap())
        .collect(),
    );
}

#[tokio::test]
async fn test_client_config_retries_resources_and_sse() {
    let live = JamsrPay::new("apisec_live_abc").unwrap();
    assert_eq!(live.environment(), Environment::Production);
    assert_eq!(live.base_url(), PRODUCTION_BASE_URL);

    let sandbox = JamsrPay::new("apisec_test_xyz").unwrap();
    assert_eq!(sandbox.environment(), Environment::Sandbox);
    assert_eq!(sandbox.base_url(), SANDBOX_BASE_URL);

    assert!(matches!(
        JamsrPay::with_config(ClientConfig {
            api_key: Some("apisec_test_123".to_owned()),
            environment: Some(Environment::Production),
            ..ClientConfig::default()
        }),
        Err(JamsrPayError::Config(_))
    ));

    let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
    let addr = listener.local_addr().unwrap();
    let attempts = Arc::new(Mutex::new(0usize));
    let seen_keys = Arc::new(Mutex::new(Vec::<String>::new()));

    let attempts_clone = attempts.clone();
    let keys_clone = seen_keys.clone();

    let server = tokio::spawn(async move {
        for _ in 0..8 {
            let Ok((mut stream, _)) = listener.accept().await else {
                break;
            };
            let attempts_inner = attempts_clone.clone();
            let keys_inner = keys_clone.clone();
            tokio::spawn(async move {
                let mut buf = vec![0u8; 8192];
                let n = stream.read(&mut buf).await.unwrap_or(0);
                let req_str = String::from_utf8_lossy(&buf[..n]);
                let first_line = req_str.lines().next().unwrap_or("");
                let mut parts = first_line.split_whitespace();
                let method = parts.next().unwrap_or("");
                let path = parts.next().unwrap_or("");

                if method == "POST" && path == "/v1/invoices" {
                    let mut idem = String::new();
                    for line in req_str.lines() {
                        if let Some((k, v)) = line.split_once(':') {
                            if k.eq_ignore_ascii_case("idempotency-key") {
                                idem = v.trim().to_owned();
                            }
                        }
                    }
                    keys_inner.lock().await.push(idem);
                    let mut count = attempts_inner.lock().await;
                    *count += 1;
                    if *count == 1 {
                        let body = r#"{"title":"Conflict","status":409,"detail":"In flight","code":"IDEMPOTENCY_IN_PROGRESS"}"#;
                        let resp = format!(
                            "HTTP/1.1 409 Conflict\r\nContent-Type: application/problem+json\r\nRetry-After: 0\r\nContent-Length: {}\r\n\r\n{}",
                            body.len(),
                            body
                        );
                        let _ = stream.write_all(resp.as_bytes()).await;
                        return;
                    }
                    let body = r#"{"id":"inv_1","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"USDT","network_id":"TRON_MAINNET","transactions":[],"checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}"#;
                    let resp = format!(
                        "HTTP/1.1 201 Created\r\nContent-Type: application/json\r\nContent-Length: {}\r\n\r\n{}",
                        body.len(),
                        body
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                } else if method == "POST" && path == "/v1/payment-intents" {
                    let body = r#"{"id":"pi_1","store_id":"str_1","pricing_currency":"USD","status":"AWAITING_PAYMENT","checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}"#;
                    let resp = format!(
                        "HTTP/1.1 201 Created\r\nContent-Type: application/json\r\nContent-Length: {}\r\n\r\n{}",
                        body.len(),
                        body
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                } else if method == "POST" && path == "/v1/payment-intents/pi_1/invoices" {
                    let body = r#"{"id":"inv_2","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"BTC","network_id":"BTC_TESTNET","transactions":[],"checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}"#;
                    let resp = format!(
                        "HTTP/1.1 201 Created\r\nContent-Type: application/json\r\nContent-Length: {}\r\n\r\n{}",
                        body.len(),
                        body
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                } else if method == "GET" && path == "/v1/assets" {
                    let body = r#"{"assets":[{"id":"USDT","symbol":"USDT","name":"Tether","type":"TOKEN","status":"ACTIVE","logo":"https://cdn.jamsrpay.cloud/assets/usdt.svg"}]}"#;
                    let resp = format!(
                        "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: {}\r\n\r\n{}",
                        body.len(),
                        body
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                } else if method == "GET" && path == "/v1/store-assets/store_123" {
                    let body =
                        r#"{"store_assets":[{"asset_id":"USDT","network_id":"TRON_MAINNET"}]}"#;
                    let resp = format!(
                        "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: {}\r\n\r\n{}",
                        body.len(),
                        body
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                } else if method == "GET" && path == "/v1/invoices/inv_1/events" {
                    let sse = concat!(
                        ": keep-alive\n\n",
                        "event: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\n",
                        "event: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n"
                    );
                    let resp = format!(
                        "HTTP/1.1 200 OK\r\nContent-Type: text/event-stream\r\nConnection: close\r\n\r\n{}",
                        sse
                    );
                    let _ = stream.write_all(resp.as_bytes()).await;
                }
            });
        }
    });

    let client = JamsrPay::with_config(ClientConfig {
        api_key: Some("apisec_test_rs".to_owned()),
        base_url: Some(format!("http://{addr}")),
        no_proxy: true,
        ..ClientConfig::default()
    })
    .unwrap();

    let inv = client
        .invoices()
        .create(
            &CreateInvoiceInput::new(
                "100.50",
                FiatCurrencyId::Usd,
                AssetId::Usdt,
                NetworkId::TronMainnet,
            ),
            None,
        )
        .await
        .unwrap();
    assert_eq!(inv.id, "inv_1");
    let keys = seen_keys.lock().await.clone();
    assert_eq!(keys.len(), 2);
    assert_eq!(keys[0], keys[1]);

    let intent = client
        .payment_intents()
        .create(
            &CreatePaymentIntentInput::new("49.99", FiatCurrencyId::Usd),
            None,
        )
        .await
        .unwrap();
    assert_eq!(intent.id, "pi_1");

    let public_client = JamsrPay::with_config(ClientConfig {
        environment: Some(Environment::Sandbox),
        base_url: Some(format!("http://{addr}")),
        no_proxy: true,
        ..ClientConfig::default()
    })
    .unwrap();
    assert!(matches!(
        public_client
            .invoices()
            .create(
                &CreateInvoiceInput::new(
                    "10.00",
                    FiatCurrencyId::Usd,
                    AssetId::Usdt,
                    NetworkId::TronMainnet,
                ),
                None,
            )
            .await,
        Err(JamsrPayError::Config(_))
    ));

    let pi_inv = public_client
        .payment_intents()
        .create_invoice(
            "pi_1",
            &CreateInvoiceForPaymentIntentInput {
                asset_id: AssetId::Btc,
                network_id: NetworkId::BtcTestnet,
            },
            None,
        )
        .await
        .unwrap();
    assert_eq!(pi_inv.id, "inv_2");

    let assets = public_client.assets().list(None).await.unwrap();
    assert_eq!(assets[0].id, AssetId::Usdt);

    let store_assets = public_client
        .store_assets()
        .list("store_123", None)
        .await
        .unwrap();
    assert_eq!(store_assets[0].network_id, NetworkId::TronMainnet);

    let mut stream = public_client
        .invoices()
        .stream_events("inv_1", None)
        .await
        .unwrap();
    let e1 = stream.next().await.unwrap().unwrap();
    let e2 = stream.next().await.unwrap().unwrap();
    let e3 = stream.next().await.unwrap();
    assert_eq!(e1.status, InvoiceStatus::Confirming);
    assert_eq!(e2.status, InvoiceStatus::Paid);
    assert!(e3.is_none());

    server.abort();
}
