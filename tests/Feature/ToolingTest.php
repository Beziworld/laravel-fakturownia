<?php

declare(strict_types=1);

use Beziworld\Fakturownia\Data\CorrectionPosition;
use Beziworld\Fakturownia\Data\CorrectionRequest;
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Data\Position;
use Beziworld\Fakturownia\Exceptions\ApiException;
use Beziworld\Fakturownia\Facades\Fakturownia;
use Beziworld\Fakturownia\FakturowniaClient;
use Beziworld\Fakturownia\FakturowniaConfig;
use Beziworld\Fakturownia\Support\HttpLogger;
use Beziworld\Fakturownia\Support\RetryPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('fakturownia.retry.sleep', 1);
});

function freshFakturownia(): void
{
    app()->forgetInstance(FakturowniaConfig::class);
    app()->forgetInstance(FakturowniaClient::class);
    Fakturownia::clearResolvedInstances();
}

it('retries transient failures of reads', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices/100.json' => Http::sequence()->push([], 503)->push(INVOICE)]);

    expect(Fakturownia::invoice(100)->id)->toBe(100);

    Http::assertSentCount(2);
});

it('retries PDF and KSeF document downloads', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices/100*' => Http::sequence()->push('', 502)->push('%PDF')->push('', 429)->push('<UPO/>')]);

    expect(Fakturownia::pdf(100))->toBe('%PDF')
        ->and(Fakturownia::ksefUpo(100))->toBe('<UPO/>');

    Http::assertSentCount(4);
});

it('never retries creating invoices, e-mails or KSeF submissions', function (): void {
    Http::fake([FAKTUROWNIA . '/*' => Http::response([], 503)]);

    expect(fn() => Fakturownia::createInvoice(new InvoiceRequest([new Position('x', netPrice: 1)], buyerName: 'A')))->toThrow(ApiException::class)
        ->and(fn() => Fakturownia::createCorrection(new CorrectionRequest(1, 'r', [CorrectionPosition::removal('x', 1, 1)])))->toThrow(ApiException::class)
        ->and(fn() => Fakturownia::sendByEmail(100))->toThrow(ApiException::class)
        ->and(fn() => Fakturownia::sendToKsef(100))->toThrow(ApiException::class)
        ->and(fn() => Fakturownia::convertProformaToInvoice(5))->toThrow(ApiException::class);

    Http::assertSentCount(5);
});

it('does not retry client errors', function (): void {
    Http::fake([FAKTUROWNIA . '/*' => Http::response(['code' => 'error', 'message' => 'Not found'], 404)]);

    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class, 'Not found');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('fakturownia.retry.attempts', 2);
    freshFakturownia();
    Http::fake([FAKTUROWNIA . '/*' => Http::response([], 502)]);

    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class, 'HTTP status 502');

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('fakturownia.retry.attempts', 1);
    freshFakturownia();
    Http::fake([FAKTUROWNIA . '/*' => Http::response([], 500)]);

    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake([FAKTUROWNIA . '/*' => fn() => throw new ConnectionException('timed out')]);

    expect(fn() => Fakturownia::invoice(1))->toThrow(ApiException::class, 'Could not connect to Fakturownia');
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('fakturownia.log.channel', 'fakturownia-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Fakturownia API request'
        && $context['method'] === 'GET'
        && $context['url'] === FAKTUROWNIA . '/invoices/100.json'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'token-123'));
    Log::shouldReceive('channel')->with('fakturownia-test')->andReturn($logger);
    Http::fake([FAKTUROWNIA . '/*' => Http::response(INVOICE)]);

    freshFakturownia();

    expect(Fakturownia::invoice(100)->id)->toBe(100);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@acme.fakturownia.pl/invoices.json?api_token=abc&page=2'))
        ->toBe('https://acme.fakturownia.pl/invoices.json?api_token=***&page=2')
        ->and(HttpLogger::maskedUrl('https://acme.fakturownia.pl/fakturownia/webhook?token=s'))->toBe('https://acme.fakturownia.pl/fakturownia/webhook?token=***');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'fakturownia', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['fakturownia'])->toMatchArray(['account' => 'acme', 'ksef_on_save' => 'disabled', 'webhooks' => 'disabled', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('token-123');
});

