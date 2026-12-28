> [!WARNING]
> **Work in progress.** The plugin is still being tested. Please do not use it in a live shop yet.

<p align="center">
  <img src="website/logo.svg" alt="" width="88">
</p>

<h1 align="center">Stripe Payments for Shopware 6</h1>

<p align="center">
  Every Stripe payment method under its real name, right inside the Shopware checkout.<br>
  Refunds from the order, payouts matched to orders, DATEV export.
</p>

<p align="center">
  <a href="https://github.com/jonaaix/shopware-stripe-payments/actions/workflows/tests.yml"><img src="https://github.com/jonaaix/shopware-stripe-payments/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/Shopware-6.7-0870ff?style=flat-square" alt="Shopware 6.7">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4?style=flat-square" alt="PHP 8.2 or later">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL%20v3-0a6b4b?style=flat-square" alt="License GPL v3"></a>
</p>

<p align="center">
  <img src="website/images/en/readme.webp" alt="Shopware checkout on desktop and phone with the card fields of Stripe and further payment methods such as SEPA Direct Debit, PayPal and Klarna" width="860">
</p>

The plugin runs entirely in your shop and talks to Stripe directly. There is no service in between, no additional fee and no
redirect to Stripe Checkout.

## Features

| Feature | What it does |
|---|---|
| **55 payment methods** | Each one is a payment method of its own in Shopware: "SEPA Direct Debit", "Klarna", "iDEAL \| Wero". Customers only see what fits their currency and country. |
| **Apple Pay, Google Pay and Link** | In the same checkout, shown only on devices that support them. |
| **Payment details in the order** | Card, fee, net amount, refunds and fraud risk. |
| **[Refunds](docs/refunds-and-chargebacks.md)** | In full or in part, from the order, with a permission of their own. |
| **[Payouts](docs/payouts-and-datev.md)** | Broken down into their orders, with a check that they add up to the amount on the bank statement. |
| **[DATEV export](docs/payouts-and-datev.md)** | One booking batch per month. Every booking names its order, its invoice and its payout. |
| **[Rule Builder](docs/rules.md)** | 20 conditions and five ready-made rules for fraud risk, chargebacks, declines, cards and more. |
| **[Subscriptions](docs/subscriptions.md)** | Saves the payment method at Stripe and charges renewals without the customer. |
| **Several Stripe accounts** | One per sales channel, or one for all of them. |

## Screenshots

**A payout, broken down into its orders**

<img src="website/images/en/payouts.webp" alt="Payouts of a month, one of them broken down into its orders with fees and invoice numbers">

**The payment in the order**

<img src="website/images/en/order.webp" alt="Stripe payment in a Shopware order with fee, net amount, fraud risk and a partial refund">

<details>
<summary><strong>More screenshots</strong></summary>

**All transactions in one list**

<img src="website/images/en/transactions.webp" alt="List of all Stripe transactions in the Shopware administration">

**A ready-made rule in the Rule Builder**

<img src="website/images/en/rule.webp" alt="Rule with conditions for fraud risk, country and 3-D Secure">

**Settings**

<img src="website/images/en/settings.webp" alt="Settings with Stripe account, sales channels and payment methods">

</details>

All data in the screenshots is made up.

## Requirements

- Shopware 6.7 on your own server or hosting
- PHP 8.2 or later
- A Stripe account

## Installation

Upload `AaixStripePayments.zip` under **Extensions > My extensions** in the administration, then install and activate it.

Or put the plugin into `custom/plugins/AaixStripePayments` and run:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate AaixStripePayments
bin/console cache:clear
```

## Setup

Open **Orders > Stripe** in the administration and switch to the **Settings** tab.

1. Connect a Stripe account with its publishable and secret key.
2. Assign it to your sales channels.
3. Switch on the payment methods you want to offer.

## Documentation

- [Configuration](docs/configuration.md): connection to Stripe, wallets, mails, restricted keys
- [Refunds and chargebacks](docs/refunds-and-chargebacks.md)
- [Payouts and DATEV export](docs/payouts-and-datev.md)
- [Rules](docs/rules.md)
- [Subscriptions](docs/subscriptions.md)
- [Custom checkouts](docs/custom-checkouts.md): use the payment fields in your own storefront

## Security

Card and bank details go from the browser straight to Stripe and never reach the shop. [SECURITY.md](SECURITY.md) describes how
the plugin protects payments and how to report a vulnerability.

## Development

```bash
composer install --no-scripts --no-plugins
vendor/bin/phpunit
```

This builds the installable zip from the committed files. Build the administration first when its sources have changed.

```bash
git archive --format=zip --prefix=AaixStripePayments/ -o AaixStripePayments.zip HEAD
```

The website lives in [`website`](website) and is built with `node website/build.mjs`.

## License

Copyright (C) 2026 Jonas Gnioui

GPL v3 or later, see [LICENSE](LICENSE). You may use, change and share the plugin, also commercially. Whoever passes on a
changed version has to share its source under the same license.

This is an independent project. Stripe is a trademark of Stripe, Inc., Shopware is a trademark of shopware AG. There is no
business relationship with either of them.
