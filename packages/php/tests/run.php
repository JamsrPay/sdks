<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use JamsrPay\Config;
use JamsrPay\Enum\AssetId;
use JamsrPay\Enum\AssetStatus;
use JamsrPay\Enum\AssetType;
use JamsrPay\Enum\FiatCurrencyId;
use JamsrPay\Enum\InvoiceAdditionalStatus;
use JamsrPay\Enum\InvoiceStatus;
use JamsrPay\Enum\NetworkId;
use JamsrPay\Enum\PaymentIntentStatus;
use JamsrPay\Exception\ApiException;
use JamsrPay\Exception\ConfigException;
use JamsrPay\Exception\NetworkException;
use JamsrPay\Exception\WebhookException;
use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\Http\TransportInterface;
use JamsrPay\JamsrPayClient;
use JamsrPay\Webhooks\Webhook;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("Assertion failed: {$msg}");
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            "Assertion failed ({$msg}): expected " . var_export($expected, true) . ", got " . var_export($actual, true)
        );
    }
}

function loadSdkJson(string $rel): array
{
    $candidates = [
        __DIR__ . '/../../../' . $rel,
        __DIR__ . '/conformance/' . $rel,
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            $raw = file_get_contents($path);
            assertTrue($raw !== false, "read {$path}");
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            assertTrue(is_array($decoded), "json object {$path}");
            return $decoded;
        }
    }
    throw new RuntimeException("Unable to locate conformance file {$rel}");
}

final class MockTransport implements TransportInterface
{
    /** @var list<HttpRequest> */
    public array $requests = [];
    /** @var callable */
    private $sendFn;
    /** @var callable|null */
    private $streamFn;

    public function __construct(callable $sendFn, ?callable $streamFn = null)
    {
        $this->sendFn = $sendFn;
        $this->streamFn = $streamFn;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        return ($this->sendFn)($request);
    }

    public function stream(HttpRequest $request, callable $onChunk): array
    {
        $this->requests[] = $request;
        if ($this->streamFn === null) {
            throw new RuntimeException('No stream handler configured');
        }
        return ($this->streamFn)($request, $onChunk);
    }
}

$tests = [];

$tests['webhook signature conformance fixtures'] = static function (): void {
    $fixture = loadSdkJson('fixtures/webhook-signatures.json');
    assertTrue(count($fixture['cases']) >= 8, 'at least 8 webhook fixtures');

    foreach ($fixture['cases'] as $case) {
        if ($case['expectedValid']) {
            $ev = Webhook::constructEvent(
                $case['rawBody'],
                ['Webhook-Signature' => $case['signatureHeader']],
                $case['secret'],
                $case['toleranceSeconds'],
                $case['nowTimestamp']
            );
            assertSame($case['expectedEventType'], $ev['type'], $case['name']);
        } else {
            $threw = false;
            try {
                Webhook::constructEvent(
                    $case['rawBody'],
                    $case['signatureHeader'],
                    $case['secret'],
                    $case['toleranceSeconds'],
                    $case['nowTimestamp']
                );
            } catch (WebhookException $e) {
                $threw = true;
                assertSame($case['expectedErrorCode'], $e->errorCode, $case['name']);
            }
            assertTrue($threw, "expected WebhookException for {$case['name']}");
        }
    }

    $body = '{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}';
    $sig = Webhook::signPayload($body, 'whsec_test_php', 1764768000);
    $ev = Webhook::constructEvent($body, $sig, 'whsec_test_php', 300, 1764768005);
    assertSame('invoice.expired', $ev['type'], 'signPayload roundtrip');
};

