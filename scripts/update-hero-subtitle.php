<?php

/**
 * @file
 * Replaces the template subtitle under the homepage hero ("Search Buy &
 * Sell") (2026-11). Safe to re-run: changes nothing once updated.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/update-hero-subtitle.php -- --dry-run
 *   vendor/bin/drush php:script scripts/update-hero-subtitle.php
 *
 * The hero is the "banner" node. Its body was the theme's demo line
 * "Thousands of luxury home enthusiasts just like you visit our website."
 * Only that sentence is replaced; the surrounding markup is kept. Saved as a
 * new revision, Pathauto skipped.
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $msg) => print($msg . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Updating the homepage hero subtitle ==');

$old_re = '/Thousands of luxury home enthusiasts just like you[^<]*/u';
$new = 'Verified plots, flats and villas for sale in Bhiwadi, Tapukara and Dharuhera.';

$nids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'banner')->execute();
foreach (Node::loadMultiple($nids) as $node) {
  $body = (string) $node->get('body')->value;
  if (!preg_match($old_re, $body)) {
    $say(sprintf('  node %d "%s": %s', $node->id(), $node->label(), str_contains($body, $new) ? 'already up to date' : 'no template line found, left unchanged'));
    continue;
  }
  $say(sprintf('  node %d "%s": "%s" -> "%s"', $node->id(), $node->label(), trim(strip_tags($body)), $new));
  if ($dry_run) {
    continue;
  }
  $node->get('body')->value = preg_replace($old_re, htmlspecialchars($new, ENT_QUOTES), $body, 1);
  if ($node->hasField('path')) {
    $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
  }
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Replaced template subtitle under the homepage hero.');
  $node->save();
}
$say('== Done ==');
