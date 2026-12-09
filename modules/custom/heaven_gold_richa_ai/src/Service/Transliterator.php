<?php

namespace Drupal\heaven_gold_richa_ai\Service;

/**
 * Writes Hindi (Devanagari) in Latin letters, the way Hinglish is typed.
 *
 * "निधिवन में कौन सी सुविधाएं हैं?" → "nidhivan men kaun si suvidhaen hain?"
 *
 * Why: the site's text is English. Measured with text-embedding-3-small
 * (December 2026), a question in Devanagari matched the right passage with
 * a similarity of only 0.17 (no better than unrelated passages), while the
 * same question in Hinglish scored 0.60. Romanising first also lets project
 * names match by keyword ("निधिवन" → "nidhivan"). Free, no AI call.
 * Pure PHP, no Drupal services (unit tested).
 */
class Transliterator {

  const CONSONANTS = [
    'क' => 'k', 'ख' => 'kh', 'ग' => 'g', 'घ' => 'gh', 'ङ' => 'n',
    'च' => 'ch', 'छ' => 'chh', 'ज' => 'j', 'झ' => 'jh', 'ञ' => 'n',
    'ट' => 't', 'ठ' => 'th', 'ड' => 'd', 'ढ' => 'dh', 'ण' => 'n',
    'त' => 't', 'थ' => 'th', 'द' => 'd', 'ध' => 'dh', 'न' => 'n',
    'प' => 'p', 'फ' => 'ph', 'ब' => 'b', 'भ' => 'bh', 'म' => 'm',
    'य' => 'y', 'र' => 'r', 'ल' => 'l', 'व' => 'v', 'श' => 'sh',
    'ष' => 'sh', 'स' => 's', 'ह' => 'h', 'ळ' => 'l',
    'क़' => 'q', 'ख़' => 'kh', 'ग़' => 'gh', 'ज़' => 'z', 'ड़' => 'r', 'ढ़' => 'rh', 'फ़' => 'f',
  ];

  const VOWELS = [
    'अ' => 'a', 'आ' => 'aa', 'इ' => 'i', 'ई' => 'ee', 'उ' => 'u', 'ऊ' => 'oo',
    'ऋ' => 'ri', 'ए' => 'e', 'ऐ' => 'ai', 'ओ' => 'o', 'औ' => 'au', 'ऑ' => 'o',
  ];

  const MATRAS = [
    'ा' => 'aa', 'ि' => 'i', 'ी' => 'ee', 'ु' => 'u', 'ू' => 'oo', 'ृ' => 'ri',
    'े' => 'e', 'ै' => 'ai', 'ो' => 'o', 'ौ' => 'au', 'ॉ' => 'o',
  ];

  const DIGITS = ['०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9'];

  /**
   * Whether a text contains Devanagari.
   */
  public static function hasDevanagari(string $text): bool {
    return (bool) preg_match('/\p{Devanagari}/u', $text);
  }

  /**
   * Romanises the Devanagari in a text; other characters are kept.
   */
  public function toLatin(string $text): string {
    // Compose nukta forms ("ड" + "़" → "ड़").
    $text = preg_replace_callback('/([कखगजडढफ])\x{093C}/u', fn($m) => $m[1] . '़', $text);
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    $n = count($chars);
    for ($i = 0; $i < $n; $i++) {
      $c = $chars[$i];
      $next = $chars[$i + 1] ?? '';
      // Two-character consonants with nukta.
      if ($next === '़' && isset(self::CONSONANTS[$c . '़'])) {
        $c .= '़';
        $i++;
        $next = $chars[$i + 1] ?? '';
      }
      if (isset(self::CONSONANTS[$c])) {
        $out .= self::CONSONANTS[$c];
        if (isset(self::MATRAS[$next])) {
          $out .= self::MATRAS[$next];
          $i++;
        }
        elseif ($next === '्') {
          // Virama: no vowel.
          $i++;
        }
        elseif (!$this->endsWord($chars[$i + 1] ?? '')) {
          // Inherent "a", dropped at the end of a word (Hindi: "निधिवन" →
          // "nidhivan", not "nidhivana").
          $out .= 'a';
        }
        continue;
      }
      if (isset(self::VOWELS[$c])) {
        $out .= self::VOWELS[$c];
        continue;
      }
      if (isset(self::MATRAS[$c])) {
        $out .= self::MATRAS[$c];
        continue;
      }
      if ($c === 'ं' || $c === 'ँ') {
        $out .= 'n';
        continue;
      }
      if ($c === 'ः') {
        $out .= 'h';
        continue;
      }
      if ($c === '।') {
        $out .= '.';
        continue;
      }
      if (isset(self::DIGITS[$c])) {
        $out .= self::DIGITS[$c];
        continue;
      }
      if ($c === '्' || $c === '़') {
        continue;
      }
      $out .= $c;
    }
    // Spell it the way Hinglish is typed: "tapookaraa" → "tapukara",
    // "kyaa" → "kya", "see" → "si", "suvidhaaen" → "suvidhaen", "men" → "mein".
    return preg_replace(
      ['/aae(n?)\b/u', '/oo/u', '/aa\b/u', '/ee\b/u', '/\bmen\b/u'],
      ['ae$1', 'u', 'a', 'i', 'mein'],
      $out
    );
  }

  /**
   * Whether the next character ends the current word.
   */
  protected function endsWord(string $next): bool {
    return $next === '' || !preg_match('/\p{Devanagari}/u', $next) || $next === '।';
  }

}
