<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model\Frontend;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use MageOS\Turnstile\Model\Frontend\UiConfigProvider;
use MageOS\Turnstile\Model\LanguageMapper;
use PHPUnit\Framework\TestCase;

class UiConfigProviderTest extends TestCase
{
    public function testRenderingContractForTheFrontendPacket(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['recaptcha_frontend/type_mageos_turnstile/public_key', 'website', null, ' 1x00000000000000000000AA '],
            ['recaptcha_frontend/type_mageos_turnstile/theme', 'store', null, 'dark'],
            ['recaptcha_frontend/type_mageos_turnstile/size', 'store', null, 'flexible'],
            ['recaptcha_frontend/type_mageos_turnstile/appearance', 'store', null, 'execute'],
            ['recaptcha_frontend/type_mageos_turnstile/language', 'store', null, ''],
        ]);

        $localeResolver = $this->createStub(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn('pl_PL');

        $this->assertSame(
            [
                'rendering' => [
                    'sitekey' => '1x00000000000000000000AA',
                    'theme' => 'dark',
                    'size' => 'flexible',
                    'appearance' => 'execute',
                    'language' => 'pl-pl',
                    'action' => '',
                    'response-field-name' => 'g-recaptcha-response',
                    'provider' => 'mageos_turnstile',
                ],
                'invisible' => true,
            ],
            (new UiConfigProvider($scopeConfig, new LanguageMapper($localeResolver)))->get()
        );
    }
}
