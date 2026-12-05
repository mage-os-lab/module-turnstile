<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model\System\Message;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Turnstile\Model\DummyKeys;
use MageOS\Turnstile\Model\SiteVerifier;

/**
 * Admin system message while any scope uses a Cloudflare test key.
 */
class DummyKeyInUse implements MessageInterface
{
    private const BACKEND_PREFIX = 'recaptcha_backend/type_mageos_turnstile/';
    private const FRONTEND_PREFIX = 'recaptcha_frontend/type_mageos_turnstile/';

    /**
     * @var bool|null
     */
    private ?bool $isDisplayed = null;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param DummyKeys $dummyKeys
     * @param SiteVerifier $siteVerifier
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly DummyKeys $dummyKeys,
        private readonly SiteVerifier $siteVerifier
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return 'mageos_turnstile_dummy_key_in_use_' . ($this->isDeveloperMode() ? 'developer' : 'enforced');
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        if ($this->isDisplayed === null) {
            $this->isDisplayed = $this->findDummyKey();
        }
        return $this->isDisplayed;
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        if (!$this->isDeveloperMode()) {
            return __(
                'Cloudflare Turnstile uses a Cloudflare test key in at least one scope outside developer mode. '
                . 'Forms protected with a test secret reject every submission. Configure production keys.'
            );
        }
        return __(
            'Cloudflare Turnstile uses a Cloudflare test key in at least one scope. Test keys skip hostname, '
            . 'action and replay checks and do not stop bots. Replace them with production keys before going live.'
        );
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return $this->isDeveloperMode() ? self::SEVERITY_MAJOR : self::SEVERITY_CRITICAL;
    }

    /**
     * Test secrets are honoured only in developer mode.
     *
     * @return bool
     */
    private function isDeveloperMode(): bool
    {
        return $this->siteVerifier->areTestKeysHonoured();
    }

    /**
     * Whether the admin, default or any website scope holds a test key.
     *
     * @return bool
     */
    private function findDummyKey(): bool
    {
        $scopes = [
            [self::BACKEND_PREFIX, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null],
            [self::FRONTEND_PREFIX, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null],
        ];
        foreach ($this->storeManager->getWebsites() as $website) {
            $scopes[] = [self::FRONTEND_PREFIX, ScopeInterface::SCOPE_WEBSITE, $website->getId()];
        }
        foreach ($scopes as [$prefix, $scope, $scopeCode]) {
            $siteKey = (string)$this->scopeConfig->getValue($prefix . 'public_key', $scope, $scopeCode);
            $secret = (string)$this->scopeConfig->getValue($prefix . 'private_key', $scope, $scopeCode);
            if ($this->dummyKeys->isDummySiteKey(trim($siteKey)) || $this->dummyKeys->isDummySecret(trim($secret))) {
                return true;
            }
        }
        return false;
    }
}
