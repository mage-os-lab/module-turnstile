<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model\Adminhtml;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\User\Model\User;
use MageOS\Turnstile\Model\Adminhtml\UiConfigProvider;
use MageOS\Turnstile\Model\LanguageMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UiConfigProviderTest extends TestCase
{
    #[DataProvider('languages')]
    public function testLanguageDoesNotReadRequestLocale(
        string $configured,
        ?string $userLocale,
        string $defaultLocale,
        string $expected
    ): void {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === 'general/locale/code' ? $defaultLocale :
                (str_ends_with($path, '/language') ? $configured : null)
        );
        $resolver = $this->createMock(ResolverInterface::class);
        $resolver->expects($this->never())->method('getLocale');
        $session = $this->createStub(Session::class);
        $user = null;
        if ($userLocale !== null) {
            $user = $this->createStub(User::class);
            $user->method('getInterfaceLocale')->willReturn($userLocale);
        }
        $session->method('__call')->willReturnCallback(
            static fn (string $method, array $arguments) => $method === 'getUser' ? $user : null
        );
        $result = (new UiConfigProvider($config, new LanguageMapper($resolver), $session))->get();
        $this->assertSame($expected, $result['rendering']['language']);
    }

    public static function languages(): array
    {
        return [
            ['FR_fr', 'pl_PL', 'de_DE', 'fr-fr'],
            ['auto', 'fil_PH', 'de_DE', 'tl-ph'],
            ['auto', null, 'pl_PL', 'pl-pl'],
            ['auto', 'cy_GB', 'de_DE', 'auto'],
            ['unsupported', null, 'pl_PL', 'auto'],
        ];
    }
}
