<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Facades;

use Beziworld\Fakturownia\FakturowniaClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Fakturownia\Data\Invoice createInvoice(\Beziworld\Fakturownia\Data\InvoiceRequest $request, ?bool $sendToKsef = null)
 * @method static \Beziworld\Fakturownia\Data\Invoice invoice(int $id)
 * @method static list<\Beziworld\Fakturownia\Data\Invoice> invoices(array<string, scalar> $filters = [], int $page = 1, int $perPage = 25)
 * @method static \Beziworld\Fakturownia\Data\Invoice updateInvoice(int $id, array<string, mixed> $fields)
 * @method static void deleteInvoice(int $id)
 * @method static string pdf(int $id, string $printOption = 'original')
 * @method static void sendByEmail(int $id, list<string> $to = [], ?string $cc = null, bool $attachPdf = true)
 * @method static void changeStatus(int $id, string $status)
 * @method static void markAsPaid(int $id)
 * @method static \Beziworld\Fakturownia\Data\Invoice sendToKsef(int $id)
 * @method static string ksefXml(int $id)
 * @method static string ksefUpo(int $id)
 * @method static list<array<array-key, mixed>> clients(array<string, scalar> $filters = [], int $page = 1)
 * @method static array<array-key, mixed> createClient(array<string, mixed> $client)
 * @method static list<array<array-key, mixed>> products(int $page = 1)
 * @method static array<array-key, mixed> createProduct(array<string, mixed> $product)
 * @method static array<array-key, mixed> addPayment(int $invoiceId, float $amount, string $name = 'Payment', bool $paid = true)
 * @method static \Beziworld\Fakturownia\FakturowniaConfig config()
 *
 * @see FakturowniaClient
 */
final class Fakturownia extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FakturowniaClient::class;
    }
}
