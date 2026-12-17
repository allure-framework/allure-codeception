<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Test\Unit;

use Codeception\Test\Unit;
use Codeception\Util\FileSystem;
use Qameta\Allure\Codeception\Test\Hooks\PassingCest;
use Qameta\Allure\Model\GlobalErrorStatus;

use function array_map;
use function array_merge;
use function dirname;
use function fclose;
use function file_get_contents;
use function getenv;
use function glob;
use function is_resource;
use function json_encode;
use function mkdir;
use function proc_close;
use function proc_open;
use function stream_get_contents;
use function sys_get_temp_dir;
use function trim;
use function uniqid;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * @psalm-type ReportResult = array{
 *     uuid: string, fullName: string, start: int, stop: int, status: string,
 *     statusDetails: array{message: string, trace: string}, attachments: list<array{name: string, source: string}>
 * }
 */
final class HookFailureIntegrationTest extends Unit
{
    private string $outputDirectory;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->outputDirectory = sys_get_temp_dir() . '/allure-codeception-hook-int-' . uniqid('', true);
        mkdir($this->outputDirectory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        FileSystem::deleteDir($this->outputDirectory);
        parent::tearDown();
    }

    /**
     * @param non-empty-string $messagePrefix
     * @dataProvider providerHookFailures
     */
    public function testHookFailure_EmitsFixtureAndSinglePrefixedGlobal(
        string $hookName,
        string $mode,
        string $messagePrefix,
        string $fixtureStatus,
    ): void {
        $classTeardown = $hookName === 'tearDownAfterClass';
        $file = $classTeardown ? 'ClassHooksTest.php' : 'PassingCest.php';
        [$output, $exitCode] = $this->runHookSuite($file, $hookName, $mode);
        self::assertNotSame(0, $exitCode, $output);

        $globals = $this->readGlobalErrors();
        self::assertCount(1, $globals, $output);
        self::assertStringStartsWith($messagePrefix, $globals[0]['message']);
        if (class_exists(GlobalErrorStatus::class)) {
            self::assertSame($fixtureStatus, $globals[0]['status'] ?? null);
        }

        $fixtures = $this->readFixturesNamed($classTeardown ? '_afterSuite' : $hookName);
        self::assertNotEmpty($fixtures, $output);
        $statuses = array_map(
            static fn (array $fixture): ?string => $fixture['status'] ?? null,
            $fixtures,
        );
        self::assertContains($fixtureStatus, $statuses, (string) json_encode($fixtures));
    }

    public function testSetupErrorAndBlockedDependencyKeepOutcomes(): void
    {
        [$output, $exitCode] = $this->runHookSuite('PassingCest.php', '_before', 'throw');
        self::assertNotSame(0, $exitCode, $output);
        $results = $this->readResults();
        self::assertCount(2, $results, $output);
        $byStatus = array_column($results, null, 'status');
        self::assertStringContainsString('_before boom', $byStatus['broken']['statusDetails']['message']);
        self::assertStringContainsString('depends on', $byStatus['skipped']['statusDetails']['message']);
        foreach ($results as $result) {
            self::assertNotEmpty($result['statusDetails']['trace']);
            self::assertGreaterThan(0, $result['start']);
            self::assertGreaterThanOrEqual($result['start'], $result['stop']);
        }
        // Codeception's _failed callback registers this report before _after.
        $this->assertReportContent($byStatus['broken']['attachments'], 'failure', '_before boom');
    }

    public function testNativeHooksAndReportersRunAlongsideSuiteFixtures(): void
    {
        [$output, $exitCode] = $this->runHookSuite();
        self::assertSame(0, $exitCode, $output);
        $xml = simplexml_load_file($this->outputDirectory . '/junit.xml');
        self::assertNotFalse($xml);
        $cases = $xml->xpath('//testcase');
        self::assertIsArray($cases);
        self::assertCount(3, $cases);

        $results = $this->readResults();
        self::assertCount(3, $results);
        $suiteChildren = [];
        foreach ($this->reportFiles('container') as $file) {
            /** @var array{befores: list<array{name: string}>, children: list<string>} $container */
            $container = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (($container['befores'][0]['name'] ?? null) === '_beforeSuite') {
                $suiteChildren = $container['children'];
            }
        }
        self::assertEqualsCanonicalizing(array_column($results, 'uuid'), $suiteChildren);

        $byName = array_column($results, null, 'fullName');
        $passing = $byName[PassingCest::class . '::testPass'];
        $this->assertReportContent($passing['attachments'], 'step hooks', 'before body,after body');
        $source = file_get_contents(__DIR__ . '/../../hooks-fixtures/unit/PassingCest.php');
        self::assertNotFalse($source);
        $this->assertReportContent($passing['attachments'], 'test source', $source);
    }

