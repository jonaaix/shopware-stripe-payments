> [!WARNING]
> **Work in progress.** The plugin is still being tested. Please do not use it in a live shop yet.

<p align="center">
  <img src="website/logo.svg" alt="" width="88">
</p>

<h1 align="center">Stripe Payments for Shopware 6</h1>

<p align="center">
  Refund part of an order, see the orders in every payout, hand your tax advisor a DATEV file.<br>
  Free, open source and directly connected to Stripe.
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

## What works better than with the official Stripe app

Both are free and use your Stripe account. You notice the difference in daily work.

| | This plugin | Official Stripe app |
|---|---|---|
| **Partial refunds** | Any amount, right in the order | Always the full amount, [according to its guide](https://docs.stripe.com/use-stripe-apps/shopware6/user-guide) |
| **Payouts** | Broken down to the single order, with fees | Not mentioned in its guide |
| **DATEV export** | One finished booking batch per month | Not mentioned in its guide |
| **Payment methods in Shopware** | One by one, each with its own name and rules | A single one for all: "Pay with Stripe" |
| **Rules for risk and chargebacks** | 20 conditions in the Rule Builder | Not mentioned in its guide |
| **Connection to Stripe** | Directly from your shop | Through the server of the app |

The official app is the better choice if your shop runs in the Shopware cloud or on a version before 6.7, if you want to charge
only when you ship, or if you need support from Stripe.

<sub>As of 28 December 2026, official app 1.5.1. Sources: [Stripe's guide](https://docs.stripe.com/use-stripe-apps/shopware6/user-guide),
[setup](https://docs.stripe.com/use-stripe-apps/shopware6/configuration), [Shopware Store](https://store.shopware.com/en/strip68410137126f/stripe.html).</sub>

## DATEV export: one month of Stripe, one file for your tax advisor

Choose the month, export, send it on. Every payment, refund, chargeback, fee and payout is already a finished booking.

| Date | Amount | D/C | Account | Contra account | Belegfeld 1 | Booking text |
|---|--:|---|---|---|---|---|
| 22.12. | 24,90 | H | 1361 | 10000 | RE-2231 | 10231 / RE-2231, Erstattung, Auszahlung 28.12.2026 |
| 23.12. | 83,90 | S | 1361 | 10000 | RE-2248 | 10248 / RE-2248, Auszahlung 28.12.2026 |
| 23.12. | 1,51 | H | 1361 | 4970 | RE-2248 | 10248 / RE-2248, Stripe-Gebühr, Auszahlung 28.12.2026 |
| 28.12. | 443,24 | H | 1361 | 1360 | | Stripe-Auszahlung 28.12.2026 |

- **Every payment finds its invoice.** The invoice number is in Belegfeld 1, so your tax advisor can match open items without asking you.
- **Fees stand on their own.** Every Stripe fee is a booking of its own instead of vanishing in a lump sum.
- **Accounts as your tax advisor wants them.** SKR 03, SKR 04 or your own numbers, entered once.

The file is an EXTF booking batch, format 700, for transactions in euros. Revenue and VAT still come from your invoices. It was
checked field by field against the format DATEV publishes, but not imported into DATEV yet.
[More about payouts and the DATEV export](docs/payouts-and-datev.md)

<img src="website/images/en/datev.webp" alt="DATEV settings with consultant and client number, chart of accounts, open items and accounts" width="720">

## See which orders are in a payout

Stripe sends you one sum, and the bank statement does not say what it is for. The plugin lists the orders, fees and refunds in
every payout and checks that they add up to the cent.

<img src="website/images/en/payouts.webp" alt="Payouts of a month, one of them broken down into its orders with fees and invoice numbers">

## Refund without leaving the order

Enter the amount, choose a reason, done. Next to it you see what Stripe charged, what you receive and how high the fraud risk
is. A permission of its own decides who may refund.

<img src="website/images/en/order.webp" alt="Stripe payment in a Shopware order with fee, net amount, fraud risk and a partial refund">

## What else it takes off your hands

- **[Risky orders](docs/rules.md):** 20 conditions and five ready-made rules for the Rule Builder, for example to check an order before it ships.
- **[Late bank transfers](docs/refunds-and-chargebacks.md):** the order shows money that arrives after a cancellation or beyond the amount due.
- **[Questions from the bank](docs/refunds-and-chargebacks.md):** if Klarna or a bank only asks, the order stays paid. Only a real chargeback changes its status.
- **[No confusing mails](docs/configuration.md#mails):** customers who are still in the checkout get no mail about an open or failed payment.
- **[Subscriptions](docs/subscriptions.md):** renewals of Shopware subscriptions are charged automatically, also by SEPA Direct Debit or PayPal.
- **Several Stripe accounts:** one for all sales channels, or one for each of them.
- **Payment methods customers know:** card, PayPal, Klarna, SEPA Direct Debit, Apple Pay, Google Pay and many more. Customers only see what works for their country and currency.

<details>
<summary><strong>More screenshots</strong></summary>

**All transactions in one list**

<img src="website/images/en/transactions.webp" alt="List of all Stripe transactions in the Shopware administration">

**A ready-made rule in the Rule Builder**

<img src="website/images/en/rule.webp" alt="Rule with conditions for fraud risk, country and 3-D Secure">

**Settings**

<img src="website/images/en/settings.webp" alt="Settings with Stripe account, sales channels and payment methods">

</details>

All data in the screenshots and examples is made up.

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

This is an independent project. Stripe is a trademark of Stripe, Inc., Shopware is a trademark of shopware AG, DATEV is a
trademark of DATEV eG. There is no business relationship with any of them.
