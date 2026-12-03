<?php

/**
 * @file
 * HFL Presidency listings: SEO links that pointed to pages that do not exist
 * now point to the listing itself. Only these exact values are replaced.
 * Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/fix-hfl-links.php -- --dry-run
 *   vendor/bin/drush php:script scripts/fix-hfl-links.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== HFL links ==\n";
$base = 'https://realestate.heavengoldinfotech.com';
// Listing alias => wrong values.
$listings = [
  '/hfl-presidency-estate-price-list-luxury-apartments-bhiwadi' => [$base . '/hfl-presidency-estate'],
  '/hfl-presidency-estate-3-bhk-apartments-bhiwadi' => [
    '/hfl-presidency-estate-ready-to-move-apartments-bhiwadi',
    // Relative; structured data needs the full address.
    '/hfl-presidency-estate-3-bhk-apartments-bhiwadi',
  ],
];
foreach ($listings as $alias => $wrong) {
  $path = \Drupal::service('path_alias.manager')->getPathByAlias($alias);
  $node = preg_match('#^/node/(\d+)$#', $path, $m) ? Node::load($m[1]) : NULL;
  $tags = $node && $node->bundle() === 'luxury_listings' ? json_decode((string) $node->get('field_metatag')->value, TRUE) : NULL;
  if (!is_array($tags)) {
    echo "  $alias: listing or metatags not found: skipped\n";
    continue;
  }
  $changed = 0;
  $fix = static function ($value, string $name) use (&$fix, &$changed, $wrong, $base, $alias, $node) {
    if (is_array($value)) {
      foreach ($value as $key => $item) {
        $value[$key] = $fix($item, "$name.$key");
      }
      return $value;
    }
    if (is_string($value) && in_array($value, $wrong, TRUE)) {
      echo "  {$node->id()} $name: $value -> $base$alias\n";
      $changed++;
      return $base . $alias;
    }
    return $value;
  };
  foreach ($tags as $name => $value) {
    // Schema.org values are serialized arrays.
    if (is_string($value) && preg_match('/^a:\d+:\{/', $value)) {
      $array = @unserialize($value, ['allowed_classes' => FALSE]);
      $before = $changed;
      if (is_array($array) && ($new = $fix($array, $name)) && $changed > $before) {
        $tags[$name] = serialize($new);
      }
      continue;
    }
    $tags[$name] = $fix($value, $name);
  }
  if (!$changed) {
    echo "  {$node->id()}: nothing to fix\n";
  }
  elseif (!$dry_run) {
    $node->set('field_metatag', json_encode($tags, JSON_UNESCAPED_UNICODE));
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Fix broken SEO links (scripts/fix-hfl-links.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo "== Done ==\n";
