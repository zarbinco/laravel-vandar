<?php

declare(strict_types=1);

const README_VISUALS_COMMIT = 'chore: update README visuals';

function visualPublicationPaths(): array
{
    $paths = ['assets/data/quality-metrics.json', 'assets/data/quality-history.json'];
    foreach (['api-coverage', 'quality-dashboard', 'token-lifecycle', 'sdk-boundary', 'support-matrix', 'money-moving-safety', 'reason-codes'] as $name) {
        foreach (['light', 'dark'] as $theme) {
            $paths[] = "assets/svg/{$name}.{$theme}.svg";
        }
    }

    return $paths;
}

function visualPublicationSha(string $sha): bool
{
    return preg_match('/^[a-f0-9]{40}$/D', $sha) === 1;
}

function visualPublicationProcess(string $root, array $command, ?string $input = null): string
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (! is_resource($process)) {
        throw new RuntimeException("Cannot start {$command[0]}.");
    }
    if ($input !== null) {
        fwrite($pipes[0], $input);
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException("{$command[0]} failed. ".trim((string) $error));
    }

    return $output;
}

function visualPublicationCommit(string $root, string $head): ?array
{
    $commit = visualPublicationProcess($root, ['git', 'show', '-s', '--format=%s%n%P%n%b', $head]);
    [$headline, $parent, $body] = explode("\n", $commit, 3);
    if ($headline !== README_VISUALS_COMMIT || ! visualPublicationSha($parent)
        || ! preg_match('/^README-Visuals-Source: ([a-f0-9]{40})\nREADME-Visuals-Run: ([1-9][0-9]*)\nREADME-Visuals-Attempt: ([1-9][0-9]*)$/D', trim($body), $marker)) {
        return null;
    }

    $run = filter_var($marker[2], FILTER_VALIDATE_INT);
    $attempt = filter_var($marker[3], FILTER_VALIDATE_INT);
    if ($run === false || $attempt === false) {
        return null;
    }

    $changed = visualPublicationProcess($root, ['git', 'diff', '--raw', '--no-renames', $parent, $head]);
    if ($changed === '') {
        return null;
    }
    foreach (explode("\n", rtrim($changed, "\n")) as $line) {
        if (! preg_match('/^:(?:000000|100644) 100644 [a-f0-9]+ [a-f0-9]+ [AM]\t(.+)$/D', $line, $file)
            || ! in_array($file[1], visualPublicationPaths(), true)) {
            return null;
        }
    }

    return ['source_commit' => $marker[1], 'run_id' => $run, 'attempt' => $attempt, 'parent' => $parent];
}

function visualPublicationHasCommit(string $root, string $sha): bool
{
    try {
        return trim(visualPublicationProcess($root, ['git', 'cat-file', '-t', $sha])) === 'commit';
    } catch (RuntimeException) {
        // The default branch may have advanced since the runner's checkout.
        return false;
    }
}

function visualPublicationSource(string $root, string $head): array
{
    if (! visualPublicationSha($head)) {
        throw new RuntimeException('Invalid default branch SHA.');
    }
    $fallback = ['source_commit' => $head, 'run_id' => 0, 'attempt' => 0];
    $published = visualPublicationCommit($root, $head);
    if ($published === null) {
        return $fallback;
    }

    $source = $published['source_commit'];
    $cursor = $published;
    while ($cursor['parent'] !== $source) {
        $previous = visualPublicationCommit($root, $cursor['parent']);
        if ($previous === null || $previous['source_commit'] !== $source
            || [$previous['run_id'], $previous['attempt']] >= [$cursor['run_id'], $cursor['attempt']]) {
            return $fallback;
        }
        $cursor = $previous;
    }

    unset($published['parent']);

    return $published;
}

function visualPublicationConfig(): array
{
    $repository = getenv('GITHUB_REPOSITORY');
    $branch = getenv('DEFAULT_BRANCH');
    if ($repository === false || ! preg_match('~^[\w.-]+/[\w.-]+$~D', $repository)
        || $branch === false || $branch === '' || preg_match('/[\x00-\x20]/', $branch)) {
        throw new RuntimeException('Invalid GitHub repository or default branch configuration.');
    }

    return [$repository, $branch];
}

