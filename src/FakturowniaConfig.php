<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia;

use Beziworld\Fakturownia\Exceptions\InvalidConfiguration;
use Beziworld\Fakturownia\Support\RetryPolicy;

/**
 * Validated, immutable view of the "fakturownia" configuration file.
 */
final readonly class FakturowniaConfig
{
    public function __construct(
        public string $baseUrl,
        #[\SensitiveParameter]
        public string $apiToken,
        public ?int $departmentId = null,
        public bool $sendToKsef = false,
        public int $timeout = 30,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $account = self::string($config['account'] ?? null) ?? throw InvalidConfiguration::missing('account', 'FAKTUROWNIA_ACCOUNT');
        $baseUrl = preg_match('#^https?://#i', $account) === 1 ? rtrim($account, '/') : 'https://' . $account . '.fakturownia.pl';

        return new self(
            baseUrl: $baseUrl,
            apiToken: self::string($config['api_token'] ?? null) ?? throw InvalidConfiguration::missing('api_token', 'FAKTUROWNIA_API_TOKEN'),
            departmentId: is_numeric($config['department_id'] ?? null) ? (int) $config['department_id'] : null,
            sendToKsef: (bool) ($config['send_to_ksef'] ?? false),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: self::string(data_get($config, 'log.channel')),
        );
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
