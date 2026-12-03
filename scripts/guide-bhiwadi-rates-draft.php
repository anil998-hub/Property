<?php

/**
 * @file
 * Creates the guide "Bhiwadi property rates 2026" as an UNPUBLISHED
 * draft for review. Safe to re-run: does nothing if a guide with this title
 * exists, so edits are never overwritten.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/guide-bhiwadi-rates-draft.php -- --dry-run
 *   vendor/bin/drush php:script scripts/guide-bhiwadi-rates-draft.php
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$title = 'Bhiwadi property rates 2026: flats, plots and DLC rates';

$existing = \Drupal::entityQuery('node')->accessCheck(FALSE)
  ->condition('type', 'guide')->condition('title', $title)->execute();
if ($existing) {
  echo 'Guide already exists (node ' . reset($existing) . "): skipped\n";
  return;
}

$cities = [];
foreach (['Bhiwadi', 'Tapukara'] as $name) {
  $tids = \Drupal::entityQuery('taxonomy_term')->accessCheck(FALSE)
    ->condition('vid', 'city')->condition('name', $name)->execute();
  if ($tids) {
    $cities[] = ['target_id' => reset($tids)];
  }
  else {
    echo "City $name not found: not linked\n";
  }
}

// Listings shown as cards: matched by title, published only.
$listings = [];
foreach (['Krish Icon Bhiwadi', 'Krish Harmony Bhiwadi', 'Navjeevan Residency', 'Krish Seasons Residential'] as $name) {
  $nids = \Drupal::entityQuery('node')->accessCheck(FALSE)
    ->condition('type', 'luxury_listings')->condition('status', 1)
    ->condition('title', $name, 'CONTAINS')->range(0, 1)->execute();
  if ($nids) {
    $listings[] = ['target_id' => reset($nids)];
  }
  else {
    echo "Listing $name not found: not linked\n";
  }
}

$body = <<<'HTML'
<p>There is no single "Bhiwadi rate". Portals show what sellers ask, the government publishes rates for stamp duty, and the final price is what a buyer and seller agree. This guide puts the published figures side by side so you can judge a quote. All figures were checked on 3 December 2026.</p>

<h2>Quick answer</h2>
<ul>
<li><strong>Flats:</strong> Square Yards showed an average asking price of about ₹3,750 to ₹3,950 per sq ft for Bhiwadi Central flats in September 2026.</li>
<li><strong>Plots listed with us:</strong> ₹16,000 to ₹35,000 per sq yard asked in projects in the Tapukara area.</li>
<li><strong>Government (DLC) rates for land:</strong> from about ₹12,500 per sq yard in Bhiwadi Old Village to about ₹41,800 in Bhagat Singh sectors, for plots off the main road in the areas listed below.</li>
</ul>

<h2>Asking prices for flats</h2>
<p>These flats are on our website. Prices are what the seller asks, not what buyers finally paid.</p>
<table>
<thead><tr><th>Project</th><th>Type and size advertised</th><th>Asking price</th></tr></thead>
<tbody>
<tr><td>Krish Icon</td><td>3 BHK, 1,210 sq ft</td><td>₹31.31 lakh</td></tr>
<tr><td>Krish Harmony</td><td>2 BHK, 1,040 sq ft (resale)</td><td>₹40 lakh</td></tr>
<tr><td>The Essentia Phase II</td><td>2 BHK, 830 and 1,000 sq ft options</td><td>₹49 lakh</td></tr>
</tbody>
</table>
<p>Ask whether a size is carpet or super area before comparing prices per square foot. The same flat looks cheaper per square foot when super area is used.</p>

<h2>Asking prices for plots</h2>
<table>
<thead><tr><th>Project</th><th>Asking price per sq yard</th><th>100 sq yard plot</th></tr></thead>
<tbody>
<tr><td>Nidhivan Plots Residency</td><td>₹16,000</td><td>₹16 lakh</td></tr>
<tr><td>Navjeevan Residency</td><td>₹22,000</td><td>₹22 lakh</td></tr>
<tr><td>Krish Seasons</td><td>₹32,000</td><td>₹32 lakh</td></tr>
<tr><td>Ekta Enclave</td><td>₹35,000</td><td>₹35 lakh</td></tr>
</tbody>
</table>
<p>The gap between projects reflects more than location. Compare approvals, road width, services and who holds the title before choosing the cheaper plot. See <a href="https://rera.rajasthan.gov.in/">Raj-RERA</a> for the project's registration.</p>

<h2>Government DLC rates</h2>
<p>The DLC rate is the value the state uses for stamp duty. These are the residential land rates on the e-Panjiyan portal. "Interior" means off the main road. The portal gives rates per square metre; we converted them to square yards and rounded to the nearest ₹100.</p>
<table>
<thead><tr><th>Area</th><th>Interior, per sq m</th><th>Interior, per sq yard</th></tr></thead>
<tbody>
<tr><td>Bhagat Singh Sector A, B, C, D</td><td>₹50,000</td><td>₹41,800</td></tr>
<tr><td>Housing Board Aravali Vihar and Vasundhara Nagar</td><td>₹40,000</td><td>₹33,400</td></tr>
<tr><td>UIT Sector 6</td><td>₹40,000</td><td>₹33,400</td></tr>
<tr><td>UIT Sectors 1, 2, 2-A, 3, 5, 8 and others</td><td>₹38,000</td><td>₹31,800</td></tr>
<tr><td>Housing Board, other schemes</td><td>₹28,000</td><td>₹23,400</td></tr>
<tr><td>Alampur</td><td>₹23,000</td><td>₹19,200</td></tr>
<tr><td>Bhiwadi Old Village</td><td>₹15,000</td><td>₹12,500</td></tr>
</tbody>
</table>
<p>Plots facing a road have a higher rate, which rises with road width. In the five Tapukara town zones, the road-facing rate on a 40 ft road runs from ₹16,000 to ₹19,000 per sq m where a residential rate is shown (about ₹13,400 to ₹15,900 per sq yard).</p>
<p><strong>To check another area:</strong> open <a href="https://epanjiyan.rajasthan.gov.in/public/dlcrate">DLC Profile on e-Panjiyan</a>, choose <strong>KHERTHAL-TIJARA</strong>, then Urban or Rural, then the office. The portal spells Bhiwadi <strong>BHIWARI</strong>; Tapukara has its own office.</p>

<h2>Rajasthan Housing Board land rates</h2>
<p>The Housing Board sets its own residential land rates for its schemes. The current rates apply from 1 July 2026 to 30 June 2027.</p>
<table>
<thead><tr><th>Scheme</th><th>Per sq m (MIG-A)</th><th>Per sq yard</th></tr></thead>
<tbody>
<tr><td>Old Housing Scheme, Bhiwadi</td><td>₹19,460</td><td>₹16,300</td></tr>
<tr><td>Sector 4 and 7, Bhiwadi</td><td>₹15,170</td><td>₹12,700</td></tr>
<tr><td>Aravali Vihar Phase I, II and III</td><td>₹10,895</td><td>₹9,100</td></tr>
<tr><td>Baba Mohan Ram Enclave</td><td>₹9,000</td><td>₹7,500</td></tr>
</tbody>
</table>
<p>For Aravali Vihar the Housing Board rate is far below the DLC rate. They serve different purposes, so do not treat the Housing Board figure as the price of a resale plot.</p>

<h2>Add stamp duty and registration</h2>
<p>The state's Fees Master lists these charges for an ordinary sale deed:</p>
<ul>
<li>stamp duty: 6%, or 5% for a woman buyer (other than SC, ST or BPL, who are listed separately);</li>
<li>registration fee: 1%;</li>
<li>surcharge: 30% of the stamp duty;</li>
<li>copying, scanning and indexing: ₹500.</li>
</ul>
<p>For example, on ₹40 lakh that is ₹2,40,000 + ₹40,000 + ₹72,000 + ₹500 = <strong>₹3,52,500</strong>. At the woman's rate it is ₹2,00,000 + ₹40,000 + ₹60,000 + ₹500 = <strong>₹3,00,500</strong>.</p>
<p>If the DLC value is higher than your price, duty is worked out on the DLC value. Some buyers and property types have other rates, for example small plots, senior citizens and flats in tall buildings. Check yours in the <a href="https://epanjiyan.rajasthan.gov.in/public/feesmaster">Fees Master</a> before you pay.</p>

<h2>How to use these figures</h2>
<ol>
<li>Work out the price in the same unit: carpet area for flats, square yards for plots. One square metre is about 1.196 square yards.</li>
<li>Look up the DLC rate for the exact colony.</li>
<li>Ask for two or three recent sales in the same project, and compare the registered papers if you can.</li>
<li>Add stamp duty, registration, parking, maintenance deposit and any transfer charges.</li>
<li>Check the title and the RERA registration before you pay a booking amount.</li>
</ol>

<h2>Sources</h2>
<ul>
<li>Registration and Stamps Department, Rajasthan: <a href="https://epanjiyan.rajasthan.gov.in/public/dlcrate">DLC rates</a> (Kherthal-Tijara, urban) and <a href="https://epanjiyan.rajasthan.gov.in/public/feesmaster">Fees Master</a> (sale deed).</li>
<li>Rajasthan Housing Board: <a href="https://rhb.rajasthan.gov.in/content/dam/rhb/newfolder/189%20dt.29.07.2026%20Land%20Rate%20for%20the%20Year%202026-27.pdf">residential land rates 2026-27</a>.</li>
<li>Square Yards: <a href="https://www.squareyards.com/property-rates/bhiwadi-central">Bhiwadi Central property rates</a>. The page headline says ₹3,750; its September 2026 figure is ₹3,950. These are asking prices.</li>
<li>Asking prices of listings on this website.</li>
</ul>
<p><em>Prices change. This guide is general information, not a valuation or legal or tax advice.</em></p>
HTML;

echo ($dry_run ? 'DRY RUN: would create' : 'Creating') . " unpublished guide \"$title\", cities linked: " . count($cities) . ", listings linked: " . count($listings) . "\n";
if ($dry_run) {
  return;
}
$node = Node::create([
  'type' => 'guide',
  'title' => $title,
  'uid' => 1,
  'status' => 0,
  'body' => [
    'value' => $body,
    'summary' => 'Bhiwadi flat and plot prices compared with government DLC and Housing Board rates, plus stamp duty. Sources given, checked December 2026.',
    'format' => 'full_html',
  ],
  'field_guide_cities' => $cities,
  'field_guide_listings' => $listings,
]);
$node->save();
echo 'Created node ' . $node->id() . ' (unpublished): ' . $node->toUrl()->toString() . "\n";
