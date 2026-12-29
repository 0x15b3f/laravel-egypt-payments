# laravel-egypt-payments

واجهة واحدة في لارافيل لكل بوابات الدفع المصرية. تكتب الدفع مرة واحدة، وتغيّر البوابة من الكونفيج.

- **Paymob (بايموب)** — كروت، محافظ، تقسيط، كاش، وصفحة دفع مستضافة (Unified Checkout)
- **Kashier (كاشير)** — كروت، محافظ، **إنستاپاي**، تقسيط، وجلسات دفع مستضافة
- **Fawry (فوري)** — أرقام مرجعية، كروت، محافظ، ValU
- **Geidea (جيديا)** — كروت، محافظ، تقسيط، وصفحة دفع مدمجة
- **Stripe** — لمن كيانه القانوني **خارج مصر** فقط (سترايب لا تفتح حسابات لشركات مسجلة في مصر)
- **Fake** — درايفر وهمي لا يخرج من السيرفر، للاختبارات والتطوير المحلي

يحتاج PHP 8.2 فأحدث و Laravel 10 أو 11 أو 12 أو 13.

---

## التنصيب

```bash
composer require 0x15b3f/laravel-egypt-payments
php artisan vendor:publish --tag=egypt-payments-config
```

لارافيل بيسجل الـservice provider لوحده. اختار البوابة الافتراضية:

```env
EGYPT_PAYMENTS_GATEWAY=paymob
```

## العمليات الخمسة

كل الدرايفرات بتعمل نفس الـcontract. أي درايفر مش قادر يعمل حاجة بيرمي `UnsupportedOperationException` بدل ما يوضّح إنها نجحت، ودالة `capabilities()` بتقولك إيه المتاح قبل ما تبدأ.

| العملية | وظيفتها |
| --- | --- |
| `createPayment()` | صفحة دفع مستضافة. ترجّع `PaymentResult` فيه `redirectUrl` (أو في جيديا: رقم جلسة للصفحة المدمجة). |
| `createPaymentRequest()` | طلب دفع/لينك تبعته للعميل: لينك intention، جلسة كاشير، رقم فوري المرجعي. |
| `refund()` | استرداد كامل أو جزئي لعملية مدفوعة. |
| `fetch()` | سؤال البوابة عن حالة عملية دفع. |
| `parseWebhook()` | التحقق من التوقيع وتحويل بيانات البوابة إلى `WebhookEvent`. |

## البداية السريعة

```php
use EgyptPayments\Data\Customer;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Facades\EgyptPayments;

$payment = EgyptPayments::gateway('paymob')->createPayment(
    PaymentRequest::for(
        amount: 250.50,                 // بالجنيه؛ يتحول لقروش داخليًا
        orderReference: 'ORD-1001',
        description: 'اشتراك دليل تيره',
        customer: Customer::make('إسماعيل محمد', 'ismail@example.com', '01012345678'),
        returnUrl: route('checkout.return'),
        webhookUrl: route('egypt-payments.webhook', 'paymob'),
    )
);

return redirect()->away($payment->redirectUrl);
```

بدل ما تحوّل العميل، ابعتله طلب دفع:

```php
$request = EgyptPayments::gateway('fawry')->createPaymentRequest($paymentRequest);

// $request->reference هو رقم فوري المرجعي اللي العميل يدفعه من أي فرع
// $request->redirectUrl لينك دفع للبوابات اللي بتصدره
```

الاسترداد والاستعلام:

```php
use EgyptPayments\Data\RefundRequest;

$refund = EgyptPayments::gateway('paymob')->refund(RefundRequest::partial($transactionId, 5000)); // 50.00 جنيه
$refund->status;   // PaymentStatus::PartiallyRefunded

$payment = EgyptPayments::gateway('paymob')->fetch($transactionId);
$payment->status;  // PaymentStatus::Paid | Failed | Pending | Refunded | ...
```

## الـWebhooks

الباكدج بيسجل راوت واحد لكل البوابات:

```
POST /egypt-payments/webhook/{gateway}
```

كل درايفر بيتحقق من توقيعه بطريقته قبل ما يرجّع الحدث. توقيع غلط = رد `401` ومفيش أي حدث. التوقيع الصحيح بيطلق `WebhookReceived` ومعاه واحد من `PaymentSucceeded` أو `PaymentPending` أو `PaymentFailed`.

```php
use EgyptPayments\Events\PaymentSucceeded;
use Illuminate\Support\Facades\Event;

Event::listen(function (PaymentSucceeded $event) {
    $payment = $event->event;          // EgyptPayments\Data\WebhookEvent

    Order::where('reference', $payment->orderReference)->update(['paid' => true]);
});
```

