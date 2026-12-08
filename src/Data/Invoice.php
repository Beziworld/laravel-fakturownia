<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Data;

use Carbon\CarbonImmutable;

/**
 * Invoice returned by Fakturownia, including the KSeF state.
 */
final readonly class Invoice
{
    /**
     * @param array<array-key, mixed> $raw All fields returned by the API.
     * @param list<string> $ksefErrors Validation or submission errors reported for KSeF ("gov_error_messages").
     * @param int|null $fromInvoiceId Source document, e.g. the proforma a VAT invoice was issued from.
     * @param int|null $relatedInvoiceId Linked document, e.g. the invoice corrected by a correction.
     */
    public function __construct(
        public int $id,
        public ?string $number,
        public string $kind,
        public ?string $status,
        public ?CarbonImmutable $issueDate,
        public ?CarbonImmutable $sellDate,
        public ?CarbonImmutable $paymentTo,
        public ?string $priceNet,
        public ?string $priceGross,
        public ?string $currency,
        public ?string $buyerName,
        public ?string $buyerTaxNo,
        public ?string $token,
        public ?string $ksefStatus,
        public ?string $ksefNumber,
        public array $raw = [],
        public ?string $ksefSendDate = null,
        public array $ksefErrors = [],
        public ?string $ksefVerificationLink = null,
        public ?string $correctedKsefNumber = null,
        public ?int $fromInvoiceId = null,
        public ?int $relatedInvoiceId = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
        $int = static fn(string $key): ?int => is_numeric($data[$key] ?? null) && (int) $data[$key] > 0 ? (int) $data[$key] : null;
        $errors = $data['gov_error_messages'] ?? null;
        $date = static fn(string $key): ?CarbonImmutable => ($value = $string($key)) !== null ? CarbonImmutable::parse($value)->startOfDay() : null;

        return new self(
            id: is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0,
            number: $string('number'),
            kind: $string('kind') ?? 'vat',
            status: $string('status'),
            issueDate: $date('issue_date'),
            sellDate: $date('sell_date'),
            paymentTo: $date('payment_to'),
            priceNet: $string('price_net'),
            priceGross: $string('price_gross'),
            currency: $string('currency'),
            buyerName: $string('buyer_name'),
            buyerTaxNo: $string('buyer_tax_no'),
            token: $string('token'),
            ksefStatus: $string('gov_status'),
            ksefNumber: $string('gov_id'),
            raw: $data,
            ksefSendDate: $string('gov_send_date'),
            ksefErrors: array_values(array_map(
                static fn(mixed $error): string => is_scalar($error) ? (string) $error : (string) json_encode($error),
                is_array($errors) ? $errors : (is_string($errors) && $errors !== '' ? [$errors] : []),
            )),
            ksefVerificationLink: $string('gov_verification_link'),
            correctedKsefNumber: $string('gov_corrected_invoice_number'),
            fromInvoiceId: $int('from_invoice_id'),
            relatedInvoiceId: $int('invoice_id'),
        );
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /**
     * The invoice was accepted by KSeF (or the KSeF demo environment) and has a KSeF number.
     */
    public function isInKsef(): bool
    {
        return in_array($this->ksefStatus, ['ok', 'demo_ok'], true) && $this->ksefNumber !== null;
    }

    /**
     * The submission to KSeF is in progress or waits for delivery in offline mode.
     */
    public function isKsefPending(): bool
    {
        return in_array($this->ksefStatusWithoutDemoPrefix(), ['processing', 'offline'], true);
    }

    /**
     * The submission to KSeF failed; see ksefErrors for details.
     */
    public function hasKsefError(): bool
    {
        $status = $this->ksefStatusWithoutDemoPrefix();

        return $status !== null && str_ends_with($status, '_error');
    }

    public function isProforma(): bool
    {
        return $this->kind === 'proforma';
    }

    public function isCorrection(): bool
    {
        return $this->kind === 'correction';
    }

    /**
     * Public link to the invoice for the buyer.
     */
    public function publicUrl(string $baseUrl): ?string
    {
        return $this->token !== null ? rtrim($baseUrl, '/') . '/invoice/' . $this->token : null;
    }

    private function ksefStatusWithoutDemoPrefix(): ?string
    {
        return $this->ksefStatus === null ? null : (str_starts_with($this->ksefStatus, 'demo_') ? substr($this->ksefStatus, 5) : $this->ksefStatus);
    }
}
