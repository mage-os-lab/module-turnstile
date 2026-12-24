<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

/**
 * Validation error codes; Cloudflare's own codes are passed on as "turnstile-<code>".
 */
class ErrorCode
{
    public const PREFIX = 'turnstile-';
    public const MISSING_INPUT = 'turnstile-missing-input';
    public const UNAVAILABLE = 'turnstile-unavailable';
    public const UNKNOWN_ERROR = 'turnstile-unknown-error';
    public const HOSTNAME_MISMATCH = 'turnstile-hostname-mismatch';
    public const HOSTNAME_POLICY_EMPTY = 'turnstile-hostname-policy-empty';
    public const ACTION_MISMATCH = 'turnstile-action-mismatch';
    public const TOKEN_REPLAYED = 'turnstile-token-replayed';
    public const REPLAY_STORE_ERROR = 'turnstile-replay-store-error';
    public const CONFIG_MISMATCH = 'turnstile-config-mismatch';
    public const MISCONFIGURED = 'turnstile-misconfigured';
    public const INVALID_INPUT_RESPONSE = 'turnstile-invalid-input-response';
    public const TEST_KEY_IN_PRODUCTION = 'turnstile-test-key-in-production';
}
