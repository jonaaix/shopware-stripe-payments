# Refunds and chargebacks

## Refunds

Refund a payment in the details of its order, or in Stripe. A partial refund sets the order to "refunded (partially)", only
a full one to "refunded". The plugin also allows to reopen a refunded payment, which Shopware does not.

- Refunding needs its own permission, **Refund Stripe payments**, among the additional permissions of a role.
- Repeating a refund whose answer was lost does not refund twice. If somebody else refunded in the meantime, nothing is
  refunded until you have seen the new amount.
- The order lists every refund with its state. When a bank returns the money, the refund is shown as failed and the order goes
  back to "paid" without a mail. The customer then has to get the money in another way.
- For bank transfers, Konbini and PromptPay, Stripe asks the customer for missing bank details by mail.
- Boleto and OXXO payments cannot be refunded, neither can payments with an open or lost dispute.

## Inquiries and chargebacks

Klarna and some banks first ask before they take money back. Klarna does so for almost every case, even for an announced return.

- During an inquiry the order stays "paid" and the customer gets no mail. The payment in the order shows **Inquiry**, and a
  refund settles it. Stripe notifies you about new inquiries.
- When the inquiry becomes a chargeback, the order changes to "chargeback" and can no longer be refunded.

## When money and order do not match

- An order that costs more than what was paid becomes "paid (partially)". So does a bank transfer of which only a part arrived.
- When an order already holds a payment that no longer fits, for example after it got more expensive, the customer is not
  charged again. The shop asks them to get in touch, and the reason is in the log.
- When an answer from Stripe is lost, the customer can pay again after five minutes, once it is certain that the first
  attempt did not go through.
- Open payments are closed when the customer chooses another payment method or the order is cancelled.
- A bank transfer can still arrive afterwards. The order then shows it as paid without mailing the customer, and you can refund
  it there. The order itself stays cancelled. If only a part arrives, return it in Stripe.
- When a customer transfers too much or twice, Stripe keeps the rest as a balance of the customer. The order shows the amount
  until you return it in Stripe.
