<?php
class ControllerExtensionPaymentNagorikpay extends Controller
{
    private $error = array();

    public function index()
    {
        $this->load->language('extension/payment/nagorikpay');
        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');

        if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
            $this->model_setting_setting->editSetting('payment_nagorikpay', $this->request->post);
            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect($this->url->link(
                'marketplace/extension',
                $this->tokenParam() . '&type=payment',
                true
            ));
        }

        $data = array();
        $data['heading_title'] = $this->language->get('heading_title');
        foreach (array(
            'text_edit', 'text_enabled', 'text_disabled', 'text_all_zones',
            'entry_api_key', 'entry_webhook_secret', 'entry_currency_rate',
            'entry_order_status', 'entry_geo_zone', 'entry_status',
            'entry_sort_order', 'button_save', 'button_cancel',
        ) as $key) {
            $data[$key] = $this->language->get($key);
        }

        $data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
        $data['breadcrumbs'] = array(
            array(
                'text' => $this->language->get('text_home'),
                'href' => $this->url->link('common/dashboard', $this->tokenParam(), true),
            ),
            array(
                'text' => $this->language->get('text_extension'),
                'href' => $this->url->link('marketplace/extension', $this->tokenParam() . '&type=payment', true),
            ),
            array(
                'text' => $this->language->get('heading_title'),
                'href' => $this->url->link('extension/payment/nagorikpay', $this->tokenParam(), true),
            ),
        );

        $data['action'] = $this->url->link('extension/payment/nagorikpay', $this->tokenParam(), true);
        $data['cancel'] = $this->url->link('marketplace/extension', $this->tokenParam() . '&type=payment', true);

        foreach (array(
            'payment_nagorikpay_api_key',
            'payment_nagorikpay_webhook_secret',
            'payment_nagorikpay_currency_rate',
            'payment_nagorikpay_order_status_id',
            'payment_nagorikpay_geo_zone_id',
            'payment_nagorikpay_status',
            'payment_nagorikpay_sort_order',
        ) as $field) {
            $data[$field] = isset($this->request->post[$field])
                ? $this->request->post[$field]
                : $this->config->get($field);
        }

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        $this->load->model('localisation/geo_zone');
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

        $data['header']      = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer']      = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/payment/nagorikpay', $data));
    }

    protected function validate()
    {
        if (!$this->user->hasPermission('modify', 'extension/payment/nagorikpay')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }
        if (empty($this->request->post['payment_nagorikpay_api_key'])) {
            $this->error['warning'] = $this->language->get('error_api_key');
        }
        return !$this->error;
    }

    private function tokenParam()
    {
        // OpenCart 3 uses user_token, OpenCart 4 dropped the token parameter.
        return isset($this->session->data['user_token'])
            ? 'user_token=' . $this->session->data['user_token']
            : '';
    }
}
