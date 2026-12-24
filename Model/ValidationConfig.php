<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;

/**
 * Validation configuration of the Turnstile captcha type; its class is one of the two provider markers.
 */
class ValidationConfig implements ValidationConfigInterface
{
    /**
     * @param string $privateKey
     * @param string $remoteIp
     * @param string $validationFailureMessage
     * @param ValidationConfigExtensionInterface|null $extensionAttributes
     * @param bool $siteKeyConfigured
     */
    public function __construct(
        private readonly string $privateKey,
        private readonly string $remoteIp,
        private readonly string $validationFailureMessage,
        private readonly ?ValidationConfigExtensionInterface $extensionAttributes = null,
        private readonly bool $siteKeyConfigured = false
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getPrivateKey(): string
    {
        return $this->privateKey;
    }

    /**
     * @inheritdoc
     */
    public function getRemoteIp(): string
    {
        return $this->remoteIp;
    }

    /**
     * @inheritdoc
     */
    public function getValidationFailureMessage(): string
    {
        return $this->validationFailureMessage;
    }

    /**
     * @inheritdoc
     */
    public function getExtensionAttributes(): ?ValidationConfigExtensionInterface
    {
        return $this->extensionAttributes;
    }

    /**
     * Whether the site key of the same scope is set; without it no widget renders and no token can be valid.
     *
     * @return bool
     */
    public function isSiteKeyConfigured(): bool
    {
        return $this->siteKeyConfigured;
    }
}
