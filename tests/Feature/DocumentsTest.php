<?php

declare(strict_types=1);

use Beziworld\Fakturownia\Data\CorrectionPosition;
use Beziworld\Fakturownia\Data\CorrectionRequest;
use Beziworld\Fakturownia\Data\Invoice;
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Data\Position;
use Beziworld\Fakturownia\Exceptions\ApiException;
use Beziworld\Fakturownia\Facades\Fakturownia;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('creates a correction invoice with before and after states', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices.json' => Http::response([
        'id' => 200, 'kind' => 'correction', 'invoice_id' => 100, 'from_invoice_id' => 100,
        'gov_status' => 'processing', 'gov_corrected_invoice_number' => '5261040828-20261104-ABC',
    ], 201)]);

    $correction = Fakturownia::createCorrection(new CorrectionRequest(
        invoiceId: 100,
        reason: 'Zła ilość',
        positions: [new CorrectionPosition('Produkt A1', 2, 20, 1, 10), CorrectionPosition::removal('Produkt B', 1, 5.5, '8')],
        issueDate: new DateTimeImmutable('2026-12-01'),
        attributes: ['client_id' => 1],
    ), sendToKsef: true);

    expect($correction->isCorrection())->toBeTrue()
        ->and($correction->relatedInvoiceId)->toBe(100)
        ->and($correction->correctedKsefNumber)->toBe('5261040828-20261104-ABC')
        ->and($correction->isKsefPending())->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $invoice = $request['invoice'];

        return $request['gov_save_and_send'] === 1
            && $invoice['kind'] === 'correction'
            && $invoice['correction_reason'] === 'Zła ilość'
            && $invoice['invoice_id'] === 100
            && $invoice['from_invoice_id'] === 100
            && $invoice['issue_date'] === '2026-12-01'
            && $invoice['client_id'] === 1
            && $invoice['positions'][0] === [
                'name' => 'Produkt A1',
                'quantity' => -1.0,
                'total_price_gross' => -10.0,
                'tax' => '23',
                'kind' => 'correction',
                'correction_before_attributes' => ['name' => 'Produkt A1', 'quantity' => 2.0, 'total_price_gross' => 20.0, 'tax' => '23', 'kind' => 'correction_before'],
                'correction_after_attributes' => ['name' => 'Produkt A1', 'quantity' => 1.0, 'total_price_gross' => 10.0, 'tax' => '23', 'kind' => 'correction_after'],
            ]
            && $invoice['positions'][1]['quantity'] === -1.0
            && $invoice['positions'][1]['total_price_gross'] === -5.5;
    });
});

it('validates correction input', function (): void {
    $line = new CorrectionPosition('x', 1, 1, 0, 0);

    expect(fn() => new CorrectionRequest(0, 'r', [$line]))->toThrow(InvalidArgumentException::class, 'corrected invoice')
        ->and(fn() => new CorrectionRequest(1, 'r', []))->toThrow(InvalidArgumentException::class, 'position')
        ->and(fn() => new CorrectionRequest(1, ' ', [$line]))->toThrow(InvalidArgumentException::class, 'reason')
        ->and(fn() => new CorrectionPosition('x', -1, 1, 0, 0))->toThrow(InvalidArgumentException::class);
});

it('creates a proforma and converts it to a VAT invoice', function (): void {
    config()->set('fakturownia.send_to_ksef', true);
    app()->forgetInstance(Beziworld\Fakturownia\FakturowniaConfig::class);
    app()->forgetInstance(Beziworld\Fakturownia\FakturowniaClient::class);
    Fakturownia::clearResolvedInstances();

    Http::fake([FAKTUROWNIA . '/invoices.json' => Http::sequence()
        ->push(['id' => 300, 'kind' => 'proforma', 'gov_status' => 'not_applicable'], 201)
        ->push(['id' => 301, 'kind' => 'vat', 'from_invoice_id' => 300], 201)]);

    $proforma = Fakturownia::createProforma(new InvoiceRequest([new Position('x', netPrice: 10)], buyerName: 'ACME'));
    $invoice = Fakturownia::convertProformaToInvoice($proforma->id, attributes: ['issue_date' => '2026-12-02']);

    expect($proforma->isProforma())->toBeTrue()
        ->and($invoice->fromInvoiceId)->toBe(300)
        ->and($invoice->isProforma())->toBeFalse();

    Http::assertSent(fn(Request $request): bool => ($request['invoice']['kind'] ?? null) === 'proforma' && ! isset($request['gov_save_and_send']));
    Http::assertSent(fn(Request $request): bool => $request['invoice'] === ['copy_invoice_from' => 300, 'kind' => 'vat', 'issue_date' => '2026-12-02']
        && $request['gov_save_and_send'] === 1);
});

