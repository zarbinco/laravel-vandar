<?php

declare(strict_types=1);
use Composer\InstalledVersions;

require __DIR__.'/readme-visuals/metrics.php';
require __DIR__.'/readme-visuals/metadata.php';
require __DIR__.'/readme-visuals/render.php';

/**
 * Validate everything before staging changed files. Roll back already
 * replaced files if a later replacement fails.
 */
function writeReadmeVisualFiles(array $files, bool $check): void
{
    $changes = [];
    foreach ($files as $path => $content) {
        $previous = is_file($path) ? file_get_contents($path) : null;
        if ($previous === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }
        if ($previous !== $content) {
            $changes[$path] = ['previous' => $previous, 'content' => $content];
        }
    }

    if ($check && $changes !== []) {
        throw new RuntimeException(count($changes).' generated files differ. Run php scripts/generate-readme-visuals.php.');
    }

    $staged = [];
    $installed = [];
    try {
        foreach ($changes as $path => $change) {
            $directory = dirname($path);
            if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                throw new RuntimeException("Cannot create {$directory}.");
            }
            $temporary = tempnam($directory, 'readme-');
            if ($temporary === false) {
                throw new RuntimeException("Cannot stage {$path}.");
            }
            $staged[$path] = $temporary;
            if (file_put_contents($temporary, $change['content']) !== strlen($change['content'])) {
                throw new RuntimeException("Cannot stage {$path}.");
            }
        }

        foreach ($staged as $path => $temporary) {
            if (! rename($temporary, $path)) {
                throw new RuntimeException("Cannot replace {$path}.");
            }
            $installed[] = $path;
        }
    } catch (Throwable $failure) {
        foreach (array_reverse($installed) as $path) {
            $previous = $changes[$path]['previous'];
            $restored = $previous === null ? unlink($path) : file_put_contents($path, $previous) === strlen($previous);
            if (! $restored) {
                fwrite(STDERR, "Could not restore {$path}.\n");
            }
        }
        throw $failure;
    } finally {
        foreach ($staged as $temporary) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
    echo $changes === [] ? "Generated files are up to date.\n" : 'Updated '.count($changes)." generated files.\n";
}

function verifyReadmeSvg(string $svg): void
{
    $document = loadVisualXml($svg);
    $root = $document->documentElement;
    if ($root === null || $root->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg'
        || ! preg_match('/^0 0 [1-9]\d* [1-9]\d*$/D', $root->getAttribute('viewBox'))
        || trim($root->getElementsByTagName('title')->item(0)?->textContent ?? '') === ''
        || trim($root->getElementsByTagName('desc')->item(0)?->textContent ?? '') === '') {
        throw new RuntimeException('Each SVG requires a viewBox, title and description.');
    }
    foreach ($document->getElementsByTagName('*') as $element) {
        if ($element->namespaceURI !== $root->namespaceURI
            || in_array($element->localName, ['script', 'foreignObject', 'image', 'style'], true)) {
            throw new RuntimeException('Prohibited SVG element.');
        }
        foreach ($element->attributes as $attribute) {
            if (str_starts_with(strtolower($attribute->localName), 'on')
                || ($attribute->localName === 'href' && ! str_starts_with($attribute->value, '#'))
                || preg_match('/url\(\s*[^#]/i', $attribute->value)) {
                throw new RuntimeException('Prohibited SVG attribute or resource.');
            }
        }
    }
}

function visualGit(string $root, string ...$arguments): string
{
    $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start Git.');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException('Git could not verify the source revision. '.trim((string) $error));
    }

    return trim($output);
}

function visualReleaseAtHead(string $root): ?string
{
    foreach (explode("\n", visualGit($root, 'tag', '--points-at', 'HEAD', '--sort=-version:refname')) as $tag) {
        $tag = trim($tag);
        if (preg_match('/^v?\d+\.\d+\.\d+(?:-[a-zA-Z0-9.]+)?$/D', $tag)) {
            return $tag;
        }
    }

    return null;
}

function verifyVisualCommit(string $root, array $metrics): array
{
    checkReadmeMetrics($metrics);
    visualGit($root, 'merge-base', '--is-ancestor', $metrics['source_commit'], 'HEAD');
    if ($metrics['release'] !== null && visualGit($root, 'rev-parse', 'refs/tags/'.$metrics['release'].'^{commit}') !== $metrics['source_commit']) {
        throw new RuntimeException('The release tag does not point to the verified commit.');
    }

    return $metrics;
}

function visualArguments(array $arguments): array
{
    $options = [];
    foreach ($arguments as $argument) {
        [$name, $value] = array_pad(explode('=', $argument, 2), 2, null);
        $flag = in_array($name, ['--check', '--help'], true);
        $input = in_array($name, ['--metrics', '--history-snapshot', '--capture-junit', '--sample', '--vendor', '--ci-jobs', '--workflow-run', '--verified-at'], true);
        if (isset($options[$name]) || ! (($flag && $value === null) || ($input && $value !== null && $value !== ''))) {
            throw new RuntimeException("Invalid argument: {$argument}");
        }
        $options[$name] = $value ?? true;
    }

    return $options;
}

