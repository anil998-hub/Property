<?php

/**
 * @file
 * Growth roadmap, week 12: clean-up. Safe to re-run.
 *
 * - Type pages (/property/Apartment, /property/Plots, ...) list nothing:
 *   301-redirect each one to property search filtered by that type (types
 *   without listings go to the full search). Uses the Redirect module, so
 *   the redirects can be edited under Configuration > Search and metadata
 *   > URL redirects.
 * - Footer: "Nee live help" -> "Email us".
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week12-site-updates.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week12-site-updates.php
 */

use Drupal\redirect\Entity\Redirect;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 12 site updates ==');

// 1. Type pages -> search.
$etm = \Drupal::entityTypeManager();
$repository = \Drupal::service('redirect.repository');
$terms = $etm->getStorage('taxonomy_term')->loadByProperties(['vid' => 'property']);
foreach ($terms as $term) {
  $source = 'property/' . $term->label();
  $listings = $etm->getStorage('node')->getQuery()->accessCheck(FALSE)
    ->condition('type', 'luxury_listings')->condition('status', 1)
    ->condition('field_properties', $term->id())->count()->execute();
  $target = $listings ? '/site-search?filter=' . $term->id() : '/site-search';
  if ($repository->findMatchingRedirect($source, [], 'und') || $repository->findMatchingRedirect($source, [], 'en')) {
    $say("  /$source: redirect already exists");
    continue;
  }
  $say("  /$source -> $target (301; $listings listings)");
  if (!$dry_run) {
    Redirect::create([
      'redirect_source' => ['path' => $source, 'query' => []],
      'redirect_redirect' => ['uri' => 'internal:' . $target],
      'language' => 'und',
      'status_code' => 301,
    ])->save();
  }
}

// 2. Footer typo.
$fixed = FALSE;
foreach ($etm->getStorage('block_content')->loadMultiple() as $block) {
  if (!$block->hasField('body')) {
    continue;
  }
  $body = (string) $block->get('body')->value;
  if (str_contains($body, 'Nee live help')) {
    $fixed = TRUE;
    $say(sprintf('  block "%s": "Nee live help" -> "Email us"', $block->label()));
    if (!$dry_run) {
      $block->get('body')->value = str_replace('Nee live help', 'Email us', $body);
      $block->save();
    }
  }
}
if (!$fixed) {
  $say('  footer: "Nee live help" not found (already fixed)');
}

$say('== Done ==');
