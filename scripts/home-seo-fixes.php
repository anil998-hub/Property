<?php

/**
 * @file
 * Home page: content Google can index (Search Console, December 2026: the
 * home page was "Crawled - currently not indexed").
 *
 * - Main heading (banner title): "Search Buy & Sell" -> what the site is.
 * - "Home intro" text block (editable in Block layout > Custom block
 *   library): who we are, where, what we help with, links to the city,
 *   type and guide pages. Placed by config (block.block.property_homeintro).
 * - Main and mobile menu: Bhiwadi, Tapukara, Dharuhera, Guides.
 * - Navjeevan listing: "Tapuakra" typo.
 *
 * Changes text only if it is still exactly as before, so edits made in the
 * admin are never overwritten. Safe to re-run.
 *
 * Usage (from the project root), BEFORE config:import:
 *   vendor/bin/drush php:script scripts/home-seo-fixes.php -- --dry-run
 *   vendor/bin/drush php:script scripts/home-seo-fixes.php
 */

use Drupal\block_content\Entity\BlockContent;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Home page fixes ==\n";

// The block placement in config/sync refers to this UUID.
const HG_HOME_INTRO_UUID = '9b4f1c2e-6a7d-4e3b-9d21-7c5e8f0a1b34';

// 1. Main heading.
$banner = Node::load(1);
if ($banner && $banner->bundle() === 'banner') {
  if ($banner->label() === 'Search Buy & Sell') {
    echo "  heading: \"Search Buy & Sell\" -> \"Property for Sale in Bhiwadi, Tapukara & Dharuhera\"\n";
    if (!$dry_run) {
      $banner->setTitle('Property for Sale in Bhiwadi, Tapukara & Dharuhera');
      $banner->setNewRevision(TRUE);
      $banner->setRevisionLogMessage('Home page heading (scripts/home-seo-fixes.php).');
      $banner->path->pathauto = PathautoState::SKIP;
      $banner->save();
    }
  }
  else {
    echo "  heading: is \"" . $banner->label() . "\": left alone\n";
  }
}

// 2. Home intro text.
$intro = <<<'HTML'
<h2>Property in Bhiwadi, Tapukara and Dharuhera</h2>
<p>Heaven Gold Real Estate is a local property advisor based in Bhiwadi, with our office at Capital Galleria, near Capital Mall. We help families and investors buy and sell residential plots, 1, 2 and 3 BHK flats and independent villas in Bhiwadi and Tapukara (Rajasthan) and Dharuhera (Haryana).</p>
<p>Every listing on this website shows the price and size as given by the developer or owner, with the project's location and a short description. Before you book, we help you compare projects within your budget, arrange site visits and guide you on the documents to check, including the project's RERA registration and the full cost with all charges.</p>
<h3>Find property by area</h3>
<ul>
<li><a href="/property/city/bhiwadi">Property for sale in Bhiwadi</a>: flats and apartments, many on the Alwar Bypass Road.</li>
<li><a href="/property/city/tapukara">Property for sale in Tapukara</a>: residential plots, flats and villas, several near the Honda plant.</li>
<li><a href="/property/city/dharuhera">Property for sale in Dharuhera</a>: plots and flats in Dharuhera, Haryana.</li>
</ul>
<h3>Find property by type</h3>
<ul>
<li><a href="/plots-in-tapukara">Plots in Tapukara</a></li>
<li><a href="/flats-in-tapukara">Flats in Tapukara</a> and <a href="/2-bhk-flat-bhiwadi">2 BHK flats in Bhiwadi</a></li>
<li><a href="/villas-in-bhiwadi">Villas in Bhiwadi</a></li>
<li><a href="/property-near-honda-plant-bhiwadi">Property near the Honda plant</a></li>
</ul>
<p>New to the area? Read our <a href="/guides">property guides</a>. Looking for something specific? <a href="/buyer-requirement">Tell us your requirement</a> and we will share matching options. Selling? <a href="/list-your-property">List your property</a> with us.</p>
HTML;
$existing = \Drupal::entityTypeManager()->getStorage('block_content')->loadByProperties(['uuid' => HG_HOME_INTRO_UUID]);
if ($existing) {
  echo "  intro text: exists (edit it in Block layout > Custom block library)\n";
}
else {
  echo "  intro text: created\n";
  if (!$dry_run) {
    BlockContent::create([
      'uuid' => HG_HOME_INTRO_UUID,
      'type' => 'basic',
      'info' => 'Home intro',
      'langcode' => 'en-gb',
      'body' => ['value' => $intro, 'format' => 'full_html'],
      'reusable' => TRUE,
    ])->save();
  }
}

// 3. Menus.
$links = [
  ['Bhiwadi', '/property/city/bhiwadi', -47],
  ['Tapukara', '/property/city/tapukara', -46],
  ['Dharuhera', '/property/city/dharuhera', -45],
  ['Guides', '/guides', -44],
];
foreach (['main', 'mobile-menu'] as $menu) {
  $have = [];
  foreach (\Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => $menu]) as $l) {
    $have[$l->link->uri] = TRUE;
  }
  foreach ($links as [$title, $path, $weight]) {
    $uri = 'internal:' . $path;
    if (isset($have[$uri])) {
      echo "  $menu: $title exists\n";
      continue;
    }
    echo "  $menu: $title added\n";
    if (!$dry_run) {
      MenuLinkContent::create(['title' => $title, 'link' => ['uri' => $uri], 'menu_name' => $menu, 'weight' => $weight, 'expanded' => FALSE])->save();
    }
  }
  // "Contact Us" last.
  foreach (\Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => $menu, 'title' => 'Contact Us']) as $l) {
    if ((int) $l->getWeight() < -40 && !$dry_run) {
      $l->set('weight', -40)->save();
    }
  }
}

// 4. Navjeevan typo.
foreach (Node::loadMultiple(\Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'luxury_listings')->execute()) as $node) {
  $changed = FALSE;
  foreach (['body', 'field_description', 'field_property_details'] as $f) {
    if (!$node->hasField($f) || $node->get($f)->isEmpty()) {
      continue;
    }
    foreach (['value', 'summary'] as $p) {
      $v = (string) $node->get($f)->$p;
      if (str_contains($v, 'Tapuakra')) {
        echo "  {$node->id()} $f: \"Tapuakra\" -> \"Tapukara\"\n";
        $node->get($f)->$p = str_replace('Tapuakra', 'Tapukara', $v);
        $changed = TRUE;
      }
    }
  }
  if ($changed && !$dry_run) {
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Typo (scripts/home-seo-fixes.php).');
    $node->path->pathauto = PathautoState::SKIP;
    $node->save();
  }
}
echo "== Done ==\n";
