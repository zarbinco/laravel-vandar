<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class StaticAnalysisConfigurationTest extends TestCase
{
    public function test_phpstan_level_eight_analyzes_source_and_tests_without_baseline_or_broad_ignores(): void
    {
        $contents = $this->readProjectFile('phpstan.neon.dist');
        $config = Yaml::parse($contents);

        $this->assertIsArray($config);
        $parameters = $config['parameters'] ?? null;
        $this->assertIsArray($parameters);

        $this->assertSame(8, (int) ($parameters['level'] ?? 0));

        $paths = $parameters['paths'] ?? null;
        $this->assertIsArray($paths);
        $this->assertContains('src', $paths);
        $this->assertContains('tests', $paths);

        $this->assertStringNotContainsString('baseline', strtolower($contents));
        $this->assertArrayNotHasKey('ignoreErrors', $parameters);

        $excluded = $parameters['excludePaths']['analyse'] ?? [];
        $this->assertIsArray($excluded);
        $this->assertNotContains('src', $excluded);
        $this->assertNotContains('tests', $excluded);

        $this->assertSame([], $this->trackedFiles('phpstan-baseline.neon'));
    }

    public function test_phase_four_sources_and_tests_are_under_static_analysis_paths(): void
    {
        $config = Yaml::parse($this->readProjectFile('phpstan.neon.dist'));

        $this->assertIsArray($config);
        $parameters = $config['parameters'] ?? null;
        $this->assertIsArray($parameters);

        $paths = $parameters['paths'] ?? null;
        $this->assertIsArray($paths);

        foreach ([
            'src/Contracts/VandarRequestData.php',
            'src/DTO/IpgSendData.php',
            'src/DTO/SettlementCreateData.php',
            'src/DTO/RefundCreateData.php',
            'src/DTO/VandarResponse.php',
            'tests/Feature/PublicApiCompatibilityTest.php',
            'tests/Feature/StaticAnalysisConfigurationTest.php',
            'tests/Fixtures/public-api.php',
            'tests/Fixtures/public-api-properties.php',
            'tests/Fixtures/public-api-inheritance.php',
        ] as $file) {
            $this->assertTrue(
                $this->isCoveredByPhpstanPaths($file, $paths),
                "{$file} must be covered by phpstan.neon.dist paths",
            );
        }
    }

    public function test_public_api_audit_is_wired_into_composer_and_quality_workflow(): void
    {
        $composer = json_decode($this->readProjectFile('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $workflow = Yaml::parse($this->readProjectFile('.github/workflows/tests.yml'));

        $this->assertIsArray($composer);
        $this->assertSame(
            'vendor/bin/phpunit tests/Feature/PublicApiCompatibilityTest.php',
            $composer['scripts']['audit:api'] ?? null,
        );
        $this->assertContains('@audit:api', $composer['scripts']['ci'] ?? []);

        $this->assertIsArray($workflow);
        $jobs = $workflow['jobs'] ?? [];
        $this->assertIsArray($jobs);
        $quality = $jobs['quality'] ?? [];
        $this->assertIsArray($quality);

        $runs = [];
        foreach (($quality['steps'] ?? []) as $step) {
            if (is_array($step) && isset($step['run'])) {
                $runs[] = (string) $step['run'];
            }
        }

        $this->assertContains('composer audit:api', $runs);
    }

    public function test_public_api_audit_fixtures_cover_constructors_properties_and_exception_hierarchy(): void
    {
        $methods = require $this->projectPath('tests/Fixtures/public-api.php');
        $properties = require $this->projectPath('tests/Fixtures/public-api-properties.php');
        $inheritance = require $this->projectPath('tests/Fixtures/public-api-inheritance.php');

        $this->assertIsArray($methods);
        $this->assertIsArray($properties);
        $this->assertIsArray($inheritance);

        foreach ([
            'Zarbinco\\LaravelVandar\\DTO\\VandarResponse',
            'Zarbinco\\LaravelVandar\\DTO\\IpgCallbackVerificationResult',
            'Zarbinco\\LaravelVandar\\DTO\\TokenSet',
            'Zarbinco\\LaravelVandar\\DTO\\IpgSendData',
            'Zarbinco\\LaravelVandar\\DTO\\SettlementCreateData',
            'Zarbinco\\LaravelVandar\\DTO\\RefundCreateData',
        ] as $class) {
            $this->assertArrayHasKey($class, $methods);
            $this->assertArrayHasKey('__construct', $methods[$class]);
        }

        foreach ([
            'Zarbinco\\LaravelVandar\\DTO\\IpgSendData',
            'Zarbinco\\LaravelVandar\\DTO\\SettlementCreateData',
            'Zarbinco\\LaravelVandar\\DTO\\RefundCreateData',
        ] as $class) {
            $this->assertArrayHasKey($class, $properties);
        }

        $this->assertArrayHasKey('Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException', $inheritance);
        $this->assertArrayHasKey('Zarbinco\\LaravelVandar\\Exceptions\\VandarAuthenticationException', $inheritance);
        $this->assertSame(
            'Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException',
            $inheritance['Zarbinco\\LaravelVandar\\Exceptions\\VandarAuthenticationException']['parent'] ?? null,
        );
    }

    public function test_compatibility_policy_keeps_laravel_twelve_as_minimum_supported_framework(): void
    {
        $composer = json_decode($this->readProjectFile('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $workflow = Yaml::parse($this->readProjectFile('.github/workflows/tests.yml'));

        $this->assertIsArray($composer);

        foreach ($composer['require'] ?? [] as $package => $constraint) {
            if (! str_starts_with((string) $package, 'illuminate/')) {
                continue;
            }

            $parts = preg_split('/\s*\|\s*/', (string) $constraint) ?: [];

            $this->assertNotContains('^11.0', $parts, "{$package} must not allow Laravel 11");
            $this->assertContains('^12.0', $parts, "{$package} must allow Laravel 12");
            $this->assertContains('^13.0', $parts, "{$package} must allow Laravel 13");
        }

        $testbenchParts = preg_split('/\s*\|\s*/', (string) ($composer['require-dev']['orchestra/testbench'] ?? '')) ?: [];

        $this->assertNotContains('^9.0', $testbenchParts);
        $this->assertContains('^10.0', $testbenchParts);
        $this->assertContains('^11.0', $testbenchParts);

        $this->assertIsArray($workflow);
        $matrix = $workflow['jobs']['compatibility']['strategy']['matrix']['include'] ?? [];
        $this->assertIsArray($matrix);

        foreach ($matrix as $row) {
            $this->assertIsArray($row);
            $this->assertNotSame('11', (string) ($row['laravel'] ?? ''));
            $this->assertNotSame('9', (string) ($row['testbench'] ?? ''));
        }
    }

    /**
     * @param  array<int, mixed>  $paths
     */
    private function isCoveredByPhpstanPaths(string $file, array $paths): bool
    {
        foreach ($paths as $path) {
            if (! is_string($path)) {
                continue;
            }

            if ($file === $path || str_starts_with($file, rtrim($path, '/').'/')) {
                return true;
            }
        }

        return false;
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
