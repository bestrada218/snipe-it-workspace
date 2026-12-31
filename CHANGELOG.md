# Changelog

Versions of **Snipe-IT Workspace**. They are numbered on their own and are not
the same as the version of [Snipe-IT](https://github.com/grokability/snipe-it)
each one is based on, which is listed separately for each release.

The installed version is shown in **Settings → General** and at the bottom
of every page, and by `snipe-it-workspace status`.

## How versions are numbered

| Change | Example | Next version |
| --- | --- | --- |
| Small fixes and adjustments | a label, a copy, a bug | `0.1` → `0.1.1` → `0.1.2` |
| A new feature or a noticeable change in how something works | a new module | `0.1.x` → `0.2` |
| A formal, stable release | | `0.x` → `1.0` |

The current number is in the [`VERSION`](VERSION) file.

Spanish notes are in [the localized changelog](resources/lang/es-CO/changelog.md).
Use the version number alone for its release headings. Release order, dates and
publication status come from this file.

## How a version reaches the servers

- Day-to-day work goes to the `develop` branch. Servers never install from it.
- When a version is ready, `develop` is merged into `main`, `VERSION` and this
  file are updated, and the commit is tagged (`v0.2`, for example).
- Servers follow `main`: `snipe-it-workspace update` (or the nightly
  automatic update, if it is on) installs only released versions.

---

## 0.5.0 — unreleased

Based on **Snipe-IT v8.8.6**.

### Security

- People limited to a location could open and change returns of people at other locations. They now only see the returns of their own locations.
- Livewire 4.4.14 fixes a critical problem that let a signed-in person with permission to import or to edit custom fields run code on the server.
- Updated the SAML sign-in libraries. On installations with SAML turned on,
  someone without an account could send a crafted response that kept the
  server busy.
- Updated the packages that handle email addresses, SVG images, formatted text and spreadsheets to their latest security fixes.
- Generated passwords use the browser's secure random numbers.
- The delete confirmation only accepts addresses of this application.
- The command that deletes old signatures and policy PDFs stops when you answer no. It used to delete them anyway.
- The cache no longer rebuilds PHP objects, which closes a way to run code with a forged entry.
- People limited to a location could check components out to assets of other locations through the API. They no longer can.
- Giving a second unit of a category now asks for its reason and ticket everywhere: bulk accessory check-out, request fulfilment and the AI tools skipped it.

### Faster and lighter

- Pages with a table download 0.5 MB of code instead of 3.3 MB. The tools to export to Excel or PDF are downloaded the first time they are used.
- Removed what was no longer used: unused packages, installers for the original Snipe-IT, alternative Docker images, support for Internet Explorer 8 and unused texts.

### Fixes

- On installations set to `DB_CONNECTION=mariadb`, no API client could be created and the person who approved one was not saved. Updating repairs both.
- On servers installed from scratch, Settings → OAuth failed with an error and a person's API keys were not listed. Updating repairs it and the existing keys keep working.
- `snipe-it-workspace update` follows the published version even when its history on GitHub was replaced. If the server has changes of its own it stops before touching anything and says what to do.
- When several people registered items at the same time, some got an error and a false notice saying the item was saved with another tag. Saves now take their number in turn, and the notice only appears when the item was saved.
- Two people registering the return of the same item at once could leave it in two open returns.
- Saving right after the cache was cleared could fail with a 500 error when several people came in at once.
- `snipe-it-workspace logs` also shows the application errors, and the logs no longer grow without limit.

#### Backups and restoring

- Restoring a backup with the option to empty the database first could destroy it. The application now stays in maintenance while restoring, and a failed restore puts the previous data back.

#### Importing

- An import changes only what the file says: updating by ID no longer renames tags, blank cells keep custom fields, and rows that could not be saved are reported as failed.
- The CSV for new assets refuses unreadable prices and files with an unclosed quote, and no longer numbers past the limit.

#### Assets and tags

- Saving several items at once, by the API or with a hand-typed tag, could create the same asset tag twice.
- Editing an asset and checking it in at the same time kept only part of the changes in its history.
- An asset with an open shipment, or with other assets assigned to it, can no longer be deleted. Two assets can no longer be assigned to each other.
- Bulk check-out and bulk location changes now apply to everything or nothing, and say why.
- Cloning an item still waiting for its details no longer fails.

#### Returns, shipments and people

- Returns that could stay open for ever, be both cancelled and received, or never reach the partner warehouse are fixed.
- Merging, deleting and bulk editing people keeps history, managers and the items they hold.
- A person cannot be deleted while a shipment to them is open, nor leave a company whose assets they hold.
- An unknown language code no longer leaves an account unable to open any page.

#### Other items and settings

- Stock can no longer be set to zero by an empty quantity, and a warehouse that holds stock cannot be deleted.
- Licences refuse impossible dates, expired licences cannot be assigned through the API, and used-up seats stay used up.
- An empty encrypted custom field no longer stops others from saving the asset.
- Huge values in settings can no longer stop new assets from being created.
- Many smaller fixes: clear messages instead of server errors or raw text keys.

### Under the hood

- Updated to Laravel 13, which receives security fixes until March 2028.

## 0.4.0 — 2026-12-30

Based on **Snipe-IT v8.8.6**.

### Asset tags per location

- New tags can be `XX-LL-PP-KKK`, for example `CA-NC-LP-001`: state, location, type and number. Each type has its own numbers at each location, so several people can register items at the same time.
- The codes are part of the locations you already have: each one can have a code for its tags, apart from its name. Updating does not change any location.
- Existing tags do not change when updating. *Move to tags per location* updates them all at once, keeping the numbers or starting again at 001, after a preview and a backup.
- Every item keeps its previous tag, which can still be searched and scanned.
- The asset tag guide explains the new format, lists the codes in use and shows administrators the steps to move to it. The suggestion ends once the new format is in use, and can be hidden before that.
- Moving to tags per location is permanent and asks for confirmation. From then on no item can get a tag in the previous format; the only way back is to restore an earlier backup.
- The operating system of a computer is now a field of its own.

### Adding items

- The form for a new asset shows only the basic fields. Assignment, purchase, shipment, replacement, photo and other details are added for each item when needed.
- *Add in bulk* registers fixed assets at a location with only their type and quantity. They get their tags right away and wait in *To complete*. The list and the form say what is missing, and an item can be saved with some of it until it is complete.
- *Import from CSV* adds assets from a template that marks the required and optional columns. It never changes what already exists: repeated rows are left out, and nothing is saved if something fails.
- Notes have their own place in the form and on the item page.

### New look

- Asset list, item page and history redesigned, in light and dark.
- The list can be filtered by several statuses and several locations.
- Fixed assets have their own page and are left out of the general list, with a switch to include them.
- The person or location that has an item links to everything assigned to it.

### Settings

- Item requests can be turned off when they are handled on another platform.

### Fixes

- Updated league/commonmark to 2.11.1 to address a security issue in the text formatter.
- Files of up to 100 MB can be uploaded instead of 2 MB, so a downloaded backup can be restored. `PHP_UPLOAD_LIMIT` changes it.
- The backup made before an update is copied to the Documents folder right away.
- Mandatory replacement can be turned off when editing an asset, without asking for a date.
- Editing an asset whose model requires a serial number no longer discards the other changes when the serial number is empty.

---

## 0.3.4 — 2026-12-21

Based on **Snipe-IT v8.8.6**.

- Updated phpseclib to 3.0.60, jmespath to 2.9.4, sodium_compat to 1.25.6 and PapaParse to 5.7.2 to address security issues in certificate checks, encryption, temporary files and CSV reading.
- Fixed the asset tag number not advancing when two people built the same tag: the second item now takes the next free number instead of being rejected.
- When several items are added at once, their tags follow the first one, including rows added before it was built and after removing a row in between.

---

## 0.3.3 — 2026-12-17

Based on **Snipe-IT v8.8.6**.

- Updated nine Symfony components to 7.4.27 to address security issues in request handling, caching and email processing.
- Updated Guzzle to 7.19.1 and PSR-7 to 2.13.8 to prevent incoming requests from redirecting outgoing HTTP traffic through an untrusted proxy on affected PHP servers.

---

## 0.3.2 — 2026-12-15

Based on **Snipe-IT v8.8.6**. Everything Snipe-IT Workspace adds to it:

### Asset tags

- `XX-KKK-PP[-TTT]` tags built from location, type and, for computers,
  operating system. The builder suggests the location codes already in use.
- One global `KKK` sequence across the whole inventory, never repeated even
  when two people save at the same time.
- Tag types managed in Settings. Renaming a code updates every tag that uses
  it and records the change in each item's history.
- The asset tag comes first in titles, lists, checkouts, search and labels.

### Assignments

- One tagged unit per checkout.
- Duplicate assignments require a reason and a ticket and, for chosen
  categories, an approver and evidence. They have their own page.

### Warehouses and inventory

- Warehouses view with stock charts, search, CSV export and filters for
  internal and external warehouses.
- Returned accessories keep their warehouse, and checkout can choose which
  one they leave from. Asset check-in asks where the asset will be stored.
- Statuses tell apart equipment that is ready, under review, awaiting setup,
  in repair, damaged or retired.

### Shipments and returns

- Shipments to remote people with carrier, tracking, estimated delivery,
  purchase approval, a progress line and late tracking.
- Returns for terminations and changes load the person's items on their own.
  Each item goes to an internal warehouse or to an external provider.
- Every step is recorded with its date and can be undone when allowed.
  Returns without progress raise an alert.

### Labels and PDFs

- Labels with tag, model, company and serial, and barcodes drawn at their
  exact size. Labels and acceptance PDFs use TCPDF 7.

### Alerts, navigation and other features

- Redesigned interface in English and Spanish, with a *Needs attention*
  list, global search and a *Help center*.
- Daily summary email, and outgoing mail set up from Settings with guides
  for the main providers.
- Mandatory replacement dates, damage reports, configurable activity report,
  modules that can be switched off or renamed, and permission groups limited
  to a location.

### Backups and recovery

- Backups every 6 hours, also copied to a folder in Documents.
- Optional encrypted copies to Amazon S3, S3-compatible storage or Google
  Drive, verified after upload.
- Restores check the whole backup before touching any data and cannot
  overlap with a backup.

### Security

- *Cloud copies* and *Email* are restricted to superadmins and ask for a
  password and a two-factor code on each visit.
- New installations require two-factor authentication for superadmins,
  encrypt session data and listen only on the local interface.
- PHP and JavaScript libraries include the security fixes published up to
  this date. SAML sign-in rejects assertions encrypted with RSA-1.5 keys; an
  old identity provider that still needs them requires
  `security.allowRSA15KeyTransport=1` in the SAML custom settings.

### Installation and updates

- One-command installer for Ubuntu and the `snipe-it-workspace` command.
- Ubuntu 24.04, PHP 8.3 and MariaDB 11.4.14. Updates back up the data first
  and check that the application answers.
