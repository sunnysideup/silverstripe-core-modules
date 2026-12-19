# Login recording

`Security.login_recording` is `true` (`_config/login-recording.yml`): every login attempt, password or one-time-code,
is stored in `LoginAttempt`. Those rows hold IP addresses, so delete old ones with your own retention rule.

# Password hashes (`_config/stale-passwords.yml`)

- **Cost.** `BlowfishRehashEncryptor` replaces core's `blowfish` encryptor under the same name (so stored hashes
  keep working). Cost is `blowfish_cost` (default 12; core is 10). When someone logs in and their hash has a lower cost,
  it is rewritten at the new cost (`rehash_on_login`, default true). Written with SQL, so no password rules,
  "password changed" email or history entry. The config block has `Before: '#coreencryptors'` on purpose:
  config arrays merge and `PasswordEncryptor` uses the first class listed.
- **`StalePasswordCleaner`** removes password hashes you do not want in a stolen database:
  1. weak hashes: any `PasswordEncryption` not in `allowed_algorithms` (default `blowfish`), and weak rows in `MemberPassword`;
  2. stale hashes: no successful login for `inactive_after` (default `-24 months`), CMS users `inactive_after_cms`
     (default `-6 months`). CMS = groups (and child groups) with `CMS_ACCESS*` or one of `cms_permission_codes`
     (default `ADMIN`; add your own, e.g. a shop admin code).
  Last activity = latest of: newest successful `LoginAttempt`, `Member.Created`, newest `MemberPassword`.
  The password, salt and (for stale members) password history are cleared; nothing else. The member logs in with a
  one-time code or "lost password". `lang/en.yml` makes core's "no password" login message say so.
- **It needs a login record.** `LoginAttempt` (`Security.login_recording` is switched on in `_config/login-recording.yml`)
  must keep successful rows longer than `inactive_after`. A period is skipped until the oldest `LoginAttempt` row is
  older than that period, so switching this on never clears everyone at once. `dry_run: true` only reports numbers.
- **Run it** from a daily task: `Sunnysideup\CoreModules\Security\StalePasswordCleaner::create()->run()` returns
  `['messages' => [...], 'counts' => [...]]`. Sites without a cron job do nothing: it runs on `dev/build` (not on dev
  environments, `run_on_dev_build`, default true). Sites with a daily task set `run_on_dev_build: false`.
- Silverstripe 6: uses only SQL plus `Permission`, `PermissionRoleCode` and `Group`; the encryptor extends
  `PasswordEncryptor_Blowfish`, which is the same in 6 (checked on the 6 branch, not run there).

# Security defaults (`_config/security.yml`)

- Passwords: minimum length 10, strength score 3, lowercase + uppercase + digits + punctuation, no reuse of the last 6.
- Forced SSL redirect on `live` and `test` (not on `dev`).

# tl;dr

set in .env for local dev:

```.env
SS_ALLOW_AS_DEV_SITE=true
```

Set on live site TEMPORARILY:

```.env
SS_ALLOW_AS_DEV_SITE="123.123.123.123." # your ip address
```
