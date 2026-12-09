<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Builds Richa's knowledge index (table richa_chunk) from public content.
 *
 * Indexed: published listings that are not sold (text, details, FAQ),
 * published pages (landing pages, About, Terms, Privacy) and published
 * guides. Nothing private: vendor details, unpublished or sold content are
 * never indexed, and the index is checked again for access at query time.
 *
 * Passages are saved at once (keyword search works immediately). Their
 * embeddings are added by embedPending() (cron or drush), so saving a node
 * never waits for, or fails because of, the AI provider. A passage whose text
 * did not change keeps its embedding (no repeat cost).
 */
class KnowledgeIndexer {

  const TABLE = 'richa_chunk';
  const CACHE_TAG = 'richa_knowledge';

  public function __construct(
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ContentChunker $chunker,
    protected OpenAiClient $openAi,
    protected ConfigFactoryInterface $configFactory,
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected TimeInterface $time,
  ) {}

  /**
   * Node types to index (settings: rag.bundles).
   */
  public function bundles(): array {
    return $this->configFactory->get('heaven_gold_richa_ai.settings')->get('rag.bundles') ?: ['luxury_listings', 'page', 'guide'];
  }

  /**
   * (Re)indexes one node, or removes it when it should not be indexed.
   *
   * @return int
   *   Number of passages now stored for the node.
   */
  public function indexNode(int $nid): int {
    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    $passages = $node && $this->shouldIndex($node) ? $this->passages($node) : [];

    $existing = $this->database->select(self::TABLE, 'c')
      ->fields('c', ['text_hash', 'embedding', 'embedding_model'])
      ->condition('nid', $nid)
      ->execute()->fetchAllAssoc('text_hash', \PDO::FETCH_ASSOC);

    $transaction = $this->database->startTransaction();
    $this->database->delete(self::TABLE)->condition('nid', $nid)->execute();
    foreach ($passages as $i => $p) {
      $hash = hash('sha256', $p['text']);
      $keep = $existing[$hash] ?? NULL;
      $this->database->insert(self::TABLE)->fields([
        'nid' => $nid,
        'delta' => $i,
        'source_type' => $p['source_type'],
        'title' => mb_substr($p['title'], 0, 255),
        'url' => mb_substr($p['url'], 0, 255),
        'text' => $p['text'],
        'text_hash' => $hash,
        'embedding' => $keep['embedding'] ?? NULL,
        'embedding_model' => $keep['embedding_model'] ?? '',
        'changed' => $this->time->getRequestTime(),
      ])->execute();
    }
    unset($transaction);
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
    return count($passages);
  }

  /**
   * Removes a node from the index.
   */
  public function removeNode(int $nid): void {
    $this->database->delete(self::TABLE)->condition('nid', $nid)->execute();
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
  }

  /**
   * Re-indexes all content of the indexed types.
   *
   * @return array
   *   Counts: nodes, passages, removed (passages of nodes no longer indexed).
   */
  public function rebuild(): array {
    $nids = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', $this->bundles(), 'IN')
      ->execute();
    $passages = $indexed = 0;
    foreach ($nids as $nid) {
      $count = $this->indexNode((int) $nid);
      $passages += $count;
      $indexed += $count ? 1 : 0;
    }
    $removed = $this->database->delete(self::TABLE)
      ->condition('nid', $nids ?: [0], 'NOT IN')
      ->execute();
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
    // nodes: pages now in the index (drafts and sold listings are not).
    return ['nodes' => $indexed, 'passages' => $passages, 'removed' => (int) $removed];
  }

  /**
   * Adds embeddings to passages that have none (or an old model's).
   *
   * @return int|null
   *   Number embedded, or NULL when there is no API key or the call failed.
   */
  public function embedPending(int $limit = 200): ?int {
    if (!$this->openAi->isConfigured()) {
      return NULL;
    }
    $model = $this->openAi->embeddingModel();
    $done = 0;
    while ($done < $limit) {
      $rows = $this->database->select(self::TABLE, 'c')
        ->fields('c', ['id', 'text'])
        ->condition($this->database->condition('OR')->isNull('embedding')->condition('embedding_model', $model, '<>'))
        ->range(0, min(64, $limit - $done))
        ->execute()->fetchAllKeyed();
      if (!$rows) {
        break;
      }
      $vectors = $this->openAi->embed(array_values($rows));
      if ($vectors === NULL) {
        return $done ?: NULL;
      }
      foreach (array_keys($rows) as $i => $id) {
        $this->database->update(self::TABLE)
          ->fields(['embedding' => self::pack($vectors[$i]), 'embedding_model' => $model])
          ->condition('id', $id)
          ->execute();
      }
      $done += count($rows);
    }
    if ($done) {
      $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
    }
    return $done;
  }

