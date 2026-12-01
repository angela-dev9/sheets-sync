# Sheets Sync

A Laravel app that copies data from Google Sheets into MySQL once a day.

You choose which spreadsheets to read, which tabs, which columns, and where each column should go in the database. The files don't need identical layouts: columns are found by their header name, so a different column order or extra columns are fine. If the configuration mentions a table or column that doesn't exist yet, the next sync creates it.

Built for the Bulls Media full-stack developer test task.

<img src="docs/screenshots/dashboard.png" alt="Dashboard">

<p>
<img src="docs/screenshots/spreadsheet.png" width="49%" alt="Spreadsheet page with its tab mapped to the sales table">
<img src="docs/screenshots/mapping-editor.png" width="49%" alt="Mapping editor: sheet columns to database columns">
</p>

**Stack:** Laravel 12, PHP 8.3, MySQL 8, Blade + Tailwind CSS + Alpine.js, Google Sheets API v4 (`google/apiclient`).

## Where each requirement is handled

| # | Requirement | Where |
|---|---|---|
| 1 | Similar files, but columns in different positions or extra columns | Columns are matched by header name in `MappingProcessor`. Unmapped columns are ignored. |
| 2 | Read a list of files and save them to the DB daily | `php artisan sheets:sync`, scheduled in `routes/console.php` |
| 3 | Config file / DB table for files, tabs and columns | DB tables edited in the UI, plus JSON import/export (see `sheets-config.example.json`) |
| 4, 5 | Map file columns to table columns with different names; one file → several tables | `table_mappings` and `column_mappings`. A tab can have any number of mappings. |
| 6 | New column in the config → `ALTER TABLE` and fill it | `SchemaManager::ensure()` runs before every write |
| 7 | Google API token instructions | [docs/GOOGLE_API_SETUP.md](docs/GOOGLE_API_SETUP.md) |
| 9 | Laravel, MySQL | ✓ |
| 10 | Ubuntu setup script | [scripts/setup-ubuntu.sh](scripts/setup-ubuntu.sh) |
| 11 | UI to manage everything | Blade views in `resources/views`, controllers in `app/Http/Controllers` |

## Setup

### Ubuntu server (one script)

On Ubuntu 22.04 or 24.04:

```bash
git clone https://github.com/angela-dev9/sheets-sync.git && cd sheets-sync
sudo ./scripts/setup-ubuntu.sh --domain=sync.example.com --admin-email=you@example.com
```

The script installs PHP 8.3, MySQL 8, Nginx, Composer and Node.js. It creates the database, writes `.env`, runs the migrations, creates an admin user, and sets up the cron entry for the scheduler and a systemd service for the queue worker. The URL and login are printed at the end.

Use `--demo` to load sample data instead of real Google Sheets, `--credentials=/path/key.json` to install the Google key at the same time, and `--help` for the other options.

> **Note:** I wrote the script for Ubuntu 22.04/24.04, but with the time available for this task I haven't run it end to end on a fresh Ubuntu server. I developed and tested the project on macOS (MacBook Pro, PHP 8.3, MySQL 8.4 in Docker) using the local steps below. Those steps work the same on Ubuntu if the script stops somewhere.

### Local

You need PHP 8.2+, Composer and MySQL 8. Node is only needed if you change the CSS/JS, because the built assets are already in `public/build`.

```bash
git clone https://github.com/angela-dev9/sheets-sync.git && cd sheets-sync
composer install
cp .env.example .env
php artisan key:generate
# set DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env
php artisan migrate
php artisan sheets:admin admin@example.com --password=secret

php artisan serve        # http://127.0.0.1:8000
php artisan queue:work   # second terminal, runs the "Sync now" jobs
```

If you don't have MySQL installed, Docker works:

```bash
docker run -d --name sheets-mysql -p 3306:3306 \
  -e MYSQL_DATABASE=sheets_sync -e MYSQL_USER=sheets -e MYSQL_PASSWORD=secret \
  -e MYSQL_ROOT_PASSWORD=secret mysql:8.4
```

In production, cron calls the scheduler every minute and the sync runs at `SHEETS_SYNC_TIME` (02:00 UTC by default):

```cron
* * * * * www-data cd /var/www/sheets-sync && php artisan schedule:run >> /dev/null 2>&1
```

### Trying it without a Google account

Set `SHEETS_READER=demo` in `.env`. The app then reads [database/demo/sheets.json](database/demo/sheets.json) instead of calling Google. It contains two "spreadsheets" with different column orders, header spellings and EU/US number and date formats.

```bash
php artisan sheets:config:import sheets-config.example.json
php artisan sheets:sync
```

Both files end up in the same `sales` table, and one of them also fills a `products` table.

## Google credentials

The app uses a Google Cloud **service account**, so the nightly job doesn't need a browser login or refresh tokens.

1. In Google Cloud, create a project and enable the **Google Sheets API**.
2. Create a service account and download a **JSON key** for it.
3. Upload the key on the app's **Settings** page.
4. Share each spreadsheet with the service account's e-mail (Viewer access).

