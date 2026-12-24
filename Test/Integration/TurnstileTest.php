<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Integration;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Notification\MessageList;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\ConsumedTokenStore;
use MageOS\Turnstile\Model\System\Message\DummyKeyInUse;
use MageOS\Turnstile\Model\System\Message\PlaceholderBaseUrl;
use PHPUnit\Framework\TestCase;

/**
 * Exercises DI registration, storefront configuration and the replay table against Magento.
 *
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
class TurnstileTest extends TestCase
{
    public function testCaptchaTypeIsRegistered(): void
    {
        /** @var OptionSourceInterface $source */
        $source = Bootstrap::getObjectManager()->create('Magento\ReCaptchaAdminUi\Model\OptionSource\Type');

        $this->assertContains(CaptchaType::CODE, array_column($source->toOptionArray(), 'value'));
    }

    /**
     * @magentoAppArea frontend
     * @magentoConfigFixture current_website recaptcha_frontend/type_for/customer_login mageos_turnstile
     * @magentoConfigFixture current_website recaptcha_frontend/type_mageos_turnstile/public_key site-key
     * @magentoConfigFixture current_website recaptcha_frontend/type_mageos_turnstile/private_key secret-key
     */
    public function testCaptchaIsEnabledWithTurnstileAndKeysConfigured(): void
    {
        $enabled = Bootstrap::getObjectManager()->get(IsCaptchaEnabledInterface::class);

        $this->assertTrue($enabled->isCaptchaEnabledFor('customer_login'));
    }

    public function testTokenCanOnlyBeConsumedOnce(): void
    {
        $store = Bootstrap::getObjectManager()->create(ConsumedTokenStore::class);
        $token = 'integration-' . bin2hex(random_bytes(16));

        $this->assertTrue($store->consume($token));
        $this->assertFalse($store->consume($token));
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testAdminMessagesAreRegisteredInTheAdminArea(): void
    {
        $messages = array_map('get_class', Bootstrap::getObjectManager()->create(MessageList::class)->asArray());

        $this->assertContains(DummyKeyInUse::class, $messages);
        $this->assertContains(PlaceholderBaseUrl::class, $messages);
    }
}
