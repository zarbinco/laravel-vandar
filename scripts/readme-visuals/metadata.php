<?php

declare(strict_types=1);

use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\LaravelVandar;
use Zarbinco\LaravelVandar\Support\ReasonCodes;

function readReadmeMetadata(string $root): array
{
    return [
        'capabilities' => readVisualCapabilities($root),
        'compatibility' => readVisualCompatibility($root),
        'reason_codes' => readVisualReasonCodes($root),
    ];
}

function visualMetadataText(string $path): string
{
    $contents = is_file($path) ? file_get_contents($path) : false;

    if ($contents === false) {
        throw new RuntimeException("Cannot read metadata file: {$path}");
    }

    return $contents;
}

function visualMetadataClass(string $path, string $class): ReflectionClass
{
    if (! class_exists($class, false)) {
        if (! is_file($path)) {
            throw new RuntimeException("Missing source for {$class}: {$path}");
        }

        require_once $path;
    }

    if (! class_exists($class, false)) {
        throw new RuntimeException("Expected {$class} in {$path}.");
    }

    return new ReflectionClass($class);
}

function readVisualCapabilities(string $root): array
{
    $groups = json_decode(visualMetadataText($root.'/assets/data/capabilities.json'), true, flags: JSON_THROW_ON_ERROR);
    $api = require $root.'/tests/Fixtures/public-api.php';
    $facade = visualMetadataText($root.'/src/Facades/Vandar.php');
    $endpoints = visualMetadataText($root.'/docs/en/endpoint-support.md');
    $sdk = visualMetadataClass($root.'/src/LaravelVandar.php', LaravelVandar::class);
    $namespace = 'Zarbinco\LaravelVandar\Resources\\';
    $resource = preg_quote('\\'.$namespace, '~');
    preg_match_all('~@method static '.$resource.'(\w+Resource) (\w+)\(~', $facade, $accessors, PREG_SET_ORDER);

    $resources = [];
    foreach ($accessors as [, $name, $accessor]) {
        $type = $sdk->hasMethod($accessor) ? $sdk->getMethod($accessor)->getReturnType() : null;
        if (! $type instanceof ReflectionNamedType || $type->getName() !== $namespace.$name
            || ! $sdk->getMethod($accessor)->isPublic() || ! isset($api[LaravelVandar::class][$accessor])) {
            throw new RuntimeException("Stale Vandar facade resource accessor: {$accessor}.");
        }

        $resources[$name] ??= visualMetadataClass($root.'/src/Resources/'.$name.'.php', $namespace.$name);
    }

    // Include resource accessors exposed through one of the facade resources.
    $nested = [];
    foreach ($resources as $class) {
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();
            if ($type instanceof ReflectionNamedType && str_starts_with($type->getName(), $namespace)
                && isset($api[$class->getName()][$method->getName()])) {
                $name = substr($type->getName(), strlen($namespace));
                $nested[$name] ??= visualMetadataClass($root.'/src/Resources/'.$name.'.php', $type->getName());
            }
        }
    }
    $resources += $nested;

    $supportedReferences = [];
    foreach (explode("\n", $endpoints) as $line) {
        if (str_starts_with($line, '|') && str_contains($line, '| supported |')) {
            preg_match_all('~[\x60](\w+Resource::\w+)\(\)[\x60]~', $line, $references);
            foreach ($references[1] as $reference) {
                $supportedReferences[$reference] = true;
            }
        }
    }

    return validateVisualCapabilityGroups($groups, $resources, $api, $supportedReferences);
}

function validateVisualCapabilityGroups(mixed $groups, array $resources, array $api, array $supportedReferences): array
{
    if (! is_array($groups) || ! array_is_list($groups) || $groups === []) {
        throw new RuntimeException('Capability groups must be a non-empty JSON list.');
    }

    $output = [];
    $displayedResources = [];
    foreach ($groups as $group) {
        $id = $group['id'] ?? null;
        $title = $group['title'] ?? null;
        $items = $group['items'] ?? null;
        if (! is_string($id) || ! preg_match('/^[a-z][a-z-]*$/D', $id) || isset($output[$id])
            || ! is_string($title) || trim($title) === '' || ! is_array($items) || ! array_is_list($items) || $items === []) {
            throw new RuntimeException('Each capability group requires a unique id, title, and item list.');
        }

        $labels = [];
        foreach ($items as $item) {
            $label = $item['label'] ?? null;
            $references = $item['references'] ?? null;
            if (! is_string($label) || trim($label) === '' || ! is_array($references)
                || ! array_is_list($references) || $references === []) {
                throw new RuntimeException("Each item in {$id} needs a label and resource references.");
            }

            foreach ($references as $reference) {
                if (! is_string($reference) || ! preg_match('/^(\w+Resource)::(\w+)$/D', $reference, $match)) {
                    throw new RuntimeException("Invalid capability reference in {$id}.");
                }

                [, $name, $method] = $match;
                $class = $resources[$name] ?? null;
                if ($class === null || ! $class->hasMethod($method) || ! $class->getMethod($method)->isPublic()
                    || ! isset($api[$class->getName()][$method], $supportedReferences[$reference])) {
                    throw new RuntimeException("Capability reference is no longer supported: {$reference}.");
                }

                $displayedResources[$name] = true;
            }

            $labels[] = $label;
        }

        $output[$id] = ['id' => $id, 'title' => $title, 'items' => $labels];
    }

    return ['groups' => array_values($output), 'resource_count' => count($displayedResources)];
}

