<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\Adminhtml;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\ReCaptchaUi\Model\UiConfigProviderInterface;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\LanguageMapper;

/**
 * Admin widget rendering options (default scope, always visible); the action is filled in per form.
 */
class UiConfigProvider implements UiConfigProviderInterface
{
    private const XML_PATH_PREFIX = 'recaptcha_backend/type_mageos_turnstile/';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param LanguageMapper $languageMapper
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LanguageMapper $languageMapper
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(): array
    {
        return [
            'rendering' => [
                'sitekey' => $this->getValue('public_key', ''),
                'theme' => $this->getValue('theme', 'auto'),
                'size' => $this->getValue('size', 'normal'),
                'appearance' => 'always',
                'language' => $this->languageMapper->resolve($this->getValue('language', LanguageMapper::AUTO)),
                'action' => '',
                'response-field-name' => 'g-recaptcha-response',
                'provider' => CaptchaType::CODE,
            ],
            'invisible' => false,
        ];
    }

    /**
     * Default-scope value of a display option, or the default when unset.
     *
     * @param string $field
     * @param string $default
     * @return string
     */
    private function getValue(string $field, string $default): string
    {
        $value = trim((string)$this->scopeConfig->getValue(self::XML_PATH_PREFIX . $field));
        return $value !== '' ? $value : $default;
    }
}