function visualPublicationJson(callable $github, array $command, ?string $input = null): array
{
    $json = json_decode($github($command, $input), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($json)) {
        throw new RuntimeException('Unexpected GitHub response.');
    }

    return $json;
}

function visualPublicationHead(callable $github): ?string
{
    [$repository, $branch] = visualPublicationConfig();
    $info = visualPublicationJson($github, ['api', "repos/{$repository}"]);
    if (($info['default_branch'] ?? null) !== $branch) {
        return null;
    }
    $sha = visualPublicationJson($github, ['api', "repos/{$repository}/branches/".rawurlencode($branch)])['commit']['sha'] ?? null;
    if (! is_string($sha) || ! visualPublicationSha($sha)) {
        throw new RuntimeException('GitHub returned an invalid default branch SHA.');
    }

    return $sha;
}

function visualPublicationLatest(string $source, callable $github): array
{
    [$repository, $branch] = visualPublicationConfig();
    $response = visualPublicationJson($github, [
        'api', '--method', 'GET', "repos/{$repository}/actions/workflows/tests.yml/runs",
        '-f', 'event=push', '-f', "branch={$branch}", '-f', "head_sha={$source}", '-F', 'per_page=1',
    ]);
    $runs = $response['workflow_runs'] ?? null;
    if (! is_array($runs)) {
        throw new RuntimeException('GitHub did not return verification runs.');
    }
    $run = $runs[0] ?? null;
    if ($run === null) {
        return ['run_id' => 0, 'attempt' => 0, 'completed' => true, 'verified_at' => ''];
    }
    if (($run['head_sha'] ?? null) !== $source || ($run['head_branch'] ?? null) !== $branch
        || ($run['event'] ?? null) !== 'push' || ($run['head_repository']['full_name'] ?? null) !== $repository
        || ! is_int($run['id'] ?? null) || $run['id'] < 1
        || ! is_int($run['run_attempt'] ?? null) || $run['run_attempt'] < 1
        || ! is_string($run['updated_at'] ?? null)
        || ! preg_match('/^\d{4}-\d{2}-\d{2}T/', $run['updated_at'])) {
        throw new RuntimeException('GitHub returned a verification for an unexpected source or branch.');
    }

    return [
        'run_id' => $run['id'],
        'attempt' => $run['run_attempt'],
        'completed' => ($run['status'] ?? null) === 'completed',
        'verified_at' => substr($run['updated_at'], 0, 10),
    ];
}

function visualPublicationNewer(array $published, int $run, int $attempt): bool
{
    // A manual run without CI may generate an artifact for a code revision.
    return [$run, $attempt] > [$published['run_id'], $published['attempt']]
        || ($run === 0 && $attempt === 0 && ! $published['generated']);
}

function visualPublicationIdentity(string $root, string $head): array
{
    $published = visualPublicationSource($root, $head);
    $published['generated'] = $published['source_commit'] !== $head;

    return $published;
}

function confirmVisualPublication(string $root, string $base, string $source, int $run, int $attempt, callable $github): bool
{
    if (visualPublicationHead($github) !== $base) {
        return false;
    }
    $published = visualPublicationIdentity($root, $base);
    if ($published['source_commit'] !== $source || ! visualPublicationNewer($published, $run, $attempt)) {
        return false;
    }
    $latest = visualPublicationLatest($source, $github);

    return $latest['completed'] && $latest['run_id'] === $run && $latest['attempt'] === $attempt;
}

function visualPublicationBlob(string $root, string $base, string $path): ?string
{
    $entry = visualPublicationProcess($root, ['git', 'ls-tree', $base, '--', $path]);
    if ($entry === '') {
        return null;
    }
    if (! str_starts_with($entry, '100644 blob ')) {
        throw new RuntimeException("Expected a regular generated file at {$path}.");
    }

    return visualPublicationProcess($root, ['git', 'show', "{$base}:{$path}"]);
}