// The manifest currently uses caret ranges. An unsupported syntax fails instead of implying support.
function visualCaretRanges(mixed $constraint): array
{
    if (! is_string($constraint)) {
        throw new RuntimeException('Missing Composer version constraint for the compatibility matrix.');
    }

    return array_map(static function (string $range): array {
        if (! preg_match('/^\^([1-9]\d*)\.(\d+)(?:\.(\d+))?$/D', trim($range), $match)) {
            throw new RuntimeException("Unsupported Composer constraint for the compatibility matrix: {$range}.");
        }

        return ['major' => (int) $match[1], 'minimum' => $match[1].'.'.$match[2]];
    }, preg_split('/\|\|?/', $constraint));
}

// Read the explicit include matrix and fail if its YAML structure changes.
function readVisualWorkflowRows(string $workflow): array
{
    $lines = preg_split('/\R/', $workflow);
    foreach (['jobs', 'compatibility', 'strategy', 'matrix', 'include'] as $level => $key) {
        $indent = $level * 2;
        $header = str_repeat(' ', $indent).$key.':';
        $headers = array_keys(array_filter($lines, static fn (string $line): bool => rtrim(explode(' #', $line, 2)[0]) === $header));
        if (count($headers) !== 1) {
            throw new RuntimeException('Expected the explicit jobs.compatibility.strategy.matrix.include block in tests.yml.');
        }

        $section = [];
        for ($index = $headers[0] + 1; $index < count($lines); $index++) {
            $line = $lines[$index];
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }

            if (strspn($line, ' ') <= $indent) {
                break;
            }

            $section[] = $line;
        }

        if ($key === 'matrix') {
            $matrixKeys = array_filter($section, static fn (string $line): bool => strspn($line, ' ') === 8);
            if (count($matrixKeys) !== 1) {
                throw new RuntimeException('The compatibility matrix must use only explicit include rows.');
            }
        }

        $lines = $section;
    }

    $rows = [];
    foreach ($lines as $line) {
        if (! preg_match('/^( {10}- | {12})(laravel|testbench|php):\s+([^#]+?)(?:\s+#.*)?$/D', $line, $match)) {
            throw new RuntimeException('Unsupported row in the compatibility workflow matrix.');
        }

        [, $prefix, $key, $value] = $match;
        if ($prefix === '          - ') {
            $rows[] = [];
        }

        $index = count($rows) - 1;
        $value = trim($value);
        $valid = $key === 'php'
            ? preg_match('/^([\x27"])([1-9]\d*\.\d+)\1$/D', $value, $quoted)
            : preg_match('/^[1-9]\d*$/D', $value);
        if ($index < 0 || ! $valid || isset($rows[$index][$key])) {
            throw new RuntimeException("Invalid {$key} value in the compatibility workflow matrix.");
        }

        $rows[$index][$key] = $key === 'php' ? $quoted[2] : (int) $value;
    }

    if ($rows === [] || array_filter($rows, static fn (array $row): bool => count($row) !== 3)) {
        throw new RuntimeException('Each compatibility job requires Laravel, Testbench, and a quoted PHP version.');
    }

    return $rows;
}

