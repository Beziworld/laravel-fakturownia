# Laravel Fakturownia

[![tests](https://github.com/beziworld/laravel-fakturownia/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-fakturownia/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-fakturownia.svg)](https://packagist.org/packages/beziworld/laravel-fakturownia)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-fakturownia.svg)](LICENSE.md)

[Fakturownia](https://fakturownia.pl) API client for Laravel: invoices, corrections, proformas, PDF, e-mail
delivery, payments, clients, products, webhooks and **KSeF** submission with status, XML and UPO download.

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-fakturownia
php artisan vendor:publish --tag=fakturownia-config   # optional
```

```dotenv
FAKTUROWNIA_ACCOUNT=mycompany          # https://mycompany.fakturownia.pl
FAKTUROWNIA_API_TOKEN=your-api-token   # Settings > Account settings > Integration
FAKTUROWNIA_DEPARTMENT_ID=             # optional seller department
FAKTUROWNIA_SEND_TO_KSEF=false         # submit new invoices to KSeF on save
```

## Issue an invoice for an order

```php
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Data\Position;
use Beziworld\Fakturownia\Facades\Fakturownia;

$invoice = Fakturownia::createInvoice(new InvoiceRequest(
    positions: $order->items->map(fn ($item) => new Position(
        name: $item->name,
        quantity: $item->quantity,
        tax: '23',
        totalGrossPrice: $item->gross_total,
    ))->all(),
    buyerName: $order->company_name,
    buyerTaxNo: $order->nip,
    buyerEmail: $order->email,
    buyerStreet: $order->street,
    buyerPostCode: $order->postal_code,
    buyerCity: $order->city,
    paymentTo: now()->addDays(14),
    attributes: ['oid' => $order->number, 'oid_unique' => 'yes'],   // blocks duplicate invoices for one order
), sendToKsef: true);

$order->update(['invoice_id' => $invoice->id, 'invoice_number' => $invoice->number]);

Fakturownia::sendByEmail($invoice->id);              // to the buyer e-mail, with PDF
```

`Position` accepts a net unit price (`netPrice`) or a gross total (`totalGrossPrice`); tax is `"23"`, `"8"`, `"5"`,
`"0"`, `"zw"` or `"np"`. Any other invoice or position field can be passed in `attributes`, e.g.
`['split_payment' => 1]` or `['gtu_code' => 'GTU_12']`.

## KSeF

```php
$invoice = Fakturownia::sendToKsef($invoice->id);   // or createInvoice(..., sendToKsef: true)

$state = Fakturownia::ksefStatus($invoice->id);     // reads only the KSeF fields
$state->ksefStatus;            // "ok", "processing", "send_error", ... ("demo_" prefix in the demo environment)
$state->ksefNumber;            // e.g. "5261040828-20261104-..."
$state->isInKsef();            // accepted, KSeF number assigned
$state->isKsefPending();       // processing or offline
$state->hasKsefError();        // see $state->ksefErrors
$state->ksefVerificationLink;  // link for the KSeF QR code

Fakturownia::ksefXml($invoice->id);   // structured FA(3) XML
Fakturownia::ksefUpo($invoice->id);   // official acknowledgement of receipt
```

With KSeF active, Fakturownia refuses to e-mail an invoice to a company before it has a KSeF number;
`sendByEmail()` then throws an `ApiException`.

## Corrections and proformas

```php
use Beziworld\Fakturownia\Data\CorrectionPosition;
use Beziworld\Fakturownia\Data\CorrectionRequest;

$correction = Fakturownia::createCorrection(new CorrectionRequest(
    invoiceId: $invoice->id,
    reason: 'Zwrot 1 szt.',
    positions: [
        new CorrectionPosition('Product A1', quantityBefore: 2, totalGrossBefore: 246, quantityAfter: 1, totalGrossAfter: 123),
        CorrectionPosition::removal('Shipping', 1, 15.99),
    ],
), sendToKsef: true);

$correction->correctedKsefNumber;   // KSeF number of the corrected invoice

$proforma = Fakturownia::createProforma(new InvoiceRequest(/* ... */));   // never sent to KSeF
$invoice = Fakturownia::convertProformaToInvoice($proforma->id, sendToKsef: true);
$invoice->fromInvoiceId;            // id of the proforma
```

## Webhooks

Fakturownia does not sign webhook requests, so the package protects the route with a secret token that you put
into the webhook URL (Settings > API > Webhooks, e.g. events `invoice:create` and `invoice:update`):

```dotenv
FAKTUROWNIA_WEBHOOKS_ENABLED=true
FAKTUROWNIA_WEBHOOK_SECRET=long-random-string
# webhook URL in Fakturownia: https://example.com/fakturownia/webhook?token=long-random-string
```

Every authenticated request dispatches `Events\WebhookReceived` with the raw payload. When it carries an invoice,
`Events\InvoiceChanged` follows with an `Invoice` read again through the API (set
`FAKTUROWNIA_WEBHOOK_VERIFY_WITH_API=false` to use the payload as is). An update also fires when KSeF assigns a
number, so this is the place to store `ksefNumber`.

```php
Event::listen(InvoiceChanged::class, function (InvoiceChanged $event) {
    Order::where('invoice_id', $event->invoice->id)->update(['ksef_number' => $event->invoice->ksefNumber]);
});
```

`Fakturownia::webhooks()` lists the configured webhooks and `deleteWebhook($id)` removes one.

## Other operations

```php
Fakturownia::invoices(['period' => 'this_month', 'kind' => 'vat'], page: 1, perPage: 100);
Fakturownia::invoicesBetween(now()->startOfMonth(), now(), ['kinds' => ['vat', 'correction']]);
Fakturownia::invoice($id);
Fakturownia::pdf($id);                         // binary PDF; "copy", "duplicate" options
Fakturownia::markAsPaid($id);                  // or changeStatus($id, 'partial')
Fakturownia::addPayment($id, 123.00, 'Przelew');
Fakturownia::payments(['include' => 'invoices']);   // or payment($paymentId), invoicePayments($invoiceId)
Fakturownia::updateInvoice($id, ['buyer_email' => 'new@example.com']);
Fakturownia::clients(['tax_no' => '5261040828']);
Fakturownia::createProduct(['name' => 'Consulting', 'price_net' => 200, 'tax' => '23']);
```

Download the PDF in a controller:

```php
return response(Fakturownia::pdf($order->invoice_id), 200, [
    'Content-Type' => 'application/pdf',
    'Content-Disposition' => 'inline; filename="invoice.pdf"',
]);
```

## Testing your application

`Fakturownia::fake()` replaces Fakturownia responses with canned ones, so the real client and data objects run in
your tests without network access. Every account subdomain is covered; assertions see only requests sent to
Fakturownia.

```php
use Beziworld\Fakturownia\Facades\Fakturownia;

Fakturownia::fake();                                                        // invoices, KSeF, PDF, UPO, payments
Fakturownia::fake(['/invoices/*.json*' => ['id' => 100, 'gov_status' => 'send_error']]);   // override any endpoint

$this->post('/orders/1/invoice');

Fakturownia::assertInvoiceCreated(fn (array $invoice) => $invoice['buyer_tax_no'] === '5261040828');
Fakturownia::assertSentToKsef();          // on creation, or assertSentToKsef($invoiceId) for an existing invoice
Fakturownia::assertEmailSent(100);
Fakturownia::assertSent(fn (Illuminate\Http\Client\Request $request) => $request->method() === 'GET');
Fakturownia::assertSentCount(2);
Fakturownia::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only requests (invoices, lists, PDF, KSeF
  status, XML and UPO) are retried with an exponential delay (`FAKTUROWNIA_RETRY_ATTEMPTS=3`,
  `FAKTUROWNIA_RETRY_SLEEP=200` ms, `1` disables it). Creating invoices, corrections and payments, sending e-mails,
  submitting to KSeF and other writes are never repeated: the API has no idempotency key, so a retry could issue a
  duplicate document. Use `oid` with `oid_unique` to guard against duplicates on your side.
- **Logging:** set `FAKTUROWNIA_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of
  every request. Bodies, headers and credentials are never logged; the API token travels in the `Authorization`
  header, never in the URL.
- **Health check:** `php artisan fakturownia:ping` verifies the credentials with a read-only request.
- **About:** `php artisan about` shows the account, whether the API token is set, the KSeF default, the webhook
  route and the log channel.

## Exceptions

`ApiException` (`errors()` with field validation messages, `httpStatus()`, `isRateLimited()`) and
`InvalidConfiguration`, both extending `FakturowniaException`. Fakturownia limits API usage per account; back off
on HTTP 429.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-fakturownia/issues)

Need an invoicing or KSeF integration? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-infakt](https://github.com/beziworld/laravel-infakt) ·
[laravel-wfirma](https://github.com/beziworld/laravel-wfirma) ·
[laravel-company-data](https://github.com/beziworld/laravel-company-data) ·
[laravel-nbp](https://github.com/beziworld/laravel-nbp) ·
[laravel-przelewy24](https://github.com/beziworld/laravel-przelewy24)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with Fakturownia.
