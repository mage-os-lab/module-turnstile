<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use MageOS\Turnstile\Model\ConsumedTokenStore;
use PHPUnit\Framework\TestCase;

class ConsumedTokenStoreTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /**
     * @var array<string, true>
     */
    private array $rows = [];

    public function testFirstUseIsRecordedAsHashWithExpiry(): void
    {
        $inserted = [];
        $store = $this->store(function (string $table, array $bind) use (&$inserted): int {
            $inserted[] = [$table, $bind];
            return 1;
        });

        $this->assertTrue($store->consume('XXXX.DUMMY.TOKEN.XXXX'));
        $this->assertSame(
            [[
                'mageos_turnstile_consumed_token',
                [
                    'token_hash' => hash('sha256', 'XXXX.DUMMY.TOKEN.XXXX'),
                    'expires_at' => gmdate('Y-m-d H:i:s', self::NOW + 300),
                ],
            ]],
            $inserted
        );
    }

    public function testDuplicateTokenIsRejected(): void
    {
        $store = $this->store(function (string $table, array $bind): int {
            if (isset($this->rows[$bind['token_hash']])) {
                throw new DuplicateException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');
            }
            $this->rows[$bind['token_hash']] = true;
            return 1;
        });

        $this->assertTrue($store->consume('token-a'));
        $this->assertFalse($store->consume('token-a'));
        $this->assertTrue($store->consume('token-b'));
    }

    public function testOtherDatabaseErrorsPropagate(): void
    {
        $store = $this->store(static function (): int {
            throw new \RuntimeException('server gone away');
        });

        $this->expectException(\RuntimeException::class);
        $store->consume('token');
    }

    public function testPurgeDeletesOnlyExpiredRows(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('formatDate')->willReturnCallback(static fn (int $ts) => gmdate('Y-m-d H:i:s', $ts));
        $connection->expects($this->once())->method('delete')
            ->with('mageos_turnstile_consumed_token', ['expires_at < ?' => gmdate('Y-m-d H:i:s', self::NOW)])
            ->willReturn(3);

        $this->assertSame(3, $this->storeWith($connection)->purgeExpired());
    }

    private function store(callable $insert): ConsumedTokenStore
    {
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('formatDate')->willReturnCallback(static fn (int $ts) => gmdate('Y-m-d H:i:s', $ts));
        $connection->method('insert')->willReturnCallback($insert);
        return $this->storeWith($connection);
    }

    private function storeWith(AdapterInterface $connection): ConsumedTokenStore
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);
        return new ConsumedTokenStore($resource, $dateTime);
    }
}
