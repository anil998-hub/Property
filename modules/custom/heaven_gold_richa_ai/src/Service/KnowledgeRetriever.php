<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Finds the passages that best answer a question (the "R" in RAG).
 *
 * Hybrid retrieval:
 * - keyword ranking (BM25) over the passages: always available, no cost;
 * - meaning-based ranking (embeddings, cosine similarity): when the AI key
 *   is set and the passages are embedded. Needed for Hindi questions, since
 *   the site's text is English.
 * The two rankings are merged with reciprocal rank fusion. The index is
 * small (about a hundred passages), so it is searched in PHP: no vector
 * database or extra package.
 *
 * Passages are context for Richa's answers, never a source of prices or
 * availability (those come from PropertySearchService). Every passage keeps
 * its source title and URL so answers can cite it.
 */
class KnowledgeRetriever {

  /**
   * Words that carry no meaning for retrieval (English + Hinglish).
   */
  const STOPWORDS = ['a', 'an', 'the', 'is', 'are', 'was', 'be', 'to', 'of', 'in', 'on', 'at', 'for', 'and', 'or', 'with', 'by', 'from', 'as', 'it', 'its', 'this', 'that', 'what', 'which', 'who', 'how', 'do', 'does', 'can', 'i', 'me', 'my', 'we', 'our', 'you', 'your', 'there', 'any', 'about', 'tell', 'please', 'kya', 'hai', 'hain', 'ka', 'ki', 'ke', 'ko', 'mein', 'me', 'se', 'aur', 'bhi', 'koi', 'kaun', 'kaise', 'batao', 'bataiye', 'mujhe', 'chahiye', 'ji'];

  /**
   * BM25 parameters.
   */
  const K1 = 1.4;
  const B = 0.75;

  public function __construct(
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected OpenAiClient $openAi,
    protected CacheBackendInterface $cache,
    protected Transliterator $transliterator,
  ) {}

  /**
   * Retrieves passages.
   *
   * @param string $query
   *   The question.
   * @param int $limit
   *   Number of passages.
   * @param array $options
   *   - nids: only these nodes (e.g. the listing being discussed).
   *   - source_types: only these types (listing, listing_faq, page, guide,
   *     policy).
   *
   * @return array
   *   - passages: each text, title, url, nid, source_type, score, matched_by.
   *   - mode: 'hybrid' or 'keyword'.
   */
  public function search(string $query, int $limit = 5, array $options = []): array {
    $query = trim(mb_substr($query, 0, 500));
    // Hindi script is searched as Hinglish: the site text is English, and
    // Devanagari barely matches it (see Transliterator).
    if (Transliterator::hasDevanagari($query)) {
      $query = $this->transliterator->toLatin($query);
    }
    $index = $this->index();
    $candidates = array_filter($index['passages'], function ($p) use ($options) {
      return (empty($options['nids']) || in_array($p['nid'], $options['nids'])) &&
        (empty($options['source_types']) || in_array($p['source_type'], $options['source_types'], TRUE));
    });
    if ($query === '' || !$candidates) {
      return ['passages' => [], 'mode' => 'keyword'];
    }

    $keyword = $this->bm25($query, $candidates, $index['df'], $index['avg_len'], count($index['passages']));
    $semantic = [];
    $mode = 'keyword';
    if ($index['embedded'] && ($qv = $this->openAi->embed([$query]))) {
      $mode = 'hybrid';
      foreach ($candidates as $id => $p) {
        if ($p['embedding']) {
          $semantic[$id] = self::dot($qv[0], $p['embedding']);
        }
      }
      arsort($semantic);
      // Ignore weak semantic matches.
      $semantic = array_filter($semantic, fn($s) => $s >= 0.25);
    }

    // Reciprocal rank fusion.
    $fused = [];
    foreach ([$keyword, $semantic] as $ranking) {
      $rank = 0;
      foreach ($ranking as $id => $score) {
        $fused[$id] = ($fused[$id] ?? 0) + 1 / (60 + ++$rank);
      }
    }
    arsort($fused);

    $out = [];
    $nodes = $this->entityTypeManager->getStorage('node');
    foreach (array_keys($fused) as $id) {
      $p = $candidates[$id];
      // Access is checked again: content may have changed since indexing.
      $node = $nodes->load($p['nid']);
      if (!$node || !$node->isPublished() || !$node->access('view')) {
        continue;
      }
      $out[] = [
        'text' => $p['text'],
        'title' => $p['title'],
        // Built now, not stored: indexing may run without the site address
        // (drush, cron), and aliases can change.
        'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
        'nid' => $p['nid'],
        'source_type' => $p['source_type'],
        'score' => round($fused[$id], 4),
        'matched_by' => implode('+', array_keys(array_filter(['keyword' => isset($keyword[$id]), 'meaning' => isset($semantic[$id])]))),
      ];
      if (count($out) >= $limit) {
        break;
      }
    }
    return ['passages' => $out, 'mode' => $mode];
  }

