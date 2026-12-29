<?php
class ControllerExtensionPaymentNagorikpay extends Controller
{
    private $createUrl = 'https://secure-pay.nagorikpay.com/api/payment/create';
    private $verifyUrl = 'https://api.nagorikpay.com/api/transaction/verify';

    public function index()
    {
        $this->load->language('extension/payment/nagorikpay');

        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['text_redirect']  = $this->language->get('text_redirect');
        $data['action'] = $this->url->link('extension/payment/nagorikpay/confirm', '', true);

        return $this->load->view('extension/payment/nagorikpay', $data);
    }

    public function confirm()
    {
        $this->load->language('extension/payment/nagorikpay');

        if (!isset($this->session->data['order_id'])) {
            $this->response->redirect($this->url->link('checkout/checkout', '', true));
            return;
        }

        $this->load->model('checkout/order');
        $orderId = (int)$this->session->data['order_id'];
        $order   = $this->model_checkout_order->getOrder($orderId);

        if (!$order) {
            $this->response->redirect($this->url->link('checkout/checkout', '', true));
            return;
        }

        // NagorikPay charges in BDT. Convert the order total when the store
        // currency is not BDT using the configured currency rate.
        $amountBdt = $this->toBdt((float)$order['total'], $order['currency_code'], (float)$order['currency_value']);

        $payload = array(
            'cus_name'    => trim($order['firstname'] . ' ' . $order['lastname']),
            'cus_email'   => $order['email'],
            'amount'      => round($amountBdt, 2),
            'success_url' => $this->url->link('checkout/success', '', true),
            'cancel_url'  => $this->url->link('checkout/checkout', '', true),
            'webhook_url' => $this->url->link('extension/payment/nagorikpay/callback', '', true),
            'metadata'    => array(
                'order_id'   => $orderId,
                'amount_bdt' => round($amountBdt, 2),
            ),
        );

        $result = $this->apiPost($this->createUrl, $payload);

        if (!empty($result['payment_url'])) {
            $this->model_checkout_order->addOrderHistory(
                $orderId,
                1, // Pending
                $this->language->get('text_redirect'),
                false
            );
            $this->response->redirect($result['payment_url']);
            return;
        }

        $this->session->data['error'] = $this->language->get('error_payment');
        $this->response->redirect($this->url->link('checkout/checkout', '', true));
    }

    /**
     * Webhook handler. NagorikPay posts form-urlencoded data here.
     * The order is only marked paid after (1) the HMAC signature checks out
     * (when a webhook secret / API key is configured), (2) the transaction
     * is verified server-to-server, and (3) the metadata order reference and
     * paid BDT amount match the order.
     */
    public function callback()
    {
        $rawBody = file_get_contents('php://input');

        if (!$this->verifySignature($rawBody)) {
            $this->respond(401, 'Invalid signature');
            return;
        }

        $transactionId = isset($this->request->post['transactionId']) ? $this->request->post['transactionId'] : '';
        if ($transactionId === '') {
            $this->respond(422, 'Missing transactionId');
            return;
        }

        $verify = $this->apiPost($this->verifyUrl, array('transaction_id' => $transactionId));
        $data   = isset($verify['data']) && is_array($verify['data']) ? $verify['data'] : array();

        if (!isset($verify['status']) || $verify['status'] !== 'success'
            || !isset($data['status']) || strtolower($data['status']) !== 'completed') {
            $this->respond(200, 'Payment not completed');
            return;
        }

        $metadata = array();
        if (isset($data['metadata'])) {
            $metadata = is_array($data['metadata']) ? $data['metadata'] : (array)json_decode($data['metadata'], true);
        }

        $orderId     = isset($metadata['order_id']) ? (int)$metadata['order_id'] : 0;
        $expectedBdt = isset($metadata['amount_bdt']) ? (float)$metadata['amount_bdt'] : 0;
        $paidBdt     = isset($data['amount']) ? (float)$data['amount'] : 0;

        if ($orderId <= 0 || $expectedBdt <= 0 || $paidBdt + 0.01 < $expectedBdt) {
            $this->respond(200, 'Order or amount mismatch');
            return;
        }

        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder($orderId);

        if (!$order) {
            $this->respond(404, 'Order not found');
            return;
        }

        // Idempotent: never process an order that is already paid/complete.
        $paidStatusId = (int)$this->config->get('payment_nagorikpay_order_status_id');
        if ((int)$order['order_status_id'] === $paidStatusId && $paidStatusId > 0) {
            $this->respond(200, 'Already processed');
            return;
        }

        $comment = 'NagorikPay payment completed. Transaction ID: ' . $transactionId
            . (isset($data['payment_method']) ? ', Method: ' . $data['payment_method'] : '')
            . ', Amount: BDT ' . number_format($paidBdt, 2);

        $this->model_checkout_order->addOrderHistory($orderId, $paidStatusId ?: 2, $comment, true);
        $this->respond(200, 'OK');
    }

    private function toBdt($total, $currencyCode, $currencyValue)
    {
        if (strtoupper($currencyCode) === 'BDT') {
            return $total;
        }
        $rate = (float)$this->config->get('payment_nagorikpay_currency_rate');
        if ($rate > 0) {
            return $total * $rate;
        }
        // Fall back to OpenCart's own conversion to the store base currency.
        return $currencyValue > 0 ? $total / $currencyValue : $total;
    }

    private function verifySignature($rawBody)
    {
        $secret = $this->config->get('payment_nagorikpay_webhook_secret');
        if (!$secret) {
            $secret = $this->config->get('payment_nagorikpay_api_key');
        }
        if (!$secret) {
            return false;
        }

        $timestamp = isset($_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP']) ? $_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP'] : '';
        $signature = isset($_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE']) ? $_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE'] : '';

        if ($timestamp === '' || $signature === '' || abs(time() - (int)$timestamp) > 300) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    private function apiPost($url, $payload)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: application/json',
                'API-KEY: ' . $this->config->get('payment_nagorikpay_api_key'),
            ),
        ));
        $response = curl_exec($ch);
        curl_close($ch);

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : array();
    }

    private function respond($code, $message)
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode(array('message' => $message)));
        http_response_code($code);
    }
}
