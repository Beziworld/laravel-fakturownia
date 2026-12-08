<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Console;

use Beziworld\Fakturownia\Exceptions\FakturowniaException;
use Beziworld\Fakturownia\FakturowniaClient;
use Illuminate\Console\Command;

/**
 * Verifies the credentials with a read-only request for a single invoice of the current month.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'fakturownia:ping';

    /** @var string */
    protected $description = 'Check the Fakturownia credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(FakturowniaClient::class);
            $client->invoices(['period' => 'this_month'], perPage: 1);
        } catch (FakturowniaException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Connected to Fakturownia (%s).', $client->config()->baseUrl));

        return self::SUCCESS;
    }
}
