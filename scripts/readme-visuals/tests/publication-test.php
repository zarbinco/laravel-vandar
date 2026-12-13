<?php

declare(strict_types=1);

require dirname(__DIR__).'/publication.php';

function assertPublication(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function fixtureGit(string $root, string ...$arguments): string
{
    $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start Git for the publication simulation.');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException('Fixture Git failed. '.trim((string) $error));
    }

    return trim($output);
}

function removePublicationFixture(string $directory): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $entry) {
        if ($entry->isDir() && ! $entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            if (PHP_OS_FAMILY === 'Windows' && ! $entry->isLink()) {
                chmod($entry->getPathname(), 0666);
            }
            unlink($entry->getPathname());
        }
    }
    rmdir($directory);
}

final class PublicationSimulation
{
    public int $attempt = 1;

    public int $mutations = 0;

    public bool $protected = false;

    public bool $advanceBeforeMutation = false;

    public bool $hasRun = true;

    public bool $runInProgress = false;

    public function __construct(
        private readonly string $root,
        private readonly string $source,
    ) {}

    public function __invoke(array $arguments, ?string $input = null): string
    {
        $command = implode(' ', $arguments);
        if ($arguments === ['api', 'repos/example/readme-visuals']) {
            return '{"default_branch":"main"}';
        }
        if (str_contains($command, '/branches/main')) {
            return json_encode(['commit' => ['sha' => fixtureGit($this->root, 'rev-parse', 'HEAD')]], JSON_THROW_ON_ERROR);
        }
        if (str_contains($command, '/actions/workflows/tests.yml/runs')) {
            if (! $this->hasRun) {
                return '{"workflow_runs":[]}';
            }

            return json_encode(['workflow_runs' => [[
                'id' => 135,
                'run_attempt' => $this->attempt,
                'status' => $this->runInProgress ? 'in_progress' : 'completed',
                'updated_at' => '2026-12-13T21:40:00Z',
                'head_sha' => $this->source,
                'head_branch' => 'main',
                'event' => 'push',
                'head_repository' => ['full_name' => 'example/readme-visuals'],
            ]]], JSON_THROW_ON_ERROR);
        }
        assertPublication($arguments === ['api', 'graphql', '--input', '-'] && $input !== null, 'Unexpected API call in simulation.');
        $this->mutations++;
        $payload = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
        $mutation = $payload['variables']['input'];
        assertPublication(str_contains($payload['query'], 'createCommitOnBranch'), 'Publication must use the compare-and-set commit mutation.');
        assertPublication($mutation['branch'] === ['repositoryNameWithOwner' => 'example/readme-visuals', 'branchName' => 'main'], 'Publication must pin the intended repository and branch.');
        if ($this->protected) {
            throw new RuntimeException('GH006: Protected branch update failed. Changes must be made through a pull request.');
        }
        if ($this->advanceBeforeMutation) {
            fixtureGit($this->root, 'commit', '-q', '--allow-empty', '-m', 'Concurrent code commit');
        }
        if ($mutation['expectedHeadOid'] !== fixtureGit($this->root, 'rev-parse', 'HEAD')) {
            throw new RuntimeException('Expected branch to point to a different commit.');
        }
        foreach ($mutation['fileChanges']['additions'] as $file) {
            assertPublication(in_array($file['path'], ['assets/svg/quality-dashboard.light.svg', 'assets/data/quality-metrics.json'], true), 'Unexpected file in write payload.');
            file_put_contents($this->root.'/'.$file['path'], base64_decode($file['contents'], true));
            fixtureGit($this->root, 'add', '--', $file['path']);
        }
        fixtureGit($this->root, 'commit', '-q', '-m', $mutation['message']['headline'], '-m', $mutation['message']['body']);

        return json_encode([
            'data' => ['createCommitOnBranch' => ['commit' => ['oid' => fixtureGit($this->root, 'rev-parse', 'HEAD')]]],
        ], JSON_THROW_ON_ERROR);
    }
}

$temporaryRoot = realpath(sys_get_temp_dir());
assertPublication($temporaryRoot !== false, 'A temporary directory is required.');
$fixture = $temporaryRoot.DIRECTORY_SEPARATOR.'vandar-readme-publication-'.bin2hex(random_bytes(6));
$root = $fixture.'/repo';
$candidate = $fixture.'/artifact';
mkdir($root.'/assets/svg', 0777, true);
mkdir($root.'/assets/data', 0777, true);
mkdir($candidate.'/assets/svg', 0777, true);
mkdir($candidate.'/assets/data', 0777, true);
mkdir($fixture.'/hooks');
$confirmed = realpath($fixture);
assertPublication($confirmed !== false && dirname($confirmed) === $temporaryRoot, 'Unexpected fixture path.');
$previousRepository = getenv('GITHUB_REPOSITORY');
$previousBranch = getenv('DEFAULT_BRANCH');
putenv('GITHUB_REPOSITORY=example/readme-visuals');
putenv('DEFAULT_BRANCH=main');

