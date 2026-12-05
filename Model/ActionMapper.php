<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

/**
 * Maps a captcha form identifier to a Turnstile action, which Cloudflare limits to [A-Za-z0-9_-]{1,32}.
 */
class ActionMapper
{
    private const MAX_LENGTH = 32;
    private const HASH_LENGTH = 8;

    /**
     * Identifiers that already satisfy Cloudflare's rule pass through; others become a sanitised prefix plus a hash.
     *
     * @param string $formKey
     * @return string
     */
    public function map(string $formKey): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $formKey) === 1) {
            return $formKey;
        }
        $hash = substr(hash('sha256', $formKey), 0, self::HASH_LENGTH);
        $prefix = substr(
            (string)preg_replace('/[^A-Za-z0-9_-]/', '_', $formKey),
            0,
            self::MAX_LENGTH - self::HASH_LENGTH - 1
        );
        return $prefix . '-' . $hash;
    }
}
