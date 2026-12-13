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
    $cardHeight = 64 + 24 * $lineCount;
    $bottom = 100 + (int) ceil(count($groups) / 2) * ($cardHeight + 12);
    $svg = new ReadmeSvg($theme, $bottom + 44, 'API coverage', 'The capabilities are grouped by their distinct SDK resources. Facade aliases share a resource.');
    $svg->label(32, 81, 'Vandar capabilities exposed by the SDK', 19, 'muted');

    $icons = ['payments' => 'card', 'business' => 'briefcase', 'banking' => 'building', 'advanced' => 'layers'];

    foreach ($groups as $index => $group) {
        $x = 32 + 294 * ($index % 2);
        $y = 100 + intdiv($index, 2) * ($cardHeight + 12);
        $svg->card($x, $y, 282, $cardHeight);
        $svg->icon($icons[$group['id']] ?? 'layers', $x + 16, $y + 17);
        $svg->label($x + 49, $y + 36, $group['title'], 20, 'ink', 650);

        foreach ($group['items'] as $line => $item) {
            $svg->dot($x + 19, $y + 61 + $line * 24, 2, 'accent');
            $svg->label($x + 30, $y + 67 + $line * 24, $item, 19, 'muted');
        }
    }

    $svg->label(32, $bottom + 15, $capabilities['resource_count'].' distinct resource classes · aliases share a class', 17, 'muted');

    return $svg->document();
}

function readmeQualityDashboard(string $theme, array $metrics, array $history): string
{
    $tests = $metrics['tests'] ?? null;
    $gates = $metrics['quality_gates'] ?? [];
    $labels = [
        'phpunit' => 'PHPUnit',
        'phpstan' => 'PHPStan / Larastan',
        'pint' => 'Laravel Pint',
        'composer' => 'Composer validation',
        'public_api' => 'Public API audit',
        'release_audit' => 'Release audit',
    ];
    $svg = new ReadmeSvg($theme, 540, 'Engineering quality', 'The recorded verification shows a source commit, automated tests, assertions, six quality checks, and independently scaled charts of verified snapshots.');
    $reference = isset($metrics['source_commit'], $metrics['verified_at'])
        ? substr($metrics['source_commit'], 0, 10).' · '.$metrics['verified_at']
        : 'No verification recorded';
    $svg->label(32, 81, $reference, 19, 'muted', 500);
    $svg->label(608, 81, in_array('failed', $gates, true) ? 'Recorded check failed' : 'Last recorded verification', 17, in_array('failed', $gates, true) ? 'bad' : 'muted', 600, 'end');

    foreach (['total' => 'Automated tests', 'assertions' => 'Assertions'] as $key => $title) {
        $x = $key === 'total' ? 32 : 326;
        $svg->card($x, 99, 282, 85, 'tint');
        $svg->label($x + 18, 143, isset($tests[$key]) ? number_format($tests[$key]) : '—', 42, 'ink', 700);
        $svg->label($x + 18, 177, $title, 19, 'muted', 550);
    }

    $resultSummary = 'Structured test results unavailable for this run';
    if ($tests !== null) {
        $incomplete = $tests['incomplete'] ?? null;
        $completion = $incomplete === null
            ? 'Skipped or incomplete '.$tests['skipped']
            : 'Skipped '.$tests['skipped'].' · Incomplete '.$incomplete;
        $resultSummary = 'Failures '.$tests['failures'].' · Errors '.$tests['errors'].' · '.$completion;
    }
    $svg->label(32, 209, $resultSummary, 17, 'muted');
    $svg->label(32, 239, 'Quality gates', 22, 'ink', 650);

    foreach (array_keys($labels) as $index => $key) {
        $x = 32 + 294 * ($index % 2);
        $y = 251 + intdiv($index, 2) * 35;
        $status = $gates[$key] ?? 'unavailable';
        [$statusLabel, $color] = match ($status) {
            'passed' => ['Passed', 'good'],
            'failed' => ['Failed', 'bad'],
            default => ['Unavailable', 'muted'],
        };
        $svg->card($x, $y, 282, 30);
        $svg->label($x + 11, $y + 21, $labels[$key], 17, 'ink', 500);
        $svg->label($x + 271, $y + 21, $statusLabel, 16, $color, 650, 'end');
    }

    $historyWindow = array_slice($history, -8);
    $snapshotCount = count($historyWindow);
    $svg->label(32, 381, 'Verification history', 22, 'ink', 650);
    $svg->label(608, 381, $snapshotCount.' verified snapshot'.($snapshotCount === 1 ? '' : 's'), 17, 'muted', 500, 'end');
    $svg->historyChart(32, 394, 'Tests', array_column(array_column($historyWindow, 'tests'), 'total'));
    $svg->historyChart(326, 394, 'Assertions', array_column(array_column($historyWindow, 'tests'), 'assertions'));

    $runtime = $metrics['runtime'] ?? null;
    $runtimeLabel = $runtime === null ? 'Runtime details unavailable' : 'PHP '.$runtime['php'].' · Laravel '.$runtime['laravel'].' · PHPUnit '.$runtime['phpunit'];
    $svg->label(32, 517, $runtimeLabel, 17, 'muted');
    $svg->label(608, 517, ($metrics['source'] ?? null) === 'github-actions' ? 'GitHub Actions' : (($metrics['source'] ?? null) === 'local' ? 'Local run' : ''), 17, 'muted', 500, 'end');

    return $svg->document();
}

