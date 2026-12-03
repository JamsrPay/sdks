<?php

declare(strict_types=1);

namespace JamsrPay\Http;

use JamsrPay\Exception\NetworkException;

final class CurlTransport implements TransportInterface
{
    public function send(HttpRequest $request): HttpResponse
    {
        $ch = curl_init($request->url);
        if ($ch === false) {
            throw new NetworkException('Failed to initialize cURL handle.');
        }

        $respHeaders = [];
        $headerLines = [];
        foreach ($request->headers as $k => $v) {
            $headerLines[] = "{$k}: {$v}";
        }

        $timeoutMs = max(1, (int) round($request->timeoutSeconds * 1000));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, 10000),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$respHeaders): int {
                $len = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        if ($request->body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $request->body);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $errno = curl_errno($ch);
            $errMsg = curl_error($ch);
            curl_close($ch);
            throw new NetworkException(
                "Network request failed ({$request->method} {$request->url}): {$errMsg}",
                isTimeout: $errno === CURLE_OPERATION_TIMEDOUT
            );
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return new HttpResponse($status, $respHeaders, is_string($raw) ? $raw : '');
    }

    public function stream(HttpRequest $request, callable $onChunk): array
    {
        $ch = curl_init($request->url);
        if ($ch === false) {
            throw new NetworkException('Failed to initialize cURL handle for SSE.');
        }

        $respHeaders = [];
        $headerLines = [];
        foreach ($request->headers as $k => $v) {
            $headerLines[] = "{$k}: {$v}";
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_CONNECTTIMEOUT_MS => 10000,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$respHeaders): int {
                $len = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($onChunk): int {
                $onChunk($chunk);
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        if ($ok === false) {
            $errno = curl_errno($ch);
            $errMsg = curl_error($ch);
            curl_close($ch);
            throw new NetworkException(
                "SSE stream failed ({$request->method} {$request->url}): {$errMsg}",
                isTimeout: $errno === CURLE_OPERATION_TIMEDOUT
            );
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'headers' => $respHeaders];
    }
}
