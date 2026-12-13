<?php

declare(strict_types=1);

/**
 * @return array<string, string> SVG filenames and complete documents
 */
function renderReadmeVisuals(array $metadata, array $metrics, array $history): array
{
    $files = [];

    foreach (['light', 'dark'] as $theme) {
        $visuals = [
            'api-coverage' => readmeApiCoverage($theme, $metadata['capabilities']),
            'quality-dashboard' => readmeQualityDashboard($theme, $metrics, $history),
            'token-lifecycle' => readmeTokenLifecycle($theme),
            'sdk-boundary' => readmeSdkBoundary($theme),
            'support-matrix' => readmeSupportMatrix($theme, $metadata['compatibility'], $metrics),
            'money-moving-safety' => readmeMoneyMovingSafety($theme),
            'reason-codes' => readmeReasonCodes($theme, $metadata['reason_codes']),
        ];

        foreach ($visuals as $name => $svg) {
            $files[$name.'.'.$theme.'.svg'] = $svg;
        }
    }

    return $files;
}

function readmeApiCoverage(string $theme, array $capabilities): string
{
    $groups = $capabilities['groups'];
    $lineCount = max(array_map(static fn (array $group): int => count($group['items']), $groups));
    $rowHeight = 33 + 19 * $lineCount;
    $gridHeight = (int) ceil(count($groups) / 2) * $rowHeight;
    $svg = new ReadmeSvg($theme, $gridHeight + 20, 'API coverage', 'Supported capabilities grouped by service. The resource class total counts each class once, including classes exposed by more than one facade alias.');
    $icons = ['payments' => 'card', 'business' => 'briefcase', 'banking' => 'building', 'advanced' => 'layers'];

    foreach ($groups as $index => $group) {
        $x = 329 * ($index % 2);
        $y = intdiv($index, 2) * $rowHeight;
        $svg->icon($icons[$group['id']] ?? 'layers', $x + 1, $y + 6);
        $svg->label($x + 26, $y + 21, $group['title'], 19, 'ink', 650);

        foreach ($group['items'] as $line => $item) {
            $svg->label($x + 26, $y + 42 + $line * 19, $item, 17, 'muted');
        }
    }

    for ($y = $rowHeight - 2; $y < $gridHeight; $y += $rowHeight) {
        $svg->rule(0, $y, 640, $y);
    }
    $svg->label(0, $gridHeight + 12, $capabilities['resource_count'].' distinct resource classes', 16, 'muted');

    return $svg->document();
}