function readmeTokenLifecycle(string $theme): string
{
    $svg = new ReadmeSvg($theme, 385, 'Token lifecycle', 'Authentication resolves a stored token, can refresh before a request when configured, and supports an optional eligible replay after a 401. The application owns credential provisioning and scheduling.');
    $svg->label(32, 81, 'From an authenticated request to a structured response', 19, 'muted');

    $steps = [
        ['key', 'Resolve token', 'Config, cache or', 'custom store'],
        ['refresh', 'Optional refresh', 'Uses stored expiry', 'Off by default'],
        ['send', 'Send request', 'Structured', 'API response'],
    ];

    foreach ($steps as $index => [$icon, $title, $lineOne, $lineTwo]) {
        $x = 32 + $index * 200;
        $svg->card($x, 103, 176, 113, $index === 1 ? 'tint' : 'card');
        $svg->icon($icon, $x + 15, 114);
        $svg->label($x + 15, 159, $title, 20, 'ink', 650);
        $svg->label($x + 15, 182, $lineOne, 18, 'muted');
        $svg->label($x + 15, 203, $lineTwo, 18, 'muted');

        if ($index < 2) {
            $svg->arrow($x + 180, 160, 16);
        }
    }

    $svg->card(32, 229, 282, 91);
    $svg->label(47, 255, 'Refresh coordination', 20, 'ink', 650);
    $svg->label(47, 279, 'Shared lock when available', 18, 'muted');
    $svg->label(47, 301, 'Optional strict locking', 18, 'muted');
    $svg->card(326, 229, 282, 91);
    $svg->label(341, 255, 'Recovery after 401', 20, 'ink', 650);
    $svg->label(341, 279, 'Off by default, safe methods', 18, 'muted');
    $svg->label(341, 301, 'Up to one eligible replay', 18, 'muted');
    $svg->label(32, 346, 'Optional fail-fast for missing tokens. Apps schedule refresh.', 17, 'muted');
    $svg->label(32, 368, 'Refresh failures include sanitized reasons.', 17, 'muted');

    return $svg->document();
}