    /**
     * @param list<array{name: string, source: string}> $attachments
     */
    private function assertReportContent(array $attachments, string $name, string $expected): void
    {
        $sources = array_column($attachments, 'source', 'name');
        self::assertArrayHasKey($name, $sources);
        self::assertSame($expected, file_get_contents($this->outputDirectory . '/' . $sources[$name]));
    }

    /**
     * @return iterable<string, array{string, string, non-empty-string, string}>
     */
    public static function providerHookFailures(): iterable
    {
        yield 'before throw' => ['_before', 'throw', '_before failed', 'broken'];
        yield 'after throw' => ['_after', 'throw', '_after failed', 'broken'];
        yield 'beforeSuite throw' => ['_beforeSuite', 'throw', '_beforeSuite failed', 'broken'];
        yield 'afterSuite throw' => ['_afterSuite', 'throw', '_afterSuite failed', 'broken'];
        yield 'class teardown' => ['tearDownAfterClass', 'throw', '_afterSuite failed: class teardown boom', 'broken'];
        yield 'before assertion' => ['_before', 'assert', '_before failed', 'failed'];
        yield 'before empty message' => ['_before', 'empty', '_before failed', 'broken'];
    }

    /**
     * Runs the hooks-fixtures suite with env overrides (OS-safe; no shell VAR=value).
     *
     * @return array{string, int}
     */
    private function runHookSuite(string $file = '', string $hookName = '', string $mode = ''): array
    {
        $root = dirname(__DIR__, 3);
        $cmd = [
            PHP_BINARY,
            $root . '/vendor/bin/codecept',
            'run',
            'unit',
            $file,
            '--xml=' . $this->outputDirectory . '/junit.xml',
            '-c',
            $root . '/codeception-hooks.yml',
            '--no-colors',
        ];

        $env = array_merge(
            getenv(),
            [
                'ALLURE_HOOK_OUTPUT' => $this->outputDirectory,
                'ALLURE_HOOK_FAIL' => $hookName,
                'ALLURE_HOOK_MODE' => $mode,
            ],
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, $root, $env);
        self::assertTrue(is_resource($proc), 'Failed to start codecept subprocess');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        $combined = trim(($stdout === false ? '' : $stdout) . "\n" . ($stderr === false ? '' : $stderr));
        return [$combined, $exitCode];
    }

    /**
     * @return list<array{message: string, status?: string}>
     */
    private function readGlobalErrors(): array
    {
        $errors = [];
        foreach ($this->reportFiles('globals') as $file) {
            /** @var array{errors: list<array{message: string, status?: string}>} $data */
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            array_push($errors, ...$data['errors']);
        }

        return $errors;
    }

    /** @return list<ReportResult> */
    private function readResults(): array
    {
        $results = [];
        foreach ($this->reportFiles('result') as $file) {
            /** @var ReportResult $result */
            $result = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $results[] = $result;
        }

        return $results;
    }

    /** @return list<string> */
    private function reportFiles(string $type): array
    {
        $files = glob($this->outputDirectory . "/*-$type.json");
        self::assertNotFalse($files);
        return $files;
    }

    /**
     * @return list<array{name?: string, status?: string}>
     */
    private function readFixturesNamed(string $hookName): array
    {
        $fixtures = [];
        foreach ($this->reportFiles('container') as $file) {
            /**
             * @var array{
             *     befores?: list<array{name?: string, status?: string}>,
             *     afters?: list<array{name?: string, status?: string}>
             * } $data
             */
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ([...($data['befores'] ?? []), ...($data['afters'] ?? [])] as $fixture) {
                if (($fixture['name'] ?? null) === $hookName) {
                    $fixtures[] = $fixture;
                }
            }
        }

        return $fixtures;
    }
}
