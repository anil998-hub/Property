<?php

/**
 * @file
 * Growth roadmap, week 4: make the ad landing pages ready for paid traffic.
 * Run after `drush config:import` (which adds the landing fields to basic
 * pages). Safe to re-run.
 *
 * - Turns on the enquiry panel and sets the listings shown on the four
 *   landing pages (listings looked up by URL, so node IDs may differ).
 * - Replaces leftover theme demo text ("California real estate team",
 *   "Meet The Team") on /2-bhk-flat-bhiwadi and /villas-in-bhiwadi.
 * - Turns the run-on "key reasons" sentence on /plots-in-tapukara into a list.
 * Pages edited by hand later are left alone (each text change checks for the
 * exact old text first).
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week4-landing-pages.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week4-landing-pages.php
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 4 landing pages ==');

$aliases = \Drupal::service('path_alias.manager');
$load = static function (string $alias) use ($aliases): ?Node {
  $path = $aliases->getPathByAlias($alias);
  return preg_match('#^/node/(\d+)$#', $path, $m) ? Node::load($m[1]) : NULL;
};

$pages = [
  '/plots-in-tapukara' => [
    '/navjeevan-residency-plots-tapukara-bhiwadi',
    '/nidhivan-plots-residency-tapukara-rajasthan',
    '/ekta-enclave-tapukara-bhiwadi-residential-plots',
    '/krish-seasons-residential-plots-bhiwadi',
  ],
  '/flats-in-tapukara' => [
    '/trehan-heights-sector-94-bhiwadi',
    '/properties/2-bhk-flat-krish-harmony-bhiwadi',
  ],
  '/2-bhk-flat-bhiwadi' => [
    '/trehan-heights-sector-94-bhiwadi',
    '/properties/2-bhk-flat-krish-harmony-bhiwadi',
    '/essentia-phase-ii-bhiwadi-2-bhk-apartments',
    '/hfl-presidency-estate-price-list-luxury-apartments-bhiwadi',
  ],
  '/villas-in-bhiwadi' => [
    '/luxury-independent-duplex-villas-bhiwadi-tapukara',
  ],
];

$new_bodies = [
  '/2-bhk-flat-bhiwadi' => [
    'title' => '2 BHK Flats for Sale in Bhiwadi',
    'body' => <<<HTML
<div class="hg-prose">
<h2>2 BHK Flats for Sale in Bhiwadi</h2>
<p>Looking for a 2 BHK flat in Bhiwadi? Heaven Gold Real Estate lists verified 2 BHK apartments in ready-to-move and under-construction projects across Bhiwadi and Tapukara, from affordable options for first-time buyers to larger apartments in gated societies.</p>
<p>The 2 BHK flats we can show you right now are listed below. Call or WhatsApp us for the latest price list, floor plans and a site visit.</p>
<h3>What to check before you buy</h3>
<ul>
<li><strong>RERA registration:</strong> check the project's Rajasthan RERA number and its approved possession date.</li>
<li><strong>Total cost:</strong> ask for the price including registry and stamp duty, parking, club and maintenance charges.</li>
<li><strong>Size:</strong> compare carpet area, not only super area, between projects.</li>
<li><strong>Location:</strong> check the distance to your workplace, schools and the main roads at peak hours.</li>
</ul>
<h3>How we help</h3>
<p>We shortlist flats that match your budget, take you on site visits and guide you through the documents and registration until the flat is yours.</p>
</div>
HTML,
  ],
  '/villas-in-bhiwadi' => [
    'title' => 'Villas for Sale in Bhiwadi',
    'body' => <<<HTML
<div class="hg-prose">
<h2>Villas and Independent Houses in Bhiwadi</h2>
<p>Want a villa with your own entrance, more space and no shared walls? Heaven Gold Real Estate helps families find independent villas and duplex houses in Bhiwadi and Tapukara.</p>
<p>The villas we can show you right now are listed below. Call or WhatsApp us for the price, floor plans and a site visit.</p>
<h3>What to check before you buy</h3>
<ul>
<li><strong>Plot and built-up area:</strong> ask for both, and for the floor plan of each level.</li>
<li><strong>Approvals:</strong> check the layout approval and, for projects, the Rajasthan RERA registration.</li>
<li><strong>Total cost:</strong> ask for the price including registry and stamp duty and any society or maintenance charges.</li>
<li><strong>Location:</strong> check road access, water and power supply, and the distance to schools and your workplace.</li>
</ul>
<h3>How we help</h3>
<p>We shortlist villas that match your budget, take you on site visits and guide you through the documents and registration.</p>
</div>
HTML,
  ],
];
$template_marker = 'California real estate team';

$plots_old = 'Some of the key reasons to invest include: Growing residential communities Industrial development nearby Good road connectivity Increasing property demand Long-term appreciation potential Suitable for self-use and investment</p>';
$plots_new = 'Some of the key reasons to invest include:</p><ul class="hg-list"><li>Growing residential communities</li><li>Industrial development nearby</li><li>Good road connectivity</li><li>Increasing property demand</li><li>Long-term appreciation potential</li><li>Suitable for self-use and investment</li></ul>';

foreach ($pages as $alias => $listing_aliases) {
  $page = $load($alias);
  if (!$page || !$page->hasField('field_landing_enquiry')) {
    $say("  $alias: page not found or landing fields missing (run config:import first): skipped");
    continue;
  }
  $changes = [];

  $ids = [];
  foreach ($listing_aliases as $la) {
    $listing = $load($la);
    if ($listing && $listing->bundle() === 'luxury_listings') {
      $ids[] = (int) $listing->id();
    }
    else {
      $say("  $alias: listing $la not found: left out");
    }
  }
  if (!$page->get('field_landing_enquiry')->value) {
    $changes[] = 'enquiry panel on';
    $page->set('field_landing_enquiry', TRUE);
  }
  if ($page->get('field_landing_listings')->isEmpty() && $ids) {
    $changes[] = count($ids) . ' listings';
    $page->set('field_landing_listings', array_map(static fn($id) => ['target_id' => $id], $ids));
  }

  $body = (string) $page->get('body')->value;
  if (isset($new_bodies[$alias]) && str_contains($body, $template_marker)) {
    $changes[] = 'replace demo text, title "' . $new_bodies[$alias]['title'] . '"';
    $page->set('body', ['value' => $new_bodies[$alias]['body'], 'format' => 'full_html']);
    $page->setTitle($new_bodies[$alias]['title']);
  }
  elseif ($alias === '/plots-in-tapukara' && str_contains($body, $plots_old)) {
    $changes[] = 'key reasons as a list';
    $page->get('body')->value = str_replace($plots_old, $plots_new, $body);
  }

  if (!$changes) {
    $say("  $alias: already up to date");
    continue;
  }
  $say("  $alias: " . implode('; ', $changes));
  if (!$dry_run) {
    $page->setNewRevision(TRUE);
    $page->setRevisionLogMessage('Landing page for ads (scripts/week4-landing-pages.php).');
    $page->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
    $page->save();
  }
}

$say('== Done ==');