function readmeSdkBoundary(string $theme): string
{
    $svg = new ReadmeSvg($theme, 316, 'SDK and application', 'The SDK handles Vandar API transport and integration helpers. The application owns authorization, payment workflows, persistence, the ledger, idempotency, and reconciliation.');
    $svg->label(32, 81, 'Responsibilities in a payment integration', 19, 'muted');

    $roles = [
        ['briefcase', 'Laravel Vandar SDK', [
            'API requests and responses',
            'Token lifecycle controls',
            'Retries and redaction',
            'API errors and testing fakes',
            'Reason codes and validation',
        ]],
        ['layers', 'Your application', [
            'Authorization and rules',
            'Payment state and ledger',
            'Match and store payments',
            'Business-level idempotency',
            'Reconciliation and workflows',
        ]],
    ];

    foreach ($roles as $index => [$icon, $title, $items]) {
        $x = 32 + $index * 294;
        $svg->card($x, 102, 282, 184);
        $svg->icon($icon, $x + 15, 117);
        $svg->label($x + 48, 137, $title, 20, 'ink', 650);
        $svg->rule($x + 15, 149, $x + 267, 149);

        foreach ($items as $line => $item) {
            $svg->dot($x + 18, 167 + $line * 23, 2, 'accent');
            $svg->label($x + 26, 173 + $line * 23, $item, 18, 'muted');
        }
    }

    $svg->rule(320, 127, 320, 261);
    $svg->dot(320, 194, 2, 'accent');

    return $svg->document();
}

function readmeSupportMatrix(string $theme, array $compatibility, array $metrics): string
{
    $versionBlocks = array_chunk($compatibility['php_versions'], 4);
    $rows = $compatibility['rows'];
    $matrixHeight = 37 + 57 * count($rows);
    $footer = 110 + count($versionBlocks) * ($matrixHeight + 13);
    $svg = new ReadmeSvg($theme, $footer + 88, 'Compatibility and CI', 'Composer constraints define support. The matrix distinguishes configured CI combinations, successful or failed recorded checks, and unsupported combinations.');
    $svg->label(32, 81, 'PHP '.$compatibility['php_constraint'].' · Laravel '.$compatibility['laravel_constraint'].' · Testbench '.$compatibility['testbench_constraint'], 18, 'muted');

    $verified = [];

    foreach ($metrics['compatibility'] ?? [] as $result) {
        $verified[$result['laravel']][implode('.', array_slice(explode('.', $result['php']), 0, 2))] = $result['status'];
    }

    foreach ($versionBlocks as $block => $phpVersions) {
        $top = 103 + $block * ($matrixHeight + 13);
        $svg->card(32, $top, 576, $matrixHeight);
        $svg->label(49, $top + 25, 'Framework', 18, 'muted', 650);
        $cellWidth = intdiv(398, count($phpVersions));

        foreach ($phpVersions as $column => $version) {
            $x = 210 + (int) floor($cellWidth / 2) + $cellWidth * $column;
            $svg->label($x, $top + 25, 'PHP '.$version, 18, 'muted', 650, 'middle');
        }

        foreach ($rows as $rowIndex => $row) {
            $y = $top + 37 + 57 * $rowIndex;
            $svg->rule(33, $y, 607, $y);
            $svg->label(49, $y + 24, 'Laravel '.$row['laravel'], 21, 'ink', 630);
            $svg->label(49, $y + 45, 'Testbench '.$row['testbench'], 17, 'muted');

            foreach ($phpVersions as $column => $version) {
                $x = 210 + (int) floor($cellWidth / 2) + $cellWidth * $column;
                $status = $row['cells'][$version];
                $evidence = $verified[$row['laravel']][$version] ?? null;
                if ($status !== 'unsupported' && in_array($evidence, ['passed', 'failed'], true)) {
                    $status = $evidence;
                }

                [$label, $color, $fill] = match ($status) {
                    'passed' => ['Pass', 'good', 'positive'],
                    'failed' => ['Failed', 'bad', 'negative'],
                    'configured' => ['CI', 'accent', 'tint'],
                    'supported' => ['Support', 'muted', 'card'],
                    default => ['—', 'muted', 'card'],
                };
                $svg->card($x - 37, $y + 14, 74, 30, $fill);
                $svg->label($x, $y + 35, $label, 17, $color, 650, 'middle');
            }
        }
    }

    $svg->label(32, $footer + 5, 'CI configured · Support by constraint · — unsupported', 17, 'muted');
    $svg->label(32, $footer + 29, 'Pass / Failed reflects the recorded result for that combination.', 17, 'muted');
    if ($verified !== [] && isset($metrics['source_commit'], $metrics['verified_at'])) {
        $svg->label(32, $footer + 53, 'Recorded '.substr($metrics['source_commit'], 0, 10).' · '.$metrics['verified_at'], 17, 'muted');
    }

    return $svg->document();
}

