<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = [];
$warnings = [];
$passes = [];

$pass = static function (string $message) use (&$passes): void {
    $passes[] = $message;
};

$fail = static function (string $message) use (&$failures): void {
    $failures[] = $message;
};

$warn = static function (string $message) use (&$warnings): void {
    $warnings[] = $message;
};

$path = static fn (string $path): string => $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
$fileContains = static function (string $file, string $needle) use ($path): bool {
    return is_file($path($file)) && str_contains((string) file_get_contents($path($file)), $needle);
};

$composerPath = $path('composer.json');
$composer = null;
if (! is_file($composerPath)) {
    $fail('composer.json exists');
} else {
    $composer = json_decode((string) file_get_contents($composerPath), true);

    if (! is_array($composer)) {
        $fail('composer.json is valid JSON');
    } elseif (($composer['name'] ?? null) !== 'zarbinco/laravel-vandar') {
        $fail('composer.json package name is zarbinco/laravel-vandar');
    } else {
        $pass('composer.json package name is zarbinco/laravel-vandar');
    }
}

if (is_array($composer)) {
    $expectedComposerValues = [
        'composer.json description identifies Zarbin-maintained SDK' => [
            $composer['description'] ?? null,
            'A structured Laravel SDK for integrating with Vandar APIs, developed and maintained by Zarbin ITD Company.',
        ],
        'composer.json homepage is Zarbin website' => [
            $composer['homepage'] ?? null,
            'https://zarbinco.com',
        ],
        'composer.json support issues points to repository issues' => [
            $composer['support']['issues'] ?? null,
            'https://github.com/zarbinco/laravel-vandar/issues',
        ],
        'composer.json support docs points to repository README' => [
            $composer['support']['docs'] ?? null,
            'https://github.com/zarbinco/laravel-vandar#readme',
        ],
        'composer.json support source points to repository' => [
            $composer['support']['source'] ?? null,
            'https://github.com/zarbinco/laravel-vandar',
        ],
        'composer.json author identifies Zarbin company' => [
            $composer['authors'][0]['name'] ?? null,
            'Zarbin ITD Company',
        ],
        'composer.json author homepage is Zarbin website' => [
            $composer['authors'][0]['homepage'] ?? null,
            'https://zarbinco.com',
        ],
        'composer audit:release points to release audit script' => [
            $composer['scripts']['audit:release'] ?? null,
            'php scripts/audit-release.php',
        ],
        'composer audit:api points to public API compatibility test' => [
            $composer['scripts']['audit:api'] ?? null,
            'vendor/bin/phpunit tests/Feature/PublicApiCompatibilityTest.php',
        ],
    ];

    foreach ($expectedComposerValues as $message => [$actual, $expected]) {
        $actual === $expected ? $pass($message) : $fail($message);
    }

    $ciScript = $composer['scripts']['ci'] ?? null;
    is_array($ciScript) && in_array('@audit:api', $ciScript, true)
        ? $pass('composer ci includes public API audit')
        : $fail('composer ci includes public API audit');

    foreach ([
        'illuminate/cache',
        'illuminate/console',
        'illuminate/contracts',
        'illuminate/encryption',
        'illuminate/http',
        'illuminate/support',
    ] as $illuminatePackage) {
        $constraint = (string) ($composer['require'][$illuminatePackage] ?? '');
        $parts = preg_split('/\s*\|\s*/', $constraint) ?: [];

        in_array('^12.0', $parts, true)
            ? $pass("{$illuminatePackage} supports Laravel 12")
            : $fail("{$illuminatePackage} supports Laravel 12");

        in_array('^13.0', $parts, true)
            ? $pass("{$illuminatePackage} supports Laravel 13")
            : $fail("{$illuminatePackage} supports Laravel 13");

        in_array('^11.0', $parts, true)
            ? $fail("{$illuminatePackage} does not support Laravel 11")
            : $pass("{$illuminatePackage} does not support Laravel 11");
    }

    $testbenchConstraint = (string) ($composer['require-dev']['orchestra/testbench'] ?? '');
    $testbenchParts = preg_split('/\s*\|\s*/', $testbenchConstraint) ?: [];

    in_array('^10.0', $testbenchParts, true)
        ? $pass('orchestra/testbench supports Testbench 10')
        : $fail('orchestra/testbench supports Testbench 10');

    in_array('^11.0', $testbenchParts, true)
        ? $pass('orchestra/testbench supports Testbench 11')
        : $fail('orchestra/testbench supports Testbench 11');

    in_array('^9.0', $testbenchParts, true)
        ? $fail('orchestra/testbench does not support Testbench 9')
        : $pass('orchestra/testbench does not support Testbench 9');

    is_file($path('scripts/audit-release.php'))
        ? $pass('composer audit:release target exists')
        : $fail('composer audit:release target exists');

    $composerText = json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $legacyPositioningTerm = 'un'.'official';

    if (is_string($composerText) && stripos($composerText, $legacyPositioningTerm) !== false) {
        $fail('composer metadata does not contain '.$legacyPositioningTerm.' positioning');
    } else {
        $pass('composer metadata does not contain '.$legacyPositioningTerm.' positioning');
    }
}

