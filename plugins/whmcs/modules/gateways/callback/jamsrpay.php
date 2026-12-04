<?php

declare(strict_types=1);

use JamsrPay\Exception\JamsrPayException;
use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;

if (!defined('WHMCS') && defined('JAMSRPAY_WHMCS_TEST_MODE') === false) {
    $initCandidates = [
        dirname(__DIR__, 3) . '/init.php',
        dirname(__DIR__, 4) . '/init.php',
    ];
    foreach ($initCandidates as $initFile) {
        if (is_file($initFile)) {
            require_once $initFile;
            break;
        }
    }
    if (defined('ROOTDIR')) {
        require_once ROOTDIR . '/includes/gatewayfunctions.php';
        require_once ROOTDIR . '/includes/invoicefunctions.php';
    }
    require_once dirname(__DIR__) . '/jamsrpay.php';
}

/**
 * Processes an incoming JamsrPay webhook for WHMCS and returns HTTP status + JSON body.
 *
 * @param string|array<string, string|list<string>> $headersOrSignature
 * @param callable(int): array{amount: string, currency: string}|null $invoiceLookup
 * @return array{status: int, body: array<string, mixed>}
 */
function jamsrpay_process_whmcs_callback(
    string $rawBody,
    string|array $headersOrSignature,
    array $gatewayParams,
    ?JamsrPayClient $clientOverride = null,
    ?callable $invoiceLookup = null,
    ?int $nowTimestamp = null
): array {
    $moduleName = 'jamsrpay';
    $secret = trim((string) ($gatewayParams['webhookSecret'] ?? ''));
    if ($secret === '') {
        return ['status' => 500, 'body' => ['error' => 'JamsrPay webhookSecret is not configured in WHMCS.']];
    }

    try {
        $client = jamsrpay_make_client($gatewayParams, $clientOverride);
        $rec = GatewayHelper::reconcileWebhook($client, $rawBody, $headersOrSignature, $secret, 300, $nowTimestamp);
    } catch (JamsrPayException $e) {
        if (function_exists('logTransaction')) {
            logTransaction($moduleName, ['raw' => $rawBody, 'error' => $e->getMessage()], 'Signature Verification Failed');
        }
        return ['status' => 401, 'body' => ['error' => $e->getMessage()]];
    } catch (\Throwable $e) {
        return ['status' => 500, 'body' => ['error' => $e->getMessage()]];
    }

    $externalId = (string) ($rec['external_id'] ?? '');
    if ($externalId === '' || !ctype_digit($externalId)) {
        return ['status' => 404, 'body' => ['error' => 'WHMCS invoice external_id missing on JamsrPay invoice.']];
    }

    $invoiceId = (int) $externalId;
    if (function_exists('checkCbInvoiceID')) {
        $invoiceId = (int) checkCbInvoiceID($invoiceId, (string) ($gatewayParams['name'] ?? 'JamsrPay'));
    }

    // Authoritative WHMCS invoice total + currency verification
    $localInvoice = $invoiceLookup !== null ? $invoiceLookup($invoiceId) : jamsrpay_whmcs_lookup_invoice($invoiceId);
    if ($localInvoice !== null) {
        try {
            GatewayHelper::assertOrderMatches(
                $rec,
                $localInvoice['amount'],
                $localInvoice['currency'],
                null,
                (string) $invoiceId
            );
        } catch (\Throwable $e) {
            if (function_exists('logTransaction')) {
                logTransaction($moduleName, $rec, 'Amount/Currency Verification Failed: ' . $e->getMessage());
            }
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }
    }

    if ($rec['action'] !== 'mark_paid') {
        if (function_exists('logTransaction')) {
            logTransaction($moduleName, $rec, 'Status Update: ' . $rec['event_type']);
        }
        return ['status' => 200, 'body' => ['received' => true, 'action' => $rec['action'], 'invoice_id' => $invoiceId]];
    }

    $txId = $rec['invoice_id'];
    if (function_exists('checkCbTransID')) {
        checkCbTransID($txId);
    }

    if (function_exists('logTransaction')) {
        logTransaction($moduleName, $rec, 'Successful');
    }

    $creditAmount = (float) ($localInvoice['amount'] ?? ($rec['pricing_amount'] ?? '0'));
    if (function_exists('addInvoicePayment')) {
        addInvoicePayment($invoiceId, $txId, $creditAmount, 0.0, $moduleName);
    }

    return ['status' => 200, 'body' => ['received' => true, 'action' => 'mark_paid', 'whmcs_invoice_id' => $invoiceId, 'tx_id' => $txId]];
}

/**
 * @return array{amount: string, currency: string}|null
 */
function jamsrpay_whmcs_lookup_invoice(int $invoiceId): ?array
{
    if (!function_exists('localAPI')) {
        return null;
    }
    $res = localAPI('GetInvoice', ['invoiceid' => $invoiceId]);
    if (($res['result'] ?? '') !== 'success') {
        return null;
    }
    return [
        'amount' => (string) ($res['balance'] ?? ($res['total'] ?? '0')),
        'currency' => (string) ($res['currencycode'] ?? 'USD'),
    ];
}

if (defined('JAMSRPAY_WHMCS_TEST_MODE') === false && basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'jamsrpay.php') {
    $gatewayParams = function_exists('getGatewayVariables') ? getGatewayVariables('jamsrpay') : [];
    if (empty($gatewayParams['type'])) {
        http_response_code(503);
        echo 'Module Not Activated';
        exit;
    }

    $rawBody = (string) file_get_contents('php://input');
    $headers = GatewayHelper::extractServerHeaders($_SERVER);
    $result = jamsrpay_process_whmcs_callback($rawBody, $headers, $gatewayParams);
    http_response_code($result['status']);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result['body'], JSON_THROW_ON_ERROR);
}
