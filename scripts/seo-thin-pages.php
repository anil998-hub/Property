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
// Old listing addresses Google still crawls (Search Console export, December
// 2026), now 404, sent to the current listing.
$targets = [
  'node' => '/',
  'hfl-presidency-estate-2-luxury-apartments-rs5737-lakh' => '/node/4',
  'presidency-estate-2-bhk-bhiwadi' => '/node/4',
  'presidency-estate-3-bhk-bhiwadi' => '/node/5',
  'plots-krish-seasons' => '/node/22',
  'krish-icon-flats' => '/node/20',
  'cubix-residential-apartmen-2-bhk' => '/node/3',
];
$nodes = \Drupal::entityTypeManager()->getStorage('node');
foreach ($targets as $source => $target) {
  if (preg_match('#^/node/(\d+)$#', $target, $m) && !(($n = $nodes->load($m[1])) && $n->isPublished())) {
    echo "SKIP /$source: $target is missing or unpublished\n";
    continue;
  }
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