try {
    fixtureGit($root, 'init', '-q', '-b', 'main');
    foreach ([
        'user.name' => 'Publication fixture',
        'user.email' => 'fixture@example.invalid',
        'core.hooksPath' => $fixture.'/hooks',
        'core.autocrlf' => 'false',
        'commit.gpgsign' => 'false',
    ] as $key => $value) {
        fixtureGit($root, 'config', '--local', $key, $value);
    }
    $dashboard = '/assets/svg/quality-dashboard.light.svg';
    $metrics = '/assets/data/quality-metrics.json';
    file_put_contents($root.$dashboard, "<svg>initial dashboard</svg>\n");
    file_put_contents($root.$metrics, "{}\n");
    fixtureGit($root, 'add', '--', 'assets');
    fixtureGit($root, 'commit', '-q', '-m', 'Verified package source');
    $source = fixtureGit($root, 'rev-parse', 'HEAD');
    $api = new PublicationSimulation($root, $source);

    copy($root.$dashboard, $candidate.$dashboard);
    $noChange = publishReadmeVisuals($root, $source, $source, 135, 1, $candidate, $api);
    assertPublication($noChange['status'] === 'no-changes' && $api->mutations === 0, 'Identical files must produce no commit.');

    file_put_contents($candidate.$dashboard, "<svg>verified dashboard</svg>\n");
    $api->hasRun = false;
    $manual = visualPublicationResolve($root, $source, null, null, $api);
    assertPublication($manual !== null && $manual['run_id'] === 0, 'Manual regeneration without CI must still be able to prepare an artifact.');
    $unverified = publishReadmeVisuals($root, $source, $source, 0, 0, $candidate, $api);
    assertPublication($unverified['status'] !== 'published' && $api->mutations === 0, 'Manual regeneration without completed CI must not publish.');
    $api->hasRun = true;
    $api->runInProgress = true;
    assertPublication(visualPublicationResolve($root, $source, 135, 1, $api) === null, 'An active CI run must not be used for publication.');
    $api->runInProgress = false;
    assertPublication(visualPublicationResolve($root, $source, 135, 2, $api) === null, 'A mismatched event attempt must be ignored.');
    $first = publishReadmeVisuals($root, $source, $source, 135, 1, $candidate, $api);
    assertPublication($first['status'] === 'published' && $api->mutations === 1, 'A current matching attempt should publish.');
    assertPublication(fixtureGit($root, 'rev-parse', 'HEAD^') === $source, 'The publication must append without rewriting history.');
    $firstHead = fixtureGit($root, 'rev-parse', 'HEAD');
    $provenance = visualPublicationSource($root, $firstHead);
    assertPublication($provenance === ['source_commit' => $source, 'run_id' => 135, 'attempt' => 1], 'A generated-only commit must preserve verified source ancestry.');

    file_put_contents($candidate.$dashboard, "<svg>replay with a different payload</svg>\n");
    $repeated = publishReadmeVisuals($root, $firstHead, $source, 135, 1, $candidate, $api);
    assertPublication(in_array($repeated['status'], ['stale', 'no-changes'], true) && $api->mutations === 1, 'Replaying the published attempt must not mutate the branch.');
    $api->attempt = 2;
    $outdated = publishReadmeVisuals($root, $firstHead, $source, 135, 1, $candidate, $api);
    assertPublication($outdated['status'] === 'stale' && $api->mutations === 1, 'An older attempt must be rejected before the write.');

    file_put_contents($candidate.$dashboard, "<svg>Recorded check failed</svg>\n");
    file_put_contents($candidate.$metrics, '{"tests":null,"quality_gates":{"phpunit":"failed"}}'."\n");
    $second = publishReadmeVisuals($root, $firstHead, $source, 135, 2, $candidate, $api);
    assertPublication($second['status'] === 'published' && $api->mutations === 2, 'A newer failed attempt must be publishable after a visual-only commit.');
    assertPublication(str_contains(file_get_contents($root.$metrics), '"tests":null'), 'Failed results must reach the branch without substituting historical totals.');
    $secondHead = fixtureGit($root, 'rev-parse', 'HEAD');

    $api->attempt = 3;
    $api->protected = true;
    file_put_contents($candidate.$dashboard, "<svg>artifact pending review</svg>\n");
    $protected = publishReadmeVisuals($root, $secondHead, $source, 135, 3, $candidate, $api);
    assertPublication($protected['status'] === 'fallback' && $api->mutations === 3, 'Branch-protection rejection must preserve the artifact fallback.');
    assertPublication(fixtureGit($root, 'rev-parse', 'HEAD') === $secondHead && is_file($candidate.$dashboard), 'Fallback must leave the branch and artifact intact.');

    $api->protected = false;
    $api->advanceBeforeMutation = true;
    $race = publishReadmeVisuals($root, $secondHead, $source, 135, 3, $candidate, $api);
    assertPublication(in_array($race['status'], ['stale', 'fallback'], true) && $api->mutations === 4, 'A competing update must fail the server compare-and-set.');
    assertPublication(fixtureGit($root, 'log', '-1', '--format=%s') === 'Concurrent code commit'
        && str_contains(file_get_contents($root.$dashboard), 'Recorded check failed'), 'The competing source commit and previously published results must survive the race.');
    assertPublication(visualPublicationResolve($root, $source, 135, 3, $api) === null, 'A verification for a superseded code commit must be ignored.');

    file_put_contents($candidate.'/package.php', '<?php');
    $refused = false;
    try {
        visualPublicationPlan($root, $secondHead, $candidate);
    } catch (RuntimeException) {
        $refused = true;
    }
    assertPublication($refused, 'Files outside the generated allowlist must be refused.');

    echo "Local publication simulation passed: no-op, manual fallback, publish, replay, stale source and attempt, failed verification, protection fallback, concurrent branch update, and file allowlist.\n";
} finally {
    putenv($previousRepository === false ? 'GITHUB_REPOSITORY' : 'GITHUB_REPOSITORY='.$previousRepository);
    putenv($previousBranch === false ? 'DEFAULT_BRANCH' : 'DEFAULT_BRANCH='.$previousBranch);
    removePublicationFixture($confirmed);
}
