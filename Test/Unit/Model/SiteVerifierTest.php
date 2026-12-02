<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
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
use Psr\Log\NullLogger;

class SiteVerifierTest extends TestCase
{
    use ExtensionAttributesFactory;

    private const SECRET = '0x4AAAAAAAproductionSecret';
    private const DUMMY_SECRET = '1x0000000000000000000000000000000AA';

    /**
     * @var array<int, array{0: string, 1: array}>
     */
    private array $posts = [];

    /**
     * @var string[]
     */
    private array $consumed = [];

    /**
     * @var bool
     */
    private bool $storeFails = false;

    /**
     * @var OncePerRequestLogger|null
     */
    private ?OncePerRequestLogger $oncePerRequestLogger = null;

    /**
     * @var string[]
     */
    private array $warnings = [];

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

    public function testMissingSecretFailsAsMisconfigured(): void
    {
        $this->assertErrors(['turnstile-misconfigured'], $this->verify('tok', $this->ok(), secret: ''));
        $this->assertSame([], $this->posts);
    }

    #[DataProvider('unavailableResponses')]
    public function testTransportAndProtocolFailuresFailClosed(int $status, string $body, bool $throw): void
    {
        $result = $this->verify('tok', [$status, $body, $throw]);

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
        $result = $this->verify('tok', [200, '{"success":false,"error-codes":["timeout-or-duplicate"]}', false]);

        $this->assertErrors(['turnstile-timeout-or-duplicate'], $result);
        $this->assertSame([], $this->consumed);
    }

    public function testCloudflareRejectionWithoutCodesIsUnknownError(): void
    {
        $this->assertErrors(['turnstile-unknown-error'], $this->verify('tok', [200, '{"success":false}', false]));
    }

    public function testSuccessThatIsNotBooleanTrueIsRejected(): void
    {
        $body = '{"success":"true","hostname":"shop.example.com","action":"contact"}';
        $result = $this->verify('tok', [200, $body, false]);

        $this->assertFalse($result->isValid());
        $this->assertSame([], $this->consumed);
    }

    public function testHostnameMismatchFails(): void
    {
        $result = $this->verify('tok', $this->ok(hostname: 'evil.example.net'));

        $this->assertErrors(['turnstile-hostname-mismatch'], $result);
        $this->assertSame([], $this->consumed);
    }

    public function testHostnameComparisonIsCaseInsensitive(): void
    {
        $this->assertTrue($this->verify('tok', $this->ok(hostname: 'Shop.Example.COM'))->isValid());
    }

    public function testEmptyHostnamePolicyFailsWithoutCallingCloudflare(): void
    {
        $this->assertErrors(['turnstile-hostname-policy-empty'], $this->verify('tok', $this->ok(), hostnames: []));
        $this->assertSame([], $this->posts);
    }

    public function testActionMismatchFails(): void
    {
        $result = $this->verify('tok', $this->ok(action: 'customer_login'));

        $this->assertErrors(['turnstile-action-mismatch'], $result);
        $this->assertSame([], $this->consumed);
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
        $this->storeFails = true;

        $this->assertErrors(['turnstile-replay-store-error'], $this->verify('tok', $this->ok()));
    }

    public function testDummySecretSkipsHostnameAndActionChecksAndWarnsOnce(): void
    {
        $dummyResponse = [200, '{"success":true,"hostname":"example.com","action":""}', false];

        $first = $this->verify('XXXX.DUMMY.TOKEN.XXXX', $dummyResponse, secret: self::DUMMY_SECRET, hostnames: []);
        $second = $this->verify('XXXX.DUMMY.TOKEN.XXXX', $dummyResponse, secret: self::DUMMY_SECRET, hostnames: []);

        $this->assertTrue($first->isValid());
        $this->assertErrors(['turnstile-token-replayed'], $second);
        $this->assertCount(1, $this->warnings);
    }

