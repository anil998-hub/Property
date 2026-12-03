<?php

/**
 * @file
 * Corrects listing prices and plot sizes that were written wrongly:
 * - "LPA" (lakhs per annum) and mixed "Lacs"/"LAC" become "Lakh"; the amount
 *   does not change;
 * - plot sizes without a unit, which were shown as square feet, get "sq yd".
 *
 * A value is changed only if it is still exactly the one listed here, so
 * edits made in the admin are never overwritten. Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/listing-corrections.php -- --dry-run
 *   vendor/bin/drush php:script scripts/listing-corrections.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Listing corrections ==\n";

// Alias => [field => [current value, corrected value]].
$corrections = [
  '/the-cubix-sector-23-dharuhera-2-bhk-apartment-for-sale' => ['field_money' => ['65 Lacs', '65 Lakh']],
  '/hfl-presidency-estate-price-list-luxury-apartments-bhiwadi' => ['field_money' => ['69-72 LAC', '69-72 Lakh']],
  '/hfl-presidency-estate-3-bhk-apartments-bhiwadi' => ['field_money' => ['83 Lacs', '83 Lakh']],
  '/trehan-heights-sector-94-bhiwadi' => ['field_money' => ['26 Lacs', '26 Lakh']],
  '/krish-icon-ready-to-move-apartments-bhiwadi' => ['field_money' => ['31.31 Lacs', '31.31 Lakh']],
  '/properties/2-bhk-flat-krish-harmony-bhiwadi' => ['field_money' => ['40 Lpa', '40 Lakh']],
  '/essentia-phase-ii-bhiwadi-2-bhk-apartments' => ['field_money' => ['49 LPA', '49 Lakh']],
  '/property/plots-in-shyam-villas-sector-24-dharuhera' => ['field_sqft' => ['100,120,154', '100, 120, 154 sq yd']],
  '/navjeevan-residency-plots-tapukara-bhiwadi' => ['field_sqft' => ['100,120,150', '100, 120, 150 sq yd']],
  '/krish-seasons-residential-plots-bhiwadi' => ['field_sqft' => ['100,120', '100-120 sq yd']],
];

foreach ($corrections as $alias => $fields) {
  $path = \Drupal::service('path_alias.manager')->getPathByAlias($alias);
  $node = preg_match('#^/node/(\d+)$#', $path, $m) ? Node::load($m[1]) : NULL;
  if (!$node || $node->bundle() !== 'luxury_listings') {
    echo "  $alias: listing not found: skipped\n";
    continue;
  }
  $changed = FALSE;
  foreach ($fields as $field => [$old, $new]) {
    $current = trim(strip_tags((string) $node->get($field)->value));
    if ($current === $new) {
      echo "  {$node->id()} $field: already \"$new\"\n";
    }
    elseif ($current !== $old) {
      echo "  {$node->id()} $field: is \"$current\", expected \"$old\": left alone\n";
    }
    else {
      echo "  {$node->id()} $field: \"$old\" -> \"$new\"\n";
      // Keep the text format, if the field has one.
      $node->get($field)->value = str_replace($old, $new, (string) $node->get($field)->value);
      $changed = TRUE;
    }
  }
  if ($changed && !$dry_run) {
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Price and size corrections (scripts/listing-corrections.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo "== Done ==\n";
