<p align="center">
    <a href="https://canonizer.com" target="_blank" style="border-width:0;"><img src="https://canonizer-public-file.s3.us-east-2.amazonaws.com/site-images/logo.svg" alt="Canonizer" /></a>
    <br>
    <span style="font-size:12px;">Version: 3.0 (Unified API)</span>
</p>

<p align="center">
    <a href="https://canonizer.com/" target="_blank" style="color: #FFF;">View Demo</a>
    ·
    <a href="https://github.com/the-canonizer/canonizer-3.0-api/issues" target="_blank" style="color: #FFF;">Report Bug</a>
    ·
    <a href="https://github.com/the-canonizer/canonizer-3.0-api/issues" target="_blank" style="color: #FFF;">Request New Feature</a>
</p>

<!-- Table of content -->
# Objective
This project is the unified API backend for Canonizer 3.0, migrated from Lumen to **Laravel 13** and updated for **PHP 8.4**. It consolidates the legacy `canonizer-service` (v1) and the original `canonizer-api` (v3) into a single, high-performance service that manages both MySQL (transactional data) and MongoDB (topic trees/timelines).

<!-- About Project Section -->
# About the Project
A wiki system that solves the critical liabilities of Wikipedia. It solves petty "edit wars" by providing contributors the ability to create and join camps and present their views without having them immediately erased. It also provides ways to standardize definitions and vocabulary, especially important in new fields.

## Key Modernizations
- **Framework**: Migrated from Lumen 8.x to Laravel 13.x (Passport 13, Tinker 3; Build 2 M5, 2026-12-11).
- **PHP Support**: Fully compatible with PHP 8.4 (using `AllowDynamicProperties` and updated type-hinting).
- **Consolidation**: Unified `v1` and `v3` route namespaces into a single application.
- **Dual Database Support**: seamless integration between MySQL and MongoDB.

## Dependent Modules & Services
- **Canonizer Frontend**: Next.js based frontend.
- **Mailtrap**: Email delivery for sandbox environment.
- **SendinBlue**: Email delivery for production environment.
- **Supervisord**: For managing background queues (Topic tree caching, Notifications).

## Architecture & Design
The application follows a Service-Oriented Architecture (SOA), providing RESTful APIs for the frontend. 
- **MySQL**: Primary store for topics, camps, users, and support data.
- **MongoDB**: Optimized store for hierarchical topic trees and timelines.
- **Elasticsearch**: Search index (`elasticsearch:import`).
- **Redis**: Cache and queue backend where configured (`REDIS_*`).

