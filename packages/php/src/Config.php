<?php

declare(strict_types=1);

namespace JamsrPay;

use JamsrPay\Exception\ConfigException;

final class Config
{
    public const PRODUCTION_BASE_URL = 'https://api.jamsrpay.cloud';
    public const SANDBOX_BASE_URL = 'https://api-sandbox.jamsrpay.cloud';

    public const LIVE_API_KEY_PREFIX = 'apisec_live_';
    public const TEST_API_KEY_PREFIX = 'apisec_test_';

    public const DEFAULT_TIMEOUT_SECONDS = 30.0;
    public const DEFAULT_MAX_RETRIES = 2;
    public const SDK_VERSION = '0.1.0';

    public readonly ?string $apiKey;
    public readonly string $environment;
    public readonly string $baseUrl;
    public readonly float $timeoutSeconds;
    public readonly int $maxRetries;
    public readonly bool $autoIdempotency;
    /** @var array<string, string> */
    public readonly array $defaultHeaders;
    public readonly string $userAgent;

    /**
     * @param array<string, string> $defaultHeaders
     */
    private function __construct(
        ?string $apiKey,
        string $environment,
        string $baseUrl,
        float $timeoutSeconds,
        int $maxRetries,
        bool $autoIdempotency,
        array $defaultHeaders,
        string $userAgent
    ) {
        $this->apiKey = $apiKey;
        $this->environment = $environment;
        $this->baseUrl = $baseUrl;
        $this->timeoutSeconds = $timeoutSeconds;
        $this->maxRetries = $maxRetries;
        $this->autoIdempotency = $autoIdempotency;
        $this->defaultHeaders = $defaultHeaders;
        $this->userAgent = $userAgent;
    }

    public static function inferEnvironmentFromApiKey(string $apiKey): ?string
    {
        if (str_starts_with($apiKey, self::LIVE_API_KEY_PREFIX)) {
            return 'production';
        }
        if (str_starts_with($apiKey, self::TEST_API_KEY_PREFIX)) {
            return 'sandbox';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function resolve(?string $apiKey = null, array $options = []): self
    {
        $cleanedKey = null;
        if ($apiKey !== null && $apiKey !== '') {
            $cleanedKey = trim($apiKey);
            if ($cleanedKey === '') {
                throw new ConfigException('apiKey cannot be empty or whitespace.');
            }
        } elseif ($apiKey === '') {
            $cleanedKey = null;
        }

        $environmentOpt = isset($options['environment']) ? (string) $options['environment'] : null;
        if ($environmentOpt !== null && $environmentOpt !== 'production' && $environmentOpt !== 'sandbox') {
            throw new ConfigException("Unsupported environment '{$environmentOpt}'. Expected 'production' or 'sandbox'.");
        }

        $baseUrlOpt = null;
        if (array_key_exists('baseUrl', $options) && $options['baseUrl'] !== null) {
            $baseUrlOpt = rtrim(trim((string) $options['baseUrl']), '/');
            if ($baseUrlOpt === '') {
                throw new ConfigException('baseUrl cannot be empty or whitespace.');
            }
        }

        $inferred = $cleanedKey !== null ? self::inferEnvironmentFromApiKey($cleanedKey) : null;

        if ($inferred !== null && $environmentOpt !== null && $inferred !== $environmentOpt && $baseUrlOpt === null) {
            throw new ConfigException(
                "API key prefix implies '{$inferred}' environment, which conflicts with explicit environment '{$environmentOpt}'."
            );
        }

        if ($cleanedKey !== null && $inferred === null && $environmentOpt === null && $baseUrlOpt === null) {
            throw new ConfigException(
                "Unrecognized apiKey prefix. Expected 'apisec_live_*' or 'apisec_test_*', or specify 'environment' or 'baseUrl'."
            );
        }

        $env = $environmentOpt ?? $inferred ?? 'production';
        $baseUrl = $baseUrlOpt ?? ($env === 'sandbox' ? self::SANDBOX_BASE_URL : self::PRODUCTION_BASE_URL);

        $timeoutSeconds = isset($options['timeoutSeconds']) ? (float) $options['timeoutSeconds'] : self::DEFAULT_TIMEOUT_SECONDS;
        if (!is_finite($timeoutSeconds) || $timeoutSeconds <= 0) {
            throw new ConfigException('timeoutSeconds must be a positive finite number.');
        }

        $maxRetries = isset($options['maxRetries']) ? (int) $options['maxRetries'] : self::DEFAULT_MAX_RETRIES;
        if ($maxRetries < 0) {
            throw new ConfigException('maxRetries must be non-negative.');
        }

        $autoIdempotency = array_key_exists('autoIdempotency', $options) ? (bool) $options['autoIdempotency'] : true;

        $defaultHeaders = [];
        if (isset($options['defaultHeaders']) && is_array($options['defaultHeaders'])) {
            foreach ($options['defaultHeaders'] as $k => $v) {
                $defaultHeaders[(string) $k] = (string) $v;
            }
        }

        $userAgent = isset($options['userAgent']) ? (string) $options['userAgent'] : ('jamsrpay-php/' . self::SDK_VERSION);

        return new self(
            $cleanedKey,
            $env,
            $baseUrl,
            $timeoutSeconds,
            $maxRetries,
            $autoIdempotency,
            $defaultHeaders,
            $userAgent
        );
    }
}
