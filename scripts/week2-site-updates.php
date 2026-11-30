<?php

/**
 * @file
 * Growth roadmap, week 2: content updates that go with the hg_leads module.
 * Run after `drush config:import` (which installs hg_leads and turns on
 * Consent Mode). Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week2-site-updates.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week2-site-updates.php
 */

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
print ($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 2 site updates ==') . PHP_EOL;

// Privacy policy: describe the cookie banner and link to the cookie settings.
$old = '<p>We use Google Analytics to understand how visitors use the site. You can block or delete cookies in your browser settings; the site will still work.</p>';
$new = '<p>We use Google Analytics to understand how visitors use the site and Google advertising tools to measure our ads. They set cookies only if you click "Accept" in the cookie banner. If you decline, they send limited measurement data without cookies. You can change your choice at any time in <a href="#cookie-settings">cookie settings</a>, and you can block or delete cookies in your browser settings; the site will still work.</p>';

$path = \Drupal::service('path_alias.manager')->getPathByAlias('/privacy-policy');
if (preg_match('#^/node/(\d+)$#', $path, $m) && ($node = \Drupal\node\Entity\Node::load($m[1]))) {
  $body = $node->get('body')->value;
  if (str_contains($body, $old)) {
    print '  privacy policy: update "Cookies and analytics" section' . PHP_EOL;
    if (!$dry_run) {
      $node->get('body')->value = str_replace($old, $new, $body);
      $node->setNewRevision(TRUE);
      $node->setRevisionLogMessage('Cookie consent banner (scripts/week2-site-updates.php).');
      $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
      $node->save();
    }
  }
  else {
    print '  privacy policy: cookies section already up to date (or edited by hand): left unchanged' . PHP_EOL;
  }
}
else {
  print '  privacy policy page not found: run scripts/week1-site-fixes.php first' . PHP_EOL;
}

print '== Done ==' . PHP_EOL;
