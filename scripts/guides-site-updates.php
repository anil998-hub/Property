<?php

/**
 * @file
 * Guides section: footer link "Property guides" (Quick links). Run after
 * `drush config:import` (which adds the Guide content type and /guides).
 * Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/guides-site-updates.php -- --dry-run
 *   vendor/bin/drush php:script scripts/guides-site-updates.php
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Guides site updates ==');

$menu = \Drupal::entityTypeManager()->getStorage('menu_link_content');
if ($menu->loadByProperties(['menu_name' => 'footer', 'link.uri' => 'internal:/guides'])) {
  $say('  footer: "Property guides" already present');
}
elseif (!($parent = current($menu->loadByProperties(['menu_name' => 'footer', 'title' => 'Quick links'])))) {
  $say('  footer: "Quick links" heading not found: skipped');
}
else {
  $say('  footer: add "Property guides" under Quick links');
  if (!$dry_run) {
    MenuLinkContent::create([
      'title' => 'Property guides',
      'link' => ['uri' => 'internal:/guides'],
      'menu_name' => 'footer',
      'parent' => 'menu_link_content:' . $parent->uuid(),
      'weight' => -8,
    ])->save();
  }
}
$say('== Done ==');