function readmeMoneyMovingSafety(string $theme): string
{
    $svg = new ReadmeSvg($theme, 391, 'Money-moving safety', 'The SDK protects selected financial calls from automatic replay and provides redaction, token coordination, opt-in validation, and structured failures. The application reconciles uncertain outcomes.');
    $svg->label(32, 81, 'SDK safeguards and the application’s reconciliation role', 19, 'muted');

    $cards = [
        ['refresh', 'Retry controls', 'Protected calls have automatic', 'replay disabled.'],
        ['eye', 'Redacted diagnostics', 'Known sensitive values are', 'masked in SDK diagnostics.'],
        ['lock', 'Token coordination', 'Refresh locking can coordinate', 'workers through a shared cache.'],
        ['check', 'Explicit validation', 'Opt-in settlement reason checks', 'run before dispatch.'],
        ['file', 'Structured failures', 'Response and exception types', 'expose failure details.'],
        ['layers', 'App reconciliation', 'Resolve unknown outcomes', 'against your payment records.'],
    ];

    foreach ($cards as $index => [$icon, $title, $lineOne, $lineTwo]) {
        $x = 32 + 294 * ($index % 2);
        $y = 101 + intdiv($index, 2) * 89;
        $svg->card($x, $y, 282, 80);
        $svg->icon($icon, $x + 15, $y + 10);
        $svg->label($x + 48, $y + 31, $title, 20, 'ink', 650);
        $svg->label($x + 15, $y + 53, $lineOne, 17, 'muted');
        $svg->label($x + 15, $y + 72, $lineTwo, 17, 'muted');
    }

    return $svg->document();
}

function readmeReasonCodes(string $theme, array $catalog): string
{
    $helpers = $catalog['helpers'];
    $tools = [];
    foreach (['normalize' => 'Normalize input', 'rules' => 'Laravel rules', 'require' => 'Strict validation'] as $method => $label) {
        if (in_array($method, $helpers, true)) {
            $tools[] = $label;
        }
    }
    if ($catalog['typed_dto']) {
        $tools[] = 'Typed settlement DTO';
    }

    $panels = [
        [32, 'tint', $catalog['current'], 'Current codes', in_array('options', $helpers, true) ? 'For new settlement forms' : 'Native PHP backed enum'],
        [326, 'card', $catalog['legacy'], 'Legacy codes', in_array('title', $helpers, true) ? 'For receipts and reports' : 'Native PHP backed enum'],
    ];
    $height = 308 + (int) ceil(count($tools) / 2) * 24;
    $svg = new ReadmeSvg($theme, $height, 'Settlement reason codes', 'The bundled catalog uses separate backed enums for current and historical settlement reasons. Strict validation accepts current codes, and historical lookups preserve legacy values and meanings.');
    $svg->label(32, 81, 'A bundled catalog backed by two PHP enums', 19, 'muted');

    foreach ($panels as [$x, $fill, $count, $title, $description]) {
        $svg->card($x, 102, 282, 118, $fill);
        $svg->label($x + 17, 146, number_format($count), 42, 'ink', 700);
        $svg->label($x + 17, 184, $title, 23, 'ink', 650);
        $svg->label($x + 17, 208, $description, 18, 'muted');
    }

    $languageNames = implode(' and ', $catalog['languages']);
    $svg->label(32, 249, $languageNames.' labels', 20, 'ink', 650);

    foreach (array_chunk($tools, 2) as $index => $row) {
        $svg->label(32, 274 + $index * 24, implode(' · ', $row), 19, 'muted');
    }

    if (in_array('require', $helpers, true)) {
        $svg->label(32, $height - 36, 'Strict checks accept current codes only.', 17, 'muted');
    }
    $svg->label(32, $height - 13, 'Legacy codes keep their original values and meanings.', 17, 'muted');

    return $svg->document();
}

final class ReadmeSvg
{
    private const WIDTH = 640;

