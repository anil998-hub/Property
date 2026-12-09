<?php

namespace Drupal\heaven_gold_richa_ai\Drush\Commands;

use Drupal\heaven_gold_richa_ai\Service\KnowledgeIndexer;
use Drupal\heaven_gold_richa_ai\Service\KnowledgeRetriever;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Drush commands for Richa's knowledge index.
 */
final class RichaCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'heaven_gold_richa_ai.knowledge_indexer')]
    protected KnowledgeIndexer $indexer,
    #[Autowire(service: 'heaven_gold_richa_ai.knowledge_retriever')]
    protected KnowledgeRetriever $retriever,
  ) {
    parent::__construct();
  }

  /**
   * Rebuilds the knowledge index and adds embeddings (if the key is set).
   */
  #[CLI\Command(name: 'richa:index')]
  #[CLI\Option(name: 'no-embed', description: 'Only rebuild the passages, do not call the AI provider.')]
  #[CLI\Usage(name: 'drush richa:index', description: 'Rebuild passages and embed new ones.')]
  public function index(array $options = ['no-embed' => FALSE]): void {
    $counts = $this->indexer->rebuild();
    $this->io()->writeln(sprintf('Passages: %d from %d pages (%d removed).', $counts['passages'], $counts['nodes'], $counts['removed']));
    if ($options['no-embed']) {
      return;
    }
    $done = $this->indexer->embedPending(1000);
    $this->io()->writeln($done === NULL ? 'Embeddings: skipped (no AI key, or the provider call failed: see the log).' : sprintf('Embeddings added: %d.', $done));
    $stats = $this->indexer->stats();
    $this->io()->writeln(sprintf('Embedded: %d of %d passages.', $stats['embedded'], $stats['passages']));
  }

  /**
   * Shows the passages Richa would use to answer a question.
   */
  #[CLI\Command(name: 'richa:ask')]
  #[CLI\Argument(name: 'question', description: 'The question.')]
  #[CLI\Option(name: 'limit', description: 'Number of passages.')]
  #[CLI\Usage(name: 'drush richa:ask "Is there a school near Nidhivan?"', description: 'Top passages.')]
  public function askKnowledge(string $question, array $options = ['limit' => 3]): void {
    $result = $this->retriever->search($question, (int) $options['limit']);
    $this->io()->writeln('Mode: ' . $result['mode']);
    foreach ($result['passages'] as $i => $p) {
      $this->io()->writeln(sprintf("\n%d. [%s, %s, %s] %s\n   %s\n   %s", $i + 1, $p['source_type'], $p['matched_by'], $p['score'], $p['title'], $p['url'], mb_substr($p['text'], 0, 300)));
    }
    if (!$result['passages']) {
      $this->io()->writeln('No passages found.');
    }
  }

}
