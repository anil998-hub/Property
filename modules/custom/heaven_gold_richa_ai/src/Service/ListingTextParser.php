<?php

namespace Drupal\heaven_gold_richa_ai\Service;

/**
 * Reads the free-text size and price fields of a listing.
 *
 * Listings store size (field_sqft) and price (field_money) as text typed by
 * editors, e.g. "50,100,150 sq Yard", "830 Sq. Ft. & 1,000 Sq. Ft. Super
 * Area", "16K / Sq Yard", "69-72 Lakh", "1.20 Cr.". This class turns them
 * into numbers Richa can filter and calculate with, and says when a value is
 * unclear rather than guessing. Pure PHP, no Drupal services (unit tested).
 */
class ListingTextParser {

  /**
   * Square feet in one square yard (gaj).
   */
  const SQFT_PER_SQYD = 9;

  /**
   * Parses a size text.
   *
   * @param string $text
   *   The field_sqft value.
   * @param bool $is_plot
   *   Whether the listing is a plot: plot sizes without a unit are square
   *   yards (gaj), other listings' are square feet.
   *
   * @return array
   *   - unit: 'sq_yd' or 'sq_ft' (the unit written, or the default above).
   *   - values: the sizes in that unit, ascending.
   *   - sq_yd: the same sizes in square yards (rounded to 1 decimal).
   *   - min, max: smallest and largest size in square yards, or NULL.
   *   - clear: FALSE when the sizes look like a typing error (largest more
   *     than 5 times the smallest), so they must not be used for filtering.
   *   - text: the original text.
   */
  public function parseSize(string $text, bool $is_plot): array {
    $raw = trim(strip_tags($text));
    $lower = mb_strtolower($raw);
    if (preg_match('/\b(sq\.?\s*y(ar)?ds?|square\s*y(ar)?ds?|s\s*yards?|yards?|gaj|gaz)\b/u', $lower)) {
      $unit = 'sq_yd';
    }
    elseif (preg_match('/\b(sq\.?\s*f(ee)?t|square\s*f(ee)?t|sqft|ft)\b/u', $lower)) {
      $unit = 'sq_ft';
    }
    else {
      $unit = $is_plot ? 'sq_yd' : 'sq_ft';
    }
    // "1,000" is one thousand in square feet. Plot sizes in square yards are
    // lists ("50,100,150"), never thousands.
    $numbers_text = $unit === 'sq_ft' ? preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $lower) : $lower;
    preg_match_all('/\d+(?:\.\d+)?/', $numbers_text, $m);
    $values = array_values(array_filter(array_map('floatval', $m[0]), fn($v) => $v > 0));
    sort($values);
    $sq_yd = array_map(fn($v) => $unit === 'sq_ft' ? (int) round($v / self::SQFT_PER_SQYD) : (fmod($v, 1.0) == 0.0 ? (int) $v : round($v, 1)), $values);
    $values = array_map(fn($v) => fmod($v, 1.0) == 0.0 ? (int) $v : $v, $values);
    $min = $sq_yd ? min($sq_yd) : NULL;
    $max = $sq_yd ? max($sq_yd) : NULL;
    return [
      'unit' => $unit,
      'values' => $values,
      'sq_yd' => $sq_yd,
      'min' => $min,
      'max' => $max,
      'clear' => $values && $min > 0 && $max / $min <= 5,
      'text' => $raw,
    ];
  }

  /**
   * Parses a price text.
   *
   * @return array
   *   - rate_per_sq_yd: price per square yard in rupees ("16K / Sq Yard"),
   *     or NULL.
   *   - min, max: total price range in rupees ("69-72 Lakh", "1.20 Cr."),
   *     or NULL.
   *   - text: the original text.
   */
  public function parsePrice(string $text): array {
    $raw = trim(strip_tags($text));
    $lower = mb_strtolower($raw);
    $out = ['rate_per_sq_yd' => NULL, 'min' => NULL, 'max' => NULL, 'text' => $raw];
    // A rate: "16K / Sq Yard", "22k/square yard", "67k/s yard", "₹16,000 per sq yd".
    if (preg_match('/([\d.,]+)\s*(k)?\s*(?:\/|per)\s*(?:sq\.?\s*|square\s*|s\s*)?(?:y(ar)?ds?|gaj|gaz)/u', $lower, $m)) {
      $n = (float) str_replace(',', '', $m[1]);
      $out['rate_per_sq_yd'] = (int) round(!empty($m[2]) ? $n * 1000 : $n);
      return $out;
    }
    // A total: "65 Lakh", "69-72 Lakh", "31.31 Lacs", "1.20 Cr.".
    if (preg_match('/([\d.]+)\s*(?:-|to|–)?\s*([\d.]+)?\s*(lakh|lakhs|lac|lacs|lpa|l\b|cr|crore|crores)/u', $lower, $m)) {
      $mult = str_starts_with($m[3], 'cr') ? 10000000 : 100000;
      $out['min'] = (int) round((float) $m[1] * $mult);
      $out['max'] = (int) round((float) ($m[2] !== '' && isset($m[2]) ? $m[2] : $m[1]) * $mult);
    }
    return $out;
  }

}
