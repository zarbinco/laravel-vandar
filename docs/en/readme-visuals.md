# Maintaining the README visuals

The English and Persian READMEs share seven SVGs with light and dark variants. The README selects a theme through GitHub’s [picture element support](https://github.blog/changelog/2022-08-15-specify-theme-context-for-images-in-markdown-ga/). The surrounding links and image descriptions are localized.

## Regenerate the images

From the repository root, run:

```bash
php scripts/generate-readme-visuals.php
php scripts/generate-readme-visuals.php --check
```

The first command regenerates `assets/svg/` from the checkout and recorded verification data. The second is a read-only comparison. Run PHPUnit separately when collecting fresh results. Review both variants when changing the shared layout in `scripts/readme-visuals/render.php`.

| File | What to edit |
| --- | --- |
| `assets/data/capabilities.json` | Capability groups and short labels. Each entry must point to an implemented facade resource. |
| `composer.json` and `.github/workflows/tests.yml` | Declared compatibility and the combinations included in CI. The generator reads both. |
| `src/Enums/` and `lang/` | Reason-code values and titles used by the package. The generator reads the implemented catalog. |
| `scripts/readme-visuals/render.php` | Shared light and dark palettes, layouts, and descriptions for the token lifecycle, safety, and SDK boundary figures. |
| `assets/data/quality-metrics.json` and `assets/data/quality-history.json` | Latest recorded results and verified snapshots. Update these through the generator. |
| `assets/svg/` | Generated image files. Review both variants when changing their inputs. The workflow can publish these files on the default branch. |

If a capability resource is renamed or removed, update the corresponding entry in `capabilities.json`. If a layout changes, verify the light and dark images at full width and at mobile width. Both READMEs use the same files.

## Collect a local verification

Use the representative test environment of PHP 8.3 and Laravel 13. After installing matching development dependencies, run the package suite with a JUnit report:

```bash
mkdir -p build/test-results
php vendor/bin/phpunit --log-junit build/test-results/junit.xml
```

After a successful run, use the same checkout and dependencies to capture the report totals:

```bash
php scripts/generate-readme-visuals.php --capture-junit=build/test-results/junit.xml --sample=build/quality-sample.json
```

Pass `--vendor=<path>` if the test used a matching isolated vendor directory. The capture command keeps counts and runtime versions in the sample JSON. The JUnit parser uses top-level suite totals, so nested suites do not add a second copy of their counts. PHPUnit’s JUnit format groups incomplete tests under skipped tests. When the report cannot distinguish them, the separate incomplete count is recorded as `null`.

Prepare a metrics file matching [the schema](../../assets/data/quality-metrics.schema.json). Copy the sample’s commit SHA, runtime versions, and test totals. Record the date of the run and the release tag if the verified commit was a release. For a local sample, use `"source": "local"` and `"workflow_run": null`. Use the actual result of each command in its corresponding gate:

| Gate | Verify with |
| --- | --- |
| PHPUnit | The suite run that produced the JUnit report |
| PHPStan | `composer analyse` |
| Pint | `composer format:test` |
| Composer validation | `composer validate --strict` |
| Public API audit | `composer audit:api` |
| Release audit | `composer audit:release` |

Use `passed` only for a successful command, `failed` for one that failed, and `unavailable` for a check without a result. Only add compatibility results for combinations that were actually run. A failed or unavailable PHPUnit run has `null` test totals and runtime in the latest metrics file. Pass the file to the generator:

```bash
php scripts/generate-readme-visuals.php --metrics=build/verified-quality-metrics.json
```

The dashboard identifies the source revision whose results it shows. If the representative PHPUnit run fails, the gate shows the failure and the latest totals are unavailable. A missing PHPUnit sample also leaves the totals unavailable. Earlier counts keep their original provenance in `quality-history.json`. The dashboard draws history charts once there are at least two verified snapshots. With zero or one, it omits the history section.

To add an older release snapshot, use traceable results from PHP 8.3 and Laravel 13, with a matching full source SHA and verification date. A fully passing snapshot is added once per source commit. Use the history-only option to import it:

```bash
php scripts/generate-readme-visuals.php --history-snapshot=build/verified-release-metrics.json
```

If the generator rejects metrics, start by checking the source SHA, the sample’s runtime, and whether the reported statuses match the commands that ran. Keep JUnit reports and test output outside the committed assets. Their extra data is unnecessary for rendering the dashboard.

## Publish generated results with GitHub Actions

The Tests workflow supplies a structured sample from the PHP 8.3 and Laravel 13 matrix job. The README visuals workflow takes the test and assertion counts from that sample and uses other jobs for their individual check results. It accepts completed Tests runs from pushes to this repository’s default branch, including failed runs. To regenerate manually, open **Actions → README visuals → Run workflow** and select the default branch. If the matching Tests run is still in progress, its completion handles the update. Without a matching run, manual regeneration can produce a review artifact using the recorded results and their original source.

The read-only generation job checks the source commit, verification run ID, and run attempt. The artifact contains changed files from the allowlist of fourteen SVGs and two generated metrics JSON files. The publication job receives `contents: write` and `actions: read`, checks that allowlist, and checks the live default-branch head and latest Tests run and attempt again before committing. An already published attempt or a regeneration with identical bytes ends without a commit.

A previous generated-only commit can sit between the verified source and the current branch head. The workflow recognizes its source and verification trailers and checks the changed paths before reusing that source. The dashboard identifies the verified source commit, while the publish job uses the exact current branch head as `expectedHeadOid` for `createCommitOnBranch`. GitHub rejects the commit if that head has changed. [GraphQL commit input](https://docs.github.com/en/graphql/reference/commits#createcommitonbranchinput)

The publication job uses the built-in `GITHUB_TOKEN`. Its commit does not trigger another push workflow. [GitHub token and workflow events](https://docs.github.com/en/actions/concepts/security/github_token#when-github_token-triggers-workflow-runs)

### Repository requirements and artifact fallback

In the repository’s **Settings → Actions → General**, check that Actions is enabled and that the organization and repository allow the workflow’s actions. Under **Workflow permissions**, check the inherited token defaults. The publish job explicitly requests `contents: write`; the permission must be effective for that job. The workflow and job declarations adjust the configured defaults, so a repository-wide write default is unnecessary. [Repository Actions settings](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/enabling-features-for-your-repository/managing-github-actions-settings-for-a-repository#setting-the-permissions-of-the-github_token-for-your-repository), [Job token permissions](https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax#how-permissions-are-calculated-for-a-workflow-job)

Automatic publication also requires the existing default-branch protection and rulesets to allow a direct commit from GitHub Actions. If a rule requires a pull request or GitHub denies the write, use the generation job’s artifact through the normal review process. Keep the existing rules in force. [Protected branches](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches), [Repository rulesets](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/about-rulesets)

Download `readme-visuals-<source-sha>-<tests-run-id>-<attempt>` from **Actions → README visuals** for the latest relevant run. A manual regeneration without a matching Tests run uses `0-0` for the last two fields. Confirm the artifact’s source revision and verification attempt against the intended branch, apply the generated files on a review branch, and run `php scripts/generate-readme-visuals.php --check` before opening the pull request. Regenerate first if a newer source revision or attempt superseded the artifact.
