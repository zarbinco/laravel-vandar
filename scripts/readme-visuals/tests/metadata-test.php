<?php

declare(strict_types=1);

use Zarbinco\LaravelVandar\Enums\LegacyReasonCode;
use Zarbinco\LaravelVandar\Enums\ReasonCode;
use Zarbinco\LaravelVandar\Resources\IpgResource;

require dirname(__DIR__).'/metadata.php';

function expectVisualMetadata(bool $result, string $message): void
{
    if (! $result) {
        throw new RuntimeException($message);
    }
}

function expectVisualMetadataError(callable $read, string $message): void
{
    try {
        $read();
    } catch (RuntimeException $exception) {
        expectVisualMetadata(str_contains($exception->getMessage(), $message), $exception->getMessage());

        return;
    }

    throw new RuntimeException('Expected metadata error: '.$message);
}

$root = dirname(__DIR__, 3);
$metadata = readReadmeMetadata($root);
$reasonCodes = $metadata['reason_codes'];
expectVisualMetadata($reasonCodes['current'] === count(ReasonCode::cases()), 'Current count must follow the enum.');
expectVisualMetadata($reasonCodes['legacy'] === count(LegacyReasonCode::cases()), 'Legacy count must follow the enum.');
expectVisualMetadata(in_array('Persian', $reasonCodes['languages'], true), 'Persian labels are missing.');
expectVisualMetadata(in_array('English', $reasonCodes['languages'], true), 'English labels are missing.');
expectVisualMetadata(in_array('require', $reasonCodes['helpers'], true), 'The current-code helper is missing.');
expectVisualMetadata($reasonCodes['typed_dto'], 'The typed settlement parameter was missed.');

$matrix = $metadata['compatibility'];
foreach ($matrix['rows'] as $row) {
    expectVisualMetadata(array_keys($row['cells']) === $matrix['php_versions'], 'Each Laravel row needs the same PHP columns.');
}
expectVisualMetadata($matrix['rows'][1]['cells']['8.2'] === 'unsupported', 'Laravel 13 requires PHP 8.3.');

$workflow = <<<'YAML'
name: tests
jobs:
  another-job:
    strategy:
      matrix:
        include:
          - php: '7.3'
  compatibility:
    strategy:
      matrix:
        include:
          - laravel: 12
            testbench: 10
            php: '8.2'
          - php: "8.10" # Quoting preserves the PHP minor.
            laravel: 13
            testbench: 11
    steps: []
YAML;
$rows = readVisualWorkflowRows($workflow);
expectVisualMetadata(array_column($rows, 'php') === ['8.2', '8.10'], 'Read only the explicit compatibility job and preserve version values.');
expectVisualMetadataError(static fn () => readVisualWorkflowRows(str_replace("'8.2'", '8.2', $workflow)), 'Invalid php value');
expectVisualMetadataError(static fn () => readVisualWorkflowRows(str_replace('testbench: 10', 'php: "8.3"', $workflow)), 'Invalid php value');
expectVisualMetadataError(static fn () => visualCaretRanges('>=8.2 <9'), 'Unsupported Composer constraint');
expectVisualMetadata(visualCaretRanges('^8.2 || ^9.0.1') === [
    ['major' => 8, 'minimum' => '8.2'],
    ['major' => 9, 'minimum' => '9.0'],
], 'Both supported caret alternatives must be represented.');

$groups = [[
    'id' => 'payments',
    'title' => 'Payments & refunds',
    'items' => [
        ['label' => 'Send payments', 'references' => ['IpgResource::send']],
        ['label' => 'Verify payments', 'references' => ['IpgResource::verify']],
    ],
]];
$resources = ['IpgResource' => new ReflectionClass(IpgResource::class)];
$api = require $root.'/tests/Fixtures/public-api.php';
$references = ['IpgResource::send' => true, 'IpgResource::verify' => true];
$capabilities = validateVisualCapabilityGroups($groups, $resources, $api, $references);
expectVisualMetadata($capabilities['resource_count'] === 1, 'Multiple methods must not inflate the resource count.');

$groups[0]['items'][1]['references'] = ['OldIpgResource::verify'];
expectVisualMetadataError(static fn () => validateVisualCapabilityGroups($groups, $resources, $api, $references), 'OldIpgResource::verify');
$groups[0]['items'][1]['references'] = ['IpgResource::retiredVerify'];
expectVisualMetadataError(static fn () => validateVisualCapabilityGroups($groups, $resources, $api, $references), 'IpgResource::retiredVerify');

echo "README visual metadata checks passed.\n";
