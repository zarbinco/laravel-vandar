<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Zarbinco\LaravelVandar\Tests\TestCase;

final class DocumentationConsistencyTest extends TestCase
{
    /**
     * @var array<int, string>
     */
    private array $docFiles = [
        'usage.md',
        'backward-compatibility.md',
        'security.md',
        'testing.md',
        'endpoint-support.md',
        'laravel-payment-integration.md',
        'production-checklist.md',
        'release-checklist.md',
        'roadmap.md',
    ];

    public function test_english_root_readme_contains_professional_bilingual_landing_content(): void
    {
        $readme = $this->readProjectFile('README.md');

        foreach ([
            'English | [فارسی](README.fa.md)',
            '# Laravel Vandar SDK',
            'A structured, secure, and Laravel-native integration with Vandar APIs.',
            'Zarbin ITD Company',
            'https://zarbinco.com',
            'https://github.com/zarbinco/laravel-vandar',
            'composer require zarbinco/laravel-vandar',
            'README.fa.md',
            '## Core capabilities',
            '## Value proposition',
            '## Architecture',
            '## Project status',
            '## Developed and maintained by',
            '## Cooperation with Vandar',
            'Sensitive-data redaction for package logs and exception context.',
            'Offline fakes, Laravel HTTP testing fakes, and request assertions.',
            'Secure access-token and refresh-token management',
            'structured API exception handling',
        ] as $expected) {
            $this->assertStringContainsString($expected, $readme);
        }

        $this->assertUnsupportedPublicPositioningAbsent($readme);
    }

    public function test_persian_root_readme_contains_professional_bilingual_landing_content(): void
    {
        $readme = $this->readProjectFile('README.fa.md');

        foreach ([
            '[English](README.md) | فارسی',
            '# Laravel Vandar SDK',
            'یکپارچه‌سازی ساختاریافته، امن و سازگار با معماری Laravel برای APIهای وندار',
            'شرکت توسعه فناوری اطلاعات زربین',
            'https://zarbinco.com',
            'https://github.com/zarbinco/laravel-vandar',
            'composer require zarbinco/laravel-vandar',
            'README.md',
            '## قابلیت‌های اصلی',
            '## ارزش پیشنهادی',
            '## معماری',
            '## وضعیت پروژه',
            '## توسعه‌دهنده و نگهدارنده',
            '## چشم‌انداز همکاری با وندار',
            'مدیریت امن Access Token و Refresh Token',
            'redaction اطلاعات حساس',
            'fakeهای آفلاین',
            'exceptionهای API',
        ] as $expected) {
            $this->assertStringContainsString($expected, $readme);
        }

        $this->assertUnsupportedPublicPositioningAbsent($readme);
        $this->assertPersianUnsupportedApprovalClaimsAbsent($readme);
    }

    public function test_language_selectors_match_the_bilingual_documentation_structure(): void
    {
        $rootEnglish = $this->readProjectFile('README.md');
        $rootPersian = $this->readProjectFile('README.fa.md');
        $docsEnglish = $this->readProjectFile('docs/en/README.md');
        $docsPersian = $this->readProjectFile('docs/fa/README.md');

        $this->assertStringContainsString('English | [فارسی](README.fa.md)', $rootEnglish);
        $this->assertStringContainsString('[English](README.md) | فارسی', $rootPersian);
        $this->assertStringContainsString('[Repository README](../../README.md) | [فارسی](../fa/README.md)', $docsEnglish);
        $this->assertStringContainsString('[README فارسی مخزن](../../README.fa.md) | [English](../en/README.md)', $docsPersian);

        foreach ($this->docFiles as $file) {
            $this->assertStringContainsString($file, $docsEnglish);
            $this->assertStringContainsString($file, $docsPersian);
        }
    }

    public function test_bilingual_documentation_files_exist(): void
    {
        $this->assertFileExists($this->projectPath('README.fa.md'));
        $this->assertFileExists($this->projectPath('docs/en/README.md'));
        $this->assertFileExists($this->projectPath('docs/fa/README.md'));

        foreach ($this->docFiles as $file) {
            $this->assertFileExists($this->projectPath("docs/en/{$file}"));
            $this->assertFileExists($this->projectPath("docs/fa/{$file}"));
        }
    }

