<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\Locale\ResolverInterface;

/**
 * Turnstile widget language: an explicit setting wins, "auto" follows the current Magento locale.
 */
class LanguageMapper
{
    public const AUTO = 'auto';

    /**
     * Language codes Turnstile accepts (https://developers.cloudflare.com/turnstile/reference/supported-languages/).
     */
    private const SUPPORTED = [
        'ar-eg', 'ar', 'bg-bg', 'bg', 'zh-cn', 'zh', 'zh-tw', 'hr-hr', 'hr', 'cs-cz', 'cs', 'da-dk', 'da',
        'nl-nl', 'nl', 'en-us', 'en', 'fa-ir', 'fa', 'fi-fi', 'fi', 'fr-fr', 'fr', 'de-de', 'de', 'el-gr', 'el',
        'he-il', 'he', 'hi-in', 'hi', 'hu-hu', 'hu', 'id-id', 'id', 'it-it', 'it', 'ja-jp', 'ja', 'tlh',
        'ko-kr', 'ko', 'lt-lt', 'lt', 'ms-my', 'ms', 'nb-no', 'nb', 'pl-pl', 'pl', 'pt-br', 'pt', 'ro-ro', 'ro',
        'ru-ru', 'ru', 'sr-ba', 'sr', 'sk-sk', 'sk', 'sl-si', 'sl', 'es-es', 'es', 'sw-ke', 'sw', 'sv-se', 'sv',
        'tl-ph', 'tl', 'th-th', 'th', 'tr-tr', 'tr', 'uk-ua', 'uk', 'vi-vn', 'vi',
    ];

    /**
     * Magento script-tagged locales whose language part alone would pick the wrong script.
     */
    private const SCRIPT_LOCALES = [
        'zh_hans' => 'zh-cn',
        'zh_hant' => 'zh-tw',
    ];

    /**
     * @param ResolverInterface $localeResolver
     */
    public function __construct(
        private readonly ResolverInterface $localeResolver
    ) {
    }

    /**
     * Language to pass to the widget for the configured value.
     *
     * @param string $configured
     * @return string
     */
    public function resolve(string $configured): string
    {
        $configured = strtolower(trim($configured));
        if ($configured !== '' && $configured !== self::AUTO) {
            return $this->mapLocale($configured);
        }
        return $this->mapLocale((string)$this->localeResolver->getLocale());
    }

    /**
     * Map a Magento locale (e.g. "pl_PL", "zh_Hant_TW") to a Turnstile code, or "auto".
     *
     * @param string $locale
     * @return string
     */
    public function mapLocale(string $locale): string
    {
        $parts = explode('_', str_replace('-', '_', strtolower(trim($locale))));
        $parts[0] = ['fil' => 'tl', 'nn' => 'nb'][$parts[0]] ?? $parts[0];
        if ($parts[0] === '') {
            return self::AUTO;
        }
        if (count($parts) > 2) {
            return self::SCRIPT_LOCALES[$parts[0] . '_' . $parts[1]] ?? $this->supportedOrAuto($parts[0]);
        }
        if (count($parts) === 2 && in_array($parts[0] . '-' . $parts[1], self::SUPPORTED, true)) {
            return $parts[0] . '-' . $parts[1];
        }
        return $this->supportedOrAuto($parts[0]);
    }

    /**
     * The code itself when Turnstile supports it, otherwise "auto".
     *
     * @param string $code
     * @return string
     */
    private function supportedOrAuto(string $code): string
    {
        return in_array($code, self::SUPPORTED, true) ? $code : self::AUTO;
    }
}
