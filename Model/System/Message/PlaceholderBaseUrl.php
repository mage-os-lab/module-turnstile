<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\System\Message;

use Magento\Config\App\Config\Source\RuntimeConfigSource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\CaptchaType;
use MageOS\Turnstile\Model\ExpectedHostnames;

/**
 * Admin system message when Turnstile's hostname check could take its hosts from the request.
 *
 * Magento resolves {{base_url}} and similar placeholders in stored configuration from the request host before
 * the value reaches ScopeConfigInterface. Shown when a stored base URL holds a placeholder and the affected area
 * has no explicit expected hostnames, or when an expected hostnames setting itself holds a placeholder.
 * The stored (unprocessed) values are read only when a form uses Turnstile and the admin message list asks
 * whether to display this.
 */
class PlaceholderBaseUrl implements MessageInterface
{
    private const BASE_URL_PATHS = ['web/unsecure/base_url', 'web/secure/base_url'];
    private const XML_PATH_TYPE_FOR_FRONTEND = 'recaptcha_frontend/type_for';
    private const XML_PATH_TYPE_FOR_BACKEND = 'recaptcha_backend/type_for';
    private const EXPECTED_HOSTNAME_PATHS = [ExpectedHostnames::XML_PATH_FRONTEND, ExpectedHostnames::XML_PATH_BACKEND];

    /**
     * @var string[]|null
     */
    private ?array $offendingPaths = null;

    /**
     * @param RuntimeConfigSource $databaseConfig
     * @param DeploymentConfig $deploymentConfig
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly RuntimeConfigSource $databaseConfig,
        private readonly DeploymentConfig $deploymentConfig,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return 'mageos_turnstile_placeholder_base_url_'
            . substr(hash('sha256', implode(',', $this->getOffendingPaths())), 0, 16);
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        return $this->getOffendingPaths() !== [];
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        return __(
            'Cloudflare Turnstile: these stored settings contain a placeholder that Magento resolves from the '
            . 'request host, so the Turnstile hostname check could accept any host: %1. Set explicit '
            . '"Expected Hostnames" for the storefront and admin, and keep placeholders out of them.',
            implode(', ', $this->getOffendingPaths())
        );
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }

    /**
     * Offending "scope[/code]:path" entries, computed once per instance.
     *
     * @return string[]
     */
    private function getOffendingPaths(): array
    {
        if ($this->offendingPaths !== null) {
            return $this->offendingPaths;
        }
        if (!$this->isTurnstileSelected()) {
            return $this->offendingPaths = [];
        }
        $paths = [];
        foreach ([(array)$this->databaseConfig->get(), (array)$this->deploymentConfig->get('system')] as $source) {
            foreach ($this->scopes($source) as [$scope, $code, $tree]) {
                foreach (self::EXPECTED_HOSTNAME_PATHS as $path) {
                    if ($this->holdsPlaceholder($tree, $path)) {
                        $paths[] = $this->label($scope, $code, $path);
                    }
                }
                foreach (self::BASE_URL_PATHS as $path) {
                    if ($this->holdsPlaceholder($tree, $path) && $this->lacksExplicitList($scope, $code)) {
                        $paths[] = $this->label($scope, $code, $path);
                    }
                }
            }
        }
        $paths = array_values(array_unique($paths));
        sort($paths);
        return $this->offendingPaths = $paths;
    }

    /**
     * Flatten a raw configuration tree into [scope, code, tree] triples.
     *
     * @param array $source
     * @return array<int, array{0: string, 1: string|null, 2: array}>
     */
    private function scopes(array $source): array
    {
        $scopes = [];
        if (is_array($source['default'] ?? null)) {
            $scopes[] = ['default', null, $source['default']];
        }
        foreach (['websites', 'stores'] as $scope) {
            foreach ((array)($source[$scope] ?? []) as $code => $tree) {
                if (is_array($tree)) {
                    $scopes[] = [$scope, (string)$code, $tree];
                }
            }
        }
        return $scopes;
    }

    /**
     * Whether the raw value at the path holds a placeholder.
     *
     * @param array $tree
     * @param string $path
     * @return bool
     */
    private function holdsPlaceholder(array $tree, string $path): bool
    {
        $value = $tree;
        foreach (explode('/', $path) as $key) {
            $value = is_array($value) && array_key_exists($key, $value) ? $value[$key] : null;
        }
        return is_string($value) && str_contains($value, '{{');
    }

    /**
     * Whether an area that uses the base URL of this scope has no explicit expected hostnames.
     *
     * @param string $scope
     * @param string|null $code
     * @return bool
     */
    private function lacksExplicitList(string $scope, ?string $code): bool
    {
        if ($scope === 'default' || ($scope === 'stores' && $code === Store::ADMIN_CODE)) {
            if ($this->isBlank((string)$this->scopeConfig->getValue(ExpectedHostnames::XML_PATH_BACKEND))) {
                return true;
            }
        }
        foreach ($this->affectedWebsiteCodes($scope, $code) as $websiteCode) {
            $list = (string)$this->scopeConfig->getValue(
                ExpectedHostnames::XML_PATH_FRONTEND,
                ScopeInterface::SCOPE_WEBSITE,
                $websiteCode
            );
            if ($this->isBlank($list)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Codes of the websites whose storefront inherits a value of this scope.
     *
     * @param string $scope
     * @param string|null $code
     * @return string[]
     */
    private function affectedWebsiteCodes(string $scope, ?string $code): array
    {
        if ($scope === 'websites') {
            return [(string)$code];
        }
        if ($scope === 'stores') {
            if ($code === Store::ADMIN_CODE) {
                return [];
            }
            try {
                $websiteId = $this->storeManager->getStore($code)->getWebsiteId();
                return [(string)$this->storeManager->getWebsite($websiteId)->getCode()];
            } catch (\Exception) {
                return [];
            }
        }
        $codes = [];
        foreach ($this->storeManager->getWebsites() as $website) {
            $codes[] = (string)$website->getCode();
        }
        return $codes;
    }

    /**
     * Whether a storefront or admin form uses Turnstile in any website.
     *
     * @return bool
     */
    private function isTurnstileSelected(): bool
    {
        $selections = [$this->scopeConfig->getValue(self::XML_PATH_TYPE_FOR_BACKEND)];
        foreach ($this->storeManager->getWebsites() as $website) {
            $selections[] = $this->scopeConfig->getValue(
                self::XML_PATH_TYPE_FOR_FRONTEND,
                ScopeInterface::SCOPE_WEBSITE,
                (string)$website->getCode()
            );
        }
        foreach ($selections as $types) {
            if (in_array(CaptchaType::CODE, (array)$types, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether an expected hostnames setting is unset.
     *
     * @param string $value
     * @return bool
     */
    private function isBlank(string $value): bool
    {
        return trim($value) === '';
    }

    /**
     * Readable "scope[/code]:path" label; never includes the value.
     *
     * @param string $scope
     * @param string|null $code
     * @param string $path
     * @return string
     */
    private function label(string $scope, ?string $code, string $path): string
    {
        return ($code === null ? $scope : $scope . '/' . $code) . ':' . $path;
    }
}
