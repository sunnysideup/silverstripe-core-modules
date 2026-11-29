# Changelog

## [Unreleased] — from bf640b2 to 7612e68 (2026-11-29)

### Added
- Stale "Default Admin" members are now cleaned up automatically. This happens on a CLI flush and also on `dev/build`, so it still works after a database has been copied from another environment. The current default admin is kept.
- The "Prune Project Composer Requirements" task can now run automatically on a CLI flush in dev mode. It can be switched off with the `run_on_flush` config setting.
- New requirements: `sunnysideup/branding`, `sunnysideup/dataintegritytests`, `sunnysideup/silverstripe-garbage-collector`, `sunnysideup/silverstripe-unused-file-report` and `silverstripe/securityreport`.
- New suggestions: `gurucomkz/silverstripe-critical-path-css` (faster loading) and `lekoala/silverstripe-encrypt` (encrypt key data).

### Changed
- The module is now on the Silverstripe 5 line. All `sunnysideup/*` packages are required as `5.x-dev` instead of `dev-master`/`dev-main`.
- The dev-site maintenance gate has been rewritten:
  - It now fails closed.
  - It is skipped on the command line.
  - It checks the real connecting address, not the client-supplied `X-Forwarded-For` header, which anyone could spoof.
  - If the ecommerce module is installed, it also checks the real visitor IP, which matters behind CloudFlare.
- `SS_ALLOW_AS_DEV_SITE` now accepts `true`, `1`, `yes` or `on` to mean "no gate". Any other value is treated as a comma-separated list of allowed IP addresses.
- Hybrid sessions are now initialised automatically from `SS_SESSION_KEY` when the key is present, so setup is easier.
- The "Prune Project Composer Requirements" task is now safer:
  - It only runs on the command line.
  - It refuses to run on live sites.
  - It writes a `composer.json.bak` backup before changing `composer.json`. If the backup cannot be made, it does not change the file.

### Removed
- Requirements dropped from the module's `composer.json`:
  - `silverstripe/mimevalidator`
  - `silverstripe/vendor-plugin`
  - `sunnysideup/flush-front-end`

### Fixed
- `SS_ALLOW_AS_DEV_SITE=true`, the documented local dev setting, was treated as an IP address. That locked everyone out of the site in dev mode.

### Dependencies
- Added: `sunnysideup/branding`, `sunnysideup/dataintegritytests`, `sunnysideup/silverstripe-garbage-collector`, `sunnysideup/silverstripe-unused-file-report` and `silverstripe/securityreport` (`*`).
- Removed: `silverstripe/mimevalidator`, `silverstripe/vendor-plugin` and `sunnysideup/flush-front-end`.
- Updated: all `sunnysideup/*` packages moved from `dev-master`/`dev-main` to `5.x-dev`. This includes `core-modules-dev` in `require-dev`.
- Major: the module now targets Silverstripe 5 (`silverstripe/recipe-cms` `^5`). The composer lock delta was not supplied, so exact resolved versions are unknown.

### ⚠️ Review carefully
- **User data deletion:** Members whose first name is "Default Admin" or "DefaultAdmin" (other than the current default admin) are deleted on every `dev/build` and CLI flush. Check that no real account uses those names.
- **Autoloading:** The new `Security` class lives in `src/Api/` but declares the namespace `Sunnysideup\CoreModules\Tasks`. If the autoloader is PSR-4, the class may not load, and the extension that calls it would then fail on `dev/build`.
- **Environment and access control:** The dev maintenance gate behaves differently.
  - Setups that relied on `X-Forwarded-For` will now be blocked unless the real address is allowed.
  - Non-CLI visitors are blocked unless `SS_ALLOW_AS_DEV_SITE` is set.
  - Check the value of `SS_ALLOW_AS_DEV_SITE` in each non-live environment.
- **Sessions:** `HybridSession::init` is now called automatically with `SS_SESSION_KEY`. Check this does not clash with existing session setup.
- **File modification:** The prune task can now rewrite the project's `composer.json` automatically on CLI dev flushes. It leaves a `.bak` file behind, which you may not want committed.
- **Dependency changes:** The move to Silverstripe 5 and `5.x-dev` branches, plus removed packages (`vendor-plugin`, `mimevalidator`, `flush-front-end`), could change behaviour. Dev branches are unpinned, so builds may not be reproducible.