    private const PALETTES = [
        'light' => [
            'background' => '#f8fafc', 'card' => '#ffffff', 'border' => '#d4dee8',
            'ink' => '#16253b', 'muted' => '#47586d', 'accent' => '#27598b', 'tint' => '#eaf2fa',
            'good' => '#176145', 'positive' => '#e7f4ed', 'bad' => '#a52235', 'negative' => '#fcecf0',
        ],
        'dark' => [
            'background' => '#101826', 'card' => '#162233', 'border' => '#33455d',
            'ink' => '#eff5fc', 'muted' => '#b7c5d6', 'accent' => '#9ac6ef', 'tint' => '#1c3047',
            'good' => '#8de0b9', 'positive' => '#183c33', 'bad' => '#ffadba', 'negative' => '#422633',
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
        $this->card(1, 1, self::WIDTH - 2, $height - 2, 'background', 16);
        $this->elements[] = '<rect x="32" y="27" width="4" height="27" rx="2" fill="'.$this->palette['accent'].'"/>';
        $this->label(47, 53, $title, 34, 'ink', 700);
    }

    public function card(int $x, int $y, int $width, int $height, string $fill = 'card', int $radius = 8): void
    {
        $this->elements[] = '<rect x="'.$x.'" y="'.$y.'" width="'.$width.'" height="'.$height.'" rx="'.$radius.'" fill="'.$this->palette[$fill].'" stroke="'.$this->palette['border'].'"/>';
    }

    public function label(int $x, int $y, string $text, int $size = 19, string $color = 'ink', int $weight = 400, string $anchor = 'start'): void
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
        $this->elements[] = '<path transform="translate('.$x.' '.$y.')" d="'.self::ICONS[$name].'" fill="none" stroke="'.$this->palette['accent'].'" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    public function arrow(int $x, int $y, int $length): void
    {
        $end = $x + $length;
        $this->elements[] = '<path d="M'.$x.' '.$y.'H'.$end.'m-5-5 5 5-5 5" fill="none" stroke="'.$this->palette['accent'].'" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>';
    }

    /** @param list<int> $values */
    public function historyChart(int $x, int $y, string $label, array $values): void
    {
        $this->card($x, $y, 282, 94);
        $this->label($x + 14, $y + 25, $label, 18, 'ink', 650);

        if ($values === []) {
            $this->label($x + 14, $y + 65, 'No verified snapshots', 17, 'muted');

            return;
        }

        $minimum = min($values);
        $maximum = max($values);
        $rangeLabel = $minimum === $maximum ? number_format($minimum) : number_format($minimum).'–'.number_format($maximum);
        $this->label($x + 267, $y + 25, $rangeLabel, 17, 'muted', 500, 'end');
        $this->rule($x + 14, $y + 46, $x + 268, $y + 46);
        $this->rule($x + 14, $y + 76, $x + 268, $y + 76);
        $count = count($values);
        $points = [];

        foreach ($values as $index => $value) {
            $pointX = $x + 19 + ($count === 1 ? 122 : (int) round(244 * $index / ($count - 1)));
            $pointY = $y + ($minimum === $maximum ? 61 : 73 - (int) round(24 * ($value - $minimum) / ($maximum - $minimum)));
            $points[] = [$pointX, $pointY];
        }

        if ($count > 1) {
            $coordinates = implode(' ', array_map(static fn (array $point): string => implode(',', $point), $points));
            $this->elements[] = '<polyline points="'.$coordinates.'" fill="none" stroke="'.$this->palette['accent'].'" stroke-width="2" stroke-linejoin="round"/>';
        }

        foreach ($points as [$pointX, $pointY]) {
            $this->dot($pointX, $pointY, 3, 'accent');
        }
    }

    public function document(): string
    {
        return implode("\n", [
            '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::WIDTH.'" height="'.$this->height.'" viewBox="0 0 '.self::WIDTH.' '.$this->height.'" role="img" aria-labelledby="title description">',
            '  <title id="title">'.self::escape($this->title).'</title>',
            '  <desc id="description">'.self::escape($this->description).'</desc>',
            '  <g font-family="system-ui, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif">',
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
