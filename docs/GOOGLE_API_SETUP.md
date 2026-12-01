# Creating Google API credentials

Sheets Sync reads spreadsheets as a **service account**: a robot Google account that
belongs to your Google Cloud project. It needs no browser login and no token refresh,
which suits a server job that runs every night. Google issues it a JSON key file, and
the app uses that key to obtain short-lived access tokens automatically.

The whole setup takes about 5 minutes:

1. Create (or pick) a Google Cloud project
2. Enable the Google Sheets API
3. Create a service account
4. Create a JSON key for it
5. Give the key to the app
6. Share each spreadsheet with the service account

---

## 1. Create a Google Cloud project

1. Open <https://console.cloud.google.com/> and sign in with any Google account.
2. Click the project selector at the top of the page → **New project**.
3. Name it, e.g. `sheets-sync`, and click **Create**. Make sure the new project is selected afterwards.

## 2. Enable the Google Sheets API

1. Go to **APIs & Services → Library** (direct link: <https://console.cloud.google.com/apis/library/sheets.googleapis.com>).
2. Search for **Google Sheets API**, open it and click **Enable**.

Enabling the Google Drive API is *not* required: the app only calls the Sheets API.

## 3. Create a service account

1. Go to **IAM & Admin → Service Accounts** (<https://console.cloud.google.com/iam-admin/serviceaccounts>).
2. Click **+ Create service account**.
3. Name it, e.g. `sheets-sync`. The account e-mail is generated for you and looks like
   `sheets-sync@your-project-id.iam.gserviceaccount.com`. **Copy this e-mail**; you need it in step 6.
4. Click **Create and continue**. Skip the optional "Grant this service account access to project" and
   "Grant users access" steps (no IAM roles are needed to read sheets that are shared with it), then click **Done**.

## 4. Create a JSON key

1. In the service-account list, click the account you just created.
2. Open the **Keys** tab → **Add key → Create new key**.
3. Choose **JSON** → **Create**. A file such as `your-project-id-1a2b3c4d5e6f.json` is downloaded.

> **"Service account key creation is disabled"?** Google Cloud organizations created after
> May 2024 enforce the `iam.disableServiceAccountKeyCreation` policy by default. An organization
> policy administrator can turn the policy off for this project only
> (**IAM & Admin → Organization policies → "Disable service account key creation" → Manage policy → Override → Off**).
> You can also create the project under a personal Google account that has no organization.

Treat this file like a password. Anyone who has it can read every spreadsheet shared with the service account.
Never commit it to git (the project's `.gitignore` already excludes `storage/app/private/`).

## 5. Give the key to the app

Pick **one** of these:

| Option | How |
|---|---|
| **UI** (simplest) | Log in → **Settings** → *Upload JSON key*. The file is stored at `storage/app/private/google/service-account.json` with `0600` permissions. |
| **Setup script** | `sudo ./scripts/setup-ubuntu.sh --credentials=/path/to/key.json` |
| **Manually** | Copy the file to `storage/app/private/google/service-account.json`, or point `GOOGLE_APPLICATION_CREDENTIALS` in `.env` to any path the web server user can read. Run `php artisan config:cache` afterwards if config caching is on. |

Check it:

```bash
php artisan sheets:check
#   Credentials file ........ /var/www/sheets-sync/storage/app/private/google/service-account.json
#   Project ................. your-project-id
#   Service account ......... sheets-sync@your-project-id.iam.gserviceaccount.com
```

## 6. Share each spreadsheet with the service account

A service account can only read files that are shared with it, exactly like a colleague:

1. Open the spreadsheet in Google Sheets → **Share**.
2. Paste the service-account e-mail from step 3.
3. Give it **Viewer** access, untick *Notify people*, click **Share**.

Then verify access (or use **Settings → Test access** in the UI):

```bash
php artisan sheets:check "https://docs.google.com/spreadsheets/d/1AbC.../edit"
#   INFO  Access OK: "Sales 2026" with tabs: Orders, Returns
```

Files inside a **shared drive**: add the service-account e-mail as a member of the shared drive
(Viewer role is enough), or share the individual files.

---

## Troubleshooting

| Error message | Cause / fix |
|---|---|
| `Google credentials not found at ...` | No key has been uploaded yet, or the path in `GOOGLE_APPLICATION_CREDENTIALS` is wrong or unreadable by the `www-data` user. |
| `must be a *service account* key` | You uploaded an OAuth client secret (`"type": "authorized_user"` / `"installed"`). Create a key for a **service account** instead (step 4). |
| `Google API error 403 ... The caller does not have permission` | The spreadsheet is not shared with the service-account e-mail (step 6). |
| `Google API error 403 ... Google Sheets API has not been used in project ... or it is disabled` | Enable the API (step 2) and wait a minute. |
| `Google API error 404` | Wrong spreadsheet ID. Use the long ID between `/d/` and `/edit` in the URL (the app accepts the full URL too). |
| `Google API error 400 ... Unable to parse range` | The tab name in the configuration does not exist (tab names are case-sensitive). |
| `invalid_grant: Invalid JWT Signature` | The key was deleted or rotated in Google Cloud. Create a new key and upload it again. |
| `429 Too many requests` | Quota exceeded (see below). The app already retries with exponential backoff. |

## Quotas

The Sheets API is free. Its quota is **300 read requests per minute per project** and
**60 per minute per user**, and a service account counts as one user. Sheets Sync makes **one read
request per tab per sync**, no matter how many database tables the tab feeds. A daily sync of up to
roughly 60 tabs therefore stays within the per-minute limit. Larger setups still work, because quota
errors (HTTP 429) are retried automatically with exponential backoff (up to 5 attempts, up to 64 s apart).

## Security notes

* The app requests the read-only scope `https://www.googleapis.com/auth/spreadsheets.readonly`.
  It can never modify your sheets.
* To rotate the key, create a new key (step 4), upload it, then delete the old key in Google Cloud.
* To revoke access to one file, remove the service account from that spreadsheet's sharing settings.

## Alternative: OAuth user credentials

To read sheets as a regular user without sharing them (OAuth consent screen + refresh token),
replace `GoogleSheetsReader::service()` with a client that uses `setAuthConfig(<oauth client>)` and a
stored refresh token. A service account is the recommended choice for unattended server jobs,
so that is what this project implements.
