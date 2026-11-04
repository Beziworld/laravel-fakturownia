<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia;

use Beziworld\Fakturownia\Data\Invoice;
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Exceptions\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

/**
 * Client of the Fakturownia API.
 */
class FakturowniaClient
{
    private const array STATUSES = ['issued', 'sent', 'paid', 'partial', 'rejected'];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly FakturowniaConfig $config,
    ) {}

    public function config(): FakturowniaConfig
    {
        return $this->config;
    }

    /**
     * Creates an invoice; with $sendToKsef (or the configured default) it is submitted to KSeF on save.
     */
    public function createInvoice(InvoiceRequest $request, ?bool $sendToKsef = null): Invoice
    {
        $body = ['invoice' => $request->toArray($this->config->departmentId)];

        if ($sendToKsef ?? $this->config->sendToKsef) {
            $body['gov_save_and_send'] = 1;
        }

        return Invoice::fromArray($this->json($this->send('POST', '/invoices.json', body: $body)));
    }

    public function invoice(int $id): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', sprintf('/invoices/%d.json', $id))));
    }

    /**
     * Invoices matching the filters, e.g. ['period' => 'this_month'], ['period' => 'more', 'date_from' => '2026-01-01',
     * 'date_to' => '2026-01-31'], ['client_id' => 5], ['kind' => 'vat'], ['number' => 'FV 1/2026'].
     *
     * @param array<string, scalar> $filters
     * @return list<Invoice>
     */
    public function invoices(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $payload = $this->json($this->send('GET', '/invoices.json', $filters + ['page' => $page, 'per_page' => min(100, max(1, $perPage))]));

        return array_values(array_map(Invoice::fromArray(...), array_filter($payload, is_array(...))));
    }

    /**
     * Updates fields of an invoice, e.g. ['buyer_email' => 'new@example.com'].
     *
     * @param array<string, mixed> $fields
     */
    public function updateInvoice(int $id, array $fields): Invoice
    {
        return Invoice::fromArray($this->json($this->send('PUT', sprintf('/invoices/%d.json', $id), body: ['invoice' => $fields])));
    }

    public function deleteInvoice(int $id): void
    {
        $this->send('DELETE', sprintf('/invoices/%d.json', $id));
    }

    /**
     * PDF of the invoice.
     *
     * @param string $printOption "original", "copy", "original_and_copy" or "duplicate".
     */
    public function pdf(int $id, string $printOption = 'original'): string
    {
        return $this->send('GET', sprintf('/invoices/%d.pdf', $id), ['print_option' => $printOption])->body();
    }

    /**
     * Sends the invoice by e-mail, to the buyer address or to the given recipients (up to 5).
     *
     * @param list<string> $to
     */
    public function sendByEmail(int $id, array $to = [], ?string $cc = null, bool $attachPdf = true): void
    {
        $query = array_filter([
            'email_to' => $to === [] ? null : implode(',', $to),
            'email_cc' => $cc,
            'email_pdf' => $attachPdf ? 'true' : null,
        ], static fn(?string $value): bool => $value !== null);

        $this->send('POST', sprintf('/invoices/%d/send_by_email.json', $id), $query, []);
    }

    /**
     * Changes the status: "issued", "sent", "paid", "partial" or "rejected".
     */
    public function changeStatus(int $id, string $status): void
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported invoice status "%s".', $status));
        }

        $this->send('POST', sprintf('/invoices/%d/change_status.json', $id), ['status' => $status], []);
    }

    public function markAsPaid(int $id): void
    {
        $this->changeStatus($id, 'paid');
    }

    /**
     * Submits an existing invoice to KSeF; check isInKsef() / ksefStatus on the returned invoice.
     */
    public function sendToKsef(int $id): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', sprintf('/invoices/%d.json', $id), ['send_to_ksef' => 'yes'])));
    }

    /**
     * Structured XML of the invoice as sent to KSeF.
     */
    public function ksefXml(int $id): string
    {
        return $this->send('GET', sprintf('/invoices/%d/attachment', $id), ['kind' => 'gov'])->body();
    }

    /**
     * Official acknowledgement of receipt (UPO) issued by KSeF.
     */
    public function ksefUpo(int $id): string
    {
        return $this->send('GET', sprintf('/invoices/%d/attachment', $id), ['kind' => 'gov_upo'])->body();
    }

    /**
     * @param array<string, scalar> $filters e.g. ['tax_no' => '5261040828'], ['email' => '...'], ['name' => '...'].
     * @return list<array<array-key, mixed>>
     */
    public function clients(array $filters = [], int $page = 1): array
    {
        return array_values(array_filter($this->json($this->send('GET', '/clients.json', $filters + ['page' => $page])), is_array(...)));
    }

    /**
     * @param array<string, mixed> $client e.g. ['name' => 'ACME', 'tax_no' => '...', 'email' => '...', 'street' => '...'].
     * @return array<array-key, mixed>
     */
    public function createClient(array $client): array
    {
        return $this->json($this->send('POST', '/clients.json', body: ['client' => $client]));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    public function products(int $page = 1): array
    {
        return array_values(array_filter($this->json($this->send('GET', '/products.json', ['page' => $page])), is_array(...)));
    }

    /**
     * @param array<string, mixed> $product e.g. ['name' => '...', 'code' => 'SKU', 'price_net' => 100, 'tax' => '23'].
     * @return array<array-key, mixed>
     */
    public function createProduct(array $product): array
    {
        return $this->json($this->send('POST', '/products.json', body: ['product' => $product]));
    }

    /**
     * Registers a payment for an invoice.
     *
     * @return array<array-key, mixed>
     */
    public function addPayment(int $invoiceId, float $amount, string $name = 'Payment', bool $paid = true): array
    {
        return $this->json($this->send('POST', '/banking/payments.json', body: ['banking_payment' => [
            'name' => $name,
            'price' => $amount,
            'invoice_id' => $invoiceId,
            'paid' => $paid,
            'kind' => 'api',
        ]]));
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, array $query = [], ?array $body = null): Response
    {
        $request = $this->http
            ->createPendingRequest()
            ->baseUrl($this->config->baseUrl)
            ->acceptJson()
            ->timeout($this->config->timeout)
            ->withUserAgent('beziworld-laravel-fakturownia/1.0');

        $options = [];

        // The API token travels in the JSON body of writes and in the query string of reads, as documented.
        if ($body !== null && in_array($method, ['POST', 'PUT'], true)) {
            $options['json'] = ['api_token' => $this->config->apiToken] + $body;
            $options['query'] = $query;
        } else {
            $options['query'] = ['api_token' => $this->config->apiToken] + $query;
        }

        try {
            $response = $request->send($method, $path, $options);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($exception);
        }

        if ($response->failed()) {
            $payload = $response->json();

            throw ApiException::fromResponse(is_array($payload) ? $payload : [], $response->status());
        }

        return $response;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $response): array
    {
        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }
}
