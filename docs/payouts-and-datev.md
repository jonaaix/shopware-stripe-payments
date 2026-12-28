# Payouts and DATEV export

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
