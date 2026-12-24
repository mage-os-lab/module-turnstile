<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Plugin;

use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use MageOS\Turnstile\Plugin\FailClosedWhenKeysMissing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FailClosedWhenKeysMissingTest extends TestCase
{
    #[DataProvider('turnstileTypes')]
    public function testTurnstileWithMissingKeysStaysEnabledAndLogsCriticalOnce(string $type): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('critical');
        $plugin = $this->plugin($type, $logger);
        $subject = $this->createStub(IsCaptchaEnabledInterface::class);

        $this->assertTrue($plugin->afterIsCaptchaEnabledFor($subject, false, 'contact'));
        $this->assertTrue($plugin->afterIsCaptchaEnabledFor($subject, false, 'customer_login'));
    }

    public static function turnstileTypes(): array
    {
        return [
            'area type' => ['mageos_turnstile'],
            'global frontend type' => ['frontend_mageos_turnstile'],
            'global admin type' => ['admin_mageos_turnstile'],
        ];
    }

    public function testFormSetToNoStaysDisabled(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('critical');

        $this->assertFalse(
            $this->plugin(null, $logger)->afterIsCaptchaEnabledFor(
                $this->createStub(IsCaptchaEnabledInterface::class),
                false,
                'contact'
            )
        );
    }

    public function testOtherTypeWithMissingKeysStaysDisabled(): void
    {
        $this->assertFalse(
            $this->plugin('recaptcha_v3', $this->createStub(LoggerInterface::class))->afterIsCaptchaEnabledFor(
                $this->createStub(IsCaptchaEnabledInterface::class),
                false,
                'contact'
            )
        );
    }

    public function testEnabledResultIsKept(): void
    {
        $this->assertTrue(
            $this->plugin('mageos_turnstile', $this->createStub(LoggerInterface::class))->afterIsCaptchaEnabledFor(
                $this->createStub(IsCaptchaEnabledInterface::class),
                true,
                'contact'
            )
        );
    }

    private function plugin(?string $type, LoggerInterface $logger): FailClosedWhenKeysMissing
    {
        $resolver = $this->createStub(CaptchaTypeResolverInterface::class);
        $resolver->method('getCaptchaTypeFor')->willReturn($type);
        return new FailClosedWhenKeysMissing($resolver, new CaptchaType(), new OncePerRequestLogger($logger));
    }
}