    public function test_backward_compatibility_request_data_examples_do_not_put_reserved_description_in_additional(): void
    {
        foreach ([
            'docs/en/backward-compatibility.md',
            'docs/fa/backward-compatibility.md',
        ] as $path) {
            $docs = $this->readProjectFile($path);

            $this->assertStringContainsString("description: 'Fake payment description'", $docs);
            $this->assertStringContainsString("additional: ['custom_field' => 'fake-custom-value']", $docs);
            $this->assertStringNotContainsString("additional: ['description' => 'Fake payment description']", $docs);
        }
    }

    public function test_legacy_documentation_links_remain_usable(): void
    {
        foreach ($this->docFiles as $file) {
            $legacy = $this->readProjectFile("docs/{$file}");

            $this->assertStringContainsString("en/{$file}", $legacy);
            $this->assertStringContainsString("fa/{$file}", $legacy);
            $this->assertStringContainsString('English Document', $legacy);
            $this->assertStringContainsString('Persian Document', $legacy);
        }
    }

    public function test_english_docs_keep_security_reliability_and_boundary_guidance(): void
    {
        $docs = implode("\n", [
            $this->readProjectFile('README.md'),
            $this->readProjectFile('docs/en/README.md'),
            $this->readProjectFile('docs/en/usage.md'),
            $this->readProjectFile('docs/en/security.md'),
            $this->readProjectFile('docs/en/production-checklist.md'),
            $this->readProjectFile('docs/en/laravel-payment-integration.md'),
        ]);

        foreach ([
            'A structured, secure, and Laravel-native integration with Vandar APIs.',
            'Sensitive-data redaction for package logs and exception context.',
            'Offline fakes, Laravel HTTP testing fakes, and request assertions.',
            'Secure access-token and refresh-token management',
            'structured API exception handling',
            'money-moving requests are not retried by default',
            'financial ledger',
            'reconciliation',
            'payment state',
            'business-level idempotency',
            'final paid-state decisions',
            'verifyCallback()',
            'redactedBody()',
            'VANDAR_AUTO_REFRESH=false',
            'VANDAR_FAIL_FAST_WITHOUT_TOKEN=false',
            'VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false',
            'VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true',
            'VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false',
            'VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path',
            'VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented',
        ] as $expected) {
            $this->assertStringContainsString($expected, $docs);
        }
    }

    public function test_persian_docs_keep_security_reliability_and_boundary_guidance(): void
    {
        $docs = implode("\n", [
            $this->readProjectFile('README.fa.md'),
            $this->readProjectFile('docs/fa/README.md'),
            $this->readProjectFile('docs/fa/usage.md'),
            $this->readProjectFile('docs/fa/security.md'),
            $this->readProjectFile('docs/fa/production-checklist.md'),
            $this->readProjectFile('docs/fa/laravel-payment-integration.md'),
        ]);

        foreach ([
            'یکپارچه‌سازی ساختاریافته، امن و سازگار با معماری Laravel برای APIهای وندار',
            'مدیریت امن Access Token و Refresh Token',
            'redaction اطلاعات حساس',
            'fakeهای آفلاین',
            'exceptionهای API',
            'retry خودکار نمی‌شوند',
            'جدول پرداخت',
            'ledger کیف پول',
            'reconciliation',
            'وضعیت پرداخت',
            'تصمیم نهایی paid-state',
            'idempotency در سطح کسب‌وکار',
            'verifyCallback()',
            'redactedBody()',
            'VANDAR_AUTO_REFRESH=false',
            'VANDAR_FAIL_FAST_WITHOUT_TOKEN=false',
            'VANDAR_PERSIST_CONFIG_FALLBACK_TO_CACHE=false',
            'VANDAR_WRAP_UNEXPECTED_EXCEPTIONS=true',
            'VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=false',
            'VANDAR_IBAN_DELETE_ENDPOINT_STYLE=path',
            'VANDAR_IBAN_DELETE_ENDPOINT_STYLE=documented',
        ] as $expected) {
            $this->assertStringContainsString($expected, $docs);
        }
    }

    public function test_endpoint_support_keeps_ravand_as_future_work_in_both_languages(): void
    {
        $english = $this->readProjectFile('docs/en/endpoint-support.md');
        $persian = $this->readProjectFile('docs/fa/endpoint-support.md');

        $this->assertStringContainsString('| Ravand | Ravand endpoint group | none | future module |', $english);
        $this->assertStringContainsString('Customer cards are supported.', $english);
        $this->assertStringContainsString('Subscription / Direct Debit endpoints are supported', $english);
        $this->assertStringContainsString('Ravand فعلا future module است', $persian);
        $this->assertStringContainsString('| Ravand | Ravand endpoint group | none | future module |', $persian);
        $this->assertStringNotContainsString('Official Ravand endpoint group', $english);
        $this->assertStringNotContainsString('Official Ravand endpoint group', $persian);
    }