  /**
   * Tokens of a text (lower case, letters and digits, no stopwords).
   */
  public static function tokens(string $text): array {
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    foreach ($words as $w) {
      if (in_array($w, self::STOPWORDS, TRUE) || mb_strlen($w) < 2) {
        continue;
      }
      // Light stemming: plots → plot, schools → school.
      if (mb_strlen($w) > 4 && str_ends_with($w, 's') && !str_ends_with($w, 'ss')) {
        $w = mb_substr($w, 0, -1);
      }
      $out[] = $w;
    }
    return $out;
  }

  /**
   * BM25 scores, best first (only passages with a match).
   */
  protected function bm25(string $query, array $passages, array $df, float $avg_len, int $n): array {
    $terms = array_unique(self::tokens($query));
    $scores = [];
    foreach ($passages as $id => $p) {
      $score = 0;
      foreach ($terms as $t) {
        $tf = $p['tf'][$t] ?? 0;
        if (!$tf) {
          continue;
        }
        $idf = log(1 + ($n - ($df[$t] ?? 0) + 0.5) / (($df[$t] ?? 0) + 0.5));
        $score += $idf * ($tf * (self::K1 + 1)) / ($tf + self::K1 * (1 - self::B + self::B * $p['len'] / max(1, $avg_len)));
      }
      if ($score > 0) {
        $scores[$id] = $score;
      }
    }
    arsort($scores);
    return $scores;
  }

  /**
   * The index in memory (cached until the index changes).
   */
  protected function index(): array {
    if ($cached = $this->cache->get('heaven_gold_richa_ai:index')) {
      return $cached->data;
    }
    $model = $this->openAi->embeddingModel();
    $passages = [];
    $df = [];
    $total_len = 0;
    $embedded = 0;
    $rows = $this->database->select(KnowledgeIndexer::TABLE, 'c')
      ->fields('c', ['id', 'nid', 'source_type', 'title', 'url', 'text', 'embedding', 'embedding_model'])
      ->execute();
    foreach ($rows as $r) {
      $tokens = self::tokens($r->title . ' ' . $r->text);
      $tf = array_count_values($tokens);
      foreach (array_keys($tf) as $t) {
        $df[$t] = ($df[$t] ?? 0) + 1;
      }
      $vector = $r->embedding_model === $model ? KnowledgeIndexer::unpack($r->embedding) : NULL;
      $embedded += $vector ? 1 : 0;
      $passages[$r->id] = [
        'nid' => (int) $r->nid,
        'source_type' => $r->source_type,
        'title' => $r->title,
        'url' => $r->url,
        'text' => $r->text,
        'tf' => $tf,
        'len' => count($tokens),
        'embedding' => $vector,
      ];
      $total_len += count($tokens);
    }
    $index = [
      'passages' => $passages,
      'df' => $df,
      'avg_len' => $passages ? $total_len / count($passages) : 0,
      'embedded' => $embedded,
    ];
    $this->cache->set('heaven_gold_richa_ai:index', $index, CacheBackendInterface::CACHE_PERMANENT, [KnowledgeIndexer::CACHE_TAG]);
    return $index;
  }

  /**
   * Dot product of two unit vectors (= cosine similarity).
   */
  public static function dot(array $a, array $b): float {
    $s = 0.0;
    $n = min(count($a), count($b));
    for ($i = 0; $i < $n; $i++) {
      $s += $a[$i] * $b[$i];
    }
    return $s;
  }

}
