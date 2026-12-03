<?php

/**
 * @file
 * Removes the QAPage structured data from listings: it carried made-up vote
 * and answer counts, and QAPage is meant for user question-and-answer pages.
 * Only the schema_qa_page_* metatags are removed; the visible FAQs and all
 * other SEO values stay. Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/remove-qa-schema.php -- --dry-run
 *   vendor/bin/drush php:script scripts/remove-qa-schema.php
 */

use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Remove QAPage structured data ==\n";
$nids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'luxury_listings')->sort('nid')->execute();
$count = 0;
foreach (Node::loadMultiple($nids) as $node) {
  if (!$node->hasField('field_metatag') || $node->get('field_metatag')->isEmpty()) {
    continue;
  }
  $tags = json_decode((string) $node->get('field_metatag')->value, TRUE);
  if (!is_array($tags)) {
    echo "  {$node->id()}: metatags are not JSON: skipped\n";
    continue;
  }
  $kept = array_filter($tags, static fn($name) => !str_starts_with((string) $name, 'schema_qa_page_'), ARRAY_FILTER_USE_KEY);
  $removed = count($tags) - count($kept);
  if (!$removed) {
    continue;
  }
  $count++;
  echo "  {$node->id()} " . mb_strimwidth($node->label(), 0, 50, '…') . ": remove $removed tags, keep " . count($kept) . "\n";
  if (!$dry_run) {
    $node->set('field_metatag', json_encode($kept, JSON_UNESCAPED_UNICODE));
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Remove QAPage structured data (scripts/remove-qa-schema.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo $count ? "== Done: $count listings ==\n" : "== Nothing to remove ==\n";