$tests['problem details and money fixtures'] = static function (): void {
    $problems = loadSdkJson('fixtures/problem-details.json');
    foreach ($problems['cases'] as $case) {
        $err = ApiException::fromResponse($case['httpStatus'], $case['headers'], $case['body']);
        $exp = $case['expected'];
        assertSame($exp['status'], $err->httpStatus, $case['name'] . ' status');
        assertSame($exp['code'], $err->errorCode, $case['name'] . ' code');
        assertSame($exp['message'], $err->getMessage(), $case['name'] . ' message');
        assertSame($exp['title'], $err->title, $case['name'] . ' title');
        assertSame($exp['type'], $err->type, $case['name'] . ' type');
        assertSame($exp['field'] ?? null, $err->field, $case['name'] . ' field');
        assertSame($exp['requestId'], $err->requestId, $case['name'] . ' requestId');
        assertSame($exp['retryable'], $err->retryable, $case['name'] . ' retryable');
        assertSame($exp['retryAfterSeconds'], $err->retryAfterSeconds, $case['name'] . ' retryAfter');
    }

    $money = loadSdkJson('fixtures/money-serialization.json');
    foreach ($money['cases'] as $case) {
        $raw = json_encode($case['json'], JSON_THROW_ON_ERROR);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        assertSame($case['expected']['atomic'], $decoded['atomic'], $case['name'] . ' atomic string');
    }
};

$tests['openapi enums alignment'] = static function (): void {
    $spec = loadSdkJson('specs/public.openapi.json');
    $schemas = $spec['components']['schemas'];

    $enumValues = static fn (array $cases): array => array_map(static fn ($c) => $c->value, $cases);
    $sortCopy = static function (array $vals): array {
        sort($vals);
        return $vals;
    };

    assertSame($sortCopy($schemas['AssetId']['enum']), $sortCopy($enumValues(AssetId::cases())), 'AssetId');
    assertSame($sortCopy($schemas['FiatCurrencyId']['enum']), $sortCopy($enumValues(FiatCurrencyId::cases())), 'FiatCurrencyId');
    assertSame($sortCopy($schemas['NetworkId']['enum']), $sortCopy($enumValues(NetworkId::cases())), 'NetworkId');
    assertSame($sortCopy($schemas['InvoiceStatus']['enum']), $sortCopy($enumValues(InvoiceStatus::cases())), 'InvoiceStatus');
    assertSame($sortCopy($schemas['InvoiceAdditionalStatus']['enum']), $sortCopy($enumValues(InvoiceAdditionalStatus::cases())), 'InvoiceAdditionalStatus');
    assertSame($sortCopy($schemas['PaymentIntentStatus']['enum']), $sortCopy($enumValues(PaymentIntentStatus::cases())), 'PaymentIntentStatus');
    assertSame($sortCopy($schemas['AssetTypeDto']['enum']), $sortCopy($enumValues(AssetType::cases())), 'AssetType');
    assertSame($sortCopy($schemas['AssetStatusDto']['enum']), $sortCopy($enumValues(AssetStatus::cases())), 'AssetStatus');
};

