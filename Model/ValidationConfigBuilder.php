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
     */
    public function __construct(
        private readonly RemoteAddress $remoteAddress,
        private readonly ValidationConfigExtensionFactory $extensionFactory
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
            trim($publicKey) !== ''
        );
    }
}
