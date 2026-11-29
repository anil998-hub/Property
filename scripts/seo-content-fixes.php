<?php

/**
 * @file
 * One-off SEO content fixes (2026-11). Safe to re-run: every step is idempotent.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/seo-content-fixes.php -- --dry-run
 *   vendor/bin/drush php:script scripts/seo-content-fixes.php -- --backup=/root/backups/seo-metatags.json
 *
 * What it does:
 * 1. Removes fabricated review markup from every node's Metatag field:
 *    schema_product_aggregate_rating (e.g. 5 stars from "10000" ratings, some
 *    with ratingValue above bestRating), schema_product_review (mostly
 *    "ClaimReview", a fact-check type) and the "rating" meta tag. Google treats
 *    fake or self-serving review markup as spam. The removed values are written
 *    to the --backup JSON file first. Nodes are saved as a new revision, and
 *    Pathauto is told to SKIP, so URL aliases never change.
 * 2. Adds a 301 redirect /home -> / (the front page is node 2, aliased /home,
 *    so the same page was reachable at two URLs).
 * 3. Excludes the front-page node from the Simple XML Sitemap (the front page
 *    is already listed as "/") and regenerates the sitemap.
 */

use Drupal\node\Entity\Node;

$args = $extra ?? [];
$dry_run = in_array('--dry-run', $args, TRUE);
$backup_file = NULL;
foreach ($args as $arg) {
  if (str_starts_with($arg, '--backup=')) {
    $backup_file = substr($arg, strlen('--backup='));
  }
}
if (!$dry_run && !$backup_file) {
  throw new \RuntimeException('Pass --backup=/path/outside/webroot.json (or --dry-run).');
}

$say = static fn(string $msg) => print($msg . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Applying SEO content fixes ==');

// ---------------------------------------------------------------------------
// 1. Fabricated review markup in Metatag fields.
// ---------------------------------------------------------------------------
$remove_tags = ['schema_product_aggregate_rating', 'schema_product_review', 'rating'];
$backup = [];
$changed = 0;
$field_map = \Drupal::service('entity_field.manager')->getFieldMapByFieldType('metatag');
$node_fields = array_keys($field_map['node'] ?? []);

foreach (Node::loadMultiple() as $node) {
  foreach ($node_fields as $field_name) {
    if (!$node->hasField($field_name) || $node->get($field_name)->isEmpty()) {
      continue;
    }
    $tags = metatag_data_decode($node->get($field_name)->value);
    $removed = array_intersect_key($tags, array_flip($remove_tags));
    if (!$removed) {
      continue;
    }
    $backup[$node->id()][$field_name] = $removed;
    $say(sprintf('  node %d "%s": remove %s', $node->id(), mb_substr($node->label(), 0, 50), implode(', ', array_keys($removed))));
    if ($dry_run) {
      continue;
    }
    $node->get($field_name)->value = metatag_data_encode(array_diff_key($tags, $removed));
    if ($node->hasField('path')) {
      $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
    }
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('SEO: removed fabricated review/rating schema markup.');
    $node->save();
    $changed++;
  }
}
if (!$dry_run && $backup) {
  if (file_put_contents($backup_file, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === FALSE) {
    throw new \RuntimeException("Could not write backup to $backup_file");
  }
  $say("  Backup of removed values: $backup_file");
}
$say(sprintf('  Review markup: %d node(s) %s.', $dry_run ? count($backup) : $changed, $dry_run ? 'would be updated' : 'updated'));

// ---------------------------------------------------------------------------
// 2. 301 redirect /home -> /.
// ---------------------------------------------------------------------------
$redirect_storage = \Drupal::entityTypeManager()->getStorage('redirect');
$existing = $redirect_storage->loadByProperties(['redirect_source__path' => 'home']);
if ($existing) {
  $say('  Redirect /home -> / already exists.');
}
elseif ($dry_run) {
  $say('  Would add redirect /home -> / (301).');
}
else {
  $redirect_storage->create([
    'redirect_source' => 'home',
    'redirect_redirect' => 'internal:/',
    'status_code' => 301,
    'language' => 'und',
  ])->save();
  $say('  Added redirect /home -> / (301).');
}

// ---------------------------------------------------------------------------
// 3. Front-page node out of the sitemap ("/" is already listed).
// ---------------------------------------------------------------------------
$front = \Drupal::config('system.site')->get('page.front');
if (preg_match('#^/node/(\d+)$#', (string) $front, $m)) {
  $nid = (int) $m[1];
  if ($dry_run) {
    $say("  Would exclude front-page node $nid from the sitemap and regenerate it.");
  }
  else {
    $generator = \Drupal::service('simple_sitemap.generator');
    $generator->entityManager()->setEntityInstanceSettings('node', $nid, ['index' => FALSE]);
    $generator->generate('backend');
    $say("  Excluded front-page node $nid from the sitemap; sitemap regenerated.");
  }
}

$say('== Done ==');
