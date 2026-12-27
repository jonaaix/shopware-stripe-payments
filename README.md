# Stripe Payments for Shopware 6

Open source Stripe payments for Shopware 6.7, without the Shopware Store and without a service in between.
Your shop talks to Stripe directly.

- **Real names.** Every Stripe payment method is its own payment method in Shopware: "SEPA Direct Debit", "Klarna", "iDEAL | Wero".
- **Shopware's checkout stays.** Card and bank details are entered on the confirm page. Stripe Checkout is not used.
- **Apple Pay, Google Pay and Link** in the same checkout, shown only on devices that support them.
- **One Stripe account per sales channel**, or one for all of them.
- **Payment details in the order**: card, fee, net amount, refunds, fraud risk.
- **All transactions in one list** under **Orders > Stripe**: payments, refunds, chargebacks, fees and payouts, linked to their orders.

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

### Apple Pay, Google Pay and Link

They need https and a domain that is registered with Stripe. The plugin registers the domains of a sales channel when it
is assigned to an account and when one of the methods is switched on. After adding a domain, refresh the account.

### Mails

Customers get no mail while they are still paying. The mail of the state "paid" is only sent when the money arrives later,
for example by direct debit or bank transfer, when an earlier attempt failed or was cancelled, or when the order contains
downloads.

### Refunds

A partial refund sets the order to "refunded (partially)", only a full one to "refunded". The plugin also allows to reopen
a refunded payment, which Shopware does not.

### When money and order do not match

- An order that costs more than what was paid becomes "paid (partially)". So does a bank transfer of which only a part arrived.
- When an order already holds a payment that no longer fits, for example after it got more expensive, the customer is not
  charged again. The shop asks them to get in touch, and the reason is in the log.
- When an answer from Stripe is lost, the customer can pay again after five minutes, once it is certain that the first
  attempt did not go through.
- Open payments are closed when the customer chooses another payment method or the order is cancelled.

### Restricted keys

A restricted key (`rk_...`) works too. It needs write access to PaymentIntents, Customers, Webhook Endpoints and Payment
Method Domains, and read access to Charges, Balance Transactions, Refunds, Payouts, Disputes, Events and Payment Method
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

MIT
