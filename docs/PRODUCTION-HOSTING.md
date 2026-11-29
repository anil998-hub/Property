# Property — Production hosting guide

Drupal 10.6 · Composer-managed · drush 13 · PHP 8.3 · the **project root is the docroot** (no `web/` directory).

This guide covers the following, with copy-paste snippets and a short *why* for each:

- how the site's settings are layered per environment
- what to set on a production server
- how to deploy
- how to verify the result

The example server files live in [`docs/server-config/`](server-config/), and the deploy script is [`scripts/deploy.sh`](../scripts/deploy.sh).

> `docs/`, `scripts/` and `assets/` sit inside the web root, so `.htaccess` returns 403 for them, as it does for `*.md`. Keep secrets out of all of them anyway.

---

## 0. How settings are layered

| File | Committed? | Loaded when | Contains |
|---|---|---|---|
| `sites/default/settings.php` | **yes** | always | Shared settings only: config sync dir, file paths, the environment switch. **No secrets.** |
| `sites/default/settings.production.php` | **yes** | `DRUPAL_ENV=production` | DB from env vars, page `max_age`, Redis (fail-safe), hidden errors, trusted hosts, reverse-proxy placeholders, hardening. **No secrets.** |
| `sites/default/services.production.yml` | **yes** | `DRUPAL_ENV=production` | Twig debug off, `auto_reload` off, cache on; renderer debug off; no cacheability debug headers |
| `sites/default/settings.local.php` | **no** (gitignored) | always, **last** if present | Local: DB, salt, debugging. On a server: optional server-only secrets. |
| `sites/default/services.local.yml` | **no** (gitignored) | not production, if present | Twig debug on (local only) |
| `*.example` next to them | **yes** | never | Templates for the two local files |
| `config/sync/` | **yes** | `drush cim` | Shared configuration. **Never** put environment tuning here. |

`config/sync/system.performance.yml` deliberately holds `cache.page.max_age: 0` with CSS/JS aggregation **on**. Production gets its `max_age` from `settings.production.php` (a `$config` override, which `drush cex` never exports). Local debugging turns aggregation off in `settings.local.php` only.

### Environment variables

