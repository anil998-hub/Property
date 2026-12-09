<?php

namespace Drupal\heaven_gold_richa_ai\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\heaven_gold_richa_ai\Service\PropertySearchService;
use Drupal\heaven_gold_richa_ai\Service\QueryParser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Public, read-only property search API for Richa.
 *
 * GET /api/richa/properties?q=...&city=...&type=...&max_budget=...
 * GET /api/richa/properties/{id}
 *
 * Only published, unsold listings the visitor may view are returned. The
 * responses are cacheable (they hold no visitor data) and invalidated when a
 * listing or term changes.
 */
class PropertyApiController extends ControllerBase {

  public function __construct(
    protected PropertySearchService $search,
    protected QueryParser $parser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('heaven_gold_richa_ai.property_search'),
      $container->get('heaven_gold_richa_ai.query_parser'),
    );
  }

  /**
   * Access: Richa is switched on, or the user administers her (testing).
   */
  public function accessEnabled(AccountInterface $account) {
    $config = $this->config('heaven_gold_richa_ai.settings');
    return AccessResult::allowedIf($config->get('enabled') || $account->hasPermission('administer richa ai'))
      ->addCacheableDependency($config)
      ->cachePerPermissions();
  }

  /**
   * GET /api/richa/properties.
   *
   * Query parameters (all optional): q (free text in English, Hindi or
   * Hinglish, read by QueryParser), city (comma-separated), state, type,
   * min_budget, max_budget (rupees), plot_size (sq yd), size_sqft, bedrooms,
   * project, limit (1-20). Explicit parameters override what q says.
   */
  public function search(Request $request) {
    $query = $request->query;
    $filters = [];
    $understood = NULL;
    $q = trim(mb_substr((string) $query->get('q', ''), 0, 300));
    if ($q !== '') {
      $understood = $this->parser->parse($q);
      $filters = $understood;
      $projects = $this->search->findMentionedProjects($q);
      if ($projects) {
        $filters['nids'] = $projects;
        $understood['projects'] = $projects;
      }
    }
    if ($query->has('city')) {
      $filters['cities'] = array_map('trim', explode(',', mb_strtolower((string) $query->get('city'))));
    }
    if ($query->has('state')) {
      $state = mb_strtolower(trim((string) $query->get('state')));
      $filters['cities'] = QueryParser::STATES[$state] ?? [$state . ' (state)'];
    }
    $map = [
      'type' => 'property_type',
      'min_budget' => 'min_budget',
      'max_budget' => 'max_budget',
      'plot_size' => 'plot_size_sq_yd',
      'size_sqft' => 'size_sq_ft',
      'bedrooms' => 'bedrooms',
      'project' => 'project',
    ];
    foreach ($map as $param => $key) {
      if ($query->has($param)) {
        $filters[$key] = (string) $query->get($param);
      }
    }
    $limit = (int) $query->get('limit', $this->config('heaven_gold_richa_ai.settings')->get('max_results') ?: 5);
    $result = $this->search->search($filters, $limit);

    $data = [
      'total' => $result['total'],
      'filters' => $result['filters'],
      'understood' => $understood,
      'results' => $result['results'],
      'notice' => 'Prices and sizes as listed on the website. Indicative only, subject to availability and confirmation by Heaven Gold Real Estate.',
    ];
    return $this->respond($data, ['url.query_args']);
  }

  /**
   * GET /api/richa/properties/{id}.
   */
  public function detail(int $id) {
    $listing = $this->search->getDetails($id);
    if (!$listing) {
      return $this->respond(['error' => 'not_found', 'message' => 'This property is not available.'], [], 404);
    }
    return $this->respond($listing, []);
  }

  /**
   * A cacheable JSON response.
   */
  protected function respond(array $data, array $contexts, int $status = 200): CacheableJsonResponse {
    $response = new CacheableJsonResponse($data, $status);
    $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $meta = (new CacheableMetadata())
      ->setCacheTags(['node_list', 'taxonomy_term_list', 'config:heaven_gold_richa_ai.settings'])
      ->setCacheContexts(array_merge(['user.permissions'], $contexts));
    $response->addCacheableDependency($meta);
    $response->headers->set('X-Robots-Tag', 'noindex');
    return $response;
  }

}
