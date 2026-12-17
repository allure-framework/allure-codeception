<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Test\Hooks;

use Codeception\Test\Unit;
use Qameta\Allure\Codeception\Test\Hooks\Helper\HookFailHelper;
use RuntimeException;

final class ClassHooksTest extends Unit
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::assertTrue(HookFailHelper::$suiteReady, 'Class setup ran before module suite setup');
    }

    public function testPass(): void
    {
        self::assertTrue(true);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        if (getenv('ALLURE_HOOK_FAIL') === 'tearDownAfterClass') {
            throw new RuntimeException('class teardown boom');
        }
    }
}
