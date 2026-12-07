# Breaking changes: 5 -> main

Compared: `5` (7612e68) -> `main` (61a7965), generated 2026-12-07.

## Summary

The `main` branch targets Silverstripe CMS 6 (recipe-cms `^6.0` and matching module majors) and moves all `sunnysideup/*` requirements from `5.x-dev` to `dev-main`. The build task and the default-admin extension were rewritten for the new APIs.

## Breaking changes

### PHP

- `Sunnysideup\CoreModules\Extensions\CleanDefaultAdminMemberExtension` now extends `SilverStripe\Core\Extension` instead of `DataExtension`, and `requireDefaultRecords()` is renamed to `onRequireDefaultRecords()`. Code or subclasses that call or override `requireDefaultRecords()` on it will break. Use `onRequireDefaultRecords()`.
- `Sunnysideup\CoreModules\Tasks\PruneProjectComposerRequirements` (BuildTask) was rewritten:
  - `run($request)` is removed. Logic is now in `execute(InputInterface, PolyOutput): int`. Callers of `run()` (including `singleton(...)->run(null)`) must change.
  - The `$segment` config static is replaced by `$commandName` (still `prune-project-composer-requirements`). Run it as a CLI command, not through a `dev/tasks` URL segment.
  - `removeUnusedPackages()`, `getComposerFiles()` and `getVendorDir()` are removed. Use the new public `pruneComposerJson(string $basePath): array` instead.
  - It now reads `vendor/composer/installed.json` (an error is raised if it is missing) instead of scanning `vendor/*/*/composer.json`.
  - Behaviour change: it now also prunes `require-dev`, only removes a package if it is still reachable from the remaining requirements, and no longer errors if `require` is missing. `composer.json` is written with a trailing newline and unescaped unicode. A `.bak` backup is still made, but it now fails if the file or directory is not writable.
  - On flush (dev, CLI), messages are logged through the PSR logger rather than `DB::alteration_message`. It only reports errors through `DB::alteration_message`.
  - `$title` is now `protected string`, and `$description` is now `protected static string`. Subclasses that override these with the old types will break.
- `Sunnysideup\CoreModules\Tasks\Security` (in `src/Api/Security.php`) gained new public static methods: `allow_dev()`, `is_local_environment()` and `is_client_allowed_in_dev()`. This is additive; the class keeps its odd `Tasks` namespace.

### Composer

- Requires Silverstripe CMS 6: `silverstripe/recipe-cms` `^5` -> `^6.0`, `silverstripe/mfa` `^6.0`, `totp-authenticator` `^6.1`, `login-forms` `^6.2`, `lumberjack` `^4.1`, `hybridsessions` `^4.0`, `spamprotection` `^5.0`, `symbiote/silverstripe-gridfieldextensions` `^5.2`, `undefinedoffset/silverstripe-nocaptcha` `^3.1`, `undefinedoffset/sortablegridfield` `^3.0`, `wilr/silverstripe-googlesitemaps` `^4.0`. Sites on Silverstripe 5 can't install this branch.
- The `php` requirement `>8.3` was removed from `require`. The code now uses PHP 8.4 functions (`array_any`), so PHP 8.4 or later is needed (unconfirmed).
- All `sunnysideup/*` packages moved from `5.x-dev` to `dev-main`. Projects pinning `5.x-dev` of these must switch to `dev-main`.
- Removed: `symbiote/silverstripe-grouped-cms-menu`. It is replaced by `bigfork/silverstripe-grouped-cms-menu-fork` (`dev-master`). Menu config or code that refers to the old module may break.
- Removed: `sunnysideup/userforms-block-spam-with-keywords`. Install it yourself if you need it.
- Added: `silverstripe/htmleditor-tinymce` `^1.0`, `sunnysideup/database-migrations`, `sunnysideup/sitehost-cache-purge`.
- Added a VCS repository `git@github.com:sunnysideup/silverstripe-sentry.git`.
- `silverstripe/securityreport`, `silverstripe/spamprotection` and `wilr/silverstripe-googlesitemaps` were removed from `suggest` (they remain in `require`).
