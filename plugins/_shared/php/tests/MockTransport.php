<?php

declare(strict_types=1);

namespace JamsrPayPluginCore\Tests;

use JamsrPay\Http\HttpRequest;
use JamsrPay\Http\HttpResponse;
use JamsrPay\Http\TransportInterface;

/**
 * Deterministic in-memory TransportInterface mock shared across plugin PHP tests.
 */
final class MockTransport implements TransportInterface
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var callable(HttpRequest): HttpResponse */
    private $handler;

    /**
     * @param callable(HttpRequest): HttpResponse $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        return ($this->handler)($request);
    }

    public function stream(HttpRequest $request, callable $onChunk): array
    {
        $this->requests[] = $request;
        return ['status' => 200, 'headers' => []];
    }
}
