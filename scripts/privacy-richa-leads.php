<?php

/**
 * @file
 * Privacy policy (/privacy-policy): the Richa chat can now send enquiries.
 *
 * The chat section (scripts/privacy-richa-chat.php) said "We do not ask for
 * your name or contact details in the chat". Since phase 4, a short form in
 * the chat window collects name and mobile number for an enquiry or a site
 * visit request; they go to our server, not to the AI provider. This
 * replaces that sentence and updates the effective date.
 *
 * Changes text only if it is still exactly as written by the first script,
 * so edits made in the admin are never overwritten. Safe to re-run.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/privacy-richa-leads.php -- --dry-run
 *   vendor/bin/drush php:script scripts/privacy-richa-leads.php
 */

use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Privacy policy: Richa enquiries ==\n";

$path = \Drupal::service('path_alias.manager')->getPathByAlias('/privacy-policy');
$node = preg_match('#^/node/(\d+)$#', $path, $m) ? \Drupal\node\Entity\Node::load($m[1]) : NULL;
if (!$node || !$node->hasField('body')) {
  echo "  Privacy policy page not found: nothing changed.\n";
  return;
}
$html = (string) $node->get('body')->value;
if (str_contains($html, 'a short form in the chat window')) {
  echo "  Already updated: nothing to do.\n";
  return;
}
if (!str_contains($html, 'id="richa-chat"')) {
  echo "  The Richa chat section is missing: run scripts/privacy-richa-chat.php first.\n";
  return;
}

$from = 'We do not ask for your name or contact details in the chat. Please do not share them, or other sensitive information, there; to be contacted, use our enquiry form, call or WhatsApp.</li>';
$to = 'Please do not type your phone number, email or other sensitive information in your chat messages.</li>' . "\n"
  . '<li><strong>Enquiries and site visit requests from the chat:</strong> if you ask Richa to have our team contact you or to request a site visit, a short form in the chat window asks for your name and mobile number. They are sent directly to us, not to the AI provider, only when you tick the consent box and press Send, and we handle them like any enquiry (see "Why we use it", "Who we share it with" and "How long we keep it"). A site visit is confirmed only when our team calls you.</li>';

if (substr_count($html, $from) !== 1) {
  echo "  NOT changed: the chat section was edited since it was added. Update it by hand: say that a form in the chat collects name and mobile for enquiries, sent to us and not to the AI provider.\n";
  return;
}
$html = str_replace($from, $to, $html);
echo "  chat section: updated\n";
$html = preg_replace('#<p><em>Effective date: [^<]+</em></p>#', '<p><em>Effective date: ' . date('j F Y') . '</em></p>', $html, 1, $n);
echo $n ? "  effective date: updated\n" : "  effective date: not found (left alone)\n";

if (!$dry_run) {
  $node->get('body')->value = $html;
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Richa chat enquiry form (scripts/privacy-richa-leads.php).');
  $node->path->pathauto = PathautoState::SKIP;
  $node->save();
  echo "  Saved.\n";
}
echo "== Done ==\n";
