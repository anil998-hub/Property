<?php

/**
 * @file
 * Growth roadmap, week 7: home loan / legal check referrals.
 * Adds a line to the privacy policy's "Who we share it with" list for the
 * new opt-in on the enquiry and buyer requirement forms. Safe to re-run; the
 * page is left alone if that list was edited by hand.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week7-site-updates.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week7-site-updates.php
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 7 site updates ==');

$anchor = '<li>With the owner, builder or agent of a property you enquired about, only when needed to answer your enquiry or arrange a visit, and with your agreement.</li>';
$new_item = '<li>With a home loan adviser or a lawyer we work with, only if you tick the option on our form asking us to connect you, and only for that service. These partners may pay us a referral fee; it does not change what you pay.</li>';

$path = \Drupal::service('path_alias.manager')->getPathByAlias('/privacy-policy');
$page = preg_match('#^/node/(\d+)$#', $path, $m) ? Node::load($m[1]) : NULL;
if (!$page) {
  $say('  /privacy-policy: page not found: skipped');
}
else {
  $body = (string) $page->get('body')->value;
  if (str_contains($body, 'home loan adviser or a lawyer')) {
    $say('  /privacy-policy: referral partners line already present');
  }
  elseif (!str_contains($body, $anchor)) {
    $say('  /privacy-policy: "Who we share it with" list was edited by hand: add the referral line manually');
  }
  else {
    $say('  /privacy-policy: add referral partners line to "Who we share it with"');
    if (!$dry_run) {
      $page->get('body')->value = str_replace($anchor, $anchor . "\n" . $new_item, $body);
      $page->setNewRevision(TRUE);
      $page->setRevisionLogMessage('Referral partners (scripts/week7-site-updates.php).');
      $page->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
      $page->save();
    }
  }
}

$say('== Done ==');
