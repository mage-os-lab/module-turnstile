<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\Frontend;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigProviderInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\Store\Model\ScopeInterface;
use MageOS\Turnstile\Model\ExpectedHostnames;
use MageOS\Turnstile\Model\ValidationConfigBuilder;

/**
 * Storefront validation configuration; keys are read at website scope.
 */
class ValidationConfigProvider implements ValidationConfigProviderInterface
{
    private const XML_PATH_PRIVATE_KEY = 'recaptcha_frontend/type_mageos_turnstile/private_key';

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
            trim((string)$this->scopeConfig->getValue(self::XML_PATH_PRIVATE_KEY, ScopeInterface::SCOPE_WEBSITE)),
            $this->expectedHostnames->forFrontend()
        );
    }
}
