<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Plugin;

use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\OncePerRequestLogger;

/**
 * Keeps a form protected when Turnstile is selected for it but its keys are missing.
 *
 * Core reports such a form as disabled and skips validation; here it stays enabled and validation fails
 * with turnstile-misconfigured. Selecting "No" for the form still disables it, as the type is then null.
 */
class FailClosedWhenKeysMissing
{
    /**
     * @param CaptchaTypeResolverInterface $captchaTypeResolver
     * @param CaptchaType $captchaType
     * @param OncePerRequestLogger $oncePerRequestLogger
     */
    public function __construct(
        private readonly CaptchaTypeResolverInterface $captchaTypeResolver,
        private readonly CaptchaType $captchaType,
        private readonly OncePerRequestLogger $oncePerRequestLogger
    ) {
    }

    /**
     * Report a Turnstile form with missing keys as enabled.
     *
     * @param IsCaptchaEnabledInterface $subject
     * @param bool $result
     * @param string $key
     * @return bool
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterIsCaptchaEnabledFor(IsCaptchaEnabledInterface $subject, bool $result, string $key): bool
    {
        if ($result || !$this->captchaType->isTurnstile($this->captchaTypeResolver->getCaptchaTypeFor($key))) {
            return $result;
        }
        $this->oncePerRequestLogger->critical(
            'keys-missing',
            'Turnstile is selected for form "' . $key . '" but its site key or secret key is missing;'
            . ' the form rejects every submission until both keys are configured.'
        );
        return true;
    }
}