function readmeQualityDashboard(string $theme, array $metrics, array $history): string
{
    $tests = $metrics['tests'] ?? null;
    $gates = $metrics['quality_gates'] ?? [];
    $failed = in_array('failed', $gates, true);
    $historyWindow = array_slice($history, -8);
    $snapshotCount = count($historyWindow);
    $showTrend = $snapshotCount >= 2;
    $footerY = $showTrend ? 238 : 190;
    $labels = [
        'phpunit' => 'PHPUnit',
        'phpstan' => 'PHPStan',
        'pint' => 'Pint',
        'composer' => 'Composer',
        'public_api' => 'Public API audit',
        'release_audit' => 'Release audit',
    ];
    $description = 'Recorded source and runtime, automated tests, assertions, and six quality checks.';
    if ($showTrend) {
        $description .= ' Two independently scaled charts compare verified snapshots.';
    }
    $svg = new ReadmeSvg($theme, $footerY + 9, 'Engineering quality', $description);
    $reference = isset($metrics['source_commit'], $metrics['verified_at'])
        ? substr($metrics['source_commit'], 0, 10).' · '.$metrics['verified_at']
        : 'No verification recorded';
    $svg->label(2, 17, $reference, 16, 'muted', 500);
    $svg->label(638, 17, $failed ? 'Recorded check failed' : 'Last recorded verification', 16, $failed ? 'bad' : 'muted', 500, 'end');

    foreach (['total' => 'Automated tests', 'assertions' => 'Assertions'] as $key => $title) {
        $x = $key === 'total' ? 2 : 329;
        $svg->label($x, 54, isset($tests[$key]) ? number_format($tests[$key]) : '—', 32, 'ink', 700);
        $svg->label($x, 82, $title, 18, 'muted', 550);
    }

    $resultSummary = 'Structured test results unavailable for this run';
    if ($tests !== null) {
        $incomplete = $tests['incomplete'] ?? null;
        $completion = $incomplete === null
            ? 'Skipped or incomplete '.$tests['skipped']
            : 'Skipped '.$tests['skipped'].' · Incomplete '.$incomplete;
        $resultSummary = 'Failures '.$tests['failures'].' · Errors '.$tests['errors'].' · '.$completion;
    }
    $svg->label(2, 102, $resultSummary, 16, 'muted');
    $svg->rule(0, 113, 640, 113);

    foreach (array_keys($labels) as $index => $key) {
        $x = 217 * ($index % 3);
        $y = 134 + intdiv($index, 3) * 24;
        [$statusLabel, $color] = match ($gates[$key] ?? 'unavailable') {
            'passed' => ['Passed', 'good'],
            'failed' => ['Failed', 'bad'],
            default => ['Unavailable', 'muted'],
        };
        $svg->dot($x + 4, $y - 5, 3, $color);
        $svg->label($x + 14, $y, $labels[$key], 16, 'ink', 550);
        $svg->label($x + 202, $y, $statusLabel, 15, $color, 550, 'end');
    }
    $svg->rule(0, 170, 640, 170);

    $source = match ($metrics['source'] ?? null) {
        'github-actions' => 'GitHub Actions',
        'local' => 'Local run',
        default => '',
    };
    if ($showTrend) {
        $historicalTests = array_column($historyWindow, 'tests');
        $svg->historyChart(2, 191, 'Tests', array_column($historicalTests, 'total'));
        $svg->historyChart(329, 191, 'Assertions', array_column($historicalTests, 'assertions'));
        $source = $snapshotCount.' verified snapshots'.($source === '' ? '' : ' · '.$source);
    }
    $runtime = $metrics['runtime'] ?? null;
    $runtimeLabel = $runtime === null ? 'Runtime details unavailable' : 'PHP '.$runtime['php'].' · Laravel '.$runtime['laravel'].' · PHPUnit '.$runtime['phpunit'];
    $svg->label(2, $footerY, $runtimeLabel, 15, 'muted');
    $svg->label(638, $footerY, $source, 15, 'muted', 500, 'end');

    return $svg->document();
}

function readmeTokenLifecycle(string $theme): string
{
    $svg = new ReadmeSvg($theme, 108, 'Token lifecycle', 'The SDK resolves an access token from the configured store. Pre-request refresh and safe-method 401 recovery are opt-in. The application owns credential provisioning and scheduling.');
    $steps = [
        ['key', 'Resolve token', 'Config, cache or', 'custom store'],
        ['refresh', 'Refresh if due', 'Opt-in before dispatch', 'Uses recorded expiry'],
        ['send', 'Send request', 'Structured response', 'or API error'],
        ['refresh', 'Recover on 401', 'Opt-in for safe calls', 'At most one replay'],
    ];

    foreach ($steps as $index => [$icon, $title, $lineOne, $lineTwo]) {
        $x = 162 * $index;
        $svg->icon($icon, $x + 1, 4);
        $svg->label($x, 45, $title, 18, 'ink', 650);
        $svg->label($x, 66, $lineOne, 15, 'muted');
        $svg->label($x, 85, $lineTwo, 15, 'muted');

        if ($index < 3) {
            $svg->arrow($x + 140, 13);
        }
    }
    $svg->rule(0, 103, 640, 103);

    return $svg->document();
}

