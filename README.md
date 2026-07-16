# eBay Feed API for Laravel

`zislogic/ebay-api-feed` — eBay Sell Feed API client for Laravel 12.

Handles bulk feed exchange with eBay: create a task, upload a gzipped request file, poll until eBay finishes processing, then download the result file. Every feed is tracked in your database with a full audit trail of its status transitions.

## Requirements

- PHP 8.2+
- Laravel 12
- ext-zlib (required), ext-zip (optional — see [Result File Formats](#result-file-formats))
- `zislogic/ebay-connector` installed and configured

## Installation

```bash
composer require zislogic/ebay-api-feed
```

Publish config and migrations:

```bash
php artisan vendor:publish --tag=ebay-feed-config
php artisan vendor:publish --tag=ebay-feed-migrations
php artisan migrate
```

The service provider is auto-discovered via `composer.json` extras.

## Configuration

```env
# Optional — where feed files are stored, relative to storage_path() (default: ebay/feeds)
EBAY_FEED_STORAGE_PATH=ebay/feeds

# Optional — seconds between status checks when polling inline (default: 30)
EBAY_FEED_POLL_INTERVAL=30
```

Ensure `zislogic/ebay-connector` is configured with valid eBay API credentials. This package uses **seller tokens** (Authorization Code Grant), so each feed belongs to an `EbayCredential` and every command takes that credential's ID.

## The Feed Lifecycle

A feed moves through `FeedStatus` in one direction, one artisan command per step:

```
QUEUED ──create-task──> TASK_CREATED ──upload──> IN_PROCESS ──get-task──> COMPLETED ──download──> done
                                                                     └──> COMPLETED_WITH_ERROR
   any step can fail ──────────────────────────────────────────────────────> FAILED
```

Upload feeds start life as `QUEUED` rows that you create, pointing at a request file on disk:

```php
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;

EbayFeed::create([
    'credential_id'  => $credentialId,
    'feed_type'      => FeedType::LmsReviseFixedPriceItem,
    'marketplace_id' => 'EBAY_DE',
    'request_feed'   => 'revise/batch-001.xml',  // relative to the storage path
]);
```

Then drive them through the pipeline:

```bash
# 1. Ask eBay for a task number for every QUEUED upload feed
php artisan ebay:feed:create-task 1 EBAY_DE

# 2. Gzip and upload the request files
php artisan ebay:feed:upload 1 --limit=5

# 3. Poll until eBay finishes processing
php artisan ebay:feed:get-task 1 --limit=5

# 4. Download the result files for completed tasks
php artisan ebay:feed:download 1 --limit=5
```

Download-only feeds (inventory reports) skip the upload step entirely:

```bash
php artisan ebay:feed:create-inventory-task 1     # creates the task, status TASK_CREATED
php artisan ebay:feed:get-inventory-task 1        # polls until COMPLETED
php artisan ebay:feed:download 1                  # same download command
```

### Scheduling

The commands are idempotent and safe to run on a timer — each one only picks up feeds in the status it acts on. In `routes/console.php`:

```php
Schedule::command('ebay:feed:create-task 1 EBAY_DE')->everyFiveMinutes();
Schedule::command('ebay:feed:upload 1')->everyFiveMinutes();
Schedule::command('ebay:feed:get-task 1')->everyTenMinutes();
Schedule::command('ebay:feed:download 1')->everyTenMinutes();
```

None of the commands prompt interactively — all parameters are arguments or options, and they return clean `SUCCESS`/`FAILURE` exit codes, so they can also be driven from a UI via `Artisan::call()`.

## Commands

| Command | Moves | Description |
|---------|-------|-------------|
| `ebay:feed:create-task {credential_id} {marketplace_id}` | `QUEUED` → `TASK_CREATED` | Creates an eBay task for every queued upload feed |
| `ebay:feed:upload {credential_id} {--limit=5}` | `TASK_CREATED` → `IN_PROCESS` | Gzips (level 9) and uploads request files |
| `ebay:feed:get-task {credential_id} {--limit=5}` | `IN_PROCESS` → `COMPLETED` | Polls upload task status |
| `ebay:feed:download {credential_id} {--limit=5}` | `COMPLETED` → result saved | Downloads and unpacks result files |
| `ebay:feed:create-inventory-task {credential_id}` | → `TASK_CREATED` | Creates an `LMS_ACTIVE_INVENTORY_REPORT` task |
| `ebay:feed:get-inventory-task {credential_id} {--limit=5}` | `TASK_CREATED` → `COMPLETED` | Polls inventory task status |

## Usage — Querying Feeds

Scopes cover the common questions:

```php
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;

EbayFeed::forCredential(1)->pending()->get();     // QUEUED, TASK_CREATED or IN_PROCESS
EbayFeed::forCredential(1)->awaitingUpload()->get();
EbayFeed::forCredential(1)->awaitingDownload()->get();
EbayFeed::ofType(FeedType::LmsActiveInventoryReport)->get();
EbayFeed::uploadTypes()->get();                   // excludes download-only feed types

$feed->status->isPending();   // still moving
$feed->status->isTerminal();  // COMPLETED, COMPLETED_WITH_ERROR or FAILED
```

### Changing Status

Never assign `status` directly. `transitionTo()` saves the row and writes the audit entry together:

```php
$feed->transitionTo(FeedStatus::Completed);

$feed->stateHistory;  // every transition, oldest first
```

Reading the history of a feed:

```php
foreach ($feed->stateHistory as $entry) {
    echo "{$entry->created_at}: {$entry->status->value}\n";
}
```

### Task Numbers

`task_number` is null until eBay accepts the task, so use `requireTaskNumber()` when calling the API — it throws `EbayFeedException` rather than silently sending a null:

```php
$taskNumber = $feed->requireTaskNumber();
```

## Usage — Direct API Calls

For endpoints the commands don't cover. Each accessor injects a fresh seller token:

```php
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;

$client = app(EbayFeedClient::class);

$client->task($credentialId)->getTask($taskNumber);
$client->task($credentialId)->getTasks();
$client->orderTask($credentialId)->getOrderTasks();
$client->inventoryTask($credentialId)->getInventoryTasks();
$client->schedule($credentialId)->getSchedules($feedType);

// Uploads are hand-crafted, not generated — see below
$client->uploadFeedFile($credentialId, $taskNumber, '/path/to/feed.xml.gz');
```

## Database Tables

| Table | Description | Unique On |
|-------|-------------|-----------|
| `ebay_feeds` | One row per feed exchange | task_number |
| `ebay_feed_state_history` | Append-only audit trail of status transitions | — |

### Feed Columns

| Column | Type | Description |
|--------|------|-------------|
| credential_id | bigint | The seller this feed belongs to |
| feed_type | string | `FeedType` enum — e.g. LMS_REVISE_FIXED_PRICE_ITEM |
| status | string | `FeedStatus` enum — defaults to QUEUED |
| marketplace_id | string nullable | e.g. EBAY_US, EBAY_DE |
| task_number | string nullable | eBay's task ID; null until the task is created |
| request_feed | string nullable | Path to the file to upload, relative to the storage path |
| uploaded | boolean | Has the request file been sent? |
| response_feed | string nullable | Path to the downloaded result, relative to the storage path |
| processed | boolean | Has your application consumed the result? |

Feed files live on disk under `storage_path(config('ebay-feed.storage_path'))`, not in the database.

## Result File Formats

eBay's `Content-Type` on result files is unreliable, so format detection is by magic bytes: `\x1f\x8b` means gzip (decoded automatically), `PK` means ZIP (the first XML entry is extracted and flattened). Without ext-zip, ZIP results are saved as-is rather than unpacked.

## eBay API Quirks

Three behaviours look like bugs but are deliberately worked around — worth knowing before changing this code:

- **Task creation returns 204 with a `Location` header** and no body. The task ID is the last URL segment, so the commands call `createTaskWithHttpInfo()` to reach the headers.
- **`getResultFile()` throws `ApiException(200)` on success.** The generated SDK can't deserialize a binary body, so the file bytes arrive via `$e->getResponseBody()`. A 200 is the success path; 204 means the file isn't ready yet.
- **The generated `TaskApi::uploadFile()` is unusable.** eBay's spec declares no request body for `POST /task/{task_id}/upload_file`, so the generated method takes no file argument. `EbayFeedClient::uploadFeedFile()` is a hand-crafted multipart Guzzle call instead. Regenerating won't fix this.

## Regenerating the API Client

```bash
brew install openapi-generator  # if not installed
composer generate
```

Files in `src/Generated/` are committed but must never be edited by hand.

## Testing

```bash
composer test      # PHPUnit
composer analyse   # PHPStan level 8
```

## License

MIT
