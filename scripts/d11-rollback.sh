#!/bin/bash
# Back to Drupal 10: restores the code and database saved by d11-deploy.sh.
set -eo pipefail
cd "${SITE:-/home/realestate.heavengoldinfotech.com/public_html}"
# More memory for Drush and the PHP processes it starts (this run only).
INI=$(mktemp -d); echo "memory_limit=1G" > "$INI/mem.ini"; export PHP_INI_SCAN_DIR=":$INI"
trap 'echo; echo "*** ROLLBACK STOPPED at line $LINENO: send this output. ***"' ERR
gzip -t ../d11-backup-db.sql.gz
tar tzf ../d11-backup-code.tgz ./index.php ./core/lib/Drupal.php ./vendor/autoload.php
NEW=$(git rev-parse HEAD)
rm -rf vendor core modules/contrib autoload_runtime.php
tar xzf ../d11-backup-code.tgz
# Remove files that only exist in the newer version.
git diff -z --name-only --diff-filter=A HEAD "$NEW" | xargs -0 rm -f --
vendor/bin/drush sql:drop -y
gunzip -c ../d11-backup-db.sql.gz | vendor/bin/drush sql:cli
vendor/bin/drush cr
vendor/bin/drush maint:set 0
vendor/bin/drush cr
vendor/bin/drush status --fields=drupal-version,db-status,bootstrap
echo "*** ROLLED BACK ***"
