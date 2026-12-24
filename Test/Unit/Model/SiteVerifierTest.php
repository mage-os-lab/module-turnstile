<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\ReCaptchaValidationApi\Model\ErrorMessagesProvider;
use MageOS\Turnstile\Model\ConsumedTokenStore;
use MageOS\Turnstile\Model\DummyKeys;
use MageOS\Turnstile\Model\OncePerRequestLogger;
use MageOS\Turnstile\Model\SiteVerifier;
use MageOS\Turnstile\Model\ValidationConfig;
use MageOS\Turnstile\Test\Unit\Support\ExtensionAttributesFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class SiteVerifierTest extends TestCase
{
    use ExtensionAttributesFactory;

    private const SECRET = 'production-secret-value';
    private const DUMMY_SECRET = '1x0000000000000000000000000000000AA';
    private const DUMMY_TOKEN = 'XXXX.DUMMY.TOKEN.XXXX';

    /**
     * @var array<int, array{0: string, 1: array}>
     */
    private array $posts = [];

    /**
     * @var array<int, mixed>
     */
    private array $timeouts = [];

    /**
     * @var string[]
     */
    private array $consumed = [];

    /**
     * @var \Throwable|null
     */
    private ?\Throwable $storeException = null;

    /**
     * @var \Throwable|null
     */
    private ?\Throwable $clientException = null;

    /**
     * @var array<int, array{0: string, 1: string}>
     */
    private array $logs = [];

    /**
     * @var OncePerRequestLogger|null
     */
    private ?OncePerRequestLogger $oncePerRequestLogger = null;

    /**
     * @var string
     */
    private string $mode = State::MODE_DEVELOPER;

    /**
     * @var string|null
     */
    private ?string $deployedMode = State::MODE_DEVELOPER;

    /**
     * @var mixed
     */
    private mixed $timeoutConfig = '10';

    public function testValidTokenPassesAndIsConsumed(): void
    {
        $result = $this->verify('tok', $this->ok());

        $this->assertSame([], $result->getErrors());
        $this->assertSame(['tok'], $this->consumed);
        [$url, $params] = $this->posts[0];
        $this->assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', $url);
        $this->assertSame(self::SECRET, $params['secret']);
        $this->assertSame('tok', $params['response']);
        $this->assertSame('198.51.100.4', $params['remoteip']);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $params['idempotency_key']
        );
    }

    public function testEmptyTokenFailsWithoutCallingCloudflare(): void
    {
        $this->assertErrors(['turnstile-missing-input'], $this->verify('', $this->ok()));
        $this->assertSame([], $this->posts);
    }

    public function testTokenAtCloudflareMaximumLengthIsSent(): void
    {
        $this->assertTrue($this->verify(str_repeat('a', 2048), $this->ok())->isValid());
    }

    public function testTokenLongerThanCloudflareMaximumFailsWithoutCallingCloudflare(): void
    {
        $this->assertErrors(['turnstile-invalid-input-response'], $this->verify(str_repeat('a', 2049), $this->ok()));
        $this->assertSame([], $this->posts);
    }

    public function testMissingSecretFailsAsMisconfigured(): void
    {
        $this->assertErrors(['turnstile-misconfigured'], $this->verify('tok', $this->ok(), secret: ''));
        $this->assertSame([], $this->posts);
    }

    public function testMissingSiteKeyWithSecretPresentFailsAsMisconfigured(): void
    {
        $this->assertErrors(['turnstile-misconfigured'], $this->verify('tok', $this->ok(), siteKeyConfigured: false));
        $this->assertSame([], $this->posts);
    }

    #[DataProvider('secretsWithWhitespace')]
    public function testSecretWithSurroundingWhitespaceFailsAsMisconfigured(string $secret): void
    {
        $this->assertErrors(['turnstile-misconfigured'], $this->verify('tok', $this->ok(), secret: $secret));
        $this->assertSame([], $this->posts);
    }

    public static function secretsWithWhitespace(): array
    {
        return [
            'trailing space' => [self::SECRET . ' '],
            'leading newline' => ["\n" . self::SECRET],
            'dummy with trailing space' => [self::DUMMY_SECRET . ' '],
            'blank' => ['   '],
        ];
    }

    #[DataProvider('misconfigurations')]
    public function testMisconfigurationCauseIsLoggedOnceWithoutTheKey(string $secret, string $cause): void
    {
        $this->verify('tok', $this->ok(), secret: $secret);
        $this->verify('tok', $this->ok(), secret: $secret);

        $this->assertCount(1, $this->logs);
        $this->assertSame('warning', $this->logs[0][0]);
        $this->assertStringContainsString($cause, $this->logs[0][1]);
        if (trim($secret) !== '') {
            $this->assertStringNotContainsString(trim($secret), $this->logs[0][1]);
        }
    }

    public static function misconfigurations(): array
    {
        return [
            'missing secret' => ['', 'secret key is missing'],
            'padded secret' => [self::SECRET . ' ', 'secret key has surrounding whitespace'],
        ];
    }

    public function testMissingSiteKeyIsNotBlamedOnTheSecret(): void
    {
        $this->verify('tok', $this->ok(), siteKeyConfigured: false);

        $this->assertSame(
            [],
            array_filter($this->logs, static fn (array $log): bool => str_contains($log[1], 'secret key'))
        );
    }

    #[DataProvider('unavailableResponses')]
    public function testTransportAndProtocolFailuresFailClosed(int $status, string $body, bool $throw): void
    {
        if ($throw) {
            $this->clientException = new \Exception('Operation timed out');
        }
        $result = $this->verify('tok', [$status, $body]);

        $this->assertErrors(['turnstile-unavailable'], $result);
        $this->assertSame([], $this->consumed);
    }

    public static function unavailableResponses(): array
    {
        return [
            'transport error' => [0, '', true],
            'non-200' => [503, '{"success":true}', false],
            'not json' => [200, '<html>', false],
            'json without success' => [200, '{"hostname":"shop.example.com"}', false],
            'json scalar' => [200, 'true', false],
        ];
    }

    public function testCloudflareRejectionIsPrefixed(): void
    {
        $result = $this->verify('tok', [200, '{"success":false,"error-codes":["timeout-or-duplicate"]}']);

        $this->assertErrors(['turnstile-timeout-or-duplicate'], $result);
        $this->assertSame([], $this->consumed);
    }

    public function testCloudflareRejectionWithoutCodesIsUnknownError(): void
    {
        $this->assertErrors(['turnstile-unknown-error'], $this->verify('tok', [200, '{"success":false}']));
    }

    public function testSuccessThatIsNotBooleanTrueIsRejected(): void
    {
        $body = '{"success":"true","hostname":"shop.example.com","action":"contact"}';
        $result = $this->verify('tok', [200, $body]);

        $this->assertFalse($result->isValid());
        $this->assertSame([], $this->consumed);
    }

    public function testHostnameMismatchFails(): void
    {
        $result = $this->verify('tok', $this->ok(hostname: 'evil.example.net'));

        $this->assertErrors(['turnstile-hostname-mismatch'], $result);
        $this->assertSame([], $this->consumed);
        $this->assertLogged(
            'warning',
            'turnstile-hostname-mismatch',
            ['hostname' => 'evil.example.net', 'expected' => ['shop.example.com']]
        );
    }

    public function testHostnameComparisonIsCaseInsensitive(): void
    {
        $this->assertTrue($this->verify('tok', $this->ok(hostname: 'Shop.Example.COM'))->isValid());
    }

    public function testEmptyHostnamePolicyFailsWithoutCallingCloudflare(): void
    {
        $this->assertErrors(['turnstile-hostname-policy-empty'], $this->verify('tok', $this->ok(), hostnames: []));
        $this->assertSame([], $this->posts);
        $this->assertLogged('warning', 'turnstile-hostname-policy-empty', []);
    }

    public function testActionMismatchFails(): void
    {
        $result = $this->verify('tok', $this->ok(action: 'customer_login'));

        $this->assertErrors(['turnstile-action-mismatch'], $result);
        $this->assertSame([], $this->consumed);
        $this->assertLogged(
            'warning',
            'turnstile-action-mismatch',
            ['action' => 'customer_login', 'expected' => 'contact']
        );
    }

    public function testMissingExpectedActionFails(): void
    {
        $this->assertErrors(['turnstile-action-mismatch'], $this->verify('tok', $this->ok(action: ''), action: ''));
    }

    public function testReplayedTokenFails(): void
    {
        $this->consumed = ['tok'];

        $this->assertErrors(['turnstile-token-replayed'], $this->verify('tok', $this->ok()));
    }

    public function testReplayStoreErrorFailsClosed(): void
    {
        $this->storeException = new \RuntimeException('db down');

        $this->assertErrors(['turnstile-replay-store-error'], $this->verify('tok', $this->ok()));
    }

    public function testDummySecretInDeveloperModeSkipsBindingAndReplayAndWarnsOnce(): void
    {
        $dummyResponse = [200, '{"success":true,"hostname":"example.com","action":""}'];

        $first = $this->verify(self::DUMMY_TOKEN, $dummyResponse, secret: self::DUMMY_SECRET, hostnames: []);
        $second = $this->verify(self::DUMMY_TOKEN, $dummyResponse, secret: self::DUMMY_SECRET, hostnames: []);

        $this->assertTrue($first->isValid());
        $this->assertTrue($second->isValid());
        $this->assertSame([], $this->consumed);
        $this->assertCount(1, $this->logs);
        $this->assertSame('warning', $this->logs[0][0]);
    }

    #[DataProvider('nonDeveloperModes')]
    public function testDummySecretOutsideDeveloperModeFailsClosed(string $mode): void
    {
        $this->mode = $mode;

        $result = $this->verify(self::DUMMY_TOKEN, $this->ok(), secret: self::DUMMY_SECRET);

        $this->assertErrors(['turnstile-test-key-in-production'], $result);
        $this->assertSame([], $this->posts);
        $this->assertSame([], $this->consumed);
    }

    #[DataProvider('splitModes')]
    public function testDummySecretNeedsDeveloperModeInBothStateAndDeploymentConfig(
        string $stateMode,
        ?string $deployedMode
    ): void {
        $this->mode = $stateMode;
        $this->deployedMode = $deployedMode;

        $result = $this->verify(self::DUMMY_TOKEN, $this->ok(), secret: self::DUMMY_SECRET);

        $this->assertErrors(['turnstile-test-key-in-production'], $result);
        $this->assertSame([], $this->posts);
    }

    public static function splitModes(): array
    {
        return [
            'state developer, env.php production' => [State::MODE_DEVELOPER, State::MODE_PRODUCTION],
            'state developer, env.php unset' => [State::MODE_DEVELOPER, null],
            'state production, env.php developer' => [State::MODE_PRODUCTION, State::MODE_DEVELOPER],
        ];
    }

    public static function nonDeveloperModes(): array
    {
        return [
            'production' => [State::MODE_PRODUCTION],
            'default' => [State::MODE_DEFAULT],
        ];
    }

    public function testSecretResemblingDummyIsNotTreatedAsDummy(): void
    {
        $dummyResponse = [200, '{"success":true,"hostname":"example.com","action":""}'];

        $result = $this->verify('tok', $dummyResponse, secret: '1x0000000000000000000000000000000aa');

        $this->assertErrors(['turnstile-hostname-mismatch'], $result);
        $this->assertLogged(
            'warning',
            'turnstile-hostname-mismatch',
            ['hostname' => 'example.com', 'expected' => ['shop.example.com']]
        );
    }

    public function testDummyKeysAreRecognisedByExactValueOnly(): void
    {
        $dummyKeys = new DummyKeys();

        $this->assertTrue($dummyKeys->isDummySecret('1x0000000000000000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySecret('2x0000000000000000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySecret('3x0000000000000000000000000000000AA'));
        $this->assertFalse($dummyKeys->isDummySecret('1x0000000000000000000000000000000aa'));
        $this->assertFalse($dummyKeys->isDummySecret('1x0000000000000000000000000000000AAB'));
        $this->assertFalse($dummyKeys->isDummySecret(' 1x0000000000000000000000000000000AA'));
        $this->assertFalse($dummyKeys->isDummySecret('1x00000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySiteKey('1x00000000000000000000AA'));
        $this->assertFalse($dummyKeys->isDummySiteKey('production-site-key'));
    }

    #[DataProvider('timeouts')]
    public function testTimeoutIsClampedAndApplied(mixed $configured, int $expected): void
    {
        $this->timeoutConfig = $configured;

        $this->verify('tok', $this->ok());

        $this->assertSame([$expected], $this->timeouts);
    }

    public static function timeouts(): array
    {
        return [
            'configured' => ['5', 5],
            'leading zeros' => ['007', 7],
            'surrounding whitespace' => [' 12 ', 12],
            'default when unset' => [null, 10],
            'default when empty' => ['', 10],
            'default when not a number' => ['ten', 10],
            'default when digits with suffix' => ['5s', 10],
            'fractional is truncated' => ['2.5', 2],
            'zero clamped to 1' => ['0', 1],
            'negative clamped to 1' => ['-3', 1],
            'fraction below 1 clamped to 1' => ['0.5', 1],
            'lower bound' => ['1', 1],
            'upper bound' => ['30', 30],
            'clamped above 30' => ['300', 30],
            'huge clamped to 30' => ['99999999999999999999', 30],
        ];
    }

    public function testExceptionMessagesAreLoggedWithoutSecretAndToken(): void
    {
        $token = '0.token+/value';
        $failure = 'Timed out: secret=' . self::SECRET . '&response=' . urlencode($token) . ' ' . $token;
        $this->clientException = new \Exception($failure);
        $this->verify($token, $this->ok());

        $this->clientException = null;
        $this->storeException = new \RuntimeException($failure);
        $this->verify($token, $this->ok());

        $this->assertCount(2, $this->logs);
        foreach ($this->logs as [, $message, $context]) {
            $this->assertStringNotContainsString(self::SECRET, $message);
            $this->assertMatchesRegularExpression('/\[turnstile-[a-z-]+\]/', $message);
            $this->assertStringContainsString('Exception', $message);
            $this->assertSame(['error' => 'Timed out: secret=***&response=*** ***'], $context);
        }
    }

    /**
     * @param string $token
     * @param array{0: int, 1: string} $response
     * @param string $secret
     * @param array $hostnames
     * @param string $action
     * @param bool $siteKeyConfigured
     * @return ValidationResult
     */
    private function verify(
        string $token,
        array $response,
        string $secret = self::SECRET,
        array $hostnames = ['shop.example.com'],
        string $action = 'contact',
        bool $siteKeyConfigured = true
    ): ValidationResult {
        [$status, $body] = $response;
        $client = $this->createStub(ClientInterface::class);
        $client->method('setTimeout')->willReturnCallback(function ($value): void {
            $this->timeouts[] = $value;
        });
        $client->method('post')->willReturnCallback(function (string $url, array $params): void {
            $this->posts[] = [$url, $params];
            if ($this->clientException !== null) {
                throw $this->clientException;
            }
        });
        $client->method('getStatus')->willReturn($status);
        $client->method('getBody')->willReturn($body);
        $clientFactory = $this->createStub(ClientFactory::class);
        $clientFactory->method('create')->willReturn($client);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($this->timeoutConfig);

        $resultFactory = $this->createStub(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(
            static fn (array $data) => new ValidationResult($data['errors'])
        );

        $store = $this->createStub(ConsumedTokenStore::class);
        $store->method('consume')->willReturnCallback(function (string $token): bool {
            if ($this->storeException !== null) {
                throw $this->storeException;
            }
            if (in_array($token, $this->consumed, true)) {
                return false;
            }
            $this->consumed[] = $token;
            return true;
        });

        $appState = $this->createStub(State::class);
        $appState->method('getMode')->willReturn($this->mode);
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnCallback(
            fn ($key = null, $default = null) => $key === 'MAGE_MODE' ? ($this->deployedMode ?? $default) : $default
        );

        $logger = $this->logger();
        $this->oncePerRequestLogger ??= new OncePerRequestLogger($logger);

        $verifier = new SiteVerifier(
            $clientFactory,
            $scopeConfig,
            $resultFactory,
            new ErrorMessagesProvider(),
            $store,
            new DummyKeys(),
            $this->oncePerRequestLogger,
            $logger,
            $appState,
            $deploymentConfig
        );

        $config = new ValidationConfig(
            $secret,
            '198.51.100.4',
            '',
            $this->createExtensionAttributes([
                'provider' => 'mageos_turnstile',
                'action' => $action,
                'hostnames' => $hostnames,
            ]),
            $siteKeyConfigured
        );
        return $verifier->verify($token, $config);
    }

    /**
     * @return AbstractLogger
     */
    private function logger(): AbstractLogger
    {
        $logs = &$this->logs;
        return new class ($logs) extends AbstractLogger {
            /**
             * @param array $logs
             */
            public function __construct(private array &$logs)
            {
            }

            /**
             * @inheritdoc
             */
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = [(string)$level, (string)$message, $context];
            }
        };
    }

    /**
     * @param string $hostname
     * @param string $action
     * @return array{0: int, 1: string}
     */
    private function ok(string $hostname = 'shop.example.com', string $action = 'contact'): array
    {
        return [
            200,
            json_encode(['success' => true, 'hostname' => $hostname, 'action' => $action, 'error-codes' => []]),
        ];
    }

    /**
     * @param string $level
     * @param string $code
     * @param array $context
     * @return void
     */
    private function assertLogged(string $level, string $code, array $context): void
    {
        $this->assertCount(1, $this->logs);
        $this->assertSame($level, $this->logs[0][0]);
        $this->assertStringContainsString($code, $this->logs[0][1]);
        $this->assertSame($context, $this->logs[0][2]);
    }

    /**
     * @param string[] $codes
     * @param ValidationResult $result
     * @return void
     */
    private function assertErrors(array $codes, ValidationResult $result): void
    {
        $this->assertFalse($result->isValid());
        $this->assertSame($codes, array_keys($result->getErrors()));
    }
}
