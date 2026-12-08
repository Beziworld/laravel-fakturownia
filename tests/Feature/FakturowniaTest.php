<?php

declare(strict_types=1);

use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Data\Position;
use Beziworld\Fakturownia\Exceptions\ApiException;
use Beziworld\Fakturownia\Exceptions\InvalidConfiguration;
use Beziworld\Fakturownia\Facades\Fakturownia;
use Beziworld\Fakturownia\FakturowniaConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const FAKTUROWNIA = 'https://acme.fakturownia.pl';

const INVOICE = [
    'id' => 100, 'number' => 'FV 1/11/2026', 'kind' => 'vat', 'status' => 'issued', 'issue_date' => '2026-11-04', 'sell_date' => '2026-11-04',
    'payment_to' => '2026-11-18', 'price_net' => '100.0', 'price_gross' => '123.0', 'currency' => 'PLN', 'buyer_name' => 'ACME Sp. z o.o.',
    'buyer_tax_no' => '5261040828', 'token' => 'abc123', 'gov_status' => 'ok', 'gov_id' => '5261040828-20261104-ABC',
];

it('creates an invoice with the token in the authorization header', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices.json' => Http::response(INVOICE, 201)]);

    $invoice = Fakturownia::createInvoice(new InvoiceRequest(
        positions: [new Position('Usługa wdrożeniowa', 1, '23', netPrice: 100.0), new Position('Szkolenie', 2, 'zw', totalGrossPrice: 50.0, gtuCode: 'GTU_12')],
        buyerName: 'ACME Sp. z o.o.',
        buyerTaxNo: '5261040828',
        buyerEmail: 'faktury@acme.pl',
        issueDate: new DateTimeImmutable('2026-11-04'),
        paymentTo: new DateTimeImmutable('2026-11-18'),
        attributes: ['split_payment' => 1, 'oid' => 'order-1001'],
    ), sendToKsef: true);

    expect($invoice->id)->toBe(100)
        ->and($invoice->number)->toBe('FV 1/11/2026')
        ->and($invoice->isInKsef())->toBeTrue()
        ->and($invoice->paymentTo?->toDateString())->toBe('2026-11-18')
        ->and($invoice->publicUrl(FAKTUROWNIA))->toBe('https://acme.fakturownia.pl/invoice/abc123');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer token-123')
        && ! isset($request['api_token'])
        && $request['gov_save_and_send'] === 1
        && $request['invoice'] === [
            'kind' => 'vat',
            'issue_date' => '2026-11-04',
            'payment_to' => '2026-11-18',
            'payment_type' => 'transfer',
            'currency' => 'PLN',
            'buyer_name' => 'ACME Sp. z o.o.',
            'buyer_tax_no' => '5261040828',
            'buyer_email' => 'faktury@acme.pl',
            'positions' => [
                ['name' => 'Usługa wdrożeniowa', 'quantity' => 1.0, 'quantity_unit' => 'szt.', 'tax' => '23', 'price_net' => 100.0],
                ['name' => 'Szkolenie', 'quantity' => 2.0, 'quantity_unit' => 'szt.', 'tax' => 'zw', 'total_price_gross' => 50.0, 'gtu_code' => 'GTU_12'],
            ],
            'split_payment' => 1,
            'oid' => 'order-1001',
        ]);
});

it('reads, lists, updates and deletes invoices without the token in the URL', function (): void {
    Http::fake([
        FAKTUROWNIA . '/invoices/100.json*' => Http::sequence()->push(INVOICE)->push(['buyer_email' => 'x@y.pl'] + INVOICE)->push('', 204),
        FAKTUROWNIA . '/invoices.json*' => Http::response([INVOICE, ['id' => 101] + INVOICE]),
    ]);

    expect(Fakturownia::invoice(100)->buyerName)->toBe('ACME Sp. z o.o.')
        ->and(Fakturownia::invoices(['period' => 'this_month'], perPage: 500))->toHaveCount(2)
        ->and(Fakturownia::updateInvoice(100, ['buyer_email' => 'x@y.pl'])->raw['buyer_email'])->toBe('x@y.pl');

    Fakturownia::deleteInvoice(100);

    Http::assertSent(fn(Request $request): bool => $request->url() === FAKTUROWNIA . '/invoices/100.json');
    Http::assertSent(fn(Request $request): bool => $request->url() === FAKTUROWNIA . '/invoices.json?period=this_month&page=1&per_page=100');
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT' && $request['invoice'] === ['buyer_email' => 'x@y.pl'] && $request->hasHeader('Authorization', 'Bearer token-123'));
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE');
});

