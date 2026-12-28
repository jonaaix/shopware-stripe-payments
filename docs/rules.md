# Rules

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
- An inquiry is not a chargeback yet and does not trigger flows, see [Refunds and chargebacks](refunds-and-chargebacks.md).
- A chargeback triggers flows when it starts and when the money comes back, not when the bank merely starts its review.
