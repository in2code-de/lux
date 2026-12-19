<?php

declare(strict_types=1);
namespace In2code\Lux\Domain\Tracker;

use In2code\Lux\Events\StopAnyProcessBeforePersistenceEvent;
use In2code\Lux\Exception\RateLimitException;
use In2code\Lux\Utility\ConfigurationUtility;
use Psr\Log\LoggerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;

class RateLimiter
{
    protected const LIMITER_ID = 'lux-tracking';
    protected const LIMITER_POLICY = 'sliding_window';
    protected const LIMITER_INTERVAL = '1 minute';

    public function __construct(
        protected readonly StorageInterface $storage,
        protected readonly LoggerInterface $logger
    ) {
    }

    public function __invoke(StopAnyProcessBeforePersistenceEvent $event): void
    {
        $fingerprintHash = $event->getFingerprint()->getValue();
        if ($this->isRateLimitingEnabled() && $fingerprintHash !== '') {
            $limit = $this->getRateLimit();
            if ($this->isRequestAccepted($fingerprintHash, $limit) === false) {
                $this->logRateLimitExceeded($fingerprintHash, $limit);
                throw new RateLimitException(
                    'Rate limit exceeded: more than ' . $limit . ' requests in last minute',
                    1768214806
                );
            }
        }
    }

    protected function isRequestAccepted(string $fingerprintHash, int $limit): bool
    {
        $factory = new RateLimiterFactory(
            [
                'id' => self::LIMITER_ID,
                'policy' => self::LIMITER_POLICY,
                'limit' => $limit,
                'interval' => self::LIMITER_INTERVAL,
            ],
            $this->storage
        );
        return $factory->create($fingerprintHash)->consume()->isAccepted();
    }

    protected function isRateLimitingEnabled(): bool
    {
        try {
            return ConfigurationUtility::isRateLimitingEnabled();
        } catch (ExtensionConfigurationExtensionNotConfiguredException | ExtensionConfigurationPathDoesNotExistException $exception) {
            return true;
        }
    }

    protected function getRateLimit(): int
    {
        try {
            return ConfigurationUtility::getRateLimitRequestsPerMinute();
        } catch (ExtensionConfigurationExtensionNotConfiguredException | ExtensionConfigurationPathDoesNotExistException $exception) {
            return ConfigurationUtility::RATE_LIMIT;
        }
    }

    protected function logRateLimitExceeded(string $fingerprintHash, int $limit): void
    {
        if (ConfigurationUtility::isExceptionLoggingActivated()) {
            $this->logger->warning('Rate limit exceeded', [
                'fingerprint' => $fingerprintHash,
                'limit' => $limit,
                'component' => 'RateLimiter',
            ]);
        }
    }
}
