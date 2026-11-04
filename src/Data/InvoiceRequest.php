<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Input of POST /invoices.json.
 *
 * Seller data come from the account or the configured department. The buyer
 * is matched to an existing client by name, tax number and e-mail unless a
 * client id is given.
 */
final readonly class InvoiceRequest
{
    /**
     * @param list<Position> $positions
     * @param array<string, mixed> $attributes Any other invoice fields, e.g. ['split_payment' => 1, 'description' => '...', 'oid' => 'order-1'].
     */
    public function __construct(
        public array $positions,
        public string $kind = 'vat',
        public ?string $buyerName = null,
        public ?string $buyerTaxNo = null,
        public ?string $buyerEmail = null,
        public ?string $buyerStreet = null,
        public ?string $buyerPostCode = null,
        public ?string $buyerCity = null,
        public ?string $buyerCountry = null,
        public ?int $clientId = null,
        public ?DateTimeInterface $issueDate = null,
        public ?DateTimeInterface $sellDate = null,
        public ?DateTimeInterface $paymentTo = null,
        public string $paymentType = 'transfer',
        public string $currency = 'PLN',
        public ?string $number = null,
        public ?string $status = null,
        public array $attributes = [],
    ) {
        if ($positions === []) {
            throw new InvalidArgumentException('An invoice needs at least one position.');
        }

        if ($clientId === null && $buyerName === null) {
            throw new InvalidArgumentException('Give a buyer name or an existing client id.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(?int $defaultDepartmentId = null): array
    {
        $invoice = [
            'kind' => $this->kind,
            'number' => $this->number,
            'issue_date' => $this->issueDate?->format('Y-m-d'),
            'sell_date' => $this->sellDate?->format('Y-m-d'),
            'payment_to' => $this->paymentTo?->format('Y-m-d'),
            'payment_type' => $this->paymentType,
            'currency' => strtoupper($this->currency),
            'status' => $this->status,
            'client_id' => $this->clientId,
            'buyer_name' => $this->buyerName,
            'buyer_tax_no' => $this->buyerTaxNo,
            'buyer_email' => $this->buyerEmail,
            'buyer_street' => $this->buyerStreet,
            'buyer_post_code' => $this->buyerPostCode,
            'buyer_city' => $this->buyerCity,
            'buyer_country' => $this->buyerCountry,
            'department_id' => $defaultDepartmentId,
            'positions' => array_map(static fn(Position $position): array => $position->toArray(), $this->positions),
        ];

        return array_filter($invoice, static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
