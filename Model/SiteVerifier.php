<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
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
    private const MAX_TIMEOUT = 30;
    private const MAX_TOKEN_LENGTH = 2048;

    /**
     * @param ClientFactory $clientFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param ValidationResultFactory $validationResultFactory
     * @param ErrorMessagesProvider $errorMessagesProvider
     * @param ConsumedTokenStore $consumedTokenStore
     * @param DummyKeys $dummyKeys
     * @param OncePerRequestLogger $oncePerRequestLogger
     * @param LoggerInterface $logger
     * @param State $appState
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ValidationResultFactory $validationResultFactory,
        private readonly ErrorMessagesProvider $errorMessagesProvider,
        private readonly ConsumedTokenStore $consumedTokenStore,
        private readonly DummyKeys $dummyKeys,
        private readonly OncePerRequestLogger $oncePerRequestLogger,
        private readonly LoggerInterface $logger,
        private readonly State $appState,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * Verify a token against Cloudflare siteverify and the bound hostname, action and replay policy.
     *
     * @param string $token
     * @param ValidationConfig $config
     * @return ValidationResult
     */
    public function verify(string $token, ValidationConfig $config): ValidationResult
    {
        $secret = $config->getPrivateKey();
        $precondition = $this->checkPreconditions($token, $secret, $config);
        if ($precondition !== null) {
            return $this->fail($precondition);
        }

        $isDummySecret = $this->dummyKeys->isDummySecret($secret);
        $extensionAttributes = $config->getExtensionAttributes();
        $expectedHostnames = array_map(
            'strtolower',
            array_filter((array)$extensionAttributes?->getMageosExpectedHostnames(), 'is_string')
        );
        if ($isDummySecret) {
            if (!$this->areTestKeysHonoured()) {
                $this->oncePerRequestLogger->critical(
                    'dummy-secret-production',
                    'Turnstile: a Cloudflare test secret is configured outside developer mode; '
                    . 'protected forms reject every submission [' . ErrorCode::TEST_KEY_IN_PRODUCTION . ']'
                );
                return $this->fail(ErrorCode::TEST_KEY_IN_PRODUCTION);
            }
            $this->oncePerRequestLogger->warning(
                'dummy-secret',
                'Turnstile: a Cloudflare test secret is configured; hostname, action and replay checks are skipped.'
            );
        } elseif ($expectedHostnames === []) {
            $this->logger->warning(
                'Turnstile: no expected hostname is available for this scope; the submission is rejected ['
                . ErrorCode::HOSTNAME_POLICY_EMPTY . ']'
            );
            return $this->fail(ErrorCode::HOSTNAME_POLICY_EMPTY);
        }

        $response = $this->callSiteverify($secret, $token, $config->getRemoteIp());
        if ($response === null) {
            return $this->fail(ErrorCode::UNAVAILABLE);
        }
        if (($response['success'] ?? null) !== true) {
            return $this->failWithCloudflareCodes($response['error-codes'] ?? []);
        }
        if ($isDummySecret) {
            return $this->validationResultFactory->create(['errors' => []]);
        }

        $bindingError = $this->checkBinding(
            $response,
            $expectedHostnames,
            (string)$extensionAttributes?->getMageosExpectedAction()
        );
        if ($bindingError !== null) {
            return $this->fail($bindingError);
        }
        $replayError = $this->consume($token, $secret);
        if ($replayError !== null) {
            return $this->fail($replayError);
        }
        return $this->validationResultFactory->create(['errors' => []]);
    }

    /**
     * Test secrets count only when both the application state and app/etc/env.php say developer mode.
     *
     * @return bool
     */
    public function areTestKeysHonoured(): bool
    {
        return $this->appState->getMode() === State::MODE_DEVELOPER
            && $this->deploymentConfig->get(State::PARAM_MODE) === State::MODE_DEVELOPER;
    }

    /**
     * Error code for a configuration or token that cannot be verified at all, without calling Cloudflare.
     *
     * @param string $token
     * @param string $secret
     * @param ValidationConfig $config
     * @return string|null
     */
    private function checkPreconditions(string $token, string $secret, ValidationConfig $config): ?string
    {
        $secretProblem = match (true) {
            trim($secret) === '' => 'is missing',
            $secret !== trim($secret) => 'has surrounding whitespace',
            default => null,
        };
        if ($secretProblem !== null) {
            $this->oncePerRequestLogger->warning(
                'secret-unusable',
                'Turnstile: the secret key ' . $secretProblem . '; validation fails with '
                . ErrorCode::MISCONFIGURED . '.'
            );
            return ErrorCode::MISCONFIGURED;
        }
        if (!$config->isSiteKeyConfigured()) {
            return ErrorCode::MISCONFIGURED;
        }
        if (trim($token) === '') {
            return ErrorCode::MISSING_INPUT;
        }
        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return ErrorCode::INVALID_INPUT_RESPONSE;
        }
        return null;
    }

    /**
     * Error code when the token was issued for another hostname or form.
     *
     * @param array $response
     * @param string[] $expectedHostnames
     * @param string $expectedAction
     * @return string|null
     */
    private function checkBinding(array $response, array $expectedHostnames, string $expectedAction): ?string
    {
        $hostname = strtolower((string)($response['hostname'] ?? ''));
        if (!in_array($hostname, $expectedHostnames, true)) {
            $this->logger->warning(
                'Turnstile: the token was issued for an unexpected hostname [' . ErrorCode::HOSTNAME_MISMATCH . ']',
                ['hostname' => $hostname, 'expected' => $expectedHostnames]
            );
            return ErrorCode::HOSTNAME_MISMATCH;
        }
        $action = $response['action'] ?? null;
        if ($expectedAction === '' || $action !== $expectedAction) {
            $this->logger->warning(
                'Turnstile: the token was issued for another form [' . ErrorCode::ACTION_MISMATCH . ']',
                ['action' => $action, 'expected' => $expectedAction]
            );
            return ErrorCode::ACTION_MISMATCH;
        }
        return null;
    }

    /**
     * Error code when the token was used before or its use cannot be recorded.
     *
     * @param string $token
     * @param string $secret
     * @return string|null
     */
    private function consume(string $token, string $secret): ?string
    {
        try {
            return $this->consumedTokenStore->consume($token) ? null : ErrorCode::TOKEN_REPLAYED;
        } catch (\Throwable $e) {
            $this->logger->critical(
                'Turnstile: replay store failed [' . ErrorCode::REPLAY_STORE_ERROR . '] ' . get_class($e),
                ['error' => $this->redact($e->getMessage(), [$secret, $token])]
            );
            return ErrorCode::REPLAY_STORE_ERROR;
        }
    }

    /**
     * Exception message without the secret and the token, which a transport or database error may quote.
     *
     * @param string $message
     * @param string[] $sensitiveValues
     * @return string
     */
    private function redact(string $message, array $sensitiveValues): string
    {
        return str_replace([...$sensitiveValues, ...array_map('urlencode', $sensitiveValues)], '***', $message);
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
            $this->logger->error(
                'Turnstile: siteverify request failed [' . ErrorCode::UNAVAILABLE . '] ' . get_class($e),
                ['error' => $this->redact($e->getMessage(), [$secret, $token])]
            );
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
     * Siteverify timeout in seconds: a number clamped to 1..30, or the default when not numeric.
     *
     * @return int
     */
    private function getTimeout(): int
    {
        $configured = trim((string)$this->scopeConfig->getValue(self::XML_PATH_TIMEOUT));
        if (!is_numeric($configured)) {
            return self::DEFAULT_TIMEOUT;
        }
        return (int)max(1, min(self::MAX_TIMEOUT, floor((float)$configured)));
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
