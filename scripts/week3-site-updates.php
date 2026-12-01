<?php

/**
 * @file
 * Growth roadmap, week 3: footer links to the new lead forms
 * ("List your property", "Post your requirement"). Run after
 * `drush config:import` (which creates the two webforms). Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week3-site-updates.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week3-site-updates.php
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
print ($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 3 site updates ==') . PHP_EOL;

$storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
$quick = NULL;
foreach ($storage->loadByProperties(['menu_name' => 'footer', 'title' => 'Quick links']) as $link) {
  if (!$link->getParentId()) {
    $quick = $link;
  }
}
if (!$quick) {
  print '  footer "Quick links" heading not found: nothing done' . PHP_EOL;
  return;
}

foreach ([
  ['List your property', 'internal:/list-your-property', -10],
  ['Post your requirement', 'internal:/buyer-requirement', -9],
] as [$title, $uri, $weight]) {
  $exists = FALSE;
  foreach ($storage->loadByProperties(['menu_name' => 'footer', 'link__uri' => $uri]) as $link) {
    $exists = $exists || $link->getParentId() === $quick->getPluginId();
  }
  if ($exists) {
    print "  footer \"Quick links\" > \"$title\": already present" . PHP_EOL;
    continue;
  }
  print '  footer "Quick links" > ' . ($dry_run ? 'would add' : 'add') . " \"$title\" ($uri)" . PHP_EOL;
  if (!$dry_run) {
    MenuLinkContent::create([
      'title' => $title,
      'link' => ['uri' => $uri],
      'menu_name' => 'footer',
      'parent' => $quick->getPluginId(),
      'weight' => $weight,
      'enabled' => TRUE,
    ])->save();
  }
}

print '== Done ==' . PHP_EOL;
