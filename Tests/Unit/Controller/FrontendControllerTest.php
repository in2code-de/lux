<?php

declare(strict_types=1);
namespace In2code\Lux\Tests\Unit\Controller;

use In2code\Lux\Controller\FrontendController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(FrontendController::class)]
class FrontendControllerTest extends UnitTestCase
{
    private const STATUS_BAD_REQUEST = 400;
    private const ERROR_CODE_MISSING_REFERRER = 1796907457;

    public static function pageRequestArgumentsWithReferrerDataProvider(): array
    {
        return [
            'empty referrer' => [['pageUid' => '1', 'languageUid' => '0', 'referrer' => '']],
            'given referrer' => [['pageUid' => '1', 'languageUid' => '0', 'referrer' => 'https%3A%2F%2Fwww.google.com%2F']],
            'referrer only' => [['referrer' => '']],
        ];
    }

    #[Test]
    #[DataProvider('pageRequestArgumentsWithReferrerDataProvider')]
    public function initializePageRequestActionAcceptsArgumentsWithReferrer(array $arguments): void
    {
        $this->expectNotToPerformAssertions();
        $this->getControllerWithArguments($arguments)->initializePageRequestAction();
    }

    #[Test]
    public function initializePageRequestActionRejectsArgumentsWithoutReferrer(): void
    {
        try {
            $this->getControllerWithArguments(['pageUid' => '1', 'languageUid' => '0'])
                ->initializePageRequestAction();
            self::fail('Expected ' . PropagateResponseException::class . ' was not thrown');
        } catch (PropagateResponseException $exception) {
            $response = $exception->getResponse();
            self::assertSame(self::STATUS_BAD_REQUEST, $response->getStatusCode());
            self::assertSame(
                self::ERROR_CODE_MISSING_REFERRER,
                json_decode((string)$response->getBody(), true)['error']['code']
            );
        }
    }

    private function getControllerWithArguments(array $arguments): FrontendController
    {
        $extbaseRequestParameters = (new ExtbaseRequestParameters(FrontendController::class))
            ->setArgument('arguments', $arguments);
        $request = new Request((new ServerRequest())->withAttribute('extbase', $extbaseRequestParameters));

        $reflectionClass = new ReflectionClass(FrontendController::class);
        $controller = $reflectionClass->newInstanceWithoutConstructor();
        $reflectionClass->getProperty('request')->setValue($controller, $request);
        return $controller;
    }
}
