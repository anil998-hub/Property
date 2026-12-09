<?php

namespace Drupal\heaven_gold_richa_ai\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\heaven_gold_richa_ai\Service\KnowledgeIndexer;
use Drupal\heaven_gold_richa_ai\Service\KnowledgeRetriever;
use Drupal\heaven_gold_richa_ai\Service\OpenAiClient;
use Drupal\heaven_gold_richa_ai\Service\PropertySearchService;
use Drupal\heaven_gold_richa_ai\Service\QueryParser;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin test page: what Richa would find for a question.
 *
 * Shows the knowledge passages (RAG) and the matching listings (property
 * search) for a question, without the AI. Works while Richa is switched off.
 * Nothing is stored.
 */
class RichaTestForm extends FormBase {

  public function __construct(
    protected KnowledgeRetriever $retriever,
    protected KnowledgeIndexer $indexer,
    protected PropertySearchService $search,
    protected QueryParser $parser,
    protected OpenAiClient $openAi,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('heaven_gold_richa_ai.knowledge_retriever'),
      $container->get('heaven_gold_richa_ai.knowledge_indexer'),
      $container->get('heaven_gold_richa_ai.property_search'),
      $container->get('heaven_gold_richa_ai.query_parser'),
      $container->get('heaven_gold_richa_ai.openai'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'heaven_gold_richa_ai_test';
  }

  /**
   * Example questions (buttons fill the box).
   */
  const EXAMPLES = [
    'Is there a school near Nidhivan?',
    'Mujhe Tapukara mein 100 gaj ka plot chahiye, budget 20 lakh',
    'Who is Heaven Gold Real Estate?',
    'Do you share my phone number?',
    'Krish Icon possession',
    'स्कूल पास में है? Nidhivan',
  ];

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $stats = $this->indexer->stats();
    $form['status'] = [
      '#type' => 'item',
      '#markup' => $this->t('Index: @p passages from @n pages, @e with embeddings. Search mode: <strong>@mode</strong>.', [
        '@p' => $stats['passages'],
        '@n' => $stats['nodes'],
        '@e' => $stats['embedded'],
        '@mode' => $this->openAi->isConfigured() && $stats['embedded'] ? $this->t('keyword + meaning') : $this->t('keyword only (no AI key or no embeddings yet: Hindi questions will find little)'),
      ]),
    ];
    $form['question'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Question, as a visitor would ask it'),
      '#rows' => 2,
      '#maxlength' => 500,
      '#required' => TRUE,
      '#default_value' => $form_state->getValue('question', ''),
    ];
    $form['options'] = ['#type' => 'container', '#attributes' => ['class' => ['container-inline']]];
    $form['options']['limit'] = [
      '#type' => 'select',
      '#title' => $this->t('Passages'),
      '#options' => array_combine(range(1, 10), range(1, 10)),
      '#default_value' => $form_state->getValue('limit', 5),
    ];
    $form['options']['source'] = [
      '#type' => 'select',
      '#title' => $this->t('Only from'),
      '#options' => [
        '' => $this->t('- All -'),
        'listing' => $this->t('Listing text'),
        'listing_faq' => $this->t('Listing FAQs'),
        'page' => $this->t('Pages'),
        'policy' => $this->t('Terms and privacy'),
        'guide' => $this->t('Guides'),
      ],
      '#default_value' => $form_state->getValue('source', ''),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Search')];

    $form['examples'] = [
      '#type' => 'details',
      '#title' => $this->t('Example questions'),
      '#open' => !$form_state->get('results'),
    ];
    foreach (self::EXAMPLES as $i => $example) {
      $form['examples']['example_' . $i] = [
        '#type' => 'submit',
        '#value' => $example,
        '#name' => 'example_' . $i,
        '#limit_validation_errors' => [],
        '#submit' => ['::useExample'],
        '#example' => $example,
      ];
    }

    if ($results = $form_state->get('results')) {
      $form['results'] = $this->buildResults($results);
    }
    return $form;
  }

  /**
   * Example button: search that question.
   */
  public function useExample(array &$form, FormStateInterface $form_state) {
    $question = $form_state->getTriggeringElement()['#example'];
    $form_state->setValue('question', $question);
    $input = $form_state->getUserInput();
    $input['question'] = $question;
    $form_state->setUserInput($input);
    $this->runSearch($form_state, $question, 5, '');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->runSearch($form_state, (string) $form_state->getValue('question'), (int) $form_state->getValue('limit'), (string) $form_state->getValue('source'));
  }

  /**
   * Runs both searches and keeps the results for display.
   */
  protected function runSearch(FormStateInterface $form_state, string $question, int $limit, string $source) {
    $question = trim($question);
    $knowledge = $this->retriever->search($question, max(1, min($limit, 10)), $source !== '' ? ['source_types' => [$source]] : []);
    $understood = $this->parser->parse($question);
    $filters = $understood;
    if ($projects = $this->search->findMentionedProjects($question)) {
      $filters['nids'] = $projects;
    }
    // Only search listings when the question names something to filter on.
    $property = array_diff(array_keys($filters), ['language']) ? $this->search->search($filters, 5) : NULL;
    $form_state->set('results', [
      'question' => $question,
      'knowledge' => $knowledge,
      'understood' => $understood,
      'property' => $property,
    ]);
    $form_state->setRebuild();
  }

  /**
   * Result tables.
   */
  protected function buildResults(array $r): array {
    $build = ['#type' => 'container', '#weight' => 100];
    $build['heading'] = ['#markup' => '<h2>' . $this->t('Results for: @q', ['@q' => $r['question']]) . '</h2>'];

    // What the property search understood.
    $understood = [];
    foreach ($r['understood'] as $k => $v) {
      $understood[] = $k . ' = ' . (is_array($v) ? implode(', ', $v) : $v);
    }
    $build['understood'] = [
      '#type' => 'item',
      '#title' => $this->t('Understood from the question'),
      '#markup' => $understood ? implode(' · ', array_map('htmlspecialchars', $understood)) : $this->t('nothing'),
    ];

    // Knowledge passages.
    $rows = [];
    foreach ($r['knowledge']['passages'] as $i => $p) {
      $rows[] = [
        $i + 1,
        ['data' => ['#type' => 'link', '#title' => $p['title'], '#url' => Url::fromUri($p['url'])]],
        $p['source_type'],
        $p['matched_by'],
        ['data' => ['#plain_text' => $p['text']]],
      ];
    }
    $build['knowledge'] = [
      '#type' => 'table',
      '#caption' => $this->t('Knowledge passages (RAG): mode @mode', ['@mode' => $r['knowledge']['mode']]),
      '#header' => ['#', $this->t('Source'), $this->t('Type'), $this->t('Found by'), $this->t('Passage')],
      '#rows' => $rows,
      '#empty' => $this->t('No passages found. Hindi questions need the AI key and embeddings (drush richa:index).'),
    ];

    // Matching listings.
    if ($r['property'] === NULL) {
      $build['property'] = ['#markup' => '<p>' . $this->t('No city, type, budget, size or project in the question, so no listing search.') . '</p>'];
    }
    else {
      $rows = [];
      foreach ($r['property']['results'] as $l) {
        $rows[] = [
          ['data' => ['#type' => 'link', '#title' => $l['title'], '#url' => Url::fromUri($l['url'])]],
          $l['city'],
          $l['property_type'],
          $l['price_text'] ?? '',
          $l['price_from_text'] ?? '',
          $l['size']['text'] . ($l['size']['clear'] ? '' : ' ⚠ unclear'),
          isset($l['indicative_price_for_requested_size']) ? $l['indicative_price_for_requested_size']['price_text'] . ' (' . $l['indicative_price_for_requested_size']['size_sq_yd'] . ' sq yd)' : '',
        ];
      }
      $build['property'] = [
        '#type' => 'table',
        '#caption' => $this->t('Matching listings: @n', ['@n' => $r['property']['total']]),
        '#header' => [$this->t('Listing'), $this->t('City'), $this->t('Type'), $this->t('Price (listed)'), $this->t('From'), $this->t('Size'), $this->t('Indicative for asked size')],
        '#rows' => $rows,
        '#empty' => $this->t('No listing matches these filters.'),
      ];
    }
    $build['note'] = ['#markup' => '<p><em>' . $this->t('This page shows what Richa would read, not her answer. The chat (AI) is built in phase 3.') . '</em></p>'];
    return $build;
  }

}
