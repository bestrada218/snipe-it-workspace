# Snipe-IT Workspace

A customised fork of [Snipe-IT](https://github.com/grokability/snipe-it) that merges its releases. This file only holds what the code does not show. Conventions for each area are in `.ai/rules/`; every file there lists the paths it applies to in its `paths` header. Claude Code loads them on its own through `.claude/rules`; with other tools, read the ones that match the files you are changing.

## Versions

- `VERSION` and `CHANGELOG.md` (Spanish copy in `resources/lang/es-CO/changelog.md`) belong to Workspace. `config/version.php` is the Snipe-IT version it is based on. Keep them apart: they are numbered separately.

## Workspace releases

Servers install and update from `main`, so anything that lands there reaches real installations.

- Promote a release to `main` only after GitHub Actions on `develop` has passed for the exact commit being published. Verify the MariaDB tests, both dependency audits, and CodeQL.
- Prepare the version number and release notes before running those checks. Any change to the candidate commit requires a fresh successful run on `develop`.
- Hold the release if any check fails or a required check is pending, missing, cancelled, or skipped. Fix failures and verify the corrected commit on `develop` before updating `main` or publishing a release tag.

## Tests

- Run what you changed with `php artisan test --compact <path>` or `--filter=<name>`. CI runs the full suite with `php artisan test --parallel` on PHP 8.3 and MariaDB 11.4.
- If the machine has no PHP, run the commands in a container that has the Composer dev dependencies. The production image does not include them.
- Do not run two PHPUnit processes against the same database: both migrate it, and the failures you see are not real. `--parallel` is fine because it creates one database per worker.
- Run the tests for what you changed once, and the wider suite once at the end if the change is broad. Check as much as you need for migrations, permissions, backups, sign-in and bugs that are hard to reproduce.
- Copy, styling and layout changes do not need new tests.

## Conventions

- Format changed PHP with `vendor/bin/pint --dirty`; CI does not check it.
- Front-end assets are built with Laravel Mix: `npm run dev`, `npm run watch` or `npm run prod`. There is no `npm run build`. Commit the compiled files, because servers do not build them.
- Every new interface string needs `en-US` and `es-CO`. Text that people type into the application stays in English, so placeholders and examples for it are in English too.
- Ask before adding or replacing a dependency: each one has to be monitored for security updates.
- Commands that cannot be undone (force pushes, discarding uncommitted work, wiping the database or its volumes) are blocked in `.claude/settings.json`. If one is really needed, explain why and leave it to the person instead of looking for another way to run it.
- Do what was asked. If you notice other work worth doing, list it at the end and leave it alone.
