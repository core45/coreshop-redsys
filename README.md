# core45/coreshop-redsys

RedSys payment gateway for Coreshop (payment method ID 5).

Spanish payment gateway commonly used for credit/debit card payments. Redirects
the customer to RedSys' secure payment page and marks the order paid via the
shared `MarkOrderAsPaid` action from `core45/coreshop-payments-core` once RedSys
confirms the transaction.

## Routes

| Method | URI | Name | Purpose |
|---|---|---|---|
| GET | `/redsys-redirect` | `redsys.redirect` | Auto-submitting form that hands the customer off to RedSys |
| GET | `/redsys/ok` | `redsys.response.ok` | Authorised return — verifies the signature, then completes the payment |
| GET | `/redsys/ko` | `redsys.response.ko` | Declined/cancelled return — releases the stock reservation |
| GET | `/redsys/notification` | `redsys.response.notification` | Server-to-server notification URL; currently a no-op |

All four run in the `web` middleware group. This is not optional:
`RedSysPaymentMethod::processPayment()` puts the signed form parameters into the
session, and `RedSysController::redirect()` pulls them back out with
`session()->pull()` on the very next request. Routes loaded via
`loadRoutesFrom()` carry no middleware unless wrapped explicitly — without `web`
the session is never started and `redirect()` submits an empty form.

## Installation

Depends on `core45/coreshop-payments-core`.

```bash
composer require core45/coreshop-redsys
php artisan vendor:publish --tag=redsys-config   # only to override defaults
php artisan shield:generate                      # permissions for the package's resources
php artisan filament:optimize-clear              # if this environment caches panel components
```

```dotenv
REDSYS_ENABLED=false
REDSYS_MERCHANT_CODE=
REDSYS_TERMINAL=1
REDSYS_SECRET_KEY=
REDSYS_PATH=https://sis-t.redsys.es:25443/sis/realizarPago
```

`REDSYS_PATH`'s default is RedSys' **test** endpoint. Production is
`https://sis.redsys.es/sis/realizarPago` — there is no separate sandbox boolean;
switching environments means changing this URL. There is also no `currency` key
(currency comes from `$order->currency_iso4217_code`) and no `transaction_type`
key (hardcoded `'0'` in `RedSysPaymentMethod`).

### Verifying the install

- `php artisan route:list --path=redsys` should show `redsys.redirect`,
  `redsys.response.ok`, `redsys.response.ko` and `redsys.response.notification`, all
  `GET` and all in the `web` middleware group.
- `php artisan config:show redsys` should reflect the four env vars above.
- RedSys should appear as a payment method at checkout once `REDSYS_ENABLED=true` and
  the registry's `active` flag picks it up (see Configuration below).

## RedSys merchant setup

What must be configured on the RedSys side, not where to click — confirm the exact
click-path with your acquiring bank / in the current panel:

| Credential | `.env` variable | Config key |
|---|---|---|
| Merchant code | `REDSYS_MERCHANT_CODE` | `ds_merchantcode` |
| Terminal number | `REDSYS_TERMINAL` (default `1`) | `ds_merchant_terminal` |
| Secret signing key (SHA-256) | `REDSYS_SECRET_KEY` | `clave_sha256` |
| Gateway endpoint | `REDSYS_PATH` | `path` |

`REDSYS_SECRET_KEY` is the merchant's SHA-256 signing key, used both to sign the
outgoing form (`DS_MERCHANT_MERCHANTCODE`/`DS_MERCHANT_TERMINAL` submitted alongside
it) and to verify RedSys' return. Moving to production means switching `REDSYS_PATH`
(see above); whether test and production also require separate merchant
code/terminal/key values is not established in this codebase — confirm with your
acquiring bank / in the current panel.

### What confirms a payment

**`/redsys/notification` is currently a no-op** — `RedSysController::notification()`
has no body (`src/Http/Controllers/RedSysController.php`). Confirmation therefore
depends entirely on the customer's browser returning to `/redsys/ok`: RedSys posts the
signed transaction data there, `verifiedTransactionData()` checks it, and
`Ds_Response == '0000'` calls `MarkOrderAsPaid`. An abandoned tab after a successful
card charge leaves the order unconfirmed. Do not register the notification URL in the
RedSys panel believing it confirms orders — confirm with your acquiring bank / in the
current panel whether a working server-to-server callback is expected, and if so, wire
it before relying on it.

