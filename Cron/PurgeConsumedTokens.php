<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Cron;

use MageOS\Turnstile\Model\ConsumedTokenStore;

/**
 * Hourly removal of expired replay records.
 */
class PurgeConsumedTokens
{
    /**
     * @param ConsumedTokenStore $store
     */
    public function __construct(
        private readonly ConsumedTokenStore $store
    ) {
    }

    /**
     * Delete expired replay records.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->store->purgeExpired();
    }
}