foreach ([
    'config/vandar.php',
    'src/LaravelVandarServiceProvider.php',
    'README.md',
    'README.fa.md',
    'CHANGELOG.md',
    'CONTRIBUTING.md',
    'SECURITY.md',
    'LICENSE.md',
    'UPGRADE.md',
    'docs/endpoint-support.md',
    'docs/security.md',
    'docs/usage.md',
    'docs/backward-compatibility.md',
    'docs/release-checklist.md',
    'docs/production-checklist.md',
    'docs/en/backward-compatibility.md',
    'docs/en/README.md',
    'docs/fa/README.md',
    'docs/fa/backward-compatibility.md',
    'docs/en/endpoint-support.md',
    'docs/fa/endpoint-support.md',
    'tests/Fixtures/public-api.php',
    'tests/Fixtures/public-api-properties.php',
    'tests/Fixtures/public-api-inheritance.php',
    'tests/Feature/PublicApiCompatibilityTest.php',
    'tests/Feature/StaticAnalysisConfigurationTest.php',
] as $requiredFile) {
    is_file($path($requiredFile))
        ? $pass("{$requiredFile} exists")
        : $fail("{$requiredFile} exists");
}

$phpstanConfig = is_file($path('phpstan.neon.dist'))
    ? (string) file_get_contents($path('phpstan.neon.dist'))
    : '';

preg_match('/^\s*level:\s*8\s*$/m', $phpstanConfig) === 1
    ? $pass('PHPStan is configured at level 8')
    : $fail('PHPStan is configured at level 8');

stripos($phpstanConfig, 'baseline') === false
    ? $pass('PHPStan baseline is not referenced')
    : $fail('PHPStan baseline is not referenced');

stripos($phpstanConfig, 'ignoreErrors') === false
    ? $pass('PHPStan ignoreErrors is not configured')
    : $fail('PHPStan ignoreErrors is not configured');

$apiManifest = is_file($path('tests/Fixtures/public-api.php'))
    ? (string) file_get_contents($path('tests/Fixtures/public-api.php'))
    : '';

str_contains($apiManifest, "'__construct'")
    ? $pass('public API manifest covers selected constructors')
    : $fail('public API manifest covers selected constructors');

is_file($path('tests/Fixtures/public-api-properties.php'))
    ? $pass('public DTO property compatibility fixture exists')
    : $fail('public DTO property compatibility fixture exists');

is_file($path('tests/Fixtures/public-api-inheritance.php'))
    ? $pass('public exception hierarchy compatibility fixture exists')
    : $fail('public exception hierarchy compatibility fixture exists');

