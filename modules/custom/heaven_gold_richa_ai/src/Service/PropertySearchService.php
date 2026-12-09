<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\node\NodeInterface;

/**
 * Searches the published property listings (content type luxury_listings).
 *
 * The only source of property facts for Richa: every price, size and
 * location she gives comes from here, as stored in Drupal. Listings that are
 * unpublished, marked sold, or not viewable by the visitor are never
 * returned. Values that are unclear in the data are flagged, not guessed.
 *
 * Fields used (verified in docs/RICHA_AI_DISCOVERY.md): field_city (city
 * term), field_properties (property type term), field_flats (BHK term),
 * field_beds, field_price_from (starting price, rupees), field_money (price
 * text), field_sqft (size text), field_locality, field_possession,
 * field_rera_number, field_confirmed, field_sold_on, field_image,
 * field_description, body, field_contact_us (FAQ paragraphs).
 */
class PropertySearchService {

  const BUNDLE = 'luxury_listings';

  /**
   * Property type terms (vocabulary "property") for each normalised type.
   */
  const TYPE_TERMS = [
    'plot' => ['plots', 'plot'],
    'apartment' => ['apartment', 'studio'],
    'villa' => ['villa', 'townhouse'],
    'commercial' => ['commercial', 'office'],
  ];

  /**
   * Words not used to recognise a project in a message.
   */
  const NAME_STOPWORDS = ['the', 'plots', 'plot', 'in', 'luxury', 'independent', 'for', 'sale', 'flat', 'flats', '2', '3', 'bhk', 'residential', 'premium', 'price', 'list', 'affordable'];

