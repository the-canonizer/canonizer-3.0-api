# canonizer-service (Lumen 8) → canonizer-3.0-api `development`: what was not carried over

Read-only audit. Nothing was executed (no php/composer/artisan). All findings come from reading code and comparing it with `diff` and a function-level token diff.

**Refs compared**

| Repo | Ref | Head |
|---|---|---|
| API | `origin/development` | `bde7c56a` (2026-09-16), includes consolidation PRs #1386–#1399 and defect fixes #1410 (`0b7fefd9`, `920811e9`) |
| Service | `origin/master` | `b409b8e` |
| Service | `origin/UI-UX-Overhaul` | `9ba5258` (265 commits / 138 non-merge commits ahead of master, 56 files) |
| Service | `0b3d054^` ("pre-bot" snapshot of UI-UX, 2026-02-18) | used to separate "lost in the port" from "added after the port" |

The scratch worktrees (left in place) are in `canonizer-audit/wt/{api-dev,svc-master,svc-ui,svc-prebot}`.

**How the port was done (from API history):** `90f3e1f1` (routes), `29a2340a` (services/repos/facades/resources), `726b91a8` (requests/models), `5ee585fe` (parameters reordered), `fb3c8d8d` (Lumen→Laravel controller), `8450a1b2`, `db42182d` (support-sum rewrite), `1d22b3b0`, then #1410 (`0b7fefd9` restored view counting, `920811e9` removed the Lumen Kernel/Handler). The ported code matches the UI-UX-Overhaul state of about 2026-02-18. The diffs against `svc-prebot` are much smaller than the diffs against `master` for the tree, timeline and topic code. The only UI-UX commit after that date, `0b3d054` (2026-06-22), was never ported.

File mapping used: `app/Services/X.php` → `app/Services/Api/v1/X.php`; `app/Model/v1/X.php` → `app/Models/X.php`; `routes/Api/v1/api_v1.php` → `routes/api.php:233-264`; Lumen global facade aliases → `App\Facades\…` or `new X()`.

---

## Summary (counts)

| Category | Count |
|---|---|
| Inventory items checked (routes 9, commands 8 + schedule, events 1, jobs 0, models 22, migration 1, services/repos/helpers ≈95 functions, requests 4, resources 3, middleware/auth 2, env keys 40) | — |
| **Missing** | **10** |
| **Moved but differs** | **18** (5 of them are high-risk defects that break existing behaviour) |
| **Moved OK** | **34** rows in the table at the end (several rows group many functions) |
| UI-UX-Overhaul feature groups (31 groups covering all 138 non-merge commits) | **Present 19 · Partly 8 · Absent 2 · N/A 2** |
| Places where the API still calls a canonizer-service URL over HTTP | **3**, plus **2** loopback calls to the API itself that were inherited from the service |

---

## Missing (highest risk first)

| # | Item (service) | Branch | Evidence | Risk / effect | Status (M17) |
|---|---|---|---|---|---|
| M1 | **`X-Api-Token` service guard.** `AuthServiceProvider::boot()` `viaRequest('api')` compares header `X-Api-Token` to `env('API_TOKEN')`, and the `auth` route middleware is `App\Http\Middleware\Authenticate`. | UI (`svc-ui/app/Providers/AuthServiceProvider.php:33-41`, `bootstrap/app.php:130-132`, routes `api_v1.php:9,10,29`) | The API has no receiver for `X-Api-Token` anywhere. Its v1 routes use Passport instead: `routes/api.php:237,238,253` `->middleware('auth:api')`, with `config/auth.php:44-47` `api` → `passport`. The API's own senders still send `X-Api-Token`: `app/Jobs/CanonizerService.php:94`, `app/Jobs/TimelineJob.php:90`, `app/Http/Controllers/TopicController.php:2748`. | **High.** If `CS_APP_URL` is pointed at the API, every tree/timeline update job is rejected (no Passport token). If it still points at the old Lumen service, the old service is still doing the work. See "Still calls the old service". | Done, M5 (`6f8201b7`) |
| M2 | **Bot (AI agent) score exclusion.** `exclude_bots` on `tree/get` and `topic/getAll`, command `tree:bot:all` (`CreateBotExcludedTopicTreeCommand`), `Helpers::getBotNickNameIds()`, `CampService::adjustSupportPointForBots()`, `*_excl_bots` Mongo fields, validation rules. | UI only, `0b3d054` (2026-06-22) | `grep -ri "exclude_bots\|excl_bots\|tree:bot\|getBotNickNameIds"` over API `app/ routes/ database/` returns nothing. `app/Console/Commands/` has no bot command. | **High** (whole feature absent). Clients that send `exclude_bots=1` get bot-inclusive scores without any error. | Done, M7 (`c6e60f54`) |
| M3 | **`App\Models\SharesAlgorithm`** (service `App\Model\v1\SharesAlgorithm`, table `shares_algo_data`) | both | `app/Services/Api/v1/AlgorithmService.php:7,211,226,232` reference `App\Models\SharesAlgorithm`. No such class exists. The API has `App\Models\ShareAlgorithm` (`app/Models/ShareAlgorithm.php:8`, same table). | **High.** `shares` and `shares_sqrt` throw "class not found" (an `Error`, not caught by `catch (\Exception)`). Both are in the timeline algorithm list (`AlgorithmService.php:24`), so `timeline:all` and event-line updates are affected. | Done, M2 (`1c59bd1b`): `app/Models/ShareAlgorithm.php` |
| M4 | **`curlExecute` used by the `ether` algorithm** (service `UtilHelper::curlExecute`) | both | `AlgorithmService.php:171` calls `\App\Library\Util::curlExecute(...)`. `App\Library\Util` does not exist (`app/Library` holds only `General.php` and `wiki_parser/`). | **Medium-High.** `ether` throws for any nickname whose user has rows in `ether_addresses`. It is in the timeline list. | Done, M2 (`1c59bd1b`) |
| M5 | **Migration `2022_12_26_101337_create_command_histories_table`** | both | `grep -r command_histories api-dev/database` finds nothing. The model is `app/Models/CommandHistory.php:9`. `tree:all`, `timeline:all` and the `remove:*` commands write to it. | **Medium.** Works against the existing shared MySQL. A fresh install, the test DB or a Postgres setup (the README claims dual-DB support) has no table, so those commands fail at their first line. | Done, M2 (`1c59bd1b`) |
| M6 | **CORS allow-list for `/api/v1/*`** (`CorsMiddleware`: `ACCESS_CONTROL_ALLOW_ORIGIN`, falls back to `ACCESS_CONTROL_ALLOW_ORIGIN_SPECIFIC`, `Allow-Credentials: false`) | both | The API has a copy at `app/Http/Middleware/CorsMiddleware.php`, but it is never registered: `bootstrap/app.php:14-20` aliases only `Xss`, `client`, `admin`, and no other file references it. There is no `config/cors.php`. | **Medium.** Unsure: the effective policy is Laravel 11's framework-default `HandleCors` (allow `*` on `api/*`). That would be wider than the service's allow-list. Needs a header check against a running instance. | Done, M6 (`b6423ad8`) |
| M7 | **Env keys the merged code reads but that `.env.example` does not list:** `CS_APP_URL`, `CS_STORE_TREE`, `API_APP_URL`, `API_COMMIT_CHANGE`, `API_AGREE_CHANGE_FOR_LIVE`, `QUEUE_NAME`, `REFERER_URL`, `ETHER_URL`, `ETHER_KEY`, `ACCESS_CONTROL_ALLOW_ORIGIN_SPECIFIC` | UI | Readers: `Jobs/CanonizerService.php:79,82`, `Api/v1/TreeController.php:97,120,154`, `Services/Api/v1/TreeService.php:103`, `TimelineService.php` (`getRootUrl`), `AlgorithmService.php:158-159`. `api-dev/.env.example` has none of these keys. (`PAGE_PER_RECORD` is in the service `.env.example` but nothing reads it.) | **Medium.** If `API_APP_URL` or `API_COMMIT_CHANGE` is unset, `tree/store` posts to `"/"`. If `QUEUE_NAME` is unset, the pending-job check in `TreeController::find` (`:154`) matches `queue IS NULL`. If `REFERER_URL` is unset, links built without a Referer are relative. | Done, M6 (`b6423ad8`): no `CS_APP_URL`/`CS_STORE_*`/`API_APP_URL` left in `app config .env.example` |
| M8 | **OpenAPI docs for the v1 endpoints** (`@OA` annotations: TreeController 49, TopicController 72, TimelineController 34; `public/canonizer_service.html`; "Canonizer Service" server spec) | UI (`dc884c4`, `570e9d2`, `b7d9570`, `8c58105`, `9e0fb4e`, `3a772d7`, `412d602`) | The API's `app/Http/Controllers/Api/v1/*.php` have 0 `@OA` lines. `public/` has only `canonizer_api.html`. `app/Swagger/OpenApiSpec.php` describes "Canonizer API" only. | Low (documentation only). | Done, M8 (`f485f49e`) |
| M9 | **`timeline:score`** (`ScoreupdateTopicTimelineCommand`, commit `9daf585`) | master only (deleted on UI-UX) | Not in `api-dev/app/Console/Commands/`. | Low. The UI-UX branch dropped it on purpose. Listed for completeness. | Won't do: UI-UX deleted it on purpose |
| M10 | **Models `Person` and `SupportInstance`** | both | Not in `app/Models/`. `Person` was used only by `Helpers::getNickNamesByEmail` (the API now uses `DB::table('person')`, `Helpers.php`) and by the bot feature (M2). `SupportInstance` appeared only in an unused relation (`TopicSupport.php:39`). | Low (only needed if M2 is ported). | Open: no `Person`/`SupportInstance` model in `app/Models` |

---

## Differs (moved, but behaviour changed)

High-risk items first. "Svc" means `svc-prebot` / `svc-ui` (identical for these functions unless stated).

