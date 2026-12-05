<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\Adminhtml;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigProviderInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use MageOS\Turnstile\Model\ExpectedHostnames;
use MageOS\Turnstile\Model\ValidationConfigBuilder;

/**
 * Admin validation configuration; default scope only.
 */
class ValidationConfigProvider implements ValidationConfigProviderInterface
{
    private const XML_PATH_PRIVATE_KEY = 'recaptcha_backend/type_mageos_turnstile/private_key';
    private const XML_PATH_PUBLIC_KEY = 'recaptcha_backend/type_mageos_turnstile/public_key';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ExpectedHostnames $expectedHostnames
     * @param ValidationConfigBuilder $builder
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ExpectedHostnames $expectedHostnames,
        private readonly ValidationConfigBuilder $builder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(): ValidationConfigInterface
    {
        return $this->builder->build(
            (string)$this->scopeConfig->getValue(self::XML_PATH_PRIVATE_KEY),
            (string)$this->scopeConfig->getValue(self::XML_PATH_PUBLIC_KEY),
            $this->expectedHostnames->forBackend()
        );
    }
}
