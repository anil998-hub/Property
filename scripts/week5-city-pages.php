<?php

/**
 * @file
 * Growth roadmap, week 5: content for the city pages (/property/city/{city}).
 * Run after `drush config:import` (which adds the city fields). Safe to re-run.
 *
 * For Bhiwadi, Tapukara and Dharuhera it fills, only where still empty:
 * - the guide text (term description),
 * - FAQ, map location and related page links.
 * It also adds the three city pages to the footer under "Popular searches".
 *
 * Price ranges are not written here: the city page works them out from the
 * listings shown, so they stay correct when listings change.
 * Text edited later in the admin (Structure > Taxonomy > City) is never
 * overwritten.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week5-city-pages.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week5-city-pages.php
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $m) => print($m . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 5 city pages ==');

$rera_rj = '<a href="https://rera.rajasthan.gov.in/" rel="noopener" target="_blank">Rajasthan RERA website</a>';
$rera_hr = '<a href="https://haryanarera.gov.in/" rel="noopener" target="_blank">Haryana RERA website</a>';

$cities = [
  'Bhiwadi' => [
    'map' => 'Bhiwadi, Rajasthan',
    'links' => [
      ['/2-bhk-flat-bhiwadi', '2 BHK flats in Bhiwadi'],
      ['/villas-in-bhiwadi', 'Villas in Bhiwadi'],
      ['/property/city/tapukara', 'Property in Tapukara'],
      ['/property/city/dharuhera', 'Property in Dharuhera'],
    ],
    'guide' => <<<HTML
<p>Bhiwadi is an industrial town in Rajasthan, on the border with Haryana and part of the National Capital Region (NCR). Its industrial areas employ a large workforce, and many people who work in Bhiwadi, Dharuhera and the nearby industrial belt look for a home close to work. That demand is why most of the property here is apartments in gated societies, with plotted colonies and independent houses on the edges of the town.</p>
<p>Prices in Bhiwadi are generally lower than in Gurugram, which makes it a common choice for first-time buyers and for families who want a larger home for the same budget. Buyers also look at Bhiwadi as an investment, mainly in ready-to-move flats that can be rented out to people working in the industrial areas.</p>
<h3>What you can buy here</h3>
<ul>
<li><strong>Apartments:</strong> 1, 2 and 3 BHK flats, both ready to move and under construction. The table on this page shows the asking prices of the flats we can show you now.</li>
<li><strong>Villas and independent houses:</strong> fewer options, usually in and around Tapukara and the newer sectors.</li>
<li><strong>Plots:</strong> residential plots in approved colonies, mostly towards Tapukara.</li>
</ul>
<h3>Before you buy</h3>
<ul>
<li>Check the project's registration and approved possession date on the {$rera_rj}.</li>
<li>Ask for the total cost: price, parking, club and maintenance charges, and the stamp duty and registration charges that apply on the date of registry.</li>
<li>Compare carpet area, not only super area, between projects.</li>
<li>Visit at the time of day you would travel to work, and check water supply and power backup with residents.</li>
</ul>
<h3>How Heaven Gold helps</h3>
<p>We shortlist properties that match your budget, arrange site visits in Bhiwadi and Tapukara, and stay with you through the documents, the home loan process and the registry. Call or WhatsApp us, or send the form below, and we will reply with options and the latest price list.</p>
HTML,
    'faq' => [
      "Is Bhiwadi in Rajasthan or Haryana?\nBhiwadi is in Rajasthan, right on the border with Haryana. Dharuhera (Haryana) is next to it. Because it is in Rajasthan, projects here are registered with Rajasthan RERA and the registry is done under Rajasthan rules.",
      "What types of property are available in Bhiwadi?\nMostly apartments (1, 2 and 3 BHK) in gated societies, plus independent villas and residential plots, especially towards Tapukara. The listings on this page are the ones we can show you now.",
      "How do I check if a project is RERA registered?\nAsk the builder for the Rajasthan RERA registration number and search for it on rera.rajasthan.gov.in. The record shows the approved plan and the promised completion date. We share the RERA number of every project we show you.",
      "What costs are there apart from the property price?\nUsually stamp duty and registration charges, parking, club membership and maintenance deposits, and in under-construction projects GST. Ask for the total cost in writing before you pay a booking amount; we can help you compare.",
      "Can you arrange a site visit?\nYes. Call or WhatsApp us on +91 99836 05466, or send the enquiry form on this page, and we will fix a time to show you the properties you shortlist.",
    ],
  ],
  'Tapukara' => [
    'map' => 'Tapukara, Rajasthan',
    'links' => [
      ['/plots-in-tapukara', 'Plots in Tapukara'],
      ['/flats-in-tapukara', 'Flats in Tapukara'],
      ['/property-near-honda-plant-bhiwadi', 'Property near Honda plant'],
      ['/property/city/bhiwadi', 'Property in Bhiwadi'],
    ],
    'guide' => <<<HTML
<p>Tapukara is next to Bhiwadi in Rajasthan, close to the Haryana border. It is known for its industrial area, which includes the Honda two-wheeler plant, and the jobs there have brought steady demand for homes nearby. Much of the new residential development around Bhiwadi is happening in and around Tapukara.</p>
<p>Compared with central Bhiwadi, Tapukara has more open land, so it is the main area for residential plots and independent villas, alongside a growing number of affordable apartment projects. Buyers come here for two reasons: to build their own house on a plot at a lower price per square yard, or to buy early in an area that is still developing.</p>
<h3>What you can buy here</h3>
<ul>
<li><strong>Residential plots:</strong> in plotted colonies, usually sold per square yard. The table on this page shows the current asking prices.</li>
<li><strong>Flats:</strong> 2 BHK apartments in affordable and mid-range projects.</li>
<li><strong>Villas:</strong> independent and duplex villas with their own entrance.</li>
</ul>
<h3>Before you buy a plot</h3>
<ul>
<li>Check that the colony layout is approved and, for projects that must register, find the registration on the {$rera_rj}.</li>
<li>Ask for the plot's exact size, the width of the road in front of it and its facing.</li>
<li>Check that water, power and drainage connections are in place or have a confirmed date.</li>
<li>Ask for the total cost, including development charges and the stamp duty and registration charges on the date of registry.</li>
</ul>
<h3>How Heaven Gold helps</h3>
<p>We know the colonies and projects in Tapukara, take you on site visits, and help you check the documents before you pay. Call or WhatsApp us, or send the form below, and we will share plots and flats that match your budget.</p>
HTML,
    'faq' => [
      "Where is Tapukara?\nTapukara is in Rajasthan, next to Bhiwadi and close to the Haryana border. Its industrial area includes the Honda two-wheeler plant.",
      "Are plots in Tapukara a good investment?\nTapukara is still developing, so plot prices per square yard are lower than in central Bhiwadi. Whether a plot is right for you depends on the colony's approvals, road access and your plans to build. We help you compare options; we do not promise returns.",
      "How are plot prices quoted?\nUsually per square yard. Multiply by the plot size and add development, stamp duty and registration charges to get the total cost. The table on this page shows the asking prices of the plots we can show you now.",
      "How do I check a project's approvals?\nAsk for the layout approval and, for projects that must register, the Rajasthan RERA number, which you can search on rera.rajasthan.gov.in. We share these details for every property we show you.",
      "Can you arrange a site visit?\nYes. Call or WhatsApp us on +91 99836 05466, or send the enquiry form on this page, and we will fix a time.",
    ],
  ],
  'Dharuhera' => [
    'map' => 'Dharuhera, Haryana',
    'links' => [
      ['/property/city/bhiwadi', 'Property in Bhiwadi'],
      ['/property/city/tapukara', 'Property in Tapukara'],
      ['/buyer-requirement', 'Post your requirement'],
    ],
    'guide' => <<<HTML
<p>Dharuhera is a town in Rewari district, Haryana, on the Delhi–Jaipur highway (NH-48) and next to Bhiwadi across the state border. It has an established industrial base, including a large two-wheeler plant, and many people working in Dharuhera, Bhiwadi and the highway belt look for homes here.</p>
<p>Being in Haryana and on the highway, Dharuhera is a common choice for buyers who travel towards Gurugram or Rewari. Property here includes affordable plotted colonies developed under Haryana's Deen Dayal Jan Awas Yojana (DDJAY), apartments in group housing projects, and plots in private colonies.</p>
<h3>What you can buy here</h3>
<ul>
<li><strong>Plots:</strong> including DDJAY plotted colonies, usually sold per square yard.</li>
<li><strong>Apartments:</strong> ready-to-move and under-construction 2 BHK and 3 BHK flats.</li>
</ul>
<p>The table on this page shows the asking prices of the properties we can show you now.</p>
<h3>Before you buy</h3>
<ul>
<li>Check the project's registration on the {$rera_hr} and, for DDJAY colonies, the licence details.</li>
<li>Ask for the total cost, including stamp duty and registration charges in Haryana on the date of registry.</li>
<li>Check access from the highway, water supply and the distance to your workplace at peak hours.</li>
</ul>
<h3>How Heaven Gold helps</h3>
<p>We show you properties in Dharuhera and nearby Bhiwadi side by side, so you can compare price and location across the border, and help you through the documents and registry. Call or WhatsApp us, or send the form below.</p>
HTML,
    'faq' => [
      "Is Dharuhera in Haryana?\nYes. Dharuhera is in Rewari district, Haryana, on NH-48. Bhiwadi, next to it, is in Rajasthan, so projects on each side are registered with a different state RERA.",
      "What is a DDJAY plot?\nDeen Dayal Jan Awas Yojana (DDJAY) is a Haryana government policy for affordable plotted colonies. Projects under it need a licence from the state town planning department. Ask for the licence number and check it before you book.",
      "How do I check a project's RERA registration?\nAsk for the Haryana RERA registration number and search for it on haryanarera.gov.in. We share the registration details of every project we show you.",
      "Should I buy in Dharuhera or Bhiwadi?\nIt depends on your budget, where you work and whether you prefer a flat or a plot. We can show you options in both and help you compare the total cost.",
      "Can you arrange a site visit?\nYes. Call or WhatsApp us on +91 99836 05466, or send the enquiry form on this page.",
    ],
  ],
];

$storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
foreach ($cities as $name => $c) {
  $terms = $storage->loadByProperties(['vid' => 'city', 'name' => $name]);
  $term = reset($terms);
  if (!$term || !$term->hasField('field_city_faq')) {
    $say("  $name: city not found or fields missing (run config:import first): skipped");
    continue;
  }
  $changes = [];
  if (trim(strip_tags((string) $term->get('description')->value)) === '') {
    $changes[] = 'guide text (' . str_word_count(strip_tags($c['guide'])) . ' words)';
    $term->set('description', ['value' => '<div class="hg-prose">' . $c['guide'] . '</div>', 'format' => 'full_html']);
  }
  if ($term->get('field_city_faq')->isEmpty()) {
    $changes[] = count($c['faq']) . ' FAQ';
    $term->set('field_city_faq', $c['faq']);
  }
  if ($term->get('field_city_map')->isEmpty()) {
    $changes[] = 'map "' . $c['map'] . '"';
    $term->set('field_city_map', $c['map']);
  }
  if ($term->get('field_city_links')->isEmpty()) {
    $changes[] = count($c['links']) . ' related links';
    $term->set('field_city_links', array_map(static fn($l) => ['uri' => 'internal:' . $l[0], 'title' => $l[1]], $c['links']));
  }
  if (!$changes) {
    $say("  $name: already up to date");
    continue;
  }
  $say("  $name: " . implode('; ', $changes));
  if (!$dry_run) {
    $term->save();
  }
}

// Footer: link the three city pages under "Popular searches".
$menu = \Drupal::entityTypeManager()->getStorage('menu_link_content');
$parents = $menu->loadByProperties(['menu_name' => 'footer', 'title' => 'Popular searches']);
$parent = reset($parents);
if (!$parent) {
  $say('  footer: "Popular searches" heading not found: skipped');
}
else {
  $weight = 10;
  foreach (['Bhiwadi', 'Tapukara', 'Dharuhera'] as $name) {
    $uri = 'internal:/property/city/' . strtolower($name);
    if ($menu->loadByProperties(['menu_name' => 'footer', 'link.uri' => $uri])) {
      $say("  footer: Property in $name already present");
      continue;
    }
    $say("  footer: add Property in $name");
    if (!$dry_run) {
      MenuLinkContent::create([
        'title' => "Property in $name",
        'link' => ['uri' => $uri],
        'menu_name' => 'footer',
        'parent' => 'menu_link_content:' . $parent->uuid(),
        'weight' => $weight++,
        'expanded' => FALSE,
      ])->save();
    }
  }
}

$say('== Done ==');
