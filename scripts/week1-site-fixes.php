<?php

/**
 * @file
 * Growth roadmap, week 1 (2026-11): Privacy Policy + About Us pages and menu
 * fixes. Safe to re-run: creates what is missing, never overwrites pages that
 * already exist (so later edits in the admin UI are kept).
 *
 * Usage (from the project root):
 *   vendor/bin/drush php:script scripts/week1-site-fixes.php -- --dry-run
 *   vendor/bin/drush php:script scripts/week1-site-fixes.php
 *
 * Content uses only verified business facts (name, office address from the
 * site's own metadata, phone, email, areas served, services already approved
 * for the homepage). Team, RERA registration and years in business are left
 * out until confirmed by the owner.
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;

$dry_run = in_array('--dry-run', $extra ?? [], TRUE);
$say = static fn(string $msg) => print($msg . PHP_EOL);
$say($dry_run ? '== DRY RUN: nothing will be changed ==' : '== Week 1 site fixes ==');

$alias_manager = \Drupal::service('path_alias.manager');

// ---------------------------------------------------------------------------
// 1. Pages.
// ---------------------------------------------------------------------------
$office = 'TA 411, 4th floor, Capital Galleria, near Capital Mall, Bhiwadi, Rajasthan 301019, India';
$pages = [
  '/privacy-policy' => [
    'title' => 'Privacy Policy',
    'description' => 'How Heaven Gold Real Estate collects, uses and protects your personal data when you enquire about property in Bhiwadi, Tapukara and Dharuhera.',
    'body' => <<<HTML
<h2>Privacy Policy</h2>
<p><em>Effective date: 30 November 2026</em></p>
<p>This policy explains how Heaven Gold Real Estate ("we", "us") collects, uses and protects your personal data when you use this website or contact us about property. We process personal data in line with India's Digital Personal Data Protection Act, 2023.</p>

<h3>Who we are</h3>
<p>Heaven Gold Real Estate, {$office}. Email: <a href="mailto:realestate.heavengoldinfotech@gmail.com">realestate.heavengoldinfotech@gmail.com</a>, phone/WhatsApp: <a href="tel:+919983605466">+91 99836 05466</a>.</p>

<h3>What we collect</h3>
<ul>
<li><strong>Information you give us</strong> in our forms: your name, mobile number, email address, message, the property you are interested in and any requirement you describe (for example budget, location or type of property). If you subscribe to our newsletter, your email address.</li>
<li><strong>When you call or message us</strong> (phone or WhatsApp): your number and the messages you send.</li>
<li><strong>Automatically</strong>: technical information such as your device, browser, approximate location and the pages you visit, collected through Google Analytics cookies and our server logs (which include IP addresses) to keep the site secure and understand how it is used.</li>
</ul>

<h3>Why we use it</h3>
<ul>
<li>To respond to your enquiry, share property details you asked for and arrange site visits.</li>
<li>To send you new listings or our newsletter, <strong>only if you have agreed</strong> to receive them.</li>
<li>To improve the website and measure which pages and campaigns are useful.</li>
<li>To protect the website from misuse and to meet legal obligations.</li>
</ul>

<h3>Who we share it with</h3>
<ul>
<li>With the owner, builder or agent of a property you enquired about, only when needed to answer your enquiry or arrange a visit, and with your agreement.</li>
<li>With service providers who process data on our behalf: website hosting, Google Analytics and our email provider.</li>
<li>When required by law or by a government authority.</li>
</ul>
<p><strong>We do not sell your personal data.</strong></p>

<h3>Marketing messages</h3>
<p>We send property alerts or newsletters only if you have opted in. You can stop them at any time by replying STOP on WhatsApp, using the unsubscribe link in an email, or contacting us.</p>

<h3>How long we keep it</h3>
<p>We keep enquiry details for as long as needed to respond and follow up with you, and then delete them unless we must keep them longer by law.</p>

<h3>Your rights</h3>
<p>You can ask us to access, correct or erase your personal data, withdraw any consent you gave, and raise a grievance. Write to <a href="mailto:realestate.heavengoldinfotech@gmail.com">realestate.heavengoldinfotech@gmail.com</a> and we will respond as soon as possible and within the time required by law. If you are not satisfied with our response, you may approach the Data Protection Board of India.</p>

<h3>Cookies and analytics</h3>
<p>We use Google Analytics to understand how visitors use the site and Google advertising tools to measure our ads. They set cookies only if you click "Accept" in the cookie banner. If you decline, they send limited measurement data without cookies. You can change your choice at any time in <a href="#cookie-settings">cookie settings</a>, and you can block or delete cookies in your browser settings; the site will still work.</p>

<h3>Security</h3>
<p>We use HTTPS encryption and limit access to your data to the people who need it to help you.</p>

<h3>Children</h3>
<p>This website is not directed at children under 18, and we do not knowingly collect their personal data.</p>

<h3>Changes to this policy</h3>
<p>We may update this policy. The effective date above shows when it last changed.</p>

<p><a href="contact-us">Contact us</a> with any questions about this policy.</p>
HTML,
  ],
  '/about-us' => [
    'title' => 'About Us',
    'description' => 'Heaven Gold Real Estate helps buyers and sellers with plots, flats and villas in Bhiwadi, Tapukara and Dharuhera. Office in Capital Galleria, Bhiwadi.',
    'body' => <<<HTML
<h2>About Heaven Gold Real Estate</h2>
<p>Heaven Gold Real Estate is a local property advisor in Bhiwadi. We help families and investors buy and sell residential plots, flats and villas in <a href="property/city/bhiwadi">Bhiwadi</a> and <a href="property/city/tapukara">Tapukara</a> (Rajasthan) and <a href="property/city/dharuhera">Dharuhera</a> (Haryana).</p>

<h3>What we do</h3>
<ul>
<li><strong>Buying:</strong> tell us your budget and preferred area, and we shortlist verified plots, flats and villas and arrange site visits.</li>
<li><strong>Knowing the full cost:</strong> beyond the price, we explain registry and stamp duty, maintenance and other charges, so there are no surprises later.</li>
<li><strong>Selling:</strong> list your plot, flat or villa with us. We help with pricing, reach genuine buyers and handle the paperwork.</li>
</ul>

<h3>How we work</h3>
<ol>
<li><strong>Tell us what you need</strong>: budget, location, type of property and timeline.</li>
<li><strong>Shortlist</strong>: we send you options that match, with photos, videos and prices.</li>
<li><strong>Site visits</strong>: we take you to the properties you like.</li>
<li><strong>Documents and registration</strong>: we guide you through the paperwork until the property is yours.</li>
</ol>

<h3>Visit or contact us</h3>
<p><strong>Office:</strong> {$office}<br>
<strong>Phone / WhatsApp:</strong> <a href="tel:+919983605466">+91 99836 05466</a><br>
<strong>Email:</strong> <a href="mailto:realestate.heavengoldinfotech@gmail.com">realestate.heavengoldinfotech@gmail.com</a><br>
<strong>Instagram:</strong> <a href="https://www.instagram.com/realestate.heavengold/">@realestate.heavengold</a></p>
<p><a href="contact-us">Send us a message</a> and we will get back to you.</p>
HTML,
  ],
];

foreach ($pages as $alias => $page) {
  $path = $alias_manager->getPathByAlias($alias);
  if ($path !== $alias) {
    $say(sprintf('  page %s already exists (%s): left unchanged', $alias, $path));
    continue;
  }
  $say(sprintf('  %s page "%s" at %s', $dry_run ? 'would create' : 'create', $page['title'], $alias));
  if ($dry_run) {
    continue;
  }
  $node = Node::create([
    'type' => 'page',
    'title' => $page['title'],
    'status' => 1,
    'uid' => 1,
    'body' => ['value' => '<div class="hg-prose">' . $page['body'] . '</div>', 'format' => 'full_html'],
    'path' => ['alias' => $alias, 'pathauto' => \Drupal\pathauto\PathautoState::SKIP],
  ]);
  if ($node->hasField('field_metatag')) {
    $node->set('field_metatag', metatag_data_encode(['description' => $page['description']]));
  }
  $node->setRevisionLogMessage('Created by scripts/week1-site-fixes.php (growth roadmap week 1).');
  $node->save();
}

// ---------------------------------------------------------------------------
// 2. Menus.
// ---------------------------------------------------------------------------
$storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
$find_top = static function (string $menu, array $titles) use ($storage) {
  foreach ($storage->loadByProperties(['menu_name' => $menu]) as $link) {
    if (in_array($link->getTitle(), $titles, TRUE) && !$link->getParentId()) {
      return $link;
    }
  }
  return NULL;
};
$ensure_child = static function (MenuLinkContent $parent, string $title, string $uri, int $weight) use ($storage, $say, $dry_run) {
  foreach ($storage->loadByProperties(['menu_name' => $parent->getMenuName(), 'link__uri' => $uri]) as $existing) {
    if ($existing->getParentId() === $parent->getPluginId()) {
      $say(sprintf('  footer "%s" > "%s": already present', $parent->getTitle(), $title));
      return;
    }
  }
  $say(sprintf('  footer "%s" > %s "%s" (%s)', $parent->getTitle(), $dry_run ? 'would add' : 'add', $title, $uri));
  if (!$dry_run) {
    MenuLinkContent::create([
      'title' => $title,
      'link' => ['uri' => $uri],
      'menu_name' => $parent->getMenuName(),
      'parent' => $parent->getPluginId(),
      'weight' => $weight,
      'expanded' => FALSE,
      'enabled' => TRUE,
    ])->save();
  }
};

// Footer: "About us" column gets an About us link.
if ($about = $find_top('footer', ['About us'])) {
  $ensure_child($about, 'About us', 'internal:/about-us', -10);
}
// Footer: "Quick links" column gets the Privacy Policy.
if ($quick = $find_top('footer', ['Quick links'])) {
  $ensure_child($quick, 'Privacy policy', 'internal:/privacy-policy', 10);
}
// Footer: "Popular house" -> "Popular searches" with real pages instead of
// "#Penthouses" (a dead "#" link; there are no penthouse listings).
if ($popular = $find_top('footer', ['Popular house', 'Popular searches'])) {
  if ($popular->getTitle() !== 'Popular searches') {
    $say(sprintf('  footer heading "%s" -> "Popular searches"', $popular->getTitle()));
    if (!$dry_run) {
      $popular->set('title', 'Popular searches')->save();
    }
  }
  foreach ($storage->loadByProperties(['menu_name' => 'footer', 'title' => '#Penthouses']) as $dead) {
    if ($dead->isEnabled()) {
      $say('  footer "#Penthouses" (dead link): disable');
      if (!$dry_run) {
        $dead->set('enabled', FALSE)->save();
      }
    }
  }
  $ensure_child($popular, 'Plots in Tapukara', 'internal:/plots-in-tapukara', 0);
  $ensure_child($popular, 'Flats in Tapukara', 'internal:/flats-in-tapukara', 1);
  $ensure_child($popular, 'Villas in Bhiwadi', 'internal:/villas-in-bhiwadi', 2);
  $ensure_child($popular, '2 BHK flats in Bhiwadi', 'internal:/2-bhk-flat-bhiwadi', 3);
}

// Main menu: the template's leftover "page2" item under Home.
foreach ($storage->loadByProperties(['menu_name' => 'main', 'title' => 'page2']) as $junk) {
  if ($junk->isEnabled()) {
    $say('  main menu "page2" (template leftover): disable');
    if (!$dry_run) {
      $junk->set('enabled', FALSE)->save();
    }
  }
}

// ---------------------------------------------------------------------------
// 3. Official contact email (confirmed by the owner 2026-11-30).
// ---------------------------------------------------------------------------
// Replaces the two older addresses in content: block bodies (footer), page
// bodies and node metatags (homepage og:email). The lookbehind stops the
// pattern matching the new address, which ends in "heavengoldinfotech@gmail.com",
// so re-runs are no-ops.
$new_email = 'realestate.heavengoldinfotech@gmail.com';
$old_email = '/(?<![\w.])(?:realestate\.heavengold|heavengoldinfotech)@gmail\.com/';
$fix = static function ($entity, string $field, string $label) use ($old_email, $new_email, $say, $dry_run) {
  if (!$entity->hasField($field) || $entity->get($field)->isEmpty()) {
    return;
  }
  $item = $entity->get($field)->first();
  $prop = 'value';
  $before = (string) $item->get($prop)->getValue();
  $after = preg_replace($old_email, $new_email, $before);
  if ($after === $before) {
    return;
  }
  $say(sprintf('  %s: email -> %s', $label, $new_email));
  if (!$dry_run) {
    $item->set($prop, $after);
    if (method_exists($entity, 'setNewRevision')) {
      $entity->setNewRevision(TRUE);
      if (method_exists($entity, 'setRevisionLogMessage')) {
        $entity->setRevisionLogMessage('Official contact email (scripts/week1-site-fixes.php).');
      }
    }
    if ($entity->hasField('path')) {
      $entity->path->pathauto = \Drupal\pathauto\PathautoState::SKIP;
    }
    $entity->save();
  }
};
$etm = \Drupal::entityTypeManager();
foreach ($etm->getStorage('block_content')->loadMultiple() as $block) {
  $fix($block, 'body', sprintf('block "%s"', $block->label()));
}
$nids = $etm->getStorage('node')->getQuery()->accessCheck(FALSE)->execute();
foreach ($etm->getStorage('node')->loadMultiple($nids) as $node) {
  $fix($node, 'body', sprintf('node %d "%s" body', $node->id(), $node->label()));
  $fix($node, 'field_metatag', sprintf('node %d "%s" metatags', $node->id(), $node->label()));
}

$say('== Done ==');
