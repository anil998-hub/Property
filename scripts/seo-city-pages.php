<?php

/**
 * @file
 * SEO: city pages in the sitemap, and duplicate city term pages redirected.
 *
 * Google Search Console: /property/city/bhiwadi "Crawled - currently not
 * indexed". The city pages were missing from the sitemap, and each city also
 * had a thin duplicate at /taxonomy/term/{tid} ("Bhiwadi | Heaven Gold Real
 * Estate") with its own canonical.
 *
 * - 301 redirects /taxonomy/term/{tid} -> /property/city/{city} (content, so
 *   done here, not in config).
 * - Sitemap custom links: city pages, /guides and the enquiry pages (config:
 *   simple_sitemap.custom_links.default, exported to config/sync too).
 *
 * Idempotent. Usage:
 *   drush php:script scripts/seo-city-pages.php -- --dry-run
 *   drush php:script scripts/seo-city-pages.php
 */

use Drupal\redirect\Entity\Redirect;

$dry = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry ? "DRY RUN: nothing is saved.\n" : '';

// 1. Redirect the city term pages.
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'city']);
$redirects = \Drupal::entityTypeManager()->getStorage('redirect');
foreach ($terms as $term) {
  $source = 'taxonomy/term/' . $term->id();
  $target = '/property/city/' . strtolower(trim($term->getName()));
  if ($redirects->loadByProperties(['redirect_source__path' => $source])) {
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

// 2. Sitemap custom links.
$wanted = [
  '/' => ['1.0', 'daily'],
  '/guides' => ['0.7', 'weekly'],
];
foreach ($terms as $term) {
  $wanted['/property/city/' . strtolower(trim($term->getName()))] = ['0.8', 'daily'];
}
$wanted += [
  '/contact-us' => ['0.5', 'monthly'],
  '/list-your-property' => ['0.4', 'monthly'],
  '/buyer-requirement' => ['0.4', 'monthly'],
];
$config = \Drupal::configFactory()->getEditable('simple_sitemap.custom_links.default');
$links = $config->get('links') ?: [];
$have = array_column($links, 'path');
foreach ($wanted as $path => [$priority, $changefreq]) {
  if (in_array($path, $have, TRUE)) {
    echo "sitemap link exists: $path\n";
    continue;
  }
  echo "sitemap link: $path\n";
  $links[] = ['path' => $path, 'priority' => $priority, 'changefreq' => $changefreq];
}
if (!$dry && count($links) !== count($have)) {
  $config->set('links', $links)->save();
  echo "saved. Now run: drush --uri=<site URL> simple-sitemap:rebuild-queue && drush --uri=<site URL> simple-sitemap:generate\n";
}
