<?php

declare(strict_types=1);

namespace JamsrPay\Sse;

use JamsrPay\Exception\NetworkException;

final class InvoiceEventStream
{
    private string $buffer = '';

    /**
     * @return list<array<string, mixed>>
     */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;
        $events = [];

        while (($boundary = $this->findBoundary($this->buffer)) !== null) {
            [$index, $sepLen] = $boundary;
            $rawBlock = substr($this->buffer, 0, $index);
            $this->buffer = substr($this->buffer, $index + $sepLen);
            $decoded = $this->parseBlock($rawBlock);
            if ($decoded !== null) {
                $events[] = $decoded;
            }
        }

        return $events;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function flush(): array
    {
        $trailing = trim($this->buffer);
        $this->buffer = '';
        if ($trailing === '') {
            return [];
        }
        $decoded = $this->parseBlock($trailing);
        return $decoded !== null ? [$decoded] : [];
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function findBoundary(string $buffer): ?array
    {
        $crlf = strpos($buffer, "\r\n\r\n");
        $lf = strpos($buffer, "\n\n");
        if ($crlf === false && $lf === false) {
            return null;
        }
        if ($crlf !== false && ($lf === false || $crlf < $lf)) {
            return [$crlf, 4];
        }
        return [(int) $lf, 2];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseBlock(string $block): ?array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $block);
        $eventName = '';
        $dataLines = [];

        foreach (explode("\n", $normalized) as $line) {
            if ($line === '' || str_starts_with($line, ':')) {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                $field = $line;
                $value = '';
            } else {
                $field = substr($line, 0, $pos);
                $value = substr($line, $pos + 1);
                if (str_starts_with($value, ' ')) {
                    $value = substr($value, 1);
                }
            }

            if ($field === 'event') {
                $eventName = $value;
            } elseif ($field === 'data') {
                $dataLines[] = $value;
            }
        }

        if ($dataLines === []) {
            return null;
        }

        $name = $eventName === '' ? 'message' : $eventName;
        if ($name !== 'invoice.update' && $name !== 'message') {
            return null;
        }

        $payload = implode("\n", $dataLines);
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new NetworkException("Invalid JSON in SSE event frame: {$e->getMessage()}", previous: $e);
        }

        if (!is_array($decoded)) {
            throw new NetworkException('Expected JSON object in SSE event frame.');
        }

        return $decoded;
    }
}
