<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Shared single-use record of accepted tokens; the primary key makes consumption atomic across workers.
 */
class ConsumedTokenStore
{
    public const TABLE = 'mageos_turnstile_consumed_token';

    /**
     * Cloudflare tokens are valid for 300 s after issue, so a record of that age outlives the token.
     */
    private const TTL_SECONDS = 300;

    /**
     * @param ResourceConnection $resourceConnection
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Record the token as used; false when an unexpired record of it exists.
     *
     * A record left over from an expired token (until the hourly purge) is removed and the insert retried once.
     *
     * @param string $token
     * @return bool
     */
    public function consume(string $token): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::TABLE);
        $hash = hash('sha256', $token);
        $now = $this->dateTime->gmtTimestamp();
        if ($this->insert($connection, $table, $hash, $now)) {
            return true;
        }
        $deleted = $connection->delete(
            $table,
            ['token_hash = ?' => $hash, 'expires_at < ?' => $connection->formatDate($now)]
        );
        return $deleted > 0 && $this->insert($connection, $table, $hash, $now);
    }

    /**
     * Insert a record; false when the hash is already recorded.
     *
     * @param AdapterInterface $connection
     * @param string $table
     * @param string $hash
     * @param int $now
     * @return bool
     */
    private function insert(AdapterInterface $connection, string $table, string $hash, int $now): bool
    {
        try {
            $connection->insert(
                $table,
                ['token_hash' => $hash, 'expires_at' => $connection->formatDate($now + self::TTL_SECONDS)]
            );
        } catch (DuplicateException) {
            return false;
        }
        return true;
    }

    /**
     * Delete records whose token can no longer be valid.
     *
     * @return int Number of deleted rows
     */
    public function purgeExpired(): int
    {
        $connection = $this->resourceConnection->getConnection();
        return $connection->delete(
            $this->resourceConnection->getTableName(self::TABLE),
            ['expires_at < ?' => $connection->formatDate($this->dateTime->gmtTimestamp())]
        );
    }
}
