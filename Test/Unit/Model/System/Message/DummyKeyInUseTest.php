<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model\System\Message;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\DummyKeys;
use MageOS\Turnstile\Model\System\Message\DummyKeyInUse;
use PHPUnit\Framework\TestCase;

class DummyKeyInUseTest extends TestCase
{
    public function testShownWhenAWebsiteUsesTheDummySecret(): void
    {
        $this->assertTrue($this->message([
            'recaptcha_frontend/type_mageos_turnstile/private_key|website|2' => '1x0000000000000000000000000000000AA',
        ])->isDisplayed());
    }

    public function testShownWhenAdminUsesADummySiteKey(): void
    {
        $this->assertTrue($this->message([
            'recaptcha_backend/type_mageos_turnstile/public_key|default|' => '3x00000000000000000000FF',
        ])->isDisplayed());
    }

    public function testHiddenWithProductionKeys(): void
    {
        $this->assertFalse($this->message([
            'recaptcha_frontend/type_mageos_turnstile/public_key|default|' => '0x4AAAAAAAsiteKey',
            'recaptcha_frontend/type_mageos_turnstile/private_key|default|' => '0x4AAAAAAAsecret',
        ])->isDisplayed());
    }

    /**
     * @param array<string, string> $config
     */
    private function message(array $config): DummyKeyInUse
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope = 'default', $code = null)
                => $config[$path . '|' . $scope . '|' . $code] ?? null
        );
        $websites = [];
        foreach ([1, 2] as $id) {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getId')->willReturn($id);
            $websites[] = $website;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn($websites);
        return new DummyKeyInUse($scopeConfig, $storeManager, new DummyKeys());
    }
}
