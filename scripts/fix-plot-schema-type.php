<?php

/**
 * @file
 * Plot listings labelled as a building (Apartment, House, Residence) in their
 * structured data become "Place": schema.org has no type for plots. Only
 * schema_place_type of listings whose property type is "Plots" is changed.
 * Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/fix-plot-schema-type.php -- --dry-run
 *   vendor/bin/drush php:script scripts/fix-plot-schema-type.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Plot structured data type ==\n";
$nids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'luxury_listings')->sort('nid')->execute();
$count = 0;
foreach (Node::loadMultiple($nids) as $node) {
  $type = $node->get('field_properties')->entity ? $node->get('field_properties')->entity->label() : '';
  $tags = json_decode((string) $node->get('field_metatag')->value, TRUE);
  $current = is_array($tags) ? ($tags['schema_place_type'] ?? '') : '';
  if ($type !== 'Plots' || !in_array($current, ['Apartment', 'House', 'Residence'], TRUE)) {
    continue;
  }
  $count++;
  echo "  {$node->id()} " . mb_strimwidth($node->label(), 0, 50, '…') . ": $current -> Place\n";
  if (!$dry_run) {
    $tags['schema_place_type'] = 'Place';
    $node->set('field_metatag', json_encode($tags, JSON_UNESCAPED_UNICODE));
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Plot structured data type (scripts/fix-plot-schema-type.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo $count ? "== Done: $count listings ==\n" : "== Nothing to change ==\n";
