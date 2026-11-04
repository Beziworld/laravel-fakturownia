<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends FakturowniaException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('Fakturownia "%s" is not configured. Set %s in the environment.', $key, $env));
    }
}
