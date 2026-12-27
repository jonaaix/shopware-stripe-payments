# Stripe Payments for Shopware 6

Open source Stripe payments for Shopware 6.7, without the Shopware Store and without a service in between.
Your shop talks to Stripe directly.

- **Real names.** Every Stripe payment method is its own payment method in Shopware: "SEPA Direct Debit", "Klarna", "iDEAL | Wero".
- **Shopware's checkout stays.** Card and bank details are entered on the confirm page. Stripe Checkout is not used.
- **One Stripe account per sales channel**, or one for all of them.
- **Payment details in the order**: card, fee, net amount, refunds, fraud risk.

## Installation

Put the plugin into `custom/plugins/AaixStripePayments`, then:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate AaixStripePayments
bin/console cache:clear
```

## Setup

Open **Settings > Extensions > Stripe** in the administration.

1. Connect a Stripe account with its publishable and secret key.
2. Assign it to your sales channels.
3. Switch on the payment methods you want to offer.

The webhook is registered automatically when `APP_URL` is a public https address. In addition, the shop asks Stripe every
five minutes for events it has missed, such as refunds. This needs Shopware's scheduled tasks to run.

### Mails

Customers get no mail while they are still paying. The mail of the state "paid" is only sent when the money arrives later,
for example by direct debit or bank transfer, when an earlier attempt failed or was cancelled, or when the order contains
downloads.

### Refunds

A partial refund sets the order to "refunded (partially)", only a full one to "refunded". The plugin also allows to reopen
a refunded payment, which Shopware does not.

### Restricted keys

A restricted key (`rk_...`) works too. It needs write access to PaymentIntents, Customers and Webhook Endpoints, and read
access to Charges, Balance Transactions, Disputes, Events and Payment Method Configurations.

## Own checkouts

A custom storefront can use the payment fields directly:

```js
const fields = await window.AaixStripePayments.mount(container, config, paymentMethodId);
const token = await fields.confirmationToken();
```

`config` comes from `Aaix\StripePayments\Checkout\CheckoutConfigProvider`. Send the token with the order in the field
named by `config.fieldName`.

## Tests

```bash
phpunit
```

## License

MIT
