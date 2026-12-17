<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Test\Hooks;

use Codeception\Attribute\Depends;
use Codeception\Attribute\Prepare;
use PHPUnit\Framework\Assert;

final class PassingCest
{
    private bool $prepared = false;

    protected function prepare(): void
    {
        $this->prepared = true;
    }

    #[Prepare('prepare')]
    public function testPass(UnitTester $I): void
    {
        $I->comment('body');
        Assert::assertTrue($this->prepared);
    }

    #[Depends('testPass')]
    public function testDependent(): void
    {
        Assert::assertTrue(true);
    }
}