قواعد الباكدج، والأفضل تطبقها في تطبيقك كمان:

- رجوع المتصفح **مش** دليل على الدفع. الدليل هو الـwebhook الموقّع أو `fetch()`.
- خزّن رقم العملية عند البوابة وتجاهل أي حدث متكرر لنفس الرقم.
- رد `200` بسرعة، وخلّي الشغل التقيل في queue.

تغيير المسار أو إضافة middleware:

```php
'webhooks' => [
    'enabled' => true,
    'route' => 'payments/webhook',
    'middleware' => ['throttle:120,1'],
],
```

## القدرات

| البوابة | صفحة دفع | طلب دفع | استرداد | استرداد جزئي | استعلام | الوسائل |
| --- | --- | --- | --- | --- | --- | --- |
| Paymob | نعم | نعم (لينك الدفع) | نعم | نعم | نعم | كروت، محافظ، تقسيط، كاش |
| Kashier | نعم | نعم (لينك جلسة) | نعم | نعم | نعم | كروت، محافظ، إنستاپاي، تقسيط |
| Fawry | نعم | نعم (رقم مرجعي) | نعم | نعم | نعم | رقم فوري، كروت، محافظ، ValU |
| Geidea | مدمجة فقط | لا | لا | لا | لا | كروت، محافظ، تقسيط، أقساط بنكية |
| Stripe | نعم | نعم | نعم | نعم | نعم | كروت، Apple Pay |
| Fake | نعم | نعم | نعم | نعم | نعم | أي حاجة (بدون شبكة) |

اسأل أي درايفر في وقت التشغيل:

```php
EgyptPayments::gateway('geidea')->capabilities()->toArray();

// أو شوف كل الدرايفرات مرة واحدة
php artisan egypt-payments:check
```

## الإعدادات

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

# Stripe (كيان خارج مصر فقط)
STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
```

## إعداد كل بوابة

### Paymob

1. اعمل حساب تاجر على [لوحة Accept](https://accept.paymob.com).
2. Settings ← **API Keys**: خد **Secret key** و**Public key** و**API key**. استخدم مفتاح الوضع (test/live) من فوق؛ الـAPI key واحد للاتنين.
3. Settings ← **Payment Integrations**: خد رقم التكامل (integration ID) لكل وسيلة مفعّلة عندك (كروت، محافظ، تقسيط، كاش)، لكل وضع.
4. في كل integration ID حدد **Webhook URL** على `https://your-app.test/egypt-payments/webhook/paymob` و**Redirect URL** على صفحة الرجوع بتاعتك.

