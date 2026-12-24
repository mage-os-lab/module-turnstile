<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Plugin;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;
use Magento\ReCaptchaValidationApi\Model\ErrorMessagesProvider;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\ErrorCode;
use MageOS\Turnstile\Model\SiteVerifier;
use MageOS\Turnstile\Model\ValidationConfig;
use Psr\Log\LoggerInterface;

/**
 * Routes Turnstile configurations to the Turnstile verifier and everything else to the next validator.
 *
 * Both markers (configuration class and provider extension attribute) must agree; a Turnstile configuration
 * never reaches the Google validator, which would send the Turnstile secret to Google.
 */
class DispatchTurnstileValidation
{
    /**
     * @param SiteVerifier $siteVerifier
     * @param ValidationResultFactory $validationResultFactory
     * @param ErrorMessagesProvider $errorMessagesProvider
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly SiteVerifier $siteVerifier,
        private readonly ValidationResultFactory $validationResultFactory,
        private readonly ErrorMessagesProvider $errorMessagesProvider,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Send Turnstile configurations to the Turnstile verifier.
     *
     * @param ValidatorInterface $subject
     * @param callable $proceed
     * @param string $reCaptchaResponse
     * @param ValidationConfigInterface $validationConfig
     * @return ValidationResult
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundIsValid(
        ValidatorInterface $subject,
        callable $proceed,
        string $reCaptchaResponse,
        ValidationConfigInterface $validationConfig
    ): ValidationResult {
        $markedByClass = $validationConfig instanceof ValidationConfig;
        $extensionAttributes = $validationConfig->getExtensionAttributes();
        $markedByAttribute = $extensionAttributes !== null
            && $extensionAttributes->getMageosCaptchaProvider() === CaptchaType::CODE;

        if (!$markedByClass && !$markedByAttribute) {
            return $proceed($reCaptchaResponse, $validationConfig);
        }
        if (!$markedByClass || !$markedByAttribute) {
            $this->logger->error(
                'Turnstile: validation config markers disagree (class: ' . get_class($validationConfig) . ')'
            );
            return $this->validationResultFactory->create([
                'errors' => [
                    ErrorCode::CONFIG_MISMATCH => $this->errorMessagesProvider->getErrorMessage(
                        ErrorCode::CONFIG_MISMATCH
                    ),
                ],
            ]);
        }
        return $this->siteVerifier->verify($reCaptchaResponse, $validationConfig);
    }
}
