<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Data;

use InvalidArgumentException;

/**
 * Line of a correction invoice: the state of a position before and after the correction.
 *
 * Amounts are gross totals of the line in the invoice currency. The quantity
 * and gross total of the correction line are the differences between the
 * state after and the state before, as Fakturownia expects them.
 */
final readonly class CorrectionPosition
{
    /**
     * @param array<string, mixed> $attributes Any other position fields, e.g. ['quantity_unit' => 'h'].
     */
    public function __construct(
        public string $name,
        public float $quantityBefore,
        public float $totalGrossBefore,
        public float $quantityAfter,
        public float $totalGrossAfter,
        public string $tax = '23',
        public ?string $nameAfter = null,
        public array $attributes = [],
    ) {
        if ($quantityBefore < 0 || $quantityAfter < 0) {
            throw new InvalidArgumentException('Quantities before and after the correction cannot be negative.');
        }
    }

    /**
     * Position that is removed from the invoice entirely.
     */
    public static function removal(string $name, float $quantity, float $totalGross, string $tax = '23'): self
    {
        return new self($name, $quantity, $totalGross, 0, 0, $tax);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->nameAfter ?? $this->name,
            'quantity' => round($this->quantityAfter - $this->quantityBefore, 4),
            'total_price_gross' => round($this->totalGrossAfter - $this->totalGrossBefore, 2),
            'tax' => $this->tax,
            'kind' => 'correction',
            'correction_before_attributes' => [
                'name' => $this->name,
                'quantity' => $this->quantityBefore,
                'total_price_gross' => $this->totalGrossBefore,
                'tax' => $this->tax,
                'kind' => 'correction_before',
            ],
            'correction_after_attributes' => [
                'name' => $this->nameAfter ?? $this->name,
                'quantity' => $this->quantityAfter,
                'total_price_gross' => $this->totalGrossAfter,
                'tax' => $this->tax,
                'kind' => 'correction_after',
            ],
        ] + $this->attributes;
    }
}
