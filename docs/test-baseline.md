# Test baseline (milestone 1)

Baseline before any consolidation fixes. No application code, config or test file was changed to produce it.

## Run

| Item | Value |
|---|---|
| Date | 2026-12-04 |
| Commit | `1534b5bb3cce4a83ece8ebdfb66df85e7e6d49ea` (`feature/finish-consolidation`) |
| PHP | 8.4.28 |
| Laravel | 11.57.2 |
| PHPUnit | 10.5.67 |
| Test DB | `mysql_testing` (`phpunit.xml:16`), settings from the git-ignored `.env.testing` |

### Commands

All three runs added this **process environment override** (no file change). It sends Mongo to a closed port so that no test writes to the local MongoDB on `localhost:27017`, which holds real dev databases:

```
MONGODB_DSN='mongodb://127.0.0.1:27999/canonizer_phpunit_blackhole?serverSelectionTimeoutMS=500' MONGODB_DB=canonizer_phpunit_blackhole
```

1. **The plain full suite, as specified:** `/opt/homebrew/opt/php@8.4/bin/php ./vendor/bin/phpunit`.
   **Result: it aborts before running any test** (exit 255): `An error occurred inside PHPUnit. Message: Class "TestCase" not found. Location: tests/EmbeddedCodeRrackingApiTest.php:6`.
2. **The full suite without that file.** This used a temporary copy of `phpunit.xml` in `/tmp` that is the same except for `<exclude>tests/EmbeddedCodeRrackingApiTest.php</exclude>`.
   **Result: PHP fatal error, out of memory** (`Allowed memory size of 536870912 bytes exhausted … Illuminate/Database/Connection.php:412`; the limit is the `memory_limit` 512M set in `phpunit.xml`). It happens in `Tests\StoreStatementApiTest`, and no summary is printed.
3. **Each `tests/*Test.php` file in its own process** with the repo `phpunit.xml`, unchanged: `phpunit --colors=never --log-junit /tmp/bl/<name>.xml tests/<name>.php`.
   The totals and the failure list below come from this run.

## Totals (run 3, per file; 72 test files)

| Tests | Assertions | Failures | Errors | Skipped | Warnings | Risky |
|---|---|---|---|---|---|---|
| 353 | 530 | 11 | 0 | 0 | 0 | 0 |

Plus **2 files that abort** and report no results: `EmbeddedCodeRrackingApiTest.php` and `StoreStatementApiTest.php`. 70 files report results. The 9 tests in `MetaTagsTest.php` pass.

## Failures by cause

### A. The suite cannot start: a test file has no namespace (blocks `phpunit` as a whole)
- `tests/EmbeddedCodeRrackingApiTest.php` (class `EmbeddedCodeTrackingTest`): `Class "TestCase" not found` at line 6. The file has no `namespace Tests;`, so `extends TestCase` cannot resolve. PHPUnit aborts the whole run, not only this file.

### B. Out of memory (blocks the full-suite run)
- `Tests\StoreStatementApiTest::testStoreStatementApiWithInvalidData`: the PHP fatal "Allowed memory size of 536870912 bytes exhausted" in `Connection.php:412`. It is the last `Running …` line printed before the crash. The rest of the file (`testUpdateStatementApiWithValidData` and later) never runs. The laravel.log shows the same fatal error for the request (`testing.ERROR: Allowed memory size …`).

### C. MongoDB not reachable (environment; 10 tests)
The endpoint catches the exception and returns HTTP 500 with `"message":"No suitable servers found … 127.0.0.1:27999"`. I confirmed this by re-running one test of each class from a copy in `/tmp` that prints the response body. These tests need a MongoDB, and with the default config they **write to `localhost:27017`** (for example, `Tree upsert failed` was logged). They should get a dedicated test Mongo (`MONGODB_DSN`/`MONGODB_DB` in `.env.testing`) in a later milestone.
- `Tests\GetAllTopicsApiTest::testWithWrongValuesWithoutFilter`: 500, Mongo unreachable
- `Tests\GetAllTopicsApiTest::testWithCorrectValuesWithFilterSearch`: 500, Mongo unreachable
- `Tests\GetAllTopicsApiTest::testWithCorrectValuesWithSpecialCharactersInFilterSearch`: 500, Mongo unreachable
- `Tests\GetAllTopicsApiTest::testWithCorrectValuesWithoutFilterSearch`: 500, Mongo unreachable
- `Tests\GetAllTopicsApiTest::testWithCorrectValuesForValidResponseStructure`: no `status_code` key, because of the same 500 error body
- `Tests\GetAllTopicsApiTest::testWithCorrectValuesForValidResponseStructureInDatabase`: no `status_code` key, because of the same 500 error body
- `Tests\TreeGetApiTest::testGetApiWithCorrectValues`: 500, Mongo unreachable
- `Tests\TreeGetApiTest::testWithCorrectValuesForValidResponseStructure`: no `status_code` key, because of the same 500 error body
- `Tests\TimelineGetApiTest::testGetApiWithCorrectValues`: 500, Mongo unreachable
- `Tests\TimelineGetApiTest::testWithCorrectValuesForValidResponseStructure`: no `status_code` key, because of the same 500 error body

