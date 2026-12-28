# Stripe Payments for Shopware 6

Open source Stripe payments for Shopware 6.7, without the Shopware Store and without a service in between.
Your shop talks to Stripe directly.

- **Real names.** Every Stripe payment method is its own payment method in Shopware: "SEPA Direct Debit", "Klarna", "iDEAL | Wero".
- **Shopware's checkout stays.** Card and bank details are entered on the confirm page. Stripe Checkout is not used.
- **Apple Pay, Google Pay and Link** in the same checkout, shown only on devices that support them.
- **One Stripe account per sales channel**, or one for all of them.
- **Payment details in the order**: card, fee, net amount, refunds, fraud risk.
- **Refunds from the order**, in full or in part, with a permission of their own.
- **All transactions in one list** under **Orders > Stripe**: payments, refunds, chargebacks, fees and payouts, linked to their orders.
- **Payouts broken down into their orders**, with a check that they add up to the amount on the bank statement.
- **DATEV export** per month: every booking names its order, its invoice and its payout.
- **Ready for subscriptions**: saves the payment method at Stripe and charges renewals without the customer.
- **20 conditions for the Rule Builder** and five ready-made rules, for fraud risk, chargebacks, declines, cards and more.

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

The webhook is registered automatically when `APP_URL` is a public https address. In addition, the shop asks Stripe every
five minutes for events it has missed, such as refunds. This needs Shopware's scheduled tasks to run.

### DATEV export

Enter the numbers of your tax advisor and the accounts to use under **Settings > DATEV**. Each Stripe account has its own
settings. Then choose a month under **Payouts** and export it.

The file is a DATEV booking batch (`EXTF`, format 700). Payments, refunds, chargebacks, fees and payouts all run through one
account for the Stripe balance, on the day they happened, so each of them is in exactly one month. Every booking carries:

| DATEV field | Content |
|---|---|
| Belegfeld 1 | Invoice or order number, as set |
| Auftragsnummer | Order number |
| Abrechnungsreferenz | Stripe payout |
| Beleginfo | Order number, all invoice numbers, payout with its date, payment |

Good to know:

- Export a month once all of its payments are paid out. The page tells when that is. Before that, bookings say `ohne Auszahlung`.
- Stripe does not tell which payments a manually triggered payout contains. It is booked, but not broken down.
- Payments without an order in this shop are booked on the account for unassigned transactions.
- Only transactions in euros are exported. Revenue and VAT are not part of the file, they come from your invoices.

**Overview** saves the same figures as a table, payout by payout.

### Apple Pay, Google Pay and Link

They need https and a domain that is registered with Stripe. The plugin registers the domains of a sales channel when it
is assigned to an account and when one of the methods is switched on. After adding a domain, refresh the account.

### Mails

Customers get no mail while they are still paying. The mail of the state "paid" is only sent when the money arrives later,
for example by direct debit or bank transfer, when an earlier attempt failed or was cancelled, or when the order contains
downloads.

### Refunds

Refund a payment in the details of its order, or in Stripe. A partial refund sets the order to "refunded (partially)", only
a full one to "refunded". The plugin also allows to reopen a refunded payment, which Shopware does not.

- Refunding needs its own permission, **Refund Stripe payments**, among the additional permissions of a role.
- Repeating a refund whose answer was lost does not refund twice. If somebody else refunded in the meantime, nothing is
  refunded until you have seen the new amount.
- The order lists every refund with its state. When a bank returns the money, the refund is shown as failed and the order goes
  back to "paid" without a mail. The customer then has to get the money in another way.
- For bank transfers, Konbini and PromptPay, Stripe asks the customer for missing bank details by mail.
- Boleto and OXXO payments cannot be refunded, neither can payments with an open or lost dispute.

### Inquiries and chargebacks

Klarna and some banks first ask before they take money back. Klarna does so for almost every case, even for an announced return.

- During an inquiry the order stays "paid" and the customer gets no mail. The payment in the order shows **Inquiry**, and a
  refund settles it. Stripe notifies you about new inquiries.
