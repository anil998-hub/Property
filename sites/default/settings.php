<?php

// phpcs:ignoreFile

/**
 * @file
 * Shared Drupal settings for every environment. This file is committed.
 *
 * It must never contain secrets or environment-specific values:
 * - Database credentials and the hash salt come from environment variables
 *   (production) or from sites/default/settings.local.php (local, gitignored).
 * - Production-only overrides live in settings.production.php and
 *   services.production.yml, loaded when DRUPAL_ENV=production.
 * - Local overrides live in settings.local.php and services.local.yml
 *   (both gitignored; start from the *.example files next to this one).
 *
 * See docs/PRODUCTION-HOSTING.md.
 *
 * For every available setting see sites/default/default.settings.php.
 */

$databases = [];

/**
 * Salt for one-time login links, cancel links, form tokens, image style
 * tokens, etc. Set per environment: DRUPAL_HASH_SALT (production) or
 * settings.local.php (local). Drupal refuses to run if it stays empty.
 */
$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: '';

$settings['update_free_access'] = FALSE;
$settings['allow_authorize_operations'] = FALSE;

$settings['file_scan_ignore_directories'] = [
  'node_modules',
  'bower_components',
];
$settings['entity_update_batch_size'] = 50;
$settings['entity_update_backup'] = TRUE;
$settings['state_cache'] = TRUE;
$settings['migrate_node_migrate_type_classic'] = FALSE;

// Tracked configuration. The docroot is the project root, so this is
// <project>/config/sync. Its *.yml files are not web-served (.htaccess).
$settings['config_sync_directory'] = $app_root . '/config/sync';
$settings['file_public_path'] = 'sites/default/files';

// Webform 6.3.2+ (SA-CONTRIB-2026-0412): hosts the "Attachment URL" element
// may fetch files from. No form uses that element, so it is switched off.
$settings['webform_attachment_hosts'] = FALSE;

/**
 * Environment-specific includes.
 *
 * Set DRUPAL_ENV=production on production servers (in the web server / PHP-FPM
 * environment and in the shell that runs drush). Anything else, or unset,
 * is treated as a non-production environment.
 */
$drupal_env = getenv('DRUPAL_ENV') ?: 'local';

if ($drupal_env === 'production') {
  $settings['container_yamls'][] = $app_root . '/' . $site_path . '/services.production.yml';
  require $app_root . '/' . $site_path . '/settings.production.php';
}
elseif (file_exists($app_root . '/' . $site_path . '/services.local.yml')) {
  $settings['container_yamls'][] = $app_root . '/' . $site_path . '/services.local.yml';
}

// Server- or machine-specific values (gitignored). Loaded last so it can
// override anything above, in every environment.
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