### Signature verification on return

`/redsys/ok` and `/redsys/ko` both run requests through
`RedSysController::verifiedTransactionData()`: it rejects an empty configured secret,
an empty presented signature, and an empty order number (RedSys' 3DES key-diversification
degenerates to the empty string for an empty order number, which would otherwise let an
attacker forge a valid signature with no credentials), then recomputes the expected
signature with `RedsysAPI::createMerchantSignatureNotif()` and compares it with
`hash_equals()`. See the method's docblock for the full reasoning.

## Payment flow

1. `RedSysPaymentMethod::processPayment()` signs the request (amount `$order->total` in
   minor units, currency `$order->currency_iso4217_code`, falling back to 978/EUR,
   transaction type `0`, consumer language `2`, terminal and merchant code from config),
   keeps the signed form in the session and redirects to `redsys.redirect`.
2. `redsys.redirect` auto-submits the form to `REDSYS_PATH`.
3. RedSys sends the customer back to `/redsys/ok` or `/redsys/ko` with
   `Ds_MerchantParameters` and `Ds_Signature`. `/redsys/ok` with `Ds_Response` equal to `0000`
   (a loose `==` comparison, as in the controller) marks the order paid via `MarkOrderAsPaid` (gateway name `RedSys`); any other response
   code, or `/redsys/ko`, stores the transaction data on the order and dispatches
   `PaymentFailed`, which releases the stock reservation. A failed or cancelled callback
   never un-pays an order that was already paid.
4. A failed signature check redirects to the checkout failure route (`ko`) or the
   welcome page with an error alert (`ok`).

The order is looked up by `payment_gateway_order_id` equal to `Ds_Order`.

## Host duties

- `core45/coreshop-payments-core` and its Order model, with `payment_gateway_order_id`
  already set when `processPayment()` runs. RedSys restricts the order number format (confirm
  the current rule with your acquiring bank) and the package sends the stored value
  unchanged, so the host must generate a valid one.
- Checkout routes `front.page.welcome`, `front.checkout.payment.failed` and
  `front.checkout.payment.success`.
- A `web`-group session driver that survives the redirect (see Routes).
- Using the registry's `active` flag, not the routes, to enable or disable the gateway.

## Troubleshooting

- **Blank form or nothing submitted at `/redsys-redirect`.** The session was lost between
  `processPayment()` and the redirect (missing `web` group, cookie problem, redirect taking
  a different domain).
- **`Transaction Error` alert after paying.** The returned signature did not verify:
  wrong `REDSYS_SECRET_KEY` for the endpoint in `REDSYS_PATH`, or an empty key or order
  number.
- **Gateway rejects the request.** Check `REDSYS_MERCHANT_CODE`, `REDSYS_TERMINAL`,
  that the amount is in minor units and the order number meets RedSys' format.

## Privacy

Sent to RedSys: the amount, currency, order number, merchant code, terminal, transaction type,
consumer language and the notification, OK and KO URLs.
The package sends no customer name, email or address. The secret key is never logged.

## Vendored code

`src/Services/RedsysAPI.php` is RedSys' own sample integration class, moved
verbatim apart from its namespace. Its license header is preserved as shipped by
Redsys Servicios de Procesamiento, S.L. and must not be altered.

## Configuration

`config/redsys.php` supplies `ds_merchantcode`, `ds_merchant_terminal`,
`clave_sha256` and `path` — renaming any of these breaks the gateway, because the
call sites in `RedSysPaymentMethod` and `RedSysController` use these exact string
keys. `active` and `show_on_frontend` are read by `RedSysServiceProvider` when
registering the method with the payment registry. Host entries in
`config/payment-methods.php` override them per key.

Environment flags: `REDSYS_ENABLED`, `REDSYS_MERCHANT_CODE`, `REDSYS_TERMINAL`,
`REDSYS_SECRET_KEY`, `REDSYS_PATH`.

## License

BSD-2-Clause. See `LICENSE`. (The vendored `RedsysAPI` class carries its own
license notice, reproduced in its file header.)