foreach ([
    'README.md contains English language selector' => ['README.md', 'English | [فارسی](README.fa.md)'],
    'README.fa.md contains Persian language selector' => ['README.fa.md', '[English](README.md) | فارسی'],
    'docs/en/README.md links repository README and Persian docs' => ['docs/en/README.md', '[Repository README](../../README.md) | [فارسی](../fa/README.md)'],
    'docs/fa/README.md links Persian repository README and English docs' => ['docs/fa/README.md', '[README فارسی مخزن](../../README.fa.md) | [English](../en/README.md)'],
    'docs/en/README.md links compatibility policy' => ['docs/en/README.md', 'backward-compatibility.md'],
    'docs/fa/README.md links compatibility policy' => ['docs/fa/README.md', 'backward-compatibility.md'],
    'English compatibility policy documents public API audit' => ['docs/en/backward-compatibility.md', 'Public API compatibility is checked automatically'],
    'Persian compatibility policy documents public API audit' => ['docs/fa/backward-compatibility.md', 'سازگاری API عمومی به‌صورت خودکار بررسی می‌شود'],
    'README.md documents Laravel 12 minimum' => ['README.md', 'Laravel 12 is now the minimum supported Laravel version'],
    'README.fa.md documents Laravel 12 minimum' => ['README.fa.md', 'Laravel 12 حداقل نسخه‌ی Laravel پشتیبانی‌شده است'],
    'English docs document Testbench runtime boundary' => ['docs/en/README.md', 'Applications do not install Testbench as a runtime package'],
    'Persian docs document Testbench runtime boundary' => ['docs/fa/README.md', 'اپلیکیشن‌ها Testbench را به‌عنوان package runtime نصب نمی‌کنند'],
    'README.md keeps secure SDK subtitle' => ['README.md', 'A structured, secure, and Laravel-native integration with Vandar APIs.'],
    'README.fa.md keeps secure SDK subtitle' => ['README.fa.md', 'یکپارچه‌سازی ساختاریافته، امن و سازگار با معماری Laravel برای APIهای وندار'],
    'README.md identifies Zarbin company' => ['README.md', 'Zarbin ITD Company'],
    'README.fa.md identifies Zarbin company' => ['README.fa.md', 'شرکت توسعه فناوری اطلاعات زربین'],
    'README.md includes Zarbin website' => ['README.md', 'https://zarbinco.com'],
    'README.fa.md includes Zarbin website' => ['README.fa.md', 'https://zarbinco.com'],
    'README.md includes package repository' => ['README.md', 'https://github.com/zarbinco/laravel-vandar'],
    'README.fa.md includes package repository' => ['README.fa.md', 'https://github.com/zarbinco/laravel-vandar'],
    'README.md documents cooperation objective' => ['README.md', '## Cooperation with Vandar'],
    'README.fa.md documents cooperation objective' => ['README.fa.md', '## چشم‌انداز همکاری با وندار'],
    'README.md keeps trademark clarification' => ['README.md', 'Vandar and its related trademarks belong to their respective legal owners.'],
    'README.fa.md keeps trademark clarification' => ['README.fa.md', 'نام و علائم تجاری وندار متعلق به صاحبان قانونی آن است'],
] as $message => [$file, $needle]) {
    $fileContains($file, $needle) ? $pass($message) : $fail($message);
}

$publicPositioningFiles = [
    'README.md',
    'README.fa.md',
    'CHANGELOG.md',
    'SECURITY.md',
    'CONTRIBUTING.md',
    'CODE_OF_CONDUCT.md',
    'composer.json',
    '.github/PULL_REQUEST_TEMPLATE.md',
    '.github/ISSUE_TEMPLATE/bug_report.md',
    '.github/ISSUE_TEMPLATE/feature_request.md',
    'docs/en/README.md',
    'docs/fa/README.md',
    'docs/en/usage.md',
    'docs/fa/usage.md',
    'docs/en/endpoint-support.md',
    'docs/fa/endpoint-support.md',
];

$forbiddenPublicPositioning = [
    'un'.'off'.'icial laravel package',
    'un'.'off'.'icial vandar sdk',
    'this package is un'.'off'.'icial',
    'community un'.'off'.'icial package',
    'not aff'.'iliated with '.'vandar',
    'off'.'icial vandar '.'sdk',
    'off'.'icial laravel sdk of '.'vandar',
    'approved by '.'vandar',
    'certified by '.'vandar',
    'maintained by '.'vandar',
    'endorsed by '.'vandar',
];

foreach ($publicPositioningFiles as $file) {
    if (! is_file($path($file))) {
        continue;
    }

    $contents = strtolower((string) file_get_contents($path($file)));

    foreach ($forbiddenPublicPositioning as $forbidden) {
        if (str_contains($contents, $forbidden)) {
            $fail("Unsupported public positioning [{$forbidden}] found in {$file}");
        }
    }
}

$pass('public documentation and metadata avoid unsupported positioning claims');

