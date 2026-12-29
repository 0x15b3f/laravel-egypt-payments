# laravel-egypt-payments

One Laravel API for Egyptian payment gateways. Write the checkout once, switch the gateway from config.

- **Paymob** — cards, wallets, BNPL, kiosk, hosted Unified Checkout
- **Kashier** — cards, wallets, **InstaPay**, BNPL, hosted payment sessions
- **Fawry** — Fawry reference numbers, cards, wallets, ValU
- **Geidea** — cards, wallets, BNPL, embedded checkout
- **Stripe** — for merchants whose legal entity is **outside Egypt** (Stripe does not onboard Egyptian businesses)
- **Fake** — a driver that never leaves the process, for tests and local development

Requires PHP 8.2+ and Laravel 10, 11, 12 or 13.

---

## Install

```bash
composer require 0x15b3f/laravel-egypt-payments
php artisan vendor:publish --tag=egypt-payments-config
```

Laravel discovers the service provider. Set the gateway you want as default:

```env
EGYPT_PAYMENTS_GATEWAY=paymob
```

## The five operations

Every driver implements the same contract. A driver that cannot do something throws `UnsupportedOperationException` instead of pretending it worked, and `capabilities()` says so up front.

| Operation | What it does |
| --- | --- |
| `createPayment()` | Hosted checkout. Returns a `PaymentResult` with a `redirectUrl` (or, for Geidea, a session id for its embedded checkout). |
| `createPaymentRequest()` | A payment request/link you send to the customer: an intention link, a Kashier session URL, a Fawry reference number. |
| `refund()` | Full or partial refund against a paid transaction. |
| `fetch()` | Ask the gateway for the current state of a payment. |
| `parseWebhook()` | Verify the signature and turn the gateway payload into a `WebhookEvent`. |

## Quick start

```php
use EgyptPayments\Data\Customer;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Facades\EgyptPayments;

$payment = EgyptPayments::gateway('paymob')->createPayment(
    PaymentRequest::for(
        amount: 250.50,                 // pounds; converted to piasters internally
        orderReference: 'ORD-1001',
        description: 'Tera guide subscription',
        customer: Customer::make('Ismail Mohamed', 'ismail@example.com', '01012345678'),
        returnUrl: route('checkout.return'),
        webhookUrl: route('egypt-payments.webhook', 'paymob'),
    )
);

return redirect()->away($payment->redirectUrl);
```

Send a payment request instead of redirecting:

```php
$request = EgyptPayments::gateway('fawry')->createPaymentRequest($paymentRequest);

// $request->reference is the Fawry reference number the customer pays at any outlet
// $request->redirectUrl is a payable link for gateways that issue one
```

Refund and look up:

```php
use EgyptPayments\Data\RefundRequest;

$refund = EgyptPayments::gateway('paymob')->refund(RefundRequest::partial($transactionId, 5000)); // 50.00 EGP
$refund->status;   // PaymentStatus::PartiallyRefunded

$payment = EgyptPayments::gateway('paymob')->fetch($transactionId);
$payment->status;  // PaymentStatus::Paid | Failed | Pending | Refunded | ...
```

## Webhooks

The package registers one route for every gateway:

```
POST /egypt-payments/webhook/{gateway}
```

Each driver verifies its own signature scheme before returning an event. An invalid signature answers `401` and dispatches nothing. A valid event dispatches `WebhookReceived` plus one of `PaymentSucceeded`, `PaymentPending` or `PaymentFailed`.

```php
use EgyptPayments\Events\PaymentSucceeded;
use Illuminate\Support\Facades\Event;

Event::listen(function (PaymentSucceeded $event) {
    $payment = $event->event;          // EgyptPayments\Data\WebhookEvent

    Order::where('reference', $payment->orderReference)->update(['paid' => true]);
});
```

Rules the package follows, and your app should too:

- The browser redirect is **not** proof of payment. Only the signed webhook (or `fetch()`) is.
- Store the gateway transaction id and ignore repeated events for the same id.
- Answer `200` quickly; do slow work in a queue.

