<?php

namespace Drupal\hg_leads;

use Drupal\node\NodeInterface;

/**
 * Finds missing and contradicting details of a listing (Listings page).
 *
 * These are hints for a person to check, never corrections.
 */
class ListingChecks {

  const REQUIRED = [
    'field_possession' => 'possession',
    'field_locality' => 'locality',
    'field_price_per_unit' => 'price per unit',
    'field_rera_number' => 'RERA no.',
  ];

  /**
   * Plain value of a listing field.
   */
  public static function value(NodeInterface $node, string $field): string {
    return $node->hasField($field) && !$node->get($field)->isEmpty()
      ? trim(html_entity_decode(strip_tags((string) $node->get($field)->value))) : '';
  }

  /**
   * Labels of the empty fields.
   */
  public static function missing(NodeInterface $node): array {
    return array_values(array_filter(self::REQUIRED, static fn($label, $field) => self::value($node, $field) === '', ARRAY_FILTER_USE_BOTH));
  }

  /**
   * Total price range in rupees from the price text, NULL if not a total.
   */
  public static function totalRange(string $price): ?array {
    if (!preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', $price), $m)) {
      return NULL;
    }
    $factor = preg_match('/\bcr/i', preg_replace('/\d/', ' ', $price)) ? 10000000
      : (preg_match('/(lakh|lac|\bl\b)/i', preg_replace('/\d/', ' ', $price)) ? 100000 : 0);
    // Prices per square yard are not totals.
    if (!$factor || preg_match('#/\s*s|per\s+s#i', $price)) {
      return NULL;
    }
    $numbers = array_map(static fn($n) => (float) $n * $factor, $m[0]);
    return [min($numbers), max($numbers)];
  }

  /**
   * Amounts of at least ₹5 lakh written in a text, in rupees.
   */
  public static function amounts(string $text): array {
    $found = [];
    preg_match_all('/(?:₹|\bRs\.?)\s*(\d[\d,]*(?:\.\d+)?)\s*(lakhs?|lacs?|crores?|cr\b)?/iu', $text, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
      $unit = strtolower($x[2] ?? '');
      $value = (float) str_replace(',', '', $x[1]) * ($unit === '' ? 1 : ($unit[0] === 'c' ? 10000000 : 100000));
      if ($value >= 500000) {
        $found[(string) round($value)] = $value;
      }
    }
    return array_values($found);
  }

  /**
   * Amount for people: "₹57.37 lakh".
   */
  public static function rupees(float $value): string {
    [$n, $unit] = $value >= 10000000 ? [$value / 10000000, 'crore'] : [$value / 100000, 'lakh'];
    return '₹' . rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') . ' ' . $unit;
  }

  /**
   * Things that look wrong, as plain sentences.
   */
  public static function warnings(NodeInterface $node): array {
    $warnings = [];
    $price = self::value($node, 'field_money');
    $from = (float) self::value($node, 'field_price_from');
    $range = self::totalRange($price);
    if ($price === '') {
      $warnings[] = 'No price.';
    }
    if (preg_match('/\blpa\b/i', $price)) {
      $warnings[] = 'Price says LPA (lakhs per annum).';
    }
    if (!$from) {
      $warnings[] = 'No starting price: hidden when a budget is chosen in search.';
    }
    elseif ($range && abs($range[0] - $from) > 1) {
      $warnings[] = 'Starting price is ' . self::rupees($from) . ' but the price says ' . self::rupees($range[0]) . '.';
    }

    // Other amounts in the texts and SEO tags.
    $texts = ['text' => '', 'SEO text' => ''];
    foreach (['body', 'field_description', 'field_property_details'] as $field) {
      // Tags become spaces so that table cells do not run together.
      $raw = $node->hasField($field) ? (string) $node->get($field)->value : '';
      $texts['text'] .= ' ' . html_entity_decode(strip_tags(str_replace('<', ' <', $raw)));
    }
    if ($node->hasField('field_metatag')) {
      $tags = json_decode((string) $node->get('field_metatag')->value, TRUE);
      if (is_array($tags)) {
        // Hand-typed structured data is not printed (hg_leads_metatags_alter()).
        $tags = array_filter($tags, static fn($name) => !str_starts_with((string) $name, 'schema_'), ARRAY_FILTER_USE_KEY);
        array_walk_recursive($tags, static function ($v) use (&$texts) {
          $texts['SEO text'] .= ' ' . $v;
        });
      }
    }
    foreach ($texts as $where => $text) {
      $odd = array_filter(self::amounts($text), static fn($a) => $range
        ? ($a < $range[0] - 1 || $a > $range[1] + 1)
        : ($from && $a < $from - 1));
      if ($odd) {
        sort($odd);
        $warnings[] = ucfirst($where) . ' mentions ' . implode(', ', array_map([self::class, 'rupees'], array_slice($odd, 0, 3))) . '.';
      }
    }

    // A flat or villa of more than 10,000 sq ft is almost surely a typo.
    $type = $node->hasField('field_properties') && $node->get('field_properties')->entity ? $node->get('field_properties')->entity->label() : '';
    $size = self::value($node, 'field_sqft');
    preg_match_all('/\d+/', str_replace(',', '', $size), $m);
    if ($type !== 'Plots' && $m[0] && max(array_map('intval', $m[0])) > 10000) {
      $warnings[] = "Size \"$size\" looks like a typo.";
    }
    return $warnings;
  }

}
