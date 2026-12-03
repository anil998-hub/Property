<?php

/**
 * @file
 * Creates the guide "How to check a project on Raj-RERA" as an UNPUBLISHED
 * draft for review. Safe to re-run: does nothing if a guide with this title
 * exists, so edits are never overwritten.
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/guide-raj-rera-draft.php -- --dry-run
 *   vendor/bin/drush php:script scripts/guide-raj-rera-draft.php
 */

use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$title = 'How to check a project on Raj-RERA before you book';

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

$body = <<<'HTML'
<p>Before you pay a booking amount for a flat, plot or villa in Bhiwadi or Tapukara, look the project up on the Rajasthan RERA website. It is free and you do not need an account to search. This guide shows where to click and what to compare.</p>

<h2>What you need first</h2>
<p>Ask the seller for these, in writing if possible:</p>
<ul>
<li>the project name exactly as registered, including the phase;</li>
<li>the promoter's name (the company or person developing it);</li>
<li>the RERA registration number. Current Rajasthan project numbers look like <strong>RAJ/P/2026/5597</strong>: the year, then a serial number.</li>
</ul>
<p>A promoter's advertisement must carry the registration number and the authority's website address (section 11(2) of the RERA Act). If a brochure has no number, ask why.</p>

<h2>Find the project, step by step</h2>
<ol>
<li>Open <a href="https://rera.rajasthan.gov.in/">rera.rajasthan.gov.in</a>. Type the address yourself rather than following a link in a message.</li>
<li>Open the <strong>Search Projects</strong> page from the Buyer menu, under Projects, or go to the <a href="https://rera.rajasthan.gov.in/ProjectList?status=0">project search</a>.</li>
<li>Enter the <strong>Registration No.</strong> If you do not have it, search by <strong>Project Name</strong> or <strong>Promoters Name</strong>, using one distinctive word.</li>
<li>If there are many results, narrow them by District. For Bhiwadi and Tapukara, try <strong>Alwar</strong> first, then <strong>Khairthal-Tijara</strong>. Bhiwadi and Tapukara are now in Khairthal-Tijara, but almost all projects in the area are still listed under Alwar.</li>
<li>Press <strong>Search</strong>, then <strong>View</strong> next to the project.</li>
</ol>
<p>The list shows the district, project name, project type, promoter name, application number and registration number. An <strong>application number</strong> (RAJ-RERA-APP-P-…) is not a registration number. Look for the one starting RAJ/P/.</p>
<p>The project page shows the registration number, status, registration date, promoter, address with khasra or plot number, total area, and how many units are proposed, sanctioned and not sanctioned. Open both <strong>View</strong> links, the details at the time of registration and the updated details, and the <strong>Documents</strong> tab.</p>

<h2>What to compare</h2>
<ul>
<li><strong>Project and phase.</strong> Each phase must be registered separately (section 3). Registration of Phase I does not cover Phase II.</li>
<li><strong>Promoter.</strong> The name should match your booking form, agreement and the account you are asked to pay.</li>
<li><strong>Project type.</strong> The portal lists Group Housing, Mixed, Commercial and Plotted. A plot sold to you as residential should not be in a commercial project.</li>
<li><strong>Your unit and the layout.</strong> Compare the plot or flat number, its size and the approved plan with what you were shown. Ask about any units shown as not sanctioned.</li>
<li><strong>Completion date.</strong> Find it in the project details and compare it with the possession date in your agreement.</li>
<li><strong>Quarterly progress.</strong> Promoters must update the status every quarter (section 11(1)). Compare the latest update with a site visit.</li>
</ul>

<h2>Check the status</h2>
<p>The Project Status filter has In Progress, Completed, Revoke, Suspended and Lapsed. The menu also has separate lists for lapsed, suspended and revoked projects. If your project is in any of those three, do not pay until a lawyer has looked at the papers.</p>

<h2>Check complaints and the agent</h2>
<ul>
<li>Under <strong>Complaints</strong>, search project-wise and promoter-wise. Read what the complaints are about: a complaint alone does not prove wrongdoing.</li>
<li>Under <strong>Agents</strong>, search for the agent. An agent must be registered to help sell a RERA-registered project, and must quote their registration number in every sale they facilitate (section 9).</li>
</ul>

<h2>If the project is not listed</h2>
<p>It may be exempt. Under section 3(2) no registration is required where the land does not exceed 500 square metres, or there are not more than eight apartments, counting all phases. States may lower these limits. Projects that received a completion certificate before the Act began are also exempt.</p>
<p>Otherwise, a promoter cannot advertise, book or sell in a planning area without registering first (section 3(1)). Ask which exemption applies and get the answer in writing. Resale of a single flat or plot by its owner is different from a sale by a promoter, so check the title papers too.</p>

<h2>Your main protections</h2>
<ul>
<li><strong>10% limit:</strong> a promoter cannot take more than 10% of the cost before signing and registering an agreement for sale (section 13).</li>
<li><strong>Separate account:</strong> 70% of the money collected from buyers must be kept in a separate bank account for land and construction costs (section 4).</li>
<li><strong>Late possession:</strong> if the promoter does not give possession as agreed and you withdraw, you can claim your money back with interest (section 18).</li>
<li><strong>Defects:</strong> structural and workmanship defects reported within five years of possession must be fixed free of charge within 30 days (section 14).</li>
<li><strong>Complaints:</strong> you can complain to the authority against a promoter or agent (section 31). Use Register Complaint on the portal and check the current form and fee there.</li>
</ul>

<h2>What RERA registration does not tell you</h2>
<p>Registration is not a guarantee of quality, price or clear title. Before you sign, have a lawyer check the title, encumbrances, land use and approvals. Dharuhera is in Haryana, so use <a href="https://haryanarera.gov.in/">Haryana RERA</a> for projects there.</p>

<h2>Sources</h2>
<ul>
<li><a href="https://rera.rajasthan.gov.in/">Rajasthan Real Estate Regulatory Authority</a>: menus and search filters, checked on 3 December 2026. The website may change.</li>
<li><a href="https://up-rera.in/pdf/reraact.pdf">Real Estate (Regulation and Development) Act, 2016</a>, Gazette text: sections 3, 4, 9, 11, 13, 14, 18 and 31.</li>
</ul>
<p><em>This guide is general information, not legal advice.</em></p>
HTML;

echo ($dry_run ? 'DRY RUN: would create' : 'Creating') . " unpublished guide \"$title\", cities linked: " . count($cities) . "\n";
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
    'summary' => 'Check a project on the Rajasthan RERA website before you pay: where to search, what to compare, and the warning signs to look for.',
    'format' => 'full_html',
  ],
  'field_guide_cities' => $cities,
]);
$node->save();
echo 'Created node ' . $node->id() . ' (unpublished): ' . $node->toUrl()->toString() . "\n";
