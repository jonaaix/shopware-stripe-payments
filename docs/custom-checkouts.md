# Custom checkouts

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
