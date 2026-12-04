<?php

/**
 * @file
 * SEO: redirect /node (unused template front page, empty title) to the home
 * page. The leftover taxonomy term pages (Apartment, Buying, 1BHK…) get
 * "noindex, follow" through config (metatag.metatag_defaults.taxonomy_term).
 *
 * Idempotent. Usage:
 *   drush php:script scripts/seo-thin-pages.php -- --dry-run
 *   drush php:script scripts/seo-thin-pages.php
 */

use Drupal\redirect\Entity\Redirect;

$dry = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry ? "DRY RUN: nothing is saved.\n" : '';

$storage = \Drupal::entityTypeManager()->getStorage('redirect');
foreach (['node' => '/'] as $source => $target) {
  if ($storage->loadByProperties(['redirect_source__path' => $source])) {
    echo "redirect exists: /$source\n";
    continue;
  }
  echo "redirect: /$source -> $target\n";
  if (!$dry) {
    Redirect::create([
      'redirect_source' => ['path' => $source, 'query' => []],
      'redirect_redirect' => ['uri' => 'internal:' . $target],
      'language' => 'und',
      'status_code' => 301,
    ])->save();
  }
}