المصادر: [بيانات الاعتماد](https://developers.paymob.com/paymob-docs/need-help/setup-guides/getting-integration-credentials) · [إنشاء intention](https://developers.paymob.com/paymob-docs/intention-apis/create-intention.md) · [Unified Checkout](https://developers.paymob.com/paymob-docs/checkout-experiences/unified-checkout-redirection.md) · [استرداد](https://developers.paymob.com/paymob-docs/developers/manage-payment-apis/refund) · [إلغاء](https://developers.paymob.com/paymob-docs/developers/manage-payment-apis/void) · [استعلام عن عملية](https://developers.paymob.com/paymob-docs/developers/transaction-inquiry-apis/transaction-inquiry/by-transaction-id) · [HMAC للـcallbacks](https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback) · [أنواع الـcallbacks](https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/transaction-callbacks)

ملاحظات: الدرايفر بيبعت على `POST /v1/intention/` بهيدر `Authorization: Token <secret key>`، ويحوّل العميل على `https://eg.checkout.paymob.com/?publicKey=…&clientSecret=…`، ويسترد عبر `/api/acceptance/void_refund/refund`، ويلغي عبر `/api/acceptance/void_refund/void` بنفس التوكن و`transaction_id` بس، ويستعلم عبر `/api/acceptance/transactions/{id}`، ويتحقق من الـHMAC-SHA512 بترتيب الحقول الثابت عند بايموب (في تست بيتأكد من نفس النص المطبوع في توثيقهم). مفاتيح الـtest بتشتغل بس مع integration IDs من نفس الوضع.

### Kashier

1. اعمل حساب تاجر؛ كل حساب بيبدأ في وضع **test** وبيشتغل فورًا.
2. Dashboard ← Integrations: خد **Payment API Key** و**Secret Key** و**Merchant ID** لوضع الـtest، وبعد التفعيل لوضع الـlive كمان.
3. ضيف IP السيرفر بتاعك لكل secret key في وضع live — نسيان الخطوة دي أشهر سبب لفشل الإطلاق.
4. سجّل رابط الـwebhook (`https://your-app.test/egypt-payments/webhook/kashier`) أو ابعت `serverWebhook` مع كل عملية (الدرايفر بيبعتها من `webhookUrl` لوحده).

المصادر: [المفاتيح](https://developers.kashier.io/docs/get-started/api-keys) · [البداية السريعة](https://developers.kashier.io/docs/get-started/quickstart) · [إنشاء جلسة دفع](https://developers.kashier.io/docs/api-reference/payment-sessions/createPaymentSession) · [توقيع الطلب](https://developers.kashier.io/docs/direct-api/hashing) · [الـwebhooks](https://developers.kashier.io/docs/webhooks) · [محتوى الـwebhook](https://developers.kashier.io/docs/webhooks/payloads) · [عمليات الطلب](https://developers.kashier.io/docs/api-reference/order-operations/updateOrder) · [إنستاپاي](https://developers.kashier.io/docs/accept-payments/instapay) · [الانتقال للـlive](https://developers.kashier.io/docs/get-started/going-live)

ملاحظات: host الاختبار `test-api.kashier.io` والإنتاج `api.kashier.io`، وعمليات الطلب على `test-fep` و`fep`. توقيع الـwebhook هو HMAC-SHA256 بمفتاح Payment API Key على قيم `signatureKeys` مرتبة أبجديًا في شكل query string — والاختبارات بتستخدم نفس ناقل توقيع الطلب المطبوع في توثيق كاشير.

**إنستاپاي** مش درايفر منفصل: مفيش API عام للتجار. من خلال كاشير تطلبه بـ`paymentMethod` نوع `instapay` (`GENERATE_QR` لكود QR أو `INITIATE_R2P` لطلب دفع على عنوان العميل). في الباكدج: استخدم `PaymentMethod::Instapay` والدرايفر بيطلب من كاشير `allowedMethods=instapay`. إنستاپاي بيدعم الاسترداد والإلغاء، لكن بدون كروت محفوظة أو متكرر أو حجز ثم تحصيل.

### Fawry

1. وقّع اتفاقية تاجر FawryPay — فوري هي اللي بتصدر `merchantCode` و`secureKey`، مفيش صفحة مفاتيح ذاتية.
2. حدد رابط الرجوع ورابط إشعار السيرفر في ملف التاجر عند فوري.
3. اختار الأسلوب بـ`FAWRY_PAYMENT_METHOD`: `PAYATFAWRY` (رقم مرجعي يدفعه العميل من أي فرع)، `CARD`، `WALLET` أو `VALU`.

المصادر: [صفحة الدفع المستضاف / بدء العملية](https://developers.fawrystaging.com/fawrypay/expressCheckout/valuHostedPayment) · [FawryPay Integration APIs (Postman)](https://documenter.getpostman.com/view/18669092/2s935uG13d) · [الـSDK الرسمي وطريقة التوقيع](https://github.com/fawry-api/fawry-go)

ملاحظات: host الاختبار `atfawry.fawrystaging.com` والإنتاج `www.atfawry.com`. التوقيع SHA-256 على حقول موصولة بفاصلة (العملية والاسترداد) وعلى حقول موصولة بدون فاصل في إشعار السيرفر v2، زي ما الـSDK الرسمي بيعمل. **موقع توثيق فوري كان مش متاح وقت كتابة الدرايفر**، فاعتبر فوري أول بوابة تجربها بحساب حقيقي؛ ترتيب الحقول هو المستخدم في الـSDK الرسمي.

### Geidea

1. اعمل حساب تاجر وخد **public key** و**API password** لكل وضع من بوابة جيديا.
2. اختار المنطقة: مصر `api.merchant.geidea.net`، السعودية `api.ksamerchant.geidea.net`، الإمارات `api.geidea.ae`.
3. صفحة دفع جيديا مكوّن JS مدمج مش تحويل: الدرايفر بيرجّع `session_id` ورابط سكربت الصفحة في `$result->extra`، وإنت بتدي رقم الجلسة لـ`GeideaCheckout` في صفحتك.

المصادر: [Geidea Checkout v2 — الجلسة والتوقيع والـhosts](https://docs.geidea.net/docs/geidea-checkout-v2) · [Create Session API](https://docs.geidea.net/reference/create-session-v2-1) · [Direct API](https://docs.geidea.net/docs/pg-direct-api)

ملاحظات: توقيع الجلسة `base64(HMAC-SHA256(publicKey + amount(2dp) + currency + merchantReferenceId + timestamp, apiPassword))` والطلبات بـHTTP Basic بـ`publicKey:apiPassword`. الاسترداد والإلغاء والاستعلام **غير مطبقة** هنا: جيديا مش ناشرة الـendpoints دي في توثيق الصفحة العام، فالدرايفر بيرمي `UnsupportedOperationException` بدل التخمين. توقيع الـcallback كذلك غير موثق علنًا، فأحداث جيديا بترجع بـ`verified = false` — راجعها بمطابقة يدوية.

### Stripe

سترايب **لا تفتح حسابات لشركات مسجلة في مصر**. مصر مش في قائمة الدول المدعومة، وفتح حساب يحتاج كيان قانوني ورقم ضريبي ومقر فعلي وحساب بنكي في البلد اللي بتفتح فيه الحساب. الدرايفر موجود لمن كيانه خارج مصر.

المصادر: [الدول المدعومة](https://stripe.com/global) · [متطلبات فتح حساب في بلد تاني](https://support.stripe.com/questions/requirements-to-open-a-stripe-account-in-another-country) · [جلسات الدفع](https://docs.stripe.com/api/checkout/sessions/create) · [توقيع الـwebhook](https://docs.stripe.com/webhooks/signature)

### Aman (أمان)

غير مطبقة بقصد. أمان مش ناشرة API عام للمطورين: صفحة `aman.eg/en/developer-guide` صفحة تعريفية بدون مرجع API، والانضمام عقد تاجر/تقسيط عن طريق الخط الساخن. الدفع الإلكتروني بأمان متاح للتجار عن طريق PayTabs كوسيلة دفع بديلة. المصادر: [الانضمام لتجار أمان](https://aman.eg/en/service/join-aman-installment-merchant/) · [دليل المطورين عند أمان](https://aman.eg/en/developer-guide/) · [وسيلة أمان عند PayTabs](https://support.paytabs.com/en/support/solutions/articles/60000711434). لو حصلت على حساب أمان أو PayTabs ينفع نضيف درايفر على التوثيق الحقيقي.

### الكروت وميزة والكروت الدولية

البوابات المصرية في الباكدج بتقبل Visa وMastercard و**ميزة**. أما الكروت **الدولية** (غير المصرية) فهي إعداد في عقد التاجر نفسه مش مفتاح في الكود — التوثيق العام بيذكر أنواع الكروت لكن مش بيحدد تفعيل الكروت الدولية لكل تاجر، فاسأل مدير حسابك عند البوابة. للتاجر المسجل في مصر الكروت بتمر من Paymob أو Kashier أو Geidea أو XPay أو PayTabs؛ سترايب مش خيار.

## الفلوس وأرقام الموبايل

كل حاجة جوه الباكدج **عدد صحيح من القروش**؛ إنت بتبعت بالجنيه وهو بيحوّل.

```php
use EgyptPayments\Support\Amount;
use EgyptPayments\Support\EgyptianPhone;

Amount::toMinor(250.50);      // 25050
Amount::format(25050);        // "250.50" للبوابات اللي عايزة نص عشري
EgyptianPhone::normalize('01012345678'); // "+201012345678"
EgyptianPhone::isValid('01012345678');   // true
```

## اختبار تطبيقك بدون مفاتيح بوابات

```env
EGYPT_PAYMENTS_GATEWAY=fake
```

الدرايفر الوهمي بيعمل عمليات دفع واسترداد وأحداث ثابتة بدون أي اتصال شبكة. وفي تستاتك تقدر توقّع webhook وهمي:

```php
$raw = json_encode(['order_reference' => 'ORD-1', 'status' => 'paid', 'amount_minor' => 5000]);
$signature = hash_hmac('sha256', $raw, 'fake-secret');

$this->postJson('/egypt-payments/webhook/fake', json_decode($raw, true), ['X-Fake-Signature' => $signature]);
```

تشغيل تستات الباكدج:

```bash
composer install
vendor/bin/phpunit
```

التستات بتغطي دوال الفلوس والموبايل، ونص الـHMAC المطبوع في توثيق بايموب، وناقل توقيع الطلب المطبوع في توثيق كاشير، ومعادلة توقيع جيديا، وتوقيع callback فوري، ونظام `t=…,v1=…` بتاع سترايب، وشكل الطلبات الفعلية عند بايموب/كاشير/فوري/سترايب، والـdriver manager، وcontroller الـwebhook.

## ملاحظات أمان

- سيب المفاتيح والأسرار في `.env`، وعمرها ما تروح للمتصفح.
- اللي بيقرر إن الفلوس اتحركت هو الـwebhook الموقّع (أو `fetch()` صريح).
- قارن التوقيعات بـ`hash_equals` — الباكدج بيعملها لك.
- callbacks جيديا غير موثقة في النسخة دي؛ اعتبرها مؤشرات وراجعها بنفسك.

## الترخيص

MIT. شوف [LICENSE](LICENSE).
