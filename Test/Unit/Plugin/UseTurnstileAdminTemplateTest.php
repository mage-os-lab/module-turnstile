<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Plugin;

use Magento\ReCaptchaUi\Block\ReCaptcha;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use MageOS\Turnstile\Plugin\UseTurnstileAdminTemplate;
use PHPUnit\Framework\TestCase;

class UseTurnstileAdminTemplateTest extends TestCase
{
    public function testTurnstileFormGetsOwnTemplate(): void
    {
        $block = $this->block('user_login', ['rendering' => ['provider' => 'mageos_turnstile']]);
        $block->expects($this->once())->method('setTemplate')->with(UseTurnstileAdminTemplate::TEMPLATE);

        $this->plugin(true)->beforeToHtml($block);
    }

    public function testGoogleFormKeepsTemplate(): void
    {
        $block = $this->block('user_login', ['rendering' => ['sitekey' => 'google']]);
        $block->expects($this->never())->method('setTemplate');

        $this->plugin(true)->beforeToHtml($block);
    }

    public function testDisabledFormIsNotResolved(): void
    {
        $block = $this->block('user_login', []);
        $block->expects($this->never())->method('getCaptchaUiConfig');
        $block->expects($this->never())->method('setTemplate');

        $this->plugin(false)->beforeToHtml($block);
    }

    public function testBlockWithoutFormKeyIsIgnored(): void
    {
        $block = $this->block(null, []);
        $block->expects($this->never())->method('getCaptchaUiConfig');

        $this->plugin(true)->beforeToHtml($block);
    }

    private function plugin(bool $enabled): UseTurnstileAdminTemplate
    {
        $isEnabled = $this->createStub(IsCaptchaEnabledInterface::class);
        $isEnabled->method('isCaptchaEnabledFor')->willReturn($enabled);
        return new UseTurnstileAdminTemplate($isEnabled);
    }

    private function block(?string $key, array $config): ReCaptcha
    {
        $block = $this->getMockBuilder(ReCaptcha::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getData', 'getCaptchaUiConfig', 'setTemplate'])
            ->getMock();
        $block->method('getData')->with('recaptcha_for')->willReturn($key);
        $block->method('getCaptchaUiConfig')->willReturn($config);
        return $block;
    }
}