### canonizer-service is retired
The old Lumen `canonizer-service` (v1 tree/timeline API) was merged into this app (PRs #1386-#1399, #1410). The tree and timeline jobs, commit and agree-to-live now run in-process (milestones 4 and 5). Nothing reads `CS_APP_URL`, `CS_STORE_*` or `API_APP_URL` any more; do not set them. (`CS_CRON_DATE` is still read by `app/Helpers/UtilHelper.php:25`; it is a date, not a service URL.)

Please follow the [link](https://drive.google.com/file/d/1ByCvgzlgwuKUcOMG_OAAb2eKnWCN-HXb/view?usp=share_link) for high level architecture and design.

## Application Queuing System
Long-running jobs run on Laravel queues (`QUEUE_CONNECTION`, normally `database` or `redis`). Run one worker for the default queue plus one per named queue below; the queue names are whatever you set in these env keys.

| Env key | What runs on it | Read at |
|---|---|---|
| (default) | everything dispatched without `onQueue` | `QUEUE_CONNECTION` |
| `QUEUE_SERVICE_NAME` | tree jobs (`CanonizerService`), supporter mails | `app/Helpers/Util.php:293,315,404` |
| `DELAY_QUEUE_SERVICE_NAME` | delayed tree jobs (go-live time) | `app/Helpers/Util.php:291` |
| `EVENTLINE_QUEUE_SERVICE_NAME` | timeline jobs (`TimelineJob`) | `app/Helpers/Util.php:641,666` |
| `NOTIFY_SUPPORTER_QUEUE`, `ACTIVITY_LOG_QUEUE`, `CACHE_QUEUE`, `TAG_TOPIC_QUEUE` | notifications, activity log, cache, topic tags | listed in `.env.example` |
| `CAMP_VIEWS_QUEUE` (default `camp-views-count`) | topic/camp view counts (`IncreaseTopicViewCountListener`, `ShouldQueue`) | `app/Listeners/IncreaseTopicViewCountListener.php:11,31-34` |

Example: `php artisan queue:work --queue="$QUEUE_SERVICE_NAME"` (repeat per key, under Supervisord).

View counts: `php artisan queue:work --queue="${CAMP_VIEWS_QUEUE:-camp-views-count}"`. A worker must run on this queue under Supervisord; with `QUEUE_CONNECTION=database` the view jobs otherwise pile up unread and view counts never change.

Notes:
- These queues are read with `env()` in code, not from a config file. The only config entry is `services.canonizer.queue_name` (`QUEUE_NAME`, `config/services.php:40`), which `app/Http/Controllers/Api/v1/TreeController.php:67` uses to check for a pending tree job. Set it to the same value as `QUEUE_SERVICE_NAME`.
- View counts are queued on `CAMP_VIEWS_QUEUE` (default `camp-views-count`), read with `env()` in `viaQueue()`, not from config (audit D15, Done).

## Scheduled and cron commands
The Laravel schedule (`bootstrap/app.php:22-25`) runs only `activitylogs:delete` (daily 00:01) and `tree:remove-non-latest` (daily). Run it with `* * * * * php artisan schedule:run`.

These commands are **not in the Laravel schedule**. Run them from system cron (or by hand) as needed; this repo does not say whether production schedules them:

| Command | What it does |
|---|---|
| `php artisan tree:all {asOfTime?}` | Rebuild every topic tree in MongoDB |
| `php artisan timeline:all {topic_num?} {algorithm_id?}` | Rebuild timelines |
| `php artisan tree:bot:all {asOfTime?} {--topic=*}` | Rebuild trees with AI-agent (bot) support excluded |
| `php artisan elasticsearch:import [--force]` | Import into Elasticsearch. Cron-safe: takes a lock, skips when the index already has documents (use `--force` to rebuild), aborts on zero rows |

Note: `app/Console/Kernel.php:43-46` still holds a Lumen-era `schedule()` method. Laravel 13 uses `bootstrap/app.php`; treat the Kernel one as stale.

<!-- About Setup Section -->
# Getting Started
## Setup Development Environment
### Prerequisites
- **PHP >= 8.4**
    - BCMath, Ctype, Fileinfo, JSON, Mbstring, OpenSSL, PDO, Tokenizer, XML, MongoDB extensions.
- **MySQL >= 8.0**
- **MongoDB >= 6.0**
- **Elasticsearch** (search; the app logs and carries on if it is down)
- **Redis** (optional; cache/queue backend)
- **Git**
- **Composer**

### Installation
1. **Clone the repository**:
    ```sh
    git clone git@github.com:the-canonizer/canonizer-3.0-api.git
    cd canonizer-3.0-api
    ```
2. **Install dependencies**:
    ```sh
    composer install
    ```
3. **Environment Setup**:
    ```sh
    cp .env.example .env
    ```
    Update your `.env` file with MySQL, MongoDB, and Cache settings:
    ```bash
    DB_CONNECTION=mysql
    DB_DATABASE=canonizer3_mono
    
    MONGODB_DSN=mongodb://127.0.0.1:27017
    MONGODB_DB=Canonizer
    
    CACHE_STORE=file # Recommended for local dev
    
    # Testing Environment (optional)
    DB_DATABASE_TEST=canonizer_testing
    ```
4. **Generate App Key**:
    ```sh
    php artisan key:generate
    ```
5. **Run Migrations**:
    ```sh
    php artisan migrate
    ```
6. **Passport keys and clients**:
    ```sh
    php artisan passport:keys
    php artisan db:seed --class=PassportClientSeeder
    ```
    **Deploying the Passport 13 upgrade (from Laravel 12):** client secrets are now stored hashed. (1) Back up `oauth_clients`. (2) Run `php artisan migrate` (adds `owner_*`, `redirect_uris`, `grant_types`; old columns stay). (3) Run `php artisan passport:hash` once; it cannot be undone, and password-grant login fails until it runs. (4) Key files: `oauth-private.key` 0600, `oauth-public.key` 0660 or tighter, or Passport throws. Passport's `/oauth/clients` JSON routes are no longer registered.

    The seeder (`database/seeders/PassportClientSeeder.php`) creates the password-grant client and the client-credentials client. Put their ids/secrets in `PASSPORT_PASSWORD_CLIENT_ID`, `PASSPORT_PASSWORD_CLIENT_SECRET` and `PASSPORT_CLIENT_CREDENTIALS_SECRET`.
7. **Populate Topic Trees (MongoDB)**:
    ```sh
    php artisan tree:all
    ```
8. **Populate Timelines (MongoDB)**:
    ```sh
    php artisan timeline:all
    ```

### Running Locally
You can use Laravel's built-in server or a virtual host:
```sh
php artisan serve
```
Verification endpoint (local): `http://127.0.0.1:8000/api/v3/canonizer/api/get-version`

<!-- Verification Process -->
- **Verification Output**:
    ```json
    { "version": "Laravel 13.x (PHP 8.4.x)" }
    ```

## Contribution
1. **Create Branch**: `git checkout -b feature/your-feature-name`
2. **Commit Changes**: Use clear, descriptive messages.
3. **Pull Latest changes**: `git pull origin development`
4. **Push & PR**: Create a Pull Request on GitHub.

## Run Test Cases
Tests run against a **dedicated test database only**. Never point them at a real one.

1. Create an empty MySQL database for tests (for example `canonizer_testing`).
2. Create a git-ignored `.env.testing` with that database's connection (`DB_HOST`, `DB_PORT`, `DB_TEST_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). `phpunit.xml` sets `DB_CONNECTION=mysql_testing` (`config/database.php:63`).
3. `phpunit.xml` also sets `CACHE_STORE=array` and `MONGODB_DB=canonizer_testing`, so tests use their own MongoDB database (decision D-005). Elasticsearch is optional for tests.
4. Run migrations against the test connection only: `php artisan migrate --env=testing --database=mysql_testing`.
5. Run the suite:
    ```sh
    php vendor/bin/phpunit
    php vendor/bin/phpunit tests/TreeGetApiTest.php
    ```

Do not copy data from a main database into the test database. The baseline and the final comparison are in `docs/test-baseline.md`.

## Environment variables (names only; see `.env.example`)
| Area | Keys |
|---|---|
| App | `APP_NAME` `APP_ENV` `APP_KEY` `APP_DEBUG` `APP_URL` `APP_URL_FRONT_END` `APP_TIMEZONE` `LOG_CHANNEL` `LOG_SLACK_WEBHOOK_URL` `REFERER_URL` |
| MySQL | `DB_CONNECTION` `DB_HOST` `DB_PORT` `DB_DATABASE` `DB_USERNAME` `DB_PASSWORD` (`DB_TEST_DATABASE` for tests) |
| MongoDB | `MONGODB_DSN` `MONGODB_DB` (read in `config/database.php:59-60`; not yet in `.env.example`) |
| Elasticsearch | `ELASTICSEARCH_HOSTS` `ELASTICSEARCH_BASIC_AUTH_USERNAME` `ELASTICSEARCH_BASIC_AUTH_PASSWORD` |
| Redis / cache | `REDIS_HOST` `REDIS_PASSWORD` `REDIS_PORT` `CACHE_STORE` `CACHE_PREFIX` `CACHE_TIMEOUT_IN_SECONDS` `SESSION_DRIVER` `BROADCAST_CONNECTION` |
| Queues | `QUEUE_CONNECTION` `QUEUE_NAME` `QUEUE_SERVICE_NAME` `DELAY_QUEUE_SERVICE_NAME` `EVENTLINE_QUEUE_SERVICE_NAME` `NOTIFY_SUPPORTER_QUEUE` `ACTIVITY_LOG_QUEUE` `CACHE_QUEUE` `TAG_TOPIC_QUEUE` `CAMP_VIEWS_QUEUE` `COMMIT_TIME_DELAY_IN_SECONDS` `LIVE_TIME_DELAY_IN_SECONDS` |
| Passport and auth | `PASSPORT_MASTER_PASSWORD` `PASSPORT_PASSWORD_CLIENT_ID` `PASSPORT_PASSWORD_CLIENT_SECRET` `PASSPORT_CLIENT_CREDENTIALS_SECRET` `PASSPORT_BYPASS_CLIENT_CREDENTIALS` (honoured only when `APP_ENV=testing`); social login `GOOGLE_*` `TWITTER_*` `FACEBOOK_*` `GITHUB_*` `LINKEDIN_*` |
| Service token | `API_TOKEN` (`X-Api-Token` on the v1 store routes; empty rejects all) |
| CORS | `ACCESS_CONTROL_ALLOW_ORIGIN` `ACCESS_CONTROL_ALLOW_ORIGIN_SPECIFIC` |
| Mail / notify | `MAIL_*` `EMAIL_DOMAIN_URL` `EMAILS_FOR_NOTIFY_ADMINISTRATOR` `ADMIN_BCC` `FCM_PROJECT_ID` |
| reCAPTCHA | `RECAPTCHA_SITE_VERIFY_URL` `RECAPTCHA_SECRET_KEY` `RECAPTCHA_ENFORCE` |
| WebAuthn (passkeys) | `WEBAUTHN_RP_ID` `WEBAUTHN_RP_NAME` `WEBAUTHN_ORIGIN` |
| Storage | `AWS_*` `EXISTING_FILE_PATH` `SHORT_CODE_BASE_PATH` |
| Other | `ETHER_URL` `ETHER_KEY` (ether algorithm) `API_OPEN_AI` `CS_CRON_DATE` |

## Security notes
- **Rotate by hand:** an AWS key exists in this repository's git history, and a Passport client secret (client 2) was committed in `resources/lang/en/testSample.php` until Build 2 M3. A person must rotate both wherever they were real. Do not rewrite git history.
- Secrets come from env only; `tests/NoHardcodedSecretsTest.php` scans `app`, `config`, `routes`, `database` and `resources/lang`.
- Invalid input on newly validated endpoints returns 400 with `{status_code, message, error, data}` (see `docs/consolidation-audit.md`, Build 2 M3).

## Help
1. **Clear Config/Cache**:
    ```sh
    php artisan config:clear && php artisan cache:clear
    ```
2. **Remove Duplicate Trees**:
    ```sh
    php artisan tree:remove-duplicate
    ```
3. **List All Routes**:
    ```sh
    php artisan route:list
    ```

# License
Lesser MIT License
Copyright (c) 2006-2026 Canonizer.com

# Contact
Brent Allsop - brent.allsop@gmail.com
Project Link: [https://canonizer.com](https://canonizer.com)
