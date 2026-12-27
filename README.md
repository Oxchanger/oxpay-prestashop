# OxPay Crypto Payment Gateway for PrestaShop 8 & 9

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![Telegram Mini App](https://img.shields.io/badge/Telegram-@OxWalletAppBot-229ED9)](https://t.me/OxWalletAppBot/wallet)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Native **PrestaShop 8 & 9** payment module for accepting **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, and BTC** via [OxPay by OxWallet / OxLabs](https://oxwallet.app/oxpay).

## Features

- **Native PrestaShop 8 & 9 Module:** Extends `PaymentModule`, implements `paymentOptions` and `paymentReturn`, and includes a dedicated Back Office configuration form.
- **Non-Custodial or Custodial Mode:** Settle funds directly into your own wallet or use OxPay Merchant Vault.
- **HMAC-SHA256 Verified Webhooks:** Front controller (`module/oxpay/webhook`) verifies `X-OxPay-Signature` and `X-OxPay-Timestamp` with `hash_equals()`, idempotently marks orders paid, records the on-chain `txHash`, notes `PARTIALLY_PAID`, and cancels awaiting orders on `EXPIRED` / `FAILED`.
- **Install-Ready Structure:** Zip the `oxpay/` folder directly to upload via PrestaShop Module Manager.

## Installation

1. Zip the `oxpay/` directory so the archive contains `oxpay/oxpay.php` at its root.
2. In PrestaShop Back Office, go to **Modules -> Module Manager -> Upload a module** and upload `oxpay.zip`.
3. Click **Configure** and enter your **API Key (`X-OxPay-Key`)** and **Webhook Secret** from [OxWallet Merchant Hub](https://oxwallet.app/oxpay).
4. Copy the displayed **Webhook URL** (`https://yourstore.com/module/oxpay/webhook`) into OxWallet Merchant Hub and click **Test Webhook**.

## Links

- **OxPay Merchant Hub:** https://oxwallet.app/oxpay
- **Telegram Mini App:** https://t.me/OxWalletAppBot/wallet
- **GitHub Repository:** https://github.com/Oxchanger/oxpay-prestashop

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_prestashop)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_prestashop)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_prestashop)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_prestashop)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).
