<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fails when a security-relevant registration disappears from the module configuration.
 */
class WiringTest extends TestCase
{
    #[DataProvider('plugins')]
    public function testPluginIsRegisteredAndEnabled(string $target, string $class, ?string $sortOrder): void
    {
        $plugins = $this->xpath('etc/di.xml')->query(
            sprintf('/config/type[@name="%s"]/plugin[@type="%s"]', $target, $class)
        );

        $this->assertSame(1, $plugins->length, $class . ' is not registered on ' . $target);
        $plugin = $plugins->item(0);
        $this->assertNotContains(
            strtolower(trim($plugin->getAttribute('disabled'))),
            ['true', '1'],
            $class . ' is disabled'
        );
        if ($sortOrder !== null) {
            $this->assertSame($sortOrder, $plugin->getAttribute('sortOrder'));
        }
    }

    public static function plugins(): array
    {
        return [
            'validator dispatch' => [
                'Magento\ReCaptchaValidationApi\Api\ValidatorInterface',
                'MageOS\Turnstile\Plugin\DispatchTurnstileValidation',
                '100',
            ],
            'fail-closed enablement' => [
                'Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface',
                'MageOS\Turnstile\Plugin\FailClosedWhenKeysMissing',
                null,
            ],
            'validation config action' => [
                'Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface',
                'MageOS\Turnstile\Plugin\SetExpectedActionOnValidationConfig',
                null,
            ],
            'ui config action' => [
                'Magento\ReCaptchaUi\Model\UiConfigResolverInterface',
                'MageOS\Turnstile\Plugin\SetActionOnUiConfig',
                null,
            ],
        ];
    }

    #[DataProvider('secretPaths')]
    public function testSecretIsSensitiveAndEnvironmentSpecific(string $path): void
    {
        foreach (['sensitive', 'environment'] as $argument) {
            $items = $this->xpath('etc/di.xml')->query(sprintf(
                '/config/type[@name="Magento\Config\Model\Config\TypePool"]/arguments/argument[@name="%s"]'
                . '/item[@name="%s"]',
                $argument,
                $path
            ));
            $this->assertSame(1, $items->length, $path . ' missing from TypePool ' . $argument);
            $this->assertSame('1', trim($items->item(0)->textContent));
        }
    }

    public static function secretPaths(): array
    {
        return [
            'frontend' => ['recaptcha_frontend/type_mageos_turnstile/private_key'],
            'backend' => ['recaptcha_backend/type_mageos_turnstile/private_key'],
        ];
    }

    public function testConsumedTokenHashIsThePrimaryKey(): void
    {
        $columns = $this->xpath('etc/db_schema.xml')->query(
            '/schema/table[@name="mageos_turnstile_consumed_token"]'
            . '/constraint[@xsi:type="primary"][@referenceId="PRIMARY"]/column'
        );

        $this->assertSame(1, $columns->length);
        $this->assertSame('token_hash', $columns->item(0)->getAttribute('name'));
    }

    /**
     * @param string $file
     * @return \DOMXPath
     */
    private function xpath(string $file): \DOMXPath
    {
        $document = new \DOMDocument();
        $this->assertTrue($document->load(dirname(__DIR__, 2) . '/' . $file));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        return $xpath;
    }
}
