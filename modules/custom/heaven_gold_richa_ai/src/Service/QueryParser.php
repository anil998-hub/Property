<?php

namespace Drupal\heaven_gold_richa_ai\Service;

/**
 * Reads search filters and the language from a visitor's message.
 *
 * Example: "Mujhe Tapukara mein 100 gaj ka plot chahiye, budget 20 lakh hai"
 * gives city tapukara, type plot, size 100 sq yd, max budget 2000000,
 * language hinglish.
 *
 * This is the deterministic reader: the search API and tests use it, and the
 * AI chat (phase 3) can fall back to it. It only recognises what is written;
 * anything it does not understand is left out, never guessed. Pure PHP, no
 * Drupal services (unit tested).
 */
class QueryParser {

  /**
   * City machine names and the ways visitors write them.
   */
  const CITIES = [
    'bhiwadi' => ['bhiwadi', 'bhiwari', 'भिवाड़ी', 'भिवाडी'],
    'tapukara' => ['tapukara', 'tapukada', 'tapukra', 'तपूकड़ा', 'तापूकड़ा', 'तपुकड़ा', 'टपूकड़ा'],
    'dharuhera' => ['dharuhera', 'dharuheda', 'धारूहेड़ा', 'धारुहेड़ा'],
  ];

  /**
   * States and their cities (where the listings are).
   */
  const STATES = [
    'rajasthan' => ['bhiwadi', 'tapukara'],
    'haryana' => ['dharuhera'],
  ];

  /**
   * Property types and the words for them (English, Hindi, Hinglish).
   */
  const TYPES = [
    'plot' => ['plot', 'plots', 'gaj', 'gaz', 'zameen', 'jameen', 'land', 'प्लॉट', 'प्लाट', 'जमीन', 'ज़मीन'],
    'apartment' => ['flat', 'flats', 'apartment', 'apartments', 'bhk', 'फ्लैट'],
    'villa' => ['villa', 'villas', 'kothi', 'duplex', 'independent house', 'house', 'makaan', 'makan', 'विला', 'कोठी', 'मकान'],
    'commercial' => ['shop', 'office', 'commercial', 'दुकान'],
  ];

  /**
   * Romanised Hindi words that mark a message as Hinglish.
   */
  const HINGLISH = ['mujhe', 'chahiye', 'chahie', 'kitne', 'kitna', 'kitni', 'mein', 'hai', 'hain', 'ka', 'ki', 'ke', 'kya', 'ji', 'batao', 'bataiye', 'dikhao', 'dikhaiye', 'acha', 'accha', 'nahi', 'nahin', 'haan', 'aap', 'hum', 'mera', 'meri', 'padega', 'milega', 'wala', 'wali', 'tak', 'se', 'bhi', 'kab', 'kahan', 'kaise', 'lena', 'karna'];

  /**
   * Parses a message.
   *
   * @return array
   *   Filters that were found (keys left out when not mentioned):
   *   cities (list), property_type, plot_size_sq_yd, size_sq_ft, bedrooms,
   *   min_budget, max_budget; and language: 'hi', 'hinglish' or 'en'.
   */
  public function parse(string $message): array {
    $text = mb_strtolower(trim($message));
    $out = [];

    $cities = [];
    foreach (self::CITIES as $city => $words) {
      foreach ($words as $w) {
        if (str_contains($text, $w)) {
          $cities[] = $city;
          break;
        }
      }
    }
    foreach (self::STATES as $state => $state_cities) {
      if (!$cities && preg_match('/\b' . $state . '\b/u', $text)) {
        $cities = $state_cities;
      }
    }
    if ($cities) {
      $out['cities'] = array_values(array_unique($cities));
    }

    foreach (self::TYPES as $type => $words) {
      foreach ($words as $w) {
        if (preg_match('/(^|[^\p{L}])' . preg_quote($w, '/') . '($|[^\p{L}])/u', $text)) {
          $out['property_type'] = $type;
          break 2;
        }
      }
    }

    // Bedrooms: "2 BHK", "2bhk", "3 bedroom".
    if (preg_match('/(\d)\s*(?:bhk|b\.h\.k|bed ?rooms?|bedrooms?)/u', $text, $m)) {
      $out['bedrooms'] = (int) $m[1];
      $out['property_type'] ??= 'apartment';
    }

    // Size: "100 gaj", "100 sq yd", "100 square yards", "900 sq ft".
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:gaj|gaz|sq\.?\s*y(?:ar)?ds?|square\s*y(?:ar)?ds?|yards?|गज)/u', $text, $m)) {
      $out['plot_size_sq_yd'] = (float) $m[1];
      $out['property_type'] ??= 'plot';
    }
    elseif (preg_match('/(\d[\d,]*)\s*(?:sq\.?\s*f(?:ee)?t|sqft|square\s*f(?:ee)?t)/u', $text, $m)) {
      $out['size_sq_ft'] = (float) str_replace(',', '', $m[1]);
    }

    // Budget: amounts in lakh or crore. "under / upto / tak / se kam" is a
    // maximum, "above / se zyada" a minimum, "20-30 lakh" a range, and a single
    // amount after "budget" is a maximum.
    $amount = '(\d+(?:\.\d+)?)\s*(lakh|lakhs|lac|lacs|l|cr|crore|crores|लाख|करोड़)\b';
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:-|to|से)\s*' . $amount . '/u', $text, $m)) {
      $mult = $this->multiplier($m[3]);
      $out['min_budget'] = (int) round((float) $m[1] * $mult);
      $out['max_budget'] = (int) round((float) $m[2] * $mult);
    }
    elseif (preg_match_all('/' . $amount . '/u', $text, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
      foreach ($mm as $m) {
        $value = (int) round((float) $m[1][0] * $this->multiplier($m[2][0]));
        $before = mb_substr(substr($text, 0, $m[0][1]), -25);
        $after = mb_substr(substr($text, $m[0][1] + strlen($m[0][0])), 0, 20);
        if (preg_match('/(above|over|more than|min|minimum|starting)\s*$/u', $before) || preg_match('/^\s*(se )?(zyada|jyada|upar|above|plus|\+)/u', $after)) {
          $out['min_budget'] = $value;
        }
        else {
          $out['max_budget'] = $value;
        }
      }
    }

    $out['language'] = $this->detectLanguage($message);
    return $out;
  }

  /**
   * Detects the language: Hindi (Devanagari), Hinglish or English.
   */
  public function detectLanguage(string $message): string {
    if (preg_match('/\p{Devanagari}/u', $message)) {
      return 'hi';
    }
    $words = preg_split('/[^\p{L}]+/u', mb_strtolower($message), -1, PREG_SPLIT_NO_EMPTY);
    $hits = count(array_intersect($words, self::HINGLISH));
    return $hits >= 2 || ($hits === 1 && count($words) <= 3) ? 'hinglish' : 'en';
  }

  /**
   * Rupees in one lakh or one crore.
   */
  protected function multiplier(string $unit): int {
    return (str_starts_with($unit, 'c') || $unit === 'करोड़') ? 10000000 : 100000;
  }

}
