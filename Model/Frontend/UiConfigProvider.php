<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\Frontend;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\ReCaptchaUi\Model\UiConfigProviderInterface;
use Magento\Store\Model\ScopeInterface;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\LanguageMapper;

/**
 * Storefront widget rendering options; the action is filled in per form by the resolver plugin.
 */
class UiConfigProvider implements UiConfigProviderInterface
{
    private const XML_PATH_PREFIX = 'recaptcha_frontend/type_mageos_turnstile/';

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
        $appearance = $this->getStoreValue('appearance', 'always');
        return [
            'rendering' => [
                'sitekey' => trim((string)$this->scopeConfig->getValue(
                    self::XML_PATH_PREFIX . 'public_key',
                    ScopeInterface::SCOPE_WEBSITE
                )),
                'theme' => $this->getStoreValue('theme', 'auto'),
                'size' => $this->getStoreValue('size', 'normal'),
                'appearance' => $appearance,
                'language' => $this->languageMapper->resolve($this->getStoreValue('language', LanguageMapper::AUTO)),
                'action' => '',
                'response-field-name' => 'g-recaptcha-response',
                'provider' => CaptchaType::CODE,
            ],
            'invisible' => $appearance === 'execute',
        ];
    }

    /**
     * Store-view value of a display option, or the default when unset.
     *
     * @param string $field
     * @param string $default
     * @return string
     */
    private function getStoreValue(string $field, string $default): string
    {
        $value = trim(
            (string)$this->scopeConfig->getValue(self::XML_PATH_PREFIX . $field, ScopeInterface::SCOPE_STORE)
        );
        return $value !== '' ? $value : $default;
    }
}
