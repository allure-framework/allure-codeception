<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Internal;

final class LifecycleHookState
{
    /**
     * @var array<string, string>
     */
    private array $suiteContainers = [];

    /**
     * @var array<string, true>
     */
    private array $startedTests = [];

    private ?string $activeFixtureUuid = null;

    private ?string $activeHookName = null;

    public function setActiveFixture(string $uuid, string $hookName): void
    {
        $this->activeFixtureUuid = $uuid;
        $this->activeHookName = $hookName;
    }

    public function getActiveFixtureUuid(): ?string
    {
        return $this->activeFixtureUuid;
    }

    public function getActiveHookName(): ?string
    {
        return $this->activeHookName;
    }

    public function clearActiveFixture(): void
    {
        $this->activeFixtureUuid = null;
        $this->activeHookName = null;
    }

    public function registerSuiteContainer(string $suiteName, string $containerUuid): void
    {
        $this->suiteContainers[$suiteName] = $containerUuid;
    }

    public function getSuiteContainerId(string $suiteName): ?string
    {
        return $this->suiteContainers[$suiteName] ?? null;
    }

    public function clearSuiteContainer(string $suiteName): void
    {
        unset($this->suiteContainers[$suiteName]);
    }

    public function markTestStarted(string $testUuid): void
    {
        $this->startedTests[$testUuid] = true;
    }

    public function wasTestStarted(string $testUuid): bool
    {
        return isset($this->startedTests[$testUuid]);
    }

    public function clearTestStarted(string $testUuid): void
    {
        unset($this->startedTests[$testUuid]);
    }
}
