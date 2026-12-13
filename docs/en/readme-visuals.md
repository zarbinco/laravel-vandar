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
| `assets/svg/` | Generated image files. Review the diff and commit the regenerated files with their inputs. |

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

The dashboard identifies the verified source revision. If a later PHPUnit run fails, the gate shows the failure and the current totals show as unavailable. Earlier counts stay in the history charts, with their original revisions in the history JSON.

To add an older release snapshot, use traceable results from PHP 8.3 and Laravel 13, with a matching full source SHA and verification date. A fully passing snapshot is added once per source commit. Use the history-only option to import it:

```bash
php scripts/generate-readme-visuals.php --history-snapshot=build/verified-release-metrics.json
```

If the generator rejects metrics, start by checking the source SHA, the sample’s runtime, and whether the reported statuses match the commands that ran. Keep JUnit reports and test output outside the committed assets. Their extra data is unnecessary for rendering the dashboard.

## Apply a GitHub Actions update

The Tests workflow supplies a structured sample from the PHP 8.3 and Laravel 13 matrix job. The README visuals workflow reads that sample and the existing job outcomes for completed default-branch runs. The other compatibility jobs contribute only their own status. The dashboard counts come from the representative job alone.

The visuals workflow offers manual regeneration through **Run workflow**. It uses read-only repository access and uploads generated files for review. Apply the artifact to the intended source revision, check the JSON and SVG changes with `--check`, then open a regular review. Downloading an artifact leaves the branch untouched. Repository permissions to run Actions and access its artifacts are sufficient.
