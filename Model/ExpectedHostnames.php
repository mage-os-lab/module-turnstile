<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\Config\ConfigSourceInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Hostnames a Turnstile token may have been issued for; taken from configuration, never from the request.
 *
 * Base URL fallbacks read the stored, unprocessed values: Magento resolves the {{base_url}} placeholder from the
 * request host, so any value that still contains a placeholder before processing is dropped.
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
     * @var array<string, string[]>
     */
    private array $resolved = [];

    /**
     * @var array|null
     */
    private ?array $rawConfigData = null;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ConfigSourceInterface $rawConfig Unprocessed system configuration (systemConfigSourceAggregated)
     * @param OncePerRequestLogger $oncePerRequestLogger
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ConfigSourceInterface $rawConfig,
        private readonly OncePerRequestLogger $oncePerRequestLogger
    ) {
    }

    /**
     * Configured list for the current website, else the stored base URL hosts of its active store views.
     *
     * @return string[]
     */
    public function forFrontend(): array
    {
        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();
        return $this->resolved['frontend:' . $websiteId] ??= $this->resolveFrontend($websiteId);
    }

    /**
     * Configured admin list, else the host of the admin base URL.
     *
     * @return string[]
     */
    public function forBackend(): array
    {
        return $this->resolved['backend'] ??= $this->resolveBackend();
    }

    /**
     * Resolve the storefront list of one website.
     *
     * @param int $websiteId
     * @return string[]
     */
    private function resolveFrontend(int $websiteId): array
    {
        $configured = (string)$this->scopeConfig->getValue(self::XML_PATH_FRONTEND, ScopeInterface::SCOPE_WEBSITE);
        if (trim($configured) !== '') {
            return $this->explicitList($configured, 'storefront');
        }

        $websiteCode = (string)$this->storeManager->getWebsite($websiteId)->getCode();
        $hosts = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ((int)$store->getWebsiteId() !== $websiteId || !$store->getIsActive()) {
                continue;
            }
            foreach (self::STOREFRONT_BASE_URL_PATHS as $path) {
                $hosts[] = $this->hostOf($this->storedValue($path, (string)$store->getCode(), $websiteCode));
            }
        }
        return $this->unique($hosts);
    }

    /**
     * Resolve the admin list: custom admin URL when enabled, else the default base URL admin uses.
     *
     * @return string[]
     */
    private function resolveBackend(): array
    {
        $configured = (string)$this->scopeConfig->getValue(self::XML_PATH_BACKEND);
        if (trim($configured) !== '') {
            return $this->explicitList($configured, 'admin');
        }

        if ($this->scopeConfig->isSetFlag(self::XML_PATH_ADMIN_USE_CUSTOM_URL)) {
            $path = self::XML_PATH_ADMIN_CUSTOM_URL;
        } elseif ($this->scopeConfig->isSetFlag(self::XML_PATH_SECURE_IN_ADMIN)) {
            $path = self::XML_PATH_SECURE_BASE_URL;
        } else {
            $path = self::XML_PATH_UNSECURE_BASE_URL;
        }
        return $this->unique([$this->hostOf($this->storedValue($path, null, null))]);
    }

    /**
     * Hosts of an explicitly configured list; an unusable list stays empty instead of falling back.
     *
     * @param string $value
     * @param string $area
     * @return string[]
     */
    private function explicitList(string $value, string $area): array
    {
        $hosts = $this->parseList($value);
        if ($hosts === []) {
            $this->oncePerRequestLogger->critical(
                'hostnames-invalid-' . $area,
                'Turnstile: the ' . $area . ' expected hostnames setting contains no valid hostname; '
                . 'validation fails with ' . ErrorCode::HOSTNAME_POLICY_EMPTY . '.'
            );
        }
        return $hosts;
    }

    /**
     * Stored value with store, website, default fallback; null when unset or derived from a placeholder.
     *
     * @param string $path
     * @param string|null $storeCode
     * @param string|null $websiteCode
     * @return string|null
     */
    private function storedValue(string $path, ?string $storeCode, ?string $websiteCode): ?string
    {
        $this->rawConfigData ??= (array)$this->rawConfig->get();
        $keys = explode('/', $path);
        $candidates = [];
        if ($storeCode !== null) {
            $candidates[] = array_merge(['stores', $storeCode], $keys);
        }
        if ($websiteCode !== null) {
            $candidates[] = array_merge(['websites', $websiteCode], $keys);
        }
        $candidates[] = array_merge(['default'], $keys);

        foreach ($candidates as $candidate) {
            $value = $this->rawConfigData;
            foreach ($candidate as $key) {
                $value = is_array($value) && array_key_exists($key, $value) ? $value[$key] : null;
            }
            if ($value !== null) {
                return is_string($value) && !str_contains($value, '{{') ? $value : null;
            }
        }
        return null;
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
     * @param string|null $url
     * @return string
     */
    private function hostOf(?string $url): string
    {
        $host = $url === null ? null : parse_url(trim($url), PHP_URL_HOST);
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
