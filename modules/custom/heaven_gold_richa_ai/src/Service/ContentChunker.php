<?php

namespace Drupal\heaven_gold_richa_ai\Service;

/**
 * Splits page text into passages for retrieval (RAG).
 *
 * HTML is turned into plain text that keeps headings and list items as
 * separate lines. Passages are about 120 words, overlap by 25 words, and
 * start with the nearest heading so a passage makes sense on its own.
 * Pure PHP, no Drupal services (unit tested).
 */
class ContentChunker {

  public function __construct(
    protected int $wordsPerChunk = 120,
    protected int $overlap = 25,
  ) {}

  /**
   * HTML to plain text lines (headings marked with "## ").
   *
   * @return string[]
   *   Non-empty lines.
   */
  public function htmlToLines(string $html): array {
    $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html);
    $html = preg_replace('#<h[1-6][^>]*>#i', "\n## ", $html);
    $html = preg_replace('#</h[1-6]>|<br\s*/?>|</p>|</li>|</tr>|</div>#i', "\n", $html);
    $html = preg_replace('#<li[^>]*>#i', "\n- ", $html);
    $html = preg_replace('#</t[dh]>#i', ' | ', $html);
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // Emoji ticks and bullets used in the listings ("✅ Near ...").
    $text = preg_replace('/[\x{2705}\x{2714}\x{2611}\x{25CF}\x{2022}\x{27A4}\x{1F300}-\x{1FAFF}]/u', '- ', $text);
    $lines = [];
    foreach (preg_split('/\R/u', $text) as $line) {
      $line = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line), " -|");
      if ($line !== '' && $line !== '##') {
        $lines[] = $line;
      }
    }
    return $lines;
  }

  /**
   * Splits text lines into passages.
   *
   * @param string[] $lines
   *   Lines from htmlToLines() (or plain sentences).
   * @param string $context
   *   Prefix for every passage, e.g. the page title.
   *
   * @return string[]
   *   Passages.
   */
  public function chunk(array $lines, string $context = ''): array {
    $chunks = [];
    $words = [];
    $heading = '';
    $flush = function () use (&$chunks, &$words, &$heading, $context) {
      if (count($words) >= 8) {
        $prefix = trim($context . ($heading !== '' ? ' – ' . $heading : ''));
        $chunks[] = ($prefix !== '' ? $prefix . ': ' : '') . implode(' ', $words);
      }
    };
    foreach ($lines as $line) {
      if (str_starts_with($line, '## ')) {
        $flush();
        $words = [];
        $heading = mb_substr(trim(substr($line, 3)), 0, 120);
        continue;
      }
      foreach (preg_split('/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        $words[] = $w;
        if (count($words) >= $this->wordsPerChunk) {
          $flush();
          $words = array_slice($words, -$this->overlap);
        }
      }
      // Keep line ends as sentence breaks.
      if ($words && !preg_match('/[.!?:;]$/u', end($words))) {
        $words[count($words) - 1] .= '.';
      }
    }
    if (count($words) > $this->overlap || !$chunks) {
      $flush();
    }
    return array_values(array_unique($chunks));
  }

}
