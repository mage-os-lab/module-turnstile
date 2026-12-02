<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionFactory;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Model\ValidationConfigBuilder;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

class ValidationConfigBuilderTest extends TestCase
{
    use ExtensionAttributesFactory;

    public function testBuildsFreshProviderMarkedInstanceOnEveryCall(): void
    {
        $remoteAddress = $this->createStub(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.7');
        $factory = $this->createStub(ValidationConfigExtensionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->createExtensionAttributes());
        $builder = new ValidationConfigBuilder($remoteAddress, $factory, new OncePerRequestLogger(new NullLogger()));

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

    #[DataProvider('unusableSiteKeys')]
    public function testUnusableSiteKeyIsNotConfiguredAndLoggedOnceWithoutTheKey(string $siteKey, string $cause): void
    {
        $logs = [];
        $logger = new class ($logs) extends AbstractLogger {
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
        $factory = $this->createStub(ValidationConfigExtensionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->createExtensionAttributes());
        $builder = new ValidationConfigBuilder(
            $this->createStub(RemoteAddress::class),
            $factory,
            new OncePerRequestLogger($logger)
        );

        $this->assertFalse($builder->build('secret', $siteKey, [])->isSiteKeyConfigured());
        $this->assertFalse($builder->build('secret', $siteKey, [])->isSiteKeyConfigured());
        $this->assertCount(1, $logs);
        $this->assertStringContainsString($cause, $logs[0]);
        if (trim($siteKey) !== '') {
            $this->assertStringNotContainsString(trim($siteKey), $logs[0]);
        }
    }

    public static function unusableSiteKeys(): array
    {
        return [
            'missing' => ['', 'site key is missing'],
            'padded' => [' padded-site-key', 'site key has surrounding whitespace'],
            'blank' => ['   ', 'site key is missing'],
        ];
    }
}
