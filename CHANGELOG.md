# Changelog

## [Unreleased] — from 768657b to 9e2105d (2026-12-14)

### Changed
- `EnforceMFASiteConfigExtension::default_mfa_required_from` now defaults to `+2 months`, relative to when `dev/build` runs, instead of a fixed date. Any `strtotime()` value (e.g. `2027-02-15`) still works; an empty or invalid value disables it.

### Notes
- README updated to describe the new default.

## [Unreleased] — from 768657b to 768657b (2026-12-14)

Baseline: vetting starts here. Earlier commits were not vetted by this tool.