### D. Test depends on fixed data (1 test)
- `Tests\EditCampRecordApiTest::testEditCampApiResponseIsValid`: 404 instead of 200. The test posts a hard-coded `"record_id" => "224"` (`tests/EditCampRecordApiTest.php:58`) to `/api/v3/edit-camp`, and that row does not exist in the migrated, empty test DB.

### Other errors in `storage/logs/laravel.log` during the run (not test failures)
- `App url or endpoints or API Token of store tree is not defined`: jobs still post to the old service through `CS_APP_URL` (milestone 4 / audit M7).
- `ElasticSearch getSearchData error: Call to a member function search() on null`: Elasticsearch is not running on `localhost:9200`. The code handles it, and no test fails because of it.
- `Client authentication failed` (Passport OAuthServerException): logged twice, and no test fails because of it.

## Audit cross-reference (`docs/consolidation-audit.md`)

| ID | Defect | Matching failing tests |
|---|---|---|
| D1 | `upsertTimeline` argument order | not covered: no current test fails on it (`TimelineGetApiTest` fails earlier, on Mongo) |
| D2 | non-static `campCount` called statically | not covered |
| D3 | support tree totals | not covered |
| D4 | as-of camp children | not covered |
| M3 | `App\Models\SharesAlgorithm` missing | not covered |
| M4 | `App\Library\Util::curlExecute` missing | not covered |
| M5 | `command_histories` migration missing | not covered |

No current test covers D1–D4 or M3–M5, so each needs a new failing test before it is fixed (milestones 2–3).

## Setup facts

**(a) Cache key.** `phpunit.xml:14` sets `<env name="CACHE_DRIVER" value="array"/>`, but Laravel 11 reads `CACHE_STORE` (`config/cache.php:18`: `'default' => env('CACHE_STORE', 'database')`). The tests only use the array cache because `.env.testing` sets `CACHE_STORE`. Without `.env.testing` they fall back to the `database` store and its missing `cache` table. To be fixed in milestone 2 (`CACHE_STORE=array` in `phpunit.xml`).

**(b) Security advisories.** All Laravel 11 releases have published security advisories, so composer refuses to install without `COMPOSER_NO_SECURITY_BLOCKING=1`. This comes from the project brief and was not re-checked by running an install. A read-only `composer audit --locked` at this commit reports **27 security vulnerability advisories, all against `laravel/framework` v11.57.2** (highest severity: high). Milestone 11 handles the upgrade.

**(c) PSR-4 violations.** `composer dump-autoload --dry-run` reports 45 classes that do not comply with PSR-4, and composer leaves them out of the autoload class map ("Skipping"). The three named ones:
- `tests/EmbeddedCodeRrackingApiTest.php`: class `EmbeddedCodeTrackingTest`, no namespace. PHPUnit does not skip it: it **aborts the whole run** (cause A).
- `tests/MetaTagsTest.php`: class `Tests\GetMetaTagsTest`, which does not match the file name. Composer skips it, but **PHPUnit still loads it by file path and runs it: 9 tests, all pass.** It is not skipped.
- `app/notification/UserRestrictedNotification.php`: class `App\Notifications\UserRestrictedNotification`, in a lower-case folder. Composer does not put it in the class map. Whether it still resolves on case-insensitive macOS was not checked.

Other violations from the same report:
- `app/Http/Requests/UpdateNickNameRequest.php`: declares `UpdateNicknameRequest`, a case mismatch.
- `app/Models/2025_11_10_164249_camp_user_restrictions.php`: class `CampUserRestrictions`, a migration-style file in `app/Models`.
- 40 files under `app/Library/wiki_parser/` (`*.class.php` / `*.interface.php`), which are loaded by `require`.

