<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\ResourceConnection;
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
     * Record the token as used; false when it had already been recorded.
     *
     * @param string $token
     * @return bool
     */
    public function consume(string $token): bool
    {
        $connection = $this->resourceConnection->getConnection();
        try {
            $connection->insert(
                $this->resourceConnection->getTableName(self::TABLE),
                [
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => $connection->formatDate($this->dateTime->gmtTimestamp() + self::TTL_SECONDS),
                ]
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
