<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\Locale\ResolverInterface;
use MageOS\Turnstile\Model\LanguageMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LanguageMapperTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function locales(): array
    {
        return [
            'exact pair' => ['pl_PL', 'pl-pl'],
            'us english' => ['en_US', 'en-us'],
            'unsupported region falls back to language' => ['en_GB', 'en'],
            'swiss german' => ['de_CH', 'de'],
            'brazilian portuguese' => ['pt_BR', 'pt-br'],
            'portugal portuguese' => ['pt_PT', 'pt'],
            'simplified chinese' => ['zh_Hans_CN', 'zh-cn'],
            'traditional chinese hong kong' => ['zh_Hant_HK', 'zh-tw'],
            'unsupported language' => ['cy_GB', 'auto'],
            'empty' => ['', 'auto'],
        ];
    }

    #[DataProvider('locales')]
    public function testMapsLocale(string $locale, string $expected): void
    {
        $this->assertSame($expected, $this->mapper($locale)->mapLocale($locale));
    }

    public function testAutoFollowsCurrentLocale(): void
    {
        $this->assertSame('de-de', $this->mapper('de_DE')->resolve('auto'));
        $this->assertSame('de-de', $this->mapper('de_DE')->resolve(''));
    }

    public function testExplicitSettingWins(): void
    {
        $this->assertSame('fr', $this->mapper('de_DE')->resolve(' FR '));
    }

    private function mapper(string $locale): LanguageMapper
    {
        $resolver = $this->createStub(ResolverInterface::class);
        $resolver->method('getLocale')->willReturn($locale);
        return new LanguageMapper($resolver);
    }
}
