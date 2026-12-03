<?php

/**
 * @file
 * Home page Metatag: removes the "Mask icon" and "SVG icon" tags whose address
 * is the word "SVG" (browsers requested /SVG, a 404). The real icon stays.
 * Other values are left alone. Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/fix-home-favicon.php -- --dry-run
 *   vendor/bin/drush php:script scripts/fix-home-favicon.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$front = (string) \Drupal::config('system.site')->get('page.front');
$node = preg_match('#^/node/(\d+)$#', $front, $m) ? Node::load($m[1]) : NULL;
if (!$node || !$node->hasField('field_metatag') || $node->get('field_metatag')->isEmpty()) {
  echo "Front page node with metatags not found: skipped\n";
  return;
}
$tags = json_decode((string) $node->get('field_metatag')->value, TRUE);
if (!is_array($tags)) {
  echo "Metatags are not JSON: skipped\n";
  return;
}
$before = count($tags);
foreach (['mask_icon', 'svg_icon'] as $name) {
  $value = $tags[$name] ?? NULL;
  $href = is_array($value) ? ($value['href'] ?? '') : $value;
  if ($href === 'SVG') {
    echo "Node {$node->id()}: remove $name (\"SVG\")\n";
    unset($tags[$name]);
  }
}
if (count($tags) === $before) {
  echo "Nothing to fix\n";
  return;
}
if (!$dry_run) {
  $node->set('field_metatag', json_encode($tags, JSON_UNESCAPED_UNICODE));
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Remove broken favicon tags (scripts/fix-home-favicon.php).');
  $node->path->pathauto = PathautoState::SKIP;
  $node->save();
  echo "Saved\n";
}
else {
  echo "DRY RUN: nothing changed\n";
}
