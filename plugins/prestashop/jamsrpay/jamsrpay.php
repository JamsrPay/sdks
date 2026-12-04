<?php

declare(strict_types=1);

use JamsrPay\JamsrPayClient;
use JamsrPayPluginCore\GatewayHelper;
use JamsrPayPluginCore\SdkBootstrap;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

if (!class_exists(GatewayHelper::class)) {
    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        foreach ([
            $dir . '/vendor/jamsrpay/plugin-core/src/SdkBootstrap.php',
            $dir . '/_shared/php/src/SdkBootstrap.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                SdkBootstrap::register(__DIR__);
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

class Jamsrpay extends PaymentModule
{
    private ?JamsrPayClient $clientOverride = null;

    public function __construct(?JamsrPayClient $clientOverride = null)
    {
        $this->clientOverride = $clientOverride;
        $this->name = 'jamsrpay';
        $this->tab = 'payments_gateways';
        $this->version = '0.1.0';
        $this->author = 'JamsrPay';
        $this->controllers = ['redirect', 'webhook'];
        $this->is_eu_compatible = 1;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('JamsrPay Crypto Payments');
        $this->description = $this->l('Accept USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, and POL via JamsrPay.');
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && $this->registerHook('paymentReturn')
            && $this->createOrderState();
    }

    public function uninstall(): bool
    {
        Configuration::deleteByName('JAMSRPAY_API_KEY');
        Configuration::deleteByName('JAMSRPAY_WEBHOOK_SECRET');
        Configuration::deleteByName('JAMSRPAY_ENV');
        Configuration::deleteByName('JAMSRPAY_BASE_URL');
        return parent::uninstall();
    }

    private function createOrderState(): bool
    {
        $existingId = (int) Configuration::get('JAMSRPAY_OS_AWAITING');
        if ($existingId > 0) {
            return true;
        }
        $state = new OrderState();
        $state->module_name = $this->name;
        $state->color = '#2563EB';
        $state->send_email = false;
        $state->paid = false;
        $state->hidden = false;
        $state->logable = false;
        $state->name = [];
        foreach (Language::getLanguages(false) as $lang) {
            $state->name[(int) $lang['id_lang']] = 'Awaiting JamsrPay crypto payment';
        }
        if (!$state->add()) {
            return false;
        }
        Configuration::updateValue('JAMSRPAY_OS_AWAITING', (int) $state->id);
        return true;
    }

    public function getContent(): string
    {
        $output = '';
        if (Tools::isSubmit('submitJamsrpayModule')) {
            Configuration::updateValue('JAMSRPAY_API_KEY', trim((string) Tools::getValue('JAMSRPAY_API_KEY')));
            Configuration::updateValue('JAMSRPAY_WEBHOOK_SECRET', trim((string) Tools::getValue('JAMSRPAY_WEBHOOK_SECRET')));
            Configuration::updateValue('JAMSRPAY_ENV', trim((string) Tools::getValue('JAMSRPAY_ENV', 'auto')));
            Configuration::updateValue('JAMSRPAY_BASE_URL', trim((string) Tools::getValue('JAMSRPAY_BASE_URL')));
            $output .= $this->displayConfirmation($this->l('JamsrPay settings saved.'));
        }

        return $output . $this->renderConfigForm();
    }

    private function renderConfigForm(): string
    {
        $webhookUrl = $this->context->link->getModuleLink($this->name, 'webhook', [], true);
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitJamsrpayModule';
        $helper->fields_value = [
            'JAMSRPAY_API_KEY' => Configuration::get('JAMSRPAY_API_KEY'),
            'JAMSRPAY_WEBHOOK_SECRET' => Configuration::get('JAMSRPAY_WEBHOOK_SECRET'),
            'JAMSRPAY_ENV' => Configuration::get('JAMSRPAY_ENV') ?: 'auto',
            'JAMSRPAY_BASE_URL' => Configuration::get('JAMSRPAY_BASE_URL'),
        ];

        return $helper->generateForm([[
            'form' => [
                'legend' => ['title' => $this->l('JamsrPay Settings')],
                'description' => $this->l('Webhook URL: ') . $webhookUrl,
                'input' => [
                    ['type' => 'text', 'label' => $this->l('API Secret Key'), 'name' => 'JAMSRPAY_API_KEY', 'required' => true],
                    ['type' => 'text', 'label' => $this->l('Webhook Signing Secret'), 'name' => 'JAMSRPAY_WEBHOOK_SECRET', 'required' => true],
                    [
                        'type' => 'select',
                        'label' => $this->l('Environment'),
                        'name' => 'JAMSRPAY_ENV',
                        'options' => [
                            'query' => [
                                ['id' => 'auto', 'name' => 'Auto-detect from API key'],
                                ['id' => 'production', 'name' => 'Production'],
                                ['id' => 'sandbox', 'name' => 'Sandbox'],
                            ],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    ['type' => 'text', 'label' => $this->l('Custom API Base URL (Optional)'), 'name' => 'JAMSRPAY_BASE_URL'],
                ],
                'submit' => ['title' => $this->l('Save')],
            ],
        ]]);
    }

    public function hookPaymentOptions(array $params): array
    {
        if (!$this->active || trim((string) Configuration::get('JAMSRPAY_API_KEY')) === '') {
            return [];
        }
        $currency = $this->context->currency;
        if (!$currency || !GatewayHelper::isSupportedCurrency((string) $currency->iso_code)) {
            return [];
        }

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->l('Pay with Crypto (JamsrPay)'))
            ->setAction($this->context->link->getModuleLink($this->name, 'redirect', [], true))
            ->setAdditionalInformation($this->l('Pay securely with USDT, USDC, BTC, ETH, SOL, TRX, BNB, LTC, or POL.'));

        return [$option];
    }

    public function hookPaymentReturn(array $params): string
    {
        if (!$this->active) {
            return '';
        }
        $order = $params['order'] ?? null;
        $this->context->smarty->assign([
            'jamsrpay_reference' => $order ? $order->reference : '',
            'jamsrpay_status' => $order && $order->hasBeenPaid() ? 'paid' : 'pending',
        ]);
        return $this->display(__FILE__, 'views/templates/hook/payment_return.tpl');
    }

    public function makeClient(): JamsrPayClient
    {
        if ($this->clientOverride !== null) {
            return $this->clientOverride;
        }
        $opts = [];
        $env = trim((string) Configuration::get('JAMSRPAY_ENV', 'auto'));
        if ($env !== '' && $env !== 'auto') {
            $opts['environment'] = $env;
        }
        $baseUrl = trim((string) Configuration::get('JAMSRPAY_BASE_URL'));
        if ($baseUrl !== '') {
            $opts['base_url'] = $baseUrl;
        }
        return GatewayHelper::makeClient((string) Configuration::get('JAMSRPAY_API_KEY'), $opts);
    }
}
