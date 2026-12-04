<?php

/**
 * @file
 * Listing city tags confirmed by the owner (December 2026):
 * - Trehan Heights (Sector 94) is in Bhiwadi, but was tagged Tapukara, so it
 *   was missing from the Bhiwadi city page.
 * - Krish Harmony and Krish Seasons are in Tapukara (Bhiwadi area): already
 *   correct, not changed.
 *
 * Changes a tag only if it is still the old one, so admin edits are never
 * overwritten. The URL is kept. Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/listing-city-fix.php -- --dry-run
 *   vendor/bin/drush php:script scripts/listing-city-fix.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Listing city tags ==\n";

// Alias => [current city, correct city].
$fixes = [
  '/trehan-heights-sector-94-bhiwadi' => ['Tapukara', 'Bhiwadi'],
];

$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
foreach ($fixes as $alias => [$old, $new]) {
  $path = \Drupal::service('path_alias.manager')->getPathByAlias($alias);
  $node = preg_match('#^/node/(\d+)$#', $path, $m) ? Node::load($m[1]) : NULL;
  if (!$node || $node->bundle() !== 'luxury_listings') {
    echo "  $alias: listing not found: skipped\n";
    continue;
  }
  $target = $terms->loadByProperties(['vid' => 'city', 'name' => $new]);
  $target = reset($target);
  if (!$target) {
    echo "  $alias: city \"$new\" not found: skipped\n";
    continue;
  }
  $current = $node->get('field_city')->entity;
  $current_name = $current ? $current->getName() : '(none)';
  if ($current_name === $new) {
    echo "  {$node->id()} $alias: already $new\n";
    continue;
  }
  if ($current_name !== $old) {
    echo "  {$node->id()} $alias: is $current_name, expected $old: left alone\n";
    continue;
  }
  echo "  {$node->id()} $alias: $old -> $new\n";
  if (!$dry_run) {
    $node->set('field_city', $target->id());
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('City tag confirmed by owner (scripts/listing-city-fix.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo "== Done ==\n";