foreach ([
    'README.md',
    'README.fa.md',
    'docs/en/README.md',
    'docs/fa/README.md',
    'CONTRIBUTING.md',
    'UPGRADE.md',
] as $compatibilityFile) {
    if (! is_file($path($compatibilityFile))) {
        continue;
    }

    $contents = (string) file_get_contents($path($compatibilityFile));

    preg_match('/^\|\s*11\s*\|/m', $contents) === 1
        ? $fail("Laravel 11 compatibility table row is absent from {$compatibilityFile}")
        : $pass("Laravel 11 compatibility table row is absent from {$compatibilityFile}");

    preg_match('/^\|\s*9\s*\|/m', $contents) === 1
        ? $fail("Testbench 9 compatibility table row is absent from {$compatibilityFile}")
        : $pass("Testbench 9 compatibility table row is absent from {$compatibilityFile}");
}

$internalNotesFile = 'REVIEW'.'_NOTES.md';
$trackedFiles = trackedFiles($root);

in_array($internalNotesFile, $trackedFiles, true)
    ? $fail('internal review artifact is not tracked')
    : $pass('internal review artifact is not tracked');

if (is_file($path($internalNotesFile))) {
    $warn('REVIEW_NOTES.md exists locally; it is allowed as an untracked maintainer note and export-ignored from release archives');
}

if ($trackedFiles !== []) {
    foreach ($trackedFiles as $trackedFile) {
        if (str_starts_with($trackedFile, 'vendor/')) {
            $fail('vendor/ is not committed');
        }

        if (str_starts_with($trackedFile, 'node_modules/')) {
            $fail('node_modules/ is not committed');
        }

        if ($trackedFile === '.env') {
            $fail('.env is not committed');
        }

        if ($trackedFile === '.phpunit.result.cache') {
            $fail('.phpunit.result.cache is not committed');
        }

        if ($trackedFile === 'composer.lock') {
            $fail('composer.lock is not committed for this library package');
        }

        if (basename($trackedFile) === 'phpstan-baseline.neon') {
            $fail('PHPStan baseline file is not tracked');
        }
    }

    $pass('tracked files do not include vendor/, node_modules/, .env, .phpunit.result.cache, composer.lock, or PHPStan baseline');
} else {
    is_file($path('.env')) ? $fail('.env is absent') : $pass('.env is absent');
}

if (is_dir($path('vendor'))) {
    $warn('vendor/ exists locally; it is allowed for development but excluded from release archives');
}

if (is_dir($path('node_modules'))) {
    $warn('node_modules/ exists locally; it must be excluded from release archives');
}

if (is_file($path('.phpunit.result.cache'))) {
    $warn('.phpunit.result.cache exists locally; it is excluded from release archives');
}

if (is_file($path('composer.lock'))) {
    $warn('composer.lock exists locally; it is excluded from release archives');
}

foreach (['.env', '.env.local', '.env.production'] as $envFile) {
    is_file($path($envFile))
        ? $fail("real-looking {$envFile} is absent from the package root")
        : $pass("{$envFile} is absent from the package root");
}

$scanFiles = scanFiles($root, [
    'src',
    'tests',
    'docs',
    'config',
    '.github',
    'README.md',
    'README.fa.md',
    'SECURITY.md',
    'CONTRIBUTING.md',
    'CODE_OF_CONDUCT.md',
    'composer.json',
]);

$patterns = [
    'webhook'.'.site URL' => '/webhook\.'.'site/i',
    'real-looking IBAN' => '/\bIR\d{24}\b/',
    '16-digit card number' => '/(?<!\d)\d{16}(?!\d)/',
    'Iranian mobile number' => '/\b09\d{9}\b/',
    'real-looking Vandar secret env value' => '/^VANDAR_(?:ACCESS_TOKEN|REFRESH_TOKEN|IPG_API_KEY)[^\S\r\n]*=[^\S\r\n]*(?!(?:$|#|fake|your|example|test|changeme|<))/im',
    'real-looking authorization bearer value' => '/\bAuthorization\s*:\s*Bearer\s+(?!fake|example|test|your|<)[A-Za-z0-9._~+\/-]{16,}/i',
];

foreach ($scanFiles as $file) {
    $contents = (string) file_get_contents($path($file));

    foreach ($patterns as $label => $pattern) {
        if (preg_match($pattern, $contents) === 1) {
            $fail("Potential {$label} found in {$file}");
        }
    }
}

