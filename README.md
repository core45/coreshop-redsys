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