| # | Item | Service behaviour | API `development` behaviour (evidence) | Risk | Status (M17) |
|---|---|---|---|---|---|
| D1 | **`POST /api/v1/timeline/store` → `TimelineService::upsertTimeline`** | Called with `(topic, '', asOf, updateAll, request, message, type, id, old_parent, new_parent, …, url)`. This matches the service signature. | `5ee585fe` reordered the signature to `upsertTimeline($topicNumber, $algorithm, $asOfTime, $message, $type, $id, $old_parent_id, $new_parent_id, $topic_name, $camp_num, $camp_name, $updateAll=0, $request=[], …)` (`Services/Api/v1/TimelineService.php:50`). The controller still passes the **old order** (`Http/Controllers/Api/v1/TimelineController.php:66`). Result: `message`←updateAll, `type`←Request object, `id`←message, `old_parent_id`←type, `new_parent_id`←id, `topic_name`←old_parent_id, `camp_num`←new_parent_id, `updateAll`←"". `timeline:all` (`CreateTopicTimelineCommand.php:125`) uses the new order correctly. | **High.** Every event-line entry written through the API endpoint (`TimelineJob` → `CS_STORE_TIMELINE`) stores shifted fields and recomputes all 20 algorithms. | Done, M2 (`1c59bd1b`) |
| D2 | **Religion and political score algorithms** (`PhD`, `christian`, `secular`, `mormon`, `uu`, `atheist`, `transhumanist`, `united_utah`, `republican`, `forward_party`, `democrat`, `utah_forward_party`) | `CampService::campCount(...)` through the global Lumen facade alias. | `Services/Api/v1/AlgorithmService.php:56,70,76,86,92,101,119,125,131,136,142,279` call `CampService::campCount(...)`. Inside `namespace App\Services\Api\v1` that resolves to the concrete class (the file imports only `CampServiceFacade`, line 11). `campCount` is non-static (`CampService.php:477`), so PHP 8 throws `Error: Non-static method … cannot be called statically`. `prepareCamp*` catch only `\Exception`. | **High.** `timeline:all` and `/timeline/store` iterate all 20 algorithms and die at `PhD` for any topic with support. `tree/get` and `topic/getAll` with one of these algorithms return 500. Only `blind_popularity`, `mind_experts`, `computer_science_experts` (the tree cache list) and `sandy_city*` work. | Done, M2 (`1c59bd1b`) |
| D3 | **Support tree totals and order** (`CampService::getSupportTree` / `traverseChildTree`) | Uses `CampService::sumTranversedArraySupportCount()`, which recurses on `delegates` and adds delegate scores, then `sortTraversedSupportCountTreeArray()` (score desc). These four helpers are listed as missing in the API. | Uses `TopicSupport::sumTranversedArraySupportCountP($array)` (`CampService.php:815`). That function reads `$array['children']` unconditionally (`Models/TopicSupport.php:188`), and support nodes have no `children` key. Under Laravel's error handler the "Undefined array key" warning becomes an `ErrorException`, which `getSupportTree`'s `catch (\Exception) { return []; }` (`:817-819`) swallows. `traverseChildTree` returns `array_values` without sorting (`:850`). | **High (very likely; confirm with one `tree/get` on a topic with supporters).** `support_tree` comes back `[]` for every camp with supporters, in both freshly generated Mongo trees and the MySQL path. That also hides `camp_leader` and delegate data. Even if no exception were thrown, delegates would not be summed and supporters would not be sorted. | Done, M3 (`dbdc5b0a`) |
| D4 | **Camp children as of a date** (`campChildrens`, `prepareCampTree`, `prepareCampTimeline`, `traverseCamp*`) | `prepareCampTree` and `prepareCampTimeline` load the as-of (or review) camp set into `sessionTempArray["topic-child-{topic}"]`. `campChildrens` filters that set, and child titles come from `getLiveCamp(... asOf)`. | `campChildrens` (`CampService.php:54-71`) queries `camp` where `go_live_time <= time()` and `grace_period = 0`, ignoring `$asOfTime` and `asOf=review`, with `groupBy('camp_num')` and no aggregate (arbitrary row). `prepareCampTimeline` (`:419-442`) no longer loads `topic-child` or the support snapshots. Child `title` is now `$child->camp_name` from that row (`:225,463`). | **High.** Trees for `asof=bydate`, `asof=review` and **every historical timeline point** use today's camp structure and names. Camps created later appear in the past, and camps since removed disappear from history. | Done, M3 (`dbdc5b0a`) |
| D5 | **Tree response envelope** (`TreeResource`) | `{"data":…, "code":200, "success":true}`. An error from `TreeService` (`["code"=>401,…]`) is passed through. | `{"status_code":200,"message":"Success","data":…,"error":null}`. No `code` or `success` keys (`Http/Resources/TreeResource.php:22-45`). The 401 pass-through now checks `status_code` (`:18`), but `TreeService` still returned `code` (`TreeService.php:142,172` before Build 2 M4), so errors come back as a 200 "Success". | **Medium-High.** `Jobs/CanonizerService.php:110-111` reads `['success']` and `['code']`. Against the API endpoint that would throw "Undefined array key" in the job. Front-end callers that check `code`/`success` break. | **Done** (Build 2 M4): internal fix, see the Build 2 M4 section |
| D6 | **`POST /api/v1/timeline/get` response** (`TimelineController::find` + `TimelineResource`) | `data` = the timeline document with `_id`, `topic_id`, `algorithm_id`, `created_at`, `updated_at` removed. `store` passes a 401 through. | `data` = `{topic_name, timeline:[{as_of_date,event}], …all raw fields incl. _id}` (`Http/Resources/TimelineResource.php:17-54`). The strip loop was removed (`TimelineController.php:74-99`). The 401 pass-through in the resource was removed. | Medium (response shape change for the front end). | **Needs decision** (Build 2 M4) |
| D7 | **`topic/getAll` and `remove-sandbox-tree` errors** (`TopicRequest`, `TopicResource`) | `TopicRequest::errorResponse` returns `{status_code:422, message, data:null, errors:{message, errors}}`. `TopicResource` uses `errors:{message, errors}`. | `TopicRequest` has no custom formatter (Laravel default `{message, errors}`), `Http/Requests/TopicRequest.php`. `TopicResource` uses `error:` instead of `errors:{…}`. `namespace_id` is now `nullable|integer`. | Low-Medium. | **Needs decision** (Build 2 M4) |
| D8 | **`namespace_id: ""` ("all namespaces") on `topic/getAll`** | Lumen keeps `""`, and the Mongo path skips the namespace match (`TopicRepository` `if ($namespaceId !== '')`). | Laravel 11's default `ConvertEmptyStringsToNull` turns `""` into `null`. The controller test `!== ""` then casts it to `0` (`Api/v1/TopicController.php:31`), and the Mongo path matches `namespace_id = 0` (`Repository/Topic/TopicRepository.php:59-64`). | **Medium, unsure.** It depends on the global middleware (not overridden in `bootstrap/app.php`) and on whether the front end sends `""`. | **Needs decision** (Build 2 M4) |
| D9 | **Supporter link** `Nickname::getNickNameLink` | `/user/supports/{id}?topicnum=…&campnum=…&namespace=…` | `/user/supports/{id}?canon={namespace}` (`Models/Nickname.php:124`). The API's own pre-existing version was kept. | Low-Medium (`nick_name_link` in support trees changes). | **Needs decision** (Build 2 M4) |
| D10 | **Tree `topic_tags`** `TopicTag::getRelatedTagIds` | Tags for the **live topic record id** (`where('topic_id', $liveTopic->id)`). | Tags by `topic_num` across all topic records (`Models/TopicTag.php:60-63`). | Unsure: depends on whether `topics_tags` keeps rows for superseded topic records. | **Needs decision** (Build 2 M4) |
| D11 | **`getLiveCamp(asOf='bydate')`** | Does not filter `objector_nick_id` for `bydate`. | Always filters `objector_nick_id IS NULL` (`CampService.php:28-44`). | Low (arguably a fix). | Open |
| D12 | **Browse statements** `Statement::getLiveStatementsByTopics` | No draft filter. | Adds `->where('is_draft', 0)` (`Models/Statement.php:368`). | Low (likely intended). | Open (likely intended) |
| D13 | **Error handling.** Typed `Camp*Exception` / `ShareAlgorithmException` replaced by `\Exception`, and some errors swallowed. | Throws `CampTreeException`, `CampURLException` and others. | `getSupportTree`→`[]`, `getTopicCampSubscriptions`→`[]`, `getTopicCampUrl`/`getSeoBasedUrlPortion` → plain fallback URL, `getReviewCamp`→`null` (`CampService.php:684-748, 750-820, 852-866`). | Low on its own, but it hides D3. | **Done** (logging, Build 2 M4); typed exceptions **Needs decision** |
| D14 | **`GET /api/v1/tree/all`, `/timeline/all`, `/timeline/adding-specific-topic/{t}/{a}`** | `ini_set('max_execution_time', 3000)`, then `dd()` with the elapsed time. No auth. | JSON message only. No `max_execution_time` override (`routes/api.php:240-262`). Still unauthenticated. | Low-Medium. A full regeneration over HTTP will likely hit the default PHP time limit. Unauthenticated full regeneration remains, as before. | Done (build 2 M2): `auth.service.admin` — `X-Api-Token` or an admin user only; ordinary users get 403. Time limit not changed. |
| D15 | **View counting** (`IncreaseTopicViewCountListener`) | Ran synchronously (`QUEUE_CONNECTION=sync`). | `ShouldQueue` on `env('CAMP_VIEWS_QUEUE','camp-views-count')` (`Listeners/IncreaseTopicViewCountListener.php:11-36`). Restored in `0b7fefd9` and wired at `Providers/EventServiceProvider.php:112`. | Low. Needs a worker on that queue. | Done, build 2 M1: arrived with merge `617d89b8`; registered once and queued on `CAMP_VIEWS_QUEUE` (`tests/TopicViewCountListenerTest.php`) |
| D16 | **`POST /api/v1/tree/store`, `/timeline/store`, `/tree/remove-sandbox-tree` auth** | UI: `auth` (X-Api-Token). master: no auth on `store`. | `auth:api` Passport (`routes/api.php:237,238,253`). | **High.** Same root cause as M1, counted once here for the routes. | Done, M5 (`6f8201b7`) |
| D17 | **Tree node shape** | Root and child nodes without `level`/`camp_name`. | Adds `level` and `camp_name` (`CampService.php:171,173,223,225`). | Low (additive). | Open (additive, no change planned) |
| D18 | **`getMindExpertScoreMultiplier` cache key** | Key includes `asOfTime` only when `$_REQUEST['asof']=='bydate'`. | Always keyed by `$asOfTime` (`CampService.php:635`). | Low (more cache entries, arguably more correct). | Open |

---

## Service UI-UX-Overhaul changes not in the API

`git log origin/master..origin/UI-UX-Overhaul` has 138 non-merge commits, grouped by feature or ticket below. For each commit, the added lines that survive on the branch tip were searched for in the mapped API file. Every group marked Partly or Absent was then read by hand.

