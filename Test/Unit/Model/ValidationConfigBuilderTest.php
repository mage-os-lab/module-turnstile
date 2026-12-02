<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionFactory;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Model\ValidationConfigBuilder;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\TestCase;

class ValidationConfigBuilderTest extends TestCase
{
    use ExtensionAttributesFactory;

    public function testBuildsFreshProviderMarkedInstanceOnEveryCall(): void
    {
        $remoteAddress = $this->createStub(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.7');
        $factory = $this->createStub(ValidationConfigExtensionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->createExtensionAttributes());
        $builder = new ValidationConfigBuilder($remoteAddress, $factory);

        $first = $builder->build('secret', 'site-key', ['shop.example.com']);
        $second = $builder->build('secret', 'site-key', ['shop.example.com']);

        $this->assertInstanceOf(ValidationConfig::class, $first);
        $this->assertNotSame($first, $second);
        $this->assertNotSame($first->getExtensionAttributes(), $second->getExtensionAttributes());
        $this->assertSame('secret', $first->getPrivateKey());
        $this->assertSame('203.0.113.7', $first->getRemoteIp());
        $this->assertSame(CaptchaType::CODE, $first->getExtensionAttributes()->getMageosCaptchaProvider());
        $this->assertSame(['shop.example.com'], $first->getExtensionAttributes()->getMageosExpectedHostnames());
        $this->assertSame('', $first->getExtensionAttributes()->getMageosExpectedAction());
        $this->assertTrue($first->isSiteKeyConfigured());
        $this->assertFalse($builder->build('secret', ' ', ['shop.example.com'])->isSiteKeyConfigured());
    }
}
