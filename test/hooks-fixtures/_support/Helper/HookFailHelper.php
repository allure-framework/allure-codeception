<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Test\Hooks\Helper;

use Codeception\Module;
use Codeception\Step;
use Codeception\TestInterface;
use Exception;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Module hooks controlled by ALLURE_HOOK_FAIL / ALLURE_HOOK_MODE env vars.
 */
final class HookFailHelper extends Module
{
    public static bool $suiteReady = false;

    /** @var list<string> */
    private array $stepHooks = [];

    // phpcs:disable PSR2.Methods.MethodDeclaration.Underscore
    public function _beforeSuite(array $settings = []): void
    {
        self::$suiteReady = true;
        $this->maybeFail('_beforeSuite');
    }

    public function _afterSuite(): void
    {
        $this->maybeFail('_afterSuite');
    }

    public function _before(TestInterface $test): void
    {
        $this->stepHooks = [];
        $this->maybeFail('_before');
    }

    public function _after(TestInterface $test): void
    {
        $metadata = $test->getMetadata();
        $metadata->addReport('step hooks', implode(',', $this->stepHooks));
        $metadata->addReport('test source', $metadata->getFilename());
        $this->maybeFail('_after');
    }

    public function _failed(TestInterface $test, Exception $fail): void
    {
        $test->getMetadata()->addReport('failure', $fail->getMessage());
    }

    public function _beforeStep(Step $step): void
    {
        $this->stepHooks[] = 'before ' . $step->getAction();
    }

    public function _afterStep(Step $step): void
    {
        $this->stepHooks[] = 'after ' . $step->getAction();
    }
    // phpcs:enable PSR2.Methods.MethodDeclaration.Underscore

    private function maybeFail(string $hookName): void
    {
        $target = getenv('ALLURE_HOOK_FAIL');
        if ($target !== $hookName) {
            return;
        }

        $mode = getenv('ALLURE_HOOK_MODE') ?: 'throw';
        match ($mode) {
            'assert' => Assert::fail("{$hookName} assertion"),
            'empty' => throw new RuntimeException(''),
            default => throw new RuntimeException("{$hookName} boom"),
        };
    }
}
