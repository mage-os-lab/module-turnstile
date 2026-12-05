<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use MageOS\Turnstile\Model\ActionMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActionMapperTest extends TestCase
{
    #[DataProvider('validIdentifiers')]
    public function testValidIdentifierIsUnchanged(string $key): void
    {
        $this->assertSame($key, (new ActionMapper())->map($key));
    }

    public static function validIdentifiers(): array
    {
        return [
            'customer_login' => ['customer_login'],
            'place_order' => ['place_order'],
            'contact' => ['contact'],
            'exactly 32' => [str_repeat('a', 32)],
            'dash' => ['paypal-payflowpro'],
        ];
    }

    #[DataProvider('invalidIdentifiers')]
    public function testInvalidIdentifierMapsToCloudflareAlphabetDeterministically(string $key): void
    {
        $mapper = new ActionMapper();
        $action = $mapper->map($key);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{1,32}$/D', $action);
        $this->assertSame($action, $mapper->map($key));
    }

    public static function invalidIdentifiers(): array
    {
        return [
            'too long' => [str_repeat('a', 33)],
            'dots' => ['vendor.custom.form'],
            'empty' => [''],
            'unicode' => ['formularz_zamówienia'],
        ];
    }

    public function testLongIdentifiersSharingAPrefixMapToDifferentActions(): void
    {
        $mapper = new ActionMapper();
        $prefix = str_repeat('x', 40);

        $this->assertNotSame($mapper->map($prefix . 'one'), $mapper->map($prefix . 'two'));
    }
}
