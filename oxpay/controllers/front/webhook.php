<?php
/**
 * Front controller handling signed HMAC-SHA256 OxPay webhooks.
 *
 * @author    OxWallet / OxLabs
 * @copyright 2026 OxWallet / OxLabs
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OxpayWebhookModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /**
     * Send JSON HTTP response and exit.
     *
     * @param int   $statusCode
     * @param array $payload
     */
    protected function sendJson($statusCode, array $payload)
    {
        http_response_code((int) $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    public function initContent()
    {
        $rawBody   = file_get_contents('php://input');
        $rawBody   = is_string($rawBody) ? $rawBody : '';
        $hdrEvent  = isset($_SERVER['HTTP_X_OXPAY_EVENT']) ? trim((string) $_SERVER['HTTP_X_OXPAY_EVENT']) : '';
        $timestamp = isset($_SERVER['HTTP_X_OXPAY_TIMESTAMP']) ? trim((string) $_SERVER['HTTP_X_OXPAY_TIMESTAMP']) : '';
        $signature = isset($_SERVER['HTTP_X_OXPAY_SIGNATURE']) ? trim((string) $_SERVER['HTTP_X_OXPAY_SIGNATURE']) : '';

        $secret      = trim((string) Configuration::get('OXPAY_WEBHOOK_SECRET'));
        $checkReplay = (bool) Configuration::get('OXPAY_REPLAY_PROTECTION');

        list($ok, $err) = OxPayClient::verifyWebhook($rawBody, $timestamp, $signature, $secret, $checkReplay, 300);
        if (!$ok) {
            $this->sendJson(401, ['error' => $err]);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            $this->sendJson(400, ['error' => 'Invalid JSON payload']);
        }

        $event = !empty($data['event']) ? (string) $data['event'] : $hdrEvent;
        if ('webhook.test' === $event) {
            $this->sendJson(200, [
                'ok'      => true,
                'message' => 'OxPay PrestaShop webhook verified',
            ]);
        }

        $inv         = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];
        $rawOrderId  = isset($inv['externalOrderId']) ? (string) $inv['externalOrderId'] : (isset($inv['orderId']) ? (string) $inv['orderId'] : '');
        $invoiceCode = isset($inv['invoiceCode']) ? (string) $inv['invoiceCode'] : '';
        $orderId     = (int) $rawOrderId;

        if ($orderId <= 0 && '' !== $invoiceCode) {
            $orderId = (int) Db::getInstance()->getValue(
                'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'oxpay_transactions` WHERE `invoice_code` = "' . pSQL($invoiceCode) . '"'
            );
        }

        $order = $orderId > 0 ? new Order($orderId) : null;
        if (!$order || !Validate::isLoadedObject($order)) {
            $this->sendJson(404, ['error' => 'Order not found']);
        }

        $status   = isset($inv['status']) ? strtoupper((string) $inv['status']) : '';
        $txHash   = isset($inv['txHash']) ? (string) $inv['txHash'] : '';
        $symbol   = isset($inv['symbol']) ? (string) $inv['symbol'] : '';
        $received = isset($inv['receivedCrypto']) ? (string) $inv['receivedCrypto'] : '';

        Db::getInstance()->update(
            'oxpay_transactions',
            [
                'status'   => pSQL($status),
                'tx_hash'  => pSQL($txHash),
                'date_upd' => date('Y-m-d H:i:s'),
            ],
            '`id_order` = ' . (int) $order->id
        );

        $paidStateId     = (int) Configuration::get('PS_OS_PAYMENT');
        $canceledStateId = (int) Configuration::get('PS_OS_CANCELED');
        $awaitingStateId = (int) Configuration::get('OXPAY_OS_AWAITING');
        $currentState    = (int) $order->current_state;

        if ('PAID' === $status || 'OVERPAID' === $status) {
            if ($currentState !== $paidStateId) {
                $history           = new OrderHistory();
                $history->id_order = (int) $order->id;
                $history->changeIdOrderState($paidStateId, (int) $order->id);
                $history->addWithemail(true);

                $payments = $order->getOrderPayments();
                if (!empty($payments) && '' !== $txHash) {
                    $payments[0]->transaction_id = $txHash;
                    $payments[0]->save();
                }

                $this->addPrivateOrderNote(
                    $order,
                    sprintf('OxPay confirmed %s %s (%s). Tx: %s', $received, $symbol, $status, $txHash)
                );
            }
        } elseif ('PARTIALLY_PAID' === $status) {
            $this->addPrivateOrderNote(
                $order,
                sprintf('OxPay partial payment received (%s %s). Tx: %s. Order held pending review.', $received, $symbol, $txHash)
            );
        } elseif ('EXPIRED' === $status || 'FAILED' === $status) {
            if ($currentState === $awaitingStateId) {
                $history           = new OrderHistory();
                $history->id_order = (int) $order->id;
                $history->changeIdOrderState($canceledStateId, (int) $order->id);
                $history->addWithemail(true);

                $this->addPrivateOrderNote(
                    $order,
                    sprintf('OxPay crypto invoice %s.', strtolower($status))
                );
            }
        }

        $this->sendJson(200, ['ok' => true]);
    }

    /**
     * Attach a private message note to a PrestaShop order.
     *
     * @param Order  $order
     * @param string $text
     */
    protected function addPrivateOrderNote(Order $order, $text)
    {
        $msg           = new Message();
        $msg->message  = (string) $text;
        $msg->id_order = (int) $order->id;
        $msg->id_cart  = (int) $order->id_cart;
        $msg->private  = true;
        $msg->add();
    }
}
