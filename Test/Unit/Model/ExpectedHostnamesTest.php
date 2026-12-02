<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ConfigSourceInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\ExpectedHostnames;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class ExpectedHostnamesTest extends TestCase
{
    /**
     * @var array<string, mixed> "path|scope|scopeCode" => processed value, as ScopeConfigInterface returns it
     */
    private array $config = [];

    /**
     * @var array Raw (unprocessed) configuration tree: default / websites / stores
     */
    private array $raw = [];

    /**
     * @var array<int, array{id: int, code: string, website: int, active: bool}>
     */
    private array $stores = [];

    /**
     * @var string[]
     */
    private array $logs = [];

    /**
     * @var int
     */
    private int $rawLoads = 0;

    /**
     * @var int
     */
    private int $storeListLoads = 0;

    public function testFrontendConfiguredListWinsWithoutReadingBaseUrls(): void
    {
        $this->config[ExpectedHostnames::XML_PATH_FRONTEND . '|website|']
            = "Shop.Example.com\nhttps://m.example.com/path, bad_host!";
        $this->addStore(1, 'default', 1);

        $this->assertSame(['shop.example.com', 'm.example.com'], $this->subject()->forFrontend());
        $this->assertSame(0, $this->rawLoads);
    }

    public function testFrontendExplicitListWithoutValidHostIsEmptyAndLoggedOnceWithoutFallback(): void
    {
        $this->config[ExpectedHostnames::XML_PATH_FRONTEND . '|website|'] = 'bad_host! https:// ,';
        $this->addStore(1, 'default', 1);
        $this->raw['default']['web']['secure']['base_url'] = 'https://shop.example.com/';
        $subject = $this->subject();

        $this->assertSame([], $subject->forFrontend());
        $this->assertSame([], $subject->forFrontend());
        $this->assertSame(0, $this->rawLoads);
        $this->assertCount(1, $this->logs);
        $this->assertStringContainsString('storefront', $this->logs[0]);
    }

    public function testFrontendFallbackUsesStoredBaseUrlsOfActiveStoresOfCurrentWebsite(): void
    {
        $this->addStore(1, 'default', 1);
        $this->addStore(2, 'de', 1);
        $this->addStore(3, 'outlet', 2);
        $this->addStore(4, 'closed', 1, false);
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://one.example.com/';
        $this->raw['default']['web']['secure']['base_url'] = 'https://one.example.com/';
        $this->raw['stores']['de']['web']['secure']['base_url'] = 'https://de.example.com/';
        $this->raw['stores']['de']['web']['unsecure']['base_link_url'] = 'http://link.example.com/';
        $this->raw['websites']['outlet_site']['web']['secure']['base_url'] = 'https://outlet.example.com/';
        $this->raw['stores']['outlet']['web']['secure']['base_url'] = 'https://outlet.example.com/';
        $this->raw['stores']['closed']['web']['secure']['base_url'] = 'https://closed.example.com/';

        $this->assertSame(
            ['one.example.com', 'link.example.com', 'de.example.com'],
            $this->subject()->forFrontend()
        );
    }

    public function testFrontendFallbackDropsPlaceholderDerivedValues(): void
    {
        $this->addStore(1, 'default', 1);
        $this->raw['default']['web']['unsecure']['base_url'] = '{{base_url}}';
        $this->raw['default']['web']['unsecure']['base_link_url'] = '{{unsecure_base_url}}';
        $this->raw['default']['web']['secure']['base_url'] = '{{unsecure_base_url}}';
        $this->raw['default']['web']['secure']['base_link_url'] = '{{secure_base_url}}';
        $this->config['web/secure/base_url|store|1'] = 'https://attacker-chosen-host.example/';

        $this->assertSame([], $this->subject()->forFrontend());
    }

    public function testFrontendFallbackKeepsStoredValuesNextToPlaceholders(): void
    {
        $this->addStore(1, 'default', 1);
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://shop.example.com/';
        $this->raw['default']['web']['unsecure']['base_link_url'] = '{{unsecure_base_url}}';
        $this->raw['default']['web']['secure']['base_url'] = '{{unsecure_base_url}}';

        $this->assertSame(['shop.example.com'], $this->subject()->forFrontend());
    }

    public function testFrontendIsMemoizedPerWebsite(): void
    {
        $this->addStore(1, 'default', 1);
        $this->raw['default']['web']['secure']['base_url'] = 'https://shop.example.com/';
        $subject = $this->subject();

        $subject->forFrontend();
        $subject->forFrontend();
        $subject->forFrontend();

        $this->assertSame(1, $this->rawLoads);
        $this->assertSame(1, $this->storeListLoads);
    }

    public function testBackendUsesUnsecureBaseUrlWhenSecureIsNotUsedInAdmin(): void
    {
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://admin.example.com/';
        $this->raw['default']['web']['secure']['base_url'] = 'https://secure.example.com/';
        $this->raw['default']['web']['unsecure']['base_link_url'] = 'http://link.example.com/';

        $this->assertSame(['admin.example.com'], $this->subject()->forBackend());
    }

    public function testBackendUsesSecureBaseUrlWhenUsedInAdmin(): void
    {
        $this->config['web/secure/use_in_adminhtml|default|'] = '1';
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://shop.example.com/';
        $this->raw['default']['web']['secure']['base_url'] = 'https://admin.example.com/';
        $this->raw['default']['web']['secure']['base_link_url'] = 'https://link.example.com/';

        $this->assertSame(['admin.example.com'], $this->subject()->forBackend());
    }

    public function testBackendIgnoresStoreLevelBaseUrls(): void
    {
        $this->addStore(1, 'default', 1);
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://admin.example.com/';
        $this->raw['stores']['default']['web']['unsecure']['base_url'] = 'http://storefront.example.com/';

        $this->assertSame(['admin.example.com'], $this->subject()->forBackend());
    }

    public function testBackendUsesCustomAdminUrlWhenEnabled(): void
    {
        $this->config['admin/url/use_custom|default|'] = '1';
        $this->raw['default']['admin']['url']['custom'] = 'https://backoffice.example.com/';
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://shop.example.com/';

        $this->assertSame(['backoffice.example.com'], $this->subject()->forBackend());
    }

    public function testBackendDropsPlaceholderDerivedAdminUrl(): void
    {
        $this->raw['default']['web']['unsecure']['base_url'] = '{{base_url}}';

        $this->assertSame([], $this->subject()->forBackend());
    }

    public function testBackendExplicitListWithoutValidHostIsEmptyWithoutFallback(): void
    {
        $this->config[ExpectedHostnames::XML_PATH_BACKEND . '|default|'] = '***';
        $this->raw['default']['web']['unsecure']['base_url'] = 'http://admin.example.com/';

        $this->assertSame([], $this->subject()->forBackend());
        $this->assertSame(0, $this->rawLoads);
        $this->assertCount(1, $this->logs);
    }

    /**
     * @param int $id
     * @param string $code
     * @param int $websiteId
     * @param bool $active
     * @return void
     */
    private function addStore(int $id, string $code, int $websiteId, bool $active = true): void
    {
        $this->stores[] = ['id' => $id, 'code' => $code, 'website' => $websiteId, 'active' => $active];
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
            $store->method('getCode')->willReturn($data['code']);
            $store->method('getWebsiteId')->willReturn($data['website']);
            $store->method('getIsActive')->willReturn($data['active'] ? 1 : 0);
            $storeObjects[] = $store;
        }
        $websites = [];
        foreach ([1 => 'base', 2 => 'outlet_site'] as $id => $code) {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getId')->willReturn($id);
            $website->method('getCode')->willReturn($code);
            $websites[$id] = $website;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturnCallback(function () use ($storeObjects) {
            $this->storeListLoads++;
            return $storeObjects;
        });
        if ($storeObjects !== []) {
            $storeManager->method('getStore')->willReturn($storeObjects[0]);
        }
        $storeManager->method('getWebsite')->willReturnCallback(static fn ($id) => $websites[(int)$id]);

        $rawConfig = $this->createStub(ConfigSourceInterface::class);
        $rawConfig->method('get')->willReturnCallback(function (string $path = '') {
            $this->rawLoads++;
            return $path === '' ? $this->raw : null;
        });

        return new ExpectedHostnames(
            $scopeConfig,
            $storeManager,
            $rawConfig,
            new OncePerRequestLogger($this->logger())
        );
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