function readVisualCompatibility(string $root): array
{
    $composer = json_decode(visualMetadataText($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $phpConstraint = $composer['require']['php'] ?? null;
    $testbenchConstraint = $composer['require-dev']['orchestra/testbench'] ?? null;
    $phpRanges = visualCaretRanges($phpConstraint);
    $testbenchMajors = array_column(visualCaretRanges($testbenchConstraint), 'major');
    $illuminate = array_filter($composer['require'] ?? [], static fn (string $name): bool => str_starts_with($name, 'illuminate/'), ARRAY_FILTER_USE_KEY);
    $laravelConstraints = array_values(array_unique($illuminate));
    if (count($laravelConstraints) !== 1) {
        throw new RuntimeException('Expected one shared Composer constraint for the Illuminate components.');
    }

    $laravelConstraint = $laravelConstraints[0];
    $laravelMajors = array_unique(array_column(visualCaretRanges($laravelConstraint), 'major'));
    sort($laravelMajors);
    $configured = readVisualWorkflowRows(visualMetadataText($root.'/.github/workflows/tests.yml'));
    $compatibilityDocs = visualMetadataText($root.'/docs/en/README.md');
    preg_match_all('/^\|\s*(\d+)\s*\|\s*(\d+)\s*\|\s*(\d+\.\d+)[–-](\d+\.\d+)\s*\|[ \t]*$/mu', $compatibilityDocs, $matches, PREG_SET_ORDER);

    $phpVersions = [];
    $documented = [];
    foreach ($matches as [, $laravel, $testbench, $minimum, $maximum]) {
        if (isset($documented[$laravel]) || ! in_array((int) $testbench, $testbenchMajors, true)) {
            throw new RuntimeException("Stale framework compatibility documentation for Laravel {$laravel}.");
        }

        [$firstMajor, $firstMinor] = explode('.', $minimum);
        [$lastMajor, $lastMinor] = explode('.', $maximum);
        if ($firstMajor !== $lastMajor || (int) $firstMinor > (int) $lastMinor) {
            throw new RuntimeException("Expected a single ascending PHP major range for Laravel {$laravel}.");
        }

        $documented[$laravel] = ['minimum' => $minimum, 'testbench' => (int) $testbench];
        foreach (range((int) $firstMinor, (int) $lastMinor) as $minor) {
            $phpVersions[] = $firstMajor.'.'.$minor;
        }
    }

    ksort($documented);
    if (array_keys($documented) !== $laravelMajors) {
        throw new RuntimeException('The compatibility guide Laravel versions disagree with composer.json.');
    }

    $testCells = [];
    foreach ($configured as ['php' => $php, 'laravel' => $laravel, 'testbench' => $testbench]) {
        if (! isset($documented[$laravel]) || $testbench !== $documented[$laravel]['testbench']
            || isset($testCells[$laravel][$php])) {
            throw new RuntimeException("Invalid or duplicate compatibility job for Laravel {$laravel} and PHP {$php}.");
        }

        $testCells[$laravel][$php] = true;
        $phpVersions[] = $php;
    }

    $phpVersions = array_values(array_unique($phpVersions));
    usort($phpVersions, 'version_compare');
    $rows = [];
    foreach ($documented as $laravel => $version) {
        $cells = [];
        foreach ($phpVersions as $php) {
            $supported = version_compare($php, $version['minimum'], '>=') && array_filter($phpRanges,
                static fn (array $range): bool => (int) $php === $range['major'] && version_compare($php, $range['minimum'], '>='));
            if (! $supported && isset($testCells[$laravel][$php])) {
                throw new RuntimeException("CI includes an unsupported combination: Laravel {$laravel} and PHP {$php}.");
            }

            $cells[$php] = isset($testCells[$laravel][$php]) ? 'configured' : ($supported ? 'supported' : 'unsupported');
        }

        $rows[] = ['laravel' => $laravel, 'testbench' => $version['testbench'], 'cells' => $cells];
    }

    return [
        'php_constraint' => $phpConstraint,
        'laravel_constraint' => $laravelConstraint,
        'testbench_constraint' => $testbenchConstraint,
        'php_versions' => $phpVersions,
        'rows' => $rows,
    ];
}

function readVisualReasonCodes(string $root): array
{
    visualMetadataClass($root.'/src/Enums/ReasonCode.php', ReasonCode::class);
    visualMetadataClass($root.'/src/Enums/LegacyReasonCode.php', LegacyReasonCode::class);
    $catalog = visualMetadataClass($root.'/src/Support/ReasonCodes.php', ReasonCodes::class);
    require_once $root.'/src/Contracts/VandarRequestData.php';
    $dto = visualMetadataClass($root.'/src/DTO/SettlementCreateData.php', SettlementCreateData::class);

    $current = ReasonCode::cases();
    $legacy = LegacyReasonCode::cases();
    $names = ['fa' => 'Persian', 'en' => 'English'];
    $languages = [];
    foreach (glob($root.'/lang/*/reason_codes.php') ?: [] as $path) {
        $locale = basename(dirname($path));
        $labels = require $path;
        foreach ([...$current, ...$legacy] as $case) {
            $label = $labels[$case->name] ?? null;
            if (! is_string($label) || $label === '' || $case->title($locale) !== $label) {
                throw new RuntimeException("Missing or unavailable {$locale} label for reason code {$case->value}.");
            }
        }

        $languages[$locale] = $names[$locale] ?? $locale;
    }
    if ($languages === []) {
        throw new RuntimeException('No reason code translations found.');
    }

    $helpers = array_values(array_filter(['options', 'normalize', 'require', 'rules', 'title', 'isValid', 'isLegacy', 'isKnown'],
        static fn (string $method): bool => $catalog->hasMethod($method)
            && $catalog->getMethod($method)->isPublic() && $catalog->getMethod($method)->isStatic()));
    $typedDto = false;
    foreach ($dto->getConstructor()?->getParameters() ?? [] as $parameter) {
        if ($parameter->getName() === 'reasonCode' && $parameter->getType() instanceof ReflectionUnionType) {
            $types = array_map(static fn (ReflectionNamedType $type): string => $type->getName(), $parameter->getType()->getTypes());
            $typedDto = $parameter->isOptional() && in_array(ReasonCode::class, $types, true) && in_array('string', $types, true);
        }
    }

    return [
        'current' => count($current),
        'legacy' => count($legacy),
        'languages' => array_values($languages),
        'helpers' => $helpers,
        'typed_dto' => $typedDto,
    ];
}
