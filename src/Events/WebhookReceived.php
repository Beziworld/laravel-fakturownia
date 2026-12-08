<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Events;

/**
 * Dispatched for every authenticated webhook request from Fakturownia.
 */
final readonly class WebhookReceived
{
    /**
     * @param array<array-key, mixed> $payload Request data exactly as sent by Fakturownia.
     * @param string|null $event Event name such as "invoice:create", when the payload carries one.
     */
    public function __construct(
        public array $payload,
        public ?string $event = null,
    ) {}
}
