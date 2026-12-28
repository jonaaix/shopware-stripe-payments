# Configuration

## Connection to Stripe

The webhook is registered automatically when `APP_URL` is a public https address. In addition, the shop asks Stripe every
five minutes for events it has missed, such as refunds. This needs Shopware's scheduled tasks to run.

Each sales channel can use an account of its own. Test accounts work the same way as live accounts, so you can try everything
with Stripe's test cards first.

## Apple Pay, Google Pay and Link

They need https and a domain that is registered with Stripe. The plugin registers the domains of a sales channel when it
is assigned to an account and when one of the methods is switched on. After adding a domain, refresh the account.

## Mails

Customers get no mail while they are still paying. The mail of the state "paid" is only sent when the money arrives later,
for example by direct debit or bank transfer, when an earlier attempt failed or was cancelled, or when the order contains
downloads.

## Restricted keys

A restricted key (`rk_...`) works too. It needs write access to PaymentIntents, Refunds, Customers, Webhook Endpoints and
Payment Method Domains, and read access to Charges, Balance Transactions, Payouts, Disputes, Events and Payment Method
Configurations.
