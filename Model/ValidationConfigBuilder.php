<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionFactory;

/**
 * Creates a fresh, provider-marked Turnstile validation configuration on every call.
 */
class ValidationConfigBuilder
{
    /**
     * @param RemoteAddress $remoteAddress
     * @param ValidationConfigExtensionFactory $extensionFactory
     * @param OncePerRequestLogger $oncePerRequestLogger
     */
    public function __construct(
        private readonly RemoteAddress $remoteAddress,
        private readonly ValidationConfigExtensionFactory $extensionFactory,
        private readonly OncePerRequestLogger $oncePerRequestLogger
    ) {
    }

    /**
     * The expected action is left empty here; the resolver plugin sets it from the form identifier.
     *
     * @param string $privateKey
     * @param string $publicKey
     * @param string[] $expectedHostnames
     * @return ValidationConfig
     */
    public function build(string $privateKey, string $publicKey, array $expectedHostnames): ValidationConfig
    {
        $extensionAttributes = $this->extensionFactory->create();
        $extensionAttributes->setMageosCaptchaProvider(CaptchaType::CODE);
        $extensionAttributes->setMageosExpectedAction('');
        $extensionAttributes->setMageosExpectedHostnames($expectedHostnames);

        return new ValidationConfig(
            $privateKey,
            (string)$this->remoteAddress->getRemoteAddress(),
            (string)__('Turnstile verification failed.'),
            $extensionAttributes,
            $this->isUsableSiteKey($publicKey)
        );
    }

    /**
     * A site key is usable when set and free of surrounding whitespace; otherwise the cause is logged once.
     *
     * @param string $publicKey
     * @return bool
     */
    private function isUsableSiteKey(string $publicKey): bool
    {
        $problem = match (true) {
            trim($publicKey) === '' => 'is missing',
            $publicKey !== trim($publicKey) => 'has surrounding whitespace',
            default => null,
        };
        if ($problem === null) {
            return true;
        }
        $this->oncePerRequestLogger->warning(
            'site-key-unusable',
            'Turnstile: the site key ' . $problem . '; validation fails with ' . ErrorCode::MISCONFIGURED . '.'
        );
        return false;
    }
}