| # | Feature / ticket | Commits | Status in API `development` | Evidence | Status (M17) |
|---|---|---|---|---|---|
| 1 | Exclude AI-agent (bot) support from scoring | `0b3d054` | **Absent** | 4/92 surviving lines found, all incidental. See M2. | Done, M7 (`c6e60f54`) |
| 2 | Swagger / OpenAPI docs for Tree, Topic, Timeline | `dc884c4` `570e9d2` `b7d9570` `8c58105` `9e0fb4e` `3a772d7` `412d602` | **Absent** (for v1) | See M8. | Done, M8 (`f485f49e`) |
| 3 | Event line / timeline generation (history builders, URLs, objected events, duplicates, delegated nicknames, old topic names, algorithm list) | `46db2ab` `eba4381` `f8332f3` `175bfd4` `1e57454` `52acd1c` `0de9b64` `c8de714` `9baa935` `d961d7d` `a7d6f50` `7abfea9` `c6958da` `2a9d0fc` `911ef86` `b758eb1` `410dcfb` `3f7b02b` `73a6708` `e3c0c18` `0587613` | **Partly** | Code present: `Console/Commands/CreateTopicTimelineCommand.php:148,196,319,376` (identical history builders) and `Services/Api/v1/TimelineService.php`. At runtime it is broken by D1 (store argument order), D2 (12 algorithms throw), M3/M4 (shares, ether) and D4 (historical points use current camps). | Open |
| 4 | Add more algorithms and cache all algorithms in Mongo (`can-246`, `utah_forward_party`) | `f7aea97` `d49efb1` `0b75e02` | **Partly** | The list is present (`AlgorithmService.php:24`, `utah_forward_party` at `:277-280`). The algorithms themselves are broken by D2, M3 and M4. | Open |
| 5 | `camp_leader` in the support tree | `b680263` `4f46fb3` | **Partly** | Present at `CampService.php:781,845`, but the support tree is very likely emptied by D3. | Done, M3 (`dbdc5b0a`): D3 fixed, support tree filled |
| 6 | Topic tags stored in the Mongo tree | `347d7b2` | **Partly** | `topic_tags` key present (`CampService.php:190`). Lookup semantics differ (D10). | Open (depends on D10) |
| 7 | Validation responses / 404 for unknown topic | `8ce25a4` `0a87be5` `6d473cc` `5bb8950` `71b8240` `8bfd5c3` `2c3b6d9` | **Partly** | Present for `TreeStoreRequest` (`Http/Requests/TreeStoreRequest.php:54-77`). `TopicRequest` custom envelope absent (D7). New validation uses 400 + `ErrorResource` (Build 2 M3). | Partly done (Build 2 M3); D7 open in M4 |
| 8 | Auth on the store APIs | `b3e2e02` (tree), `8562fd8` (timeline) | **Partly** | Routes are protected, but with Passport, not the `X-Api-Token` the callers send (M1/D16). | Done, M5 (`6f8201b7`) |
| 9 | Sandbox tree/timeline cache removal endpoint | `c36fece` `dd20035` `fbb6f36` | **Partly** | Route and controller present (`routes/api.php:238`, `Api/v1/TopicController.php:135-150`). Auth differs (D16). | Open |
| 10 | Store-time live/commit handling (24 h jobs, job order, hierarchy before commit, camp number, `is_valid_as_of_time`) | `56aba2d` `de7d425` `a0e4d7d` `d86681a` `f443e0b` `2f8d80d` `bbf18c7` `62fe320` `7a1bacd` `7fe1508` | **Partly** | Logic present (`Api/v1/TreeController.php:28-131`, `:195-200`). It still works by HTTP loopback to `API_APP_URL` (see "Still calls"), and its env keys are undocumented (M7). | Open |
| 11 | MongoDB driver move to `MongoDB\Laravel` | `11b0c8c` `accbab3` `0386c52` `4c28040` | Present | `composer.json` `mongodb/laravel-mongodb ^5.0`, `Models/Tree.php:5`, `config/database.php:57-61`. | Done (present before M1) |
| 12 | Bulk fetch on getAll (supporters, counts, tags, statements) | `f5fc506` `ea3e1eb` `72d77a4` `8997fc9` | Present | `Api/v1/TopicController.php:80-84`, `Models/Support.php:935,944`, `Models/Tag.php:46`, `Models/Statement.php:361` (adds `is_draft`, D12). | Done (present before M1) |
| 13 | CAN-SERVICE-1438 supporter data fixes | `34fef0f` `c4b9614` `e06da55` | Present | `Api/v1/TopicController.php:91-101`. | Done (present before M1) |
| 14 | CAN-SERVICE-360 remove API v2 | `d32d606` | Present | No v2 routes or controllers; the v1 refactor is carried over. | Done (present before M1) |
| 15 | CAN-SERVICE-1687 hide user profile; CAN-SERVICE-1703 drop active-tag check | `268b858` `985b6ee` `6b85758` `4e77c8a` | Present / superseded | These touched `Api/v2` only, which `d32d606` later deleted. v1 sends initials only (`TopicController.php:91-95`). `Tag::getTagsByTopicNums` is identical. | Done (present before M1) |
| 16 | Browse page: statement as text | `7059ee7` | Present | `Models/Statement.php:361-383`. | Done (present before M1) |
| 17 | CAN-SERVICE-1604 total supporters count | `ffc3ca6` `f1688e3` `f088797` | Present | `Api/v1/TopicController.php:99,105,113`. | Done (present before M1) |
| 18 | `is_rank_hidden` on getAll and on topic detail | `451681b` `d7da127` | Present | `Api/v1/TopicController.php:117-125`, `Api/v1/TreeController.php:210-216`, `Models/TopicSupport.php` `checkIfAnySupportExists`. | Done (present before M1) |
| 19 | Topic-tag filter on browse (Mongo and DB) | `d6db01e` `48f1c01` `09e3858` | Present | `CampService.php:937-940`, `Repository/Topic/TopicRepository.php:40`. | Done (present before M1) |
| 20 | CAN-SERVICE-1060 browse page API | `7210923` `a90a271` `0bbcbc3` `1407cac` `19fd45f` `d9355d8` `5b6cf34` | Present | `page=browse` handling (`Api/v1/TopicController.php:63-66,84`), `Models/Tag.php`, `TopicTag.php`, `UserTag.php`. | Done (present before M1) |
| 21 | CAN-SERVICE-1020 topic/camp view tracking | `7596038` `b8fa152` `860d64f` `3e32c10` `e32fa45` `e042823` | Present (restored in `0b7fefd9`) | `Api/v1/TreeController.php:205-209`, `Events/IncreaseTopicViewCountEvent.php`, `Listeners/IncreaseTopicViewCountListener.php` (queued, D15). | Done (present before M1) |
| 22 | Remove Mongo trees whose topic no longer exists | `64794e3` `b6a6025` | Present | `Console/Commands/RemoveDbNonExistingTopicInMongo.php`. Not scheduled in either repo. | Done (present before M1) |
| 23 | getAll query fixes: duplicates, sort, archive, special characters, same response for Mongo and DB, DB fallback, pagination | `3c78841` `de42b81` `85581fd` `3caad33` `3ebec73` `f21bed7` `ece90d6` `18e7090` `ef2933e` `c80ef42` `b5b7a1b` `afe1d31` `d914280` `53a501c` `d25c6d2` `c4bf854` `1f6d560` | Present | `Repository/Topic/TopicRepository.php` (functions identical apart from `(string)` casts), `CampService.php:912-1000`. | Done (present before M1) |
| 24 | Owner code → `user_id` (CAN-878) | `c139ac8` `d1676de` `491bae8` | Present | `Helpers::getNickNamesByEmail` uses `person.email`→`id`. The API's own `Nickname` model is used. | Done (present before M1) |
| 25 | Collapsed tree camp IDs | `03d26bc` | Present | `Api/v1/TreeController.php:202`. | Done (present before M1) |
| 26 | Timeline URL route for testers | `8562fd8` | Present | `routes/api.php:259-262` (D14). | Done (present before M1) |
| 27 | CreateTopicTreeCommand refactor (Sonar) | `9c975e2` | Present | `Console/Commands/CreateTopicTreeCommand.php`. Only logging differs. | Done (present before M1) |
| 28 | Sonar workflow | `aef52f6` `55f8284` `5c215c9` | Present | The API has its own `.github/workflows/sonar_cube.yml`. | Done (present before M1) |
| 29 | Unit tests (getAll, tree get, validation) | `12bfd38` `7744b43` `b78fd4d` `3385f41` `71b8240` | Present (files only; content not verified, nothing run) | `api-dev/tests/GetAllTopicsApiTest.php`, `TreeGetApiTest.php`, `TreeStoreApiTest.php`, `TimelineGetApiTest.php`. | Done (present before M1) |
| 30 | "Testing by logs" | `988a120` `eaba217` `2ecca65` `8975437` `b297312` `b6a80f5` `d9f6295` `c5a207a` `c6c5687` `f50d2a6` | N/A | No lasting code. `f50d2a6`'s single surviving line is present. | Won't do: no lasting code |
| 31 | Statement model `Str` import; Mongo alias shim in `bootstrap/app.php` | `e22dd37` (+ `0386c52` `4c28040` bootstrap parts) | N/A | Lumen bootstrap; not needed in Laravel 11. | Won't do: Lumen bootstrap only |

---

## Still calls the old service

| # | Where (API `development`) | What it calls | Notes | Status (M17) |
|---|---|---|---|---|
| S1 | `app/Jobs/CanonizerService.php:75-96`. Dispatched from `app/Helpers/Util.php:292,294,317` with `endpointCSStore => env('CS_STORE_TREE')` (`:283,314`) | `POST {CS_APP_URL}/{CS_STORE_TREE}` with header `X-Api-Token` | This is the tree-recompute call after every topic, camp or support change. Neither `CS_APP_URL` nor `CS_STORE_TREE` is in `.env.example`. If it points at the API, it fails on M1/D16 auth and then on D5 (`['success']`/`['code']` missing). | Done, M4 (`f2211b63`) |
| S2 | `app/Jobs/TimelineJob.php:71-92`. Dispatched from `Util::dispatchTimelineJob` (`Util.php:614-675`) at about 20 call sites (TopicController, CampController, Camp model, Helpers/TopicSupport) | `POST {CS_APP_URL}/{CS_STORE_TIMELINE}` with `X-Api-Token`. `.env.example:95` still sets `CS_STORE_TIMELINE=api/v1/timeline/store` | Event-line updates. If they reach the API they hit M1 and then D1/D2. | Done, M4 (`f2211b63`) |
| S3 | `app/Http/Controllers/TopicController.php:2741-2751` (`deleteTopic`, added `7d57e34b`) | `POST {CS_APP_URL}/api/v1/tree/delete` with `X-Api-Token` | No `tree/delete` route exists on **any** service branch or in the API, so this call always fails silently. `restoreTopic` tells admins to "Run tree:all on the canonizer-service" (`:2785`). | Done, build 2 M1: merged `origin/development` (`617d89b8`); `deleteTopic` calls `TreeRepositoryFacade::deleteTreesByTopic`, `restoreTopic` calls `TreeServiceFacade::upsertTree` in-process, message now "Topic restored" (`tests/AdminTopicTreeInProcessTest.php`, `tests/TreeRepositoryDeleteTest.php`) |
| S4 | `app/Http/Controllers/Api/v1/TreeController.php:86-131` (`agreeToChange`, `commitTheChange`) | `POST {API_APP_URL}/{API_AGREE_CHANGE_FOR_LIVE}` and `{API_COMMIT_CHANGE}` with `Authorization: Bearer: {API_TOKEN}` | Loopback HTTP from the merged code into the API's own `canonizer/api/commit/change` and `agree-to-change` routes (`routes/api.php:227-230`, checked at `TopicController.php:527,1492`). Formerly a service→API call. It should now be a direct method call. Env keys are undocumented (M7). | Done, M5 (`6f8201b7`) |
| S5 | `.env.example:95-96` (`CS_STORE_TIMELINE`, `CS_GET_TIMELINE`), `app/Helpers/UtilHelper.php:25` (`CS_CRON_DATE`) | Configuration only | `CS_GET_TIMELINE` is read nowhere. | Done, M6 (`b6423ad8`) for `CS_STORE_TIMELINE`/`CS_GET_TIMELINE`; `CS_CRON_DATE` still read (`UtilHelper.php:25`), a date not a service call |

From the repo alone I can't tell where the deployed `CS_APP_URL` points. Either the old Lumen service is still in the write path for trees and timelines, or (if it points at the API) S1 and S2 fail on auth and response shape. Both outcomes mean the merge is incomplete.

---

## Moved OK (compact)

