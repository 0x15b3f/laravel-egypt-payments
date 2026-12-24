# Changelog

## 1.0.0 - unreleased

First release.

- One `Gateway` contract: hosted checkout, payment request, refund, status, webhook parsing.
- Drivers: Paymob, Kashier (cards, wallets, InstaPay), Fawry, Geidea, Stripe, and a fake driver for tests.
- Webhook route with per-gateway signature verification and `PaymentSucceeded` / `PaymentFailed` / `PaymentPending` events.
- `php artisan egypt-payments:check` prints each gateway's capabilities.
- Tests cover Paymob's documented HMAC string and Kashier's documented order hash.
