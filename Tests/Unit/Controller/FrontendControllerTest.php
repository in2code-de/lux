<?php

declare(strict_types=1);
namespace In2code\Lux\Tests\Unit\Controller;

use In2code\Lux\Controller\FrontendController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;

#[CoversClass(FrontendController::class)]
class FrontendControllerTest extends AbstractFrontendControllerTestCase
{
    private const ERROR_CODE_MISSING_ARGUMENT = 1787577001;
    private const ERROR_CODE_ACTION_NOT_ALLOWED = 1518815149;
    private const ERROR_CODE_MISSING_REFERRER = 1796907457;
    private const DISPATCH_ARGUMENTS = [
        'dispatchAction' => 'pageRequest',
        'identificator' => 'abc',
        'arguments' => ['referrer' => ''],
    ];
    private const EMAIL4LINK_ARGUMENTS = [
        'title' => 'Title',
        'text' => 'Text',
        'href' => 'fileadmin/file.pdf',
    ];

    public static function allowedDispatchActionsDataProvider(): array
    {
        $allowedActions = (new ReflectionClass(FrontendController::class))
            ->getDefaultProperties()['allowedActions'];
        return array_combine($allowedActions, array_map(static fn (string $action) => [$action], $allowedActions));
    }

    #[Test]
    #[DataProvider('allowedDispatchActionsDataProvider')]
    public function initializeDispatchRequestActionAcceptsAllowedAction(string $dispatchAction): void
    {
        $this->expectNotToPerformAssertions();
        $this->getController(['dispatchAction' => $dispatchAction] + self::DISPATCH_ARGUMENTS)
            ->initializeDispatchRequestAction();
    }

    public static function disallowedDispatchActionsDataProvider(): array
    {
        return [
            'unknown action' => ['unknownRequest'],
            'dispatch action itself' => ['dispatchRequest'],
            'empty action' => [''],
        ];
    }

    #[Test]
    #[DataProvider('disallowedDispatchActionsDataProvider')]
    public function initializeDispatchRequestActionRejectsDisallowedAction(string $dispatchAction): void
    {
        $controller = $this->getController(['dispatchAction' => $dispatchAction] + self::DISPATCH_ARGUMENTS);
        $this->assertClientError(
            static fn () => $controller->initializeDispatchRequestAction(),
            self::ERROR_CODE_ACTION_NOT_ALLOWED
        );
    }

    public static function dispatchArgumentNamesDataProvider(): array
    {
        return self::getArgumentNamesDataProvider(self::DISPATCH_ARGUMENTS);
    }

    #[Test]
    #[DataProvider('dispatchArgumentNamesDataProvider')]
    public function initializeDispatchRequestActionRejectsMissingArgument(string $missingArgumentName): void
    {
        $arguments = self::DISPATCH_ARGUMENTS;
        unset($arguments[$missingArgumentName]);
        $controller = $this->getController($arguments);
        $this->assertClientError(
            static fn () => $controller->initializeDispatchRequestAction(),
            self::ERROR_CODE_MISSING_ARGUMENT
        );
    }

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
        $this->getController(['arguments' => $arguments])->initializePageRequestAction();
    }

    #[Test]
    public function initializePageRequestActionRejectsArgumentsWithoutReferrer(): void
    {
        $controller = $this->getController(['arguments' => ['pageUid' => '1', 'languageUid' => '0']]);
        $this->assertClientError(
            static fn () => $controller->initializePageRequestAction(),
            self::ERROR_CODE_MISSING_REFERRER
        );
    }

    #[Test]
    public function initializeEmail4linkActionAcceptsAllArguments(): void
    {
        $this->expectNotToPerformAssertions();
        $this->getController(self::EMAIL4LINK_ARGUMENTS)->initializeEmail4linkAction();
    }

    public static function email4linkArgumentNamesDataProvider(): array
    {
        return self::getArgumentNamesDataProvider(self::EMAIL4LINK_ARGUMENTS);
    }

    #[Test]
    #[DataProvider('email4linkArgumentNamesDataProvider')]
    public function initializeEmail4linkActionRejectsMissingArgument(string $missingArgumentName): void
    {
        $arguments = self::EMAIL4LINK_ARGUMENTS;
        unset($arguments[$missingArgumentName]);
        $controller = $this->getController($arguments);
        $this->assertClientError(
            static fn () => $controller->initializeEmail4linkAction(),
            self::ERROR_CODE_MISSING_ARGUMENT
        );
    }

    private static function getArgumentNamesDataProvider(array $arguments): array
    {
        $argumentNames = array_keys($arguments);
        return array_combine($argumentNames, array_map(static fn (string $name) => [$name], $argumentNames));
    }

    private function getController(array $requestArguments): FrontendController
    {
        return $this->getControllerWithRequestArguments(FrontendController::class, $requestArguments);
    }
}
