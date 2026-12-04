<?php

declare(strict_types=1);

namespace JamsrPay\Gateway\Payment;

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\SdkBootstrap;
use XF\Entity\PaymentProfile;
use XF\Entity\PurchaseRequest;
use XF\Http\Request;
use XF\Mvc\Controller;
use XF\Payment\AbstractProvider;
use XF\Payment\CallbackState;
use XF\Purchasable\Purchase;

if (!class_exists(GatewayHelper::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 8; $i++) {
        foreach ([
            $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
            $dir . '/_shared/php/src/SdkBootstrap.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                SdkBootstrap::register(dirname(__DIR__));
                break 2;
            }
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }
}

class JamsrPay extends AbstractProvider
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(string $providerId, ?JamsrPayClient $clientOverride = null)
    {
        parent::__construct($providerId);
        $this->clientOverride = $clientOverride;
    }

    public function getTitle(): string
    {
        return 'JamsrPay Crypto';
    }

    public function getApiEndpoint(): string
    {
        return 'https://api.jamsrpay.cloud';
    }

    public function verifyConfig(array &$options, &$errors = []): bool
    {
        $options['api_key'] = trim((string) ($options['api_key'] ?? ''));
        $options['webhook_secret'] = trim((string) ($options['webhook_secret'] ?? ''));
        if ($options['api_key'] === '') {
            $errors[] = 'Please enter your JamsrPay API Secret Key.';
        }
        if ($options['webhook_secret'] === '') {
            $errors[] = 'Please enter your JamsrPay Webhook Signing Secret.';
        }
        return empty($errors);
    }

    public function verifyCurrency(PaymentProfile $paymentProfile, $currencyCode): bool
    {
        return GatewayHelper::isSupportedCurrency((string) $currencyCode);
    }

    public function initiatePayment(Controller $controller, PurchaseRequest $purchaseRequest, Purchase $purchase)
    {
        $profile = $purchase->paymentProfile;
        $checkout = GatewayHelper::createCheckoutIntent($this->makeClient($profile), [
            'plugin_prefix' => 'xenforo',
            'order_id' => (string) $purchaseRequest->request_key,
            'amount' => (string) $purchase->cost,
            'currency' => (string) $purchase->currency,
            'redirect_url' => (string) $purchase->returnUrl,
            'title' => (string) $purchase->title,
            'description' => (string) $purchase->description,
        ]);

        return $controller->redirect($checkout['checkout_url'], '');
    }

    public function setupCallback(Request $request, ?string $rawBodyOverride = null, ?array $headersOverride = null, ?int $nowTimestamp = null): CallbackState
    {
        $state = new CallbackState();
        $state->_jamsrpayRawBody = $rawBodyOverride ?? $request->getInputForLogs();
        $state->_jamsrpayHeaders = $headersOverride ?? GatewayHelper::extractServerHeaders($_SERVER);
        $state->_jamsrpayNow = $nowTimestamp;
        return $state;
    }

    public function validateCallback(CallbackState $state): bool
    {
        $profile = $state->getPaymentProfile();
        if (!$profile) {
            $state->logType = 'error';
            $state->logMessage = 'Unable to resolve PaymentProfile.';
            return false;
        }

        $secret = trim((string) ($profile->options['webhook_secret'] ?? ''));
        $rawBody = (string) ($state->_jamsrpayRawBody ?? '');
        $headers = (array) ($state->_jamsrpayHeaders ?? []);

        try {
            $rec = GatewayHelper::reconcileWebhook(
                $this->makeClient($profile),
                $rawBody,
                $headers,
                $secret,
                300,
                $state->_jamsrpayNow ?? null
            );
        } catch (JamsrPayException $e) {
            $state->logType = 'error';
            $state->logMessage = 'Invalid JamsrPay webhook signature: ' . $e->getMessage();
            $state->httpCode = 401;
            return false;
        } catch (\Throwable $e) {
            $state->logType = 'error';
            $state->logMessage = 'JamsrPay reconciliation failed: ' . $e->getMessage();
            $state->httpCode = 500;
            return false;
        }

        $state->requestKey = (string) ($rec['external_id'] ?? '');
        $state->transactionId = $rec['invoice_id'];
        $state->subscriberId = $rec['payment_intent_id'];
        $state->_jamsrpayReconciled = $rec;
        $state->paymentResult = match ($rec['action']) {
            'mark_paid' => CallbackState::PAYMENT_RECEIVED,
            default => CallbackState::PAYMENT_REINSTATED,
        };
        if ($rec['action'] !== 'mark_paid') {
            $state->paymentResult = 0;
        }

        return $state->requestKey !== '';
    }

    public function validateCost(CallbackState $state): bool
    {
        $rec = $state->_jamsrpayReconciled ?? null;
        $purchaseRequest = $state->getPurchaseRequest();
        if (!is_array($rec) || !$purchaseRequest) {
            return false;
        }
        try {
            GatewayHelper::assertOrderMatches(
                $rec,
                (string) $purchaseRequest->cost_amount,
                (string) $purchaseRequest->cost_currency,
                null,
                (string) $purchaseRequest->request_key
            );
            return true;
        } catch (\Throwable $e) {
            $state->logType = 'error';
            $state->logMessage = $e->getMessage();
            return false;
        }
    }

    public function getPaymentResult(CallbackState $state): void
    {
        // Set in validateCallback() via authoritative invoice lookup.
    }

    public function prepareLogData(CallbackState $state): void
    {
        $state->logDetails = is_array($state->_jamsrpayReconciled ?? null) ? $state->_jamsrpayReconciled : [];
    }

    private function makeClient(PaymentProfile $profile): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) ($profile->options['environment'] ?? 'auto'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $baseUrl = trim((string) ($profile->options['custom_base_url'] ?? ''));
        if ($baseUrl !== '') {
            $opts['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) ($profile->options['api_key'] ?? ''), $opts);
    }
}
