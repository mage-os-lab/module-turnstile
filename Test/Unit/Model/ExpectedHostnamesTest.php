<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\ExpectedHostnames;
use PHPUnit\Framework\TestCase;

class ExpectedHostnamesTest extends TestCase
{
    public function testFrontendConfiguredListWins(): void
    {
        $subject = $this->subject(
            [
                ExpectedHostnames::XML_PATH_FRONTEND . '|website|'
                    => "Shop.Example.com\nhttps://m.example.com/path, bad_host!",
            ],
            []
        );

        $this->assertSame(['shop.example.com', 'm.example.com'], $subject->forFrontend());
    }

    public function testFrontendFallsBackToBaseUrlHostsOfCurrentWebsiteOnly(): void
    {
        $subject = $this->subject(
            [
                'web/unsecure/base_url|store|1' => 'http://one.example.com/',
                'web/secure/base_url|store|1' => 'https://one.example.com/',
                'web/unsecure/base_link_url|store|2' => 'http://two.example.com/',
                'web/secure/base_link_url|store|2' => '{{secure_base_url}}',
                'web/secure/base_url|store|3' => 'https://other-website.example.com/',
            ],
            [[1, 1], [2, 1], [3, 2]]
        );

        $this->assertSame(['one.example.com', 'two.example.com'], $subject->forFrontend());
    }

    public function testFrontendResolvesToEmptyListWhenNothingUsable(): void
    {
        $subject = $this->subject(['web/secure/base_url|store|1' => '{{secure_base_url}}'], [[1, 1]]);

        $this->assertSame([], $subject->forFrontend());
    }

    public function testBackendUsesAdminBaseUrl(): void
    {
        $subject = $this->subject(
            [
                'web/unsecure/base_url|default|' => 'http://admin.example.com/',
                'web/secure/base_url|default|' => 'https://admin.example.com/',
            ],
            []
        );

        $this->assertSame(['admin.example.com'], $subject->forBackend());
    }

    public function testBackendUsesCustomAdminUrlWhenEnabled(): void
    {
        $subject = $this->subject(
            [
                'admin/url/use_custom|default|' => '1',
                'admin/url/custom|default|' => 'https://backoffice.example.com/',
                'web/secure/base_url|default|' => 'https://shop.example.com/',
            ],
            []
        );

        $this->assertSame(['backoffice.example.com'], $subject->forBackend());
    }

    /**
     * @param array<string, string> $config "path|scope|scopeCode" => value
     * @param array<int, array{0:int, 1:int}> $stores [storeId, websiteId]; the current store is the first
     */
    private function subject(array $config, array $stores): ExpectedHostnames
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static function (string $path, string $scope = 'default', $scopeCode = null) use ($config) {
                $scope = $scope === ScopeConfigInterface::SCOPE_TYPE_DEFAULT ? 'default' : $scope;
                return $config[$path . '|' . $scope . '|' . ($scopeCode ?? '')] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool)($config[$path . '|default|'] ?? false)
        );

        $storeObjects = [];
        foreach ($stores as [$storeId, $websiteId]) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($storeId);
            $store->method('getWebsiteId')->willReturn($websiteId);
            $storeObjects[] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($storeObjects);
        if ($storeObjects !== []) {
            $storeManager->method('getStore')->willReturn($storeObjects[0]);
        }

        return new ExpectedHostnames($scopeConfig, $storeManager);
    }
}
