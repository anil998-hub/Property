#!/bin/bash
# Drupal 11 deploy. Stops at the first error and leaves the maintenance page on.
set -eo pipefail
cd "${SITE:-/home/realestate.heavengoldinfotech.com/public_html}"
# More memory for Drush and the PHP processes it starts (this run only).
INI=$(mktemp -d); echo "memory_limit=1G" > "$INI/mem.ini"; export PHP_INI_SCAN_DIR=":$INI"
trap 'echo; echo "*** STOPPED at line $LINENO. Maintenance page may still be on. Do not continue: send this output. ***"' ERR
if [ -e ../d11-backup-code.tgz ]; then echo "Backups already exist (../d11-backup-*): not overwriting. Stopped."; exit 1; fi
echo "== 0 checks (nothing is changed yet)"
command -v composer
git checkout -- .htaccess robots.txt
git diff --quiet HEAD || { echo "Edited files on the server:"; git status --short; echo "Stopped."; exit 1; }
test "$(git branch --show-current)" = anil
git fetch origin anil
git merge-base --is-ancestor HEAD FETCH_HEAD
echo "== 1 maintenance page on"
vendor/bin/drush maint:set 1
echo "== 2 backups"
vendor/bin/drush sql:dump --gzip --result-file="$(cd .. && pwd)/d11-backup-db.sql"
gzip -t ../d11-backup-db.sql.gz
tar czf ../d11-backup-code.tgz --exclude=./sites/default/files .
tar tzf ../d11-backup-code.tgz ./index.php ./core/lib/Drupal.php ./vendor/autoload.php
chmod 600 ../d11-backup-db.sql.gz ../d11-backup-code.tgz
echo "== 3 new code"
git pull --ff-only origin anil
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress
test -f autoload_runtime.php
test -f core/lib/Drupal.php
test ! -d vendor/drupal/core
grep "const VERSION" core/lib/Drupal.php
echo "== 4 database and config"
vendor/bin/drush updb -y
vendor/bin/drush cim -y
vendor/bin/drush cr
OWNER=$(stat -c %U index.php); GROUP=$(stat -c %G index.php)
chown -R "$OWNER:$GROUP" vendor core modules/contrib autoload_runtime.php
vendor/bin/drush status --fields=drupal-version,db-status,bootstrap
echo "== 5 maintenance page off"
vendor/bin/drush maint:set 0
vendor/bin/drush cr
echo "*** DONE ***"
