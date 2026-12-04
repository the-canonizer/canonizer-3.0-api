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
