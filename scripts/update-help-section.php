<?php

/**
 * @file
 * Replaces the template text in the homepage "Discover how we can help"
 * section (2026-11). Safe to re-run: only changes what still differs.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/update-help-section.php -- --dry-run
 *   vendor/bin/drush php:script scripts/update-help-section.php
 *
 * The section shows one "trading" card per tab (taxonomy vocabulary
 * "trading"). Two cards were Lorem-ipsum template text and one was template
 * copy. Cards are matched by their tab term, not by node ID. Nodes are saved
 * as a new revision with Pathauto skipped (URLs never change). The old values
 * are printed so they can be restored by hand if ever needed.
 */

use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $msg) => print($msg . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Updating "Discover how we can help" ==');

// Tab term => new card content. "Rating" is renamed to "Costs".
$cards = [
  'Buying' => [
    'title' => 'Find property within your budget',
    'body' => 'Tell us your budget and preferred area in Bhiwadi, Tapukara or Dharuhera. We shortlist verified plots, flats and villas and arrange site visits.',
    'alt' => 'Buying property',
  ],
  'Costs' => [
    'title' => 'Know the full cost upfront',
    'body' => 'Beyond the price, we explain registry and stamp duty, maintenance and other charges, so there are no surprises later.',
    'alt' => 'Property costs',
  ],
  'Selling' => [
    'title' => 'Sell your property faster',
    'body' => 'List your plot, flat or villa with us. We help with pricing, reach genuine buyers and handle the paperwork.',
    'alt' => 'Selling property',
  ],
];

// 1. Rename the "Rating" tab to "Costs".
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
  ->loadByProperties(['vid' => 'trading']);
foreach ($terms as $term) {
  if ($term->label() === 'Rating') {
    $say(sprintf('  tab term %d: "Rating" -> "Costs"', $term->id()));
    if (!$dry_run) {
      $term->setName('Costs')->save();
    }
  }
}

// 2. Update each card by its tab term.
$nids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'trading')->execute();
foreach (Node::loadMultiple($nids) as $node) {
  $term = $node->hasField('field_properties') ? $node->get('field_properties')->entity : NULL;
  $tab = $term ? $term->label() : '';
  // Before step 1 runs for real (dry run), the term is still called Rating.
  $key = $tab === 'Rating' ? 'Costs' : $tab;
  if (!isset($cards[$key])) {
    $say(sprintf('  skip node %d "%s" (tab "%s" not handled)', $node->id(), $node->label(), $tab));
    continue;
  }
  $new = $cards[$key];
  // Same wrapper the theme's original cards used (centred, body text size).
  $body_html = '<p class="text-center text-1">' . htmlspecialchars($new['body'], ENT_QUOTES) . '</p>';
  $body_now = (string) $node->get('body')->value;
  $alt_now = $node->hasField('field_image') && !$node->get('field_image')->isEmpty() ? (string) $node->get('field_image')->alt : NULL;

  $changes = [];
  if ($node->label() !== $new['title']) {
    $changes[] = sprintf('title "%s" -> "%s"', $node->label(), $new['title']);
  }
  if ($body_now !== $body_html) {
    $changes[] = sprintf('body "%s" -> "%s"', mb_substr(trim(strip_tags($body_now)), 0, 60), mb_substr($new['body'], 0, 60));
  }
  if ($alt_now !== NULL && $alt_now !== $new['alt']) {
    $changes[] = sprintf('image alt "%s" -> "%s"', $alt_now, $new['alt']);
  }
  if (!$changes) {
    $say(sprintf('  node %d (%s tab): already up to date', $node->id(), $key));
    continue;
  }
  $say(sprintf('  node %d (%s tab):', $node->id(), $key));
  foreach ($changes as $c) {
    $say('     ' . $c);
  }
  if ($dry_run) {
    continue;
  }
  $node->setTitle($new['title']);
  $node->get('body')->value = $body_html;
  if (!$node->get('body')->format) {
    $node->get('body')->format = 'basic_html';
  }
  if ($alt_now !== NULL) {
    $node->get('field_image')->alt = $new['alt'];
  }
  if ($node->hasField('path')) {
    $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
  }
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Replaced template text in "Discover how we can help".');
  $node->save();
}
$say('== Done ==');
