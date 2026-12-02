<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Model\ErrorMessagesProvider;
use Psr\Log\LoggerInterface;

/**
 * Server-side Turnstile token verification; every path that is not a confirmed, bound, first use fails.
 */
class SiteVerifier
{
    public const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    public const XML_PATH_TIMEOUT = 'recaptcha_frontend/type_mageos_turnstile/timeout';
    private const DEFAULT_TIMEOUT = 10;

    /**
     * @param ClientFactory $clientFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param ValidationResultFactory $validationResultFactory
     * @param ErrorMessagesProvider $errorMessagesProvider
     * @param ConsumedTokenStore $consumedTokenStore
     * @param DummyKeys $dummyKeys
     * @param OncePerRequestLogger $oncePerRequestLogger
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ValidationResultFactory $validationResultFactory,
        private readonly ErrorMessagesProvider $errorMessagesProvider,
        private readonly ConsumedTokenStore $consumedTokenStore,
        private readonly DummyKeys $dummyKeys,
        private readonly OncePerRequestLogger $oncePerRequestLogger,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Verify a token against Cloudflare siteverify and the bound hostname, action and replay policy.
     *
     * @param string $token
     * @param ValidationConfigInterface $config
     * @return ValidationResult
     */
    public function verify(string $token, ValidationConfigInterface $config): ValidationResult
    {
        $secret = $config->getPrivateKey();
        if (trim($secret) === '') {
            return $this->fail(ErrorCode::MISCONFIGURED);
        }
        if (trim($token) === '') {
            return $this->fail(ErrorCode::MISSING_INPUT);
        }

        $isDummySecret = $this->dummyKeys->isDummySecret($secret);
        $extensionAttributes = $config->getExtensionAttributes();
        $expectedHostnames = array_map(
            'strtolower',
            array_filter((array)$extensionAttributes?->getMageosExpectedHostnames(), 'is_string')
        );
        $expectedAction = (string)$extensionAttributes?->getMageosExpectedAction();
        if ($isDummySecret) {
            $this->oncePerRequestLogger->warning(
                'dummy-secret',
                'Turnstile: a Cloudflare test secret is configured; hostname and action checks are skipped.'
            );
        } elseif ($expectedHostnames === []) {
            return $this->fail(ErrorCode::HOSTNAME_POLICY_EMPTY);
        }

        $response = $this->callSiteverify($secret, $token, $config->getRemoteIp());
        if ($response === null) {
            return $this->fail(ErrorCode::UNAVAILABLE);
        }
        if (($response['success'] ?? null) !== true) {
            return $this->failWithCloudflareCodes($response['error-codes'] ?? []);
        }
        if (!$isDummySecret) {
            $hostname = strtolower((string)($response['hostname'] ?? ''));
            if (!in_array($hostname, $expectedHostnames, true)) {
                return $this->fail(ErrorCode::HOSTNAME_MISMATCH);
            }
            if ($expectedAction === '' || ($response['action'] ?? null) !== $expectedAction) {
                return $this->fail(ErrorCode::ACTION_MISMATCH);
            }
        }

        try {
            if (!$this->consumedTokenStore->consume($token)) {
                return $this->fail(ErrorCode::TOKEN_REPLAYED);
            }
        } catch (\Throwable $e) {
            $this->logger->critical('Turnstile: replay store unavailable: ' . get_class($e) . ': ' . $e->getMessage());
            return $this->fail(ErrorCode::REPLAY_STORE_ERROR);
        }

        return $this->validationResultFactory->create(['errors' => []]);
    }

    /**
     * Decoded siteverify response, or null on transport error, non-200 status or malformed body.
     *
     * @param string $secret
     * @param string $token
     * @param string $remoteIp
     * @return array|null
     */
    private function callSiteverify(string $secret, string $token, string $remoteIp): ?array
    {
        $params = [
            'secret' => $secret,
            'response' => $token,
            'idempotency_key' => $this->uuid4(),
        ];
        if ($remoteIp !== '') {
            $params['remoteip'] = $remoteIp;
        }

        try {
            $client = $this->clientFactory->create();
            $client->setTimeout($this->getTimeout());
            $client->post(self::SITEVERIFY_URL, $params);
            $status = (int)$client->getStatus();
            $body = (string)$client->getBody();
        } catch (\Throwable $e) {
            $this->logger->error('Turnstile: siteverify request failed: ' . get_class($e) . ': ' . $e->getMessage());
            return null;
        }
        if ($status !== 200) {
            $this->logger->error('Turnstile: siteverify returned HTTP ' . $status);
            return null;
        }
        try {
            $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->logger->error('Turnstile: siteverify returned a body that is not JSON');
            return null;
        }
        if (!is_array($decoded) || !array_key_exists('success', $decoded)) {
            $this->logger->error('Turnstile: siteverify returned JSON without "success"');
            return null;
        }
        return $decoded;
    }

    /**
     * Failure result carrying Cloudflare error codes as "turnstile-<code>".
     *
     * @param mixed $codes
     * @return ValidationResult
     */
    private function failWithCloudflareCodes(mixed $codes): ValidationResult
    {
        $errors = [];
        foreach (is_array($codes) ? $codes : [] as $code) {
            $code = is_string($code) ? strtolower((string)preg_replace('/[^A-Za-z0-9_-]/', '', $code)) : '';
            if ($code !== '') {
                $errorCode = ErrorCode::PREFIX . $code;
                $errors[$errorCode] = $this->errorMessagesProvider->getErrorMessage($errorCode);
            }
        }
        if ($errors === []) {
            return $this->fail(ErrorCode::UNKNOWN_ERROR);
        }
        return $this->validationResultFactory->create(['errors' => $errors]);
    }

    /**
     * Failure result with a single error code.
     *
     * @param string $code
     * @return ValidationResult
     */
    private function fail(string $code): ValidationResult
    {
        return $this->validationResultFactory->create(
            ['errors' => [$code => $this->errorMessagesProvider->getErrorMessage($code)]]
        );
    }

    /**
     * Siteverify timeout in seconds.
     *
     * @return int
     */
    private function getTimeout(): int
    {
        $timeout = (int)$this->scopeConfig->getValue(self::XML_PATH_TIMEOUT);
        return $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT;
    }

    /**
     * Random RFC 4122 version 4 UUID for the siteverify idempotency key.
     *
     * @return string
     */
    private function uuid4(): string
    {
        $hex = bin2hex(random_bytes(16));
        $hex[12] = '4';
        $hex[16] = dechex(hexdec($hex[16]) & 0x3 | 0x8);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split($hex, 4));
    }
}
