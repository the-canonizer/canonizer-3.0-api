# canonizer-3.0-api: UI-UX-Overhaul vs development

Audit date: 2026-12-04. Read-only. No code was run.

Refs:
- `origin/development` @ `bde7c56a` (2026-09-16, PR #1413). Laravel 11, PHP ^8.4. Routes are in `routes/api.php`.
- `origin/UI-UX-Overhaul` @ `5e806fe1` (2026-10-28, PR #1419). It is still **Lumen 8** (`composer.json` name `laravel/lumen`, `$router->...` in `routes/web.php`, `Laravel\Lumen\Routing\Controller`, and `Laravel\Lumen\Testing` in tests).
- Merge base: `b1e516fb` ("Implemented Cache in these two topics"). That is before the Lumen to Laravel 11 consolidation, so **every UI-UX change that is absent has to be ported by hand**. None of it can be merged as is.
- `origin/feature/laravel-migration-consolidation` has 5 commits that are not in development: `fc941cf8`, `ec00eebb`, `da759231`, `c810ef77` (ES fixes) and `cba3867c` (user-tag routes plus ES/Profile tweaks).

Ahead count: 50 commits, made up of 17 merge commits and 33 non-merge commits (`git cherry` lists 33). 34 files changed (three-dot diff).

---

## Summary (counts)

| Classification | Groups | Commits (non-merge / merge) |
|---|---|---|
| Present | 4 | 5 / 5 |
| Partly present | 1 | 1 / 1 |
| Absent | 7 | 27 / 11 (includes the 2 net-zero `/es-health` commits under A7) |
| **Total** | **12** | **33 / 17** |

Notes on the absent groups:
- 3 of the 7 absent groups (ES hardening #1400, #1401, #1403) are already ported to Laravel 11 on `feature/laravel-migration-consolidation`. They only need that branch's commits brought into development.
- 4 absent groups need real porting: passkeys, AI-agent/bot users, edit-page breadcrumbs, and the cron-safe `elasticsearch:import`.
- `git cherry`: only 2 commits are patch-identical in development (`950a991c`, `1f91ea7f`, the soft delete). The other 31 are `+`, but 2 of those are present by behaviour (`14eec72c`, `29acf332`/`3e5637f3`).
- Every ES fix commit appears **twice** on UI-UX-Overhaul with the same patch-id. These are parallel duplicate lines, for example `da66b894`/`7532129f` (patch-id `19633ab7`), `3cb28ca7`/`08138b93`, `d2f860d9`/`b8395c7f`, `29acf332`/`3e5637f3` and `5661f65c`/`0cf6f972`. Treat each pair as one change.

---

## Absent

### A1. Passkey (WebAuthn) authentication: PR #1417 and #1418 (ticket 1807). Effort: **Large**
Commits: `286875b8`, `d71d0803`, `1861d1e3`, `f04dd646`, `6fe794f5`, `7a507531`, `82c94057`, `fbb4142d`, `66fe82aa`, `840b467e` (merge `6d53bcad`), and `f57ed706` (merge `acbda130`).
Files on UI-UX (none exist on development):
- `app/Helpers/PasskeyService.php` (268 lines). Uses `lbuchs\WebAuthn`, `Cache::put/pull` for challenges and `env('WEBAUTHN_*')` (lines 29-50).
- `app/Http/Controllers/PasskeyController.php` (142 lines). Actions: registerOptions, registerVerify, loginOptions, loginVerify, index, destroy.
- `app/Models/UserPasskey.php` (55 lines).
- `database/migrations/2026_10_13_000001_create_user_passkeys_table.php`
- Validation: `app/Http/Request/ValidationRules.php` +756-783 (`getPasskeyRegisterRules`, `getPasskeyLoginVerifyRules`) and `ValidationMessages.php` +942-961 (`getPasskeyMessages`).
- Lang: `resources/lang/en/message.php` +744-753 (`passkey.*`).
- `app/Http/Controllers/Controller.php` +22-70: `passwordGrantClient()` (shared with A2) and `localDevLoginResponse()`.
- `composer.json`: `lbuchs/webauthn ^1.1.3`
- `.env.example` +117-126: `WEBAUTHN_RP_ID`, `WEBAUTHN_RP_NAME`, `WEBAUTHN_ORIGIN`, `PASSPORT_PASSWORD_CLIENT_ID`, `PASSPORT_PASSWORD_CLIENT_SECRET`
- Routes, `routes/web.php` +61-66 (public, throttled) and +146-151 (auth group).
- Tests: `tests/PasskeyApiTest.php` (567 lines, Lumen testing API).

Checked on development: `git grep -i "passkey|webauthn"` finds nothing.

### A2. AI-agent / bot users and the OpenClaw skill: PRs #1406, #1407, #1408 and docs. Effort: **Medium**
Commits: `eb059e52` (merge `cb9082aa`), `7916dad6` (merge `1c38f996`), `e337c3fe` (merge `5b4e00c3`) and `7642f6cb` (docs only, no PR).
What it adds:
- Migration `database/migrations/2026_04_22_000001_add_parent_user_id_to_person_table.php`: `person.parent_user_id INT NULL` plus an index.
- `app/Models/User.php`: `parent_user_id` added to `$fillable` (line 112), and `owner()`, `bots()` and `isBot()` (+124-138). Development `User.php:111` does not have them.
- `app/Http/Controllers/UserController.php`:
  - `createUser` accepts `type=bot` and `parent_user_email`, and **skips reCAPTCHA for bots** (lines 282-285, 321-331).
  - `loginUser` auto-injects the password-grant client for bot users (lines 444-450).
  - Validation for this is in `ValidationRules.php` +37-38 and `ValidationMessages.php` +60-62.
- `app/Http/Controllers/AiAgentController.php` (new, 125 lines): list, show, update and destroy (deactivate) for bots owned by the caller.
- `app/Http/Controllers/ProfileController.php` +282-299 (`getProfile`) and +583-600 (`getUserProfile`): return `agents`, `is_bot` and `parent_user`. The matching places on development are `ProfileController.php:280` and `:562`.
- Routes, `routes/web.php` +253-257: `GET/PUT/DELETE api/v3/ai-agents[/{id}]` in the auth group.
- Docs: `docs/AI_AGENT_IMPLEMENTATION_PLAN.md`, `docs/openclaw-skill/SKILL.md` and `docs/CODE_AUDIT_REPORT.md`. Development has no `docs/` dir. The audit report is about `feature/laravel-migration-consolidation`, dated 2026-04-01.
- There are **no tests** for the bot feature on UI-UX-Overhaul.

Checked on development: `git grep "parent_user_id|AiAgent|ai-agent"` finds nothing.

### A3. Full hierarchical breadcrumb on edit pages: PR #1419 (ticket 1809). Effort: **Small**
Commit `d1fe8e44` (merge `5e806fe1`).
- New `Camp::getEditPageBreadCrumb($topicNum, $campNum = 1)` at UI-UX `app/Models/Camp.php` +311-344. It is not on development (grep finds nothing).
- Adds `bread_crumb` to three responses:
  - `editCampRecord`: UI-UX `CampController.php:1253-1255`, development `CampController.php:1221-1223`.
  - `editStatement`: UI-UX `StatementController.php:393-395`, development `StatementController.php:394`.
  - `editTopicRecord`: UI-UX `TopicController.php:2607-2609`, development `TopicController.php:2611-2614`.
- Bug fix in the same commit: in `editTopicRecord`, the `TopicTag` lookup moves inside `if ($topic)`. On development it still runs before the null check (`TopicController.php:2597-2599`), so an unknown `record_id` errors (caught, returns 400) instead of returning 404. **That bug is still live on development.**
- Port note: development rewrote `Camp::campNameWithAncestors` as an iterative, cached version (`Camp.php:270-330`). It returns the same keys (`camp_name`, `topic_num`, `camp_num`, `camp_is_archive`), so the helper should port unchanged. `Topic::getLiveTopic` and `Util::getTopicCampUrlWithoutTime` have the same signatures on both branches.
- `tests/EditPageBreadCrumbTest.php` (129 lines) is Lumen style. It has no namespace and uses `Laravel\Lumen\Testing\DatabaseTransactions`, so it must be rewritten to the development `Tests\TestCase` style.

### A4. ES self-healing index and null-client handling: PR #1400. Effort: **Small** (already ported on the consolidation branch)
Commits: `da66b894` = `7532129f`, `3cb28ca7` = `08138b93` (merge `a93244de`).
- Adds `ElasticSearch::ensureIndexExists()` and `$indexChecked`, and wraps `ingestData`/`deleteData` in try/catch (UI-UX `app/Helpers/ElasticSearch.php:10, 28-104, 122-190`).
- Wraps `Search::getSearchData` in try/catch (UI-UX `app/Models/Search.php:40-146`).
- Adds `tests/ElasticSearchFixTest.php`.
- On development: absent. Development `ElasticSearch.php` has no `ensureIndexExists`, and `ingestData` (line 26) has no try/catch.
- **On the consolidation branch:** `fc941cf8` and `ec00eebb`. These keep development's `app()->environment('testing')` guards and use development's `Topic::topicLink($topicNum, $title, ...)` argument order, while UI-UX uses the Lumen-era order `($topicNum, $campNum, $title, ...)`. `git cherry` against consolidation marks `3cb28ca7`/`08138b93` as `-` (identical).

### A5. ES aggregation on `type.keyword`: PR #1401. Effort: **Small** (on the consolidation branch)
Commits: `d2f860d9` = `b8395c7f` (merge `5df4d1b6`).
- Development `app/Models/Search.php:111` still has `'field' => 'type'`. UI-UX `Search.php:114` has `'type.keyword'`.
- The consolidation branch has it in `da759231` (identical per `git cherry`).

### A6. Harden ES error handling against blank results: PR #1403. Effort: **Small** (on the consolidation branch)
Commits: `5661f65c` = `0cf6f972` (merge `5e7bc577`).
- Absent on development.
- The consolidation branch has it in `c810ef77` (identical per `git cherry`).

### A7. Cron-safe `elasticsearch:import`: PR #1404. Effort: **Small**
Commit `7de710e1` (merge `a10476be`). The conflict was then re-resolved in merge `5823594b` ("keep safe ES import + cached hot topics").
- UI-UX `app/Console/Commands/AddExsistingDataToElasticSearch.php`:
  - `{--force}` option (line 18).
  - PID lock file `/tmp/elasticsearch_import.lock` checked with `posix_kill` (lines 30-52).
  - Skips the import when the index already has documents.
  - Aborts when the stored procedure returns 0 rows.
  - Mapping change: adds `is_archive`, and replaces the nested `breadcrumb` with `breadcrumb_data: text`, which matches `ensureIndexExists`.
- Development `AddExsistingDataToElasticSearch.php:18` is the plain `elasticsearch:import`: it deletes and rebuilds every run (line 38).
- The consolidation branch only has the "tolerate a 404 on delete" part (`fc941cf8`), **not** the lock, skip or `--force` logic. So this one is absent everywhere except UI-UX.
- **Mapping drift:** without this port, development's import builds a `breadcrumb` nested mapping, but once A4 lands `ensureIndexExists` creates `breadcrumb_data: text`. Port A4 and A7 together so both index-creation paths agree.
- Unsure: `posix_kill` needs ext-posix. The development `Dockerfile` (`php:8.4-fpm-alpine`) does not install it explicitly. Official PHP images normally compile posix in, but I could not verify this without running anything.

---

## Partly present

### P1. `GET /api/health`: PR #1416. Effort: **Small**
Commit `d2a84366` (merge `3deb8a20`).
- UI-UX `routes/web.php:24-31` returns JSON `{status, app, framework, timestamp}`. Test: `tests/HealthApiTest.php`.
- Development has Laravel 11's built-in health route at **`/up`** (`bootstrap/app.php:12`), which returns an HTML/200 page. It has **no `/api/health` JSON endpoint**.
- What's missing: the `/api/health` path and its JSON contract. Unsure whether any monitor or the frontend calls `/api/health`. If something does, add the route to `routes/api.php` (as `Route::get('/health', ...)`, because the `api` prefix is automatic). If nothing does, `/up` may be enough.

---

## Present

| # | Group | UI-UX commits | Evidence in development |
|---|---|---|---|
| S1 | Old UI-UX releases: PR #1360, #1372, #1373 | merges `ecbe730e`, `e88a93fc`, `1d008679` | Both parents of each merge are ancestors of development (`a808df93`, `a0e66c90`, `3db60d15`, `5543b565` all yes). `git diff-tree --cc` shows no conflict-resolution content. These are history-only merges with no unique changes. |
| S2 | Hot topics via join instead of `whereHas`: PR #1382 | `14eec72c` (merge `bf6e07f5`) | Same query on development, `app/Http/Controllers/TopicController.php:2065-2069`, wrapped in a cache. `git cherry` shows `+` only because the context differs. |
| S3 | Soft delete on `person` and `thread` | `950a991c`, `1f91ea7f` | Patch-identical to development `055cd6f1` (`git cherry` `-`). Migrations `2026_02_18_072044_*` and `2026_02_18_072119_*` exist on development. Note that neither branch adds the `SoftDeletes` trait to `User` or `Thread`, so the `deleted_at` columns are unused on both (unsure whether that is intended). |
| S4 | ES client constructor (conditional auth, host format): PR #1402 | `29acf332` = `3e5637f3` (merge `d5b3ae89`) | Development `ed092763` (in PR #1413). The constructor bodies match apart from development's extra `app()->environment('testing')` guard (`ElasticSearch.php:13`). |

---

## Migrations, routes and config only on UI-UX-Overhaul

### Migrations
| File | Group | Notes |
|---|---|---|
| `database/migrations/2026_04_22_000001_add_parent_user_id_to_person_table.php` | A2 | `integer` (signed) and nullable, with an index and no FK. `person.id` is INT UNSIGNED (see `f57ed706`), so consider `unsignedInteger` when porting. Uses a named class; development's convention is anonymous `return new class`. |
| `database/migrations/2026_10_13_000001_create_user_passkeys_table.php` | A1 | `user_id` is `unsignedInteger` with an FK to `person.id` and cascade delete. `credential_id_hash char(64)` is unique. Named class. |

A third migration, `2026_10_13_000002_harden_user_passkeys_table.php`, was created and then folded into `000001` by `840b467e`, so it no longer exists. Any DB that ran it on ux-dev may have a migrations-table row for it (unsure).

### Routes (all Lumen `$router` syntax in `routes/web.php`; all missing from development `routes/api.php`)
| Method and path | Middleware | Line (UI-UX) |
|---|---|---|
| GET `/api/health` | none | 24 |
| POST `/api/v3/auth/passkey/login-options` | `throttle:30,1` (outside Xss/client) | 64 |
| POST `/api/v3/auth/passkey/login-verify` | `throttle:20,1` | 65 |
| POST `/api/v3/auth/passkey/register-options` | auth group | 147 |
| POST `/api/v3/auth/passkey/register-verify` | auth group | 148 |
| GET `/api/v3/auth/passkeys` | auth group | 149 |
| DELETE `/api/v3/auth/passkeys/{id:[0-9]+}` | auth group (Lumen regex syntax; Laravel needs `->whereNumber('id')`) | 150 |
| GET `/api/v3/ai-agents` | auth group | 254 |
| GET `/api/v3/ai-agents/{id}` | auth group | 255 |
| PUT `/api/v3/ai-agents/{id}` | auth group | 256 |
| DELETE `/api/v3/ai-agents/{id}` | auth group | 257 |

The existing route `POST /api/v3/register` gains new optional inputs: `type=bot` and `parent_user_email`.

### Config, env and dependencies
- `.env.example`: `WEBAUTHN_RP_ID`, `WEBAUTHN_RP_NAME`, `WEBAUTHN_ORIGIN`, `PASSPORT_PASSWORD_CLIENT_ID`, `PASSPORT_PASSWORD_CLIENT_SECRET`. All five exist only on UI-UX.
- `PASSPORT_BYPASS_CLIENT_CREDENTIALS` is read on UI-UX (`CheckClientCredentialsMiddleware.php:27`). **Development already reads it** (`CheckClientCredentialsMiddleware.php:33`).
- No `config/*.php` keys were added. Everything is read with `env()` directly. Development also uses `env()` heavily (159 call sites in `app/`), so this is consistent, but it will return null under `php artisan config:cache`. Consider `config/services.php` entries when porting.
- `composer.json`: `lbuchs/webauthn ^1.1.3`. Unsure whether it is clean on PHP 8.4 (it requires >=8.0, and I did not check for deprecations). Neither branch commits `composer.lock`.
- `resources/lang/en/message.php`: the `passkey.*` block.
- `app/Http/Controllers/Controller.php:31` hardcodes a fallback Passport client secret (`<secret>`) as the `env()` default. **Do not port the literal.** Make the env var required instead, and consider rotating that client secret, because it is in git history.

---

## Needs porting by hand

All absent groups touch code that development restructured for Laravel 11.

| Group | Lumen to Laravel 11 conflict points | Effort | Status (M17) |
|---|---|---|---|
| A1 Passkeys | (1) Routes: `$router->post(..., ['uses' => 'PasskeyController@x', 'middleware' => 'throttle:30,1'])` becomes `Route::post(...)->middleware('throttle:30,1')` in `routes/api.php`, public block at lines 46-56 and `auth:api` group at line 118. (2) Token issuance: `PasskeyController::loginVerify` (UI-UX line 92) self-calls `Util::httpPost(URL::to('/').'/oauth/token')`. Development changed login to **internal dispatch** (`Request::create('/oauth/token')` + `app()->handle()`, `UserController.php:443-449`) plus `getTokenResponse()`. Port to that pattern, or it deadlocks on single-threaded servers, which is the problem the UI-UX `localDevLoginResponse` hack works around. (3) The base `Controller` on development is `abstract`, extends `Illuminate\Routing\Controller` and has `#[AllowDynamicProperties]`, so the `passwordGrantClient()` helper must be added there by hand. (4) `tests/PasskeyApiTest.php` uses `Laravel\Lumen\Testing\DatabaseTransactions`, `$this->post` + `seeJson`/`assertResponseStatus`. Rewrite it for `Tests\TestCase` with `assertStatus`/`assertJson` and `RefreshDatabase`/factories (567 lines). (5) Add `lbuchs/webauthn` to development's `composer.json`. | Large | Done, M13 (`c44e2bc0`) |
| A2 Bots | (1) `UserController::createUser` and `loginUser` on development differ from Lumen (internal-dispatch tokens, `getTokenResponse`), so re-apply the bot branches by hand at development `UserController.php:262-310` and `:407-450`. (2) Routes need converting to `Route::get/put/delete([AiAgentController::class, ...])`. (3) **Drop** the `APP_ENV=local` JWT bypasses (see the obsolete section). (4) Security fixes needed while porting: `type=bot` currently lets any anonymous caller skip reCAPTCHA (UI-UX `UserController.php:282-285`). `parent_user_email` attaches a bot to **any** existing account without the owner's consent (lines 324-327). That account then sees the bot in its profile and can change its password through `PUT ai-agents/{id}`. `AiAgentController::update` has no validation on `first_name`, `last_name` or `password`. Bot login auto-injects password-grant client credentials (line 448). | Medium | Done, M12 (`bb3173cc`) |
| A3 Breadcrumb | Code applies almost verbatim. The only change is rewriting `tests/EditPageBreadCrumbTest.php` for development. Also port the `editTopicRecord` null-check fix. | Small | Done, M10 (`6a9d7908`) |
| A4-A6 ES hardening | Already ported on the consolidation branch. Use `fc941cf8`, `ec00eebb`, `da759231` and `c810ef77`, **not** the UI-UX versions: UI-UX drops development's testing guards and uses the old `topicLink` argument order (UI-UX `Search.php:167`). | Small | Done, M9 (`e6a35497`, `70667770`) |
| A7 Cron-safe import | The command class is framework-neutral, so it can mostly be lifted as is. Check scheduling: the command is not scheduled in development's `bootstrap/app.php` `withSchedule`, so it presumably runs from system cron (unsure). Confirm with ops. Reconcile the mapping with A4. | Small | Done, M9 (`e6a35497`, `70667770`) |
| P1 Health | One `Route::get` in `routes/api.php`, and replace `$router->app->version()` with `app()->version()`. Rewrite the test. | Small | Done, M11 (`b221bb8f`) |

The consolidation-branch commit `cba3867c` (user-tag routes, ProfileController error handling, ES client auth refinement) overlaps `app/Helpers/ElasticSearch.php` with A4 and development's `ed092763`. It is not part of UI-UX. Unsure whether it is still needed or would conflict with `ed092763`. Review it separately; don't take it blindly with the four ES commits.

---

## Obsolete or reverted

Status (milestone 17) is in brackets at the start of each item.

- **[Won't do: net change is zero]** **`/es-health` diagnostic endpoint:** added in `c9b3cd3c` and removed in `10995829`. The net change is zero, so skip both.
- **[Won't do: superseded by internal `/oauth/token` dispatch; not ported in M12/M13]** **Local-dev auth bypasses** inside the A2 commits (`eb059e52`, `840b467e`):
  - `UserController::clientToken` returns an unsigned JWT when `APP_ENV=local` (UI-UX lines 116-140).
  - `loginUser` and `PasskeyController::loginVerify` return `localDevLoginResponse` (UI-UX `UserController.php:485-486`, `PasskeyController.php:88-90`, `Controller.php:39-70`).
  - `Authenticate` middleware trusts an **unsigned** JWT `sub` when `APP_ENV=local` (UI-UX `app/Http/Middleware/Authenticate.php:38-55`).
  - `CheckClientCredentialsMiddleware` skips the check when `APP_ENV=local` (line 26-30).

  These are **superseded** on development: the deadlock they work around is solved by internal `/oauth/token` dispatch (development `UserController.php:129-131, 443-445`), and `PASSPORT_BYPASS_CLIENT_CREDENTIALS` already exists. The `Authenticate` bypass would be an impersonation hole on any server with `APP_ENV=local`. Development's routes use `auth:api` and do not register this class as an alias in `bootstrap/app.php`, so it would not even take effect. **Do not port these.**
- **[Won't do: obsolete]** **`2026_10_13_000002_harden_user_passkeys_table.php`:** created and then deleted within the passkey PR (`840b467e`). Obsolete.
- **[Won't do: obsolete for this audit]** **`revert-1160-UI-UX-Overhaul`:**
  - It holds `c27018fa` (2024-10-10), which reverts merge `126eaf3d` (PR #1160, UI-UX-Overhaul into production-v1). Both commits live only on `production-v1`, `HF-API-1461`, `HF-API-Video` and the revert branch, not on development or UI-UX-Overhaul. Both parents of `126eaf3d` are already in development and in UI-UX.
  - None of the 50 ahead commits is reverted by it. It is obsolete for this audit.
  - Caution: if `production-v1` is ever merged into development, this revert would come along.
- **[Done, M9: one copy brought in]** **Duplicate ES commit pairs** (same patch-ids, listed in the summary): bring in only one copy of each, ideally the consolidation-branch version.
- **[Done, M9: A7 import command ported]** **Merge `5823594b`** (merge of production-v2 with conflict resolution): its only net content is the A7 import command plus a `routes/web.php` line (removing the `/es-health` route). Nothing extra to port.

---

## Suggested order to bring the rest in

1. **ES hardening (A4-A6).** Cherry-pick `fc941cf8`, `ec00eebb`, `da759231` and `c810ef77` from `feature/laravel-migration-consolidation` onto development. Hold `cba3867c` for a separate review.
2. **Cron-safe import (A7).** Port `7de710e1`'s command on top, with the mapping aligned to `ensureIndexExists`. Confirm ext-posix and how cron invokes it.
3. **Breadcrumb (A3).** Small and self-contained. It also fixes the live `editTopicRecord` null-deref (development `TopicController.php:2597-2599`). Rewrite its test.
4. **Health (P1).** Decide whether `/up` is enough. Otherwise add `/api/health` to `routes/api.php`.
5. **Bot users (A2).** Migration (consider unsigned), `User` model, then the register and login changes using development's token flow, then `AiAgentController` and its routes, then the profile fields. Fix the reCAPTCHA bypass and parent-linking consent, add validation, add tests, and skip the local-dev bypasses. Add `passwordGrantClient()` to development's base `Controller`, without the hardcoded fallback secret.
6. **Passkeys (A1).** It depends on `passwordGrantClient()` from step 5. Add the dependency, migration, model, service, controller and routes, switch to internal-dispatch token issuance, add the lang/validation entries, and rewrite the 567-line test suite. Set the `WEBAUTHN_*` env per environment (the UI-UX example defaults to the ux-dev host).
7. Optional: copy `docs/openclaw-skill/SKILL.md` and `docs/AI_AGENT_IMPLEMENTATION_PLAN.md` if the bot feature ships. `docs/CODE_AUDIT_REPORT.md` is a snapshot from April 2026 and may be stale.
