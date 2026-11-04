<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Exceptions;

use Throwable;

/**
 * Raised when Fakturownia rejects a request or cannot be reached.
 *
 * Validation errors (HTTP 422) are available per field through errors().
 */
final class ApiException extends FakturowniaException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        string $message,
        private readonly ?int $httpStatus = null,
        private readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function fromResponse(array $payload, int $httpStatus): self
    {
        $message = $payload['message'] ?? $payload['error'] ?? null;
        $errors = [];

        if (is_array($message)) {
            foreach ($message as $field => $messages) {
                $errors[(string) $field] = array_values(array_filter(is_array($messages) ? $messages : [$messages], is_string(...)));
            }

            $description = implode('; ', array_map(static fn(string $field, array $list): string => $field . ': ' . implode(', ', $list), array_keys($errors), $errors));
        } else {
            $description = is_string($message) && $message !== '' ? $message : sprintf('request failed with HTTP status %d', $httpStatus);
        }

        return new self('Fakturownia error: ' . $description, $httpStatus, $errors);
    }

    public static function transport(Throwable $previous): self
    {
        return new self('Could not connect to Fakturownia: ' . $previous->getMessage(), previous: $previous);
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }
}