## Environment notes
- `.env.testing` is required. It provides the `mysql_testing` host, port and database (dedicated MySQL on `127.0.0.1:33306`) and `CACHE_STORE`. It is git-ignored and must never be committed.
- `.env.testing` has no `MONGODB_DSN`/`MONGODB_DB`, so Mongo-backed tests fall back to `mongodb://localhost:27017/canonizer` (`config/database.php:59-60`). On this machine that instance holds dev data, which is why these runs sent Mongo to a closed port. Expect the 10 cause C tests to pass, and to write to Mongo, when a Mongo is reachable.
- Elasticsearch: nothing listens on `localhost:9200`. ES errors are logged and handled, and no test fails because of them.
- Running the suite needs more than 512M, or the `StoreStatementApiTest` leak fixed, before a single `phpunit` run can finish.

## Laravel 12 upgrade (milestone 14)

- `composer.json`: `laravel/framework ^11.0 → ^12.0`, `nunomaduro/collision ^8.1 → ^8.6` (v8.5.0 conflicted with framework >=12), `phpunit/phpunit ^10.5 → ^11.5.3`. Other first-party packages (Passport 12.4.3, laravel-mongodb 5.8.2, activitylog, ignition, socialite, tinker, sail, pint) already allowed Laravel 12 and were not bumped.
- Upgrade-guide breaking changes checked (Carbon 3, UUIDv7 `HasUuids`, container default values, `image` rule SVG, `local` disk root, `mergeIfMissing`, Concurrency, `Schema::getTables`, password-reset expiry): none apply to this code, so no application code changed.
- Tests: doc-comment `@dataProvider` replaced with `#[DataProvider]` attributes in `tests/V1StoreRouteAuthTest.php` and `tests/ServiceCallTokenTest.php`. `phpunit.xml` unchanged (PHPUnit 11 raised no config warning).
- Guards: `tests/UpgradeContractSnapshotTest.php` (login, `tree/get`, `topic/getAll` key/type snapshots, fixtures in `tests/fixtures/upgrade/`, written on Laravel 11 in `71002f10`; regenerate only with `UPDATE_UPGRADE_SNAPSHOTS=1`) and `tests/FrameworkVersionTest.php` (failed on 11.57.2 before the bump).
- Result: `php artisan about` reports Laravel 12.75.0. Full suite 547 tests, 2536 assertions, 0 failures, 0 warnings (543 at milestone 13 + 4 new).
- `composer audit --locked`: no security vulnerability advisories found (Laravel 11 advisories are gone).

Lock changes (29 packages, before → after):

| Package | Laravel 11 | Laravel 12 |
|---|---|---|
| guzzlehttp/guzzle | 7.17.2 | 7.17.4 |
| guzzlehttp/psr7 | 2.13.6 | 2.13.7 |
| laravel/framework | v11.57.2 | v12.75.0 |
| nunomaduro/collision | v8.5.0 | v8.9.6 |
| phpunit/php-code-coverage | 10.1.16 | 11.0.12 |
| phpunit/php-file-iterator | 4.1.0 | 5.1.1 |
| phpunit/php-invoker | 4.0.0 | 5.0.1 |
| phpunit/php-text-template | 3.0.1 | 4.0.1 |
| phpunit/php-timer | 6.0.0 | 7.0.1 |
| phpunit/phpunit | 10.5.67 | 11.5.58 |
| sebastian/cli-parser | 2.0.1 | 3.0.2 |
| sebastian/code-unit | 2.0.0 | 3.0.3 |
| sebastian/code-unit-reverse-lookup | 3.0.0 | 4.0.1 |
| sebastian/comparator | 5.0.5 | 6.3.3 |
| sebastian/complexity | 3.2.0 | 4.0.1 |
| sebastian/diff | 5.1.1 | 6.0.2 |
| sebastian/environment | 6.1.0 | 7.2.1 |
| sebastian/exporter | 5.1.4 | 6.3.2 |
| sebastian/global-state | 6.0.2 | 7.0.2 |
| sebastian/lines-of-code | 2.0.2 | 3.0.1 |
| sebastian/object-enumerator | 5.0.0 | 6.0.1 |
| sebastian/object-reflector | 3.0.0 | 4.0.1 |
| sebastian/recursion-context | 5.0.2 | 6.0.3 |
| sebastian/type | 4.0.0 | 5.1.3 |
| sebastian/version | 4.0.1 | 5.0.2 |
| staabm/side-effects-detector | — | 1.0.5 |
| symfony/polyfill-intl-grapheme | v1.43.3 | v1.44.1 |
| symfony/polyfill-mbstring | v1.43.3 | v1.44.1 |
| symfony/polyfill-php83 | v1.43.0 | v1.44.1 |

