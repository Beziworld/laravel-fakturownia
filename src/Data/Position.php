<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Data;

use InvalidArgumentException;

/**
 * Invoice line.
 *
 * Prices are decimal amounts in the invoice currency. Give either the net
 * unit price or the gross total; Fakturownia computes the rest. The tax is a
 * rate ("23", "8", "5", "0") or "zw" / "np".
 */
final readonly class Position
{
    /**
     * @param array<string, mixed> $attributes Any other position fields, e.g. ['code' => 'SKU-1', 'discount_percent' => 10].
     */
    public function __construct(
        public string $name,
        public float $quantity = 1,
        public string $tax = '23',
        public ?float $netPrice = null,
        public ?float $totalGrossPrice = null,
        public string $unit = 'szt.',
        public ?string $gtuCode = null,
        public array $attributes = [],
    ) {
        if ($netPrice === null && $totalGrossPrice === null) {
            throw new InvalidArgumentException('A position needs a net unit price or a total gross price.');
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'quantity' => $this->quantity,
            'quantity_unit' => $this->unit,
            'tax' => $this->tax,
            'price_net' => $this->netPrice,
            'total_price_gross' => $this->totalGrossPrice,
            'gtu_code' => $this->gtuCode,
        ], static fn(mixed $value): bool => $value !== null) + $this->attributes;
    }
}
