<?php
/**
 * Front controller that creates an OxPay invoice and redirects the customer to hosted checkout.
 *
 * @author    OxWallet / OxLabs
 * @copyright 2026 OxWallet / OxLabs
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OxpayPaymentModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    public function postProcess()
    {
        $cart = $this->context->cart;
        if (
            !$this->module->active
            || !Validate::isLoadedObject($cart)
            || 0 === (int) $cart->id_customer
            || 0 === (int) $cart->id_address_delivery
            || 0 === (int) $cart->id_address_invoice
        ) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
            return;
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
            return;
        }

        $currency        = $this->context->currency;
        $total           = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $awaitingStateId = (int) Configuration::get('OXPAY_OS_AWAITING');
        if ($awaitingStateId <= 0) {
            $awaitingStateId = (int) Configuration::get('PS_OS_PREPARATION');
        }

        $this->module->validateOrder(
            (int) $cart->id,
            $awaitingStateId,
            $total,
            $this->module->displayName,
            null,
            [],
            (int) $currency->id,
            false,
            $customer->secure_key
        );

        $orderId = (int) $this->module->currentOrder;
        if ($orderId <= 0) {
            $this->errors[] = $this->module->l('Could not create PrestaShop order.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            return;
        }

        $custodyMode = (string) Configuration::get('OXPAY_CUSTODY_MODE');
        if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
            $custodyMode = '';
        }

        $returnUrl = $this->context->link->getModuleLink(
            $this->module->name,
            'return',
            [
                'id_cart'  => (int) $cart->id,
                'id_order' => $orderId,
                'key'      => $customer->secure_key,
            ],
            true
        );

        $cancelUrl = $this->context->link->getModuleLink(
            $this->module->name,
            'return',
            [
                'action'   => 'cancel',
                'id_order' => $orderId,
                'key'      => $customer->secure_key,
            ],
            true
        );

        $webhookUrl = $this->context->link->getModuleLink($this->module->name, 'webhook', [], true);

        $payload = [
            'amount'      => number_format($total, 2, '.', ''),
            'currency'    => strtoupper((string) $currency->iso_code),
            'orderId'     => (string) $orderId,
            'title'       => Configuration::get('PS_SHOP_NAME') . ' Order #' . $orderId,
            'custodyMode' => $custodyMode,
            'returnUrl'   => $returnUrl,
            'cancelUrl'   => $cancelUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => [
                'email' => (string) $customer->email,
                'name'  => trim((string) $customer->firstname . ' ' . (string) $customer->lastname),
            ],
            'metadata'    => [
                'platform'      => 'prestashop',
                'pluginVersion' => (string) $this->module->version,
            ],
        ];

        try {
            $client   = $this->module->getApiClient();
            $response = $client->createInvoice($payload);
            if (empty($response['invoice']['checkoutUrl'])) {
                throw new RuntimeException('OxPay API did not return a checkoutUrl.');
            }

            $inv         = $response['invoice'];
            $invoiceCode = isset($inv['invoiceCode']) ? (string) $inv['invoiceCode'] : '';
            $checkoutUrl = (string) $inv['checkoutUrl'];
            $now         = date('Y-m-d H:i:s');

            Db::getInstance()->insert('oxpay_transactions', [
                'id_cart'      => (int) $cart->id,
                'id_order'     => $orderId,
                'invoice_code' => pSQL($invoiceCode),
                'status'       => 'PENDING',
                'tx_hash'      => '',
                'date_add'     => $now,
                'date_upd'     => $now,
            ]);

            Tools::redirect($checkoutUrl);
        } catch (Exception $e) {
            $this->errors[] = $this->module->l('OxPay error: ') . $e->getMessage();
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
        }
    }
}
