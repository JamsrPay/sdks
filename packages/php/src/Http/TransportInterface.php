<?php

declare(strict_types=1);

namespace JamsrPay\Http;

interface TransportInterface
{
    public function send(HttpRequest $request): HttpResponse;

    /**
     * @param callable(string): void $onChunk
     * @return array{status: int, headers: array<string, string>}
     */
    public function stream(HttpRequest $request, callable $onChunk): array;
}
