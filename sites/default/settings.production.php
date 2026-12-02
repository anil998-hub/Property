<?php

// phpcs:ignoreFile

/**
 * @file
 * Production-only settings. Committed; contains NO secrets.
 *
 * Loaded by settings.php only when DRUPAL_ENV=production. Secrets and
 * host-specific values are read from environment variables (set them in the
 * PHP-FPM pool / Apache vhost AND in the shell that runs drush), or can be
 * overridden in a gitignored settings.local.php on the server, which
 * settings.php includes after this file.
 *
 * See docs/PRODUCTION-HOSTING.md for every variable used below.
 */

/**
 * Small helper: read an environment variable with a default.
 */
$env = static function (string $name, $default = NULL) {
  $value = getenv($name);
  return ($value === FALSE || $value === '') ? $default : $value;
};

// ---------------------------------------------------------------------------
// Database (from environment).
// ---------------------------------------------------------------------------
$databases['default']['default'] = [
  'driver' => 'mysql',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
  'database' => $env('DRUPAL_DB_NAME'),
  'username' => $env('DRUPAL_DB_USER'),
  'password' => $env('DRUPAL_DB_PASSWORD', ''),
  'host' => $env('DRUPAL_DB_HOST', '127.0.0.1'),
  'port' => $env('DRUPAL_DB_PORT', '3306'),
  'prefix' => '',
  'isolation_level' => 'READ COMMITTED',
];

// The hash salt is read from DRUPAL_HASH_SALT in settings.php. Keep the value
// the site already uses in production; changing it invalidates form tokens,
// one-time login links and image style URLs.

// ---------------------------------------------------------------------------
// Canonical site URL.
// ---------------------------------------------------------------------------

// Absolute base URL for the XML sitemap. Without it, a sitemap generated
// from the command line (drush, deploy scripts) has no host to use and
// writes "http://default/..." into every <loc>. Override with
// DRUPAL_BASE_URL if the domain changes.
$config['simple_sitemap.settings']['base_url'] = $env('DRUPAL_BASE_URL', 'https://realestate.heavengoldinfotech.com');

// ---------------------------------------------------------------------------
// Caching and performance.
// ---------------------------------------------------------------------------

// Browser / CDN max-age for anonymous, cacheable HTML (seconds). Drupal only
// sends public Cache-Control for anonymous cacheable responses; authenticated
// and uncacheable responses stay "private, no-cache". Change here or via the
// DRUPAL_PAGE_CACHE_MAX_AGE environment variable (900–3600 recommended).
$page_cache_max_age = (int) $env('DRUPAL_PAGE_CACHE_MAX_AGE', 900);
$config['system.performance']['cache']['page']['max_age'] = $page_cache_max_age;

// Aggregation is already on in config/sync; enforce it in production anyway.
$config['system.performance']['css']['preprocess'] = TRUE;
$config['system.performance']['js']['preprocess'] = TRUE;

