# Changelog

## 1.1.0 - unreleased

- `void()` on Paymob and Kashier: cancel an authorized transaction before it is captured. Paymob calls `POST /api/acceptance/void_refund/void` with the transaction id; Kashier sends `PUT /v3/orders/{orderId}` with `apiOperation: VOID`, addressing the order by its reference.
- New `VoidRequest` and `VoidResult`. `void()` now takes a `VoidRequest` and returns a `VoidResult`; the earlier draft took the raw payload and returned nothing.
- `capabilities()` reports `void: true` for Paymob and Kashier and `void: false` for Fawry, Geidea, Stripe and the fake driver, so a void there raises `UnsupportedOperation` instead of doing nothing.
- The README capability table has a Void column.

## 1.0.0 - 2026-12-24

First release.

- One `Gateway` contract: hosted checkout, payment request, refund, status, webhook parsing.
- Drivers: Paymob, Kashier (cards, wallets, InstaPay), Fawry, Geidea, Stripe, and a fake driver for tests.
- Webhook route with per-gateway signature verification and `PaymentSucceeded` / `PaymentFailed` / `PaymentPending` events.
- `php artisan egypt-payments:check` prints each gateway's capabilities.
- Tests cover Paymob's documented HMAC string and Kashier's documented order hash.