    public function test_language_switches_are_clickable_markdown_links(): void
    {
        foreach ($this->docFiles as $file) {
            $english = $this->readProjectFile("docs/en/{$file}");
            $persian = $this->readProjectFile("docs/fa/{$file}");

            $this->assertStringContainsString("[English]({$file}) | [فارسی](../fa/{$file})", $english);
            $this->assertStringContainsString("[فارسی]({$file}) | [English](../en/{$file})", $persian);
            $this->assertStringNotContainsString("English: {$file}", $english);
            $this->assertStringNotContainsString("فارسی: {$file}", $persian);
        }
    }

    public function test_composer_metadata_matches_zarbin_branding_and_release_tooling(): void
    {
        $composer = $this->composerJson();

        $this->assertSame('zarbinco/laravel-vandar', $composer['name'] ?? null);
        $this->assertSame(
            'A structured Laravel SDK for integrating with Vandar APIs, developed and maintained by Zarbin ITD Company.',
            $composer['description'] ?? null,
        );
        $this->assertSame('https://zarbinco.com', $composer['homepage'] ?? null);
        $this->assertSame('https://github.com/zarbinco/laravel-vandar/issues', $composer['support']['issues'] ?? null);
        $this->assertSame('https://github.com/zarbinco/laravel-vandar#readme', $composer['support']['docs'] ?? null);
        $this->assertSame('https://github.com/zarbinco/laravel-vandar', $composer['support']['source'] ?? null);
        $this->assertSame('Zarbin ITD Company', $composer['authors'][0]['name'] ?? null);
        $this->assertSame('https://zarbinco.com', $composer['authors'][0]['homepage'] ?? null);
        $this->assertSame('php scripts/audit-release.php', $composer['scripts']['audit:release'] ?? null);
        $this->assertFileExists($this->projectPath('scripts/audit-release.php'));

        $metadata = json_encode($composer, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('unofficial', strtolower($metadata));
        $this->assertUnsupportedPublicPositioningAbsent($metadata);
    }

    public function test_documentation_declares_laravel_twelve_as_minimum_supported_framework(): void
    {
        $docs = implode("\n", [
            $this->readProjectFile('README.md'),
            $this->readProjectFile('README.fa.md'),
            $this->readProjectFile('docs/en/README.md'),
            $this->readProjectFile('docs/fa/README.md'),
            $this->readProjectFile('docs/en/backward-compatibility.md'),
            $this->readProjectFile('docs/fa/backward-compatibility.md'),
            $this->readProjectFile('UPGRADE.md'),
            $this->readProjectFile('CONTRIBUTING.md'),
        ]);

        foreach ([
            'Laravel 12 is now the minimum supported Laravel version',
            'Laravel 11 support was intentionally removed',
            'Laravel 12 or Laravel 13 is required',
            'Laravel 13 requires PHP 8.3 or newer',
            'Laravel 12 consumers can continue using PHP 8.2',
            'Testbench is a development dependency only',
            'Applications do not install Testbench as a runtime package',
            'Laravel 11 applications must remain on the last Laravel-11-compatible package release',
            'composer require zarbinco/laravel-vandar:^0.4',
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

        foreach ([
            '| 11 | 9 | 8.2–8.4 |',
            'The package declares support for Laravel 11',
            'پکیج از Laravel 11',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $docs);
        }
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

    private function assertUnsupportedPublicPositioningAbsent(string $text): void
    {
        $normalized = strtolower($text);

        foreach ([
            'unofficial laravel package',
            'unofficial vandar sdk',
            'this package is unofficial',
            'community unofficial package',
            'not affiliated with vandar',
            'official vandar sdk',
            'official laravel sdk of vandar',
            'approved by vandar',
            'certified by vandar',
            'maintained by vandar',
            'endorsed by vandar',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $normalized);
        }
    }

    private function assertPersianUnsupportedApprovalClaimsAbsent(string $text): void
    {
        foreach ([
            'SDK رسمی وندار',
            'پکیج رسمی وندار',
            'تأیید شده توسط وندار',
            'تایید شده توسط وندار',
            'مورد تأیید وندار',
            'مورد تایید وندار',
            'نگهداری‌شده توسط وندار',
            'نگهداری شده توسط وندار',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $text);
        }
    }

    private function readProjectFile(string $path): string
    {
        return (string) file_get_contents($this->projectPath($path));
    }

    private function projectPath(string $path): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
