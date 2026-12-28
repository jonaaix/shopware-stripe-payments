# Subscriptions

The plugin does not manage subscriptions. It is the payment side for those that do, through Shopware's own interface for
recurring payments, which the Subscriptions of Shopware's commercial plans use.

- The first purchase saves the payment method at Stripe. The shop only remembers which payment belongs to which subscription.
- Renewals are charged without the customer. If the bank insists on an approval or declines, the order becomes "failed" and
  the customer can pay it in their account. Renewals then use the new payment method.
- A subscription checkout only offers Stripe methods that can be charged again: card, Apple Pay, Google Pay, Link, SEPA
  Direct Debit, PayPal, iDEAL, Amazon Pay, Revolut Pay, Cash App Pay, and direct debits in the UK, US, Australia and New Zealand.
- After a chargeback or during an inquiry nothing is charged on its own any more, until the customer has paid an order of the subscription again.
- PayPal has to allow recurring payments for your Stripe account, see the PayPal settings in Stripe.