    public function testSecretResemblingDummyIsNotTreatedAsDummy(): void
    {
        $dummyResponse = [200, '{"success":true,"hostname":"example.com","action":""}', false];

        $result = $this->verify('tok', $dummyResponse, secret: self::DUMMY_SECRET . ' ');

        $this->assertErrors(['turnstile-hostname-mismatch'], $result);
        $this->assertSame([], $this->warnings);
    }

    public function testDummyKeysAreRecognisedByExactValueOnly(): void
    {
        $dummyKeys = new DummyKeys();

        $this->assertTrue($dummyKeys->isDummySecret('1x0000000000000000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySecret('2x0000000000000000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySecret('3x0000000000000000000000000000000AA'));
        $this->assertFalse($dummyKeys->isDummySecret('1x0000000000000000000000000000000aa'));
        $this->assertFalse($dummyKeys->isDummySecret('1x0000000000000000000000000000000AAB'));
        $this->assertFalse($dummyKeys->isDummySecret('1x00000000000000000000AA'));
        $this->assertTrue($dummyKeys->isDummySiteKey('1x00000000000000000000AA'));
        $this->assertFalse($dummyKeys->isDummySiteKey('production-site-key'));
    }

    /**
     * @param array{0: int, 1: string, 2: bool} $response
     */
    private function verify(
        string $token,
        array $response,
        string $secret = self::SECRET,
        array $hostnames = ['shop.example.com'],
        string $action = 'contact'
    ): ValidationResult {
        [$status, $body, $throw] = $response;
        $client = $this->createStub(ClientInterface::class);
        $client->method('post')->willReturnCallback(function (string $url, array $params) use ($throw): void {
            $this->posts[] = [$url, $params];
            if ($throw) {
                throw new \Exception('Operation timed out');
            }
        });
        $client->method('getStatus')->willReturn($status);
        $client->method('getBody')->willReturn($body);
        $clientFactory = $this->createStub(ClientFactory::class);
        $clientFactory->method('create')->willReturn($client);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('5');

        $resultFactory = $this->createStub(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(
            static fn (array $data) => new ValidationResult($data['errors'])
        );

        $store = $this->createStub(ConsumedTokenStore::class);
        $store->method('consume')->willReturnCallback(function (string $token): bool {
            if ($this->storeFails) {
                throw new \RuntimeException('db down');
            }
            if (in_array($token, $this->consumed, true)) {
                return false;
            }
            $this->consumed[] = $token;
            return true;
        });

        if ($this->oncePerRequestLogger === null) {
            $warnings = &$this->warnings;
            $this->oncePerRequestLogger = new OncePerRequestLogger(new class ($warnings) extends AbstractLogger {
                public function __construct(private array &$warnings)
                {
                }

                public function log($level, \Stringable|string $message, array $context = []): void
                {
                    $this->warnings[] = (string)$message;
                }
            });
        }

        $verifier = new SiteVerifier(
            $clientFactory,
            $scopeConfig,
            $resultFactory,
            new ErrorMessagesProvider(),
            $store,
            new DummyKeys(),
            $this->oncePerRequestLogger,
            new NullLogger()
        );

        $config = new ValidationConfig(
            $secret,
            '198.51.100.4',
            '',
            $this->createExtensionAttributes([
                'provider' => 'mageos_turnstile',
                'action' => $action,
                'hostnames' => $hostnames,
            ])
        );
        return $verifier->verify($token, $config);
    }

    /**
     * @return array{0: int, 1: string, 2: bool}
     */
    private function ok(string $hostname = 'shop.example.com', string $action = 'contact'): array
    {
        return [
            200,
            json_encode(['success' => true, 'hostname' => $hostname, 'action' => $action, 'error-codes' => []]),
            false,
        ];
    }

    /**
     * @param string[] $codes
     */
    private function assertErrors(array $codes, ValidationResult $result): void
    {
        $this->assertFalse($result->isValid());
        $this->assertSame($codes, array_keys($result->getErrors()));
    }
}
