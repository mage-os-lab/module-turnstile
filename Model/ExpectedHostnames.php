<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Hostnames a Turnstile token may have been issued for; taken from configuration, never from the request.
 *
 * Magento resolves a {{base_url}} placeholder in stored base URLs from the request host before configuration
 * reaches this class; such installations need an explicit list (see the placeholder base URL admin message).
 */
class ExpectedHostnames
{
    public const XML_PATH_FRONTEND = 'recaptcha_frontend/type_mageos_turnstile/expected_hostnames';
    public const XML_PATH_BACKEND = 'recaptcha_backend/type_mageos_turnstile/expected_hostnames';

    private const STOREFRONT_BASE_URL_PATHS = [
        'web/unsecure/base_url',
        'web/unsecure/base_link_url',
        'web/secure/base_url',
        'web/secure/base_link_url',
    ];
    private const XML_PATH_ADMIN_USE_CUSTOM_URL = 'admin/url/use_custom';
    private const XML_PATH_ADMIN_CUSTOM_URL = 'admin/url/custom';
    private const XML_PATH_SECURE_IN_ADMIN = 'web/secure/use_in_adminhtml';
    private const XML_PATH_SECURE_BASE_URL = 'web/secure/base_url';
    private const XML_PATH_UNSECURE_BASE_URL = 'web/unsecure/base_url';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param OncePerRequestLogger $oncePerRequestLogger
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly OncePerRequestLogger $oncePerRequestLogger
    ) {
    }

    /**
     * Configured list for the current website, else the base URL hosts of its active store views.
     *
     * @return string[]
     */
    public function forFrontend(): array
    {
        $configured = (string)$this->scopeConfig->getValue(self::XML_PATH_FRONTEND, ScopeInterface::SCOPE_WEBSITE);
        if (trim($configured) !== '') {
            return $this->explicitList($configured, 'storefront');
        }

        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        $hosts = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ((int)$store->getWebsiteId() !== $websiteId || !$store->getIsActive()) {
                continue;
            }
            foreach (self::STOREFRONT_BASE_URL_PATHS as $path) {
                $hosts[] = $this->hostOf(
                    (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store->getId())
                );
            }
        }
        return $this->unique($hosts);
    }

    /**
     * Configured admin list, else the custom admin URL host, else the admin store base URL host.
     *
     * @return string[]
     */
    public function forBackend(): array
    {
        $configured = (string)$this->scopeConfig->getValue(self::XML_PATH_BACKEND);
        if (trim($configured) !== '') {
            return $this->explicitList($configured, 'admin');
        }

        if ($this->scopeConfig->isSetFlag(self::XML_PATH_ADMIN_USE_CUSTOM_URL)) {
            $url = (string)$this->scopeConfig->getValue(self::XML_PATH_ADMIN_CUSTOM_URL);
        } else {
            $path = $this->scopeConfig->isSetFlag(self::XML_PATH_SECURE_IN_ADMIN)
                ? self::XML_PATH_SECURE_BASE_URL
                : self::XML_PATH_UNSECURE_BASE_URL;
            $url = (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, Store::ADMIN_CODE);
        }
        return $this->unique([$this->hostOf($url)]);
    }

    /**
     * Hosts of an explicit list; a list with a placeholder or without a valid host is empty, never a fallback.
     *
     * @param string $value
     * @param string $area
     * @return string[]
     */
    private function explicitList(string $value, string $area): array
    {
        $hosts = str_contains($value, '{{') ? [] : $this->parseList($value);
        if ($hosts === []) {
            $this->oncePerRequestLogger->critical(
                'hostnames-invalid-' . $area,
                'Turnstile: the ' . $area . ' expected hostnames setting contains a placeholder or no valid '
                . 'hostname; validation fails with ' . ErrorCode::HOSTNAME_POLICY_EMPTY . '.'
            );
        }
        return $hosts;
    }

    /**
     * Split a configured list (newline, comma or whitespace separated); entries may be bare hosts or URLs.
     *
     * @param string $value
     * @return string[]
     */
    private function parseList(string $value): array
    {
        $hosts = [];
        foreach (preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $hosts[] = str_contains($entry, '://') ? $this->hostOf($entry) : $this->normalise($entry);
        }
        return $this->unique($hosts);
    }

    /**
     * Host of an absolute URL, or an empty string when there is none.
     *
     * @param string $url
     * @return string
     */
    private function hostOf(string $url): string
    {
        $url = trim($url);
        // A scheme or // introduces an authority; a relative host:port is also accepted.
        if (preg_match('~^(?:[a-z0-9+.-]+:)?//([^/?#]*)~i', $url, $matches)) {
            $authority = $matches[1];
        } elseif (preg_match('~^[^:?#]+:([0-9]{1,5})(?:/|$)~', $url, $matches)
            && (int)$matches[1] <= 65535
        ) {
            $authority = substr($url, 0, strcspn($url, '/?#'));
        } else {
            return '';
        }

        // User information ends at the last @; only DNS hostnames survive normalisation.
        $at = strrpos($authority, '@');
        $host = $at === false ? $authority : substr($authority, $at + 1);
        if (!preg_match('/^([^:]+)(?::([^:]{0,5}))?$/D', $host, $matches)) {
            return '';
        }
        $port = $matches[2] ?? '';
        if ($port !== '' && (!preg_match('/^[\x09-\x0d ]*[+-]?[0-9]/', $port)
            || (int)$port < 0 || (int)$port > 65535)
        ) {
            return '';
        }
        // PHP's URL parsing replaces control characters with underscores, which are invalid in DNS hosts.
        return preg_match('/[\x00-\x1f\x7f]/', $matches[1]) ? '' : $this->normalise($matches[1]);
    }

    /**
     * Lower-case hostname, or an empty string when the value is not a valid hostname.
     *
     * @param string $host
     * @return string
     */
    private function normalise(string $host): string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false ? $host : '';
    }

    /**
     * Drop empty and duplicate entries.
     *
     * @param string[] $hosts
     * @return string[]
     */
    private function unique(array $hosts): array
    {
        return array_values(array_unique(array_filter($hosts, static fn (string $host): bool => $host !== '')));
    }
}