  /**
   * Index statistics for the settings page.
   */
  public function stats(): array {
    $q = $this->database->select(self::TABLE, 'c');
    $q->addExpression('COUNT(*)', 'passages');
    $q->addExpression('COUNT(DISTINCT nid)', 'nodes');
    $q->addExpression('SUM(CASE WHEN embedding IS NOT NULL AND embedding_model = :m THEN 1 ELSE 0 END)', 'embedded', [':m' => $this->openAi->embeddingModel()]);
    $q->addExpression('MAX(changed)', 'changed');
    return array_map('intval', (array) $q->execute()->fetchAssoc());
  }

  /**
   * Whether a node belongs in the index.
   */
  public function shouldIndex(NodeInterface $node): bool {
    if (!$node->isPublished() || !in_array($node->bundle(), $this->bundles(), TRUE)) {
      return FALSE;
    }
    // The front page node has no text of its own (the home page is blocks).
    if ($this->configFactory->get('system.site')->get('page.front') === '/node/' . $node->id()) {
      return FALSE;
    }
    if ($node->hasField('field_sold_on') && !$node->get('field_sold_on')->isEmpty()) {
      return FALSE;
    }
    // Only what an anonymous visitor may see.
    return $node->access('view', $this->entityTypeManager->getStorage('user')->load(0));
  }

  /**
   * The passages of a node.
   *
   * @return array
   *   Each: text, title, url, source_type.
   */
  protected function passages(NodeInterface $node): array {
    $title = trim(preg_replace('/\s+/', ' ', $node->label()));
    // Relative: for reference only. Answers use the live URL (KnowledgeRetriever).
    $url = $node->toUrl()->toString();
    $type = match ($node->bundle()) {
      'luxury_listings' => 'listing',
      'guide' => 'guide',
      default => in_array(mb_strtolower($title), ['terms', 'privacy policy'], TRUE) ? 'policy' : 'page',
    };
    $context = $title;
    if ($type === 'listing' && ($city = $node->get('field_city')->entity)) {
      $context .= ' (' . $city->label() . ')';
    }

    $lines = [];
    foreach (['body', 'field_description', 'field_property_details'] as $field) {
      if ($node->hasField($field) && !$node->get($field)->isEmpty()) {
        $lines = array_merge($lines, $this->chunker->htmlToLines((string) $node->get($field)->value));
      }
    }
    $out = [];
    foreach ($this->chunker->chunk($lines, $context) as $text) {
      $out[] = ['text' => $text, 'title' => $title, 'url' => $url, 'source_type' => $type];
    }
    // FAQ: one passage per question, so answers are not split.
    if ($node->hasField('field_contact_us')) {
      foreach ($node->get('field_contact_us')->referencedEntities() as $p) {
        $q = $p->hasField('field_title') ? trim(strip_tags((string) $p->get('field_title')->value)) : '';
        $a = $p->hasField('field_description') ? implode(' ', $this->chunker->htmlToLines((string) $p->get('field_description')->value)) : '';
        if ($q !== '' && $a !== '') {
          $out[] = ['text' => $context . ' – FAQ: ' . $q . ' ' . mb_substr($a, 0, 1500), 'title' => $title, 'url' => $url, 'source_type' => $type === 'listing' ? 'listing_faq' : $type];
        }
      }
    }
    return $out;
  }

  /**
   * Vector to binary (float32), and back.
   */
  public static function pack(array $vector): string {
    return pack('g*', ...$vector);
  }

  public static function unpack(?string $blob): ?array {
    return $blob ? array_values(unpack('g*', $blob)) : NULL;
  }

}