| Service item | API `development` counterpart |
|---|---|
| `POST /api/v1/tree/get` request handling, Mongo/MySQL selection, pending-job check, `camp_exist`, `is_valid_as_of_time`, rank hidden, view event | `Api/v1/TreeController.php:133-220` (response envelope: D5) |
| `POST /api/v1/topic/getAll` main flow | `Api/v1/TopicController.php:26-132` (except D7, D8, M2) |
| `TopicController@removeCacheSpecificTopics` | `Api/v1/TopicController.php:135-150` |
| `tree:all` | `Console/Commands/CreateTopicTreeCommand.php` (logging only) |
| `truncate:trees` | `Console/Commands/TruncateOldTrees.php` |
| `tree:remove-duplicate` | `Console/Commands/RemoveDuplicateTrees.php` |
| `tree:remove-non-latest` | `Console/Commands/RemoveNonLatestTreesCommand.php` |
| `remove:nonexistingtopics` | `Console/Commands/RemoveDbNonExistingTopicInMongo.php` |
| `timeline:all` (command code) | `Console/Commands/CreateTopicTimelineCommand.php` (runtime affected by D2, D4, M3, M4) |
| Schedule `tree:remove-non-latest` daily | `bootstrap/app.php:23` |
| Console auto-registration (Lumen `$commands`) | Laravel 11 auto-discovers `app/Console/Commands` |
| Event `IncreaseTopicViewCountEvent` | `Events/IncreaseTopicViewCountEvent.php` (listener: D15) |
| Jobs | The service had only `ExampleJob`; nothing to port |
| `TreeService` (`prepareMongoArr`, `getConditions`, `upsertTree`, `getTopicTreeFromMysql`, `getRootUrl`) | `Services/Api/v1/TreeService.php` |
| `TopicService` (all 9 functions) | `Services/Api/v1/TopicService.php` |
| `TimelineService` (`prepareMongoArr`, `getConditions`, `getRootUrl[History]`, `array_single_dimensional`, `getTimelineUrl`, `replaceSpecialCharacters`, `getTopicConditions`) | `Services/Api/v1/TimelineService.php` (the service's unused `getTopicTreeFromMysql` was dropped) |
| `CampService` scoring: `getCamptSupportCount`, `getCampAndNickNameWiseSupportTree`, `delegateSupportTree`, `getDelegatesScore`, `getDelegatesFullScore` | `Services/Api/v1/CampService.php:73-106, 267-417, 881-910` |
| `CampService` expert/count: `campTreeCount`, `campCount`, `getExpertCamp`, `mindExpertsNonSpecial`, `getMindExpertScoreMultiplier` | `CampService.php:477-680` (D18) |
| `CampService` misc: `getAllAgreementTopicCamps`, `getTopicCampSubscriptions`, `changeArrayExplicity`, `getCampCreatedDate`, `getReviewCamp`, `getTopicCampUrl`, `getSeoBasedUrlPortion` | `CampService.php` (D13 for error paths) |
| `AlgorithmService`: `getAlgorithmKeyList`, `getCacheAlgorithms`, `blind_popularity`, `mind_experts`, `computer_science_experts`, `sandy_city*` | `Services/Api/v1/AlgorithmService.php` (others: D2, M3, M4) |
| `TreeRepository` (`createTree`, `upsertTree`, `findLatestTree`, `findTree`) | `Repository/Tree/TreeRepository.php` (logging only) |
| `TimelineRepository` (all) | `Repository/Timeline/TimelineRepository.php` (identical) |
| `TopicRepository` (`getTopicsWithPagination`, `getTopicsWithPaginationWithFilter`, `getTotalTopics`, `filterEmptyMongoStages`, `escapeSpecialCharacters`) | `Repository/Topic/TopicRepository.php` (UI-UX dropped `getTotalTopicsWithFilter`, unused) |
| `UtilHelper` (all 6) | `Helpers/UtilHelper.php` (identical) |
| `DateTimeHelper::getAsOfDate` and `DateTimeHelperFacade` | `Helpers/DateTimeHelper.php`, used via `new DateTimeHelper()` |
| `Helpers` (`getStartOfTheDay`, `getNickNamesByEmail`, `renderParentsCampTree`, `getCampViewsByDate`) | `Helpers/Helpers.php` |
| Service and repository facades (Lumen aliases) | `Facades/Services/*`, `Facades/Repositories/*`, `Facades/Helpers/UtilHelperFacade.php`, `Providers/ServiceServiceProvider.php`, `RepositoryServiceProvider.php` |
| `TreeStoreRequest` (rules, 404 envelope), `TimelineStoreRequest`, `RemoveTopicsRequest` | `Http/Requests/*` (without `exclude_bots`, M2) |
| Mongo models `Tree`, `Timeline` | `Models/Tree.php`, `Models/Timeline.php` |
| `TopicView`, `Tag`, `UserTag`, `CommandHistory`, `CampSubscription`, `EtherAddresses`, `Namespaces` | `app/Models/*` (CommandHistory migration: M5) |
| `Support::getSupportersByTopicIds`, `getSupporterCountsByTopicIds`; `Tag::getTagsByTopicNums`; `TopicSupport::checkIfAnySupportExists`; `Nickname::getUserByNickName` | Identical in `app/Models/*` |
| Mongo connection config (`MONGODB_DSN`, `MONGODB_DB`) | `config/database.php:57-61` |
| Exception handler `dontReport` list | `bootstrap/app.php:25-37` (`920811e9`) |
| `AgreementCampsException` | `Exceptions/Camp/AgreementCampsException.php` (identical) |

---

### Notes on certainty

- Not runtime-verified (no code was run): D3 depends on Laravel converting the undefined-key warning into an exception, which is the default `HandleExceptions` behaviour. D8 depends on Laravel 11's default global middleware. M6 depends on the framework-default CORS config.
- D1, D2, M3 and M4 are statically certain: wrong argument order, a static call to an instance method, and references to classes that do not exist.
- The model methods missing from API `Camp`, `Topic`, `Algorithm`, `Nickname`, `Statement`, `Support` and `TopicSupport` (for example `Camp::campTree`, `TopicSupport::topicSupportTree`, `Algorithm::get_mind_expert_score_multiplier`) were checked. Nothing in the ported v1 code calls them; they were legacy 2.0 model code in the service too. They are not counted as missing.

---

## Milestone 9: Elasticsearch review (2026-12-06)

### Merged ES fixes (`fc941cf8`, `ec00eebb`, `da759231`, `c810ef77`, via merge `1534b5bb`)
- `tests/ElasticSearchFixTest.php` passes (12 tests). `app/Models/Search.php` aggregates on `type.keyword`.
- The ES client package was missing on this branch (`elasticsearch/elasticsearch` removed in `7775781e`), so `new ElasticSearch()` would fatal outside testing. Restored as `^8.10` (same as UI-UX-Overhaul).
- Neither index mapping had a `type.keyword` sub-field, so `type_counts` was empty on any index this app created. Fixed in the shared definition.

### `cba3867c` review against development `ed092763` — decision: **keep all of it, no reverts**
| Hunk | Finding | Decision |
|---|---|---|
| `ElasticSearch` constructor (basic auth only when a username is set) | Byte-identical to `ed092763` (diffed lines 12-26). | Keep |
| `ElasticSearch::ingestData` try/catch + log | Only catches and logs; testing short-circuit unchanged. | Keep |
| `ProfileController::getUserTags` try/catch | Logs and rethrows; response unchanged. | Keep |
| `GET get-user-tags`, `POST save-user-tags` (`routes/api.php:141-142`) | Inside the `auth:api` group (`routes/api.php:118`, closed at `:209`). Not on development, so no duplicate route. | Keep |

### One index definition and cron-safe import
- `App\Services\Search\ElasticIndexDefinition::create()` is the only mapping. `ElasticSearch::ensureIndexExists()` and `elasticsearch:import` both use it (`is_archive: boolean`, `breadcrumb_data: text`, `type` keyword with `keyword` sub-field; the old nested `breadcrumb` is gone).
- `elasticsearch:import {--force}`: non-blocking `flock` on `storage/framework/elasticsearch_import.lock` (no `posix_kill` needed; the OS releases it if the process dies), skips when the index has documents unless `--force`, aborts before deleting anything when `sp_sync_data_to_elasticsearch` returns 0 rows, exits 1 on failure.
- **Deploy note:** existing indexes keep their old mapping until `php artisan elasticsearch:import --force` runs once.
- Limit: the lock is per host; two hosts sharing one cluster can still run concurrently.
- Not done: scheduling the import; moving the ES `env()` reads to `config/services.php` (D-003) — left for hardening.

## Build 3 M1: raw SQL audit (2026-12-12)

`POST /api/v3/search-filter` (`type=nickname`) pasted `nick_ids` into SQL text. Fixed: `SearchFilterRequest` adds `'nick_ids.*' => 'integer'` (400 envelope, D-049), and `Search::advanceTopicFilterByNickname` uses a bound `joinSub(...)->whereIn(...)`; both nickname filters cast ids with `intval`. Test: `tests/SearchFilterNickIdsValidationTest.php` (failed first: 500 with a MySQL syntax error from the payload).
Behaviour change: `type=nickname` with no `nick_ids` used to build `IN ()` (500); it now returns 200 with empty lists.

Method: grep of `app/` for `DB::raw|whereRaw|selectRaw|orderByRaw|havingRaw|DB::select|DB::statement` with `$var`, concatenation or `implode`. Lines that pass `?` bindings are left out. Only the hits marked "traced" had their input followed to a route; the rest were classified by the variable's name and nearby code, so re-check them before relying on the risk.

| file:line | Input source | Route | Risk | Status |
|---|---|---|---|---|
| `app/Models/Search.php:206-216` | request `nick_ids` (traced) | `POST v3/search-filter` (no auth) | Critical | **Fixed (Build 3 M1)** |
| `app/Models/Nickname.php:283`, used at `:304-305` | `$_REQUEST['namespace']` overrides the argument, then pasted into `DB::select` at `:310` (traced) | any request that triggers supporter notifications: `Util.php:389`, `CampForum.php:63`, `:336`, `GetPushNotificationToSupporter.php:48`, `NotifySupportersListner.php:89` | High | **Fixed (Build 4 M1)**: override kept, cast to int, all values bound. `tests/NicknameRawSqlBindingTest.php`: `test_support_camp_list_binds_request_namespace`, `test_support_camp_list_union_payload_not_in_sql`, `test_support_camp_list_binds_topic_num` |
| `app/Models/Nickname.php:402-403`, run at `:408` | `$namespace` from request `namespace` (`ProfileController.php:709`, traced) | `GET v3/user/supports/{id}` (`routes/api.php:114`, `client` middleware) | High | **Fixed (Build 4 M1)**: namespace cast to int and bound. `tests/NicknameRawSqlBindingTest.php`: `test_nickname_supported_camp_list_binds_namespace_argument`, `test_bound_queries_have_no_literal_values`, `test_user_supports_rejects_non_integer_namespace`, `test_user_supports_owner_success_response_unchanged` |
| `app/Models/Nickname.php:285-286`, `:384-385` | `asofdate` via `strtotime` → int | same as above | Low (int after `strtotime`) | **Fixed (Build 4 M1)**: as-of time cast to int and bound (every occurrence). `tests/NicknameRawSqlBindingTest.php`: `test_bound_queries_have_no_literal_values` |
| `app/Helpers/TopicSupport.php:716`, `:721` | `$id` route parameter of `user/all-supported-camps/{id}` (`ProfileController.php:633-639`, traced); only gated by `User::getUserById($id)`, which MySQL may match with a loose string | `GET v3/user/all-supported-camps/{id}` (`client`) | Medium (data leak: `5 OR 1=1` evaluated to `1` inside the CALL, returning user 1's supports) | **Fixed (Build 4 M2)**: controller returns the 404 `user_not_exist` envelope for a non-digit id; both CALLs bound as `CALL user_support(?, ?)` with int id. `tests/AllSupportedCampsIdBindingTest.php`: `test_non_digit_id_suffix_returns_404_envelope`, `test_or_payload_id_does_not_reach_call`, `test_user_support_call_is_bound_with_int_id`, `test_valid_id_is_not_rejected_by_digit_check`, `test_unknown_numeric_id_still_404`, `test_valid_id_success_shape_unchanged` (skipped, see note below) |
| `app/Helpers/Helpers.php:221`, `:227` | `implode` of nickname ids loaded from DB for the signed-in user | internal values | Low (same implode/IN pattern, values are DB ints, not request input) | Open |
| `app/Helpers/Helpers.php:224`, `:226`, `:229` | `$liveRecord->id`, `time()` | internal | Low | Open |
| `app/Helpers/SupportAndScoreCount.php:39`, `:104`, `:193`, `:267`, `:419`, `:428` (were `:36`, `:101`, `:190`, `:264`, `:414`, `:423`) | request `topic_num`, `camp_num`, `as_of_date`, unvalidated (`SupportController.php:569-572`, `:650-654`) (traced) | `POST v3/support-and-score-count`, `POST v3/camp-total-support-score` (`routes/api.php:121-122`, `client`) | High | **Fixed (Build 4 M3)**: values cast to int at the top of `getSupporterWithScore` / `getCampTotalSupportScore`, all six fragments bound. `tests/RemainingRawSqlBindingTest.php`: `test_support_and_score_count_payload_not_in_sql`, `test_camp_total_support_score_payload_not_in_sql`, `*_success_response_unchanged` |
| `app/Models/Support.php:555` (`:516`, `:527`) | request `topic_num` (`SupportController.php:509`, unvalidated); `user_id` = signed-in user (traced) | `POST v3/topic-support-list` (`routes/api.php:184`, `auth:api`) | High | **Fixed (Build 4 M3)**: `DB::select($query, [(int) $topicNum, (int) $user_id])`. Tests: `test_topic_support_list_payload_not_in_sql`, `test_topic_support_list_success_response_unchanged` |
| `app/Models/Camp.php:384` | request `topic_num` (rule only `required`, `ValidationRules.php:257-261`), `asOfDate` via `strtotime` (`CampController.php:471`) (traced) | `POST v3/camp/all-parent` (`routes/api.php:197`, `auth:api`) | High | **Fixed (Build 4 M3)**: bound `[(int) $topicNum, (int) $asOfDate]`. Tests: `test_camp_all_parent_payload_not_in_sql` (default + bydate), `test_camp_all_parent_success_response_unchanged` |
| `app/Models/Camp.php:1033` (`checkAllLiveCampsInTopic`) | request `topic_num`, no rule (`CampController.php:124`, `ValidationRules.php:211-221`) (traced) | `POST v3/camp/save` (`routes/api.php:196`, `auth:api`) | High | **Fixed (Build 4 M3)**: bound `[(int) $topicnum, time()]`. Tests: `test_camp_save_payload_not_in_sql`, `test_camp_save_duplicate_name_response_unchanged` |
| `app/Models/Camp.php:734` (`getAllLiveCampsInTopic`) | request `topic_num` via `IfTopicCampNameAlreadyExists` (`Camp.php:887`, `CampController.php:1355`; rule only `required`) (traced) | `POST v3/manage-camp` (`routes/api.php:201`, `auth:api`) | High | **Fixed (Build 4 M3)**: bound `[(int) $topicnum, time()]`. Tests: `test_manage_camp_payload_not_in_sql`, `test_manage_camp_duplicate_name_response_unchanged` |
| `app/Models/Camp.php:400` | topic numbers loaded from DB by callers (`Camp.php:797`, `TopicController.php:827-828`); `'default'` filter uses `time()` | internal | Low | Open, unchanged |
| `app/Models/Camp.php:987` | `$support->topic_num` from DB (`Algorithm.php:481`, `:653`) | internal | Low | Open, unchanged |
| `app/Models/Algorithm.php:448-453` (`shareAlgo`) | DB support rows; `date('Y', $asOfTime)` at `:429` throws TypeError on non-numeric text | internal | Low | Open, unchanged |
| `app/Models/Algorithm.php:543`, `:547`, `:554`, `:597`, `:605`, `:625` | `$asOfTime` from `SupportAndScoreCount.php:214` (now int, fix above) or tree paths; `$topicNumber` from DB rows | `support-and-score-count` path (closed by cast) / internal | Low | Open, unchanged (fed ints only after M3) |
| `app/Models/Support.php:107` | `$as_of_time = time()` (`Support.php:103`) | internal | None | Open, unchanged |
| `app/Models/TopicSupport.php:63-66`, `:96-109` | `strtotime($_REQUEST['asofdate'])` → int or `false`; `traverseChildTree` / `traverseTree` have no caller outside their own recursion (dead code, see Build 6 M3 section) | none | None | Traced (dead code, Build 6 M3), unchanged |
| `app/Services/Api/v1/CampService.php:850`, `:915` | parameters typed `int` (`:850`, `:915` signatures) | internal | None | Open, unchanged |
| `app/Services/Api/v1/CampService.php:351`, `:422`, `:567`, `:572`, `:578`, `:657`, `:718`, `:725`, `:745` | reached via `AlgorithmService` (`AlgorithmService.php:39-120`) from `v1/tree/get`: `topic_num` validated `integer` and `(int)` cast (`TreeStoreRequest.php:32/46`, `TreeController.php:38`), `asofdate` `(int)` cast (`TreeService.php:73`); `$condition` is fixed text in `AlgorithmService`. Timeline path (Build 5 M2, traced): `TimelineService.php:109/:113` → `prepareCampTimeline` (`CampService.php:495`, untyped) whose first callees are typed `int` (`loadTopicSupportSnapshot` `:114`, `loadTopicChildren` `:98`, `getCamptSupportCount` `:178`), so non-numeric text throws `TypeError` before SQL. Entry points: `POST v1/timeline/store` (`routes/api.php:275`, `auth.service`): `topic_num` / `asofdate` `(int)` cast (`TimelineController.php:24-25`), algorithm hard-coded `''` (`:36`); `TimelineJob` (internal: model `topic_num`, `time()`, fixed `'blind_popularity'`); `timeline:all` (internal: `$topic->topic_num` DB row, `CreateTopicTimelineCommand.php:116-119`). `$nickNameId` from support rows; `campTreeCount` passes constants (`AlgorithmService.php:39`, `:44`). Test: `tests/TimelineRawSqlTraceTest.php::test_prepare_camp_timeline_rejects_non_int_topic_before_sql` | internal / int-cast / int-typed | None from request | Traced, unchanged |
| `app/Models/Topic.php:382` | `time()` | internal | Low | Open |
| `app/Console/Commands/CreateTopicTimelineCommand.php:150`, `:207`, `:321`, `:378` | traced (Build 5 M2): SQL built at `:150`, `:208`, `:321`, `:378`; `$topic_num` pasted in at `:174`, `:263`, `:273`, `:334`, `:351`, `:390`, `:406` always comes from `$topic->topic_num`, a DB row from the `Topic` query (`:68`/`:71`, passed in at `:116-119`); `$camp['camp_num']` (`:264`, `:274`) from the `Camp` query (`:198-204`). The `topic_num` argument (CLI, `v1/timeline/get` via `TimelineController.php:58`, `v1/timeline/adding-specific-topic` `routes/api.php:297`) only reaches the bound `where` (`:68`) and `(int)` casts (`:103`, `:106`). Test: `tests/TimelineRawSqlTraceTest.php::test_timeline_command_sql_uses_db_topic_num` (argument `<n> OR 1=1` never appears in SQL) | internal (DB rows) | None from request | Traced, unchanged |
| `app/Http/Controllers/Api/v1/TimelineController.php:58`, `routes/api.php:281-299` (not SQL) | was `Artisan::call('timeline:all '.$topicNumber.' '.$algorithm)` (command string); `POST v1/timeline/get` (`routes/api.php:276`) has **no auth middleware**; `adding-specific-topic` is behind `auth.service.admin` | request (`v1/timeline/get` field `algorithm`; admin route params) | Medium | **Fixed (Build 6 M1, see git log):** `timeline/get` now uses `TimelineFindRequest` (`topic_num` `required\|integer`, `algorithm` `Rule::in(AlgorithmService::getAlgorithmKeyList('timeline'))`, 400 ErrorResource envelope) and calls `Artisan::call('timeline:all', ['topic_num' => ..., 'algorithm_id' => ...])`; the `adding-specific-topic` closure requires a `ctype_digit` topic and a strict `in_array` algorithm (else 400 envelope) and passes the same array. Empty/whitespace algorithm can no longer reach the delete-all branch (`CreateTopicTimelineCommand.php:105-106`). Contract change: empty `timeline/get` body returns 400 (was 422). Tests: `tests/TimelineArtisanInjectionTest.php` (8 failed before the fix). **Frontend case:** `../canonizer-3.0-frontend` @ `c073528d4` and `../frontend` @ `b623e9074` both call `timeline/get` only via `getEventLineApi` (`src/components/ComponentPages/TimeLine/index.tsx:46-48`, plus `oldindex.tsx:89` in the first clone), sending `state.filters.filterObject.algorithm` unchanged; no case conversion found by grep. The allowlist is exact-case, so a differently-cased stored `default_algo` would now get 400; not traced beyond that grep. Build 6 M2 follow-up: `$algorithmService->{$algorithm}` on `tree/get` is now **Fixed** too, see the Build 6 M2 section below. |

Build 4 M1 (2026-12-14): the HTTP route `GET v3/user/supports/{id}` was already guarded by `'namespace' => 'integer'` (`app/Http/Request/ValidationRules.php:646-650`, 400 envelope from `ProfileController::getUserSupports`), so the exposed path was the supporter-notification flow, where `$_REQUEST['namespace']` is never validated. Line numbers in the three `Nickname.php` rows refer to the pre-fix file. Visible change: a namespace like `'1 OR 1=1'` now casts to `1` instead of returning supports from every namespace.

Build 4 M2 (2026-12-14): `GET v3/user/all-supported-camps/{id}` now returns the existing 404 `user_not_exist` envelope for a non-digit `{id}` (before: `5abc` gave a 400 with SQL error text, and `5 OR 1=1` returned user 1's supports). `TopicSupport::getAllSupportedCampsByUserId` binds the int id. **Open, pre-existing:** the `user_support` procedure now takes 5 IN parameters (`database/data/user_support_optimized_new.sql`, loaded by `2025_02_14_083118_alter_sp_user_support_add_grpconcat_len.php`; called with 5 at `SupportController.php:1052`). The 2-arg call fails with SQLSTATE 1318, so this endpoint returns 400 for every valid id, both before and after M2 (measured on `mysql_testing`). The shape test skips itself while the procedure has a parameter count other than 2.

Decision (2026-12-14, owner): check the frontend first; add a follow-up milestone only if the endpoint is used. Checked with `git grep -iE 'all-supported|supported-camps|allsupported'` over `*.ts/tsx/js/jsx` in both local frontend clones (`canonizer-3.0-frontend` HEAD `c073528d4`, origin/development `4452de4a9`, origin/UI-UX-Overhaul `a73baa9b0`; `frontend` HEAD `b623e9074`, origin/development `fabc17795`, origin/UI-UX-Overhaul `ca281705e`; origin/master has no JS/TS files). **No caller found.** The frontend uses `get-direct-supported-camps` / `get-delegated-supported-camps` instead (`src/constants/networkConstants.ts`), which reach the 5-arg call in `SupportController.php:1052`. So the endpoint stays as is (secured, still returning 400 for valid ids), with no follow-up milestone. Revisit if a caller appears (e.g. another client or an older deployed frontend).

Build 4 M3 (2026-12-14): every remaining row traced to a route or internal source. Five request-fed endpoints (A-E above) now bind or int-cast `topic_num` / `as_of_date`; payload `1 OR 1=1` failed all six payload tests before the fix (it reached the executed SQL), and the six success-path tests passed both before and after. Visible change: a non-numeric `topic_num` / `as_of_date` now casts to an int (empty or narrow result) instead of a SQL error or a widened query. **Fixed (Build 5 M1):** `Algorithm::{$algorithm}` (`SupportAndScoreCount.php`, `getCampAndNickNameWiseSupportTree` and `delegateSupportTree`) used to call whatever static method the request `algorithm` named (pre-fix, `shareAlgo` returned 200). Now `SupportScoreAlgorithmRequest` (400 ErrorResource envelope, "The given data was invalid.") allowlists `algorithm` against `AlgorithmService::getAlgorithmKeyList('timeline')` on `POST v3/support-and-score-count` and `POST v3/camp-total-support-score`, and a private `assertAllowedAlgorithm()` (strict `in_array`) guards both dispatch sites for internal callers. Tests in `tests/AlgorithmAllowlistTest.php`: `test_support_and_score_count_rejects_unlisted_algorithm`, `test_camp_total_support_score_rejects_unlisted_algorithm`, `test_helper_guard_rejects_unlisted_algorithm`, `test_helper_delegate_guard_rejects_unlisted_algorithm` (all four failed before the fix); `test_truncate_algorithm_rejected_and_tables_unchanged`, `test_missing_algorithm_returns_400`, `test_non_string_algorithm_returns_400` (added after the fix); success tests `test_*_blind_popularity_unchanged` and `test_both_endpoints_christian_unchanged` passed before and after. Contract change on error paths only: unknown/missing `algorithm` now gets 400 "The given data was invalid." instead of 200 / 400-exception / 500. **Traced (dead code, Build 6 M3):** the same `Algorithm::{$algorithm}` dispatch in `app/Models/TopicSupport.php` (`:79` in `traverseChildTree` `:57`, `:120` in `traverseTree` `:93`) has no caller outside the model's own recursion (`:86`, `:146`), so no request value reaches it. Searches and results: see "Build 6 M3: TopicSupport caller trace" at the end of this file.


## Build 3 milestone 2: authorization and tree/get error re-verification (2026-12-13)

All three earlier review findings were **confirmed** by failing-first tests and fixed. Success responses are unchanged.

| Finding | Result | Fix | Tests |
|---|---|---|---|
| Any user can change another user's nickname visibility (`POST v3/update-nick-name/{id}`) | Confirmed: non-owner got 200 and `private` changed | `NicknameController::updateNickName`: non-owner (`nick_name.user_id` ≠ signed-in user) gets 403 `message.error.invalid_data` in the standard envelope | `tests/NicknameOwnershipTest.php`: `test_user_cannot_change_visibility_of_another_users_nickname`, `test_owner_can_update_own_nickname_unchanged` |
| Non-submitter can commit another user's camp/topic change (`POST v3/commit/change`) | Confirmed: topic change committed with 200; camp change reached the commit logic | `TopicController::commitAndNotifyChange`: for `camp`/`topic`, a caller whose nicknames don't include `submitter_nick_id` gets 403. Service calls (`X-Api-Token` or in-process `ChangeLiveService`, D-051) skip the check | `tests/CommitChangeOwnershipTest.php`: `test_other_user_cannot_commit_pending_camp_change`, `test_other_user_cannot_commit_pending_topic_change`, `test_submitter_can_commit_own_topic_change`, `test_in_process_service_commit_still_allowed` |
| `POST v1/tree/get` error response still carries camp data | Confirmed: 401 envelope had `data: [[1 => {camp_views}]]` | `Api/v1/TreeController::find`: any non-200 envelope returns with `data: []` before `camp_views`/`rank_hidden` are added. The view-count event still fires as before. This also applies to the 404 "Tree not found" envelope | `tests/TreeServiceErrorEnvelopeTest.php`: `test_tree_get_error_data_is_empty`; `test_tree_get_error_is_not_reported_as_success` now asserts `data === []` exactly |

Contract change (intended, security): non-owners get `status_code` 403 instead of 200 on these two routes. A non-submitter committing a *statement* still gets 400 "record not found", unchanged.

Found, not fixed (pre-existing, out of scope): a submitter committing their own **camp** change on the single-supporter path gets 400 `Attempt to read property "parent_camp_num" on array`, raised in `TopicController::commitAndNotifyChange` at `Util::getCampByChangeId($filter['campNum'])` (it passes a camp number where a change id is expected). The owner-path tests use a topic for this reason. Needs its own milestone.


## Build 2 milestone 5: Laravel 12 to 13 (2026-12-11)

Checked on Packagist 2026-12-11: `laravel/passport` v13.13.0 (2026-12-07) allows Laravel ^12|^13, so the upgrade is not blocked.

| Package | Before | After |
|---|---|---|
| laravel/framework | ^12.0 (12.77.0) | ^13.0 (13.46.0) |
| laravel/passport | ^12.0 (12.4.3) | ^13.0 |
| laravel/tinker | ^2.9 (2.11.1) | ^3.0 |

Socialite, laravel-mongodb, activitylog, ignition, sail and collision already allowed 13 and were not bumped. `composer update` ran without `COMPOSER_NO_SECURITY_BLOCKING`; `composer audit --locked`: no advisories.

Passport 13 changes:
- `App\Models\User` implements `Laravel\Passport\Contracts\OAuthenticatable`.
- `Passport::$clientUuids = false` in `AuthServiceProvider` (client ids stay integers).
- `CheckClientCredentialsMiddleware` extends `ValidateToken` (was `CheckCredentials`); same 403 responses and testing-only bypass.
- Client secrets are hashed: `PassportClientSeeder` and test fixtures store `Hash::make()`. **Deploy:** back up `oauth_clients`, migrate, then run `php artisan passport:hash` once (irreversible). Decision (person, 2026-12-11): option 1, upgrade with this step and the migration.
- Migration `2026_12_11_000000_add_passport_13_columns_to_oauth_clients_table`: adds nullable `owner_type`/`owner_id`, `redirect_uris`, `grant_types`; makes `redirect` nullable and `personal_access_client`/`password_client` default false, because Passport 13 stops writing those once the new columns exist. Nothing dropped; `oauth_personal_access_clients` is kept but no longer read.
- `createToken()` now needs a saved user: 13 test files changed `User::factory()->make()` to `create()` (test-only; app code always has a saved user).
- Passport #1912 (a client-credentials token resolving a user with the same id): pinned by `PassportUpgradeGuardTest`; holds through `TokenGuard` + `hasGrantType('client_credentials')`.
- Passport's `/oauth/clients` JSON API routes are no longer registered. Not checked against the frontend repo.
- Laravel 13 framework upgrade guide: not read in full; the full suite is the check.

## Build 2 milestone 4: response-shape items D5–D10, D13 (2026-12-11)

No frontend-team decision is recorded in this repo (searched `docs/*.md`, `README.md`). Per the build rules, items that would change a public success shape are **Needs decision** and get no code change. Only internal defects were fixed.

| Item | Status | What was done / options | Recommendation |
|---|---|---|---|
| D5 tree error envelope | **Done** | Both `TreeService` catch blocks (`upsertTree`, `getTopicTreeFromMysql`) now return `{status_code:401, message:"Unauthorized", data:[], error}`, which `TreeResource` passes through. `tree/get` and `tree/store` errors are no longer wrapped as `{status_code:200,"Success"}`; HTTP status stays 200 as in Lumen. `Jobs/CanonizerService` and `Jobs/TimelineJob` `recordResult` treat `status_code >= 400` or legacy `success === false` as Failed and take `status_code ?? code`. Tests: `TreeServiceErrorEnvelopeTest`, `CanonizerServiceJobResultTest`. | — |
| D6 `timeline/get` raw fields | **Needs decision** | A: keep current shape (raw fields incl. `_id`). B: strip `_id`, `topic_id`, `algorithm_id`, `created_at`, `updated_at` as the old service did. C: return only `topic_name` and `timeline`. Related: `TimelineService::upsertTimeline` still returns legacy `code`/`success` on error and `TimelineResource` has no 401 pass-through, so a timeline error may still show as 200 (jobs handle it). | **B** (`_id` is internal; restores old contract). |
| D7 `TopicRequest` error format | **Needs decision** | A: extend `ApiFormRequest` (400 + `{status_code,message,error,data}`, the M3 decision). B: keep Laravel default 422 `{message, errors}`. C: restore old 422 `{status_code, message, data:null, errors:{message, errors}}`. | **A** for consistency with M3, if the frontend does not key on 422. |
| D8 `namespace_id: ""` | **Needs decision** | A: treat `null`/`""` as all namespaces in `TopicController::getAll` (restores Lumen behaviour; response shape unchanged). B: keep, and the frontend omits the key for "all". | **A**. |
| D9 `nick_name_link` | **Needs decision** | A: keep `/user/supports/{id}?canon={ns}`. B: restore `?topicnum=&campnum=&namespace=`. | **A** if the current Next.js route reads `canon` (not checked: frontend repo not read). |
| D10 tree `topic_tags` | **Needs decision** + data check | A: keep lookup by `topic_num`. B: look up by live topic record `id`. Check first whether `topics_tags` has rows for superseded records. | **A** if tags are per topic, not per record. |
| D13 swallowed errors | **Done** (logging) / **Needs decision** (typed exceptions) | `CampService::getTopicCampUrl`, `getSeoBasedUrlPortion`, `getReviewCamp`, `getSupportTree` (`buildSupportTree`), `getTopicCampSubscriptions` now `Log::warning('CampService::<method>: …')` and keep their fallback return values. Test: `CampServiceSwallowedErrorLoggingTest` (covers 3 of 5; `getReviewCamp`/`getTopicCampSubscriptions` only query Eloquent and cannot be forced to throw without DB tricks). Throwing typed `Camp*Exception` would change responses. | Keep fallbacks + logging; do not reintroduce typed exceptions unless the frontend wants error responses. |

## Build 2 milestone 3: input validation, secrets, lock file (2026-12-11)

**Decision: invalid input returns HTTP 400 with the `ErrorResource` envelope** `{status_code: 400, message: "The given data was invalid.", error: {field: [..]}, data: null}`.
- Matches `App\Http\Request\Validate` and the passkey FormRequests; new FormRequests extend `app/Http/Requests/ApiFormRequest.php`.
- **Deviation:** older FormRequests (e.g. `UpdateNicknameRequest`, `TopicRequest`) still return 422. Left as is so their contract does not change.

| Endpoint | Request class | Rules |
|---|---|---|
| `POST v3/search-filter` | `SearchFilterRequest` | `type` required string; `nick_ids` array; `page_number`/`page_size` int ≥1; `score`/`asofdate` numeric (all but `type` nullable) |
| `GET v3/search` | `SearchRequest` | `term`/`type` string; `size` int ≥0; `page` int ≥1 (nullable) |
| `GET v3/notification-list` | `NotificationListRequest` | `per_page` int ≥0; `is_seen` 0/1; `type` string (nullable) |
| `GET v3/global-search-uploaded-files` | `GlobalSearchUploadsRequest` | `query` string ≤255; `date` int (nullable) |
| `GET v3/post/list/{id}`, `GET v3/camps/{id}/restrictions` | `PerPageRequest` | `per_page` int ≥1 (nullable) |

- No enum rules on `type`: unknown values still fall back to the default. Success responses unchanged. Tests: `tests/InputValidationEnvelopeTest.php`.
- Risk: a frontend call sending e.g. `page=abc` or `per_page=0` (post list, restrictions) now gets 400.
- Follow-ups (not validated yet): remaining unvalidated methods in Camp, Profile, Support, Topic and User controllers; `VideoController::getConsensusVideoPodcasts` `sort_by` (no route found).

**Secrets**
- The shared Passport client secret was removed from `resources/lang/en/testSample.php`; tests now generate a random secret. `NoHardcodedSecretsTest` also scans `resources/lang`.
- **A person must rotate:** the AWS key that exists in git history, and the Passport client 2 secret that was in `testSample.php`, anywhere it was ever real. Git history is not rewritten.

**composer.lock:** now tracked (removed from `.gitignore`). Approved upgrades: `laravel/framework` 12.75.0 → 12.77.0 (constraint still `^12.0`, D-014), `mongodb/laravel-mongodb` 5.8.2 → 5.13.1, `predis/predis` 2.4.1 → 3.8.0 (`composer.json` `^2.2` → `^3.0`), plus Symfony/guzzle patch bumps pulled by `-W`. `composer audit --locked`: no advisories (was 17 in 3 packages). Full suite: 622 tests, 0 failures after the update.
- Risk: the test suite does not exercise a live Redis connection, so check predis 3 against Redis on staging before deploying.

## Build 2 milestone 2: service-only routes (2026-12-11)

- `auth.service` (`app/Http/Middleware/AuthenticateApiOrServiceToken.php`) no longer accepts a user's Passport token: only a constant-time `X-Api-Token` match; an empty `API_TOKEN` rejects all (D-032). Applies to `v3/canonizer/api/commit/change`, `v3/canonizer/api/agree-to-change`, `v1/tree/store`, `v1/tree/remove-sandbox-tree`, `v1/timeline/store`.
- New `auth.service.admin` (`AuthenticateServiceTokenOrAdmin`) on `v1/tree/all`, `v1/timeline/all`, `v1/timeline/adding-specific-topic/{t}/{a}`: `X-Api-Token` or an `api`-guard user with `type=admin`. No credentials 401, non-admin 403. Admin access follows the plan's recommendation; the decision was filed and is reversible.
- **Not restricted:** `POST v3/commit/change` and `POST v3/agree-to-change` (`auth:api`). They are the normal user flow (commit limited to the user's own nicknames; a `called_from_service` call still needs the service token in the controller). The Next.js repo is not here, so the assumption that the frontend uses only these two (not `canonizer/api/*`) is unverified.
- Contract risk: any outside caller using a user token on the 8 routes now gets 401/403. Nothing in `app/` calls them over HTTP (`ChangeLiveService` calls in-process). An external `called_from_service` call to `canonizer/api/*` needs both `X-Api-Token` and the controller's bearer token.
- Tests: `tests/ServiceOnlyRouteAuthTest.php`, `tests/V1StoreRouteAuthTest.php` (user token now 401), `tests/ImportCaseTest.php` (exact-case `use App\...` imports; fixed `UpdateNicknameRequest` and removed 6 unused imports of missing classes).

## Milestone 16: routes and auth (2026-12-07)

Generated from `php artisan route:list --json --except-vendor` (APP_ENV=testing). `tests/RouteAuthInventoryTest.php` fails if a POST/PUT/PATCH/DELETE route has none of `auth:api`, `auth.service`, `admin`, `client` and is not on its public list; keep the two in sync.

Changes in M16:
- `POST v3/canonizer/api/commit/change`, `POST v3/canonizer/api/agree-to-change`: now `auth.service` (were public; jobs run in-process since M4/M5, no caller in `app/`).
- `GET v1/tree/all`, `GET v1/timeline/all`, `GET v1/timeline/adding-specific-topic/{topic_num}/{algorithm_id}`: now `auth.service` (Passport token or `X-Api-Token`). Decision: keep `tree:all` / `timeline:all` artisan commands as the normal way to run them.
- `POST v3/embedded-code-tracking`: stays public (embed counter) with `throttle:60,1`.
- `client` middleware bypass (`PASSPORT_BYPASS_CLIENT_CREDENTIALS`) moved to `config('services.passport.bypass_client_credentials')` and honoured only when APP_ENV=testing.
- Not verified: the `admin` group relies on `IsAdmin` with the default guard and has no `auth:api`; admin routes may always reject. Left unchanged.
- Contract risk: a caller still using the five routes above without a token now gets 401. Check the Next.js repo before merging.

| Method | URI | Action | Middleware (auth/throttle) | Public? | Reason |
|---|---|---|---|---|---|
| GET | `api/health` | Closure | throttle:60,1 | yes | health check |
| GET | `api/v1/timeline/adding-specific-topic/{topic_num}/{algorithm_id}` | Closure | auth.service.admin | no | service token or admin (build 2 M2) |
| GET | `api/v1/timeline/all` | Closure | auth.service.admin | no | service token or admin (build 2 M2) |
| POST | `api/v1/timeline/get` | TimelineController@find | - | yes | read over POST |
| POST | `api/v1/timeline/store` | TimelineController@store | auth.service | no | service token only (build 2 M2) |
| POST | `api/v1/topic/getAll` | TopicController@getAll | - | yes | read over POST |
| GET | `api/v1/tree/all` | Closure | auth.service.admin | no | service token or admin (build 2 M2) |
| POST | `api/v1/tree/get` | TreeController@find | - | yes | read over POST |
| POST | `api/v1/tree/remove-sandbox-tree` | TopicController@removeCacheSpecificTopics | auth.service | no | service token only (build 2 M2) |
| POST | `api/v1/tree/store` | TreeController@store | auth.service | no | service token only (build 2 M2) |
| POST | `api/v3/add-email` | ProfileController@addEmail | auth:api | no | auth:api |
| POST | `api/v3/add-folder` | UploadController@addFolder | auth:api | no | auth:api |
| POST | `api/v3/add-nick-name` | NicknameController@addNickName | auth:api | no | auth:api |
| POST | `api/v3/ads` | AdsController@getAds | - | yes | read over POST |
| POST | `api/v3/agree-to-change` | TopicController@agreeToChange | auth:api | no | auth:api |
| GET | `api/v3/ai-agents` | AiAgentController@index | auth:api | no | auth:api |
| GET | `api/v3/ai-agents/{id}` | AiAgentController@show | auth:api | no | auth:api |
| PUT | `api/v3/ai-agents/{id}` | AiAgentController@update | auth:api | no | auth:api |
| DELETE | `api/v3/ai-agents/{id}` | AiAgentController@destroy | auth:api | no | auth:api |
| POST | `api/v3/auth/passkey/login-options` | PasskeyController@loginOptions | throttle:30,1 | yes | passkey login |
| POST | `api/v3/auth/passkey/login-verify` | PasskeyController@loginVerify | throttle:30,1 | yes | passkey login |
| POST | `api/v3/auth/passkey/register-options` | PasskeyController@registerOptions | auth:api | no | auth:api |
| POST | `api/v3/auth/passkey/register-verify` | PasskeyController@registerVerify | auth:api | no | auth:api |
| GET | `api/v3/auth/passkeys` | PasskeyController@index | auth:api | no | auth:api |
| DELETE | `api/v3/auth/passkeys/{id}` | PasskeyController@destroy | auth:api | no | auth:api |
| POST | `api/v3/camp-total-support-score` | SupportController@getCampTotalSupportScore | client | no | client |
| GET | `api/v3/camp/all-about-nickname` | CampController@getAllAboutNickName | auth:api | no | auth:api |
| POST | `api/v3/camp/all-parent` | CampController@getAllParentCamp | auth:api | no | auth:api |
| POST | `api/v3/camp/get-topic-nickname-used` | CampController@getTopicNickNameUsed | auth:api | no | auth:api |
| POST | `api/v3/camp/save` | CampController@store | auth:api | no | auth:api |
| POST | `api/v3/camp/sign` | CampController@signPetition | auth:api | no | auth:api |
| GET | `api/v3/camp/sign/check` | SupportController@checkIfUserAlreadySignCamp | auth:api | no | auth:api |
| POST | `api/v3/camp/subscription` | CampController@campSubscription | auth:api | no | auth:api |
| GET | `api/v3/camp/subscription/list` | CampController@campSubscriptionList | auth:api | no | auth:api |
| POST | `api/v3/camps/{id}/extend-restriction/{user_id}` | CampRestrictionController@extend | auth:api | no | auth:api |
| POST | `api/v3/camps/{id}/lift-restriction/{user_id}` | CampRestrictionController@lift | auth:api | no | auth:api |
| POST | `api/v3/camps/{id}/restrict` | CampRestrictionController@restrict | auth:api | no | auth:api |
| GET | `api/v3/camps/{id}/restriction/logs` | CampRestrictionController@restrictionLogs | auth:api | no | auth:api |
| GET | `api/v3/camps/{id}/restrictions` | CampRestrictionController@index | auth:api | no | auth:api |
| POST | `api/v3/canonizer/api/agree-to-change` | TopicController@agreeToChangeForLiveJob | auth.service | no | auth.service |
| POST | `api/v3/canonizer/api/commit/change` | TopicController@commitAndNotifyChange | auth.service | no | auth.service |
| GET | `api/v3/change-email-request` | ProfileController@changeEmailRequest | auth:api | no | auth:api |
| POST | `api/v3/change-password` | ProfileController@changePassword | auth:api | no | auth:api |
| GET | `api/v3/check-facebook-delete-data-status` | UserController@checkFacebookDataDeletionStatus | - | yes | public read |
| POST | `api/v3/client-token` | UserController@clientToken | - | yes | issues the client token |
| POST | `api/v3/commit/change` | TopicController@commitAndNotifyChange | auth:api | no | auth:api |
| GET | `api/v3/country/list` | UserController@countryList | client | no | client |
| POST | `api/v3/create/user/tags` | TagController@createUserTags | auth:api | no | auth:api |
| POST | `api/v3/delete-camp-newsfeed` | NewsFeedController@deleteNewsFeed | admin | no | admin |
| POST | `api/v3/discard/change` | TopicController@discardChange | auth:api | no | auth:api |
| POST | `api/v3/edit-camp` | CampController@editCampRecord | auth:api | no | auth:api |
| POST | `api/v3/edit-camp-newsfeed` | NewsFeedController@editNewsFeed | admin | no | admin |
| POST | `api/v3/edit-camp-statement` | StatementController@editStatement | auth:api | no | auth:api |
| POST | `api/v3/edit-topic` | TopicController@editTopicRecord | auth:api | no | auth:api |
| POST | `api/v3/emailchange-verify-otp` | ProfileController@emailChangeOtpVerification | auth:api | no | auth:api |
| POST | `api/v3/embedded-code-tracking` | EmbeddedCodeController@createEmbeddedCodeTracking | throttle:60,1 | yes | public embed counter, must be throttled |
| GET | `api/v3/featured-topic` | TopicController@featuredTopic | client | no | client |
| DELETE | `api/v3/file/delete/{id}` | UploadController@FileDelete | auth:api | no | auth:api |
| DELETE | `api/v3/folder/delete/{id}` | UploadController@folderDelete | auth:api | no | auth:api |
| GET | `api/v3/folder/files/{id}` | UploadController@getFolderFiles | auth:api | no | auth:api |
| POST | `api/v3/forgot-password/send-otp` | ForgotPasswordController@sendOtp | client | no | client |
| POST | `api/v3/forgot-password/update` | ForgotPasswordController@updatePassword | client | no | client |
| POST | `api/v3/forgot-password/verify-otp` | ForgotPasswordController@verifyOtp | client | no | client |
| POST | `api/v3/get-activity-log` | ActivityController@getActivityLog | auth:api | no | auth:api |
| GET | `api/v3/get-algorithms` | AlgorithmController@getAll | client | no | client |
| GET | `api/v3/get-all-namespaces` | NamespaceController@getAll | client | no | client |
| POST | `api/v3/get-camp-activity-log` | ActivityController@getCampActivityLog | client | no | client |
| POST | `api/v3/get-camp-breadcrumb` | CampController@getCampBreadCrumb | client | no | client |
| POST | `api/v3/get-camp-history` | CampController@getCampHistory | client | no | client |
| POST | `api/v3/get-camp-newsfeed` | NewsFeedController@getNewsFeed | client | no | client |
| POST | `api/v3/get-camp-record` | CampController@getCampRecord | client | no | client |
| POST | `api/v3/get-camp-statement` | StatementController@getStatement | client | no | client |
| POST | `api/v3/get-change-supporters` | SupportController@getChangeSupporters | client | no | client |
| GET | `api/v3/get-delegated-supported-camps` | SupportController@getDelegatedSupportedCamps | auth:api | no | auth:api |
| GET | `api/v3/get-direct-supported-camps` | SupportController@getDirectSupportedCamps | auth:api | no | auth:api |
| GET | `api/v3/get-languages` | ProfileController@getLanguages | client | no | client |
| GET | `api/v3/get-nick-name-list` | NicknameController@getNickNameList | auth:api | no | auth:api |
| GET | `api/v3/get-nick-support-user/{nick_id}` | NicknameController@getNickSupportUser | client | no | client |
| GET | `api/v3/get-privacy-policy-content` | PrivacyPolicyController@getPrivacyPolicyContent | client | no | client |
| POST | `api/v3/get-sibling-camps` | CampController@getSiblingCamps | client | no | client |
| GET | `api/v3/get-social-media-links` | SocialMediaLinkController@getLinks | client | no | client |
| POST | `api/v3/get-statement-comparison` | StatementController@getStatementComparison | auth:api | no | auth:api |
| POST | `api/v3/get-statement-history` | StatementController@getStatementHistory | client | no | client |
| POST | `api/v3/get-tags-list` | TagController@getTagsList | client | no | client |
| GET | `api/v3/get-terms-and-services-content` | TermAndServicesController@getTermAndServicesContent | client | no | client |
| POST | `api/v3/get-topic-history` | TopicController@getTopicHistory | client | no | client |
| POST | `api/v3/get-topic-record` | TopicController@getTopicRecord | client | no | client |
| GET | `api/v3/get-user-tags` | ProfileController@getUserTags | auth:api | no | auth:api |
| GET | `api/v3/get-whats-new-content` | VideoPodcastController@getNewContent | client | no | client |
| GET | `api/v3/global-search-uploaded-files` | UploadController@getGlobalSearchUploadedFiles | - | yes | public read |
| POST | `api/v3/gravatar` | ProfileController@getGravatar | - | yes | read over POST |
| GET | `api/v3/hot-topic` | TopicController@hotTopic | client | no | client |
| POST | `api/v3/images` | ImageController@getImages | - | yes | read over POST |
| POST | `api/v3/login-as-user` | UserController@loginAsUser | admin | no | admin |
| POST | `api/v3/manage-camp` | CampController@manageCamp | auth:api | no | auth:api |
| POST | `api/v3/manage-topic` | TopicController@manageTopic | auth:api | no | auth:api |
| POST | `api/v3/meta-tags` | MetaTagController@getMetaTags | - | yes | read over POST |
| GET | `api/v3/mobile-carrier` | ProfileController@mobileCarrier | client | no | client |
| PUT | `api/v3/notification-is-read/update/{id}` | NotificationController@updateIsRead | auth:api | no | auth:api |
| GET | `api/v3/notification-list` | NotificationController@notificationList | auth:api | no | auth:api |
| POST | `api/v3/notification/delete/all` | NotificationController@deleteAll | auth:api | no | auth:api |
| POST | `api/v3/notification/read/all` | NotificationController@updateReadAll | auth:api | no | auth:api |
| POST | `api/v3/notify-if-url-not-exist` | NotificationController@notifyIfUrlNotExist | client | no | client |
| POST | `api/v3/parse-camp-statement` | StatementController@parseStatement | client | no | client |
| POST | `api/v3/post-statement-count` | StatementController@postStatementCount | auth:api | no | auth:api |
| POST | `api/v3/post-verify-otp` | UserController@postVerifyOtp | client | no | client |
| DELETE | `api/v3/post/delete/{id}` | ReplyController@deletePost | auth:api | no | auth:api |
| GET | `api/v3/post/list/{id}` | ReplyController@postList | client | no | client |
| POST | `api/v3/post/save` | ReplyController@store | auth:api | no | auth:api |
| PUT | `api/v3/post/update/{id}` | ReplyController@update | auth:api | no | auth:api |
| GET | `api/v3/preferred-topic` | TopicController@preferredTopic | auth:api | no | auth:api |
| POST | `api/v3/register` | UserController@createUser | - | yes | signup |
| POST | `api/v3/save-user-tags` | ProfileController@saveUserTags | auth:api | no | auth:api |
| GET | `api/v3/search` | SearchController@getSearchResults | - | yes | public read |
| POST | `api/v3/search-filter` | SearchController@advanceSearchFilter | - | yes | read over POST |
| POST | `api/v3/send-otp` | ProfileController@sendOtp | auth:api | no | auth:api |
| POST | `api/v3/set-default-nick-name` | NicknameController@setDefaultNickName | auth:api | no | auth:api |
| POST | `api/v3/sitemaps` | SitemapXmlController@index | - | yes | read over POST |
| POST | `api/v3/store-camp-newsfeed` | NewsFeedController@storeNewsFeed | admin | no | admin |
| POST | `api/v3/store-camp-statement` | StatementController@storeStatement | auth:api | no | auth:api |
| POST | `api/v3/support-and-score-count` | SupportController@getCampSupportAndCount | client | no | client |
| POST | `api/v3/support-order/update` | SupportController@updateSupportOrder | auth:api | no | auth:api |
| GET | `api/v3/support-reason-list` | SupportController@getSupportReason | auth:api | no | auth:api |
| POST | `api/v3/support/add` | SupportController@addDirectSupport | auth:api | no | auth:api |
| POST | `api/v3/support/add-delegate` | SupportController@addDelegateSupport | auth:api | no | auth:api |
| GET | `api/v3/support/check` | SupportController@checkIfSupportExist | auth:api | no | auth:api |
| POST | `api/v3/support/remove-delegate` | SupportController@removeDelegateSupport | auth:api | no | auth:api |
| POST | `api/v3/support/update` | SupportController@removeSupport | auth:api | no | auth:api |
| POST | `api/v3/thread/latest5` | ThreadsController@getLatest5Threads | client | no | client |
| GET | `api/v3/thread/list` | ThreadsController@threadList | client | no | client |
| POST | `api/v3/thread/save` | ThreadsController@store | auth:api | no | auth:api |
| PUT | `api/v3/thread/update/{id}` | ThreadsController@update | auth:api | no | auth:api |
| GET | `api/v3/thread/{id}` | ThreadsController@getThreadById | client | no | client |
| POST | `api/v3/topic-support-list` | SupportController@getSupportInTopic | auth:api | no | auth:api |
| POST | `api/v3/topic/save` | TopicController@store | auth:api | no | auth:api |
| POST | `api/v3/update-camp-newsfeed` | NewsFeedController@updateNewsFeed | admin | no | admin |
| POST | `api/v3/update-email` | ProfileController@verifyAndUpdateEmail | auth:api | no | auth:api |
| POST | `api/v3/update-email-request` | ProfileController@updateEmailRequest | auth:api | no | auth:api |
| POST | `api/v3/update-fcm-token` | NotificationController@updateFcmToken | auth:api | no | auth:api |
| POST | `api/v3/update-nick-name/{id}` | NicknameController@UpdateNickName | auth:api | no | auth:api |
| POST | `api/v3/update-profile` | ProfileController@updateProfile | auth:api | no | auth:api |
| POST | `api/v3/update-profile-picture` | ProfileController@updateProfilePicture | auth:api | no | auth:api |
| DELETE | `api/v3/update-profile-picture` | ProfileController@deleteProfilePicture | auth:api | no | auth:api |
| POST | `api/v3/upload-files` | UploadController@uploadFileToS3 | auth:api | no | auth:api |
| GET | `api/v3/uploaded-files` | UploadController@getUploadedFiles | auth:api | no | auth:api |
| GET | `api/v3/user/all-supported-camps/{id}` | ProfileController@getUserSupportedCamps | client | no | client |
| POST | `api/v3/user/deactivate` | UserController@deactivateUser | auth:api | no | auth:api |
| POST | `api/v3/user/login` | UserController@loginUser | - | yes | login |
| GET | `api/v3/user/logout` | UserController@logoutUser | auth:api | no | auth:api |
| POST | `api/v3/user/post-verify-email` | UserController@postVerifyEmail | client | no | client |
| GET | `api/v3/user/profile` | ProfileController@getProfile | auth:api | no | auth:api |
| GET | `api/v3/user/profile/{id}` | ProfileController@getUserProfile | client | no | client |
| POST | `api/v3/user/resend-otp` | UserController@reSendOtp | client | no | client |
| POST | `api/v3/user/resend-otp-verify-email` | UserController@reSendOtpVerifyEmail | client | no | client |
| POST | `api/v3/user/social/callback` | UserController@socialCallback | client | no | client |
| DELETE | `api/v3/user/social/delete/{id}` | UserController@socialDelete | auth:api | no | auth:api |
| GET | `api/v3/user/social/list` | UserController@socialList | auth:api | no | auth:api |
| POST | `api/v3/user/social/login` | UserController@socialLogin | client | no | client |
| POST | `api/v3/user/social/social-link` | UserController@socialLink | auth:api | no | auth:api |
| GET | `api/v3/user/supports/{id}` | ProfileController@getUserSupports | client | no | client |
| GET | `api/v3/users-email` | ProfileController@getAllEmail | auth:api | no | auth:api |
| POST | `api/v3/verify-otp` | ProfileController@verifyOtp | auth:api | no | auth:api |
| GET | `api/v3/videos` | VideoController@getVideos | client | no | client |
| GET | `api/v3/videos/{category}/{categoryId}` | VideoController@getVideosByCategory | client | no | client |

## Build 6 M2: algorithm allowlist before CampService dynamic dispatch (2026-12-15)

| Location | Before | Status |
|---|---|---|
| `app/Services/Api/v1/CampService.php` `getCampAndNickNameWiseSupportTree` / `delegateSupportTree` (`$algorithmService->{$algorithm}`) reached from `POST v1/tree/get` (no auth) | `algorithm` checked only as `required\|string` (`TreeStoreRequest.php:34`); any `AlgorithmService` method name was dispatched: `getCacheAlgorithms` gave 500, `shareAlgo` and `Blind_Popularity` gave 200 | **Fixed.** `tree/get` now uses `TreeFindRequest` (extends `TreeStoreRequest`, `algorithm` `Rule::in(AlgorithmService::getAlgorithmKeyList('timeline'))`, one argument). When the only failure is an unlisted algorithm it returns the **400 ErrorResource envelope** (D-049); all other failures keep the old 422/404 tree envelope. `CampService::assertAllowedAlgorithm()` (strict `in_array`) runs before the `try` of both methods and throws `App\Exceptions\Camp\InvalidAlgorithmException`; `TreeController::find` maps it to the same 400 envelope if it ever reaches the controller. `TreeService` catches are unchanged (D-044): an internal caller that passes an unlisted algorithm gets the existing `status_code 401` envelope with empty data, never 200 "Success". `tree/store` keeps `TreeStoreRequest`. Tests: `tests/CampServiceAlgorithmAllowlistTest.php` (5 failed before the fix: 500/200/200 and 2 missing throws; `blind_popularity` score 2/2 and `christian` 0/0 unchanged). |

- **Contract change:** an unlisted or differently-cased `algorithm` on `tree/get` returns HTTP 400 `{status_code, message, error, data}` (was 200 or 500). Valid values are unchanged.
- **Frontend case:** `../canonizer-3.0-frontend` @ `c073528d4` and `../frontend` @ `b623e9074` both define `GetTree` as `/api/v1/tree/get` (`src/constants/networkConstants.ts:67`); `grep -rnE "algorithm.{0,40}(toLowerCase|toUpperCase)"` over `src/` finds no case conversion. Stored `default_algo` casing was not checked.
- **Open (new, not fixed here):** `POST v1/topic/getAll` validates `algorithm` only as `required|string` (`TopicRequest.php:34`, not re-read in this milestone) and reaches the same CampService methods. The new guard blocks dispatch there, but the error goes through `TopicController::getAll`'s own handling (not read), so the status is unverified. Proposed follow-up: allowlist `algorithm` in its request.

## Build 6 M3: TopicSupport caller trace (2026-12-15)

Row: `Algorithm::{$algorithm}` in `App\Models\TopicSupport::traverseChildTree` (`app/Models/TopicSupport.php:57`, dispatch `:79`) and `traverseTree` (`:93`, dispatch `:120`). **Result: Traced (dead code).** No code changed; the methods are kept (deletion out of scope). Since no request path reaches them, the frontend-casing check does not apply.

| # | Search (run 2026-12-15) | Result |
|---|---|---|
| 1 | `grep -rn 'traverseTree\|traverseChildTree' app routes tests database config bootstrap resources` | Only `TopicSupport.php:57`, `:86`, `:93`, `:146` (definitions + self-recursion). Other hits are the separate instance methods `SupportAndScoreCount.php:97/:108/:131` and `CampService.php:913/:923/:947` (`$this->traverseChildTree`), not TopicSupport callers. |
| 2 | `grep -rn 'Facades\\TopicSupport' app routes tests config bootstrap` | Nothing. The facade `app/Facades/TopicSupport.php:11` (accessor `topicSupport`) is never imported. |
| 3 | `grep -n TopicSupport config/app.php` | Nothing (no alias). |
| 4 | Binding `AppServiceProvider.php:28` (`bind('topicSupport', ...)`); `grep -rn "app(.topicSupport\|resolve(.topicSupport\|new TopicSupport\|TopicSupport::{\|TopicSupport::\$\|'topicSupport'" app routes tests config bootstrap` | Only the binding itself and the facade accessor; no lookup. |
| 5 | `grep -rn "call_user_func\|'traverse" app routes` | Only `UtilHelper.php:81` (`call_user_func_array('dump', ...)`), unrelated. |
| 6 | `grep -rln 'use App\\Models\\TopicSupport' app routes tests` | `AppServiceProvider`, `TopicController`, `TreeController`, `CampService`, `tests/CampTreeCorrectnessTest.php`; with #1 empty for them, none calls a traverse method. Commands, jobs and listeners live under `app/` and are covered by #1. |
| 7 | `git grep -n 'traverseTree\|traverseChildTree' origin/UI-UX-Overhaul -- app routes` | Only `SupportAndScoreCount.php` (its own `traverseChildTree`); nothing to port. |

Background (not a caller here): the old Lumen service called `traverseTree` from its own `getSupportTree`; that path was replaced by `CampService::getSupportTree` / `traverseChildTree` and was not ported (search #1).

Guard: `tests/TopicSupportDeadCodeTraceTest.php` (file scan, no DB) fails if a `traverseTree(`/`traverseChildTree(` call appears outside these files, or if the facade or a `topicSupport` container lookup is used. Limit: it cannot see a method name built from strings (search #5 found none). Failing-first does not apply: no fix was made.
