<?php

declare(strict_types=1);

const README_VISUAL_GATES = [
    'phpunit' => 'Run Tests',
    'phpstan' => 'Run PHPStan',
    'pint' => 'Run Pint',
    'composer' => 'Validate Composer',
    'public_api' => 'Run Public API Audit',
    'release_audit' => 'Run Release Audit',
];

const README_VISUAL_STATUS = ['passed', 'failed', 'unavailable'];

function readVisualJson(string $path): array
{
    $json = @file_get_contents($path);
    $value = $json === false ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    if (! is_array($value)) {
        throw new RuntimeException("Expected JSON in {$path}.");
    }

    return $value;
}

function visualJson(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
}

function checkVisualKeys(array $value, array $keys, string $label): void
{
    if (count($value) !== count($keys) || array_diff($keys, array_keys($value)) !== []) {
        throw new RuntimeException("Unexpected fields in {$label}.");
    }
}

function loadVisualXml(string $xml): DOMDocument
{
    $document = new DOMDocument;

    if ($xml === '' || ! @$document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
        throw new RuntimeException('Invalid XML or prohibited document type.');
    }

    return $document;
}

/**
 * PHPUnit puts aggregate totals on each top-level suite, not on the
 * enclosing testsuites element. Nested suites repeat their parents' totals.
 */