function readmeSdkBoundary(string $theme): string
{
    $svg = new ReadmeSvg($theme, 125, 'SDK and application responsibilities', 'The SDK handles Vandar API transport and integration helpers. The application owns authorization, payment workflows, persistence, the ledger, idempotency, and reconciliation.');
    $roles = [
        ['SDK responsibilities', [
            'API requests, responses and errors',
            'Token lifecycle, retries and redaction',
            'Testing fakes',
            'Reason codes and validation',
        ]],
        ['Application responsibilities', [
            'Authorization and business rules',
            'Payment state, ledger and records',
            'Matching and idempotency',
            'Reconciliation and workflows',
        ]],
    ];

    foreach ($roles as $index => [$title, $items]) {
        $x = 2 + 327 * $index;
        $svg->label($x, 22, $title, 19, 'ink', 650);

        foreach ($items as $line => $item) {
            $svg->label($x, 47 + $line * 21, $item, 17, 'muted');
        }
    }
    $svg->rule(310, 6, 310, 117);

    return $svg->document();
}

function readmeSupportMatrix(string $theme, array $compatibility, array $metrics): string
{
    $versionBlocks = array_chunk($compatibility['php_versions'], 4);
    $rows = $compatibility['rows'];
    $matrixHeight = 30 + 28 * count($rows);
    $footerY = count($versionBlocks) * ($matrixHeight + 8) + 20;
    $description = 'Composer constraints: PHP '.$compatibility['php_constraint'].', Laravel '.$compatibility['laravel_constraint'].', Testbench '.$compatibility['testbench_constraint'].'. The matrix distinguishes configured CI, recorded outcomes, and unsupported combinations.';
    $verified = [];
    foreach ($metrics['compatibility'] ?? [] as $result) {
        $version = implode('.', array_slice(explode('.', $result['php']), 0, 2));
        $verified[$result['laravel']][$version] = $result['status'];
    }

    $reference = '';
    if ($verified !== [] && isset($metrics['source_commit'], $metrics['verified_at'])) {
        $reference = 'Run '.substr($metrics['source_commit'], 0, 10);
        $description .= ' Recorded '.$metrics['source_commit'].' on '.$metrics['verified_at'].'.';
    }
    $svg = new ReadmeSvg($theme, $footerY + 9, 'Compatibility and CI', $description);

    foreach ($versionBlocks as $block => $phpVersions) {
        $top = $block * ($matrixHeight + 8);
        $svg->label(0, $top + 21, 'Laravel', 17, 'ink', 650);
        $svg->label(144, $top + 21, 'Testbench', 17, 'ink', 650, 'middle');
        $cellWidth = intdiv(430, count($phpVersions));

        foreach ($phpVersions as $column => $version) {
            $x = 208 + intdiv($cellWidth, 2) + $cellWidth * $column;
            $svg->label($x, $top + 21, 'PHP '.$version, 17, 'ink', 650, 'middle');
        }
        $svg->rule(0, $top + 28, 640, $top + 28);

        foreach ($rows as $rowIndex => $row) {
            $y = $top + 48 + 28 * $rowIndex;
            $svg->label(0, $y, (string) $row['laravel'], 18, 'ink', 600);
            $svg->label(144, $y, (string) $row['testbench'], 18, 'muted', 500, 'middle');

            foreach ($phpVersions as $column => $version) {
                $x = 208 + intdiv($cellWidth, 2) + $cellWidth * $column;
                $status = $row['cells'][$version];
                $evidence = $verified[$row['laravel']][$version] ?? null;
                if ($status !== 'unsupported' && in_array($evidence, ['passed', 'failed'], true)) {
                    $status = $evidence;
                }

                [$label, $color] = match ($status) {
                    'passed' => ['Pass', 'good'],
                    'failed' => ['Fail', 'bad'],
                    'configured' => ['CI', 'accent'],
                    'supported' => ['Support', 'muted'],
                    default => ['—', 'muted'],
                };
                $svg->label($x, $y, $label, 17, $color, 600, 'middle');
            }
            $svg->rule(0, $y + 8, 640, $y + 8);
        }
    }

    $svg->label(2, $footerY, 'Pass/Fail recorded · CI listed · Support by constraint · — unsupported', 16, 'muted');
    if ($reference !== '') {
        $svg->label(638, $footerY, $reference, 16, 'muted', 500, 'end');
    }

    return $svg->document();
}

