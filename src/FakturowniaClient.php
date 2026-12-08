<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia;

use Beziworld\Fakturownia\Data\CorrectionRequest;
use Beziworld\Fakturownia\Data\Invoice;
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Exceptions\ApiException;
use Beziworld\Fakturownia\Support\HttpLogger;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * Client of the Fakturownia API.
 */
class FakturowniaClient
{
    private const array STATUSES = ['issued', 'sent', 'paid', 'partial', 'rejected'];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly FakturowniaConfig $config,
        private readonly ?LoggerInterface $logger = null,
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
        return $this->storeInvoice($request->toArray($this->config->departmentId), $sendToKsef);
    }

    /**
     * Creates a correction invoice for an existing invoice; with $sendToKsef (or the configured default)
     * it is submitted to KSeF on save.
     */
    public function createCorrection(CorrectionRequest $request, ?bool $sendToKsef = null): Invoice
    {
        return $this->storeInvoice($request->toArray(), $sendToKsef);
    }

    /**
     * Creates a proforma invoice; proformas are never submitted to KSeF.
     */
    public function createProforma(InvoiceRequest $request): Invoice
    {
        return $this->storeInvoice(['kind' => 'proforma'] + $request->toArray($this->config->departmentId), false);
    }

    /**
     * Issues a VAT invoice from a proforma; the new invoice keeps the proforma as its source document.
     *
     * @param array<string, mixed> $attributes Fields that override the copied ones, e.g. ['issue_date' => '2026-12-01'].
     */
    public function convertProformaToInvoice(int $proformaId, ?bool $sendToKsef = null, array $attributes = []): Invoice
    {
        return $this->storeInvoice(['copy_invoice_from' => $proformaId, 'kind' => 'vat'] + $attributes, $sendToKsef);
    }

    public function invoice(int $id): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', sprintf('/invoices/%d.json', $id))));
    }

    /**
     * Invoices matching the filters, e.g. ['period' => 'this_month'], ['period' => 'more', 'date_from' => '2026-01-01',
     * 'date_to' => '2026-01-31'], ['client_id' => 5], ['kind' => 'vat'], ['number' => 'FV 1/2026'].
     *
     * @param array<string, scalar|list<scalar>> $filters
     * @return list<Invoice>
     */
    public function invoices(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $payload = $this->json($this->send('GET', '/invoices.json', $filters + ['page' => $page, 'per_page' => min(100, max(1, $perPage))]));

        return array_values(array_map(Invoice::fromArray(...), array_filter($payload, is_array(...))));
    }

    /**
     * Invoices issued (or, with $dateType "paid_date" / "transaction_date", paid or sold) within the date range.
     *
     * @param array<string, mixed> $filters Additional filters, e.g. ['kind' => 'vat'] or ['kinds' => ['vat', 'correction']].
     * @return list<Invoice>
     */
    public function invoicesBetween(DateTimeInterface $from, DateTimeInterface $to, array $filters = [], int $page = 1, int $perPage = 25, string $dateType = 'issue_date'): array
    {
        return $this->invoices([
            'period' => 'more',
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'search_date_type' => $dateType,
        ] + $filters, $page, $perPage);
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

        $payload = $this->json($this->send('POST', sprintf('/invoices/%d/send_by_email.json', $id), $query, []));

        // A refused delivery (e.g. no KSeF number yet) is reported with HTTP 200 and "status": "error".
        if (($payload['status'] ?? null) === 'error') {
            throw ApiException::fromResponse($payload, 200);
        }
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
     * Reads only the KSeF state of the invoice: status, KSeF number, errors and verification link.
     */
    public function ksefStatus(int $id): Invoice
    {
        return Invoice::fromArray($this->json($this->send('GET', sprintf('/invoices/%d.json', $id), [
            'fields' => ['invoice' => 'id,number,kind,gov_status,gov_id,gov_send_date,gov_sell_date,gov_error_messages,gov_verification_link,gov_link,gov_corrected_invoice_number'],
        ])));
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
     * Payments registered in the account.
     *
     * @param array<string, scalar> $filters Filters of the payments list, e.g. ['include' => 'invoices'].
     * @return list<array<array-key, mixed>>
     */
    public function payments(array $filters = [], int $page = 1): array
    {
        return array_values(array_filter($this->json($this->send('GET', '/banking/payments.json', $filters + ['page' => $page])), is_array(...)));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function payment(int $id): array
    {
        return $this->json($this->send('GET', sprintf('/banking/payment/%d.json', $id)));
    }

    /**
     * Payments connected with the invoice.
     *
     * @return list<array<array-key, mixed>>
     */
    public function invoicePayments(int $invoiceId): array
    {
        $payments = $this->json($this->send('GET', sprintf('/invoices/%d.json', $invoiceId), [
            'additional_fields' => ['invoice' => 'connected_payments'],
        ]))['connected_payments'] ?? [];

        return is_array($payments) ? array_values(array_filter($payments, is_array(...))) : [];
    }

    /**
     * Webhooks configured in the account.
     *
     * @return list<array<array-key, mixed>>
     */
    public function webhooks(): array
    {
        return array_values(array_filter($this->json($this->send('GET', '/webhooks.json')), is_array(...)));
    }

    public function deleteWebhook(int $id): void
    {
        $this->send('DELETE', sprintf('/webhooks/%d.json', $id));
    }

    /**
     * @param array<string, mixed> $invoice
     */
    private function storeInvoice(array $invoice, ?bool $sendToKsef): Invoice
    {
        $body = ['invoice' => $invoice];

        if ($sendToKsef ?? $this->config->sendToKsef) {
            $body['gov_save_and_send'] = 1;
        }

        return Invoice::fromArray($this->json($this->send('POST', '/invoices.json', body: $body)));
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, array $query = [], ?array $body = null): Response
    {
        $request = $this->http
            ->createPendingRequest()
            ->baseUrl($this->config->baseUrl)
            ->acceptJson()
            ->withToken($this->config->apiToken)
            ->timeout($this->config->timeout)
            ->withUserAgent('beziworld-laravel-fakturownia/1.0');

        // The API token travels in the Authorization header, the documented and recommended way.
        $options = [];

        if ($body !== null && $body !== [] && in_array($method, ['POST', 'PUT'], true)) {
            $options['json'] = $body;
        }

        // List parameters use the "name[]=value" form understood by the API, e.g. kinds[]=vat&kinds[]=proforma.
        if ($query !== []) {
            $path .= '?' . (string) preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        }

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'Fakturownia'));
        }

        // Only reads are repeated. Writes (POST/PUT/DELETE) and the KSeF submission, which the API
        // exposes as a GET with send_to_ksef=yes, create or change documents without an idempotency
        // key, so a retry could issue a duplicate invoice, e-mail or KSeF submission.
        if ($method === 'GET' && ! array_key_exists('send_to_ksef', $query)) {
            $request = $this->config->retryPolicy()->apply($request);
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
