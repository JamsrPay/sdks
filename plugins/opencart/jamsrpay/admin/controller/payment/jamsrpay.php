<?php

namespace Opencart\Admin\Controller\Extension\Jamsrpay\Payment;

class Jamsrpay extends \Opencart\System\Engine\Controller
{
    public function index(): void
    {
        $this->load->language('extension/jamsrpay/payment/jamsrpay');
        $this->document->setTitle($this->language->get('heading_title'));

        $data['save'] = $this->url->link('extension/jamsrpay/payment/jamsrpay.save', 'user_token=' . $this->session->data['user_token']);
        $data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

        $data['payment_jamsrpay_api_key'] = $this->config->get('payment_jamsrpay_api_key');
        $data['payment_jamsrpay_webhook_secret'] = $this->config->get('payment_jamsrpay_webhook_secret');
        $data['payment_jamsrpay_environment'] = $this->config->get('payment_jamsrpay_environment') ?: 'auto';
        $data['payment_jamsrpay_base_url'] = $this->config->get('payment_jamsrpay_base_url');
        $data['payment_jamsrpay_pending_status_id'] = $this->config->get('payment_jamsrpay_pending_status_id');
        $data['payment_jamsrpay_paid_status_id'] = $this->config->get('payment_jamsrpay_paid_status_id');
        $data['payment_jamsrpay_failed_status_id'] = $this->config->get('payment_jamsrpay_failed_status_id');
        $data['payment_jamsrpay_status'] = $this->config->get('payment_jamsrpay_status');
        $data['payment_jamsrpay_sort_order'] = $this->config->get('payment_jamsrpay_sort_order');

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/jamsrpay/payment/jamsrpay', $data));
    }

    public function save(): void
    {
        $this->load->language('extension/jamsrpay/payment/jamsrpay');
        $json = [];

        if (!$this->user->hasPermission('modify', 'extension/jamsrpay/payment/jamsrpay')) {
            $json['error'] = $this->language->get('error_permission');
        }

        if (!$json) {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('payment_jamsrpay', $this->request->post);
            $json['success'] = $this->language->get('text_success');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
