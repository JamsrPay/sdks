<?php

declare(strict_types=1);

namespace JamsrPay\Exception;

class ApiException extends JamsrPayException
{
    public readonly int $httpStatus;
    public readonly ?string $title;
    public readonly ?string $detail;
    public readonly ?string $type;
    public readonly ?string $field;
    public readonly ?string $requestId;
    public readonly bool $retryable;
    public readonly ?int $retryAfterSeconds;
    public readonly mixed $rawBody;

    public function __construct(
        string $message,
        int $httpStatus,
        string $errorCode,
        ?string $title = null,
        ?string $detail = null,
        ?string $type = null,
        ?string $field = null,
        ?string $requestId = null,
        ?bool $retryable = null,
        ?int $retryAfterSeconds = null,
        mixed $rawBody = null
    ) {
        parent::__construct($message, $errorCode);
        $this->httpStatus = $httpStatus;
        $this->title = $title;
        $this->detail = $detail;
        $this->type = $type;
        $this->field = $field;
        $this->requestId = $requestId;
        $this->retryable = $retryable ?? self::isRetryableStatus($httpStatus);
        $this->retryAfterSeconds = $retryAfterSeconds;
        $this->rawBody = $rawBody;
    }

    public static function isRetryableStatus(int $status): bool
    {
        return $status === 409 || $status === 429 || $status >= 500;
    }

    public static function parseRetryAfterSeconds(?string $header): ?int
    {
        if ($header === null) {
            return null;
        }
        $trimmed = trim($header);
        if ($trimmed === '') {
            return null;
        }
        if (ctype_digit($trimmed)) {
            return (int) $trimmed;
        }
        $ts = strtotime($trimmed);
        if ($ts !== false) {
            return max(0, $ts - time());
        }
        return null;
    }

    /**
     * @param array<string, string> $headers
     */
    public static function fromResponse(int $httpStatus, array $headers, mixed $body): self
    {
        $headerReqId = self::nonEmptyStr(self::headerCaseInsensitive($headers, 'x-request-id'));
        $retryAfter = self::parseRetryAfterSeconds(self::headerCaseInsensitive($headers, 'retry-after'));

        if (is_array($body)) {
            $status = isset($body['status']) && is_int($body['status']) ? $body['status'] : $httpStatus;
            $code = self::nonEmptyStr($body['code'] ?? null) ?? ('HTTP_' . $status);
            $title = self::nonEmptyStr($body['title'] ?? null);
            $detail = self::nonEmptyStr($body['detail'] ?? null);
            $bodyMsg = self::nonEmptyStr($body['message'] ?? null);
            $type = self::nonEmptyStr($body['type'] ?? null);
            $field = self::nonEmptyStr($body['field'] ?? null);
            $requestId = self::nonEmptyStr($body['request_id'] ?? null) ?? $headerReqId;
            $message = $detail ?? $bodyMsg ?? $title ?? ("JamsrPay API error ({$status})");

            return new self(
                message: $message,
                httpStatus: $status,
                errorCode: $code,
                title: $title,
                detail: $detail,
                type: $type,
                field: $field,
                requestId: $requestId,
                retryable: self::isRetryableStatus($status),
                retryAfterSeconds: $retryAfter,
                rawBody: $body
            );
        }

        $text = self::nonEmptyStr($body);
        return new self(
            message: $text ?? ("JamsrPay API error ({$httpStatus})"),
            httpStatus: $httpStatus,
            errorCode: 'HTTP_' . $httpStatus,
            requestId: $headerReqId,
            retryable: self::isRetryableStatus($httpStatus),
            retryAfterSeconds: $retryAfter,
            rawBody: $body
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private static function headerCaseInsensitive(array $headers, string $target): ?string
    {
        $lower = strtolower($target);
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === $lower) {
                return (string) $v;
            }
        }
        return null;
    }

    private static function nonEmptyStr(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        return trim($value) === '' ? null : $value;
    }
}
