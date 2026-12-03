<?php

declare(strict_types=1);

namespace JamsrPay\Http;

use JamsrPay\Config;
use JamsrPay\Exception\ApiException;
use JamsrPay\Exception\ConfigException;
use JamsrPay\Exception\NetworkException;
use JamsrPay\Sse\InvoiceEventStream;

final class HttpClient
{
    private const MAX_IDEMPOTENCY_KEY_LEN = 256;
    private const MAX_RETRY_DELAY_MS = 30000;
    private const BASE_RETRY_DELAY_MS = 250;

    private readonly Config $config;
    private readonly TransportInterface $transport;
    /** @var callable(int): void */
    private $sleepMsFn;

    /**
     * @param callable(int): void|null $sleepMsFn
     */
    public function __construct(
        Config $config,
        ?TransportInterface $transport = null,
        ?callable $sleepMsFn = null
    ) {
        $this->config = $config;
        $this->transport = $transport ?? new CurlTransport();
        $this->sleepMsFn = $sleepMsFn ?? static function (int $ms): void {
            if ($ms > 0) {
                usleep($ms * 1000);
            }
        };
    }

    public static function requirePathParam(string $value, string $name): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new ConfigException("{$name} is required and cannot be empty.");
        }
        return rawurlencode($trimmed);
    }

    public static function encodeValue(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                if ($v !== null) {
                    $out[$k] = self::encodeValue($v);
                }
            }
            return $out;
        }
        return $value;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function requestJson(
        string $method,
        string $path,
        ?array $body = null,
        bool $requiresAuth = false,
        bool $supportsIdempotency = false,
        array $options = []
    ): array {
        [$headers, $url, $serializedBody, $idempotencyKey, $timeoutSeconds] = $this->prepareRequest(
            $method,
            $path,
            $body,
            'application/json',
            $requiresAuth,
            $supportsIdempotency,
            $options
        );

        $canRetry = $method === 'GET' || $idempotencyKey !== null;
        $maxAttempts = $canRetry ? (1 + $this->config->maxRetries) : 1;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $req = new HttpRequest($method, $url, $headers, $serializedBody, $timeoutSeconds);
            try {
                $resp = $this->transport->send($req);
            } catch (NetworkException $e) {
                if ($canRetry && $attempt + 1 < $maxAttempts) {
                    ($this->sleepMsFn)(self::computeRetryDelayMs($attempt, null));
                    continue;
                }
                throw $e;
            }

            if ($resp->status >= 200 && $resp->status < 300) {
                if ($resp->status === 204 || trim($resp->body) === '') {
                    return [];
                }
                try {
                    $decoded = json_decode($resp->body, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    throw new NetworkException("Failed decoding JSON from {$method} {$path}: {$e->getMessage()}", previous: $e);
                }
                return is_array($decoded) ? $decoded : [];
            }

            $apiErr = ApiException::fromResponse($resp->status, $resp->headers, self::decodeErrorBody($resp->body));
            if ($canRetry && $attempt + 1 < $maxAttempts && ApiException::isRetryableStatus($resp->status)) {
                ($this->sleepMsFn)(self::computeRetryDelayMs($attempt, $apiErr->retryAfterSeconds));
                continue;
            }
            throw $apiErr;
        }

        throw new NetworkException("Request failed after {$maxAttempts} attempt(s).");
    }

    /**
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function streamSseEvents(string $path, array $options = []): array
    {
        [$headers, $url, , , $timeoutSeconds] = $this->prepareRequest(
            'GET',
            $path,
            null,
            'text/event-stream',
            false,
            false,
            $options
        );

        $parser = new InvoiceEventStream();
        $events = [];
        $errorChunks = '';

        $req = new HttpRequest('GET', $url, $headers, null, $timeoutSeconds);
        $meta = $this->transport->stream($req, static function (string $chunk) use (&$events, $parser, &$errorChunks): void {
            $errorChunks .= $chunk;
            foreach ($parser->feed($chunk) as $event) {
                $events[] = $event;
            }
        });

        $status = $meta['status'];
        if ($status < 200 || $status >= 300) {
            throw ApiException::fromResponse($status, $meta['headers'], self::decodeErrorBody($errorChunks));
        }

        foreach ($parser->flush() as $event) {
            $events[] = $event;
        }

        return $events;
    }

    /**
     * @param array<string, mixed> $options
     * @param callable(array<string, mixed>): (bool|void) $onEvent
     */
    public function listenSseEvents(string $path, callable $onEvent, array $options = []): void
    {
        [$headers, $url, , , $timeoutSeconds] = $this->prepareRequest(
            'GET',
            $path,
            null,
            'text/event-stream',
            false,
            false,
            $options
        );

        $parser = new InvoiceEventStream();
        $errorChunks = '';
        $stopped = false;

        $req = new HttpRequest('GET', $url, $headers, null, $timeoutSeconds);
        $meta = $this->transport->stream($req, static function (string $chunk) use (&$errorChunks, $parser, $onEvent, &$stopped): void {
            $errorChunks .= $chunk;
            if ($stopped) {
                return;
            }
            foreach ($parser->feed($chunk) as $event) {
                if ($onEvent($event) === false) {
                    $stopped = true;
                    break;
                }
            }
        });

        $status = $meta['status'];
        if ($status < 200 || $status >= 300) {
            throw ApiException::fromResponse($status, $meta['headers'], self::decodeErrorBody($errorChunks));
        }

        if (!$stopped) {
            foreach ($parser->flush() as $event) {
                if ($onEvent($event) === false) {
                    break;
                }
            }
        }
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $options
     * @return array{0: array<string, string>, 1: string, 2: ?string, 3: ?string, 4: float}
     */
    private function prepareRequest(
        string $method,
        string $path,
        ?array $body,
        string $accept,
        bool $requiresAuth,
        bool $supportsIdempotency,
        array $options
    ): array {
        if ($requiresAuth && $this->config->apiKey === null) {
            throw new ConfigException("An API key is required for {$method} {$path}.");
        }

        $timeoutSeconds = isset($options['timeoutSeconds']) ? (float) $options['timeoutSeconds'] : $this->config->timeoutSeconds;
        if (!is_finite($timeoutSeconds) || $timeoutSeconds <= 0) {
            throw new ConfigException('timeoutSeconds must be a positive finite number.');
        }

        $idempotencyKey = null;
        if (array_key_exists('idempotencyKey', $options) && $options['idempotencyKey'] !== null) {
            $explicit = (string) $options['idempotencyKey'];
            if ($explicit === '' || strlen($explicit) > self::MAX_IDEMPOTENCY_KEY_LEN) {
                throw new ConfigException('idempotencyKey must be between 1 and 256 characters.');
            }
            $idempotencyKey = $explicit;
        } elseif ($supportsIdempotency && $this->config->autoIdempotency) {
            $idempotencyKey = self::uuidV4();
        }

        $headers = $this->config->defaultHeaders;
        $headers['Accept'] = $accept;
        $headers['User-Agent'] = $this->config->userAgent;
        if ($this->config->apiKey !== null) {
            $headers['x-api-key'] = $this->config->apiKey;
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        if (isset($options['headers']) && is_array($options['headers'])) {
            foreach ($options['headers'] as $k => $v) {
                $headers[(string) $k] = (string) $v;
            }
        }

        $serializedBody = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $serializedBody = json_encode(self::encodeValue($body), JSON_THROW_ON_ERROR);
        }

        $normalizedPath = str_starts_with($path, '/') ? $path : ('/' . $path);
        return [$headers, $this->config->baseUrl . $normalizedPath, $serializedBody, $idempotencyKey, $timeoutSeconds];
    }

    private static function decodeErrorBody(string $raw): mixed
    {
        if (trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
    }

    private static function computeRetryDelayMs(int $attempt, ?int $retryAfterSeconds): int
    {
        if ($retryAfterSeconds !== null && $retryAfterSeconds >= 0) {
            return min($retryAfterSeconds * 1000, self::MAX_RETRY_DELAY_MS);
        }
        $exp = min((int) (self::BASE_RETRY_DELAY_MS * (2 ** $attempt)), self::MAX_RETRY_DELAY_MS);
        return min($exp + random_int(0, 100), self::MAX_RETRY_DELAY_MS);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