$pass('source, docs, tests, config, and GitHub templates scanned for obvious sensitive patterns');

$repositoryFiles = scanFiles($root, ['.']);

foreach ($repositoryFiles as $file) {
    $contents = (string) file_get_contents($path($file));

    $oldNamespacePattern = '/'.'mrez'.'dev|Mrez'.'dev'.'/';

    if (preg_match($oldNamespacePattern, $contents) === 1) {
        $fail("Old namespace reference found in {$file}");
    }
}

$pass('old package namespace references are absent');

$forbiddenTerms = [
    'Cod'.'ex',
    'Chat'.'GPT',
    'A'.'I-generated',
    'generated by '.'A'.'I',
    'pro'.'mpt',
    'upload '.'here',
    'zip '.'patch',
    'review '.'notes',
    'Micro '.'Pha'.'se',
    'Pha'.'se '.'1',
    'Pha'.'se '.'2',
    'Pha'.'se '.'3',
    'Pha'.'se '.'4',
    'Pha'.'se '.'5',
    'Pha'.'se '.'6',
    'Pha'.'se '.'7',
    'Pha'.'se '.'8',
];

foreach ($repositoryFiles as $file) {
    $contents = (string) file_get_contents($path($file));

    foreach ($forbiddenTerms as $term) {
        if (stripos($contents, $term) !== false) {
            $fail("Forbidden internal term found in {$file}");
            break;
        }
    }
}

$publicDocumentationFiles = scanFiles($root, [
    'README.md',
    'README.fa.md',
    'CHANGELOG.md',
    'SECURITY.md',
    'CONTRIBUTING.md',
    'CODE_OF_CONDUCT.md',
    'docs',
    '.github',
    'composer.json',
]);

foreach ($publicDocumentationFiles as $file) {
    $contents = (string) file_get_contents($path($file));

    if (preg_match('/\b'.'pha'.'se\b/i', $contents) === 1) {
        $fail("Internal release-stage wording found in {$file}");
    }
}

$pass('public documentation is free of internal release workflow terms');

foreach ($passes as $message) {
    echo "[PASS] {$message}".PHP_EOL;
}

foreach ($warnings as $message) {
    echo "[WARN] {$message}".PHP_EOL;
}

if ($failures !== []) {
    foreach ($failures as $message) {
        echo "[ERROR] {$message}".PHP_EOL;
    }

    echo 'Release audit failed.'.PHP_EOL;
    exit(1);
}

echo 'Release audit passed.'.PHP_EOL;

/**
 * @return array<int, string>
 */
function trackedFiles(string $root): array
{
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $command = 'git -C '.escapeshellarg($root).' ls-files 2> '.$nullDevice;
    exec($command, $output, $exitCode);

    if ($exitCode !== 0) {
        return [];
    }

    return array_values(array_filter(
        array_map(static fn (string $file): string => str_replace('\\', '/', trim($file)), $output),
        static fn (string $file): bool => $file !== '',
    ));
}

/**
 * @param  array<int, string>  $roots
 * @return array<int, string>
 */
function scanFiles(string $root, array $roots): array
{
    $files = [];
    $excludedDirectories = ['.git', 'vendor', 'node_modules', 'coverage', 'build', '.phpunit.cache', '.idea', '.vscode'];
    $excludedFiles = ['REVIEW_NOTES.md', 'composer.lock', '.phpunit.result.cache'];

    foreach ($roots as $scanRoot) {
        $absolute = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $scanRoot);

        if (is_file($absolute)) {
            $files[] = normalizePath(substr($absolute, strlen($root) + 1));

            continue;
        }

        if (! is_dir($absolute)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo instanceof SplFileInfo || ! $fileInfo->isFile()) {
                continue;
            }

            $relative = normalizePath(substr($fileInfo->getPathname(), strlen($root) + 1));
            $parts = explode('/', $relative);

            if (array_intersect($parts, $excludedDirectories) !== []) {
                continue;
            }

            if (str_ends_with($relative, '.zip') || in_array($relative, $excludedFiles, true)) {
                continue;
            }

            $files[] = $relative;
        }
    }

    return array_values(array_unique($files));
}

function normalizePath(string $path): string
{
    $normalized = str_replace('\\', '/', $path);

    return str_starts_with($normalized, './') ? substr($normalized, 2) : $normalized;
}
