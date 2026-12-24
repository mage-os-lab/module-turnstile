<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

/**
 * Captcha type code and the type identifiers the reCAPTCHA stack derives from it.
 */
class CaptchaType
{
    public const CODE = 'mageos_turnstile';

    /**
     * `Magento\ReCaptchaUi\Model\CaptchaTypeResolver` (global area) prefixes the type with the area code.
     */
    private const AREA_PREFIXES = ['', 'frontend_', 'admin_'];

    /**
     * Whether a resolved captcha type identifier denotes this captcha type in any area.
     *
     * @param string|null $type
     * @return bool
     */
    public function isTurnstile(?string $type): bool
    {
        if ($type === null) {
            return false;
        }
        foreach (self::AREA_PREFIXES as $prefix) {
            if ($type === $prefix . self::CODE) {
                return true;
            }
        }
        return false;
    }
}
