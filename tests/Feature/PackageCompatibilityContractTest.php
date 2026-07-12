<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class PackageCompatibilityContractTest extends TestCase
{
    /**
     * @return array<int, array{laravel: string, testbench: string, php: string}>
     */
    private function requiredCompatibilityMatrix(): array
    {
        return [
            ['laravel' => '12', 'testbench' => '10', 'php' => '8.2'],
            ['laravel' => '12', 'testbench' => '10', 'php' => '8.3'],
            ['laravel' => '12', 'testbench' => '10', 'php' => '8.4'],
            ['laravel' => '12', 'testbench' => '10', 'php' => '8.5'],
            ['laravel' => '13', 'testbench' => '11', 'php' => '8.3'],
            ['laravel' => '13', 'testbench' => '11', 'php' => '8.4'],
            ['laravel' => '13', 'testbench' => '11', 'php' => '8.5'],
        ];
    }

    public function test_composer_declares_supported_laravel_and_testbench_majors(): void
    {
        $composer = $this->composerJson();

        $this->assertSame('^8.2', $composer['require']['php'] ?? null);

        foreach ($composer['require'] ?? [] as $package => $constraint) {
            if (! str_starts_with((string) $package, 'illuminate/')) {
                continue;
            }

            $this->assertDoesNotContainConstraintMajor('^11.0', (string) $constraint, (string) $package);
            $this->assertContainsConstraintMajor('^12.0', (string) $constraint, (string) $package);
            $this->assertContainsConstraintMajor('^13.0', (string) $constraint, (string) $package);
        }

        $testbench = (string) ($composer['require-dev']['orchestra/testbench'] ?? '');

        $this->assertDoesNotContainConstraintMajor('^9.0', $testbench, 'orchestra/testbench');
        $this->assertContainsConstraintMajor('^10.0', $testbench, 'orchestra/testbench');
        $this->assertContainsConstraintMajor('^11.0', $testbench, 'orchestra/testbench');
        $this->assertSame([], $this->trackedFiles('composer.lock'));
    }

    public function test_ci_declares_every_supported_compatibility_combination(): void
    {
        $workflow = $this->workflow();
        $jobs = $workflow['jobs'] ?? [];
        $matrix = $jobs['compatibility']['strategy']['matrix']['include'] ?? null;

        $this->assertIsArray($matrix);

        $actual = array_map(fn (array $row): string => $this->matrixKey($row), $matrix);
        $required = array_map(fn (array $row): string => $this->matrixKey($row), $this->requiredCompatibilityMatrix());

        sort($actual);
        sort($required);

        $this->assertSame($required, $actual);
        $this->assertContains('12|10|8.5', $actual);
        $this->assertContains('13|11|8.5', $actual);
        $this->assertNotContains('13|11|8.2', $actual);

        foreach ($matrix as $row) {
            $laravel = (string) $row['laravel'];
            $testbench = (string) $row['testbench'];

            $expectedTestbench = match ($laravel) {
                '12' => '10',
                '13' => '11',
                default => null,
            };

            $this->assertSame($expectedTestbench, $testbench);
            $this->assertNotSame('11', $laravel);
            $this->assertNotSame('9', $testbench);
        }

        $this->assertResolvedVersionAssertionExists($jobs['compatibility'] ?? []);
        $this->assertComposerToolVersion($jobs['compatibility'] ?? [], 'composer:2.10');
    }

    public function test_ci_declares_lowest_dependency_quality_and_coverage_jobs(): void
    {
        $jobs = $this->workflow()['jobs'] ?? [];

        $lowest = $jobs['lowest-dependencies'] ?? null;

        $this->assertIsArray($lowest);
        $this->assertSame(12, (int) ($lowest['env']['EXPECTED_LARAVEL_MAJOR'] ?? 0));
        $this->assertSame(10, (int) ($lowest['env']['EXPECTED_TESTBENCH_MAJOR'] ?? 0));
        $this->assertSame('8.2', $this->setupPhpVersion($lowest));
        $this->assertJobRunContains($lowest, '--prefer-lowest');
        $this->assertJobRunContains($lowest, '--with="orchestra/testbench:^10.0"');
        $this->assertResolvedVersionAssertionExists($lowest);
        $this->assertComposerToolVersion($lowest, 'composer:2.10');
        $this->assertJobRunContains($lowest, '--display-all-issues');
        $this->assertJobRunContains($lowest, '--testdox');
        $this->assertJobRunContains($lowest, '--log-junit="build/test-results/junit.xml"');

        $quality = $jobs['quality'] ?? null;

        $this->assertIsArray($quality);
        $this->assertSame(13, (int) ($quality['env']['EXPECTED_LARAVEL_MAJOR'] ?? 0));
        $this->assertSame(11, (int) ($quality['env']['EXPECTED_TESTBENCH_MAJOR'] ?? 0));
        $this->assertSame('8.4', $this->setupPhpVersion($quality));
        $this->assertJobRunContains($quality, 'composer audit --locked');
        $this->assertJobRunContains($quality, 'vendor/bin/pint --test');
        $this->assertJobRunContains($quality, 'vendor/bin/phpstan analyse --memory-limit=1G');
        $this->assertJobRunContains($quality, 'composer audit:api');
        $this->assertJobRunContains($quality, 'php scripts/audit-release.php');
        $this->assertJobRunContains($quality, 'git diff --check');

        $coverage = $jobs['coverage'] ?? null;

        $this->assertIsArray($coverage);
        $this->assertSame(13, (int) ($coverage['env']['EXPECTED_LARAVEL_MAJOR'] ?? 0));
        $this->assertSame(11, (int) ($coverage['env']['EXPECTED_TESTBENCH_MAJOR'] ?? 0));
        $this->assertSame('8.4', $this->setupPhpVersion($coverage));
        $this->assertSetupPhpCoverage($coverage, 'pcov');
        $this->assertJobRunContains($coverage, '--coverage-clover=build/coverage/clover.xml');
        $this->assertJobRunContains($coverage, 'test -s build/coverage/clover.xml');
        $this->assertResolvedVersionAssertionExists($coverage);
        $this->assertComposerToolVersion($coverage, 'composer:2.10');
    }

    public function test_ci_uses_current_actions_and_uploads_phpunit_diagnostics(): void
    {
        $jobs = $this->workflow()['jobs'] ?? [];

        foreach (['compatibility', 'quality', 'lowest-dependencies', 'coverage'] as $jobName) {
            $job = $jobs[$jobName] ?? null;

            $this->assertIsArray($job, "{$jobName} job must exist");
            $this->assertStepUses($job, 'actions/checkout@v5');

            if ($this->hasStepUsing($job, 'actions/cache@v5')) {
                $this->assertStepUses($job, 'actions/cache@v5');
            }
        }

        $this->assertUploadArtifactNamesAreUnique();

        foreach (['compatibility', 'lowest-dependencies', 'coverage'] as $jobName) {
            $job = $jobs[$jobName] ?? null;

            $this->assertIsArray($job);
            $this->assertStepUses($job, 'actions/upload-artifact@v6');
            $this->assertJobRunContains($job, '--display-all-issues');
            $this->assertJobRunContains($job, '--testdox');
            $this->assertJobRunContains($job, '--log-junit="build/test-results/junit.xml"');
        }

        $workflowText = $this->readProjectFile('.github/workflows/tests.yml');

        $this->assertStringNotContainsString('actions/checkout@v4', $workflowText);
        $this->assertStringNotContainsString('actions/cache@v4', $workflowText);
        $this->assertStringNotContainsString('actions/upload-artifact@v4', $workflowText);
        $this->assertStringNotContainsString('actions/checkout@v6', $workflowText);
    }

    public function test_ci_preserves_composer_security_policies(): void
    {
        $workflow = $this->workflow();
        $workflowText = $this->readProjectFile('.github/workflows/tests.yml');
        $jobs = $workflow['jobs'] ?? [];

        foreach ([
            'policy.advisories.block false',
            'policy.malware.block false',
            'audit.block-insecure false',
            '--no-blocking',
            'COMPOSER_NO_BLOCKING',
            'composer audit --locked --no-dev || true',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $workflowText);
        }

        foreach (['compatibility', 'quality', 'lowest-dependencies', 'coverage'] as $jobName) {
            $job = $jobs[$jobName] ?? null;

            $this->assertIsArray($job, "{$jobName} job must exist");
            $this->assertComposerToolVersion($job, 'composer:2.10');
        }

        $qualityAuditRuns = $this->stepRunsContaining($jobs['quality'] ?? [], 'composer audit --locked');

        $this->assertCount(1, $qualityAuditRuns);
        $this->assertStringNotContainsString('|| true', $qualityAuditRuns[0]);
    }

    public function test_compatibility_documentation_mentions_supported_laravel_and_php_boundaries(): void
    {
        $docs = implode("\n", [
            $this->readProjectFile('README.md'),
            $this->readProjectFile('README.fa.md'),
            $this->readProjectFile('docs/en/README.md'),
            $this->readProjectFile('docs/fa/README.md'),
            $this->readProjectFile('UPGRADE.md'),
        ]);

        foreach ([
            'Laravel 12 is now the minimum supported Laravel version',
            'Laravel 11 support was intentionally removed',
            'Laravel 12 or Laravel 13 is required',
            'Laravel 13 requires PHP 8.3 or newer',
            'Laravel 12 consumers can continue using PHP 8.2',
            'Testbench is a development dependency only',
            'Applications do not install Testbench as a runtime package',
            'v0.5.0',
        ] as $expected) {
            $this->assertStringContainsString($expected, $docs);
        }

        foreach ([
            'Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است',
            'پشتیبانی Laravel 11 عمدا حذف شده است',
            'Laravel 12 یا Laravel 13 لازم است',
            'Laravel 13 به PHP 8.3 یا جدیدتر نیاز دارد',
            'مصرف‌کننده‌های Laravel 12 می‌توانند از PHP 8.2 استفاده کنند',
            'Testbench فقط dependency توسعه است',
            'اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند',
        ] as $expected) {
            $this->assertStringContainsString($expected, $docs);
        }

        $this->assertStringContainsString('Laravel 11 applications must remain on the last Laravel-11-compatible package release', $docs);
        $this->assertStringContainsString('composer require zarbinco/laravel-vandar:^0.4', $docs);
    }

    /**
     * @return array<string, mixed>
     */
    private function composerJson(): array
    {
        $composer = json_decode($this->readProjectFile('composer.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);

        return $composer;
    }

    /**
     * @return array<string, mixed>
     */
    private function workflow(): array
    {
        $workflow = Yaml::parse($this->readProjectFile('.github/workflows/tests.yml'));

        $this->assertIsArray($workflow);

        return $workflow;
    }

    private function assertContainsConstraintMajor(string $major, string $constraint, string $package): void
    {
        $parts = preg_split('/\s*\|\s*/', $constraint) ?: [];

        $this->assertContains($major, $parts, "{$package} must declare {$major}");
    }

    private function assertDoesNotContainConstraintMajor(string $major, string $constraint, string $package): void
    {
        $parts = preg_split('/\s*\|\s*/', $constraint) ?: [];

        $this->assertNotContains($major, $parts, "{$package} must not declare {$major}");
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matrixKey(array $row): string
    {
        return implode('|', [
            (string) ($row['laravel'] ?? ''),
            (string) ($row['testbench'] ?? ''),
            (string) ($row['php'] ?? ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function setupPhpVersion(array $job): string
    {
        foreach (($job['steps'] ?? []) as $step) {
            if (($step['uses'] ?? '') === 'shivammathur/setup-php@v2') {
                return (string) ($step['with']['php-version'] ?? '');
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function assertSetupPhpCoverage(array $job, string $expected): void
    {
        foreach (($job['steps'] ?? []) as $step) {
            if (($step['uses'] ?? '') === 'shivammathur/setup-php@v2') {
                $this->assertSame($expected, (string) ($step['with']['coverage'] ?? ''));

                return;
            }
        }

        $this->fail('setup-php step not found');
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function assertComposerToolVersion(array $job, string $expected): void
    {
        foreach (($job['steps'] ?? []) as $step) {
            if (($step['uses'] ?? '') === 'shivammathur/setup-php@v2') {
                $tools = array_map('trim', explode(',', (string) ($step['with']['tools'] ?? '')));

                $this->assertContains($expected, $tools);

                return;
            }
        }

        $this->fail('setup-php step not found');
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function assertResolvedVersionAssertionExists(array $job): void
    {
        $this->assertJobRunContains($job, 'Composer\InstalledVersions::getVersion("laravel/framework")');
        $this->assertJobRunContains($job, 'Composer\InstalledVersions::getVersion("orchestra/testbench")');
        $this->assertJobRunContains($job, 'EXPECTED_LARAVEL_MAJOR');
        $this->assertJobRunContains($job, 'EXPECTED_TESTBENCH_MAJOR');
        $this->assertJobRunContains($job, 'Unexpected compatibility resolution');
        $this->assertJobRunContains($job, 'exit(1)');
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function assertStepUses(array $job, string $expected): void
    {
        $this->assertTrue(
            $this->hasStepUsing($job, $expected),
            "Job must use {$expected}",
        );
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function hasStepUsing(array $job, string $expected): bool
    {
        foreach (($job['steps'] ?? []) as $step) {
            if (($step['uses'] ?? '') === $expected) {
                return true;
            }
        }

        return false;
    }

    private function assertUploadArtifactNamesAreUnique(): void
    {
        $names = [];

        foreach (($this->workflow()['jobs'] ?? []) as $job) {
            if (! is_array($job)) {
                continue;
            }

            foreach (($job['steps'] ?? []) as $step) {
                if (($step['uses'] ?? '') !== 'actions/upload-artifact@v6') {
                    continue;
                }

                $name = $step['with']['name'] ?? null;

                $this->assertIsString($name);
                $this->assertNotContains($name, $names, "Artifact name {$name} must be unique");
                $names[] = $name;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function assertJobRunContains(array $job, string $needle): void
    {
        $this->assertStringContainsString($needle, implode("\n", $this->jobRuns($job)));
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<int, string>
     */
    private function stepRunsContaining(array $job, string $needle): array
    {
        return array_values(array_filter(
            $this->jobRuns($job),
            static fn (string $run): bool => str_contains($run, $needle),
        ));
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<int, string>
     */
    private function jobRuns(array $job): array
    {
        $runs = [];

        foreach (($job['steps'] ?? []) as $step) {
            if (isset($step['run'])) {
                $runs[] = (string) $step['run'];
            }
        }

        return $runs;
    }

    private function readProjectFile(string $path): string
    {
        return (string) file_get_contents($this->projectPath($path));
    }

    private function projectPath(string $path): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    /**
     * @return array<int, string>
     */
    private function trackedFiles(string $path): array
    {
        $command = 'git -C '.escapeshellarg(dirname(__DIR__, 2)).' ls-files '.escapeshellarg($path);
        exec($command, $output, $exitCode);

        $this->assertSame(0, $exitCode);

        return array_values(array_filter(array_map('trim', $output)));
    }
}
