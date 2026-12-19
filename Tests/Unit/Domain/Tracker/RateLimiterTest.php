<?php

namespace In2code\Lux\Tests\Unit\Domain\Tracker;

use In2code\Lux\Domain\Model\Fingerprint;
use In2code\Lux\Domain\Tracker\RateLimiter;
use In2code\Lux\Events\StopAnyProcessBeforePersistenceEvent;
use In2code\Lux\Exception\RateLimitException;
use In2code\Lux\Tests\Helper\TestingHelper;
use In2code\Lux\Utility\ConfigurationUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(RateLimiter::class)]
class RateLimiterTest extends UnitTestCase
{
    protected const FINGERPRINT = 'test1234567890abcdef1234567890ab1234567890abcdef1234567890abcdef';

    protected bool $resetSingletonInstances = true;

    public function setUp(): void
    {
        parent::setUp();
        TestingHelper::setDefaultConstants();
    }

    public function tearDown(): void
    {
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['lux']['enableRateLimiting'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['lux']['rateLimitRequestsPerMinute']
        );
        parent::tearDown();
    }

    #[Test]
    public function itAllowsRequestsUpToLimit(): void
    {
        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock->expects(self::never())->method('warning');
        $rateLimiter = new RateLimiter(new InMemoryStorage(), $loggerMock);
        $event = new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue(self::FINGERPRINT));

        for ($request = 0; $request < ConfigurationUtility::RATE_LIMIT; $request++) {
            $rateLimiter->__invoke($event);
        }
        self::assertTrue(true);
    }

    #[Test]
    public function itBlocksRequestsOverLimit(): void
    {
        $rateLimiter = new RateLimiter(new InMemoryStorage(), self::createStub(LoggerInterface::class));
        $event = new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue(self::FINGERPRINT));
        for ($request = 0; $request < ConfigurationUtility::RATE_LIMIT; $request++) {
            $rateLimiter->__invoke($event);
        }

        $this->expectException(RateLimitException::class);
        $this->expectExceptionMessage('Rate limit exceeded');
        $this->expectExceptionCode(1768214806);
        $rateLimiter->__invoke($event);
    }

    #[Test]
    public function itCountsFingerprintsSeparately(): void
    {
        $rateLimiter = new RateLimiter(new InMemoryStorage(), self::createStub(LoggerInterface::class));
        $event = new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue(self::FINGERPRINT));
        for ($request = 0; $request < ConfigurationUtility::RATE_LIMIT; $request++) {
            $rateLimiter->__invoke($event);
        }

        $rateLimiter->__invoke(
            new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue('otherfingerprint'))
        );
        self::assertTrue(true);
    }

    #[Test]
    public function itRespectsConfiguredLimit(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['lux']['rateLimitRequestsPerMinute'] = '3';
        $rateLimiter = new RateLimiter(new InMemoryStorage(), self::createStub(LoggerInterface::class));
        $event = new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue(self::FINGERPRINT));
        for ($request = 0; $request < 3; $request++) {
            $rateLimiter->__invoke($event);
        }

        $this->expectException(RateLimitException::class);
        $rateLimiter->__invoke($event);
    }

    #[Test]
    public function itAllowsAllRequestsIfRateLimitingIsDisabled(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['lux']['enableRateLimiting'] = '0';
        $rateLimiter = new RateLimiter(new InMemoryStorage(), self::createStub(LoggerInterface::class));
        $event = new StopAnyProcessBeforePersistenceEvent($this->createFingerprintWithValue(self::FINGERPRINT));

        for ($request = 0; $request <= ConfigurationUtility::RATE_LIMIT; $request++) {
            $rateLimiter->__invoke($event);
        }
        self::assertTrue(true);
    }

    #[Test]
    public function itIgnoresEmptyFingerprint(): void
    {
        $rateLimiter = new RateLimiter(new InMemoryStorage(), self::createStub(LoggerInterface::class));
        $event = new StopAnyProcessBeforePersistenceEvent(new Fingerprint('example.com', 'TestUA'));

        for ($request = 0; $request <= ConfigurationUtility::RATE_LIMIT; $request++) {
            $rateLimiter->__invoke($event);
        }
        self::assertTrue(true);
    }

    protected function createFingerprintWithValue(string $value): Fingerprint
    {
        $fingerprint = new Fingerprint('example.com', 'TestUA');
        $property = (new ReflectionClass($fingerprint))->getProperty('value');
        $property->setValue($fingerprint, $value);
        return $fingerprint;
    }
}
