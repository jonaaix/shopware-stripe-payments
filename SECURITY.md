# Security

## Reporting a vulnerability

Please report vulnerabilities through a private security advisory of the repository, not through a public issue.

## How the plugin protects payments

- Card and bank details go from the browser straight to Stripe. They never reach the shop.
- Secret keys and webhook secrets are encrypted with a key derived from `APP_SECRET` and never sent to the browser.
- Webhooks are only accepted with a valid signature that is at most five minutes old. Their content is never trusted: every
  event makes the shop read the payment from Stripe again.
- The amount is always taken from the order in the database.
- Every payment is stored before Stripe is called and sent with an idempotency key, so a lost answer cannot charge twice.
