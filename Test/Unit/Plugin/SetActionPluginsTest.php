<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Plugin;

use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use MageOS\Turnstile\Model\ActionMapper;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Plugin\SetActionOnUiConfig;
use MageOS\Turnstile\Plugin\SetExpectedActionOnValidationConfig;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\TestCase;

class SetActionPluginsTest extends TestCase
{
    use ExtensionAttributesFactory;

    public function testValidationConfigOfTurnstileGetsMappedFormAction(): void
    {
        $config = new ValidationConfig(
            'k',
            '',
            '',
            $this->createExtensionAttributes(['provider' => 'mageos_turnstile'])
        );
        $plugin = new SetExpectedActionOnValidationConfig(new ActionMapper());

        $plugin->afterGet($this->createStub(ValidationConfigResolverInterface::class), $config, 'customer_login');

        $this->assertSame('customer_login', $config->getExtensionAttributes()->getMageosExpectedAction());
    }

    public function testValidationConfigOfOtherProviderIsUntouched(): void
    {
        $attributes = $this->createExtensionAttributes(['provider' => null]);
        $config = $this->createStub(ValidationConfigInterface::class);
        $config->method('getExtensionAttributes')->willReturn($attributes);
        $plugin = new SetExpectedActionOnValidationConfig(new ActionMapper());

        $result = $plugin->afterGet($this->createStub(ValidationConfigResolverInterface::class), $config, 'contact');

        $this->assertSame($config, $result);
        $this->assertNull($attributes->getMageosExpectedAction());
    }

    public function testUiConfigOfTurnstileGetsMappedFormAction(): void
    {
        $plugin = new SetActionOnUiConfig(new ActionMapper());
        $result = $plugin->afterGet(
            $this->createStub(UiConfigResolverInterface::class),
            ['rendering' => ['provider' => 'mageos_turnstile', 'action' => '']],
            'place_order'
        );

        $this->assertSame('place_order', $result['rendering']['action']);
    }

    public function testUiConfigOfGoogleIsUntouched(): void
    {
        $google = ['rendering' => ['sitekey' => 'x'], 'invisible' => false];
        $plugin = new SetActionOnUiConfig(new ActionMapper());

        $this->assertSame(
            $google,
            $plugin->afterGet($this->createStub(UiConfigResolverInterface::class), $google, 'contact')
        );
    }
}
