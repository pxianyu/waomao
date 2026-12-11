<?php

declare(strict_types=1);

namespace Tests\Rules;

use Harness\Rules\NoRequestExit;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<NoRequestExit> */
final class HarnessRequestExitTest extends RuleTestCase
{
    protected function getRule(): NoRequestExit
    {
        return new NoRequestExit([__DIR__ . '/fixtures/request']);
    }

    public function testOnlyRequestExitAndDieAreRejected(): void
    {
        $message = 'WM-001: Request code must not call exit or die.';
        $this->analyse([
            __DIR__ . '/fixtures/request/forbidden.php',
            __DIR__ . '/fixtures/request/response.php',
            __DIR__ . '/fixtures/request-cli/exit.php',
        ], [[$message, 3], [$message, 4]]);
    }
}