Set these in the **PHP-FPM pool** (example: [`server-config/php-fpm-pool-env.conf`](server-config/php-fpm-pool-env.conf)) or the Apache vhost (`SetEnv`), **and** in the shell that runs drush and the deploy script (for example in the deploy user's `~/.profile`, or `/etc/environment`, readable only by that user).

| Variable | Required | Example | Notes |
|---|---|---|---|
| `DRUPAL_ENV` | **yes** | `production` | Without it, none of the production settings load |
| `DRUPAL_DB_NAME` / `DRUPAL_DB_USER` / `DRUPAL_DB_PASSWORD` | **yes** | `property` / `property` / … | |
| `DRUPAL_DB_HOST` / `DRUPAL_DB_PORT` | no | `127.0.0.1` / `3306` | defaults shown |
| `DRUPAL_HASH_SALT` | **yes** | copy from the current server | **Reuse the existing production value**, because changing it invalidates form tokens, one-time login links and image-style URLs |
| `DRUPAL_TRUSTED_HOSTS` | **yes** | `^www\.example\.com$,^example\.com$` | comma-separated regular expressions |
| `DRUPAL_PAGE_CACHE_MAX_AGE` | no | `900` | seconds; default 900 |
| `DRUPAL_REDIS_HOST` / `_PORT` / `_PASSWORD` / `_PREFIX` | no | `127.0.0.1` / `6379` | Redis is used only if this is set (§5) |
| `DRUPAL_PRIVATE_PATH` / `DRUPAL_TMP_PATH` | recommended | `/var/www/property-private` | outside the web root |

A server that can't use environment variables can put the same values in a root-owned, gitignored `sites/default/settings.local.php`. Keep `DRUPAL_ENV=production` set either way.

### ⚠️ First deploy of this structure (one-off)

Until now `sites/` was never in Git, so the server has its own hand-made `settings.php`. The committed `settings.php` will **replace** it.

1. Back up the server's `sites/default/settings.php` (and any `services.yml`).
2. Copy the **`hash_salt`** and the **database credentials** from it into the environment variables above (or into a server-only `settings.local.php`).
3. Set `DRUPAL_ENV=production` for PHP-FPM/Apache **and** for the deploy shell, then reload PHP-FPM.
4. Only then deploy the new code.
5. The server's old `services.yml` is no longer loaded. Production uses `services.production.yml`.

---

## 1. PHP 8.3 + OPcache

```ini
; /etc/php/8.3/fpm/conf.d/90-drupal-production.ini   (full file: server-config/php-opcache.ini)
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=50000
opcache.validate_timestamps=0
realpath_cache_size=4096K
realpath_cache_ttl=600
```

**Why:** OPcache keeps compiled PHP in memory. Drupal, contrib, `vendor/` and compiled Twig add up to tens of thousands of files, so 256 MB with room for 50k files avoids eviction. `validate_timestamps=0` stops PHP from checking every file on every request. A large `realpath_cache` saves filesystem lookups for Drupal's many includes.

**Consequence:** PHP never notices changed files, so **OPcache must be reset on every deploy**:

```bash
sudo systemctl reload php8.3-fpm          # simplest; the deploy script does this
# or, without a reload, call opcache_reset() through the web SAPI (not the CLI):
# a one-off protected PHP endpoint, or cachetool:  cachetool opcache:reset --fcgi=/run/php/php8.3-fpm.sock
```

---

## 2. MySQL / MariaDB

```ini
# /etc/mysql/conf.d/90-drupal-production.cnf   (full file: server-config/mysql-production.cnf)
[mysqld]
innodb_buffer_pool_size = 256M
table_open_cache        = 400
slow_query_log          = 1
long_query_time         = 1
slow_query_log_file     = /var/log/mysql/slow.log
transaction_isolation   = READ-COMMITTED
max_allowed_packet      = 64M
```

**Why:**
- The database is about 63 MB. A 256 MB buffer pool holds all data and indexes in RAM.
- Drupal has about 180 tables, so 400 open tables avoids reopening them constantly.
- The slow query log shows which Views or queries take more than 1 s.
- Drupal recommends `READ-COMMITTED` (the site's connection already sets it per session).

**The local XAMPP values (`innodb_buffer_pool_size=16M`, `table_open_cache=64`) are intentionally unchanged.** Apply these settings on production only.

---

## 3. HTTP/2 or HTTP/3 with TLS, Brotli, gzip

- **Apache:** see [`server-config/apache-vhost.conf`](server-config/apache-vhost.conf). It uses `Protocols h2 http/1.1`, TLS 1.2/1.3, HSTS, PHP-FPM via `proxy_fcgi` (HTTP/2 doesn't work with mod_php and prefork), and `BROTLI_COMPRESS` for clients that accept `br`. Apache has no HTTP/3; a CDN can add it.
- **nginx:** see [`server-config/nginx-server.conf`](server-config/nginx-server.conf). It sets `http2 on`, optional HTTP/3 (QUIC), `brotli on` and `gzip on`. **nginx ignores `.htaccess`**, so the security and caching rules are repeated there.

**Keep gzip in `.htaccess`.** It is appended to Drupal's scaffolded `.htaccess` by `composer.json` (`extra.drupal-scaffold.file-mapping` → `assets/scaffold/htaccess-append.txt`), so `composer install` re-creates it. Don't remove that mapping, and don't edit `.htaccess` by hand, because the scaffold overwrites manual edits.

**Why:** HTTP/2 multiplexes the page's ~25–55 requests over one connection. Brotli is 15–20 % smaller than gzip for HTML, CSS and JS, and gzip remains the fallback. Drupal's pre-compressed CSS/JS aggregates (`*.css.gz`, `*.js.gz`) are served as-is and never compressed twice.

### 3a. The live server runs OpenLiteSpeed (CyberPanel)

Production is **OpenLiteSpeed with lsphp 8.3**, not Apache or nginx. Things to know:

- **OpenLiteSpeed ignores `<FilesMatch>` with `Require all denied` in `.htaccess`, but it honours `RewriteRule`.** Every file protection must therefore *also* exist as a `RewriteRule [F]`. These live in `assets/scaffold/htaccess-append.txt` (sensitive file types, `*.md`, backups and dumps in the root, `db/`, `docs/`, `scripts/`, `assets/`, `core/*.txt`). After changing protections, check them **on the server** (§11 Security), because a passing check on Apache proves nothing about OpenLiteSpeed.
- **Environment variables:** OpenLiteSpeed doesn't pass Apache `SetEnv`. The server therefore uses a **server-only `sites/default/settings.local.php`**, which loads `settings.production.php` and `services.production.yml` itself and holds the DB credentials, hash salt and trusted hosts. It works the same for the web server and for drush. This replaces `DRUPAL_ENV` on this host.
- **Restart / OPcache reset:** `/usr/local/lsws/bin/lswsctrl restart` (graceful) instead of reloading PHP-FPM.

---

## 3b. Security headers

| Header | Value | Sent by | Scope |
|---|---|---|---|
| `Strict-Transport-Security` | `max-age=31536000` (no `includeSubDomains`, no `preload`) | Security Kit module (`config/sync/seckit.settings.yml`) | every page |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | Security Kit | every page |
| `X-Frame-Options` | `SAMEORIGIN` | Security Kit | every page |
| `X-Content-Type-Options` | `nosniff` | Drupal core | every response |
| `Content-Security-Policy` | allowlist, see below | `property.theme` → `property_security_headers()` | **public pages only** (admin pages, which use Claro, get none) |
| `Permissions-Policy` | camera, microphone, geolocation, payment, sensors and USB off; fullscreen allowed | `property.theme` | public pages only |

**The CSP** allows the site itself plus exactly the third parties the pages use:
- `cdn.jsdelivr.net` (Fancybox, Swiper, Bootstrap)
- `cdnjs.cloudflare.com` (Font Awesome)
- Google Fonts
- Google Tag and Analytics
- reCAPTCHA (`www.google.com`, `www.gstatic.com`)
- YouTube and Google embeds

`'unsafe-inline'` stays for scripts and styles because the templates use `onclick=""` handlers, inline `<script>` and `style=""` attributes. `upgrade-insecure-requests` is added on HTTPS only.

**Adding a new third-party service** (a chat widget, a map, a new tracking tag): add its origin to the right directive in `property_security_headers()` in `themes/custom/property/property.theme`. Otherwise the browser blocks it and the console shows `Refused to load … Content Security Policy`. Test in the browser console before deploying.

**HSTS** tells browsers to use HTTPS only for this hostname for a year. Keep the site on HTTPS. Add `includeSubDomains`/`preload` only once every subdomain of the main domain is HTTPS-only, because preload is hard to undo.

---

## 4. CDN / reverse proxy (Cloudflare, Fastly, Varnish)

Put the CDN in front of **anonymous** traffic, then enable the reverse-proxy block in `settings.production.php`:

```php
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = ['10.0.0.10', '10.0.0.0/24'];   // the proxy / CDN egress ranges
$settings['reverse_proxy_trusted_headers'] = \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_HOST | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PORT | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO | \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED;
```

**Why it stays correct:**
- **Who gets cached:** Drupal sends `Cache-Control: max-age=N, public` only for **anonymous, cacheable** responses. Logged-in users, and any response that depends on the session (forms with per-user tokens, the Math captcha on property pages), get `must-revalidate, no-cache, private`, which CDNs don't store. Authenticated responses are already `private` today, which the verification steps check.
- **Freshness:** Drupal tracks dependencies with **cache tags** (for example `node:12`, `node_list`). With a purge integration (the `purge` module plus `cloudflare`, `fastly`, `varnish_purger` or similar), saving content purges exactly the affected pages at the CDN. **Without a purge module, the CDN relies on the TTL**, so anonymous visitors may see content up to `max_age` seconds old (900 s by default, see §6).
- **Real visitor data:** with `reverse_proxy` configured, Drupal trusts `X-Forwarded-*` only from the listed addresses, so client IPs, HTTPS detection and flood control are correct.

Note that the property detail pages are currently **not** page-cacheable because of the Math captcha on the enquiry form (see `PERFORMANCE_AUDIT_REPORT.md` §7.2). A CDN won't cache them until that changes.

---

## 5. Redis (or Memcached) for cache bins

Redis support is **pre-wired and fail-safe** in `settings.production.php`, but it is inactive until all of the following are true:

1. `DRUPAL_REDIS_HOST` is set.
2. The **phpredis** extension is installed (`sudo apt install php8.3-redis`).
3. The **`drupal/redis` module** code is present. It is **not in `composer.json` yet**: adding it is a dependency change, so run `composer require drupal/redis` on a branch, test it, and commit `composer.json` and `composer.lock` together.
4. A connection to Redis succeeds at request time (0.5 s timeout).

If any of these fails, for example because Redis is down, the site silently keeps using the database cache. The module doesn't have to be *enabled*, because its services and namespace are registered from settings, but enabling it (`drush en redis`) adds its status report and UI.

```php
// What settings.production.php sets when Redis is available:
$settings['redis.connection']['interface'] = 'PhpRedis';
$settings['redis.connection']['host']      = getenv('DRUPAL_REDIS_HOST');
$settings['cache']['default']              = 'cache.backend.redis';
$settings['cache']['bins']['bootstrap']    = 'cache.backend.chainedfast';
$settings['cache']['bins']['discovery']    = 'cache.backend.chainedfast';
$settings['cache']['bins']['config']       = 'cache.backend.chainedfast';
$settings['cache_prefix']                  = 'property_';
```

**Why:** cache reads and writes are most of a cache miss's database traffic. Redis takes that load off MySQL and keeps the `cache_*` tables from growing. The probe connection costs well under 1 ms on a local Redis, and its benefit is that a Redis outage never takes the site down.

**Memcached** works the same way with the `memcache` module and the `php8.3-memcached` extension. Use one or the other, not both.

---

## 6. Page cache `max_age` (production only)

```php
// settings.production.php
$page_cache_max_age = (int) $env('DRUPAL_PAGE_CACHE_MAX_AGE', 900);
$config['system.performance']['cache']['page']['max_age'] = $page_cache_max_age;
```

Change it with `DRUPAL_PAGE_CACHE_MAX_AGE` (900–3600 s) or by editing the default in the file.

**Why:** this is how long **browsers and CDNs** may reuse anonymous HTML without asking Drupal. Drupal's own Internal Page Cache is tag-invalidated and not limited by it. Values in the 900 s range keep edits visible within 15 minutes when no CDN purge is installed. `config/sync` keeps `0`, so local and other environments don't send public caching headers.

---

## 7. CSS/JS aggregation

Aggregation is **on** in `config/sync`, and `settings.production.php` enforces it as well. **Why:** it turns about 95 CSS and 55 JS requests into 7 and 9, and the aggregates are served pre-gzipped. See the performance report.

To debug individual files **locally**, add this to `sites/default/settings.local.php` only, never to `config/sync`:

```php
$config['system.performance']['css']['preprocess'] = FALSE;
$config['system.performance']['js']['preprocess'] = FALSE;
```

---

## 8. Twig debug off everywhere except local

- **Production:** `services.production.yml` sets `twig.config.debug: false`, `auto_reload: false`, `cache: true`, renderer debug off, and no cacheability headers.
- **Local:** copy `services.local.yml.example` to `services.local.yml` (gitignored). That turns on Twig debug, `auto_reload` and render-cache debug. `settings.php` loads it only when `DRUPAL_ENV` is **not** `production`.

**Why:** Twig debug adds hundreds of HTML comments per page (736 on the homepage) and template paths. `auto_reload: false` saves a file check per template per request. Compiled templates change only on deploy, and `drush cr` clears them.

---

## 9. Commit `composer.lock`

`composer.lock` is now committed (it used to be gitignored). Every environment runs `composer install`, which installs exactly the locked versions, and **never** `composer update` on a server.

`composer.json` sets `"config": { "platform": { "php": "8.3.29" } }`, so the lock is always resolved for production's PHP, regardless of the PHP version on the machine running Composer. drush is in `require`, not `require-dev`, so `composer install --no-dev` keeps it for deploys.

**Local XAMPP note:** XAMPP ships PHP 8.2.4, but drush 13 needs 8.3. Composer's generated runtime check (`vendor/composer/platform_check.php`) would therefore stop the local site. After any local `composer install`, run this until XAMPP has PHP 8.3:

```bash
composer dump-autoload --ignore-platform-req=php
```

drush runs locally with `DRUSH_NO_MIN_PHP=1`. Production on 8.3 needs neither.

---

## 10. Deploying

[`scripts/deploy.sh`](../scripts/deploy.sh) is an **example**, so review it before use. On the server, after checking out the new code:

```bash
export DRUPAL_ENV=production   # plus the other DRUPAL_* variables, or load them from the profile
SITE_URL=https://www.example.com ./scripts/deploy.sh
```

It runs these steps, stopping at the first error:
1. `composer install --no-dev --optimize-autoloader`
2. Turn maintenance mode on.
3. `drush updb -y`
4. `drush cim -y`
5. `drush cr`, then turn maintenance mode off.
6. `systemctl reload php8.3-fpm` (the OPcache reset).
7. A **smoke test**: home and login must return 200, `settings.php` and `config/sync/*.yml` must return 403, and it prints the response headers, `drush status` and `drush config:status`.

`drush deploy` is a one-command alternative for steps 3–5 that also runs deploy hooks.

---

## 11. Verification checklist (after deployment)

Run these on the server, or from your machine for the `curl` checks. Replace `https://SITE`.

**PHP / OPcache**
```bash
php-fpm8.3 -i | grep -E "opcache\.(enable|memory_consumption|validate_timestamps|max_accelerated_files)|realpath_cache_size"
php -i | grep -E "opcache|realpath"        # CLI view; FPM may differ (check the FPM conf.d)
```
Expected (FPM): `opcache.enable => On`, `opcache.memory_consumption => 256`, `opcache.validate_timestamps => Off`, `realpath_cache_size => 4096K`.

**Drupal**
```bash
drush status                                              # Drupal version, DB connected, bootstrap successful
drush php:eval 'echo getenv("DRUPAL_ENV"), PHP_EOL;'      # production
drush config:get system.performance                       # shows the STORED value: max_age 0
drush php:eval 'echo \Drupal::config("system.performance")->get("cache.page.max_age"), PHP_EOL;'   # 900 (with overrides)
drush php:eval 'echo \Drupal::config("system.logging")->get("error_level"), PHP_EOL;'             # hide
drush config:status                                       # "No differences"
```
`drush config:get` shows the value stored in the database and config sync (`0`). The overridden runtime value (`900`) comes from `\Drupal::config()`, which is the one that matters.

**HTTP headers**
```bash
# Anonymous homepage, requested twice (the second response should be a HIT):
curl -sI -H 'Accept-Encoding: br, gzip' https://SITE/ | grep -iE "cache-control|x-drupal-cache|x-drupal-dynamic-cache|content-encoding|alt-svc"
curl -sI -H 'Accept-Encoding: br, gzip' https://SITE/ | grep -iE "cache-control|x-drupal-cache"
```
Expected for anonymous users:
- `Cache-Control: max-age=900, public`
- `X-Drupal-Cache: HIT` on the second request
- `Content-Encoding: br` (or `gzip`)
- `alt-svc` only if HTTP/3 is enabled (nginx or the CDN)

The property detail pages will show `X-Drupal-Cache: UNCACHEABLE` and `private` until the captcha is replaced. That's expected for now.

```bash
# HTTP/2:
curl -sI --http2 https://SITE/ | head -1              # HTTP/2 200
# Authenticated responses must be private. Log in in a browser, copy the session cookie, then:
curl -sI -H 'Cookie: SSESS…=…' https://SITE/ | grep -iE "cache-control|x-drupal-cache"
```
Expected for authenticated users: `Cache-Control: must-revalidate, no-cache, private`, and no `X-Drupal-Cache: HIT`.

**MySQL**
```sql
SHOW VARIABLES LIKE 'innodb_buffer_pool_size';   -- 268435456 (256M) or more
SHOW VARIABLES LIKE 'table_open_cache';          -- 400 or more
SHOW VARIABLES LIKE 'slow_query_log';            -- ON
SHOW VARIABLES LIKE 'long_query_time';           -- 1.000000
```

**Redis** (only once enabled, §5)
```bash
# The most reliable check is which backend class actually serves a cache bin:
drush php:eval 'echo get_class(\Drupal::cache("render")), PHP_EOL;'
#   Drupal\redis\Cache\PhpRedis      → Redis is active
#   Drupal\Core\Cache\DatabaseBackend → Redis is not used (missing extension, module code, env var or connection)
redis-cli info stats | grep -E "keyspace_hits|keyspace_misses"   # hits should grow while browsing
redis-cli --scan --pattern 'property_*' | head                   # keys exist under the prefix
```

**Security**
```bash
for p in sites/default/settings.local.php config/sync/system.site.yml composer.lock composer.json README.md \
         core/CHANGELOG.txt "db/property%20(2).sql" sitesbackup.zip docs/PRODUCTION-HOSTING.md scripts/deploy.sh; do
  curl -s -o /dev/null -w "%{http_code} /$p\n" "https://SITE/$p"; done        # all 403 (or 404)

# Security headers (or scan https://securityheaders.com/?q=SITE):
curl -sI https://SITE/ | grep -iE "^(strict-transport-security|content-security-policy|referrer-policy|permissions-policy|x-frame-options|x-content-type-options)"
```

---

## 12. Security updates

**Done on 2026-11-29.** All 37 advisories in 4 packages were fixed:
- drupal/core 10.6.15 → **10.6.23**
- drupal/webform 6.3.0 → **6.3.1** (including a Critical remote code execution)
- drupal/captcha 2.0.10 → **2.0.12**
- twig/twig 3.28.0 → **3.31.1** (core 10.6.17+ fixed the Twig 3.30+ incompatibility that had forced the 3.28 pin)
- Symfony 6.4.52 patch releases pinned by core

Two database updates ran (captcha session IDs, system install state), and no configuration changed. `composer audit` now reports no advisories.

Repeat this process whenever new advisories appear (check monthly, or subscribe to https://www.drupal.org/security). Use a **separate, tested task**:

1. **List what's pending:**
   ```bash
   composer outdated "drupal/*"
   drush pm:security          # or: composer audit
   ```
2. **Update on a branch**, then run the database updates and export config:
   ```bash
   git switch -c security-updates
   composer update "drupal/core-*" --with-all-dependencies   # then the flagged contrib modules
   drush updb -y
   drush cex -y && git diff config/sync                       # review every config change
   ```
   Test on **staging**: the five key pages, forms (enquiry and contact), login, admin and image styles.
3. **Commit `composer.json` and `composer.lock` together** (plus any `config/sync` changes), then deploy with the usual process (§10).

---

## 13. Repo hygiene (current state)

| Check | State |
|---|---|
| `composer.lock` gitignored? | **No.** It is committed (the old ignore lines were removed). |
| `sites/default/settings.local.php` | **Gitignored** |
| `sites/default/services.local.yml` | **Gitignored** |
| `sites/default/settings.php`, `settings.production.php`, `services.production.yml`, `*.example` | **Committed** (no secrets) |
| `sites/*/files/`, `private/`, scaffold-generated `default.*` / `example.*` / `development.services.yml` | Gitignored |
| `config/sync/system.performance.yml` | `cache.page.max_age: 0`, `css.preprocess: true`, `js.preprocess: true`. Production values come from `settings.production.php`. |