## Milestone 16: security check (2026-12-07)
- `composer audit` (laravel/framework v12.75.0): "No security vulnerability advisories found." Nothing to fix or document.
- `composer.lock` was git-ignored at M16; it is tracked since Build 2 M3 (audit clean, see `docs/consolidation-audit.md`).
- `composer dump-autoload`: no psr-4 warnings (wiki_parser plugins/interfaces are loaded by `require_once` in `wikiParser.php` and are excluded from the classmap).
- Not done in M16: input validation for the controllers without validators; the shared test client secret in `resources/lang/en/testSample.php`. Both done in Build 2 M3 (400 + `ErrorResource` chosen; secret removed, see `docs/consolidation-audit.md`).

## Final comparison (milestone 17)

Run on 2026-12-07 at `1a29d05b` (Laravel 12, PHP 8.4), one process for the whole suite, with `.env.testing` (dedicated test MySQL) and MongoDB `canonizer_testing`:
`php ./vendor/bin/phpunit --log-junit storage/logs/m17-junit.xml > storage/logs/m17-run.txt 2>&1` (both files are git-ignored logs).

### 1. Totals

| | Tests | Assertions | Failures | Errors | Files that abort |
|---|---|---|---|---|---|
| Baseline (`5fdd6f2b`, per file) | 353 | 530 | 11 | 0 | 2 |
| Now (`1a29d05b`, one run) | 573 | 2839 | 0 | 0 | 0 |

Result line: `OK (573 tests, 2839 assertions)`, time 04:50, memory 121.50 MB. The whole suite now runs in one process (the baseline needed one process per file).

### 2. Baseline failures

| Baseline item | Now | Fixed by |
|---|---|---|
| A. `EmbeddedCodeRrackingApiTest.php` aborts the suite (no namespace) | Fixed | `def63bdf` (namespace); renamed to `tests/EmbeddedCodeTrackingApiTest.php` in `094d991f` (psr-4) |
| B. `StoreStatementApiTest` out of memory | Fixed | `def63bdf` (parent-camp cycle guard in `Helpers.php`, decision D-001) |
| C. 6 × `GetAllTopicsApiTest`, 2 × `TreeGetApiTest`, 2 × `TimelineGetApiTest` (MongoDB unreachable) | Fixed (all 10) | `86a2aca8`: `phpunit.xml` forces `MONGODB_DB=canonizer_testing` (D-005), plus `TimelineController`/`CampService` fixes and a `TimelineGetApiTest` update; and a test MongoDB is now reachable locally. `GetAllTopicsApiTest` and `TreeGetApiTest` are unchanged since the baseline. |
| D. `EditCampRecordApiTest::testEditCampApiResponseIsValid` (hard-coded `record_id` 224) | Passes now | Test file unchanged since the baseline. Not traced: most likely the row now exists in the shared test database (tests leave rows behind). Still data-dependent. |

### 3. Regressions
None. No test failed, so no test in a file that existed at `5fdd6f2b` fails now.

### 4. New tests since the baseline (35 test files changed, +3014 lines)

| Milestone | Commit | New test files |
|---|---|---|
| Full-suite fixes | `def63bdf` | HelpersParentCampCycleTest |
| 2 | `1c59bd1b` | AlgorithmServiceCrashTest, CommandHistoriesMigrationTest, TimelineStoreArgumentMappingTest |
| 3 | `dbdc5b0a` | CampTreeCorrectnessTest |
| 4 | `f2211b63` | InProcessRecomputeJobsTest |
| 5 | `6f8201b7` | ChangeLiveInProcessTest, ServiceCallTokenTest, V1StoreRouteAuthTest |
| 6 | `b6423ad8` | CorsPolicyTest, EnvExampleCoverageTest |
| 7 | `c6e60f54` | BotScoreExclusionTest |
| 8 | `f485f49e` | OpenApiV1SpecTest |
| 9 | `e6a35497` | ElasticImportCommandTest, ElasticIndexDefinitionTest |
| 10 | `6a9d7908` | EditPageBreadCrumbTest |
| 11 | `b221bb8f` | HealthApiTest |
| 12 | `bb3173cc` | AiAgentApiTest |
| 13 | `c44e2bc0` | PasskeyApiTest |
| 14 | `71002f10`, `03e1acfb` | UpgradeContractSnapshotTest, FrameworkVersionTest |
| 15 | `dcc488c4` | CacheModelRoundTripTest, ClientCredentialsRouteTest |
| 16 | `094d991f`, `1a29d05b` | NoHardcodedSecretsTest, Psr4ComplianceTest, RouteAuthHardeningTest, RouteAuthInventoryTest, UserFactoryEmailUniquenessTest |

