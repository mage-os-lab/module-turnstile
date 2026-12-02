<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\ExpectedHostnames;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class ExpectedHostnamesTest extends TestCase
{
    /**
     * @var array<string, mixed> "path|scope|scopeCode" => value as ScopeConfigInterface returns it
     */
    private array $config = [];

    /**
     * @var array<int, array{id: int, website: int, active: bool}>
     */
    private array $stores = [];

    /**
     * @var string[]
     */
    private array $logs = [];

    public function testFrontendConfiguredListWins(): void
    {
        $this->config[ExpectedHostnames::XML_PATH_FRONTEND . '|website|']
            = "Shop.Example.com\nhttps://m.example.com/path, bad_host!";
        $this->addStore(1, 1);
        $this->config['web/secure/base_url|store|1'] = 'https://base.example.com/';

        $this->assertSame(['shop.example.com', 'm.example.com'], $this->subject()->forFrontend());
    }

    #[DataProvider('unusableExplicitLists')]
    public function testFrontendUnusableExplicitListIsEmptyAndLoggedOnceWithoutFallback(string $list): void
    {
        $this->config[ExpectedHostnames::XML_PATH_FRONTEND . '|website|'] = $list;
        $this->addStore(1, 1);
        $this->config['web/secure/base_url|store|1'] = 'https://shop.example.com/';
        $subject = $this->subject();

        $this->assertSame([], $subject->forFrontend());
        $this->assertSame([], $subject->forFrontend());
        $this->assertCount(1, $this->logs);
        $this->assertStringContainsString('storefront', $this->logs[0]);
    }

    public static function unusableExplicitLists(): array
    {
        return [
            'no valid host' => ['bad_host! https:// ,'],
            'unresolved placeholder' => ['{{base_url}}'],
            'placeholder next to a valid host' => ["shop.example.com\n{{secure_base_url}}"],
            'placeholder inside a URL' => ['https://{{host}}/'],
        ];
    }

    public function testFrontendFallbackUsesBaseUrlsOfActiveStoresOfCurrentWebsite(): void
    {
        $this->addStore(1, 1);
        $this->addStore(2, 1);
        $this->addStore(3, 2);
        $this->addStore(4, 1, false);
        $this->config['web/unsecure/base_url|store|1'] = 'http://one.example.com/';
        $this->config['web/secure/base_url|store|1'] = 'https://one.example.com/';
        $this->config['web/unsecure/base_link_url|store|2'] = 'http://link.example.com/';
        $this->config['web/secure/base_url|store|2'] = 'https://de.example.com/';
        $this->config['web/secure/base_url|store|3'] = 'https://outlet.example.com/';
        $this->config['web/secure/base_url|store|4'] = 'https://closed.example.com/';

        $this->assertSame(
            ['one.example.com', 'link.example.com', 'de.example.com'],
            $this->subject()->forFrontend()
        );
    }

    public function testFrontendResolvesToEmptyListWhenNothingUsable(): void
    {
        $this->addStore(1, 1);
        $this->config['web/secure/base_url|store|1'] = '{{secure_base_url}}';

        $this->assertSame([], $this->subject()->forFrontend());
    }

    public function testBackendUsesAdminStoreUnsecureBaseUrlWhenSecureIsNotUsedInAdmin(): void
    {
        $this->config['web/unsecure/base_url|store|admin'] = 'http://admin.example.com/';
        $this->config['web/secure/base_url|store|admin'] = 'https://secure.example.com/';
        $this->config['web/unsecure/base_link_url|store|admin'] = 'http://link.example.com/';
        $this->config['web/unsecure/base_url|default|'] = 'http://default-scope.example.com/';

        $this->assertSame(['admin.example.com'], $this->subject()->forBackend());
    }

    public function testBackendUsesAdminStoreSecureBaseUrlWhenUsedInAdmin(): void
    {
        $this->config['web/secure/use_in_adminhtml|default|'] = '1';
        $this->config['web/unsecure/base_url|store|admin'] = 'http://shop.example.com/';
        $this->config['web/secure/base_url|store|admin'] = 'https://admin.example.com/';

        $this->assertSame(['admin.example.com'], $this->subject()->forBackend());
    }

    public function testBackendUsesCustomAdminUrlWhenEnabled(): void
    {
        $this->config['admin/url/use_custom|default|'] = '1';
        $this->config['admin/url/custom|default|'] = 'https://backoffice.example.com/';
        $this->config['web/unsecure/base_url|store|admin'] = 'http://shop.example.com/';

        $this->assertSame(['backoffice.example.com'], $this->subject()->forBackend());
    }

    #[DataProvider('customAdminUrls')]
    public function testCustomAdminUrlHostnameParsing(string $url, array $expected): void
    {
        $this->config['admin/url/use_custom|default|'] = '1';
        $this->config['admin/url/custom|default|'] = $url;

        $this->assertSame($expected, $this->subject()->forBackend());
    }

    public static function customAdminUrls(): array
    {
        return [
            [' https://user:p@ss@Admin.Example.com.:443/path?q#f ', ['admin.example.com']],
            ['//admin.example.com/', ['admin.example.com']],
            ['admin.example.com:80/path', ['admin.example.com']],
            ['admin.example.com/path:80', ['admin.example.com']],
            ['admin.example.com:80?query', []],
            ['https://admin.example.com:65535/', ['admin.example.com']],
            ['https://admin.example.com:65536/', []],
            ['https://admin.example.com:000080/', []],
            ['https://admin.example.com:+80/', ['admin.example.com']],
            ['https://admin.example.com:8tail/', ['admin.example.com']],
            ['https://admin.example.com:abc/', []],
            ["https://admin.example.com\n/", []],
            ['https:///admin.example.com/', []],
            ['https://[::1]/', []],
            ['file:///admin.example.com/', []],
        ];
    }

    public function testBackendUnusableExplicitListIsEmptyWithoutFallback(): void
    {
        $this->config[ExpectedHostnames::XML_PATH_BACKEND . '|default|'] = '{{base_url}}';
        $this->config['web/unsecure/base_url|store|admin'] = 'http://admin.example.com/';

        $this->assertSame([], $this->subject()->forBackend());
        $this->assertCount(1, $this->logs);
        $this->assertStringContainsString('admin', $this->logs[0]);
    }

    /**
     * @param int $id
     * @param int $websiteId
     * @param bool $active
     * @return void
     */
    private function addStore(int $id, int $websiteId, bool $active = true): void
    {
        $this->stores[] = ['id' => $id, 'website' => $websiteId, 'active' => $active];
    }

    /**
     * @return ExpectedHostnames
     */
    private function subject(): ExpectedHostnames
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope = 'default', $scopeCode = null) {
                return $this->config[$path . '|' . $scope . '|' . ($scopeCode ?? '')] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            fn (string $path): bool => (bool)($this->config[$path . '|default|'] ?? false)
        );

        $storeObjects = [];
        foreach ($this->stores as $data) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($data['id']);
            $store->method('getWebsiteId')->willReturn($data['website']);
            $store->method('getIsActive')->willReturn($data['active'] ? 1 : 0);
            $storeObjects[] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($storeObjects);
        if ($storeObjects !== []) {
            $storeManager->method('getStore')->willReturn($storeObjects[0]);
        }

        return new ExpectedHostnames($scopeConfig, $storeManager, new OncePerRequestLogger($this->logger()));
    }

    /**
     * @return AbstractLogger
     */
    private function logger(): AbstractLogger
    {
        $logs = &$this->logs;
        return new class ($logs) extends AbstractLogger {
            /**
             * @param array $logs
             */
            public function __construct(private array &$logs)
            {
            }

            /**
             * @inheritdoc
             */
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = (string)$message;
            }
        };
    }
}
