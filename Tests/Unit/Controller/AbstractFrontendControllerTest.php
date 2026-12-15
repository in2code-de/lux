<?php

declare(strict_types=1);
namespace In2code\Lux\Tests\Unit\Controller;

use Exception;
use In2code\Lux\Controller\AbstractFrontendController;
use In2code\Lux\Exception\DisallowedUserAgentException;
use In2code\Lux\Exception\FingerprintMustNotBeEmptyException;
use In2code\Lux\Exception\RateLimitException;
use In2code\Lux\Exception\Validation\IdentificatorFormatException;
use In2code\Lux\Tests\Unit\Fixtures\Controller\AbstractFrontendControllerFixture;
use In2code\Lux\Tests\Unit\Fixtures\Exception\RateLimitSubclassException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

#[CoversClass(AbstractFrontendController::class)]
class AbstractFrontendControllerTest extends AbstractFrontendControllerTestCase
{
    private const ERROR_CODE_MISSING_ARGUMENT = 1787577001;
    private const ERROR_CODE_EMPTY_ARGUMENT = 1787577002;

    #[Test]
    public function assertRequiredArgumentsAcceptsGivenArguments(): void
    {
        $this->expectNotToPerformAssertions();
        $this->getController(['first' => '', 'second' => []])->callAssertRequiredArguments(['first', 'second']);
    }

    #[Test]
    public function assertRequiredArgumentsRejectsMissingArgument(): void
    {
        $controller = $this->getController(['first' => 'value']);
        $this->assertClientError(
            static fn () => $controller->callAssertRequiredArguments(['first', 'second']),
            self::ERROR_CODE_MISSING_ARGUMENT
        );
    }

    public static function notEmptyValuesDataProvider(): array
    {
        return [
            'string' => ['value'],
            'string zero' => ['0'],
            'integer zero' => [0],
            'false' => [false],
            'filled array' => [['value']],
        ];
    }

    #[Test]
    #[DataProvider('notEmptyValuesDataProvider')]
    public function assertNotEmptyArgumentsAcceptsNotEmptyValue(mixed $value): void
    {
        $this->expectNotToPerformAssertions();
        $this->getController(['argument' => $value])->callAssertNotEmptyArguments(['argument']);
    }

    public static function emptyValuesDataProvider(): array
    {
        return [
            'empty string' => [''],
            'empty array' => [[]],
        ];
    }

    #[Test]
    #[DataProvider('emptyValuesDataProvider')]
    public function assertNotEmptyArgumentsRejectsEmptyValue(mixed $value): void
    {
        $controller = $this->getController(['argument' => $value]);
        $this->assertClientError(
            static fn () => $controller->callAssertNotEmptyArguments(['argument']),
            self::ERROR_CODE_EMPTY_ARGUMENT
        );
    }

    #[Test]
    public function assertNotEmptyArgumentsRejectsMissingArgument(): void
    {
        $controller = $this->getController([]);
        $this->assertClientError(
            static fn () => $controller->callAssertNotEmptyArguments(['argument']),
            self::ERROR_CODE_MISSING_ARGUMENT
        );
    }

    public static function exceptionStatusDataProvider(): array
    {
        return [
            'empty fingerprint' => [new FingerprintMustNotBeEmptyException(), 400],
            'invalid identificator' => [new IdentificatorFormatException(), 400],
            'disallowed user agent' => [new DisallowedUserAgentException(), 403],
            'rate limit' => [new RateLimitException(), 429],
            'subclass of mapped exception' => [new RateLimitSubclassException(), 429],
            'unmapped exception' => [new Exception(), 500],
        ];
    }

    #[Test]
    #[DataProvider('exceptionStatusDataProvider')]
    public function getStatusReturnsStatusForException(Throwable $exception, int $expectedStatus): void
    {
        self::assertSame($expectedStatus, $this->getController([])->callGetStatus($exception));
    }

    private function getController(array $requestArguments): AbstractFrontendControllerFixture
    {
        return $this->getControllerWithRequestArguments(AbstractFrontendControllerFixture::class, $requestArguments);
    }
}
