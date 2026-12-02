<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Plugin;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;
use Magento\ReCaptchaValidationApi\Model\ErrorMessagesProvider;
use MageOS\Turnstile\Model\SiteVerifier;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Plugin\DispatchTurnstileValidation;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class DispatchTurnstileValidationTest extends TestCase
{
    use ExtensionAttributesFactory;

    /**
     * @var SiteVerifier&MockObject
     */
    private SiteVerifier&MockObject $siteVerifier;

    /**
     * @var DispatchTurnstileValidation
     */
    private DispatchTurnstileValidation $plugin;

    protected function setUp(): void
    {
        $this->siteVerifier = $this->createMock(SiteVerifier::class);
        $resultFactory = $this->createStub(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(
            static fn (array $data) => new ValidationResult($data['errors'])
        );
        $this->plugin = new DispatchTurnstileValidation(
            $this->siteVerifier,
            $resultFactory,
            new ErrorMessagesProvider(),
            new NullLogger()
        );
    }

    public function testTurnstileConfigGoesToVerifierAndNeverToNextValidator(): void
    {
        $config = new ValidationConfig(
            's',
            '',
            '',
            $this->createExtensionAttributes(['provider' => 'mageos_turnstile'])
        );
        $verdict = new ValidationResult([]);
        $this->siteVerifier->expects($this->once())->method('verify')->with('tok', $config)->willReturn($verdict);

        $result = $this->plugin->aroundIsValid(
            $this->createStub(ValidatorInterface::class),
            $this->failingProceed(),
            'tok',
            $config
        );

        $this->assertSame($verdict, $result);
    }

    public function testGoogleConfigProceedsUntouched(): void
    {
        $google = $this->createStub(ValidationConfigInterface::class);
        $google->method('getExtensionAttributes')->willReturn($this->createExtensionAttributes());
        $googleResult = new ValidationResult([]);
        $this->siteVerifier->expects($this->never())->method('verify');

        $result = $this->plugin->aroundIsValid(
            $this->createStub(ValidatorInterface::class),
            static fn (string $token, ValidationConfigInterface $config) => $googleResult,
            'tok',
            $google
        );

        $this->assertSame($googleResult, $result);
    }

    public function testGoogleConfigWithoutExtensionAttributesProceeds(): void
    {
        $google = $this->createStub(ValidationConfigInterface::class);
        $google->method('getExtensionAttributes')->willReturn(null);
        $googleResult = new ValidationResult([]);
        $this->siteVerifier->expects($this->never())->method('verify');

        $this->assertSame(
            $googleResult,
            $this->plugin->aroundIsValid(
                $this->createStub(ValidatorInterface::class),
                static fn () => $googleResult,
                'tok',
                $google
            )
        );
    }

    public function testOwnClassWithoutProviderAttributeFailsAsMismatch(): void
    {
        $config = new ValidationConfig('s', '', '', $this->createExtensionAttributes(['provider' => null]));
        $this->assertMismatch($config);
    }

    public function testOwnClassWithoutExtensionAttributesFailsAsMismatch(): void
    {
        $this->assertMismatch(new ValidationConfig('s', '', ''));
    }

    public function testProviderAttributeOnForeignClassFailsAsMismatch(): void
    {
        $foreign = $this->createStub(ValidationConfigInterface::class);
        $foreign->method('getExtensionAttributes')->willReturn(
            $this->createExtensionAttributes(['provider' => 'mageos_turnstile'])
        );
        $this->assertMismatch($foreign);
    }

    public function testOwnClassMarkedForAnotherProviderFailsAsMismatch(): void
    {
        $config = new ValidationConfig('s', '', '', $this->createExtensionAttributes(['provider' => 'recaptcha']));
        $this->assertMismatch($config);
    }

    private function assertMismatch(ValidationConfigInterface $config): void
    {
        $this->siteVerifier->expects($this->never())->method('verify');

        $result = $this->plugin->aroundIsValid(
            $this->createStub(ValidatorInterface::class),
            $this->failingProceed(),
            'tok',
            $config
        );

        $this->assertFalse($result->isValid());
        $this->assertSame(['turnstile-config-mismatch'], array_keys($result->getErrors()));
    }

    private function failingProceed(): callable
    {
        return function (): never {
            $this->fail('The next validator must not be called for a Turnstile configuration.');
        };
    }
}