it('lists invoices by date range and kinds', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices.json*' => Http::response([INVOICE])]);

    $invoices = Fakturownia::invoicesBetween(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'), ['kinds' => ['vat', 'correction']], perPage: 50);

    expect($invoices)->toHaveCount(1);

    Http::assertSent(fn(Request $request): bool => $request->url() === FAKTUROWNIA
        . '/invoices.json?period=more&date_from=2026-11-01&date_to=2026-11-30&search_date_type=issue_date&kinds%5B%5D=vat&kinds%5B%5D=correction&page=1&per_page=50');
});

it('reads the KSeF state of an invoice', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices/100.json*' => Http::sequence()
        ->push(['id' => 100, 'gov_status' => 'demo_send_error', 'gov_error_messages' => ['NIP nabywcy jest niepoprawny']])
        ->push(['id' => 100, 'gov_status' => 'demo_ok', 'gov_id' => 'KSEF-1', 'gov_send_date' => '2026-12-01T10:30:00.000+01:00', 'gov_verification_link' => 'https://ksef-demo/verify'])]);

    $failed = Fakturownia::ksefStatus(100);
    $accepted = Fakturownia::ksefStatus(100);

    expect($failed->hasKsefError())->toBeTrue()
        ->and($failed->ksefErrors)->toBe(['NIP nabywcy jest niepoprawny'])
        ->and($failed->isInKsef())->toBeFalse()
        ->and($accepted->isInKsef())->toBeTrue()
        ->and($accepted->hasKsefError())->toBeFalse()
        ->and($accepted->ksefSendDate)->toBe('2026-12-01T10:30:00.000+01:00')
        ->and($accepted->ksefVerificationLink)->toBe('https://ksef-demo/verify')
        ->and(Invoice::fromArray(['id' => 1, 'gov_error_messages' => 'single'])->ksefErrors)->toBe(['single'])
        ->and(Invoice::fromArray(['id' => 1])->hasKsefError())->toBeFalse();

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'fields%5Binvoice%5D=id%2Cnumber%2Ckind%2Cgov_status'));
});

it('raises when an e-mail is refused with HTTP 200', function (): void {
    Http::fake([FAKTUROWNIA . '/*' => Http::response(['message' => 'Faktura nie może zostać wysłana - brak numeru KSeF', 'status' => 'error'])]);

    expect(fn() => Fakturownia::sendByEmail(100))->toThrow(ApiException::class, 'brak numeru KSeF');
});

it('reads payments and webhooks', function (): void {
    Http::fake([
        FAKTUROWNIA . '/banking/payments.json*' => Http::response([['id' => 9, 'price' => '100.0']]),
        FAKTUROWNIA . '/banking/payment/9.json' => Http::response(['id' => 9]),
        FAKTUROWNIA . '/invoices/100.json*' => Http::response(['id' => 100, 'connected_payments' => [['id' => 9], 'x']]),
        FAKTUROWNIA . '/webhooks.json' => Http::response([['id' => 3, 'kind' => 'invoice:create', 'url' => 'https://example.com/hook']]),
        FAKTUROWNIA . '/webhooks/3.json' => Http::response('', 204),
    ]);

    expect(Fakturownia::payments(['include' => 'invoices']))->toHaveCount(1)
        ->and(Fakturownia::payment(9)['id'])->toBe(9)
        ->and(Fakturownia::invoicePayments(100))->toBe([['id' => 9]])
        ->and(Fakturownia::webhooks()[0]['kind'])->toBe('invoice:create');

    Fakturownia::deleteWebhook(3);

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'additional_fields%5Binvoice%5D=connected_payments'));
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/webhooks/3.json'));
});