  /**
   * Per-request cache of formatted listings, keyed by node ID.
   */
  protected array $listings = [];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected ListingTextParser $text,
    protected TimeInterface $time,
  ) {}

  /**
   * Searches listings.
   *
   * @param array $filters
   *   Any of: cities (list of bhiwadi|tapukara|dharuhera), property_type
   *   (plot|apartment|villa|commercial), min_budget, max_budget (rupees),
   *   plot_size_sq_yd, size_sq_ft, bedrooms, project (text in the title),
   *   nids (list of node IDs).
   * @param int $limit
   *   Maximum number of results.
   *
   * @return array
   *   - results: formatted listings (see format()), best match first.
   *   - total: number of matching listings.
   *   - filters: the filters that were applied.
   */
  public function search(array $filters, int $limit = 5): array {
    $filters = $this->normaliseFilters($filters);
    $matches = [];
    $listings = empty($filters['unmatched']) ? $this->loadListings($filters['nids'] ?? NULL) : [];
    foreach ($listings as $listing) {
      if ($this->matches($listing, $filters)) {
        $matches[] = $this->withRequestedSize($listing, $filters);
      }
    }
    // Featured first, then cheapest first (budget searches).
    usort($matches, fn($a, $b) => [$b['featured'], $a['price_from'] ?? PHP_INT_MAX] <=> [$a['featured'], $b['price_from'] ?? PHP_INT_MAX]);
    return [
      'results' => array_slice($matches, 0, max(1, min($limit, 20))),
      'total' => count($matches),
      'filters' => $filters,
    ];
  }

  /**
   * One listing's details, or NULL if it is not public or not a listing.
   */
  public function getDetails(int $nid): ?array {
    $listings = $this->loadListings([$nid]);
    if (!$listings) {
      return NULL;
    }
    $listing = reset($listings);
    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    $listing['faq'] = $this->faq($node);
    return $listing;
  }

  /**
   * Listings whose project name is written in a message, e.g. "Nidhivan".
   *
   * @return int[]
   *   Node IDs.
   */
  public function findMentionedProjects(string $message): array {
    $text = ' ' . preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($message)) . ' ';
    $tokens = [];
    // Sold listings are included, so asking about a sold project gives no
    // results (search() leaves it out) instead of every other listing.
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', self::BUNDLE)->condition('status', 1)->execute();
    foreach ($storage->loadMultiple($ids) as $nid => $node) {
      $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($node->label()), -1, PREG_SPLIT_NO_EMPTY);
      $tokens[$nid] = array_values(array_diff($words, self::NAME_STOPWORDS));
    }
    $first_counts = array_count_values(array_map(fn($t) => $t[0] ?? '', $tokens));
    $found = $family = [];
    foreach ($tokens as $nid => $t) {
      if (!$t || mb_strlen($t[0]) < 3) {
        continue;
      }
      // A unique first word is enough ("nidhivan"); a shared one needs the
      // second word too ("krish icon" vs "krish harmony"). The shared word
      // alone ("krish") means all of that developer's projects.
      $shared = ($first_counts[$t[0]] ?? 0) > 1;
      $needle = $shared && isset($t[1]) ? $t[0] . ' ' . $t[1] : $t[0];
      if (str_contains($text, ' ' . $needle . ' ')) {
        $found[] = $nid;
      }
      elseif ($shared && str_contains($text, ' ' . $t[0] . ' ')) {
        $family[] = $nid;
      }
    }
    return $found ?: $family;
  }

  /**
   * Cleans filters: unknown keys are dropped, values are type-checked.
   */
  public function normaliseFilters(array $filters): array {
    $clean = [];
    // A city or type we have no listings for must give no results (not all
    // listings): it is reported in "unmatched" so Richa can say so.
    if (!empty($filters['cities'])) {
      $asked = array_filter(array_map(fn($c) => mb_strtolower(trim((string) $c)), (array) $filters['cities']));
      $cities = array_intersect($asked, ['bhiwadi', 'tapukara', 'dharuhera']);
      if ($cities) {
        $clean['cities'] = array_values(array_unique($cities));
      }
      elseif ($asked) {
        $clean['unmatched']['city'] = mb_substr(implode(', ', $asked), 0, 60);
      }
    }
    if (!empty($filters['property_type'])) {
      if (isset(self::TYPE_TERMS[$filters['property_type']])) {
        $clean['property_type'] = $filters['property_type'];
      }
      else {
        $clean['unmatched']['property_type'] = mb_substr((string) $filters['property_type'], 0, 30);
      }
    }
    foreach (['min_budget', 'max_budget', 'bedrooms'] as $k) {
      if (isset($filters[$k]) && is_numeric($filters[$k]) && $filters[$k] > 0) {
        $clean[$k] = (int) $filters[$k];
      }
    }
    foreach (['plot_size_sq_yd', 'size_sq_ft'] as $k) {
      if (isset($filters[$k]) && is_numeric($filters[$k]) && $filters[$k] > 0 && $filters[$k] < 100000) {
        $clean[$k] = (float) $filters[$k];
      }
    }
    if (!empty($filters['project']) && is_string($filters['project'])) {
      $clean['project'] = mb_substr(trim($filters['project']), 0, 60);
    }
    if (!empty($filters['nids'])) {
      $clean['nids'] = array_values(array_filter(array_map('intval', (array) $filters['nids'])));
    }
    return $clean;
  }

  /**
   * Whether a formatted listing passes the filters.
   */
  protected function matches(array $l, array $f): bool {
    if (!empty($f['cities']) && !in_array($l['city_key'], $f['cities'], TRUE)) {
      return FALSE;
    }
    if (!empty($f['property_type']) && $l['property_type'] !== $f['property_type']) {
      return FALSE;
    }
    if (!empty($f['bedrooms']) && !in_array($f['bedrooms'], $l['bedrooms'], TRUE)) {
      return FALSE;
    }
    if (!empty($f['project']) && !str_contains(mb_strtolower($l['title']), mb_strtolower($f['project']))) {
      return FALSE;
    }
    $want_yd = $f['plot_size_sq_yd'] ?? (isset($f['size_sq_ft']) ? $f['size_sq_ft'] / ListingTextParser::SQFT_PER_SQYD : NULL);
    if ($want_yd !== NULL) {
      $size = $l['size'];
      // Sizes that look like a typing error are not used to filter out.
      if ($size['clear'] && $size['min'] !== NULL && !($want_yd >= $size['min'] * 0.85 && $want_yd <= $size['max'] * 1.15)) {
        return FALSE;
      }
    }
    // Budget: the cheapest unit that fits the request must be affordable.
    if (!empty($f['max_budget'])) {
      $price = $this->priceForSize($l, $want_yd) ?? $l['price_from'];
      if ($price === NULL || $price > $f['max_budget']) {
        return FALSE;
      }
    }
    if (!empty($f['min_budget'])) {
      $top = $l['price_max'] ?? $l['price_from'];
      if ($top !== NULL && $top < $f['min_budget']) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Adds the indicative price for a requested plot size, when it can be
   * calculated from a listed rate per square yard.
   */
  protected function withRequestedSize(array $l, array $f): array {
    $want_yd = $f['plot_size_sq_yd'] ?? (isset($f['size_sq_ft']) ? $f['size_sq_ft'] / ListingTextParser::SQFT_PER_SQYD : NULL);
    if ($want_yd !== NULL && ($price = $this->priceForSize($l, $want_yd)) !== NULL) {
      $l['indicative_price_for_requested_size'] = [
        'size_sq_yd' => $want_yd,
        'price' => $price,
        'price_text' => $this->formatRupees($price),
        'note' => 'Listed rate × size. Indicative only: excludes other charges, subject to availability and confirmation by our team.',
      ];
    }
    return $l;
  }

  /**
   * Rate × size, or NULL when there is no rate.
   */
  protected function priceForSize(array $l, ?float $size_yd): ?int {
    if ($size_yd === NULL || empty($l['rate_per_sq_yd'])) {
      return NULL;
    }
    return (int) round($l['rate_per_sq_yd'] * $size_yd);
  }

  /**
   * Loads and formats public listings (all, or the given node IDs).
   *
   * @return array
   *   Formatted listings keyed by node ID.
   */
  protected function loadListings(?array $nids): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', self::BUNDLE)
      ->condition('status', 1);
    if ($nids !== NULL) {
      if (!$nids) {
        return [];
      }
      $query->condition('nid', $nids, 'IN');
    }
    if ($this->hasField('field_sold_on')) {
      $query->notExists('field_sold_on');
    }
    $ids = $query->execute();
    $missing = array_diff($ids, array_keys($this->listings));
    if ($missing) {
      // One query for all listings, one for their terms (no N+1).
      $nodes = $storage->loadMultiple($missing);
      $tids = [];
      foreach ($nodes as $node) {
        foreach (['field_city', 'field_properties', 'field_flats'] as $field) {
          if ($node->hasField($field) && !$node->get($field)->isEmpty()) {
            $tids[] = $node->get($field)->target_id;
          }
        }
      }
      $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple(array_unique($tids));
      foreach ($nodes as $node) {
        if ($node->access('view')) {
          $this->listings[$node->id()] = $this->format($node);
        }
      }
    }
    return array_intersect_key($this->listings, array_flip($ids));
  }

  /**
   * A listing as structured data.
   */
  protected function format(NodeInterface $node): array {
    $term = fn($field) => ($node->hasField($field) && ($t = $node->get($field)->entity) && $t->access('view label')) ? $t->label() : NULL;
    $value = fn($field) => $node->hasField($field) ? trim(strip_tags((string) $node->get($field)->value)) : '';

    $type_label = $term('field_properties');
    $type = 'other';
    foreach (self::TYPE_TERMS as $key => $labels) {
      if ($type_label && in_array(mb_strtolower($type_label), $labels, TRUE)) {
        $type = $key;
      }
    }
    $city = $term('field_city');
    $size = $this->text->parseSize($value('field_sqft'), $type === 'plot');
    $price = $this->text->parsePrice($value('field_money'));
    $price_from = $node->hasField('field_price_from') && !$node->get('field_price_from')->isEmpty() ? (int) $node->get('field_price_from')->value : NULL;
    $rate = $price['rate_per_sq_yd'];
    $price_max = $price['max'];
    if ($rate && $size['clear'] && $size['max']) {
      $price_max = (int) round($rate * $size['max']);
    }

    // Bedrooms from the Beds field, the BHK term and the title ("1, 2 & 3 BHK").
    $bedrooms = [];
    if (is_numeric($value('field_beds'))) {
      $bedrooms[] = (int) $value('field_beds');
    }
    if (($flats = $term('field_flats')) && preg_match('/(\d)/', $flats, $m)) {
      $bedrooms[] = (int) $m[1];
    }
    if (preg_match('/((?:\d\s*(?:,|&|and|-)\s*)*\d)\s*bhk/i', $node->label(), $m)) {
      preg_match_all('/\d/', $m[1], $d);
      $bedrooms = array_merge($bedrooms, array_map('intval', $d[0]));
    }
    $bedrooms = $type === 'apartment' || $type === 'villa' ? array_values(array_unique($bedrooms)) : [];
    sort($bedrooms);

    $image = NULL;
    if ($node->hasField('field_image') && ($file = $node->get('field_image')->entity)) {
      $style = $this->entityTypeManager->getStorage('image_style')->load('property_card');
      $image = [
        'url' => $style ? $style->buildUrl($file->getFileUri()) : $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri()),
        'alt' => (string) $node->get('field_image')->alt,
      ];
    }

    $confirmed = $value('field_confirmed');
    $summary = $node->hasField('field_description') && !$node->get('field_description')->isEmpty()
      ? $node->get('field_description')->summary ?: $node->get('field_description')->value
      : ($node->hasField('body') ? $node->get('body')->value : '');
    $summary = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br', '</li>'], [' </p>', ' <br', '. </li>'], (string) $summary)), ENT_QUOTES)));

    return [
      'nid' => (int) $node->id(),
      'title' => $node->label(),
      'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
      'property_type' => $type,
      'property_type_label' => $type_label,
      'city' => $city,
      'city_key' => $city ? mb_strtolower($city) : NULL,
      'state' => match ($city ? mb_strtolower($city) : '') {
        'bhiwadi', 'tapukara' => 'Rajasthan',
        'dharuhera' => 'Haryana',
        default => NULL,
      },
      'locality' => $value('field_locality') ?: NULL,
      'price_text' => $price['text'] ?: NULL,
      'price_from' => $price_from,
      'price_from_text' => $price_from ? $this->formatRupees($price_from) : NULL,
      'price_max' => $price_max,
      'rate_per_sq_yd' => $rate,
      'size' => $size,
      'bedrooms' => $bedrooms,
      'possession' => $value('field_possession') ?: NULL,
      'rera_number' => $value('field_rera_number') ?: NULL,
      'availability' => 'Listed for sale',
      'details_confirmed_on' => $confirmed ?: NULL,
      'featured' => $node->isSticky(),
      'summary' => mb_substr($summary, 0, 500),
      'image' => $image,
      // There is no amenities field; amenities appear only in the listing text.
      'amenities' => [],
    ];
  }

  /**
   * The listing's FAQ (paragraphs "faq": field_title, field_description).
   */
  protected function faq(NodeInterface $node): array {
    $faq = [];
    if (!$node->hasField('field_contact_us')) {
      return $faq;
    }
    foreach ($node->get('field_contact_us')->referencedEntities() as $p) {
      $q = $p->hasField('field_title') ? trim(strip_tags((string) $p->get('field_title')->value)) : '';
      $a = $p->hasField('field_description') ? trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $p->get('field_description')->value), ENT_QUOTES))) : '';
      if ($q !== '' && $a !== '') {
        $faq[] = ['question' => $q, 'answer' => mb_substr($a, 0, 800)];
      }
    }
    return $faq;
  }

  /**
   * "₹16 lakh", "₹1.2 crore", "₹8 lakh".
   */
  public function formatRupees(int $rupees): string {
    if ($rupees >= 10000000) {
      return '₹' . rtrim(rtrim(number_format($rupees / 10000000, 2), '0'), '.') . ' crore';
    }
    if ($rupees >= 100000) {
      return '₹' . rtrim(rtrim(number_format($rupees / 100000, 2), '0'), '.') . ' lakh';
    }
    return '₹' . number_format($rupees);
  }

  /**
   * Whether the listing type has a field (safe before config import).
   */
  protected function hasField(string $field): bool {
    return isset($this->entityFieldManager->getFieldDefinitions('node', self::BUNDLE)[$field]);
  }

}
