<?php

/**
 * @file
 * Privacy policy (/privacy-policy): adds the Richa AI chat.
 *
 * - "What we collect": chat messages.
 * - "Who we share it with": the AI provider (OpenAI).
 * - New section "Chat with Richa, our AI assistant" before "Marketing
 *   messages": what is stored, masking, provider, 90 days, consent.
 * - Effective date.
 *
 * Each change is made only if its anchor text is still exactly as written
 * on 1 December 2026, so later edits in the admin are never overwritten.
 * Safe to re-run (a marker shows the chat section is already there).
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/privacy-richa-chat.php -- --dry-run
 *   vendor/bin/drush php:script scripts/privacy-richa-chat.php
 */

use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Privacy policy: Richa chat ==\n";

$days = (int) (\Drupal::config('heaven_gold_richa_ai.settings')->get('chat.retention_days') ?: 90);

$path = \Drupal::service('path_alias.manager')->getPathByAlias('/privacy-policy');
$node = preg_match('#^/node/(\d+)$#', $path, $m) ? \Drupal\node\Entity\Node::load($m[1]) : NULL;
if (!$node || !$node->hasField('body')) {
  echo "  Privacy policy page not found: nothing changed.\n";
  return;
}
$html = (string) $node->get('body')->value;
if (str_contains($html, 'id="richa-chat"')) {
  echo "  Already updated (chat section present): nothing to do.\n";
  return;
}

$section = <<<HTML
<h3 id="richa-chat">Chat with Richa, our AI assistant</h3>
<p>Richa is an automated assistant (artificial intelligence), not a person. She answers questions about our property listings using the information published on this website. Prices and details she gives are as listed on the website and must be confirmed with our team.</p>
<ul>
<li><strong>What we store:</strong> the messages you type and Richa's answers, the page you were on, the language you chose and when the chat took place. Before storing a message we automatically replace phone numbers and email addresses with "[phone]" and "[email]". We do not ask for your name or contact details in the chat. Please do not share them, or other sensitive information, there; to be contacted, use our enquiry form, call or WhatsApp.</li>
<li><strong>AI provider:</strong> to answer you, your messages and the relevant website information are sent to our AI service provider, OpenAI, which processes them on our behalf. Its servers may be outside India.</li>
<li><strong>Why:</strong> to answer your questions, to prevent misuse (for example, too many messages from one connection), and to review chats to improve Richa's answers.</li>
<li><strong>How long:</strong> chats are deleted automatically {$days} days after the last message.</li>
<li><strong>Your choice:</strong> the chat starts only after you accept the notice shown in the chat window. You can stop at any time by closing it. To ask us to delete a chat, contact us with the date and approximate time of the chat.</li>
</ul>

HTML;

$changes = [
  'chat section' => [
    '<h3>Marketing messages</h3>',
    $section . '<h3>Marketing messages</h3>',
  ],
  'what we collect' => [
    '<li><strong>When you call or message us</strong> (phone or WhatsApp): your number and the messages you send.</li>',
    '<li><strong>When you call or message us</strong> (phone or WhatsApp): your number and the messages you send.</li>' . "\n" . '<li><strong>When you chat with Richa</strong>, our AI assistant: the messages you type (see <a href="#richa-chat">Chat with Richa</a> below).</li>',
  ],
  'who we share with' => [
    '<li>With service providers who process data on our behalf: website hosting, Google Analytics and our email provider.</li>',
    '<li>With service providers who process data on our behalf: website hosting, Google Analytics, our email provider and our AI provider for the Richa chat (OpenAI).</li>',
  ],
  'effective date' => [
    '<p><em>Effective date: 30 November 2026</em></p>',
    '<p><em>Effective date: ' . date('j F Y') . '</em></p>',
  ],
];

$missing = [];
foreach ($changes as $label => [$from, $to]) {
  if (substr_count($html, $from) !== 1) {
    $missing[] = $label;
    continue;
  }
  $html = str_replace($from, $to, $html);
  echo "  $label: updated\n";
}
if ($missing) {
  echo '  NOT changed (text edited since 1 December 2026): ' . implode(', ', $missing) . "\n";
}
if (in_array('chat section', $missing, TRUE)) {
  echo "  The chat section could not be placed: nothing saved. Add it by hand or tell the developer.\n";
  return;
}
if (!$dry_run) {
  $node->get('body')->value = $html;
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Added the Richa AI chat (scripts/privacy-richa-chat.php).');
  $node->path->pathauto = PathautoState::SKIP;
  $node->save();
  echo "  Saved.\n";
}
echo "== Done ==\n";
