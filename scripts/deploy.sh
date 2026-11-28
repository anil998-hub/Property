#!/usr/bin/env bash
#
# EXAMPLE deploy script for the Property Drupal site. Review and adapt before
# use; it is not run automatically by anything in this repository.
#
# Assumes:
#   - it runs on the production server, as the deploy user, from the project
#     root, AFTER the new code has been checked out (git pull / release dir);
#   - DRUPAL_ENV=production and the other DRUPAL_* variables are exported in
#     this shell (drush does not read the PHP-FPM pool environment);
#   - PHP 8.3 CLI and Composer 2.x are installed.
#
# Usage:  SITE_URL=https://www.example.com ./scripts/deploy.sh

set -euo pipefail

SITE_URL="${SITE_URL:?Set SITE_URL, e.g. https://www.example.com}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"
DRUSH="vendor/bin/drush"

if [ "${DRUPAL_ENV:-}" != "production" ]; then
  echo "DRUPAL_ENV is not 'production' in this shell; refusing to deploy." >&2
  exit 1
fi

echo "==> 1/6 Install dependencies exactly as locked (no dev packages)"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "==> 2/6 Maintenance mode on"
$DRUSH state:set system.maintenance_mode 1 --input-format=integer
$DRUSH cache:rebuild

echo "==> 3/6 Database updates"
$DRUSH updatedb -y

echo "==> 4/6 Import configuration from config/sync"
$DRUSH config:import -y

echo "==> 5/6 Clear caches, maintenance mode off"
$DRUSH cache:rebuild
$DRUSH state:set system.maintenance_mode 0 --input-format=integer
# Steps 3–5 are equivalent to `drush deploy`, which also runs deploy hooks.

echo "==> 6/6 Reset OPcache (validate_timestamps=0, so this is mandatory)"
sudo systemctl reload "$PHP_FPM_SERVICE"

echo "==> Smoke test"
fail=0
check() {
  local path="$1" expect="$2"
  local code
  code=$(curl -s -o /dev/null -w '%{http_code}' "${SITE_URL}${path}")
  if [ "$code" = "$expect" ]; then
    echo "  OK   $expect $path"
  else
    echo "  FAIL $code (expected $expect) $path"; fail=1
  fi
}
check "/" 200
check "/user/login" 200
check "/sites/default/settings.php" 403
check "/config/sync/system.site.yml" 403
# Anonymous HTML should be publicly cacheable with the configured max-age.
curl -sI "${SITE_URL}/" | grep -iE '^(cache-control|x-drupal-cache|content-encoding)' || true
$DRUSH status --fields=drupal-version,db-status,bootstrap
$DRUSH config:status | tail -n 3

if [ "$fail" -ne 0 ]; then
  echo "Smoke test FAILED. Investigate before announcing the deploy." >&2
  exit 1
fi
echo "Deploy finished and smoke test passed."
