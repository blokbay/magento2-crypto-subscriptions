# Blokbay Crypto Subscriptions – Decentralized USDT & USDC Payments for Magento 2

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**All Blokbay crypto payment plugins and guides: https://blokbay.com/crypto-payment-gateway#plugins**

Sell weekly, monthly or yearly subscriptions paid in crypto: USDT, USDC, ETH, BTC and SOL. Every renewal goes from the customer straight to your wallet, the moment it is paid; Blokbay never holds the funds, no documents are needed and the fee is a fixed 1% per payment, with no monthly cost.

Nothing is ever taken from the customer's wallet automatically and no new smart contract is involved: at each renewal the module creates a renewal order and emails a **Pay now** link that always opens a valid Blokbay payment.

Package `blokbay/module-crypto-subscriptions`, module `Blokbay_Subscriptions`, license MIT (see LICENSE.txt). Requires the Blokbay payment module `blokbay/module-payment` (1.2 or later), which holds the keys and the webhook.

## Install
Composer: `composer require blokbay/module-crypto-subscriptions`, or copy this folder to `app/code/Blokbay/Subscriptions` (with `Blokbay/Payment` next to it). Then:

    bin/magento module:enable Blokbay_Subscriptions
    bin/magento setup:upgrade
    bin/magento setup:di:compile
    bin/magento cache:flush

The Magento cron must run (the renewal check runs every hour).

## Configure
1. Connect your store in the payment method **Crypto (Blokbay)** with one click (**Connect with Blokbay**, or the wallet-only start; keys and webhook URL are set up for you, or paste them by hand under Advanced settings; webhook URL `https://your-store/blokbay/webhook/index`). One webhook URL serves all Blokbay modules.
2. Stores > Configuration > Blokbay > **Crypto subscriptions**: days before the due date to send the renewal (default 3), reminders after the due date (default 0,3), grace period (default 7 days), days from the suspension to the expiry (default 14), email sender and templates.
3. Edit a simple, virtual or downloadable product, group **Blokbay Crypto Subscription**: *Sell as a crypto subscription* = Yes, billing period (week, month, year) and number of payments (0 = until cancelled). The product page shows the terms.

## How it works
- A cart with a subscription can be paid only with Blokbay and needs a customer account (no guest checkout).
- When the first order is paid (webhook of the payment module), one subscription starts for each product in subscription. Months keep the day of the first payment (31 January, 28/29 February, 31 March).
- Before each due date the hourly check places a renewal order (same product, quantity, price, addresses and shipping method; stock is not taken again) and emails the Pay now link (`blokbaysubs/pay/index`, signed, works without logging in). If a Blokbay payment link expires, the renewal order stays open and the next click creates a new payment.
- Unpaid: reminders, then *Suspended* after the grace period, then *Expired* (renewal order cancelled). Paid while suspended: reactivated from the payment date. Paid without webhook: the hourly check asks the API.
- My account > **Crypto subscriptions**: status, next payment, Pay now, cancel (active until the end of the period already paid).
- Sales > **Crypto subscriptions**: grid with filters, export and mass cancel.
- Command line: `bin/magento blokbay:subscriptions:run [--time=<unix>] [--subscription=<id>]`.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Changelog
- 1.1.0: Blokbay account status (keys, wallet, payment notifications, last payment) at the top of the settings, with a link to the "Crypto (Blokbay)" payment method where "Connect with Blokbay" (or the wallet-only start) is done once for the whole store; requires the Blokbay payment module 1.3.
- 1.0.0: first version.
