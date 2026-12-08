<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Input of POST /invoices.json for a correction invoice ("faktura korygująca").
 *
 * The corrected invoice is referenced by its id; with KSeF enabled the link
 * is mandatory and the seller and buyer identification cannot change.
 */
final readonly class CorrectionRequest
{
    /**
     * @param list<CorrectionPosition> $positions
     * @param array<string, mixed> $attributes Any other invoice fields, e.g. ['client_id' => 5, 'description' => '...'].
     */
    public function __construct(
        public int $invoiceId,
        public string $reason,
        public array $positions,
        public ?DateTimeInterface $issueDate = null,
        public ?string $number = null,
        public array $attributes = [],
    ) {
        if ($invoiceId <= 0) {
            throw new InvalidArgumentException('A correction needs the id of the corrected invoice.');
        }

        if ($positions === []) {
            throw new InvalidArgumentException('A correction needs at least one position.');
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A correction needs a reason.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'kind' => 'correction',
            'correction_reason' => $this->reason,
            'invoice_id' => $this->invoiceId,
            'from_invoice_id' => $this->invoiceId,
            'issue_date' => $this->issueDate?->format('Y-m-d'),
            'number' => $this->number,
            'positions' => array_map(static fn(CorrectionPosition $position): array => $position->toArray(), $this->positions),
        ], static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
