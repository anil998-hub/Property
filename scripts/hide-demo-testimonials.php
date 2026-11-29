<?php

/**
 * @file
 * Unpublishes the template's demo testimonials (2026-11). Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/hide-demo-testimonials.php -- --dry-run
 *   vendor/bin/drush php:script scripts/hide-demo-testimonials.php
 *
 * The three testimonials shipped with the theme ("Annette Black", "Floyd
 * Miles", "Jacob Jones", each signed "CEO Themesflat", with Lorem ipsum text)
 * are fake. Only nodes that still look like that demo content are touched;
 * real testimonials added later are left alone. The nodes are unpublished
 * (not deleted), as a new revision, with Pathauto skipped so no URL changes.
 * The homepage section itself is hidden by disabling the block
 * block.block.property_views_block__testimonial_block_1 in config/sync.
 *
 * To restore one: edit the node and tick "Published" (or `drush php:eval`
 * with ->setPublished()->save()).
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $msg) => print($msg . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Hiding demo testimonials ==');

$demo_names = ['Annette Black', 'Floyd Miles', 'Jacob Jones'];
$nids = \Drupal::entityQuery('node')
  ->accessCheck(FALSE)
  ->condition('type', 'testimonials')
  ->execute();

$changed = 0;
foreach (Node::loadMultiple($nids) as $node) {
  $role = $node->hasField('field_money') && !$node->get('field_money')->isEmpty() ? (string) $node->get('field_money')->value : '';
  $is_demo = in_array($node->label(), $demo_names, TRUE) || stripos($role, 'Themesflat') !== FALSE;
  if (!$is_demo) {
    $say(sprintf('  keep    node %d "%s" (not demo content)', $node->id(), $node->label()));
    continue;
  }
  if (!$node->isPublished()) {
    $say(sprintf('  already unpublished: node %d "%s"', $node->id(), $node->label()));
    continue;
  }
  $say(sprintf('  %s node %d "%s" (%s)', $dry_run ? 'would unpublish' : 'unpublish', $node->id(), $node->label(), $role));
  if ($dry_run) {
    $changed++;
    continue;
  }
  $node->setUnpublished();
  if ($node->hasField('path')) {
    $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
  }
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Unpublished: template demo testimonial (fake).');
  $node->save();
  $changed++;
}
$say(sprintf('== Done: %d testimonial(s) %s ==', $changed, $dry_run ? 'would change' : 'unpublished'));
