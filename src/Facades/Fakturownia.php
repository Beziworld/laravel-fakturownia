<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Facades;

use Beziworld\Fakturownia\FakturowniaClient;
use Beziworld\Fakturownia\Testing\FakturowniaFake;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Fakturownia\Data\Invoice createInvoice(\Beziworld\Fakturownia\Data\InvoiceRequest $request, ?bool $sendToKsef = null)
 * @method static \Beziworld\Fakturownia\Data\Invoice createCorrection(\Beziworld\Fakturownia\Data\CorrectionRequest $request, ?bool $sendToKsef = null)
 * @method static \Beziworld\Fakturownia\Data\Invoice createProforma(\Beziworld\Fakturownia\Data\InvoiceRequest $request)
 * @method static \Beziworld\Fakturownia\Data\Invoice convertProformaToInvoice(int $proformaId, ?bool $sendToKsef = null, array<string, mixed> $attributes = [])
 * @method static \Beziworld\Fakturownia\Data\Invoice invoice(int $id)
 * @method static list<\Beziworld\Fakturownia\Data\Invoice> invoices(array<string, scalar|list<scalar>> $filters = [], int $page = 1, int $perPage = 25)
 * @method static list<\Beziworld\Fakturownia\Data\Invoice> invoicesBetween(\DateTimeInterface $from, \DateTimeInterface $to, array<string, mixed> $filters = [], int $page = 1, int $perPage = 25, string $dateType = 'issue_date')
 * @method static \Beziworld\Fakturownia\Data\Invoice updateInvoice(int $id, array<string, mixed> $fields)
 * @method static void deleteInvoice(int $id)
 * @method static string pdf(int $id, string $printOption = 'original')
 * @method static void sendByEmail(int $id, list<string> $to = [], ?string $cc = null, bool $attachPdf = true)
 * @method static void changeStatus(int $id, string $status)
 * @method static void markAsPaid(int $id)
 * @method static \Beziworld\Fakturownia\Data\Invoice sendToKsef(int $id)
 * @method static \Beziworld\Fakturownia\Data\Invoice ksefStatus(int $id)
 * @method static string ksefXml(int $id)
 * @method static string ksefUpo(int $id)
 * @method static list<array<array-key, mixed>> clients(array<string, scalar> $filters = [], int $page = 1)
 * @method static array<array-key, mixed> createClient(array<string, mixed> $client)
 * @method static list<array<array-key, mixed>> products(int $page = 1)
 * @method static array<array-key, mixed> createProduct(array<string, mixed> $product)
 * @method static array<array-key, mixed> addPayment(int $invoiceId, float $amount, string $name = 'Payment', bool $paid = true)
 * @method static list<array<array-key, mixed>> payments(array<string, scalar> $filters = [], int $page = 1)
 * @method static array<array-key, mixed> payment(int $id)
 * @method static list<array<array-key, mixed>> invoicePayments(int $invoiceId)
 * @method static list<array<array-key, mixed>> webhooks()
 * @method static void deleteWebhook(int $id)
 * @method static \Beziworld\Fakturownia\FakturowniaConfig config()
 *
 * @see FakturowniaClient
 */
final class Fakturownia extends Facade
{
    /**
     * Replaces Fakturownia HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see FakturowniaFake::fake().
     */
    public static function fake(array $responses = []): FakturowniaFake
    {
        /** @var array<string, array<array-key, mixed>|string|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertInvoiceCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertInvoiceCreated($callback);
    }

    public static function assertSentToKsef(?int $invoiceId = null): void
    {
        self::testDouble()->assertSentToKsef($invoiceId);
    }

    public static function assertEmailSent(int $invoiceId): void
    {
        self::testDouble()->assertEmailSent($invoiceId);
    }

    protected static function getFacadeAccessor(): string
    {
        return FakturowniaClient::class;
    }

    private static function testDouble(): FakturowniaFake
    {
        $app = static::getFacadeApplication();
        $account = $app?->make(Config::class)->get('fakturownia.account');
        $host = is_string($account) && preg_match('#^https?://#i', $account) === 1 ? parse_url($account, PHP_URL_HOST) : null;

        return new FakturowniaFake($app?->make(HttpFactory::class) ?? new HttpFactory(), is_string($host) ? $host : null);
    }
}
