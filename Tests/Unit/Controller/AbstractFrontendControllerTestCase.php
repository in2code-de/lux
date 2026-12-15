<?php

declare(strict_types=1);
namespace In2code\Lux\Tests\Unit\Controller;

use ReflectionClass;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

abstract class AbstractFrontendControllerTestCase extends UnitTestCase
{
    protected const STATUS_BAD_REQUEST = 400;

    /**
     * @template T of object
     * @param class-string<T> $controllerClassName
     * @param array<string, mixed> $requestArguments
     * @return T
     */
    protected function getControllerWithRequestArguments(string $controllerClassName, array $requestArguments): object
    {
        $extbaseRequestParameters = (new ExtbaseRequestParameters($controllerClassName))
            ->setArguments($requestArguments);
        $request = new Request((new ServerRequest())->withAttribute('extbase', $extbaseRequestParameters));

        $reflectionClass = new ReflectionClass($controllerClassName);
        $controller = $reflectionClass->newInstanceWithoutConstructor();
        $reflectionClass->getProperty('request')->setValue($controller, $request);
        return $controller;
    }

    protected function assertClientError(callable $call, int $expectedCode): void
    {
        try {
            $call();
            self::fail('Expected ' . PropagateResponseException::class . ' was not thrown');
        } catch (PropagateResponseException $exception) {
            $response = $exception->getResponse();
            self::assertSame(self::STATUS_BAD_REQUEST, $response->getStatusCode());
            self::assertSame($expectedCode, json_decode((string)$response->getBody(), true)['error']['code']);
        }
    }
}