function readmeMoneyMovingSafety(string $theme): string
{
    $svg = new ReadmeSvg($theme, 121, 'Money-moving safety', 'Selected financial calls have automatic replay disabled. SDK redaction, refresh locking, opt-in validation, and structured failures help applications handle requests. The application reconciles uncertain outcomes.');
    $features = [
        ['refresh', 'Retry controls', 'Protected calls skip replay'],
        ['eye', 'Redacted diagnostics', 'Known sensitive values masked'],
        ['lock', 'Refresh locking', 'With a lock-capable cache'],
        ['check', 'Reason validation', 'Opt-in before dispatch'],
        ['file', 'Structured failures', 'Responses and exceptions'],
        ['layers', 'App reconciliation', 'Resolve uncertain outcomes'],
    ];

    foreach ($features as $index => [$icon, $title, $detail]) {
        $x = 215 * ($index % 3);
        $y = 60 * intdiv($index, 3);
        $svg->icon($icon, $x + 1, $y + 6);
        $svg->label($x + 24, $y + 22, $title, 17, 'ink', 650);
        $svg->label($x, $y + 45, $detail, 15, 'muted');
    }
    $svg->rule(0, 55, 640, 55);
    $svg->rule(0, 115, 640, 115);

    return $svg->document();
}

function readmeReasonCodes(string $theme, array $catalog): string
{
    $helpers = $catalog['helpers'];
    $languages = implode(' and ', $catalog['languages']);
    $svg = new ReadmeSvg($theme, 95, 'Settlement reason codes', 'The bundled catalog uses separate backed PHP enums for current and historical settlement reasons. Strict validation accepts current codes, and historical lookups preserve legacy values and meanings.');
    $svg->label(0, 43, number_format($catalog['current']), 32, 'ink', 700);
    $svg->label(0, 68, 'Current codes', 18, 'muted', 550);
    $svg->label(157, 43, number_format($catalog['legacy']), 32, 'ink', 700);
    $svg->label(157, 68, 'Legacy codes', 18, 'muted', 550);
    $svg->rule(140, 9, 140, 84);
    $svg->rule(299, 9, 299, 84);

    $svg->label(319, 26, $languages.' labels', 17, 'ink', 600);
    $svg->label(319, 48, $catalog['typed_dto'] ? 'PHP enums · Typed settlement DTO' : 'PHP enums', 16, 'muted');

    $features = [];
    if (in_array('require', $helpers, true)) {
        $features[] = 'Current-code validation';
    }
    if (in_array('title', $helpers, true)) {
        $features[] = 'Historical lookup';
    }
    $svg->label(319, 70, implode(' · ', $features), 16, 'muted');

    return $svg->document();
}

final class ReadmeSvg
{
    private const WIDTH = 640;

    private const PALETTES = [
        'light' => [
            'border' => '#d1d9e0',
            'ink' => '#1f2328',
            'muted' => '#4b5561',
            'accent' => '#1767b4',
            'good' => '#1a6a3d',
            'bad' => '#a52235',
        ],
        'dark' => [
            'border' => '#3d444d',
            'ink' => '#e6edf3',
            'muted' => '#b1bac4',
            'accent' => '#79b8f5',
            'good' => '#79d49b',
            'bad' => '#ffadba',
        ],
    ];

    private const ICONS = [
        'card' => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm-2 5h20M6 15h4',
        'briefcase' => 'M4 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm5 0V4h6v3m-13 6h20m-10 0v2',
        'building' => 'm2 8 10-5 10 5H2Zm2 12h16M6 11v6m6-6v6m6-6v6',
        'layers' => 'm12 3 10 5-10 5-10-5 10-5ZM2 12l10 5 10-5M2 16l10 5 10-5',
        'key' => 'M8 16a5 5 0 1 1 4.7-6.7L21 6v3l-2 2h-3l-2 2h-1.3A5 5 0 0 1 8 16Zm-1-5h.02',
        'refresh' => 'M20 8A8 8 0 0 0 6 6L3 9m0-5v5h5m-4 7a8 8 0 0 0 14 2l3-3m0 5v-5h-5',
        'send' => 'm3 4 18 8-18 8 4-8-4-8Zm4 8h14',
        'eye' => 'M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12Zm7-3 6 6m5-12L4 21',
        'lock' => 'M7 10V7a5 5 0 0 1 10 0v3M5 10h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Zm7 5v2',
        'check' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-4 9 3 3 5-6',
        'file' => 'M5 3h10l4 4v14H5zM15 3v5h4M8 12h8m-8 4h6',
    ];