it('downloads documents and changes status', function (): void {
    Http::fake([
        FAKTUROWNIA . '/invoices/100.pdf*' => Http::response('%PDF', 200, ['Content-Type' => 'application/pdf']),
        FAKTUROWNIA . '/invoices/100/attachment*' => Http::sequence()->push('<Faktura/>')->push('<UPO/>'),
        FAKTUROWNIA . '/invoices/100/change_status.json*' => Http::response(['status' => 'paid']),
        FAKTUROWNIA . '/invoices/100/send_by_email.json*' => Http::response(['status' => 'ok']),
        FAKTUROWNIA . '/invoices/100.json*' => Http::response(INVOICE),
    ]);

    expect(Fakturownia::pdf(100, 'duplicate'))->toBe('%PDF')
        ->and(Fakturownia::ksefXml(100))->toBe('<Faktura/>')
        ->and(Fakturownia::ksefUpo(100))->toBe('<UPO/>')
        ->and(Fakturownia::sendToKsef(100)->ksefNumber)->toBe('5261040828-20261104-ABC');

    Fakturownia::markAsPaid(100);
    Fakturownia::sendByEmail(100, ['a@b.pl', 'c@d.pl']);

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'print_option=duplicate'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'attachment?kind=gov_upo'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'change_status.json?status=paid'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'email_to=a%40b.pl%2Cc%40d.pl') && $request->hasHeader('Authorization', 'Bearer token-123'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'send_to_ksef=yes'));

    expect(fn() => Fakturownia::changeStatus(100, 'archived'))->toThrow(InvalidArgumentException::class);
});

it('manages clients, products and payments', function (): void {
    Http::fake([
        FAKTUROWNIA . '/clients.json*' => Http::sequence()->push([['id' => 5, 'name' => 'ACME']])->push(['id' => 6]),
        FAKTUROWNIA . '/products.json*' => Http::sequence()->push([['id' => 7]])->push(['id' => 8]),
        FAKTUROWNIA . '/banking/payments.json' => Http::response(['id' => 9]),
    ]);

    expect(Fakturownia::clients(['tax_no' => '5261040828'])[0]['name'])->toBe('ACME')
        ->and(Fakturownia::createClient(['name' => 'New'])['id'])->toBe(6)
        ->and(Fakturownia::products())->toHaveCount(1)
        ->and(Fakturownia::createProduct(['name' => 'X', 'price_net' => 10])['id'])->toBe(8)
        ->and(Fakturownia::addPayment(100, 123.0)['id'])->toBe(9);

    Http::assertSent(fn(Request $request): bool => ($request['banking_payment']['invoice_id'] ?? null) === 100 && $request['banking_payment']['price'] === 123.0);
});

it('maps validation and authentication errors', function (): void {
    config()->set('fakturownia.retry.attempts', 1);
    Http::fake(['*' => Http::sequence()
        ->push(['code' => 'error', 'message' => ['buyer_name' => ['nie może być puste'], 'positions' => ['są wymagane']]], 422)
        ->push(['code' => 'error', 'message' => 'Musisz być zalogowany'], 401)
        ->push('', 429),
    ]);

    try {
        Fakturownia::invoice(1);
    } catch (ApiException $exception) {
        expect($exception->errors())->toBe(['buyer_name' => ['nie może być puste'], 'positions' => ['są wymagane']])
            ->and($exception->getMessage())->toBe('Fakturownia error: buyer_name: nie może być puste; positions: są wymagane');
    }

    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class, 'Musisz być zalogowany')
        ->and(fn() => Fakturownia::invoice(1))->toThrow(fn(ApiException $e) => expect($e->isRateLimited())->toBeTrue());
});

it('wraps connection errors', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));
    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class, 'Could not connect to Fakturownia');
});

it('validates input and configuration', function (): void {
    expect(fn() => new Position('x'))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new Position('x', 0, netPrice: 1))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new InvoiceRequest([]))->toThrow(InvalidArgumentException::class)
        ->and(fn() => new InvoiceRequest([new Position('x', netPrice: 1)]))->toThrow(InvalidArgumentException::class, 'buyer')
        ->and(fn() => FakturowniaConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'FAKTUROWNIA_ACCOUNT')
        ->and(FakturowniaConfig::fromArray(['account' => 'https://app.fakturownia.pl/', 'api_token' => 't'])->baseUrl)->toBe('https://app.fakturownia.pl');
});

it('uses the configured department for new invoices', function (): void {
    config()->set('fakturownia.department_id', 42);
    app()->forgetInstance(FakturowniaConfig::class);
    app()->forgetInstance(\Beziworld\Fakturownia\FakturowniaClient::class);
    Fakturownia::clearResolvedInstances();
    Http::fake(['*' => Http::response(INVOICE)]);

    Fakturownia::createInvoice(new InvoiceRequest([new Position('x', netPrice: 1)], clientId: 5));

    Http::assertSent(fn(Request $request): bool => $request['invoice']['department_id'] === 42 && $request['invoice']['client_id'] === 5 && ! isset($request['gov_save_and_send']));
});

it('does not register the webhook route unless enabled', function (): void {
    $this->postJson('/fakturownia/webhook?token=x', ['id' => 1])->assertNotFound();
});