The full step-by-step guide, with fixes for common errors, is in [docs/GOOGLE_API_SETUP.md](docs/GOOGLE_API_SETUP.md).

## Configuring a sync

In the UI:

1. **Spreadsheets → Add spreadsheet** and paste the sheet URL. The first tab is added automatically.
2. On the tab, click **Map to table**, enter the table name and click **Load columns from sheet**.
3. Rename the database columns, pick the types, and tick **Key** on the columns that identify a row (for example `date` and `product_name`).
4. Click **Sync now**. Results are under **Sync history** and the rows under **Data**.

The same configuration can be kept as a JSON file (**Settings → Download / Import**, or the commands below):

```json
{
  "spreadsheets": [{
    "name": "Sales EU",
    "spreadsheet_id": "1AbC...xyz",
    "tabs": [{
      "name": "Orders",
      "mappings": [
        {
          "table": "sales",
          "mode": "upsert",
          "columns": [
            { "from": "date",         "to": "date",          "type": "date", "key": true },
            { "from": "product_name", "to": "name",          "key": true },
            { "from": "price",        "to": "product_price", "type": "decimal" },
            { "from": "amount",       "to": "amount",        "type": "integer" }
          ]
        },
        {
          "table": "products",
          "columns": [
            { "from": "product_name", "to": "name", "key": true },
            { "from": "category",     "to": "category" }
          ]
        }
      ]
    }]
  }]
}
```

Column types: `string`, `text`, `integer`, `decimal`, `boolean`, `date`, `datetime`.
Write modes:
- `upsert` (default): updates rows by their key columns and inserts new ones.
- `replace`: deletes this mapping's rows and inserts a fresh copy.
- `append`: inserts everything on every run, which keeps a daily history.

## Commands

| Command | |
|---|---|
| `php artisan sheets:sync [ids...]` | Sync all active spreadsheets, or only the ones given |
| `php artisan sheets:config:import [file] [--prune]` | Load the configuration from JSON |
| `php artisan sheets:config:export [file]` | Save the current configuration as JSON |
| `php artisan sheets:check [spreadsheet]` | Show the service account and test access to a file |
| `php artisan sheets:admin email [--password=]` | Create a UI user or reset a password |

## Tests

```bash
php artisan test
```

There are 46 tests, mostly feature tests: different column layouts, renamed columns, one tab to several tables, `ALTER TABLE` for new columns, the three write modes, config import/export, and the UI flow. Google is replaced with an in-memory reader, so they run without network access. They run on SQLite by default. GitHub Actions runs them on SQLite and MySQL 8.0, and I also ran them locally against MySQL 8.4.

## Code overview

```
app/
  Enums/                    SyncMode, ColumnType, SyncStatus (cast on the models)
  DTO/                      DTOs: MappingData, ColumnData, MappingResult, WriteResult, ...
  Http/Requests/            form validation (the mapping form shares its rules with the config import)
  Services/Sheets/
    SyncService.php         runs a sync of one spreadsheet: lock, run history, per-mapping error handling
    MappingProcessor.php    one tab → one table: finds columns by header, casts values, picks a writer
    SchemaManager.php       CREATE TABLE / ALTER TABLE ADD COLUMN, name validation
    ValueCaster.php         parses numbers, dates and booleans from sheet values
    MappingService.php      validates and saves mappings (used by the UI and the config import)
    Readers/                SpreadsheetReader interface: GoogleSheetsReader, ArrayReader (tests, demo)
    Writers/                one class per write mode: UpsertWriter, ReplaceWriter, AppendWriter
    Config/                 ConfigImporter, ConfigExporter (JSON file)
  Console/Commands/         the sheets:* commands
  Jobs/                     queued "Sync now"
```

The sync code depends on the `SpreadsheetReader` interface, not on Google, so the tests and demo mode swap in an in-memory reader. Write modes are separate strategy classes chosen by `RowWriterFactory`, so adding a mode doesn't touch the rest of the sync.

## Design decisions

- **Columns are matched by header name, not by position.** The files have a similar structure, but columns move around between them, so position isn't reliable. Matching ignores case, extra spaces and non-breaking spaces.
- **Each row records which mapping wrote it** (`_mapping_id`). Several files can then share one table without overwriting each other. For upserts, `_row_key` is a hash of the mapping ID and the key values, with a unique index, so running a sync twice never creates duplicates.
- **New columns are added automatically, but existing columns are never changed.** Adding a column is safe; changing a column's type could silently lose data. To change a type, map to a new column or write a migration.
- **Each tab is read once per sync**, even if it feeds several tables. That keeps it well under the Sheets API quota of 60 reads per minute. Quota errors are retried with backoff.
- **One failing mapping doesn't stop the others.** The run is marked *partial* and the error is shown in the sync history.

## Known limitations

- There is a single admin role; no per-user permissions.
- Each tab is read in a single API request. That is fine up to tens of thousands of rows; very large sheets would need to be read in ranges.
- If you change the key columns of an existing mapping, old rows keep their old key. Use **Delete synced rows** on that mapping before the next sync (the UI warns about this).
