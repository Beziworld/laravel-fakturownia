<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Testing;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Fakturownia client.
 *
 * It works at the HTTP layer: it registers canned Fakturownia responses on the
 * application's HTTP client factory, so the real client and its data objects
 * run unchanged while no request leaves the test. Every account subdomain of
 * fakturownia.pl is covered, as well as a custom account URL. Assertions
 * inspect only the requests sent to those hosts.
 */
final class FakturowniaFake
{
    private const string DOMAIN = 'fakturownia.pl';

    /**
     * @param string|null $customHost Host of an account configured with a full URL outside fakturownia.pl.
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly ?string $customHost = null,
    ) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|string|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by an API path pattern such as "/invoices/*.json" or "/invoices.json*".
     *        An array becomes a JSON response with HTTP 200, a string a plain body with HTTP 200.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];
        $hosts = $this->customHost === null ? ['*.' . self::DOMAIN] : ['*.' . self::DOMAIN, $this->customHost];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach ($hosts as $host) {
                $stubs['https://' . $host . '/' . ltrim($path, '/')] = is_array($response) || is_string($response)
                    ? HttpFactory::response($response)
                    : $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Fakturownia request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Fakturownia request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Fakturownia request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Fakturownia requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that an invoice of any kind (VAT, proforma, correction, ...) was created,
     * optionally matching the "invoice" part of the request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertInvoiceCreated(?Closure $callback = null): void
    {
        $this->assertSent(static function (Request $request) use ($callback): bool {
            $invoice = $request->data()['invoice'] ?? null;

            return $request->method() === 'POST'
                && str_ends_with(self::path($request), '/invoices.json')
                && is_array($invoice)
                && ($callback === null || $callback($invoice));
        });
    }

    /**
     * Asserts that an invoice was submitted to KSeF: on creation, or as an existing invoice with the given id.
     */
    public function assertSentToKsef(?int $invoiceId = null): void
    {
        $this->assertSent(static function (Request $request) use ($invoiceId): bool {
            $path = self::path($request);

            if ($request->method() === 'POST' && $invoiceId === null && str_ends_with($path, '/invoices.json')) {
                return (int) ($request->data()['gov_save_and_send'] ?? 0) === 1;
            }

            return $request->method() === 'GET'
                && str_contains((string) parse_url($request->url(), PHP_URL_QUERY), 'send_to_ksef=yes')
                && ($invoiceId === null ? preg_match('#/invoices/\d+\.json$#', $path) === 1 : str_ends_with($path, sprintf('/invoices/%d.json', $invoiceId)));
        });
    }

    /**
     * Asserts that the invoice was sent by e-mail.
     */
    public function assertEmailSent(int $invoiceId): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), sprintf('/invoices/%d/send_by_email.json', $invoiceId)));
    }

    /**
     * Requests sent to Fakturownia, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(fn(Request $request): bool => $this->isFakturownia($request) && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @return array<string, array<array-key, mixed>|string|Closure(Request): PromiseInterface>
     */
    private static function defaults(): array
    {
        $collection = static fn(array $item): Closure => static fn(Request $request): PromiseInterface => $request->method() === 'GET'
            ? HttpFactory::response([$item])
            : HttpFactory::response($item, 201);

        return [
            '/invoices/*/attachment*' => static fn(Request $request): PromiseInterface => HttpFactory::response(
                str_contains($request->url(), 'kind=gov_upo') ? '<?xml version="1.0"?><Potwierdzenie/>' : '<?xml version="1.0"?><Faktura/>',
                200,
                ['Content-Type' => 'application/xml'],
            ),
            '/invoices/*.pdf*' => static fn(): PromiseInterface => HttpFactory::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']),
            '/invoices/*/send_by_email.json*' => ['status' => 'ok'],
            '/invoices/*/change_status.json*' => ['status' => 'ok'],
            '/invoices.json*' => static function (Request $request): PromiseInterface {
                if ($request->method() === 'GET') {
                    return HttpFactory::response([self::invoice()]);
                }

                $invoice = $request->data()['invoice'] ?? [];
                $kind = is_array($invoice) && is_string($invoice['kind'] ?? null) ? $invoice['kind'] : 'vat';
                $ksef = (int) ($request->data()['gov_save_and_send'] ?? 0) === 1;

                return HttpFactory::response(self::invoice([
                    'kind' => $kind,
                    'gov_status' => $kind === 'proforma' ? 'not_applicable' : ($ksef ? 'processing' : null),
                    'gov_id' => null,
                ]), 201);
            },
            '/invoices/*.json*' => static function (Request $request): PromiseInterface {
                if ($request->method() === 'DELETE') {
                    return HttpFactory::response('', 204);
                }

                $sent = str_contains($request->url(), 'send_to_ksef=yes');

                return HttpFactory::response(self::invoice($sent ? ['gov_status' => 'processing', 'gov_id' => null] : []));
            },
            '/banking/payments.json*' => $collection(self::payment()),
            '/banking/payment/*' => self::payment(),
            '/clients.json*' => $collection(['id' => 5, 'name' => 'ACME Sp. z o.o.', 'tax_no' => '5261040828', 'email' => 'faktury@acme.pl']),
            '/products.json*' => $collection(['id' => 7, 'name' => 'Usługa', 'code' => 'SKU-1', 'price_net' => '100.0', 'tax' => '23']),
            '/webhooks*' => static fn(Request $request): PromiseInterface => $request->method() === 'DELETE'
                ? HttpFactory::response('', 204)
                : HttpFactory::response([]),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function invoice(array $overrides = []): array
    {
        return $overrides + [
            'id' => 100,
            'number' => 'FV 1/12/2026',
            'kind' => 'vat',
            'status' => 'issued',
            'issue_date' => '2026-12-01',
            'sell_date' => '2026-12-01',
            'payment_to' => '2026-12-15',
            'price_net' => '100.0',
            'price_gross' => '123.0',
            'currency' => 'PLN',
            'buyer_name' => 'ACME Sp. z o.o.',
            'buyer_tax_no' => '5261040828',
            'token' => 'fake-token',
            'gov_status' => 'ok',
            'gov_id' => '5261040828-20261201-0100000000-AB',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function payment(): array
    {
        return ['id' => 9, 'name' => 'Payment', 'price' => '123.0', 'invoice_id' => 100, 'paid' => true, 'kind' => 'api'];
    }

    private function isFakturownia(Request $request): bool
    {
        $host = parse_url($request->url(), PHP_URL_HOST);

        return is_string($host) && ($host === $this->customHost || $host === self::DOMAIN || str_ends_with($host, '.' . self::DOMAIN));
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