Change the path or add middleware:

```php
'webhooks' => [
    'enabled' => true,
    'route' => 'payments/webhook',
    'middleware' => ['throttle:120,1'],
],
```

## Capabilities

| Gateway | Hosted checkout | Payment request | Refund | Partial refund | Void | Status | Methods |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Paymob | yes | yes (checkout link) | yes | yes | yes | yes | cards, wallets, BNPL, kiosk |
| Kashier | yes | yes (session link) | yes | yes | yes | yes | cards, wallets, InstaPay, BNPL |
| Fawry | yes | yes (reference number) | yes | yes | no | yes | Fawry reference, cards, wallets, ValU |
| Geidea | embedded only | no | no | no | no | no | cards, wallets, BNPL, installments |
| Stripe | yes | yes | yes | yes | no | yes | cards, Apple Pay |
| Fake | yes | yes | yes | yes | no | yes | anything (no network) |

Ask a driver at runtime:

```php
EgyptPayments::gateway('geidea')->capabilities()->toArray();

// or see every driver at once
php artisan egypt-payments:check
```

## Configuration

```env
EGYPT_PAYMENTS_GATEWAY=paymob
EGYPT_PAYMENTS_CURRENCY=EGP
EGYPT_PAYMENTS_WEBHOOK_ROUTE=egypt-payments/webhook

# Paymob
PAYMOB_SECRET_KEY=
PAYMOB_PUBLIC_KEY=
PAYMOB_API_KEY=
PAYMOB_HMAC_SECRET=
PAYMOB_INTEGRATION_ID_CARD=
PAYMOB_INTEGRATION_ID_WALLET=
PAYMOB_INTEGRATION_ID_BNPL=
PAYMOB_INTEGRATION_ID_KIOSK=

# Kashier
KASHIER_MERCHANT_ID=
KASHIER_API_KEY=
KASHIER_SECRET_KEY=
KASHIER_SANDBOX=true

# Fawry
FAWRY_MERCHANT_CODE=
FAWRY_SECURE_KEY=
FAWRY_SANDBOX=true
FAWRY_PAYMENT_METHOD=PAYATFAWRY

# Geidea
GEIDEA_PUBLIC_KEY=
GEIDEA_API_PASSWORD=
GEIDEA_REGION=egypt
GEIDEA_CALLBACK_URL=
GEIDEA_RETURN_URL=

# Stripe (non-Egyptian entity only)
STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
```

## Gateway setup

### Paymob