$tests['client config, retries, resources, and SSE'] = static function (): void {
    $live = new JamsrPayClient('apisec_live_abc');
    assertSame('production', $live->environment, 'live env');
    assertSame(Config::PRODUCTION_BASE_URL, $live->baseUrl, 'live url');

    $sb = new JamsrPayClient('apisec_test_xyz');
    assertSame('sandbox', $sb->environment, 'sandbox env');
    assertSame(Config::SANDBOX_BASE_URL, $sb->baseUrl, 'sandbox url');

    $configThrew = false;
    try {
        new JamsrPayClient('apisec_test_1', ['environment' => 'production']);
    } catch (ConfigException) {
        $configThrew = true;
    }
    assertTrue($configThrew, 'prefix conflict throws ConfigException');

    $attempts = 0;
    $mock = new MockTransport(
        static function (HttpRequest $req) use (&$attempts): HttpResponse {
            if ($req->method === 'POST' && str_ends_with($req->url, '/v1/invoices')) {
                $attempts++;
                if ($attempts === 1) {
                    return new HttpResponse(409, ['Retry-After' => '0'], json_encode([
                        'status' => 409,
                        'title' => 'Conflict',
                        'detail' => 'In flight',
                        'code' => 'IDEMPOTENCY_IN_PROGRESS',
                    ], JSON_THROW_ON_ERROR));
                }
                return new HttpResponse(201, [], json_encode([
                    'id' => 'inv_1',
                    'store_id' => 'str_1',
                    'status' => 'AWAITING_PAYMENT',
                    'asset_id' => 'USDT',
                    'network_id' => 'TRON_MAINNET',
                    'transactions' => [],
                    'checkout_url' => 'https://pay-sandbox.jamsrpay.cloud/p/pi_1',
                ], JSON_THROW_ON_ERROR));
            }
            if (str_ends_with($req->url, '/v1/assets')) {
                return new HttpResponse(200, [], '{"assets":[{"id":"USDT","symbol":"USDT","name":"Tether","type":"TOKEN","status":"ACTIVE","logo":"x"}]}');
            }
            if (str_ends_with($req->url, '/v1/assets/USDT')) {
                return new HttpResponse(200, [], '{"id":"USDT","symbol":"USDT","name":"Tether","type":"TOKEN","status":"ACTIVE","logo":"x"}');
            }
            if (str_ends_with($req->url, '/v1/store-assets/store_123')) {
                return new HttpResponse(200, [], '{"store_assets":[{"asset_id":"USDT","network_id":"TRON_MAINNET"}]}');
            }
            if ($req->method === 'POST' && str_ends_with($req->url, '/v1/payment-intents')) {
                return new HttpResponse(201, [], '{"id":"pi_1","store_id":"str_1","pricing_currency":"USD","status":"AWAITING_PAYMENT","checkout_url":"https://pay-sandbox.jamsrpay.cloud/p/pi_1"}');
            }
            return new HttpResponse(201, [], '{"id":"inv_2","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"BTC","network_id":"BTC_TESTNET","transactions":[],"checkout_url":"x"}');
        },
        static function (HttpRequest $req, callable $onChunk): array {
            $onChunk(": keep-alive\n\n");
            $frame1 = "event: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\n";
            $split = intdiv(strlen($frame1), 2);
            $onChunk(substr($frame1, 0, $split));
            $onChunk(substr($frame1, $split));
            $onChunk("event: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n");
            return ['status' => 200, 'headers' => ['content-type' => 'text/event-stream']];
        }
    );

    $client = new JamsrPayClient('apisec_test_key', [], $mock, static function (int $_ms): void {});
    $inv = $client->invoices->create([
        'pricing_amount' => '100.50',
        'pricing_currency' => FiatCurrencyId::USD,
        'asset_id' => AssetId::USDT,
        'network_id' => NetworkId::TRON_MAINNET,
    ]);
    assertSame('inv_1', $inv['id'], 'invoice created after retry');
    assertSame(2, $attempts, 'retried once on 409');
    assertSame($mock->requests[0]->headers['Idempotency-Key'], $mock->requests[1]->headers['Idempotency-Key'], 'reused idempotency key');

    $pi = $client->paymentIntents->create(['pricing_amount' => '10', 'pricing_currency' => FiatCurrencyId::USD]);
    assertSame('pi_1', $pi['id'], 'payment intent created');

    $public = new JamsrPayClient(null, ['environment' => 'sandbox'], $mock, static function (int $_ms): void {});
    $piInv = $public->invoices->createForPayment('pi_1', [
        'asset_id' => AssetId::BTC,
        'network_id' => NetworkId::BTC_TESTNET,
    ]);
    assertSame('inv_2', $piInv['id'], 'public invoice createForPayment');

    assertSame('USDT', $public->assets->list()[0]['id'], 'assets list');
    assertSame('Tether', $public->assets->get(AssetId::USDT)['name'], 'assets get');
    assertSame('TRON_MAINNET', $public->storeAssets->list('store_123')[0]['network_id'], 'store assets list');

    $events = $public->invoices->streamEvents('inv_1');
    assertSame(2, count($events), 'SSE frame count');
    assertSame('CONFIRMING', $events[0]['status'], 'SSE event 1');
    assertSame('PAID', $events[1]['status'], 'SSE event 2');
};

$passed = 0;
foreach ($tests as $name => $fn) {
    $fn();
    $passed++;
    echo "PASS: {$name}\n";
}
echo "\n{$passed} PHP test suites passed.\n";