function visualPublicationPlan(string $root, string $head, string $directory): array
{
    if (! visualPublicationSha($head) || ! is_dir($directory) || is_link($directory)) {
        throw new RuntimeException('Invalid publication base or artifact directory.');
    }
    $directory = rtrim($directory, '/\\');
    $prefix = strlen($directory) + 1;
    $paths = visualPublicationPaths();
    $additions = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), $prefix));
        if ($file->isLink()) {
            throw new RuntimeException("Prohibited publication path {$path}.");
        }
        if ($file->isDir() && in_array($path, ['assets', 'assets/data', 'assets/svg'], true)) {
            continue;
        }
        if (! $file->isFile() || ! in_array($path, $paths, true)) {
            throw new RuntimeException("Prohibited publication path {$path}.");
        }
        $contents = file_get_contents($file->getPathname());
        if ($contents === false || $contents === '' || strlen($contents) > 1024 * 1024) {
            throw new RuntimeException("Invalid generated contents at {$path}.");
        }
        if ($contents !== visualPublicationBlob($root, $head, $path)) {
            $additions[$path] = ['path' => $path, 'contents' => base64_encode($contents)];
        }
    }
    ksort($additions);

    return array_values($additions);
}

function visualPublicationBundle(string $root, string $base, string $directory): int
{
    if (! visualPublicationSha($base) || file_exists($directory)) {
        throw new RuntimeException('Use a valid publication base and a fresh artifact directory.');
    }
    $count = 0;
    foreach (visualPublicationPaths() as $path) {
        $file = "{$root}/{$path}";
        $previous = visualPublicationBlob($root, $base, $path);
        if (! file_exists($file) && $previous === null) {
            continue;
        }
        if (! is_file($file) || is_link($file)) {
            throw new RuntimeException("Generated path {$path} is missing or is not a regular file.");
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException("Cannot read generated path {$path}.");
        }
        if ($contents === $previous) {
            continue;
        }
        $destination = "{$directory}/{$path}";
        $parent = dirname($destination);
        if ((! is_dir($parent) && ! mkdir($parent, 0777, true)) || file_put_contents($destination, $contents) !== strlen($contents)) {
            throw new RuntimeException("Cannot prepare artifact path {$path}.");
        }
        $count++;
    }

    return $count;
}

function publishReadmeVisuals(string $root, string $base, string $source, int $run, int $attempt, string $directory, callable $github): array
{
    if ($run < 1 || $attempt < 1) {
        return ['status' => 'stale', 'oid' => null];
    }
    $additions = visualPublicationPlan($root, $base, $directory);
    if ($additions === []) {
        return ['status' => 'no-changes', 'oid' => null];
    }
    if (! confirmVisualPublication($root, $base, $source, $run, $attempt, $github)) {
        return ['status' => 'stale', 'oid' => null];
    }

    [$repository, $branch] = visualPublicationConfig();
    $payload = json_encode([
        'query' => 'mutation ($input: CreateCommitOnBranchInput!) { createCommitOnBranch(input: $input) { commit { oid } } }',
        'variables' => ['input' => [
            'branch' => ['repositoryNameWithOwner' => $repository, 'branchName' => $branch],
            'expectedHeadOid' => $base,
            'message' => [
                'headline' => README_VISUALS_COMMIT,
                'body' => "README-Visuals-Source: {$source}\nREADME-Visuals-Run: {$run}\nREADME-Visuals-Attempt: {$attempt}",
            ],
            'fileChanges' => ['additions' => $additions],
        ]],
    ], JSON_THROW_ON_ERROR);

    try {
        $response = visualPublicationJson($github, ['api', 'graphql', '--input', '-'], $payload);
    } catch (RuntimeException|JsonException) {
        return ['status' => 'fallback', 'oid' => null];
    }
    $oid = $response['data']['createCommitOnBranch']['commit']['oid'] ?? null;
    if (! empty($response['errors']) || ! is_string($oid) || ! visualPublicationSha($oid)) {
        return ['status' => 'fallback', 'oid' => null];
    }

    return ['status' => 'published', 'oid' => $oid];
}