### 5. Still open (not test failures)
- M16 review, Important: the `auth.service` login-token fallback lets any signed-up user force changes live (`agreeToChangeForLiveJob`).
- M16 review, Important: `NicknameController` imports `UpdateNickNameRequest` but the file is `UpdateNicknameRequest.php`; probably a 500 on case-sensitive (Linux) file systems. macOS tests cannot catch it.
- M16 review, Important: any logged-in user can start `v1/tree/all`, `timeline/all`, `adding-specific-topic` full rebuilds.
- M16 review, Important: M16 part 3 (input validation, 400 vs 422) not done; a client secret is still in `resources/lang/en/testSample.php`.
- ~~Laravel 13 upgrade blocked on Passport (M15)~~ Done in Build 2 M5 (Laravel 13.46.0, Passport 13); `composer.lock` is tracked since Build 2 M3.
- Test data: the suite leaves rows in the test database (for example `ClientCredentialsRouteTest`); `EditCampRecordApiTest` depends on such data.
- Only one full run was done; it was not repeated to check for flaky tests.

## Build 2, milestone 1: merge origin/development, deleteTopic/restoreTopic in-process (2026-12-11)
- Merged `origin/development` (25 commits: #1405, #1410-#1413) as `617d89b8`, local only. `git rev-list --count HEAD..origin/development` = 0.
- Full suite after the merge and fixes: **585 tests, 3045 assertions, 0 failures** (was 573 at `afb1724b`).
- New: `AdminTopicTreeInProcessTest` (7), `TreeRepositoryDeleteTest` (1, real Mongo `canonizer_testing`), `TopicViewCountListenerTest` (4). Against the merge-commit code, 6 of them failed as expected; the 4 listener tests passed because the listener came with the merge.
- The merge broke 5 existing tests, all from upstream behaviour changes; the tests were updated, not the code:
  - dev `55ab04ef` (a sole supporter's change goes live at once): `StoreStatementApiTest` mock now allows `getMessageData`; `testCreateStatementInGracePeriodWithValidData` and `DiscardChangeTest::testDiscardChangeForStatementWithValidData` add a second supporter so the change stays in grace.
  - dev `6fbd9f99` (`type` added, `is_admin` derived as bool): `tests/fixtures/upgrade/login.json` regenerated.
- Test MySQL runs in the Docker container `canonizer-test-mysql` (127.0.0.1:33306). On 2026-12-11 Docker Desktop's engine returned HTTP 500 until it was restarted.

## Laravel 13 upgrade (milestone 15 / Build 2 M5) (2026-12-11, verified 2026-12-12)

| Package | Laravel 12 | Laravel 13 |
|---|---|---|
| laravel/framework | ^12.0 | ^13.0 (v13.46.0) |
| laravel/passport | ^12 | ^13.0 (v13.13.0) |
| laravel/tinker | ^2 | ^3.0 (v3.2.0) |

- Code: committed in `9bbaf0e3` (client-credentials middleware on `ValidateToken`, `User` implements `OAuthenticatable`, `Passport::$clientUuids = false`, hashed seeded secrets, additive `oauth_clients` migration `2026_12_11_000000_...`).
- Guards: `tests/PassportUpgradeGuardTest.php` (7 tests). The login guard now fails rather than skips when seed user_3 is missing. It also checks that the personal access client resolves without `oauth_personal_access_clients`, and that the legacy columns and table are kept.
- `php artisan about`: Laravel 13.46.0. `composer install` (PHP 8.4, `COMPOSER_NO_SECURITY_BLOCKING` unset) succeeds. `composer audit --locked` reports no advisories. Run composer with PHP 8.4: the default `composer` runs under PHP 8.3 here, which has no `ext-mongodb`.
- Full suite: **641 tests, 3717 assertions, 0 failures** (memory_limit=2G).
- Deploy: back up `oauth_clients`, `php artisan migrate`, then `php artisan passport:hash` once (irreversible). See README, Passport keys section.

## Build 2 M6: rebuilding the test databases (2026-12-12)

Only the testing connections are touched. Check first that `.env.testing` has `DB_HOST=127.0.0.1`, `DB_PORT=33306`, `DB_DATABASE=canonizer_testing` (verified 2026-12-12).

```sh
P=/opt/homebrew/opt/php@8.4/bin/php
# MySQL: mysql_testing only (config/database.php:63-73)
MONGODB_DB=canonizer_testing $P artisan migrate:fresh --env=testing --database=mysql_testing --force
# Mongo: drops only canonizer_testing; the script refuses any other database name
APP_ENV=testing MONGODB_DB=canonizer_testing $P tests/scripts/mongo-testing-reset.php drop
# Row counts (topic, camp, person, nick_name, support, oauth_clients, Mongo trees/timelines)
APP_ENV=testing MONGODB_DB=canonizer_testing $P tests/scripts/test-db-counts.php
```

Before the rebuild the Mongo test DB held 1691 `trees` and 140 `timelines` left by earlier runs (the cause of the old `topic/getAll` empty result).

### Two runs on the freshly migrated databases

| | Tests | Assertions | Failures | Time | Counts after run |
|---|---|---|---|---|---|
| Fresh DB | | | | | topic 0, camp 0, person 0, nick_name 0, support 0, oauth_clients 0, trees 0, timelines 0 |
| Run 1 | 644 | 1453 | 0 | 4:27 | topic 5, camp 4, person 13, nick_name 4, support 0, oauth_clients 2, trees 37, timelines 4 |
| Run 2 | 644 | 1552 | 0 | 3:33 | topic 9, camp 8, person 25, nick_name 7, support 0, oauth_clients 3, trees 68, timelines 6 |

Assertion counts differ between runs because some tests loop over whatever rows exist.

### What changed
- `BotScoreExclusionTest`: `test_topic_getall_exclude_bots` calls `POST /api/v1/topic/getAll` and asserts `topic_score` 2 without the flag (Mongo path) and 1 with `exclude_bots=1`; `test_topic_getall_exclude_bots_db_path` does the same with a past `asofdate` (MySQL path, no Mongo needed). Fixtures are dated 2 days back.
- `EditCampRecordApiTest` seeds its own topic and camps and sends `record_id => $camp->id` (was hard-coded 224).
- `PassportUpgradeGuardTest` seeds the `testSample` user_3 when missing.
- `DatabaseTransactions` added to the 29 test files that called `create()` without any rollback.
- `tests/Concerns/CleansMongoTestData.php`: tests register topic numbers; `tearDown` deletes those topics' `Tree`/`Timeline` docs, only when the Mongo DB is `canonizer_testing`. Used by `BotScoreExclusionTest`; covered by `TestDataIsolationTest`.

### Still leaking (measured above, not fixed; superseded by Build 3 M4 below: all fixed)
- Per full run: about 4-5 topics, 4 camps, 12-13 persons, 1 oauth client in MySQL; about 31-37 Mongo trees and 2-4 timelines. The suite still passes on top of these rows.
- Likely sources, not traced: tests whose code commits outside the default-connection transaction (jobs, in-process tree rebuilds), and the Mongo-writing tests not yet wired to the trait: `TreeStoreApiTest`, `TreeGetApiTest`, `TimelineGetApiTest`, `GetCampActivityLogApiTest`, `ServiceOnlyRouteAuthTest`, `V1StoreRouteAuthTest`, `TreeServiceErrorEnvelopeTest`, `ChangeLiveInProcessTest`, `TimelineStoreArgumentMappingTest`.
- Not checked: hard-coded ids in `AddSupportApiTest`, `CampSubscriptionTest`, `GetCampRecordApiTest`, `GetAgreeSupportersListApiTest`. They pass on an empty DB, so they do not depend on leftover rows.

## Build 3 M4: test-data isolation (2026-12-14)

### Snapshot command (testing databases only)

```sh
APP_ENV=testing MONGODB_DB=canonizer_testing /opt/homebrew/opt/php@8.4/bin/php tests/scripts/test-db-counts.php
```

Prints one `key=value` line (diff two snapshots). Exits 1 and prints nothing to stdout unless `mysql_testing` and the Mongo database are both `canonizer_testing` (covered by `TestDataIsolationTest::test_count_script_refuses_non_testing_db`).

### Before the fixes (one full run, 660 tests)

| | topic | camp | person | nick_name | support | statement | news_feed | oauth_clients | oauth_access_tokens | trees | timelines |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Before | 41 | 40 | 121 | 31 | 0 | 0 | 0 | 12 | 21 | 376 | 38 |
| After | 45 | 44 | 133 | 34 | 0 | 0 | 0 | 12 | 22 | 412 | 41 |

(`oauth_clients` was already fixed at this point; it grew by 1 per run before `ClientTokenReproductionTest` got `DatabaseTransactions`.)

### Leaks traced (each test file run alone, snapshot before and after)

| File | Leaked per run | Fix |
|---|---|---|
| `ThreadsApiTest` | 4 topics, 4 camps, 11 persons, 2 nick_names | `DatabaseTransactions` (it had none) |
| `UserProfileApiTest` | 1 person, 1 nick_name | `DatabaseTransactions` |
| `LoginAsAdminApiTest` | 1 oauth_access_token | `DatabaseTransactions` |
| `ClientTokenReproductionTest` | 1 oauth_client | `DatabaseTransactions` |
| `CampArchiveTest`, `CommitChangeOwnershipTest`, `DiscardChangeTest`, `ManageCampApiTest`, `ManageTopicApiTest`, `SignPetitionTest` | Mongo trees/timelines | `CleansMongoTestData` |

No leak came from app code committing outside the test transaction, so no production code changed.

### Mongo cleanup trait

`tests/Concerns/CleansMongoTestData.php` now registers every topic created through the `Topic` model during the test, and runs through Laravel's `setUpCleansMongoTestData`/`tearDownCleansMongoTestData` hooks (classes keep their own `setUp`/`tearDown`). Fixed topic numbers are registered explicitly. Used by 20 test files (`grep -rl "use CleansMongoTestData" tests`); `TestDataIsolationTest::test_every_mongo_writer_uses_cleanup_trait` fails if a file containing `api/v1/(tree|timeline)/store`, `Tree::create(` or `Timeline::create(` lacks it.

### Two full runs after the fixes

Final code (including the `RegistrationApiTest` random-hex email fix). Snapshot, full suite, snapshot, full suite, snapshot.

| | Tests | Failures | Time | topic | camp | person | nick_name | support | statement | news_feed | oauth_clients | oauth_access_tokens | trees | timelines |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Before run 1 | | | | 53 | 52 | 157 | 40 | 0 | 0 | 0 | 13 | 25 | 481 | 47 |
| After run 1 | 660 | 0 | 214 s | 53 | 52 | 157 | 40 | 0 | 0 | 0 | 13 | 25 | 481 | 47 |
| After run 2 (= before run 2 + run) | 660 | 0 | 213 s | 53 | 52 | 157 | 40 | 0 | 0 | 0 | 13 | 25 | 481 | 47 |

Counts are identical before and after both runs. The non-zero totals are rows left by earlier runs; they were not deleted (no truncation). `oauth_clients` and `oauth_access_tokens` are 1 higher than in the earlier attempt because the failing-first check below deliberately ran the leaking version once.

An earlier attempt had 1 failure in run 1: `RegistrationApiTest::testRegisterWithValidData`, whose `rand(100,9999)` email could collide with a leftover row and return 400. The email is now random hex; both runs above are on that code.

### Failing-first proof for the oauth guard

With `use DatabaseTransactions;` removed from `ClientTokenReproductionTest`, `TestDataIsolationTest::test_client_token_test_leaves_no_oauth_client` failed ("Failed asserting that 12 is identical to 11"); with the line restored it passed.

### Other Mongo-capable tests checked (each run alone, snapshot before and after)

`ParentChildHierarchyChangeApiTest`, `AddSupportApiTest`, `CommitChangeAndNotifyApiTest`, `ServiceCallTokenTest`, `TestDataIsolationTest`: all passed and left counts unchanged, so none needs the trait.

### Still leaking
- None measured for the listed tables over two consecutive full runs. Not checked: Elasticsearch test data, and tables outside the list above.
- Leftover rows from earlier runs are still present (see counts). A rebuild per "Build 2 M6: rebuilding the test databases" removes them.

## Build 5 M2: trace of the last two raw-SQL rows, full run on a fresh test DB (2026-12-15)

Target checked through Laravel config (not by reading `.env.testing`): `mysql_testing` = `127.0.0.1:33306/canonizer_testing`, `MONGODB_DB=canonizer_testing` (`phpunit.xml:17`). Rebuilt with the three commands in "Build 2 M6: rebuilding the test databases".

| Stage | topic | camp | person | nick_name | support | statement | news_feed | oauth_clients | oauth_access_tokens | trees | timelines |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Before rebuild | 53 | 52 | 157 | 40 | 0 | 0 | 0 | 13 | 25 | 487 | 47 |
| After rebuild | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| After full run | 1 | 0 | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 6 | 2 |

Full suite (one run, HEAD `28b22620` plus `tests/TimelineRawSqlTraceTest.php`): **697 tests, 1688 assertions, 0 failures, 0 errors, 1 skipped**, 10:47 (exit 0). The skip is not identified in this run (no `--display-skipped`); the known self-skip is the all-supported-camps shape test (see `docs/consolidation-audit.md`, Build 4 M2).

New tests: `tests/TimelineRawSqlTraceTest.php` (2 tests, 7 assertions). They are trace tests, not failing-first: both passed on the unchanged code, which confirms no request text reaches the SQL in either row.

Open (measured here, not investigated): starting from an empty DB, one full run leaves 1 topic, 1 person, 1 nick_name, 1 oauth_client, 6 trees and 2 timelines. Build 3 M4 measured "counts unchanged" on a non-empty DB, so these may be rows that tests create once if missing (e.g. a shared Passport client). Check with a second run: if counts stay the same, it is a one-time fixture, not a leak.

## Build 6 M1: Artisan command-string injection on timeline routes (2026-12-15)

Failing-first run of `tests/TimelineArtisanInjectionTest.php` on unfixed code (HEAD `0ad09e1f` + new test file): **9 tests, 8 failures**, observed status per test:

| Test | Before fix | After fix |
|---|---|---|
| `test_get_rejects_option_injection` (`blind_popularity --help`) | 200 | 400 |
| `test_get_rejects_extra_token` (`blind_popularity 1`) | 500 | 400 |
| `test_get_rejects_unlisted_method_name` (`campTreeCount`) | 200 | 400 |
| `test_get_rejects_empty_algorithm_and_keeps_timelines` (`''`) | 422 (empty string → null → `required`) | 400, timeline doc kept |
| `test_get_rejects_non_string_algorithm` (array) | 422 | 400 |
| `test_admin_route_rejects_injected_algorithm` (`blind_popularity%20--help`) | 200 | 400 |
| `test_admin_route_rejects_blank_algorithm_and_keeps_timelines` (`%20`) | 200 (command ran with no algorithm, the delete-all path) | 400, timeline doc kept |
| `test_admin_route_rejects_non_digit_topic` (`1%20--x`) | 500 | 400 |
| `test_get_valid_blind_popularity_shape_unchanged` | pass (200) | pass (200) |

Changed test: `TimelineGetApiTest::testTimelineGetApiWithEmptyFormData` now expects 400 + `status_code` 400 (was 422), because `timeline/get` validates through `TimelineFindRequest` (`ApiFormRequest`).

Full suite after the fix (existing test DB, not rebuilt): **706 tests, 1733 assertions, 0 failures, 0 errors, 1 skipped** (exit 0).

## Build 6 M2: algorithm allowlist before CampService dynamic dispatch on tree/get (2026-12-15)

New file `tests/CampServiceAlgorithmAllowlistTest.php`, run on the pre-fix code (`2d749a4f`) and after the fix:

| Test | Before | After |
|---|---|---|
| `test_tree_get_rejects_method_name_getCacheAlgorithms` | fail (500) | pass (400) |
| `test_tree_get_rejects_shareAlgo` | fail (200) | pass (400) |
| `test_tree_get_rejects_differently_cased_algorithm` (`Blind_Popularity`) | fail (200) | pass (400) |
| `test_camp_service_rejects_unlisted_algorithm_directly` | fail (no throw) | pass |
| `test_camp_service_delegate_tree_rejects_unlisted_algorithm` | fail (no throw) | pass |
| `test_camp_service_allows_listed_algorithm_directly` | pass | pass |
| `test_tree_get_blind_popularity_unchanged` (score/full_score 2/2) | pass | pass |
| `test_tree_get_christian_unchanged` (score/full_score 0/0, MySQL path) | pass | pass |
| `test_tree_get_empty_algorithm_still_422` | pass | pass |
| `test_tree_get_unknown_topic_still_404` | pass | pass |
| `test_tree_store_still_uses_tree_store_request` | pass | pass |

Pre-fix run: 11 tests, 5 failures. No existing test changed.

Full suite after the fix (existing test DB, not rebuilt): **717 tests, 1773 assertions, 0 failures, 0 errors, 1 skipped** (exit 0).

## Build 6 M3: TopicSupport caller trace (2026-12-15)

No application code changed. New file-scan test `tests/TopicSupportDeadCodeTraceTest.php` (no DB): `test_traverse_methods_have_no_caller_outside_topic_support_model`, `test_topic_support_model_recursion_is_its_only_caller`, `test_topic_support_facade_is_not_used`, all pass. Failing-first does not apply (no fix; the tests fail if a caller is added later).

Full suite (existing test DB, not rebuilt): **720 tests, 2517 assertions, 0 failures, 0 errors, 1 skipped** (exit 0).
