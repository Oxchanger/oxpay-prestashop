<?php
/**
 * Front controller handling customer redirect return/cancel from OxPay hosted checkout.
 *
 * @author    OxWallet / OxLabs
 * @copyright 2026 OxWallet / OxLabs
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OxpayReturnModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    public function initContent()
    {
        $action  = Tools::getValue('action', '');
        $orderId = (int) Tools::getValue('id_order', 0);
        $cartId  = (int) Tools::getValue('id_cart', 0);
        $key     = (string) Tools::getValue('key', '');

        if ('cancel' === $action) {
            if ($orderId > 0) {
                $order           = new Order($orderId);
                $awaitingStateId = (int) Configuration::get('OXPAY_OS_AWAITING');
                if (
                    Validate::isLoadedObject($order)
                    && $order->secure_key === $key
                    && (int) $order->current_state === $awaitingStateId
                ) {
                    $history           = new OrderHistory();
                    $history->id_order = (int) $order->id;
                    $history->changeIdOrderState((int) Configuration::get('PS_OS_CANCELED'), (int) $order->id);
                    $history->addWithemail(false);
                }
            }

            Tools::redirect($this->context->link->getPageLink('order', true));
            return;
        }

        if ($orderId > 0) {
            $order = new Order($orderId);
            if (Validate::isLoadedObject($order) && $order->secure_key === $key) {
                if ($cartId <= 0) {
                    $cartId = (int) $order->id_cart;
                }
                Tools::redirect(
                    'index.php?controller=order-confirmation&id_cart=' . (int) $cartId
                    . '&id_module=' . (int) $this->module->id
                    . '&id_order=' . (int) $order->id
                    . '&key=' . urlencode($order->secure_key)
                );
                return;
            }
        }

        Tools::redirect($this->context->link->getPageLink('history', true));
    }
}
