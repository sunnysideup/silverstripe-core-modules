# Silverstripe core modules

[![Latest Stable Version](https://poser.pugx.org/sunnysideup/core-modules/version)](https://packagist.org/packages/sunnysideup/core-modules)
[![License](https://poser.pugx.org/sunnysideup/core-modules/license)](https://packagist.org/packages/sunnysideup/core-modules)
[![Monthly Downloads](https://poser.pugx.org/sunnysideup/core-modules/d/monthly)](https://packagist.org/packages/sunnysideup/core-modules)

## TL;DR

A Silverstripe recipe: one `composer require` that installs the modules we put on (nearly) every Silverstripe 6 site we build.
It covers a better CMS experience, security and login, SEO basics, error reporting, and housekeeping for images, files and the database.

It also adds a few things of its own (see [What this module does itself](#what-this-module-does-itself)).

Related recipes:

- [core-modules-dev](https://github.com/sunnysideup/silverstripe-core-modules-dev): dev-only requirements.
- [core-modules-elemental](https://github.com/sunnysideup/silverstripe-core-modules-elemental): Elemental (content blocks) requirements.

## Requirements

See [composer.json](composer.json) for details.

### Suggested modules

See [composer.json](composer.json). Each suggestion has a short description.

## Installation

```shell
composer require sunnysideup/core-modules
```

## What this module does itself

- `_config.php`:
  - **Non-live sites (dev mode):** visitors see "Site under urgent maintenance" unless `SS_ALLOW_AS_DEV_SITE` is `true` (no gate, for local machines) or lists their IP address. Localhost is always allowed, and the command line is never blocked.
  - **Test and live sites:** when running `/dev/*` or the command line, it complains if `SS_MFA_SECRET_KEY` or `SS_SESSION_KEY` is missing from `.env`, and it starts `HybridSession` with `SS_SESSION_KEY`.
- `Sunnysideup\CoreModules\Api\Security`: removes stale "Default Admin" members on flush / dev/build, so a database copied from another environment stays clean. Also holds the dev-site IP allow-list checks.
- `CleanDefaultAdminMemberExtension`: runs that clean-up on `dev/build`.
- `PruneProjectComposerRequirements` task: removes requirements from the project `composer.json` that are already installed by another package. Runs automatically on flush in dev mode.
- `EnforceMFASiteConfigExtension`: on `dev/build` of test and live sites, if a `SiteConfig` does not require MFA yet, it sets `MFARequired` and (if empty) `MFAGracePeriodExpires` to `default_mfa_required_from` (default `+2 months` from when `dev/build` runs; any `strtotime()` value such as `2027-02-15` works, set in YAML; empty disables). If MFA is already required, nothing changes. Dev sites are left alone. Registered in `_config/enforce-mfa.yml`.
- `DefaultAdminEnforcementManager`: replaces the MFA module's `EnforcementManager` (via Injector, in `_config/enforce-mfa.yml`) so that on test and live sites the Default Admin must always register and use MFA straight away and cannot skip it, whatever the `SiteConfig` says. Dev sites, and sites with MFA disabled (`BYPASS_MFA`), are not affected.
- `_config/csp.yml`: sensible default security headers (referrer policy, HSTS, SRI, nonces) for the CSP headers module. The CSP policy itself is off by default and report-only in dev.
- `_config/default-admin.yml`: registers the default admin clean-up.

## Included modules and why

### Security, login and spam

| Module | Why |
| --- | --- |
| `silverstripe/mfa` | Multi-factor authentication for CMS users. |
| `silverstripe/totp-authenticator` | Authenticator app (TOTP) method for MFA. |
| `paragonie/constant_time_encoding` | Required by the TOTP / MFA code for safe encoding. |
| `silverstripe/login-forms` | Templates for the CMS login screens. |
| `silverstripe/hybridsessions` | Cookie / database sessions, so sessions work behind load balancers and survive deploys. Needs `SS_SESSION_KEY`. |
| `silverstripe/securityreport` | Report of CMS users and their access. |
| `lekoala/silverstripe-encrypt` | Encrypted database fields and files (CipherSweet) for sensitive data. |
| `silverstripe/spamprotection` | Common API for spam protection on forms. |
| `undefinedoffset/silverstripe-nocaptcha` | Google reCAPTCHA field and spam protector. |
| `firesphere/cspheaders` | Content Security Policy and other security headers (HSTS, SRI, nonces). Defaults are in `_config/csp.yml`. |
| `sunnysideup/basic-auth-better` | Basic auth for staging sites, covering pages and files. |

### CMS niceties for editors

| Module | Why |
| --- | --- |
| `sunnysideup/cms-niceties` | Small formatting and CMS field improvements. |
| `sunnysideup/cms_edit_link_field` | "Edit in CMS" link for any object. |
| `sunnysideup/dashboard-welcome-quicklinks` | Welcome screen with quick links for users. |
| `sunnysideup/avoid-child-deletion` | Stops accidental deletion of pages with children, or the home page. |
| `silverstripe/htmleditor-tinymce` | The TinyMCE rich text editor, now a separate module in Silverstripe 6. |
| `sunnysideup/cleaner_tinymce_config` | Simpler and cleaner TinyMCE configuration. |
| `sunnysideup/perfect_cms_images` | Tells editors the right image size and applies it everywhere. |
| `sunnysideup/duplicate-urlsegments` | Fixes duplicate URL segments (e.g. `my-page-2`). |
| `sunnysideup/search-on-version-status` | Search by version status (draft / modified / published). |
| `sunnysideup/model-admin-many-tabs` | Many tabs for one model in ModelAdmin. |
| `sunnysideup/export-all-from-modeladmin` | Export all fields from ModelAdmin, not only the visible ones. |
| `sunnysideup/yes-no-any-filter` | Fixes boolean search filters in the ORM. |
| `sunnysideup/dataobjectsorter` | Sort records and edit single fields in bulk. |
| `sunnysideup/site-wide-search` | Search the whole site from the CMS. |
| `sunnysideup/branding` | Sunny Side Up branding of the CMS (SSU use only). |
| `silverstripe/lumberjack` | Manage child pages in a GridField on the parent page. |
| `symbiote/silverstripe-gridfieldextensions` | Extra GridField components (inline editing, sortable rows, add-existing). |
| `undefinedoffset/sortablegridfield` | Drag and drop sorting in a GridField. |
| `bigfork/silverstripe-grouped-cms-menu-fork` | Groups the CMS left-hand menu so large sites stay navigable. |

### Fields

| Module | Why |
| --- | --- |
| `sunnysideup/email_address_database_field` | Email address database field. |
| `sunnysideup/phone_field` | Phone field for database and forms. |
| `sunnysideup/silverstripe-externalurlfield` | Database and form field for external URLs. |

### SEO and front end

| Module | Why |
| --- | --- |
| `sunnysideup/metatags` | Meta tags and other SEO tools. |
| `wilr/silverstripe-googlesitemaps` | XML sitemap for search engines. |
| `sunnysideup/googleanalyticsbasics` | Google Analytics. |
| `sunnysideup/share_this_simple` | Simple share links. |
| `sunnysideup/simple-template-caching` | Cache helpers for templates. |
| `sunnysideup/webpack_requirements_backend` | Requirements backend that works with webpack builds. |

### Errors, performance and hosting

| Module | Why |
| --- | --- |
| `sunnysideup/sentry-made-easy` | Sentry error logging. |
| `sunnysideup/sitehost-cache-purge` | Hooks the site to the SiteHost cache so it can be purged. |
| `sunnysideup/release` | Auto-release of the latest version of a branch. |
| `sunnysideup/test-email` | Check that email is working. |
| `sunnysideup/flush` | Better `DB::alteration_message` output for tasks and dev/build. |

### Database and file housekeeping

| Module | Why |
| --- | --- |
| `sunnysideup/database-migrations` | Atomic migrations as build tasks, recommended on dev/build and recorded in the database. |
| `sunnysideup/dataintegritytests` | Finds obsolete fields and data-structure errors. |
| `sunnysideup/version-pruner` | Prunes version tables to keep the database small. |
| `sunnysideup/silverstripe-garbage-collector` | Cleans out old records. |
| `sunnysideup/silverstripe-unused-file-report` | Report of files that are probably not used. |
| `sunnysideup/assets_overview` | File browser (administrators only) to find, merge and clean up files, in the database and on disk. |
| `sunnysideup/resize-all-images` | Resizes oversized images in assets. |
| `sunnysideup/permission_provider` | Sets up groups, roles and users in one go. |
| `sunnysideup/sanitise-class-name` | Converts class names to hyphens and back, for use in URLs and CSS. |

## Removed modules

- `sunnysideup/silverstripe-schema` (schema.org structured data) is no longer included. Sites that use it need to `composer require sunnysideup/silverstripe-schema` themselves.

## Configuration

Add these to `.env` as needed:

| Variable | Used for |
| --- | --- |
| `SS_ALLOW_AS_DEV_SITE` | Dev mode only: `true` for no gate, or a comma separated list of allowed IP addresses. |
| `SS_IS_LOCAL_MACHINE` | Set to `true` on a local development machine only. |
| `SS_MFA_SECRET_KEY` | Required for MFA. |
| `SS_SESSION_KEY` | Required for hybrid sessions. |

Default security headers are in `_config/csp.yml`. Override them in `app/_config`.

## Contributing

We welcome any contributions. Please open an issue or pull request on GitHub.

## Paid assistance

You can pay us to create an improved / adapted version of this module for your own projects. Please contact us if you like to find out more: [www.sunnysideup.co.nz](http://www.sunnysideup.co.nz).

## Author

Sunny Side Up Ltd.

## Care to see more modules?

To find other modules, please visit [ssmods.com](http://ssmods.com/).
