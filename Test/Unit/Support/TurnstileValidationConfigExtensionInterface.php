<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Support;

use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigExtensionInterface;

/**
 * Declares the module's attributes even when Magento generates an empty interface in unit tests.
 *
 * Extending the real interface also lets PHPUnit implement attributes added by other installed modules.
 */
interface TurnstileValidationConfigExtensionInterface extends ValidationConfigExtensionInterface
{
    /**
     * @return string|null
     */
    public function getMageosCaptchaProvider();

    /**
     * @param string $mageosCaptchaProvider
     * @return $this
     */
    public function setMageosCaptchaProvider($mageosCaptchaProvider);

    /**
     * @return string|null
     */
    public function getMageosExpectedAction();

    /**
     * @param string $mageosExpectedAction
     * @return $this
     */
    public function setMageosExpectedAction($mageosExpectedAction);

    /**
     * @return string[]|null
     */
    public function getMageosExpectedHostnames();

    /**
     * @param string[] $mageosExpectedHostnames
     * @return $this
     */
    public function setMageosExpectedHostnames($mageosExpectedHostnames);
}
