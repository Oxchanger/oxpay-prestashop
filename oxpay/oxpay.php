<?php
/**
 * OxPay Crypto Payment Gateway module for PrestaShop 8 & 9.
 *
 * @author    OxWallet / OxLabs
 * @copyright 2026 OxWallet / OxLabs
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

require_once __DIR__ . '/classes/OxPayClient.php';

class Oxpay extends PaymentModule
{
    public function __construct()
    {
        $this->name                   = 'oxpay';
        $this->tab                    = 'payments_gateways';
        $this->version                = '1.0.0';
        $this->author                 = 'OxWallet / OxLabs';
        $this->need_instance          = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->bootstrap              = true;
        $this->controllers            = ['payment', 'webhook', 'return'];
        $this->currencies             = true;
        $this->currencies_mode        = 'checkbox';

        parent::__construct();

        $this->displayName = $this->l('OxPay Crypto Payment Gateway');
        $this->description = $this->l('Accept USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, and BTC via OxPay (Non-Custodial Direct Wallet or Custodial Vault).');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall the OxPay Crypto Payment Gateway module?');
    }

    /**
     * Install module configuration, database table, order state, and hooks.
     *
     * @return bool
     */
    public function install()
    {
        return parent::install()
            && $this->installDb()
            && $this->installOrderState()
            && Configuration::updateValue('OXPAY_API_URL', 'https://oxwallet.app')
            && Configuration::updateValue('OXPAY_API_KEY', '')
            && Configuration::updateValue('OXPAY_WEBHOOK_SECRET', '')
            && Configuration::updateValue('OXPAY_CUSTODY_MODE', '')
            && Configuration::updateValue('OXPAY_TITLE', 'Pay with Crypto (USDT, TON, BTC, SOL)')
            && Configuration::updateValue('OXPAY_REPLAY_PROTECTION', '1')
            && $this->registerHook('paymentOptions')
            && $this->registerHook('paymentReturn');
    }

    /**
     * Uninstall module configuration and table.
     *
     * @return bool
     */
    public function uninstall()
    {
        return parent::uninstall()
            && Configuration::deleteByName('OXPAY_API_URL')
            && Configuration::deleteByName('OXPAY_API_KEY')
            && Configuration::deleteByName('OXPAY_WEBHOOK_SECRET')
            && Configuration::deleteByName('OXPAY_CUSTODY_MODE')
            && Configuration::deleteByName('OXPAY_TITLE')
            && Configuration::deleteByName('OXPAY_REPLAY_PROTECTION')
            && $this->uninstallDb();
    }

    /**
     * Create transaction mapping table.
     *
     * @return bool
     */
    protected function installDb()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'oxpay_transactions` (
            `id_oxpay_transaction` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_cart` INT(11) UNSIGNED NOT NULL,
            `id_order` INT(11) UNSIGNED NOT NULL DEFAULT 0,
            `invoice_code` VARCHAR(128) NOT NULL DEFAULT "",
            `status` VARCHAR(32) NOT NULL DEFAULT "PENDING",
            `tx_hash` VARCHAR(255) NOT NULL DEFAULT "",
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_oxpay_transaction`),
            KEY `idx_order` (`id_order`),
            KEY `idx_invoice_code` (`invoice_code`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

        return (bool) Db::getInstance()->execute($sql);
    }

    /**
     * Drop transaction mapping table on uninstall.
     *
     * @return bool
     */
    protected function uninstallDb()
    {
        $sql = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'oxpay_transactions`';
        return (bool) Db::getInstance()->execute($sql);
    }

    /**
     * Ensure custom "Awaiting OxPay Crypto Payment" order state exists.
     *
     * @return bool
     */
    protected function installOrderState()
    {
        $existingId = (int) Configuration::get('OXPAY_OS_AWAITING');
        if ($existingId > 0 && Validate::isLoadedObject(new OrderState($existingId))) {
            return true;
        }

        $orderState              = new OrderState();
        $orderState->send_email  = false;
        $orderState->module_name = $this->name;
        $orderState->invoice     = false;
        $orderState->color       = '#7C3AED';
        $orderState->unremovable = false;
        $orderState->logable     = false;
        $orderState->delivery    = false;
        $orderState->hidden      = false;
        $orderState->paid        = false;
        $orderState->name        = [];

        foreach (Language::getLanguages(false) as $lang) {
            $orderState->name[(int) $lang['id_lang']] = 'Awaiting OxPay Crypto Payment';
        }

        if ($orderState->add()) {
            Configuration::updateValue('OXPAY_OS_AWAITING', (int) $orderState->id);
            return true;
        }

        return false;
    }

    /**
     * Instantiate the OxPay API client using stored module settings.
     *
     * @return OxPayClient
     */
    public function getApiClient()
    {
        $apiUrl = (string) Configuration::get('OXPAY_API_URL');
        $apiKey = (string) Configuration::get('OXPAY_API_KEY');
        return new OxPayClient($apiUrl ?: 'https://oxwallet.app', $apiKey);
    }

    /**
     * Back-office configuration page.
     *
     * @return string
     */
    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitOxpayModule')) {
            $apiUrl           = trim((string) Tools::getValue('OXPAY_API_URL', 'https://oxwallet.app'));
            $apiKey           = trim((string) Tools::getValue('OXPAY_API_KEY', ''));
            $webhookSecret    = trim((string) Tools::getValue('OXPAY_WEBHOOK_SECRET', ''));
            $custodyMode      = trim((string) Tools::getValue('OXPAY_CUSTODY_MODE', ''));
            $title            = trim((string) Tools::getValue('OXPAY_TITLE', 'Pay with Crypto (USDT, TON, BTC, SOL)'));
            $replayProtection = Tools::getValue('OXPAY_REPLAY_PROTECTION') ? '1' : '0';

            if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
                $custodyMode = '';
            }

            if ('' === $apiUrl || !filter_var($apiUrl, FILTER_VALIDATE_URL)) {
                $output .= $this->displayError($this->l('Please enter a valid OxPay API Base URL.'));
            } else {
                Configuration::updateValue('OXPAY_API_URL', rtrim($apiUrl, '/'));
                if ('' !== $apiKey) {
                    Configuration::updateValue('OXPAY_API_KEY', $apiKey);
                }
                if ('' !== $webhookSecret) {
                    Configuration::updateValue('OXPAY_WEBHOOK_SECRET', $webhookSecret);
                }
                Configuration::updateValue('OXPAY_CUSTODY_MODE', $custodyMode);
                Configuration::updateValue('OXPAY_TITLE', $title ?: 'Pay with Crypto (USDT, TON, BTC, SOL)');
                Configuration::updateValue('OXPAY_REPLAY_PROTECTION', $replayProtection);

                $output .= $this->displayConfirmation($this->l('OxPay settings saved successfully.'));
            }
        }

        return $output . $this->renderConfigForm();
    }

    /**
     * Build the PrestaShop HelperForm for back-office settings.
     *
     * @return string
     */
    protected function renderConfigForm()
    {
        $webhookUrl = $this->context->link->getModuleLink($this->name, 'webhook', [], true);

        $fieldsForm = [
            'form' => [
                'legend' => [
                    'title' => $this->l('OxPay Crypto Gateway Configuration'),
                    'icon'  => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type'  => 'text',
                        'label' => $this->l('Checkout Title'),
                        'name'  => 'OXPAY_TITLE',
                        'desc'  => $this->l('Payment option title displayed on the checkout page.'),
                    ],
                    [
                        'type'     => 'text',
                        'label'    => $this->l('OxPay API Base URL'),
                        'name'     => 'OXPAY_API_URL',
                        'required' => true,
                        'desc'     => $this->l('Default: https://oxwallet.app'),
                    ],
                    [
                        'type'     => 'text',
                        'label'    => $this->l('OxPay API Key (X-OxPay-Key)'),
                        'name'     => 'OXPAY_API_KEY',
                        'required' => true,
                        'desc'     => $this->l('Paste your Live (oxp_live_...) or Sandbox (oxp_test_...) key from OxWallet Merchant Hub (https://oxwallet.app/oxpay).'),
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Webhook Secret (HMAC-SHA256)'),
                        'name'  => 'OXPAY_WEBHOOK_SECRET',
                        'desc'  => $this->l('Configure your OxPay Webhook URL as: ') . $webhookUrl,
                    ],
                    [
                        'type'    => 'select',
                        'label'   => $this->l('Custody Mode Override'),
                        'name'    => 'OXPAY_CUSTODY_MODE',
                        'options' => [
                            'query' => [
                                ['id' => '', 'name' => $this->l('Use Store Default')],
                                ['id' => 'non_custodial', 'name' => $this->l('Non-Custodial (Direct to Merchant Wallet)')],
                                ['id' => 'custodial', 'name' => $this->l('Custodial (OxPay Merchant Vault)')],
                            ],
                            'id'   => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type'    => 'switch',
                        'label'   => $this->l('Webhook Replay Protection'),
                        'name'    => 'OXPAY_REPLAY_PROTECTION',
                        'is_bool' => true,
                        'desc'    => $this->l('Reject incoming webhooks whose X-OxPay-Timestamp is older than 5 minutes.'),
                        'values'  => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Enabled')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('Disabled')],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];

        $helper                           = new HelperForm();
        $helper->show_toolbar             = false;
        $helper->table                    = $this->table;
        $helper->module                   = $this;
        $helper->default_form_language    = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->identifier               = $this->identifier;
        $helper->submit_action            = 'submitOxpayModule';
        $helper->currentIndex             = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;
        $helper->token                    = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => [
                'OXPAY_TITLE'             => (string) Configuration::get('OXPAY_TITLE'),
                'OXPAY_API_URL'           => (string) Configuration::get('OXPAY_API_URL'),
                'OXPAY_API_KEY'           => (string) Configuration::get('OXPAY_API_KEY'),
                'OXPAY_WEBHOOK_SECRET'    => (string) Configuration::get('OXPAY_WEBHOOK_SECRET'),
                'OXPAY_CUSTODY_MODE'      => (string) Configuration::get('OXPAY_CUSTODY_MODE'),
                'OXPAY_REPLAY_PROTECTION' => (int) Configuration::get('OXPAY_REPLAY_PROTECTION'),
            ],
            'languages'    => $this->context->controller->getLanguages(),
            'id_language'  => $this->context->language->id,
        ];

        return $helper->generateForm([$fieldsForm]);
    }

    /**
     * Present OxPay as a checkout payment option.
     *
     * @param array $params
     * @return array
     */
    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return [];
        }

        if ('' === trim((string) Configuration::get('OXPAY_API_KEY'))) {
            return [];
        }

        $title = (string) Configuration::get('OXPAY_TITLE');
        if ('' === $title) {
            $title = 'Pay with Crypto (USDT, TON, BTC, SOL)';
        }

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($title)
            ->setAction($this->context->link->getModuleLink($this->name, 'payment', [], true))
            ->setAdditionalInformation($this->fetch('module:oxpay/views/templates/front/payment_infos.tpl'));

        return [$option];
    }

    /**
     * Render confirmation details on the order confirmation page.
     *
     * @param array $params
     * @return string
     */
    public function hookPaymentReturn($params)
    {
        if (!$this->active || empty($params['order'])) {
            return '';
        }

        /** @var Order $order */
        $order = $params['order'];
        $row   = Db::getInstance()->getRow(
            'SELECT `invoice_code`, `status`, `tx_hash` FROM `' . _DB_PREFIX_ . 'oxpay_transactions` WHERE `id_order` = ' . (int) $order->id . ' ORDER BY `id_oxpay_transaction` DESC'
        );

        $this->smarty->assign([
            'oxpay_order_reference' => $order->reference,
            'oxpay_invoice_code'    => is_array($row) ? (string) $row['invoice_code'] : '',
            'oxpay_status'          => is_array($row) ? (string) $row['status'] : 'PENDING',
            'oxpay_tx_hash'         => is_array($row) ? (string) $row['tx_hash'] : '',
        ]);

        return $this->fetch('module:oxpay/views/templates/hook/payment_return.tpl');
    }
}