function generateReadmeVisuals(string $root, array $options): void
{
    if (isset($options['--help'])) {
        echo <<<'HELP'
            php scripts/generate-readme-visuals.php [--check]
            php scripts/generate-readme-visuals.php --capture-junit=REPORT --sample=OUTPUT [--vendor=VENDOR_DIRECTORY]
            php scripts/generate-readme-visuals.php --metrics=VERIFIED_JSON
            php scripts/generate-readme-visuals.php --history-snapshot=VERIFIED_JSON
            php scripts/generate-readme-visuals.php --ci-jobs=JOBS_JSON --workflow-run=ID --verified-at=YYYY-MM-DD [--sample=REPORT_JSON]

            HELP;

        return;
    }
    if (isset($options['--capture-junit'])) {
        if (! isset($options['--sample']) || array_diff_key($options, array_flip(['--capture-junit', '--sample', '--vendor'])) !== []) {
            throw new RuntimeException('Report capture requires --sample and accepts only an optional --vendor directory.');
        }
        require ($options['--vendor'] ?? $root.'/vendor').'/autoload.php';
        $sample = [
            'source_commit' => visualGit($root, 'rev-parse', 'HEAD'),
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => ltrim((string) InstalledVersions::getPrettyVersion('laravel/framework'), 'v'),
                'phpunit' => ltrim((string) InstalledVersions::getPrettyVersion('phpunit/phpunit'), 'v'),
            ],
            'tests' => readVisualJUnit($options['--capture-junit']),
        ];
        visualSample($sample, $sample['source_commit']);
        writeReadmeVisualFiles([$options['--sample'] => visualJson($sample)], false);

        return;
    }

    $data = $root.'/assets/data';
    $latestPath = $data.'/quality-metrics.json';
    $historyPath = $data.'/quality-history.json';
    $history = is_file($historyPath) ? readVisualJson($historyPath) : ['schema_version' => 1, 'snapshots' => []];
    $metrics = is_file($latestPath) ? checkReadmeMetrics(readVisualJson($latestPath)) : [];
    $previous = $metrics;
    if (isset($options['--ci-jobs'])) {
        if (! isset($options['--workflow-run'], $options['--verified-at']) || array_diff_key($options, array_flip(['--ci-jobs', '--workflow-run', '--verified-at', '--sample'])) !== []) {
            throw new RuntimeException('CI import requires a workflow run ID and verification date.');
        }
        $commit = visualGit($root, 'rev-parse', 'HEAD');
        [$gates, $compatibility] = readVisualJobResults(readVisualJson($options['--ci-jobs']));
        $sample = $gates['phpunit'] === 'passed' && isset($options['--sample'])
            ? visualSample(readVisualJson($options['--sample']), $commit)
            : null;
        $metrics = checkReadmeMetrics([
            'schema_version' => 1,
            'source_commit' => $commit,
            'release' => visualReleaseAtHead($root),
            'verified_at' => $options['--verified-at'],
            'source' => 'github-actions',
            'workflow_run' => filter_var($options['--workflow-run'], FILTER_VALIDATE_INT),
            'runtime' => $sample['runtime'] ?? null,
            'tests' => $sample['tests'] ?? null,
            'quality_gates' => $gates,
            'compatibility' => $compatibility,
        ]);
    } elseif (array_diff_key($options, array_flip(['--check', '--metrics', '--history-snapshot'])) !== []) {
        throw new RuntimeException('Unexpected option. See --help.');
    } elseif (isset($options['--metrics'])) {
        $metrics = verifyVisualCommit($root, readVisualJson($options['--metrics']));
    }

    if ($previous !== [] && $metrics !== [] && ($metrics['verified_at'] < $previous['verified_at']
        || ($metrics['workflow_run'] !== null && $previous['workflow_run'] !== null && $metrics['workflow_run'] < $previous['workflow_run']))) {
        throw new RuntimeException('Older verification cannot replace the latest results. Import it as a history snapshot.');
    }
    if ($previous !== [] && $metrics !== [] && $previous['source_commit'] !== $metrics['source_commit']) {
        visualGit($root, 'merge-base', '--is-ancestor', $previous['source_commit'], $metrics['source_commit']);
    }
    if (isset($options['--history-snapshot'])) {
        $historical = verifyVisualCommit($root, readVisualJson($options['--history-snapshot']));
        if ($historical['tests'] === null || array_diff($historical['quality_gates'], ['passed']) !== []) {
            throw new RuntimeException('A historical snapshot requires test counts and all passing quality gates.');
        }
        $history = updateVisualHistory($history, $historical);
    }
    if ($metrics !== []) {
        $history = updateVisualHistory($history, $metrics);
    }

    $files = [$historyPath => visualJson($history)];
    if ($metrics !== []) {
        $files[$latestPath] = visualJson($metrics);
    }
    $expected = [];
    foreach (['api-coverage', 'quality-dashboard', 'token-lifecycle', 'sdk-boundary', 'support-matrix', 'money-moving-safety', 'reason-codes'] as $name) {
        foreach (['light', 'dark'] as $theme) {
            $expected[] = "{$name}.{$theme}.svg";
        }
    }
    $visuals = renderReadmeVisuals(readReadmeMetadata($root), $metrics, array_values(readVisualHistory($history)));
    checkVisualKeys($visuals, $expected, 'generated visualizations');
    foreach ($visuals as $name => $svg) {
        verifyReadmeSvg($svg);
        $files[$root.'/assets/svg/'.$name] = $svg;
    }

    writeReadmeVisualFiles($files, isset($options['--check']));
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        generateReadmeVisuals(dirname(__DIR__), visualArguments(array_slice($argv, 1)));
    } catch (Throwable $exception) {
        fwrite(STDERR, 'README visuals: '.$exception->getMessage()."\n");
        exit(1);
    }
}
