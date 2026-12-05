<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\Adminhtml;

use Magento\Backend\Model\Auth\Session;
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
     * @param Session $authSession
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LanguageMapper $languageMapper,
        private readonly Session $authSession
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
                'language' => $this->getLanguage(),
                'action' => '',
                'response-field-name' => 'g-recaptcha-response',
                'provider' => CaptchaType::CODE,
            ],
            'invisible' => false,
        ];
    }

    /**
     * Configured language, or the admin user's locale with a default-scope fallback.
     *
     * @return string
     */
    private function getLanguage(): string
    {
        $configured = $this->getValue('language', LanguageMapper::AUTO);
        if (strtolower($configured) !== LanguageMapper::AUTO) {
            return $this->languageMapper->mapLocale($configured);
        }
        $user = $this->authSession->getUser();
        $locale = $user ? (string)$user->getInterfaceLocale() : '';
        if ($locale === '') {
            $locale = (string)$this->scopeConfig->getValue('general/locale/code');
        }
        return $this->languageMapper->mapLocale($locale);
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
