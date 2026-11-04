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
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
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
        );
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /**
     * The invoice was accepted by KSeF and has a KSeF number.
     */
    public function isInKsef(): bool
    {
        return $this->ksefStatus === 'ok' && $this->ksefNumber !== null;
    }

    /**
     * Public link to the invoice for the buyer.
     */
    public function publicUrl(string $baseUrl): ?string
    {
        return $this->token !== null ? rtrim($baseUrl, '/') . '/invoice/' . $this->token : null;
    }
}
