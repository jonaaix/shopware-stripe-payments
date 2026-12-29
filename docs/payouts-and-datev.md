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

## Send the file automatically

Under **Settings > DATEV dispatch**, the shop sends the file by e-mail, for example to your tax advisor. Set up to ten
recipients, the interval (daily, weekly, monthly or quarterly), how many days after the period it goes out, and the time. The
time is always German time, as DATEV works with German booking days.

- **Leave enough days** for the last payments to be paid out. Bookings that are not paid out yet say `ohne Auszahlung`.
- **No day is sent twice or left out**, even if you change the interval or the shop was down. Missed periods follow later.
- **One file per calendar month.** A week over the end of a month gets two files in one e-mail.
- **No bookings, no e-mail.** The log still lists the period.
- **The test e-mail** goes to your own address, with the last finished period.
- **The e-mail is in German.** You can edit the text under the mail templates of Shopware, as "Stripe: DATEV dispatch".

The shop needs running scheduled tasks and a working mail server.

### Log

<img src="../website/images/en/dispatch.webp" alt="Log of the DATEV dispatches with period, recipients, number of bookings and status" width="720">

**Orders > Stripe > DATEV dispatch** lists every dispatch with period, recipients, number of bookings and status. The file that was
sent is kept, so you can download it or send it again unchanged.

If an e-mail cannot be sent, the shop tries three times, 15 minutes apart. After that it notifies you in the administration.
"Sent" means that the shop handed the e-mail over to the mail server. Whether it arrived is something only the recipient knows.