    private readonly array $palette;

    /** @var list<string> */
    private array $elements = [];

    public function __construct(
        string $theme,
        private readonly int $height,
        private readonly string $title,
        private readonly string $description,
    ) {
        $this->palette = self::PALETTES[$theme];
    }

    public function label(int $x, int $y, string $text, int $size, string $color = 'ink', int $weight = 400, string $anchor = 'start'): void
    {
        $this->elements[] = '<text x="'.$x.'" y="'.$y.'" fill="'.$this->palette[$color].'" font-size="'.$size.'" font-weight="'.$weight.'" text-anchor="'.$anchor.'">'.self::escape($text).'</text>';
    }

    public function rule(int $x1, int $y1, int $x2, int $y2): void
    {
        $this->elements[] = '<path d="M'.$x1.' '.$y1.' '.$x2.' '.$y2.'" fill="none" stroke="'.$this->palette['border'].'"/>';
    }

    public function dot(int $x, int $y, int $radius, string $color): void
    {
        $this->elements[] = '<circle cx="'.$x.'" cy="'.$y.'" r="'.$radius.'" fill="'.$this->palette[$color].'"/>';
    }

    public function icon(string $name, int $x, int $y): void
    {
        $this->elements[] = '<path transform="translate('.$x.' '.$y.') scale(.74)" d="'.self::ICONS[$name].'" fill="none" stroke="'.$this->palette['muted'].'" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    public function arrow(int $x, int $y): void
    {
        $this->elements[] = '<path d="M'.$x.' '.$y.'h12m-4-4 4 4-4 4" fill="none" stroke="'.$this->palette['accent'].'" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    /** @param list<int> $values Two or more verified counts */
    public function historyChart(int $x, int $y, string $label, array $values): void
    {
        $minimum = min($values);
        $maximum = max($values);
        $rangeLabel = $minimum === $maximum ? number_format($minimum) : number_format($minimum).'–'.number_format($maximum);
        $this->label($x, $y, $label, 16, 'ink', 600);
        $this->label($x, $y + 19, $rangeLabel, 15, 'muted');
        $this->rule($x + 158, $y + 18, $x + 306, $y + 18);

        $count = count($values);
        $points = [];
        foreach ($values as $index => $value) {
            $pointX = $x + 161 + (int) round(142 * $index / ($count - 1));
            $pointY = $y + ($minimum === $maximum ? 5 : 14 - (int) round(21 * ($value - $minimum) / ($maximum - $minimum)));
            $points[] = [$pointX, $pointY];
        }
        $coordinates = implode(' ', array_map(static fn (array $point): string => implode(',', $point), $points));
        $this->elements[] = '<polyline points="'.$coordinates.'" fill="none" stroke="'.$this->palette['accent'].'" stroke-width="1.7" stroke-linejoin="round"/>';

        foreach ($points as [$pointX, $pointY]) {
            $this->dot($pointX, $pointY, 2, 'accent');
        }
    }

    public function document(): string
    {
        return implode("\n", [
            '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::WIDTH.'" height="'.$this->height.'" viewBox="0 0 '.self::WIDTH.' '.$this->height.'" role="img" aria-labelledby="title description">',
            '  <title id="title">'.self::escape($this->title).'</title>',
            '  <desc id="description">'.self::escape($this->description).'</desc>',
            '  <g font-family="-apple-system, BlinkMacSystemFont, Segoe UI, system-ui, sans-serif">',
            ...array_map(static fn (string $element): string => '    '.$element, $this->elements),
            '  </g>',
            '</svg>',
            '',
        ]);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
