<?php

/**
 * @file
 * Growth roadmap, week 10: fill "Starting price (₹)" (field_price_from) on
 * listings, which the Budget filter in property search uses. Run after
 * `drush config:import` (which adds the field). Safe to re-run: listings
 * that already have a starting price are left alone.
 *
 * Worked out from the free-text price (field_money):
 * - "26 Lacs", "40 Lpa", "69-72 LAC", "1.20 Cr." -> the lowest total price;
 * - plots priced per square yard ("22k/square yard") -> rate x the smallest
 *   plot size in field_sqft (sizes in sq ft are divided by 9).
 * Prices it cannot read are listed so they can be entered by hand
 * (Content > edit listing > Starting price).
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week10-search-prices.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week10-search-prices.php
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 10 listing starting prices ==');

$lakh = static function (int $rupees): string {
  return $rupees >= 10000000
    ? rtrim(rtrim(number_format($rupees / 10000000, 2), '0'), '.') . ' crore'
    : rtrim(rtrim(number_format($rupees / 100000, 2), '0'), '.') . ' lakh';
};

$parse = static function (string $price, string $size): array {
  $numbers = static function (string $s): array {
    preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', ' ', $s), $m);
    return array_map('floatval', $m[0]);
  };
  $p = $numbers($price);
  if (!$p) {
    return [NULL, 'no number in price'];
  }
  // Per square yard ("22k/square yard", "16K / Sq Yard", "67k/s yard").
  if (preg_match('#k\s*/\s*s#i', $price)) {
    $sizes = array_filter($numbers($size), static fn($n) => $n > 0);
    if (!$sizes) {
      return [NULL, 'per sq yard price but no plot size'];
    }
    $smallest = min($sizes);
    $note = round($smallest) . ' sq yd';
    if (preg_match('/f(ee)?t/i', $size)) {
      $note = round($smallest) . ' sq ft = ' . round($smallest / 9) . ' sq yd';
      $smallest /= 9;
    }
    return [(int) round($p[0] * 1000 * $smallest), sprintf('%sk/sq yd x %s', $p[0], $note)];
  }
  if (preg_match('/\bcr/i', $price)) {
    return [(int) round(min($p) * 10000000), 'crore'];
  }
  if (preg_match('/(l\b|lac|lakh|lpa)/i', $price)) {
    return [(int) round(min($p) * 100000), 'lakh'];
  }
  return [NULL, 'unknown price format'];
};

$nids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'luxury_listings')->sort('nid')->execute();
foreach (Node::loadMultiple($nids) as $node) {
  if (!$node->hasField('field_price_from')) {
    $say('  field_price_from missing: run config:import first');
    break;
  }
  $title = mb_strimwidth(trim(strip_tags($node->label())), 0, 50, '…');
  if (!$node->get('field_price_from')->isEmpty()) {
    $say(sprintf('  %d %s: already set (₹%s)', $node->id(), $title, $lakh((int) $node->get('field_price_from')->value)));
    continue;
  }
  $price = trim(strip_tags((string) $node->get('field_money')->value));
  $size = trim(strip_tags((string) $node->get('field_sqft')->value));
  [$value, $how] = $parse($price, $size);
  if ($value === NULL) {
    $say(sprintf('  %d %s: "%s": %s, enter by hand', $node->id(), $title, $price, $how));
    continue;
  }
  $say(sprintf('  %d %s: "%s" -> ₹%s (%s)', $node->id(), $title, $price, $lakh($value), $how));
  if (!$dry_run) {
    $node->set('field_price_from', $value);
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Starting price for search (scripts/week10-search-prices.php).');
    $node->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
    $node->save();
  }
}
$say('== Done ==');
