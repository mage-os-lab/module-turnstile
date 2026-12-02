<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Hostnames a Turnstile token may have been issued for; taken from configuration, never from the request.
 */
class ExpectedHostnames
{
    public const XML_PATH_FRONTEND = 'recaptcha_frontend/type_mageos_turnstile/expected_hostnames';
    public const XML_PATH_BACKEND = 'recaptcha_backend/type_mageos_turnstile/expected_hostnames';

    private const BASE_URL_PATHS = [
        'web/unsecure/base_url',
        'web/unsecure/base_link_url',
        'web/secure/base_url',
        'web/secure/base_link_url',
    ];
    private const XML_PATH_ADMIN_USE_CUSTOM_URL = 'admin/url/use_custom';
    private const XML_PATH_ADMIN_CUSTOM_URL = 'admin/url/custom';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Configured list for the current website, else the base URL hosts of all its store views.
     *
     * @return string[]
     */
    public function forFrontend(): array
    {
        $configured = $this->parseList(
            (string)$this->scopeConfig->getValue(self::XML_PATH_FRONTEND, ScopeInterface::SCOPE_WEBSITE)
        );
        if ($configured !== []) {
            return $configured;
        }

        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        $hosts = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ((int)$store->getWebsiteId() !== $websiteId) {
                continue;
            }
            foreach (self::BASE_URL_PATHS as $path) {
                $hosts[] = $this->hostOf(
                    (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $store->getId())
                );
            }
        }
        return $this->unique($hosts);
    }

    /**
     * Configured admin list, else the admin base URL host (custom admin URL when enabled).
     *
     * @return string[]
     */
    public function forBackend(): array
    {
        $configured = $this->parseList((string)$this->scopeConfig->getValue(self::XML_PATH_BACKEND));
        if ($configured !== []) {
            return $configured;
        }

        if ($this->scopeConfig->isSetFlag(self::XML_PATH_ADMIN_USE_CUSTOM_URL)) {
            $customUrl = (string)$this->scopeConfig->getValue(self::XML_PATH_ADMIN_CUSTOM_URL);
            return $this->unique([$this->hostOf($customUrl)]);
        }
        $hosts = [];
        foreach (self::BASE_URL_PATHS as $path) {
            $hosts[] = $this->hostOf((string)$this->scopeConfig->getValue($path));
        }
        return $this->unique($hosts);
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
     * Host of an absolute URL, or an empty string when the URL has none (e.g. an unresolved placeholder).
     *
     * @param string $url
     * @return string
     */
    private function hostOf(string $url): string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);
        return is_string($host) ? $this->normalise($host) : '';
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
