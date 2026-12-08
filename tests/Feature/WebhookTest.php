<?php

declare(strict_types=1);

use Beziworld\Fakturownia\Events\InvoiceChanged;
use Beziworld\Fakturownia\Events\WebhookReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('fakturownia.webhooks.secret', 'hook-secret');
    require __DIR__ . '/../../routes/fakturownia.php';
    Event::fake([WebhookReceived::class, InvoiceChanged::class]);
});

it('verifies the invoice through the API and dispatches events', function (): void {
    Http::fake([FAKTUROWNIA . '/invoices/100.json' => Http::response(INVOICE)]);

    $this->postJson('/fakturownia/webhook?token=hook-secret', ['kind' => 'invoice:update', 'invoice' => ['id' => 100, 'buyer_name' => 'Forged']])
        ->assertOk();

    Event::assertDispatched(WebhookReceived::class, fn(WebhookReceived $event): bool => $event->event === 'invoice:update');
    Event::assertDispatched(InvoiceChanged::class, fn(InvoiceChanged $event): bool => $event->verified
        && $event->invoice->buyerName === 'ACME Sp. z o.o.'
        && $event->invoice->isInKsef()
        && $event->event === 'invoice:update');
});

it('can trust the payload without an API call', function (): void {
    config()->set('fakturownia.webhooks.verify_with_api', false);
    Http::fake();

    $this->post('/fakturownia/webhook?token=hook-secret', ['id' => '100', 'kind' => 'vat', 'number' => 'FV 1'])->assertOk();

    Http::assertNothingSent();
    Event::assertDispatched(InvoiceChanged::class, fn(InvoiceChanged $event): bool => ! $event->verified && $event->invoice->number === 'FV 1' && $event->event === null);
});

it('rejects requests without the secret token', function (string $url): void {
    $this->postJson($url, ['invoice' => ['id' => 100]])->assertForbidden();

    Event::assertNothingDispatched();
})->with(['/fakturownia/webhook', '/fakturownia/webhook?token=wrong']);

it('rejects all requests when no secret is configured', function (): void {
    config()->set('fakturownia.webhooks.secret', null);

    $this->postJson('/fakturownia/webhook?token=', ['invoice' => ['id' => 100]])->assertForbidden();
});

it('rejects empty payloads and invoices that cannot be verified', function (): void {
    Http::fake([FAKTUROWNIA . '/*' => Http::response(['message' => 'Not found'], 404)]);

    $this->postJson('/fakturownia/webhook?token=hook-secret', [])->assertStatus(400);
    $this->postJson('/fakturownia/webhook?token=hook-secret', ['invoice' => ['id' => 999]])->assertStatus(400);

    Event::assertNotDispatched(InvoiceChanged::class);
});

it('acknowledges events without an invoice', function (): void {
    $this->postJson('/fakturownia/webhook?token=hook-secret', ['event' => 'client:create', 'client' => ['id' => 5]])->assertOk();

    Event::assertDispatched(WebhookReceived::class, fn(WebhookReceived $event): bool => $event->event === 'client:create');
    Event::assertNotDispatched(InvoiceChanged::class);
});
