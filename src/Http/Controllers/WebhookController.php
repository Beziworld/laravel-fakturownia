<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Http\Controllers;

use Beziworld\Fakturownia\Data\Invoice;
use Beziworld\Fakturownia\Events\InvoiceChanged;
use Beziworld\Fakturownia\Events\WebhookReceived;
use Beziworld\Fakturownia\Exceptions\FakturowniaException;
use Beziworld\Fakturownia\FakturowniaClient;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;

/**
 * Receives Fakturownia webhooks.
 *
 * Fakturownia does not sign webhook requests, so authenticity rests on a
 * secret token placed in the configured webhook URL and compared in constant
 * time. Optionally the reported invoice is read again through the API before
 * listeners see it. Rejected requests get HTTP 403 (bad token) or 400
 * (unusable payload); accepted ones HTTP 200.
 */
final class WebhookController
{
    public function __construct(
        private readonly Config $config,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request, FakturowniaClient $client): Response
    {
        $secret = $this->config->get('fakturownia.webhooks.secret');
        $token = $request->query('token');

        if (! is_string($secret) || $secret === '' || ! is_string($token) || ! hash_equals($secret, $token)) {
            $this->logger->warning('Rejected Fakturownia webhook: invalid token', ['ip' => $request->ip()]);

            return new Response('', 403);
        }

        $payload = $request->isJson() ? $request->json()->all() : $request->except('token');

        if ($payload === []) {
            $this->logger->warning('Rejected Fakturownia webhook: empty payload', ['ip' => $request->ip()]);

            return new Response('', 400);
        }

        $event = self::eventName($payload);
        $this->events->dispatch(new WebhookReceived($payload, $event));

        $data = is_array($payload['invoice'] ?? null) ? $payload['invoice'] : $payload;

        if (! is_numeric($data['id'] ?? null) || (int) $data['id'] <= 0) {
            return new Response('', 200);
        }

        $verify = (bool) $this->config->get('fakturownia.webhooks.verify_with_api', true);

        try {
            $invoice = $verify ? $client->invoice((int) $data['id']) : Invoice::fromArray($data);
        } catch (FakturowniaException $exception) {
            $this->logger->warning('Fakturownia webhook invoice could not be verified: ' . $exception->getMessage(), ['invoice_id' => (int) $data['id']]);

            return new Response('', 400);
        }

        $this->events->dispatch(new InvoiceChanged($invoice, $event, $verify));

        return new Response('', 200);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function eventName(array $payload): ?string
    {
        foreach (['event', 'kind'] as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && preg_match('/^[a-z_]+:[a-z_]+$/', $value) === 1) {
                return $value;
            }
        }

        return null;
    }
}