function readVisualJUnit(string $path): array
{
    $xml = @file_get_contents($path);
    $document = loadVisualXml($xml === false ? '' : $xml);
    $suites = (new DOMXPath($document))->query('/testsuite | /testsuites/testsuite');

    if ($suites === false || $suites->length === 0) {
        throw new RuntimeException('JUnit report contains no top-level suites.');
    }

    $counts = ['total' => 0, 'assertions' => 0, 'failures' => 0, 'errors' => 0, 'skipped' => 0];

    foreach ($suites as $suite) {
        foreach (array_keys($counts) as $key) {
            $attribute = $suite->getAttribute($key === 'total' ? 'tests' : $key);
            $count = filter_var($attribute, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($count === false || $count > PHP_INT_MAX - $counts[$key]) {
                throw new RuntimeException("Invalid JUnit total for {$key}.");
            }

            $counts[$key] += $count;
        }
    }

    // PHPUnit serializes both skipped and incomplete cases as <skipped/>.
    $counts['incomplete'] = $counts['skipped'] === 0 ? 0 : null;
    checkVisualTests($counts);

    return $counts;
}

function checkVisualTests(array $tests): void
{
    checkVisualKeys($tests, ['total', 'assertions', 'failures', 'errors', 'skipped', 'incomplete'], 'test totals');

    foreach ($tests as $key => $count) {
        if ($key === 'incomplete' && $count === null) {
            continue;
        }
        if (! is_int($count) || $count < 0) {
            throw new RuntimeException("Invalid test total for {$key}.");
        }
    }

    if ($tests['total'] === 0 || $tests['total'] < $tests['failures'] + $tests['errors'] + $tests['skipped']
        || ($tests['incomplete'] !== null && $tests['incomplete'] > $tests['skipped'])) {
        throw new RuntimeException('Inconsistent test totals.');
    }
}

function checkVisualRuntime(array $runtime): void
{
    checkVisualKeys($runtime, ['php', 'laravel', 'phpunit'], 'runtime');

    foreach ($runtime as $version) {
        if (! is_string($version) || ! preg_match('/^\d+\.\d+\.\d+(?:[-+.]\w+(?:\.\w+)*)?$/D', $version)) {
            throw new RuntimeException('Invalid runtime version.');
        }
    }

    if (! str_starts_with($runtime['php'], '8.3.') || ! str_starts_with($runtime['laravel'], '13.')) {
        throw new RuntimeException('The dashboard series uses PHP 8.3 and Laravel 13.');
    }
}

function visualSample(array $sample, string $commit): array
{
    checkVisualKeys($sample, ['source_commit', 'runtime', 'tests'], 'PHPUnit sample');
    if ($sample['source_commit'] !== $commit) {
        throw new RuntimeException('PHPUnit sample belongs to a different source commit.');
    }
    checkVisualRuntime($sample['runtime']);
    checkVisualTests($sample['tests']);
    if ($sample['tests']['failures'] !== 0 || $sample['tests']['errors'] !== 0) {
        throw new RuntimeException('Only a successful PHPUnit run can supply dashboard counts.');
    }

    return $sample;
}

function checkVisualProvenance(array $data): void
{
    if (! is_string($data['source_commit']) || ! preg_match('/^[a-f0-9]{40}$/D', $data['source_commit'])) {
        throw new RuntimeException('A full Git commit SHA is required.');
    }
    if ($data['release'] !== null && (! is_string($data['release']) || ! preg_match('/^v?\d+\.\d+\.\d+(?:-[a-zA-Z0-9.]+)?$/D', $data['release']))) {
        throw new RuntimeException('Invalid release tag.');
    }
    $date = is_string($data['verified_at']) ? DateTimeImmutable::createFromFormat('!Y-m-d', $data['verified_at']) : false;
    if ($date === false || $date->format('Y-m-d') !== $data['verified_at']) {
        throw new RuntimeException('Use a valid YYYY-MM-DD verification date.');
    }
    if (! in_array($data['source'], ['local', 'github-actions'], true)
        || ($data['source'] === 'local' && $data['workflow_run'] !== null)
        || ($data['source'] === 'github-actions' && (! is_int($data['workflow_run']) || $data['workflow_run'] <= 0))) {
        throw new RuntimeException('Invalid verification source or workflow run.');
    }
}

function checkReadmeMetrics(array $metrics): array
{
    checkVisualKeys($metrics, ['schema_version', 'source_commit', 'release', 'verified_at', 'source', 'workflow_run', 'runtime', 'tests', 'quality_gates', 'compatibility'], 'quality metrics');
    checkVisualProvenance($metrics);
    if ($metrics['schema_version'] !== 1 || ! is_array($metrics['quality_gates']) || ! is_array($metrics['compatibility']) || ! array_is_list($metrics['compatibility'])) {
        throw new RuntimeException('Invalid metrics schema or result lists.');
    }

    checkVisualKeys($metrics['quality_gates'], array_keys(README_VISUAL_GATES), 'quality gates');
    foreach ($metrics['quality_gates'] as $status) {
        if (! in_array($status, README_VISUAL_STATUS, true)) {
            throw new RuntimeException('Invalid quality gate status.');
        }
    }
    if (! ($metrics['tests'] === null && $metrics['runtime'] === null)) {
        if ($metrics['quality_gates']['phpunit'] !== 'passed') {
            throw new RuntimeException('Test counts require a passing PHPUnit gate.');
        }
        visualSample(array_intersect_key($metrics, array_flip(['source_commit', 'runtime', 'tests'])), $metrics['source_commit']);
    }

    $seen = [];
    foreach ($metrics['compatibility'] as $result) {
        checkVisualKeys($result, ['php', 'laravel', 'status'], 'compatibility result');
        if (! is_string($result['php']) || ! preg_match('/^\d+\.\d+$/D', $result['php'])
            || ! is_int($result['laravel']) || $result['laravel'] <= 0
            || ! in_array($result['status'], README_VISUAL_STATUS, true)) {
            throw new RuntimeException('Invalid compatibility result.');
        }
        $pair = "{$result['laravel']}/{$result['php']}";
        if (isset($seen[$pair])) {
            throw new RuntimeException("Repeated compatibility result for {$pair}.");
        }
        $seen[$pair] = true;
    }

    return $metrics;
}

function readVisualHistory(array $history): array
{
    checkVisualKeys($history, ['schema_version', 'snapshots'], 'quality history');
    if ($history['schema_version'] !== 1 || ! is_array($history['snapshots']) || ! array_is_list($history['snapshots'])) {
        throw new RuntimeException('Invalid history schema.');
    }

    $byCommit = [];
    foreach ($history['snapshots'] as $snapshot) {
        checkVisualKeys($snapshot, ['source_commit', 'release', 'verified_at', 'source', 'workflow_run', 'runtime', 'tests'], 'historical snapshot');
        checkVisualProvenance($snapshot);
        visualSample(array_intersect_key($snapshot, array_flip(['source_commit', 'runtime', 'tests'])), $snapshot['source_commit']);
        if (isset($byCommit[$snapshot['source_commit']])) {
            throw new RuntimeException('Duplicate source commit in quality history.');
        }
        $byCommit[$snapshot['source_commit']] = $snapshot;
    }

    return $byCommit;
}

function updateVisualHistory(array $history, array $metrics): array
{
    $byCommit = readVisualHistory($history);
    $commit = $metrics['source_commit'];
    if ($metrics['tests'] !== null && ! isset($byCommit[$commit]) && array_diff($metrics['quality_gates'], ['passed']) === []) {
        $byCommit[$commit] = array_diff_key($metrics, array_flip(['schema_version', 'quality_gates', 'compatibility']));
    }
    uasort($byCommit, static fn (array $a, array $b): int => [$a['verified_at'], $a['workflow_run'] ?? 0] <=> [$b['verified_at'], $b['workflow_run'] ?? 0]);

    return ['schema_version' => 1, 'snapshots' => array_values($byCommit)];
}

function visualConclusion(?string $conclusion): string
{
    return match ($conclusion) {
        'success' => 'passed',
        'failure', 'timed_out', 'action_required', 'startup_failure' => 'failed',
        default => 'unavailable',
    };
}

function readVisualJobResults(array $jobs): array
{
    $gates = array_fill_keys(array_keys(README_VISUAL_GATES), 'unavailable');
    $compatibility = [];
    foreach ($jobs as $job) {
        $name = $job['name'] ?? '';
        $isCompatibility = preg_match('/^Laravel (\d+) \/ Testbench \d+ \/ PHP (\d+\.\d+)$/D', $name, $match) === 1;
        if ($isCompatibility) {
            $compatibility[] = ['php' => $match[2], 'laravel' => (int) $match[1], 'status' => visualConclusion($job['conclusion'] ?? null)];
        }
        $isRepresentative = $isCompatibility && $match[1] === '13' && $match[2] === '8.3';
        $isQuality = str_ends_with($name, ' / quality');
        if (! $isRepresentative && ! $isQuality) {
            continue;
        }
        $steps = array_column($job['steps'] ?? [], 'conclusion', 'name');
        foreach (README_VISUAL_GATES as $key => $step) {
            if (($key === 'phpunit' && $isRepresentative) || ($key !== 'phpunit' && $isQuality)) {
                $gates[$key] = visualConclusion($steps[$step] ?? null);
            }
        }
    }
    usort($compatibility, static fn (array $a, array $b): int => [$a['laravel'], $a['php']] <=> [$b['laravel'], $b['php']]);

    return [$gates, $compatibility];
}