it('pings the API', function (): void {
    Fakturownia::fake();

    $this->artisan('fakturownia:ping')->expectsOutputToContain('Connected to Fakturownia')->assertSuccessful();

    Fakturownia::assertSent(fn(Request $request): bool => str_contains($request->url(), 'per_page=1'));
});

it('reports a failed ping', function (): void {
    config()->set('fakturownia.retry.attempts', 1);
    Http::fake([FAKTUROWNIA . '/*' => Http::response(['code' => 'error', 'message' => 'Musisz być zalogowany'], 401)]);

    $this->artisan('fakturownia:ping')->expectsOutputToContain('Musisz być zalogowany')->assertFailed();
});

it('fakes the whole invoicing flow', function (): void {
    Fakturownia::fake();

    $invoice = Fakturownia::createInvoice(new InvoiceRequest([new Position('Usługa', netPrice: 100)], buyerName: 'ACME'), sendToKsef: true);
    $proforma = Fakturownia::createProforma(new InvoiceRequest([new Position('Usługa', netPrice: 100)], buyerName: 'ACME'));
    $correction = Fakturownia::createCorrection(new CorrectionRequest($invoice->id, 'Rabat', [new CorrectionPosition('Usługa', 1, 123, 1, 100)]));

    expect($invoice->isKsefPending())->toBeTrue()
        ->and($proforma->isProforma())->toBeTrue()
        ->and($correction->isCorrection())->toBeTrue()
        ->and(Fakturownia::invoice($invoice->id)->isInKsef())->toBeTrue()
        ->and(Fakturownia::sendToKsef($invoice->id)->isKsefPending())->toBeTrue()
        ->and(Fakturownia::invoices())->toHaveCount(1)
        ->and(Fakturownia::pdf($invoice->id))->toStartWith('%PDF')
        ->and(Fakturownia::ksefUpo($invoice->id))->toContain('Potwierdzenie')
        ->and(Fakturownia::ksefXml($invoice->id))->toContain('Faktura')
        ->and(Fakturownia::payments())->toHaveCount(1)
        ->and(Fakturownia::addPayment($invoice->id, 123.0)['id'])->toBe(9)
        ->and(Fakturownia::clients()[0]['id'])->toBe(5)
        ->and(Fakturownia::webhooks())->toBe([]);

    Fakturownia::sendByEmail($invoice->id);
    Fakturownia::deleteInvoice($proforma->id);

    Fakturownia::assertInvoiceCreated(fn(array $body): bool => ($body['buyer_name'] ?? null) === 'ACME');
    Fakturownia::assertInvoiceCreated(fn(array $body): bool => $body['kind'] === 'correction' && ($body['invoice_id'] ?? null) === 100);
    Fakturownia::assertSentToKsef();
    Fakturownia::assertSentToKsef($invoice->id);
    Fakturownia::assertEmailSent($invoice->id);
    Fakturownia::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization', 'Bearer token-123'));
    Fakturownia::assertSentCount(15);
});

it('covers custom account URLs', function (): void {
    config()->set('fakturownia.account', 'https://invoices.example.com');
    freshFakturownia();
    Fakturownia::fake();

    expect(Fakturownia::invoice(100)->id)->toBe(100);

    Fakturownia::assertSentCount(1);
});

it('accepts response overrides', function (): void {
    Fakturownia::fake(['/invoices/*.json*' => ['id' => 100, 'gov_status' => 'send_error', 'gov_error_messages' => ['bad NIP']]]);

    expect(Fakturownia::ksefStatus(100)->ksefErrors)->toBe(['bad NIP']);
});

it('fails assertions when nothing matches', function (): void {
    Fakturownia::fake();
    Fakturownia::assertNothingSent();
    Fakturownia::assertNotSent();

    Fakturownia::createInvoice(new InvoiceRequest([new Position('x', netPrice: 1)], buyerName: 'A'));

    expect(fn() => Fakturownia::assertInvoiceCreated(fn(array $body): bool => ($body['buyer_name'] ?? null) === 'B'))->toThrow(AssertionFailedError::class)
        ->and(fn() => Fakturownia::assertSentToKsef())->toThrow(AssertionFailedError::class)
        ->and(fn() => Fakturownia::assertSentToKsef(100))->toThrow(AssertionFailedError::class)
        ->and(fn() => Fakturownia::assertEmailSent(100))->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    Fakturownia::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Fakturownia::assertNothingSent();
});
