<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model\System\Message;

use Magento\Config\App\Config\Source\RuntimeConfigSource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\System\Message\PlaceholderBaseUrl;
use PHPUnit\Framework\TestCase;

class PlaceholderBaseUrlTest extends TestCase
{
    /**
     * @var array Stored configuration in the database, by scope
     */
    private array $database = [];

    /**
     * @var array|null The "system" section of app/etc/env.php and config.php
     */
    private ?array $deployment = null;

    /**
     * @var array<string, mixed> "path|scope|code" => processed value
     */
    private array $config = ['recaptcha_frontend/type_for|website|outlet' => ['contact' => 'mageos_turnstile']];

    /**
     * @var int
     */
    private int $rawReads = 0;

    public function testShownForDefaultScopePlaceholderWithoutExplicitLists(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = '{{base_url}}';

        $message = $this->message();

        $this->assertTrue($message->isDisplayed());
        $this->assertSame(MessageInterface::SEVERITY_MAJOR, $message->getSeverity());
        $this->assertStringContainsString('default:web/unsecure/base_url', (string)$message->getText());
    }

    public function testShownForEnvPhpStoreScopePlaceholderOfAWebsiteWithoutList(): void
    {
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|base'] = 'shop.example.com';
        $this->deployment['stores']['outlet_en']['web']['secure']['base_url'] = '{{unsecure_base_url}}';

        $this->assertTrue($this->message()->isDisplayed());
    }

    public function testHiddenWhenTheAffectedAreasHaveExplicitLists(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = '{{base_url}}';
        $this->database['stores']['admin']['web']['secure']['base_url'] = '{{base_url}}';
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|base'] = 'shop.example.com';
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|outlet'] = 'outlet.example';
        $this->config['recaptcha_backend/type_mageos_turnstile/expected_hostnames|default|'] = 'admin.example.com';

        $this->assertFalse($this->message()->isDisplayed());
    }

    public function testAdminStorePlaceholderNeedsAnAdminList(): void
    {
        $this->database['stores']['admin']['web']['secure']['base_url'] = '{{base_url}}';
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|base'] = 'shop.example.com';
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|outlet'] = 'outlet.example';

        $this->assertTrue($this->message()->isDisplayed());
    }

    public function testShownWhenAnExpectedHostnamesSettingHoldsAPlaceholder(): void
    {
        $this->database['websites']['base']['recaptcha_frontend']['type_mageos_turnstile']['expected_hostnames']
            = '{{base_url}}';
        $this->config['recaptcha_frontend/type_mageos_turnstile/expected_hostnames|website|base'] = 'http://req/';

        $message = $this->message();

        $this->assertTrue($message->isDisplayed());
        $this->assertStringContainsString(
            'websites/base:recaptcha_frontend/type_mageos_turnstile/expected_hostnames',
            (string)$message->getText()
        );
    }

    public function testHiddenWithStoredUrlsAndNoRawReadUntilAsked(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = 'http://shop.example.com/';
        $this->database['default']['web']['unsecure']['base_link_url'] = '{{unsecure_base_url}}';

        $message = $this->message();
        $this->assertSame(0, $this->rawReads);

        $this->assertFalse($message->isDisplayed());
        $message->isDisplayed();
        $this->assertSame(2, $this->rawReads);
    }

    public function testStoredValuesAreNotReadWhenNoFormUsesTurnstile(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = '{{base_url}}';
        $this->config = ['recaptcha_frontend/type_for|website|base' => ['contact' => 'recaptcha_v3']];

        $this->assertFalse($this->message()->isDisplayed());
        $this->assertSame(0, $this->rawReads);
    }

    public function testShownWhenOnlyAnAdminFormUsesTurnstile(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = '{{base_url}}';
        $this->config = ['recaptcha_backend/type_for|default|' => ['user_login' => 'mageos_turnstile']];

        $this->assertTrue($this->message()->isDisplayed());
    }

    public function testIdentityDependsOnTheOffendingPaths(): void
    {
        $this->database['default']['web']['unsecure']['base_url'] = '{{base_url}}';
        $first = $this->message()->getIdentity();
        $this->database['default']['web']['secure']['base_url'] = '{{base_url}}';
        $second = $this->message()->getIdentity();

        $this->assertStringStartsWith('mageos_turnstile_placeholder_base_url_', $first);
        $this->assertNotSame($first, $second);
    }

    /**
     * @return PlaceholderBaseUrl
     */
    private function message(): PlaceholderBaseUrl
    {
        $runtime = $this->createStub(RuntimeConfigSource::class);
        $runtime->method('get')->willReturnCallback(function () {
            $this->rawReads++;
            return $this->database;
        });
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnCallback(function ($key = null) {
            $this->rawReads++;
            return $key === 'system' ? $this->deployment : null;
        });
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path, string $scope = 'default', $code = null) => $this->config[$path . '|' . $scope . '|'
                . ($code ?? '')] ?? null
        );

        $websites = [];
        foreach ([1 => 'base', 2 => 'outlet'] as $id => $code) {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getId')->willReturn($id);
            $website->method('getCode')->willReturn($code);
            $websites[$id] = $website;
        }
        $outletEn = $this->createStub(StoreInterface::class);
        $outletEn->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn($websites);
        $storeManager->method('getWebsite')->willReturnCallback(static fn ($id) => $websites[(int)$id]);
        $storeManager->method('getStore')->willReturnCallback(
            static fn ($code) => $code === 'outlet_en' ? $outletEn : throw new \RuntimeException('unknown store')
        );

        return new PlaceholderBaseUrl($runtime, $deploymentConfig, $scopeConfig, $storeManager);
    }
}