1. Create a merchant account on the [Accept dashboard](https://accept.paymob.com).
2. Settings → **API Keys**: copy the **Secret key**, **Public key** and **API key**. Use the mode toggle at the top to get test or live values; the API key is shared.
3. Settings → **Payment Integrations**: copy the integration ID of each method you enabled (cards, wallets, BNPL, kiosk), per mode.
4. On each integration ID, set the **Webhook URL** to `https://your-app.test/egypt-payments/webhook/paymob` and the **Redirect URL** to your return page.

Docs: [credentials](https://developers.paymob.com/paymob-docs/need-help/setup-guides/getting-integration-credentials) · [create intention](https://developers.paymob.com/paymob-docs/intention-apis/create-intention.md) · [Unified Checkout](https://developers.paymob.com/paymob-docs/checkout-experiences/unified-checkout-redirection.md) · [refund](https://developers.paymob.com/paymob-docs/developers/manage-payment-apis/refund) · [void](https://developers.paymob.com/paymob-docs/developers/manage-payment-apis/void) · [transaction inquiry](https://developers.paymob.com/paymob-docs/developers/transaction-inquiry-apis/transaction-inquiry/by-transaction-id) · [HMAC for callbacks](https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback) · [callback types](https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/transaction-callbacks)

Notes: the driver posts to `POST /v1/intention/` with `Authorization: Token <secret key>`, redirects to `https://eg.checkout.paymob.com/?publicKey=…&clientSecret=…`, refunds through `/api/acceptance/void_refund/refund`, voids through `/api/acceptance/void_refund/void` with the same token and only `transaction_id`, looks up through `/api/acceptance/transactions/{id}`, and verifies the callback HMAC-SHA512 over Paymob's fixed field order (a test asserts the exact string printed in Paymob's docs). Test and live keys only work with integration IDs of the same mode.

### Kashier

1. Create a merchant account; every account starts in **test** mode and works immediately.
2. Dashboard → Integrations: copy the **Payment API Key**, the **Secret Key** and the **Merchant ID** for test, then again for live after activation.
3. Add your server IPs to each live secret key's allow-list — a missing IP is the most common go-live failure.
4. Register the webhook URL (`https://your-app.test/egypt-payments/webhook/kashier`) or pass `serverWebhook` per payment (the driver sends `webhookUrl` for you).

Docs: [API keys](https://developers.kashier.io/docs/get-started/api-keys) · [quick start](https://developers.kashier.io/docs/get-started/quickstart) · [create payment session](https://developers.kashier.io/docs/api-reference/payment-sessions/createPaymentSession) · [request hashing](https://developers.kashier.io/docs/direct-api/hashing) · [webhooks](https://developers.kashier.io/docs/webhooks) · [webhook payloads](https://developers.kashier.io/docs/webhooks/payloads) · [order operations](https://developers.kashier.io/docs/api-reference/order-operations/updateOrder) · [InstaPay](https://developers.kashier.io/docs/accept-payments/instapay) · [going live](https://developers.kashier.io/docs/get-started/going-live)

Notes: test host `test-api.kashier.io`, live `api.kashier.io`; order operations on `test-fep` / `fep`. The webhook signature is HMAC-SHA256 with the Payment API Key over the alphabetically sorted `signatureKeys` as a query string — the tests use Kashier's own documented order-hash vector.

**InstaPay** is not a separate driver: it has no public merchant API of its own. Through Kashier you request it with `paymentMethod` `instapay` (`GENERATE_QR` for a QR, `INITIATE_R2P` for a request-to-pay). In this package, pass `PaymentMethod::Instapay` and the driver asks Kashier for `allowedMethods=instapay`. InstaPay supports refunds and cancellation, but no saved cards, recurring or authorize-then-capture.

### Fawry

1. Sign a FawryPay merchant agreement — Fawry issues `merchantCode` and `secureKey`; there is no self-serve key page.
2. Set the return URL and the server-callback URL in your Fawry merchant profile.
3. Choose the flow with `FAWRY_PAYMENT_METHOD`: `PAYATFAWRY` (reference number the customer pays at any outlet), `CARD`, `WALLET` or `VALU`.

Docs: [hosted payment / charge init](https://developers.fawrystaging.com/fawrypay/expressCheckout/valuHostedPayment) · [FawryPay Integration APIs (Postman collection)](https://documenter.getpostman.com/view/18669092/2s935uG13d) · [official SDK, signature construction](https://github.com/fawry-api/fawry-go)

Notes: sandbox host `atfawry.fawrystaging.com`, production `www.atfawry.com`. Signatures are SHA-256 over comma-joined fields (charge, refund) and over concatenated fields for the v2 server callback, following Fawry's official SDK. **Fawry's documentation site was unreachable while this driver was written**, so treat Fawry as the driver to smoke-test first on a real account; the field order is the one Fawry's SDK uses.

### Geidea

1. Create a merchant account and get the **public key** and **API password** for each mode from the Geidea portal.
2. Pick the region: Egypt `api.merchant.geidea.net`, KSA `api.ksamerchant.geidea.net`, UAE `api.geidea.ae`.
3. Geidea's checkout is an embedded JS component, not a redirect: the driver returns `session_id` and the checkout script URL in `$result->extra`, and you pass the session id to `GeideaCheckout` on your page.

Docs: [Geidea Checkout v2 — session, signature, hosts](https://docs.geidea.net/docs/geidea-checkout-v2) · [Create Session API](https://docs.geidea.net/reference/create-session-v2-1) · [Direct API overview](https://docs.geidea.net/docs/pg-direct-api)

Notes: the session signature is `base64(HMAC-SHA256(publicKey + amount(2dp) + currency + merchantReferenceId + timestamp, apiPassword))` and requests use HTTP Basic with `publicKey:apiPassword`. Refunds, voids and status lookups are **not** implemented here: Geidea does not publish those endpoints in its public checkout docs, so the driver throws `UnsupportedOperationException` instead of guessing. Callback signature verification is also undocumented publicly, so Geidea webhook events come back with `verified = false` — check them with your own reconciliation.

### Stripe

Stripe **does not onboard businesses registered in Egypt**. Egypt is not on Stripe's supported-country list, and opening an account needs a legal entity, tax ID, physical location and a bank account in the country where the account is opened. The driver is here for developers whose entity is outside Egypt.

Docs: [supported countries](https://stripe.com/global) · [requirements to open an account in another country](https://support.stripe.com/questions/requirements-to-open-a-stripe-account-in-another-country) · [checkout sessions](https://docs.stripe.com/api/checkout/sessions/create) · [webhook signatures](https://docs.stripe.com/webhooks/signature)

### Aman

Not implemented, on purpose. Aman (أمان) publishes no public developer API: `aman.eg/en/developer-guide` is a landing page without an API reference, and joining is a merchant/installment contract through their hotline. Online Aman acceptance is offered to merchants through PayTabs as an alternative payment method. Sources: [Aman merchant joining](https://aman.eg/en/service/join-aman-installment-merchant/) · [Aman developer guide](https://aman.eg/en/developer-guide/) · [PayTabs Aman APM](https://support.paytabs.com/en/support/solutions/articles/60000711434). If you get an Aman or PayTabs account, a driver can be added against the real docs.

### Cards, Meeza and international cards

The Egyptian gateways in this package process Visa, Mastercard and Meeza cards. Whether **international** (non-Egyptian) cards are enabled is a per-merchant contract setting, not a code switch — the public docs list card schemes but do not state per-merchant international enablement, so confirm it with your gateway account manager. For an Egypt-registered merchant, cards run through Paymob, Kashier, Geidea, XPay or PayTabs; Stripe is not one of the options.

## Money and phone numbers

Everything inside the package is an **integer number of piasters**; you pass pounds and it converts.

```php
use EgyptPayments\Support\Amount;
use EgyptPayments\Support\EgyptianPhone;

Amount::toMinor(250.50);      // 25050
Amount::format(25050);        // "250.50" for gateways that want a decimal string
EgyptianPhone::normalize('01012345678'); // "+201012345678"
EgyptianPhone::isValid('01012345678');   // true
```

## Testing your app without gateway credentials

```env
EGYPT_PAYMENTS_GATEWAY=fake
```

The fake driver creates deterministic payments, refunds and events with no network calls. In your own tests you can sign a fake webhook:

```php
$raw = json_encode(['order_reference' => 'ORD-1', 'status' => 'paid', 'amount_minor' => 5000]);
$signature = hash_hmac('sha256', $raw, 'fake-secret');

$this->postJson('/egypt-payments/webhook/fake', json_decode($raw, true), ['X-Fake-Signature' => $signature]);
```

Run this package's suite:

```bash
composer install
vendor/bin/phpunit
```

The suite covers amount and phone helpers, Paymob's documented HMAC string, Kashier's documented order-hash vector, Geidea's signature formula, the Fawry callback signature, Stripe's `t=…,v1=…` scheme, HTTP-level request shaping for Paymob/Kashier/Fawry/Stripe, the driver manager, and the webhook controller.

## Security notes

- Keep secret keys and HMAC secrets in `.env`; never in the browser.
- Only the signed webhook (or an explicit `fetch()`) decides that money moved.
- Compare signatures with `hash_equals` — the package does this for you.
- Geidea callbacks are unverified in this version; treat them as hints and reconcile.

## License

MIT. See [LICENSE](LICENSE).
