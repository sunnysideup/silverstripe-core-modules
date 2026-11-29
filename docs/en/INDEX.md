# tl;dr

set in .env for local dev:

```.env
SS_ALLOW_AS_DEV_SITE=true
```

Set on live site TEMPORARILY:

```.env
SS_ALLOW_AS_DEV_SITE="123.123.123.123." # your ip address
```

## Outstanding issues (Silverstripe 6 review)

- composer.json (suggest): many modules (e.g. sunnysideup/dataobjectsorter, lekoala/silverstripe-encrypt, silverleague/ideannotator, dnadesign/silverstripe-elemental*, tractorcow/silverstripe-fluent, silverstripe/userforms, silverstripe/blog) were not checked for Silverstripe 6 compatibility and remain in `suggest` - minor.
- src/Api/Security.php: `is_local_environment()` trusts the HTTP Host header (spoofable); `allow_dev()` is not called in this repo, so only matters if used from a project - minor.
- src/Api/Security.php: namespace is `Tasks` but the file is in `Api/` - minor (works with the SS manifest).
- _config/csp.yml: requires firesphere/cspheaders, which is not in composer.json - minor.
