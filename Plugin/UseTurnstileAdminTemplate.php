<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Plugin;

use Magento\ReCaptchaUi\Block\ReCaptcha;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use MageOS\Turnstile\Model\CaptchaType;

/**
 * Renders admin captcha forms set to Turnstile with this module's template instead of the Google one.
 */
class UseTurnstileAdminTemplate
{
    public const TEMPLATE = 'MageOS_Turnstile::admin/turnstile.phtml';

    /**
     * @param IsCaptchaEnabledInterface $isCaptchaEnabled
     */
    public function __construct(
        private readonly IsCaptchaEnabledInterface $isCaptchaEnabled
    ) {
    }

    /**
     * Swap the template when the form's UI config is Turnstile.
     *
     * @param ReCaptcha $subject
     * @return void
     */
    public function beforeToHtml(ReCaptcha $subject): void
    {
        $key = (string)$subject->getData('recaptcha_for');
        if ($key === '' || !$this->isCaptchaEnabled->isCaptchaEnabledFor($key)) {
            return;
        }
        $config = $subject->getCaptchaUiConfig();
        if (($config['rendering']['provider'] ?? null) === CaptchaType::CODE) {
            $subject->setTemplate(self::TEMPLATE);
        }
    }
}
