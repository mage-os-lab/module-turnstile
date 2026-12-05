<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

/**
 * Cloudflare's documented test keys (https://developers.cloudflare.com/turnstile/troubleshooting/testing/).
 */
class DummyKeys
{
    private const SECRETS = [
        '1x0000000000000000000000000000000AA',
        '2x0000000000000000000000000000000AA',
        '3x0000000000000000000000000000000AA',
    ];

    private const SITE_KEYS = [
        '1x00000000000000000000AA',
        '2x00000000000000000000AB',
        '1x00000000000000000000BB',
        '2x00000000000000000000BB',
        '3x00000000000000000000FF',
    ];

    /**
     * Exact match only: no prefix, trimming or case folding.
     *
     * @param string $secret
     * @return bool
     */
    public function isDummySecret(string $secret): bool
    {
        return in_array($secret, self::SECRETS, true);
    }

    /**
     * Whether the site key is one of Cloudflare's documented test site keys (exact match).
     *
     * @param string $siteKey
     * @return bool
     */
    public function isDummySiteKey(string $siteKey): bool
    {
        return in_array($siteKey, self::SITE_KEYS, true);
    }
}