// ---------------------------------------------------------------------------
// Redis cache backend (optional, fail-safe).
//
// Enabled only when ALL of the following are true, so the site keeps running
// on the database cache if any of them is missing:
//   1. DRUPAL_REDIS_HOST is set (opt-in per server);
//   2. the phpredis extension is loaded;
//   3. the drupal/redis module code is present (composer require drupal/redis);
//   4. a Redis connection succeeds right now (0.5 s timeout), so a Redis
//      outage degrades to the database cache instead of breaking the site.
// The module does not have to be enabled for the cache backend to work: its
// services file and namespace are registered here directly.
// ---------------------------------------------------------------------------
$redis_host = $env('DRUPAL_REDIS_HOST');
$redis_module = $app_root . '/modules/contrib/redis';
if ($redis_host && extension_loaded('redis') && file_exists($redis_module . '/redis.services.yml')) {
  $redis_port = (int) $env('DRUPAL_REDIS_PORT', 6379);
  $redis_password = $env('DRUPAL_REDIS_PASSWORD');
  $redis_available = FALSE;
  try {
    $probe = new \Redis();
    if (@$probe->connect($redis_host, $redis_port, 0.5)) {
      $redis_available = $redis_password === NULL || $probe->auth($redis_password);
    }
    $probe->close();
  }
  catch (\Throwable $e) {
    $redis_available = FALSE;
  }

  if ($redis_available) {
    $settings['redis.connection']['interface'] = 'PhpRedis';
    $settings['redis.connection']['host'] = $redis_host;
    $settings['redis.connection']['port'] = $redis_port;
    if ($redis_password !== NULL) {
      $settings['redis.connection']['password'] = $redis_password;
    }
    // Keeps keys separate if several sites share one Redis instance.
    $settings['cache_prefix'] = $env('DRUPAL_REDIS_PREFIX', 'property_');

    $settings['container_yamls'][] = $redis_module . '/redis.services.yml';
    $settings['container_yamls'][] = $redis_module . '/example.services.yml';
    $class_loader->addPsr4('Drupal\\redis\\', $redis_module . '/src');

    // All cache bins use Redis by default...
    $settings['cache']['default'] = 'cache.backend.redis';
    // ...except these, which are tiny, read on every request before the
    // container is fully built, and are fine in APCu/memory/database.
    $settings['cache']['bins']['bootstrap'] = 'cache.backend.chainedfast';
    $settings['cache']['bins']['discovery'] = 'cache.backend.chainedfast';
    $settings['cache']['bins']['config'] = 'cache.backend.chainedfast';
  }
}

// ---------------------------------------------------------------------------
// Security and hardening.
// ---------------------------------------------------------------------------

// Never show PHP errors to visitors; they are still logged.
$config['system.logging']['error_level'] = 'hide';

// Host header protection. Set DRUPAL_TRUSTED_HOSTS to a comma-separated list
// of regular expressions, e.g. '^www\.example\.com$,^example\.com$'.
if ($trusted = $env('DRUPAL_TRUSTED_HOSTS')) {
  $settings['trusted_host_patterns'] = array_map('trim', explode(',', $trusted));
}
// Or hard-code them (no secrets involved):
# $settings['trusted_host_patterns'] = [
#   '^www\.example\.com$',
#   '^example\.com$',
# ];

// Reverse proxy / CDN (Cloudflare, Fastly, Varnish, load balancer).
// Uncomment once the site sits behind one, and list the proxy addresses so
// Drupal trusts X-Forwarded-* only from them (client IP, HTTPS detection).
# $settings['reverse_proxy'] = TRUE;
# $settings['reverse_proxy_addresses'] = ['10.0.0.10', '10.0.0.0/24'];
# $settings['reverse_proxy_trusted_headers'] = \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_HOST | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PORT | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO | \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED;

// Private files (webform attachments etc.) outside the web root, if used.
if ($private = $env('DRUPAL_PRIVATE_PATH')) {
  $settings['file_private_path'] = $private;
}
// Temporary files outside the web root.
if ($tmp = $env('DRUPAL_TMP_PATH')) {
  $settings['file_temp_path'] = $tmp;
}

// No UI-based code updates in production; deploy through Git + Composer.
$settings['allow_authorize_operations'] = FALSE;
$settings['update_free_access'] = FALSE;
$settings['rebuild_access'] = FALSE;
$settings['skip_permissions_hardening'] = FALSE;

// IndexNow (simple_sitemap_engines): verification key, served publicly at
// https://realestate.heavengoldinfotech.com/55e09f54-7224-432e-a17b-9b21e69af2a0.txt so search engines can
// confirm submissions come from this site. Not a secret; kept here (not in
// Drupal state) so it survives database copies and is the same on every deploy.
$settings['simple_sitemap_engines.index_now.key'] = '55e09f54-7224-432e-a17b-9b21e69af2a0';
