<?php

/**
 * @file
 * Creates the "Open Land Available for Lease Near Tapukara" page
 * (/open-land-for-lease-tapukara) and its link in the footer menu.
 *
 * - A basic page with the enquiry panel on. Styles: css/land-lease.css.
 * - One new footer link, "Land Available for Lease", under "Popular searches".
 *   Existing footer links are not touched.
 * Safe to re-run: an existing page (edited or not) and link are left alone.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/land-for-lease-page.php -- --dry-run
 *   vendor/bin/drush php:script scripts/land-for-lease-page.php
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\pathauto\PathautoState;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$alias = '/open-land-for-lease-tapukara';
echo $dry_run ? "== DRY RUN: nothing will be changed ==\n" : "== Land for lease page ==\n";

$body = <<<'HTML'
<div class="hg-land">
<section class="hg-land__hero">
<div class="tf-container">
<p class="hg-land__tag">Open land for lease</p>
<h2>Open Land Available for Long-Term Lease Near Tapukara, Khushkhera, Rajasthan</h2>
<p class="hg-land__lead">Vacant open land near Burera, Tapukara, close to the Tapukara and Khushkhera industrial areas. Available on a long-term lease for warehousing, logistics, industrial, storage, parking or agricultural use.</p>
<div class="hg-land__buttons"><a class="tf-btn bg-color-primary" href="#enquire">Enquire Now</a> <a class="tf-btn style-border" href="#land-location">See the location</a></div>
</div>
</section>
<section class="hg-land__photos" aria-label="Pictures of the land">
<div class="tf-container">
<div class="hg-land__gallery">
<figure><iframe title="Street View of the open land at the property location" src="https://www.google.com/maps/embed?pb=!4v1700000000000!6m8!1m7!1slFhuUM_O25a-0BvDpR5izw!2m2!1d28.1167569!2d76.8236513!3f67.23!4f0!5f0.78" loading="lazy" allowfullscreen></iframe><figcaption>Street View at the property location. Drag to look around.</figcaption></figure>
<figure><iframe title="Street View of the open land, second viewpoint" src="https://www.google.com/maps/embed?pb=!4v1700000000000!6m8!1m7!1sU1Exw-5dH0lGNZDJKoaGUg!2m2!1d28.1170093!2d76.823224!3f67.12!4f0!5f0.78" loading="lazy" allowfullscreen></iframe><figcaption>Second viewpoint, close to the first.</figcaption></figure>
<figure><iframe title="Satellite view of the property location" src="https://www.google.com/maps?q=28.1167569,76.8236513&amp;z=17&amp;t=k&amp;output=embed" loading="lazy" allowfullscreen></iframe><figcaption>Satellite view of the location.</figcaption></figure>
</div>
</div>
</section>
<section class="hg-land__alt">
<div class="tf-container">
<h2>Property details</h2>
<dl class="hg-land__specs">
<div><dt>Property Type</dt><dd>Open Land</dd></div>
<div><dt>Location</dt><dd>Burera, Tapukara, Khushkhera, Rajasthan</dd></div>
<div><dt>Availability</dt><dd>For Lease</dd></div>
<div><dt>Lease Price</dt><dd>Contact for Details</dd></div>
<div><dt>Total Land Area</dt><dd>Contact for Details</dd></div>
<div><dt>Lease Duration</dt><dd>Negotiable</dd></div>
<div><dt>Road Access</dt><dd>Contact for Details</dd></div>
<div><dt>Electricity</dt><dd>Contact for Details</dd></div>
</dl>
</div>
</section>
<section>
<div class="tf-container">
<div class="hg-land__columns">
<div>
<h2>About this land</h2>
<p>This is open, vacant land near Burera in the Tapukara area of Rajasthan. The surroundings are a mix of open fields, residential villages and the factories of the Tapukara and Khushkhera industrial belt.</p>
<h3>An established industrial region</h3>
<p>Tapukara and Khushkhera are part of the wider Bhiwadi industrial region. Honda Cars India has its manufacturing plant here, and automotive suppliers such as FIEM Industries and Motherson also work from the same industrial area. That brings steady demand for storage, transport and support services.</p>
<h3>What a business could do here</h3>
<p>Open land gives you a free hand to plan your own layout: a warehouse or godown, a logistics or transport yard, commercial storage, vehicle parking or a production unit. The land can also be leased for agricultural activities.</p>
<h3>Long-term leasing</h3>
<p>The land is offered on a long-term lease and the duration is negotiable. Leasing lets you set up close to the industrial area without buying land. Contact us for the lease price, the total area and the terms.</p>
</div>
<div class="hg-land__uses">
<h3>Suitable for</h3>
<ul>
<li class="hg-icon hg-icon--warehouse">Warehouse and godown</li>
<li class="hg-icon hg-icon--industry">Industrial use</li>
<li class="hg-icon hg-icon--truck">Logistics and transportation</li>
<li class="hg-icon hg-icon--boxes-stacked">Commercial storage</li>
<li class="hg-icon hg-icon--square-parking">Vehicle parking</li>
<li class="hg-icon hg-icon--seedling">Agricultural activities</li>
<li class="hg-icon hg-icon--briefcase">Other permitted commercial activities</li>
</ul>
<p class="hg-land__note">Any use depends on the land records and the approvals it needs from the local authorities. Please check these for your project before you sign a lease.</p>
</div>
</div>
</div>
</section>
<section class="hg-land__alt">
<div class="tf-container">
<h2>Nearby facilities</h2>
<p>Well-known places in the Tapukara and Khushkhera area around the land.</p>
<ul class="hg-land__cards hg-land__cards--four">
<li class="hg-icon hg-icon--industry"><h3>Industrial areas</h3><p>Tapukara Industrial Area and Khushkhera RIICO Industrial Area.</p></li>
<li class="hg-icon hg-icon--car"><h3>Honda Cars India</h3><p>The Honda Cars India manufacturing facility at Tapukara.</p></li>
<li class="hg-icon hg-icon--gears"><h3>Auto component makers</h3><p>Motherson automotive manufacturing facilities and FIEM Industries.</p></li>
<li class="hg-icon hg-icon--house"><h3>Homes and villages</h3><p>Burera, Daganheri and other residential villages, and projects such as <a href="/krish-seasons-residential-plots-bhiwadi">Krish Seasons</a> and <a href="/properties/2-bhk-flat-krish-harmony-bhiwadi">Krish Harmony</a>.</p></li>
<li class="hg-icon hg-icon--hospital"><h3>Hospitals and healthcare</h3><p>Hospitals and healthcare facilities in and around Tapukara.</p></li>
<li class="hg-icon hg-icon--school"><h3>Schools</h3><p>Schools and educational institutions in Burera and Tapukara.</p></li>
<li class="hg-icon hg-icon--store"><h3>Markets</h3><p>Local markets and daily-needs shops in Tapukara town.</p></li>
<li class="hg-icon hg-icon--road"><h3>Road connectivity</h3><p>Roads from the Tapukara area towards Bhiwadi, Dharuhera and Rewari.</p></li>
</ul>
</div>
</section>
<section>
<div class="tf-container">
<h2>Location advantages</h2>
<ul class="hg-land__cards">
<li class="hg-icon hg-icon--warehouse"><h3>For warehouses</h3><p>Store goods close to the factories of Tapukara and Khushkhera, with open land to plan the building and loading space you need.</p></li>
<li class="hg-icon hg-icon--truck-fast"><h3>For logistics</h3><p>A base near the industrial areas for vehicles, containers and deliveries, with roads towards Bhiwadi, Dharuhera and Rewari.</p></li>
<li class="hg-icon hg-icon--helmet-safety"><h3>For industry</h3><p>Be near large manufacturers and their suppliers, with villages and Tapukara town close by for staff and daily needs.</p></li>
</ul>
</div>
</section>
<section class="hg-land__alt hg-land__map" id="land-location">
<div class="tf-container">
<h2>Location on the map</h2>
<p>The marker shows the property location: near Burera, Tapukara, Khushkhera, Rajasthan, India (28.1167569, 76.8236513).</p>
<iframe title="Google Map with a marker at the property location near Burera, Tapukara" src="https://www.google.com/maps?q=28.1167569,76.8236513&amp;z=15&amp;output=embed" loading="lazy" allowfullscreen></iframe>
<div class="hg-land__buttons"><a class="tf-btn bg-color-primary" href="https://www.google.com/maps/dir/?api=1&amp;destination=28.1167569,76.8236513" target="_blank" rel="noopener">Get Directions</a> <a class="tf-btn style-border" href="https://www.google.com/maps?q=28.1167569,76.8236513" target="_blank" rel="noopener">Open in Google Maps</a> <a class="tf-btn style-border" href="#enquire">Contact Us</a></div>
</div>
</section>
</div>
HTML;

// 1. The page.
if (str_starts_with(\Drupal::service('path_alias.manager')->getPathByAlias($alias), '/node/')) {
  echo "  page $alias: already there, left alone\n";
}
else {
  echo "  page $alias: create\n";
  if (!$dry_run) {
    $node = Node::create([
      'type' => 'page',
      'title' => 'Open Land Available for Lease Near Tapukara',
      'uid' => 1,
      'status' => 1,
      'promote' => 0,
      'body' => [
        'value' => $body,
        'summary' => 'Open land available for long-term lease near Burera, Tapukara and Khushkhera, Rajasthan, for warehouse, logistics, industrial, storage, parking or agricultural use.',
        'format' => 'full_html',
      ],
      'field_landing_enquiry' => 1,
      'field_metatag' => json_encode([
        'title' => 'Open Land for Lease Near Tapukara & Khushkhera Rajasthan',
        'description' => 'Open land available for long-term lease near Tapukara and Khushkhera, Rajasthan. Suitable for warehouse, logistics and industrial purposes.',
        'keywords' => 'Land for lease in Tapukara, Open land for lease in Khushkhera, Industrial land for lease Rajasthan, Warehouse land near Bhiwadi, Commercial land for lease, Agricultural land for lease near Tapukara',
      ]),
      'path' => ['alias' => $alias, 'pathauto' => PathautoState::SKIP],
    ]);
    $node->setRevisionLogMessage('Created by scripts/land-for-lease-page.php.');
    $node->save();
    echo "    node {$node->id()}\n";
  }
}

// 2. The footer link, in the "Popular searches" column.
$links = \Drupal::entityTypeManager()->getStorage('menu_link_content');
if ($links->loadByProperties(['menu_name' => 'footer', 'link.uri' => 'internal:' . $alias])) {
  echo "  footer link: already there, left alone\n";
}
else {
  $parents = $links->loadByProperties(['menu_name' => 'footer', 'title' => 'Popular searches']);
  $parent = reset($parents);
  if (!$parent) {
    echo "  footer link: NOT added, the footer has no \"Popular searches\" column\n";
  }
  else {
    echo "  footer link \"Land Available for Lease\" under \"Popular searches\": create\n";
    if (!$dry_run) {
      MenuLinkContent::create([
        'title' => 'Land Available for Lease',
        'link' => ['uri' => 'internal:' . $alias],
        'menu_name' => 'footer',
        'parent' => $parent->getPluginId(),
        'weight' => 4,
      ])->save();
    }
  }
}
echo "Done.\n";
