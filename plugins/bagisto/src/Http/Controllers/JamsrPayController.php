<?php

declare(strict_types=1);

namespace JamsrPay\Bagisto\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;

class JamsrPayController extends Controller
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly InvoiceRepository $invoiceRepository,
        ?JamsrPayClient $clientOverride = null
    ) {
        $this->clientOverride = $clientOverride;
    }

    public function redirect()
    {
        $cart = Cart::getCart();
        $order = $this->orderRepository->create(Cart::prepareDataForOrder());
        $orderId = (string) $order->id;
        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient(), [
            'plugin_prefix' => 'bagisto',
            'order_id' => $orderId,
            'amount' => number_format((float) $order->grand_total, 2, '.', ''),
            'currency' => (string) $order->order_currency_code,
            'redirect_url' => route('jamsrpay.success', ['order_id' => $orderId]),
            'title' => 'Bagisto Order #' . ($order->increment_id ?? $orderId),
            'idempotency_salt' => $cart ? (string) $cart->id : '',
        ]);

        Cart::deActivateCart();
        session()->flash('order', $order);

        return redirect()->away($checkout['checkout_url']);
    }

    public function success()
    {
        return redirect()->route('shop.checkout.onepage.success');
    }

    public function webhook(Request $request)
    {
        $res = $this->handleWebhook((string) $request->getContent(), $request->headers->all());
        return response()->json($res['body'], $res['status']);
    }

    /**
     * @param string|array<string, string|list<string>> $headersOrSignature
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleWebhook(string $rawBody, string|array $headersOrSignature, ?int $nowTimestamp = null): array
    {
        $secret = trim((string) core()->getConfigData('sales.payment_methods.jamsrpay.webhook_secret'));
        if ($secret === '') {
            return ['status' => 500, 'body' => ['error' => 'webhook_secret not configured']];
        }

        try {
            $rec = GatewayHelper::reconcileWebhook($this->makeClient(), $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
        } catch (JamsrPayException $e) {
            return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
        }

        $orderId = !empty($rec['external_id']) && ctype_digit((string) $rec['external_id'])
            ? (int) $rec['external_id']
            : 0;
        $order = $orderId > 0 ? $this->orderRepository->find($orderId) : null;
        if (!$order) {
            return ['status' => 404, 'body' => ['error' => 'Bagisto order not found']];
        }

        GatewayHelper::assertOrderMatches(
            $rec,
            number_format((float) $order->grand_total, 2, '.', ''),
            (string) $order->order_currency_code,
            null,
            (string) $orderId
        );

        if ($rec['action'] === 'mark_paid') {
            if ($order->canInvoice()) {
                $items = [];
                foreach ($order->items as $item) {
                    $items[$item->id] = $item->qty_to_invoice;
                }
                $this->invoiceRepository->create(['order_id' => $order->id, 'invoice' => ['items' => $items]]);
                $this->orderRepository->update(['status' => 'processing'], $order->id);
            } else {
                return ['status' => 200, 'body' => ['received' => true, 'idempotent' => true, 'order_id' => $orderId]];
            }
        } elseif ($rec['action'] === 'mark_expired' && $order->canCancel()) {
            $this->orderRepository->cancel($order->id);
        }

        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'order_id' => $orderId]];
    }

    private function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) core()->getConfigData('sales.payment_methods.jamsrpay.environment'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $base = trim((string) core()->getConfigData('sales.payment_methods.jamsrpay.custom_base_url'));
        if ($base !== '') {
            $opts['base_url'] = $base;
        }
        $apiKey = trim((string) core()->getConfigData('sales.payment_methods.jamsrpay.api_key'));
        return GatewayHelper::makeClient($apiKey, $opts);
    }
}
