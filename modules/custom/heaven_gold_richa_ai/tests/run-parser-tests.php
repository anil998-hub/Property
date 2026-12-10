<?php

/**
 * @file
 * Runs the parser test cases without PHPUnit (the project has no dev
 * packages). Same cases as tests/src/Unit.
 *
 * Usage: vendor/bin/drush php:script modules/custom/heaven_gold_richa_ai/tests/run-parser-tests.php
 */

use Drupal\heaven_gold_richa_ai\Service\ListingTextParser;
use Drupal\heaven_gold_richa_ai\Service\QueryParser;

$cases = require __DIR__ . '/fixtures/parser-cases.php';
$q = new QueryParser();
$t = new ListingTextParser();
$pass = $fail = 0;
$check = function (string $label, array $expected, array $actual) use (&$pass, &$fail) {
  foreach ($expected as $k => $v) {
    if (($actual[$k] ?? NULL) !== $v) {
      $fail++;
      echo "FAIL $label [$k]: expected " . json_encode($v, JSON_UNESCAPED_UNICODE) . ', got ' . json_encode($actual[$k] ?? NULL, JSON_UNESCAPED_UNICODE) . "\n";
      return;
    }
  }
  $pass++;
};
foreach ($cases['query'] as $msg => $exp) {
  $check("query \"$msg\"", $exp, $q->parse($msg));
}
foreach ($cases['query_absent'] as $msg => $keys) {
  $got = $q->parse($msg);
  $set = array_intersect($keys, array_keys($got));
  if ($set) {
    $fail++;
    echo "FAIL absent \"$msg\": guessed " . implode(',', $set) . "\n";
  }
  else {
    $pass++;
  }
}
foreach ($cases['size'] as [$text, $plot, $exp]) {
  $check("size \"$text\"", $exp, $t->parseSize($text, $plot));
}
foreach ($cases['price'] as $text => $exp) {
  $check("price \"$text\"", $exp, $t->parsePrice($text));
}
echo "$pass passed, $fail failed\n";

// Retrieval (RAG) helpers.
$chunker = new \Drupal\heaven_gold_richa_ai\Service\ContentChunker();
foreach ($cases['chunk'] as [$html, $context, $exp]) {
  $chunks = $chunker->chunk($chunker->htmlToLines($html), $context);
  $ok = count($chunks) === $exp['count'] && (!isset($exp['contains']) || str_contains($chunks[0] ?? '', $exp['contains']));
  $ok ? $pass++ : ($fail++ || TRUE) && print("FAIL chunk: got " . json_encode($chunks, JSON_UNESCAPED_UNICODE) . "\n");
}
foreach ($cases['tokens'] as $text => $exp) {
  $got = \Drupal\heaven_gold_richa_ai\Service\KnowledgeRetriever::tokens($text);
  $got === $exp ? $pass++ : ($fail++ || TRUE) && print("FAIL tokens \"$text\": " . json_encode($got) . "\n");
}
$v = \Drupal\heaven_gold_richa_ai\Service\OpenAiClient::normalise([3.0, 4.0]);
$back = \Drupal\heaven_gold_richa_ai\Service\KnowledgeIndexer::unpack(\Drupal\heaven_gold_richa_ai\Service\KnowledgeIndexer::pack($v));
abs($back[0] - 0.6) < 1e-6 && abs(\Drupal\heaven_gold_richa_ai\Service\KnowledgeRetriever::dot($back, $back) - 1) < 1e-6 ? $pass++ : ($fail++ || TRUE) && print("FAIL vector pack/dot\n");
$tr = new \Drupal\heaven_gold_richa_ai\Service\Transliterator();
foreach ($cases['translit'] as $hi => $exp) {
  $got = $tr->toLatin($hi);
  $got === $exp ? $pass++ : ($fail++ || TRUE) && print("FAIL translit \"$hi\": $got\n");
}
foreach ($cases['mask'] as $in => $exp) {
  $got = \Drupal\heaven_gold_richa_ai\Service\ConversationStore::mask($in);
  $got === $exp ? $pass++ : ($fail++ || TRUE) && print("FAIL mask \"$in\": $got\n");
}
foreach ($cases['contact_intent'] as $msg => $exp) {
  $got = (bool) preg_match(\Drupal\heaven_gold_richa_ai\Service\ChatService::CONTACT_INTENT, $msg);
  $got === $exp ? $pass++ : ($fail++ || TRUE) && print("FAIL contact intent \"$msg\"\n");
}
echo "RAG: $pass passed, $fail failed (cumulative)\n";
