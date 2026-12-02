<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\ReCaptchaUi\Model\ValidationConfigProviderInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionFactory;
use Magento\ReCaptchaValidationApi\Model\ErrorMessagesProvider;
use MageOS\Turnstile\Model\Adminhtml\ValidationConfigProvider as AdminProvider;
use MageOS\Turnstile\Model\ConsumedTokenStore;
use MageOS\Turnstile\Model\DummyKeys;
use MageOS\Turnstile\Model\ExpectedHostnames;
use MageOS\Turnstile\Model\Frontend\ValidationConfigProvider as FrontendProvider;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use MageOS\Turnstile\Model\SiteVerifier;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Model\ValidationConfigBuilder;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Key handling from stored configuration through the real providers to the verifier.
 */
class ProviderKeysTest extends TestCase
{
    use ExtensionAttributesFactory;

    /**
     * @var int
     */
    private int $siteverifyCalls = 0;

    #[DataProvider('keyCases')]
    public function testStoredKeysDecideBetweenMisconfiguredAndVerified(
        string $area,
        ?string $publicKey,
        ?string $privateKey,
        bool $valid
    ): void {
        $result = $this->verifyThrough($this->provider($area, $publicKey, $privateKey));

        if ($valid) {
            $this->assertTrue($result->isValid());
            $this->assertSame(1, $this->siteverifyCalls);
            return;
        }
        $this->assertSame(['turnstile-misconfigured'], array_keys($result->getErrors()));
        $this->assertSame(0, $this->siteverifyCalls);
    }

    public static function keyCases(): array
    {
        $cases = [];
        foreach (['frontend', 'admin'] as $area) {
            $cases[$area . ': both keys'] = [$area, 'site-key', 'secret-value', true];
            $cases[$area . ': public key missing'] = [$area, null, 'secret-value', false];
            $cases[$area . ': private key missing'] = [$area, 'site-key', null, false];
            $cases[$area . ': secret with trailing space'] = [$area, 'site-key', 'secret-value ', false];
            $cases[$area . ': site key with leading space'] = [$area, ' site-key', 'secret-value', false];
            $cases[$area . ': dummy secret with trailing space'] = [
                $area,
                '1x00000000000000000000AA',
                '1x0000000000000000000000000000000AA ',
                false,
            ];
        }
        return $cases;
    }

    public function testSecretIsPassedOnUntrimmed(): void
    {
        $config = $this->provider('frontend', 'site-key', " secret-value\n")->get();

        $this->assertInstanceOf(ValidationConfig::class, $config);
        $this->assertSame(" secret-value\n", $config->getPrivateKey());
    }

    /**
     * @param string $area
     * @param string|null $publicKey
     * @param string|null $privateKey
     * @return ValidationConfigProviderInterface
     */
    private function provider(string $area, ?string $publicKey, ?string $privateKey): ValidationConfigProviderInterface
    {
        $prefix = $area === 'frontend' ? 'recaptcha_frontend' : 'recaptcha_backend';
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => [
                $prefix . '/type_mageos_turnstile/public_key' => $publicKey,
                $prefix . '/type_mageos_turnstile/private_key' => $privateKey,
            ][$path] ?? null
        );
        $hostnames = $this->createStub(ExpectedHostnames::class);
        $hostnames->method('forFrontend')->willReturn(['shop.example.com']);
        $hostnames->method('forBackend')->willReturn(['shop.example.com']);
        $factory = $this->createStub(ValidationConfigExtensionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->createExtensionAttributes());
        $builder = new ValidationConfigBuilder(
            $this->createStub(RemoteAddress::class),
            $factory,
            new OncePerRequestLogger(new NullLogger())
        );

        return $area === 'frontend'
            ? new FrontendProvider($scopeConfig, $hostnames, $builder)
            : new AdminProvider($scopeConfig, $hostnames, $builder);
    }

    /**
     * @param ValidationConfigProviderInterface $provider
     * @return ValidationResult
     */
    private function verifyThrough(ValidationConfigProviderInterface $provider): ValidationResult
    {
        $config = $provider->get();
        $config->getExtensionAttributes()->setMageosExpectedAction('contact');

        $client = $this->createStub(ClientInterface::class);
        $client->method('post')->willReturnCallback(function (): void {
            $this->siteverifyCalls++;
        });
        $client->method('getStatus')->willReturn(200);
        $client->method('getBody')->willReturn('{"success":true,"hostname":"shop.example.com","action":"contact"}');
        $clientFactory = $this->createStub(ClientFactory::class);
        $clientFactory->method('create')->willReturn($client);
        $resultFactory = $this->createStub(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(
            static fn (array $data) => new ValidationResult($data['errors'])
        );
        $store = $this->createStub(ConsumedTokenStore::class);
        $store->method('consume')->willReturn(true);
        $appState = $this->createStub(State::class);
        $appState->method('getMode')->willReturn(State::MODE_DEVELOPER);
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn(State::MODE_DEVELOPER);

        $verifier = new SiteVerifier(
            $clientFactory,
            $this->createStub(ScopeConfigInterface::class),
            $resultFactory,
            new ErrorMessagesProvider(),
            $store,
            new DummyKeys(),
            new OncePerRequestLogger(new NullLogger()),
            new NullLogger(),
            $appState,
            $deploymentConfig
        );
        return $verifier->verify('tok', $config);
    }
}
