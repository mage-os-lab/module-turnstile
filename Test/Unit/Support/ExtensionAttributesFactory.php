<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Support;

use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionInterface;
use PHPUnit\Framework\TestCase;

/**
 * Stateful stub of the generated extension attributes interface, limited to this module's attributes.
 */
trait ExtensionAttributesFactory
{
    /**
     * @param array{provider?: ?string, action?: ?string, hostnames?: ?array} $values
     * @return ValidationConfigExtensionInterface
     */
    private function createExtensionAttributes(array $values = []): ValidationConfigExtensionInterface
    {
        /** @var TestCase $this */
        $state = new class ($values) {
            /**
             * @param array $values
             */
            public function __construct(public array $values)
            {
            }
        };
        $stub = $this->createStub(TurnstileValidationConfigExtensionInterface::class);
        $stub->method('getMageosCaptchaProvider')
            ->willReturnCallback(static fn () => $state->values['provider'] ?? null);
        $stub->method('getMageosExpectedAction')
            ->willReturnCallback(static fn () => $state->values['action'] ?? null);
        $stub->method('getMageosExpectedHostnames')
            ->willReturnCallback(static fn () => $state->values['hostnames'] ?? null);
        $stub->method('setMageosCaptchaProvider')->willReturnCallback(
            static function ($value) use ($state, &$stub) {
                $state->values['provider'] = $value;
                return $stub;
            }
        );
        $stub->method('setMageosExpectedAction')->willReturnCallback(
            static function ($value) use ($state, &$stub) {
                $state->values['action'] = $value;
                return $stub;
            }
        );
        $stub->method('setMageosExpectedHostnames')->willReturnCallback(
            static function ($value) use ($state, &$stub) {
                $state->values['hostnames'] = $value;
                return $stub;
            }
        );
        return $stub;
    }
}
