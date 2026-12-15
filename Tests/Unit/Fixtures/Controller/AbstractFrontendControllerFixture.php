<?php

declare(strict_types=1);
namespace In2code\Lux\Tests\Unit\Fixtures\Controller;

use In2code\Lux\Controller\AbstractFrontendController;
use Throwable;

class AbstractFrontendControllerFixture extends AbstractFrontendController
{
    public function callAssertRequiredArguments(array $argumentNames): void
    {
        $this->assertRequiredArguments($argumentNames);
    }

    public function callAssertNotEmptyArguments(array $argumentNames): void
    {
        $this->assertNotEmptyArguments($argumentNames);
    }

    public function callGetStatus(Throwable $exception): int
    {
        return $this->getStatus($exception);
    }
}