function visualPublicationResolve(string $root, string $expected, ?int $eventRun, ?int $eventAttempt, callable $github): ?array
{
    if (! visualPublicationSha($expected)) {
        throw new RuntimeException('Invalid workflow event SHA.');
    }
    $head = visualPublicationHead($github);
    if ($head === null || ! visualPublicationHasCommit($root, $head)) {
        return null;
    }

    $published = visualPublicationIdentity($root, $head);
    $source = $published['source_commit'];
    if ($eventRun !== null && $source !== $expected) {
        return null;
    }
    if ($eventRun === null && $head !== $expected && $source !== $expected) {
        $requested = visualPublicationIdentity($root, $expected);
        if ($requested['source_commit'] !== $source || [$requested['run_id'], $requested['attempt']] > [$published['run_id'], $published['attempt']]) {
            return null;
        }
    }

    $latest = visualPublicationLatest($source, $github);
    if (! $latest['completed'] || ($eventRun !== null && ($latest['run_id'] !== $eventRun || $latest['attempt'] !== $eventAttempt))
        || ! visualPublicationNewer($published, $latest['run_id'], $latest['attempt'])) {
        return null;
    }

    return ['base_head' => $head, 'sha' => $source, 'run_id' => $latest['run_id'], 'attempt' => $latest['attempt'], 'verified_at' => $latest['verified_at']];
}

function visualPublicationNumber(string $value): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if (! is_int($number)) {
        throw new RuntimeException('Invalid verification run ID or attempt.');
    }

    return $number;
}

function visualPublicationCli(array $argv): int
{
    $root = dirname(__DIR__, 2);
    $command = $argv[1] ?? '';
    $args = array_slice($argv, 2);
    $github = static fn (array $command, ?string $input = null): string => visualPublicationProcess($root, ['gh', ...$command], $input);
    if ($command === 'resolve' && in_array(count($args), [1, 3], true)) {
        $source = visualPublicationResolve($root, $args[0], isset($args[1]) ? visualPublicationNumber($args[1]) : null, isset($args[2]) ? visualPublicationNumber($args[2]) : null, $github);
        if ($source === null) {
            echo "::notice::There is no new completed verification for the current source.\n";

            return 0;
        }
        $output = getenv('GITHUB_OUTPUT');
        if ($output === false) {
            throw new RuntimeException('GITHUB_OUTPUT is required.');
        }
        foreach ($source as $key => $value) {
            if (file_put_contents($output, "{$key}={$value}\n", FILE_APPEND) === false) {
                throw new RuntimeException('Cannot write workflow outputs.');
            }
        }

        return 0;
    }
    if ($command === 'bundle' && count($args) === 2) {
        echo visualPublicationBundle($root, $args[0], $args[1])."\n";

        return 0;
    }
    if ($command === 'confirm' && count($args) === 4) {
        return confirmVisualPublication($root, $args[0], $args[1], visualPublicationNumber($args[2]), visualPublicationNumber($args[3]), $github) ? 0 : 3;
    }
    if ($command === 'publish' && count($args) === 5) {
        $result = publishReadmeVisuals($root, $args[0], $args[1], visualPublicationNumber($args[2]), visualPublicationNumber($args[3]), $args[4], $github);
        echo match ($result['status']) {
            'published' => "Published generated README visuals at {$result['oid']}.\n",
            'fallback' => "::warning::GitHub did not accept the automatic commit. The generated artifact remains available for review.\n",
            'stale' => "::notice::The branch or verification changed. The artifact was not applied.\n",
            'no-changes' => "The checked-in visuals already match.\n",
        };

        return 0;
    }

    throw new RuntimeException('Expected resolve, bundle, confirm or publish with its workflow parameters.');
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        exit(visualPublicationCli($argv));
    } catch (Throwable $exception) {
        fwrite(STDERR, 'README visual publication: '.$exception->getMessage()."\n");
        exit(1);
    }
}
