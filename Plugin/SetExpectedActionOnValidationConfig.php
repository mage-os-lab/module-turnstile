<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Plugin;

use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use MageOS\Turnstile\Model\ActionMapper;
use MageOS\Turnstile\Model\CaptchaType;

/**
 * Binds the expected Turnstile action to the form the validation configuration was resolved for.
 */
class SetExpectedActionOnValidationConfig
{
    /**
     * @param ActionMapper $actionMapper
     */
    public function __construct(
        private readonly ActionMapper $actionMapper
    ) {
    }

    /**
     * Providers return a fresh configuration per call, so setting the action cannot leak into another form.
     *
     * @param ValidationConfigResolverInterface $subject
     * @param ValidationConfigInterface $result
     * @param string $key
     * @return ValidationConfigInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGet(
        ValidationConfigResolverInterface $subject,
        ValidationConfigInterface $result,
        string $key
    ): ValidationConfigInterface {
        $extensionAttributes = $result->getExtensionAttributes();
        if ($extensionAttributes === null
            || $extensionAttributes->getMageosCaptchaProvider() !== CaptchaType::CODE
        ) {
            return $result;
        }
        $extensionAttributes->setMageosExpectedAction($this->actionMapper->map($key));
        return $result;
    }
}
