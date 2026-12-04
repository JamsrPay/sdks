package com.jamsrpay;

import com.jamsrpay.errors.ApiException;
import com.jamsrpay.errors.ConfigException;
import com.jamsrpay.errors.WebhookException;
import com.jamsrpay.internal.Json;
import com.jamsrpay.model.*;
import com.jamsrpay.sse.InvoiceEventStream;
import com.jamsrpay.webhooks.Webhooks;
import com.sun.net.httpserver.HttpServer;
import java.io.OutputStream;
import java.net.InetSocketAddress;
import java.net.http.HttpClient;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.*;
import java.util.concurrent.atomic.AtomicInteger;

public final class ConformanceAndClientTest {
    private static Path resolveSdksRoot() {
        Path p = Path.of(".").toAbsolutePath().normalize();
        while (p != null) {
            if (Files.isDirectory(p.resolve("fixtures")) && Files.isDirectory(p.resolve("specs"))) {
                return p;
            }
            p = p.getParent();
        }
        throw new IllegalStateException("Could not locate sdks root containing fixtures/ and specs/");
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> loadJson(Path root, String rel) throws Exception {
        String raw = Files.readString(root.resolve(rel), StandardCharsets.UTF_8);
        return Json.parseObject(raw);
    }

    private static void check(boolean cond, String msg) {
        if (!cond) throw new AssertionError("Assertion failed: " + msg);
    }

    private static void checkEq(Object expected, Object actual, String msg) {
        if (!Objects.equals(expected, actual)) {
            throw new AssertionError("Assertion failed (" + msg + "): expected " + expected + ", got " + actual);
        }
    }

    @SuppressWarnings("unchecked")
    public static void main(String[] args) throws Exception {
        Path root = resolveSdksRoot();

        // 1. Webhook signatures conformance fixtures
        Map<String, Object> whFile = loadJson(root, "fixtures/webhook-signatures.json");
        List<Map<String, Object>> whCases = (List<Map<String, Object>>) whFile.get("cases");
        check(whCases.size() >= 8, "at least 8 webhook fixtures");

        for (Map<String, Object> c : whCases) {
            String name = (String) c.get("name");
            String secret = (String) c.get("secret");
            long nowTs = ((Number) c.get("nowTimestamp")).longValue();
            int tol = ((Number) c.get("toleranceSeconds")).intValue();
            String sigHeader = (String) c.get("signatureHeader");
            byte[] rawBody = ((String) c.get("rawBody")).getBytes(StandardCharsets.UTF_8);
            boolean expectedValid = (Boolean) c.get("expectedValid");

            if (expectedValid) {
                WebhookEvent ev = Webhooks.construct(rawBody, Map.of("Webhook-Signature", sigHeader), secret, tol, nowTs);
                checkEq(c.get("expectedEventType"), ev.type(), name);
            } else {
                boolean threw = false;
                try {
                    Webhooks.construct(rawBody, sigHeader, secret, tol, nowTs);
                } catch (WebhookException ex) {
                    threw = true;
                    checkEq(c.get("expectedErrorCode"), ex.getCode(), name);
                }
                check(threw, "expected WebhookException for " + name);
            }
        }

        byte[] rtBody = "{\"type\":\"invoice.expired\",\"data\":{\"invoice_id\":\"inv_1\",\"store_id\":\"str_1\"}}".getBytes(StandardCharsets.UTF_8);
        String rtSig = Webhooks.sign(rtBody, "whsec_test_java", 1764768000L);
        WebhookEvent rtEv = Webhooks.construct(rtBody, rtSig, "whsec_test_java", 300, 1764768005L);
        checkEq("invoice.expired", rtEv.type(), "sign roundtrip");
        System.out.println("PASS: webhook signature conformance fixtures");

        // 2. ProblemDetails conformance fixtures
        Map<String, Object> probFile = loadJson(root, "fixtures/problem-details.json");
        for (Map<String, Object> c : (List<Map<String, Object>>) probFile.get("cases")) {
            String name = (String) c.get("name");
            int httpStatus = ((Number) c.get("httpStatus")).intValue();
            Map<String, Object> hdrObj = (Map<String, Object>) c.get("headers");
            Map<String, List<String>> hdrs = new LinkedHashMap<>();
            for (Map.Entry<String, Object> e : hdrObj.entrySet()) {
                hdrs.put(e.getKey(), List.of(String.valueOf(e.getValue())));
            }
            String bodyJson = Json.stringify(c.get("body"));
            ApiException err = ApiException.fromResponse(httpStatus, hdrs, bodyJson);
            Map<String, Object> exp = (Map<String, Object>) c.get("expected");
            checkEq(((Number) exp.get("status")).intValue(), err.getHttpStatus(), name + " status");
            checkEq(exp.get("code"), err.getCode(), name + " code");
            checkEq(exp.get("message"), err.getMessage(), name + " message");
            checkEq(exp.get("title"), err.getTitle(), name + " title");
            checkEq(exp.get("type"), err.getType(), name + " type");
            checkEq(exp.get("field"), err.getField(), name + " field");
            checkEq(exp.get("requestId"), err.getRequestId(), name + " requestId");
            checkEq(exp.get("retryable"), err.isRetryable(), name + " retryable");
            Integer expRetryAfter = exp.get("retryAfterSeconds") instanceof Number n ? n.intValue() : null;
            checkEq(expRetryAfter, err.getRetryAfterSeconds(), name + " retryAfter");
        }
        System.out.println("PASS: problem details normalization fixtures");

        // 3. Money & OpenAPI enums conformance
        Map<String, Object> moneyFile = loadJson(root, "fixtures/money-serialization.json");
        for (Map<String, Object> c : (List<Map<String, Object>>) moneyFile.get("cases")) {
            Map<String, Object> raw = (Map<String, Object>) c.get("json");
            Map<String, Object> exp = (Map<String, Object>) c.get("expected");
            if ("rest_money".equals(c.get("kind"))) {
                Money m = Money.fromMap(raw);
                checkEq(exp.get("atomic"), m.atomic(), "rest money");
            } else {
                WebhookMoney wm = WebhookMoney.fromMap(raw);
                checkEq(exp.get("atomic"), wm.atomic(), "webhook money");
            }
        }

        Map<String, Object> spec = loadJson(root, "specs/public.openapi.json");
        Map<String, Object> schemas = (Map<String, Object>) ((Map<String, Object>) spec.get("components")).get("schemas");
        checkEnum(schemas, "AssetId", AssetId.values());
        checkEnum(schemas, "FiatCurrencyId", FiatCurrencyId.values());
        checkEnum(schemas, "NetworkId", NetworkId.values());
        checkEnum(schemas, "InvoiceStatus", InvoiceStatus.values());
        checkEnum(schemas, "InvoiceAdditionalStatus", InvoiceAdditionalStatus.values());
        checkEnum(schemas, "PaymentIntentStatus", PaymentIntentStatus.values());
        checkEnum(schemas, "AssetTypeDto", AssetType.values());
        checkEnum(schemas, "AssetStatusDto", AssetStatus.values());
        System.out.println("PASS: money precision & OpenAPI enum alignment");

        // 4. Live loopback HttpServer tests for config, retries, resources, and SSE
        JamsrPayClient live = new JamsrPayClient("apisec_live_abc");
        checkEq(Environment.PRODUCTION, live.environment(), "live env");
        checkEq("https://api.jamsrpay.cloud", live.baseUrl(), "live url");

        JamsrPayClient sb = new JamsrPayClient("apisec_test_xyz");
        checkEq(Environment.SANDBOX, sb.environment(), "sandbox env");
        checkEq("https://api-sandbox.jamsrpay.cloud", sb.baseUrl(), "sandbox url");

        boolean cfgThrew = false;
        try {
            JamsrPayClient.builder().apiKey("apisec_test_1").environment(Environment.PRODUCTION).build();
        } catch (ConfigException ignored) {
            cfgThrew = true;
        }
        check(cfgThrew, "mismatch throws ConfigException");

        AtomicInteger invoiceAttempts = new AtomicInteger();
        List<String> seenKeys = Collections.synchronizedList(new ArrayList<>());

        HttpServer server = HttpServer.create(new InetSocketAddress("127.0.0.1", 0), 0);
        server.createContext("/", exchange -> {
            String method = exchange.getRequestMethod();
            String path = exchange.getRequestURI().getPath();
            String body;
            int status;

            if ("POST".equals(method) && "/v1/invoices".equals(path)) {
                seenKeys.add(exchange.getRequestHeaders().getFirst("Idempotency-Key"));
                if (invoiceAttempts.incrementAndGet() == 1) {
                    exchange.getResponseHeaders().add("Retry-After", "0");
                    status = 409;
                    body = "{\"status\":409,\"title\":\"Conflict\",\"detail\":\"In flight\",\"code\":\"IDEMPOTENCY_IN_PROGRESS\"}";
                } else {
                    status = 201;
                    body = "{\"id\":\"inv_1\",\"store_id\":\"str_1\",\"status\":\"AWAITING_PAYMENT\",\"asset_id\":\"USDT\",\"network_id\":\"TRON_MAINNET\",\"transactions\":[],\"checkout_url\":\"https://pay-sandbox.jamsrpay.cloud/p/pi_1\"}";
                }
            } else if ("POST".equals(method) && "/v1/payment-intents".equals(path)) {
                status = 201;
                body = "{\"id\":\"pi_1\",\"store_id\":\"str_1\",\"pricing_currency\":\"USD\",\"status\":\"AWAITING_PAYMENT\",\"checkout_url\":\"https://pay-sandbox.jamsrpay.cloud/p/pi_1\"}";
            } else if ("POST".equals(method) && "/v1/payment-intents/pi_1/invoices".equals(path)) {
                status = 201;
                body = "{\"id\":\"inv_2\",\"store_id\":\"str_1\",\"status\":\"AWAITING_PAYMENT\",\"asset_id\":\"BTC\",\"network_id\":\"BTC_TESTNET\",\"transactions\":[],\"checkout_url\":\"https://pay-sandbox.jamsrpay.cloud/p/pi_1\"}";
            } else if ("GET".equals(method) && "/v1/assets".equals(path)) {
                status = 200;
                body = "{\"assets\":[{\"id\":\"USDT\",\"symbol\":\"USDT\",\"name\":\"Tether\",\"type\":\"TOKEN\",\"status\":\"ACTIVE\",\"logo\":\"x\"}]}";
            } else if ("GET".equals(method) && "/v1/assets/USDT".equals(path)) {
                status = 200;
                body = "{\"id\":\"USDT\",\"symbol\":\"USDT\",\"name\":\"Tether\",\"type\":\"TOKEN\",\"status\":\"ACTIVE\",\"logo\":\"x\"}";
            } else if ("GET".equals(method) && "/v1/store-assets/store_123".equals(path)) {
                status = 200;
                body = "{\"store_assets\":[{\"asset_id\":\"USDT\",\"network_id\":\"TRON_MAINNET\"}]}";
            } else if ("GET".equals(method) && "/v1/invoices/inv_1/events".equals(path)) {
                exchange.getResponseHeaders().add("Content-Type", "text/event-stream");
                status = 200;
                body = ": keep-alive\n\nevent: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\nevent: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n";
            } else {
                status = 404;
                body = "{\"code\":\"NOT_FOUND\",\"message\":\"Missing\"}";
            }

            byte[] outBytes = body.getBytes(StandardCharsets.UTF_8);
            exchange.sendResponseHeaders(status, outBytes.length);
            try (OutputStream os = exchange.getResponseBody()) {
                os.write(outBytes);
            }
        });
        server.start();

        try {
            String baseUrl = "http://127.0.0.1:" + server.getAddress().getPort();
            JamsrPayClient client = JamsrPayClient.builder()
                    .apiKey("apisec_test_java")
                    .baseUrl(baseUrl)
                    .httpClient(HttpClient.newHttpClient())
                    .build();

            Invoice inv = client.invoices().create(
                    CreateInvoiceRequest.builder()
                            .pricingAmount("100.50")
                            .pricingCurrency(FiatCurrencyId.USD)
                            .assetId(AssetId.USDT)
                            .networkId(NetworkId.TRON_MAINNET)
                            .build()
            );
            checkEq("inv_1", inv.id(), "invoice created after retry");
            checkEq(2, invoiceAttempts.get(), "retried once on 409");
            checkEq(seenKeys.get(0), seenKeys.get(1), "same Idempotency-Key reused");

            PaymentIntent pi = client.paymentIntents().create(
                    CreatePaymentIntentRequest.builder()
                            .pricingAmount("49.99")
                            .pricingCurrency(FiatCurrencyId.USD)
                            .build()
            );
            checkEq("pi_1", pi.id(), "payment intent created");

            JamsrPayClient publicClient = JamsrPayClient.builder()
                    .environment(Environment.SANDBOX)
                    .baseUrl(baseUrl)
                    .httpClient(HttpClient.newHttpClient())
                    .build();

            Invoice piInv = publicClient.invoices().createForPayment(
                    "pi_1",
                    new CreateInvoiceForPaymentRequest(AssetId.BTC, NetworkId.BTC_TESTNET)
            );
            checkEq("inv_2", piInv.id(), "createForPayment on invoice resource");

            List<Asset> assets = publicClient.assets().list();
            checkEq(AssetId.USDT, assets.get(0).id(), "assets list");

            Asset usdt = publicClient.assets().get(AssetId.USDT);
            checkEq("Tether", usdt.name(), "assets get");

            List<StoreAsset> storeAssets = publicClient.storeAssets().list("store_123");
            checkEq(NetworkId.TRON_MAINNET, storeAssets.get(0).networkId(), "store assets list");

            List<InvoiceStatus> statuses = new ArrayList<>();
            try (InvoiceEventStream stream = publicClient.invoices().streamEvents("inv_1")) {
                for (InvoiceRealtimeEvent ev : stream) {
                    statuses.add(ev.status());
                }
            }
            checkEq(List.of(InvoiceStatus.CONFIRMING, InvoiceStatus.PAID), statuses, "SSE events");
        } finally {
            server.stop(0);
        }

        System.out.println("PASS: client config, retries, resources, and SSE");
        System.out.println("\nAll 4 Java/JVM test suites passed.");
    }

    @SuppressWarnings("unchecked")
    private static <E extends Enum<E>> void checkEnum(Map<String, Object> schemas, String schemaName, E[] values) {
        Map<String, Object> schema = (Map<String, Object>) schemas.get(schemaName);
        Set<String> specSet = new HashSet<>((List<String>) schema.get("enum"));
        Set<String> sdkSet = new HashSet<>();
        for (E v : values) {
            sdkSet.add(v.name());
        }
        checkEq(specSet, sdkSet, schemaName);
    }
}
