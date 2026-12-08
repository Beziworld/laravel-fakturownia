<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Events;

use Beziworld\Fakturownia\Data\Invoice;

/**
 * Dispatched when a webhook reports a created or updated invoice, including
 * the assignment of a KSeF number.
 *
 * With webhook verification enabled the invoice comes from the API, not
 * from the webhook request.
 */
final readonly class InvoiceChanged
{
    /**
     * @param string|null $event Event name such as "invoice:update", when the payload carries one.
     */
    public function __construct(
        public Invoice $invoice,
        public ?string $event = null,
        public bool $verified = false,
    ) {}
}
