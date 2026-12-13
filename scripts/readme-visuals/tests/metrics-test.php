<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/generate-readme-visuals.php';

function expectVisualTest(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function rejectVisualTest(Closure $operation, string $expected): void
{
    try {
        $operation();
    } catch (RuntimeException $exception) {
        expectVisualTest(str_contains($exception->getMessage(), $expected), $exception->getMessage());

        return;
    }

    throw new RuntimeException("Expected rejection: {$expected}");
}

$totals = readVisualJUnit(__DIR__.'/fixtures/junit-nested.xml');
expectVisualTest($totals === [
    'total' => 6,
    'assertions' => 13,
    'failures' => 1,
    'errors' => 1,
    'skipped' => 1,
    'incomplete' => null,
], 'Nested JUnit aggregations were double-counted or statuses were misclassified.');
rejectVisualTest(static fn () => readVisualJUnit(__DIR__.'/fixtures/missing.xml'), 'Invalid XML');
rejectVisualTest(static fn () => loadVisualXml('<!DOCTYPE testsuites SYSTEM "file:///test"><testsuites/>'), 'prohibited document type');
rejectVisualTest(static fn () => checkVisualTests([...$totals, 'assertions' => '13']), 'Invalid test total');
rejectVisualTest(static fn () => checkVisualTests([...$totals, 'total' => 1]), 'Inconsistent test totals');

$root = dirname(__DIR__, 3);
$metrics = checkReadmeMetrics(readVisualJson($root.'/assets/data/quality-metrics.json'));
$history = readVisualJson($root.'/assets/data/quality-history.json');
$record = [...$metrics, 'quality_gates' => array_fill_keys(array_reverse(array_keys(README_VISUAL_GATES)), 'passed')];
$record['source_commit'] = str_repeat('a', 40);
rejectVisualTest(static fn () => visualSample(array_intersect_key($record, array_flip(['source_commit', 'runtime', 'tests'])), str_repeat('b', 40)), 'different source commit');

$record['runtime'] = ['php' => '8.3.30', 'laravel' => '13.46.0', 'phpunit' => '12.5.48'];
$record['tests'] = ['total' => 6, 'assertions' => 13, 'failures' => 0, 'errors' => 0, 'skipped' => 0, 'incomplete' => 0];
$before = count($history['snapshots']);
$withRecord = updateVisualHistory($history, $record);
expectVisualTest(count($withRecord['snapshots']) === $before + 1, 'A verified sample should be added despite JSON gate order.');
expectVisualTest(updateVisualHistory($withRecord, $record) === $withRecord, 'A source commit should appear only once.');

[$gates, $compatibility] = readVisualJobResults([
    ['name' => 'Laravel 13 / Testbench 11 / PHP 8.3', 'conclusion' => 'failure', 'steps' => [
        ['name' => 'Run Tests', 'conclusion' => 'failure'],
    ]],
    ['name' => 'Laravel 12 / Testbench 10 / PHP 8.3', 'conclusion' => 'success', 'steps' => [
        ['name' => 'Run Tests', 'conclusion' => 'success'],
    ]],
    ['name' => 'Laravel 13 / Testbench 11 / PHP 8.4 / quality', 'conclusion' => 'failure', 'steps' => [
        ['name' => 'Validate Composer', 'conclusion' => 'success'],
        ['name' => 'Run Pint', 'conclusion' => 'failure'],
        ['name' => 'Run PHPStan', 'conclusion' => 'skipped'],
    ]],
]);
expectVisualTest($gates['phpunit'] === 'failed' && $gates['composer'] === 'passed' && $gates['pint'] === 'failed'
    && $gates['phpstan'] === 'unavailable', 'Missing, passing, and failed gate results must be distinct.');
expectVisualTest(array_column($compatibility, 'status') === ['passed', 'failed'], 'Compatibility outcomes must be job-specific.');
$failed = checkReadmeMetrics([...$record, 'runtime' => null, 'tests' => null, 'quality_gates' => $gates, 'compatibility' => $compatibility]);
expectVisualTest(updateVisualHistory($history, $failed) === $history, 'A failed verification must not extend verified history.');
rejectVisualTest(static fn () => checkReadmeMetrics([...$failed, 'tests' => $record['tests']]), 'Test counts require');

$metadata = readReadmeMetadata($root);
$metadata['capabilities']['groups'][0]['title'] = 'Banks & cards <example>';
$visuals = renderReadmeVisuals($metadata, $failed, array_values(readVisualHistory($history)));
expectVisualTest(count($visuals) === 14 && $visuals === renderReadmeVisuals($metadata, $failed, array_values(readVisualHistory($history))), 'Generation must be deterministic and include both themes.');
foreach ($visuals as $svg) {
    verifyReadmeSvg($svg);
}
expectVisualTest(str_contains($visuals['api-coverage.light.svg'], 'Banks &amp; cards &lt;example&gt;'), 'XML-sensitive labels must be escaped.');
expectVisualTest(str_contains($visuals['quality-dashboard.dark.svg'], 'Recorded check failed')
    && str_contains($visuals['quality-dashboard.dark.svg'], 'Structured test results unavailable for this run'), 'The dashboard must not reuse previous totals for a failed run.');

echo "Metrics and deterministic SVG checks passed.\n";