- When the inquiry becomes a chargeback, the order changes to "chargeback" and can no longer be refunded.

### Rules

The Rule Builder has a group **Stripe**. These conditions work in the checkout, for example to hide a payment method, and in flows:

- Account, test mode, kind of payment method (paid at once, confirmed later, paid later)
- Earlier chargebacks, declined payments and successful payments of the customer

These need a payment and therefore only work in flows:

- Paid with Stripe, fraud risk, state of a chargeback, reason of a decline
- Refunded amount and share, fee and its share
- Card brand, card type, wallet, country of the card or bank, country differs from the billing address, confirmed with 3-D Secure

Five rules are ready to use: **Check before shipping**, **Chargeback needs a response**, **Test order**, **Customer with an
earlier chargeback** and **Regular customer**. Uninstalling the plugin with its data removes those that are not in use.

- When an order is placed, nothing is paid yet. Use conditions about the payment in flows that start with "paid" or later.
- The history of a customer needs an account. Guests have none.
- An inquiry is not a chargeback yet and does not trigger flows, see above.
- A chargeback triggers flows when it starts and when the money comes back, not when the bank merely starts its review.

### Subscriptions

The plugin does not manage subscriptions. It is the payment side for those that do, through Shopware's own interface for
recurring payments, which the Subscriptions of Shopware's commercial plans use.

- The first purchase saves the payment method at Stripe. The shop only remembers which payment belongs to which subscription.
- Renewals are charged without the customer. If the bank insists on an approval or declines, the order becomes "failed" and
  the customer can pay it in their account. Renewals then use the new payment method.
- A subscription checkout only offers Stripe methods that can be charged again: card, Apple Pay, Google Pay, Link, SEPA
  Direct Debit, PayPal, iDEAL, Amazon Pay, Revolut Pay, Cash App Pay, and direct debits in the UK, US, Australia and New Zealand.
- After a chargeback or during an inquiry nothing is charged on its own any more, until the customer has paid an order of the subscription again.
- PayPal has to allow recurring payments for your Stripe account, see the PayPal settings in Stripe.

### When money and order do not match

- An order that costs more than what was paid becomes "paid (partially)". So does a bank transfer of which only a part arrived.
- When an order already holds a payment that no longer fits, for example after it got more expensive, the customer is not
  charged again. The shop asks them to get in touch, and the reason is in the log.
- When an answer from Stripe is lost, the customer can pay again after five minutes, once it is certain that the first
  attempt did not go through.
- Open payments are closed when the customer chooses another payment method or the order is cancelled.

### Restricted keys

A restricted key (`rk_...`) works too. It needs write access to PaymentIntents, Refunds, Customers, Webhook Endpoints and
Payment Method Domains, and read access to Charges, Balance Transactions, Payouts, Disputes, Events and Payment Method
Configurations.

## Own checkouts

A custom storefront can use the payment fields directly:

```js
const fields = await window.AaixStripePayments.mount(container, config, paymentMethodId);
const token = await fields.confirmationToken();
```

Methods with a `wallet` in the config are paid through the wallet's own button instead of the order button:

```js
const wallets = await window.AaixStripePayments.availableWallets(config);
await window.AaixStripePayments.mountWallet(container, config, paymentMethodId, {
    mayPay: () => form.reportValidity(),
    pay: (token) => placeOrder(token),
    fail: (message) => showError(message),
});
```

Hide the methods whose wallet is not in `wallets`.

`config` comes from `Aaix\StripePayments\Checkout\CheckoutConfigProvider`. Send the token with the order in the field
named by `config.fieldName`.

## Development

```bash
phpunit
git archive --format=zip --prefix=AaixStripePayments/ -o AaixStripePayments.zip HEAD
```

The second command builds the installable zip from the committed files. Build the administration first when its sources
have changed.

## License

Copyright (C) 2026 Jonas Gnioui

GPL v3 or later, see [LICENSE](LICENSE). You may use, change and share the plugin, also commercially. Whoever passes on a
changed version has to share its source under the same license.
