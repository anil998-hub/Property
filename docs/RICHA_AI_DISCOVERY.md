# Richa AI: discovery (Phase 0)

Inspected 8 December 2026 on the local copy (same code and config as production, branch `anil`).

## 1. Drupal architecture

| Item | Value |
|---|---|
| Drupal core | 10.6.23 (`drupal/core-recommended ^10.0`) |
| PHP | 8.3 in production (`config.platform.php 8.3.29`); 8.2 locally |
| Database | MySQL |
| Install profile | standard |
| Front-end theme | `property` (custom, Bootstrap 5, jQuery behaviours in `js/custom.js`) |
| Web server (production) | OpenLiteSpeed via CyberPanel. Honours `.htaccess` RewriteRule, not FilesMatch |
| Docroot | Project root. `docs/`, `scripts/`, `assets/` and `*.md` are blocked from the web in `.htaccess` |
| Config sync | `config/sync` in git. **The repository is public**: no secrets in config or code |
| Secrets | `settings.local.php` (gitignored, loaded on every environment) or environment variables (`hash_salt`). **`settings.production.php` is tracked in the public repository: no secrets there** |
| Security headers | `seckit` module sets a Content Security Policy (`config/sync/seckit.settings.yml`); same-origin `connect-src` covers Richa's own API |
| Tests | `core/phpunit.xml.dist` exists, but **PHPUnit is not installed** (no dev Composer packages) |

Enabled contributed modules relevant to Richa: webform (+ webform_ui, webform_node), google_tag, metatag, pathauto, redirect, simple_sitemap, captcha, recaptcha_v3, seckit, token, paragraphs. `search_api` and `eca` are in `modules/contrib` but **not enabled**.

Custom modules: `hg_leads` (leads, GA4 events, vendor routing, Leads and Listings admin pages). New: `heaven_gold_richa_ai`.

## 2. Property content type

The listing content type is **`luxury_listings`**. It is not called `property`. There are 14 listings, all published.

| Field | Type | Meaning / notes |
|---|---|---|
| `title` | string | Listing title, often SEO text ("Krish Icon Bhiwadi \| Ready to Move 1, 2 & 3 BHK…") |
| `field_city` | entity_reference → taxonomy `city` | Bhiwadi (10), Tapukara (11), Dharuhera (14). Single value |
| `field_properties` | entity_reference → taxonomy `property` | Property type: Apartment, Villa, Plots (+ unused Studio, Office, Townhouse, Commercial) |
| `field_flats` | entity_reference → taxonomy `flats` | 1BHK / 2BHK / 3BHK (not always consistent with title/beds) |
| `field_beds`, `field_baths`, `field_rooms` | string | Numbers as text |
| `field_price_from` | integer | **Starting price in rupees**, the only numeric price; filled for all 14 |
| `field_money` | string | Price as shown: "65 Lakh", "69-72 Lakh", "1.20 Cr.", "16K / Sq Yard" |
| `field_price_per_unit` | string | Empty on all listings |
| `field_sqft` | string | Size text: "50,100,150 sq Yard", "830 Sq. Ft. & 1,000 Sq. Ft. Super Area", "11300 - 1600" |
| `field_locality` | string | Empty on all listings |
| `field_possession` | string | Empty on all listings |
| `field_rera_number` | string | Empty on all listings |
| `field_confirmed` | datetime | "Details confirmed on": **empty on all listings** |
| `field_sold_on` | datetime | Set = sold: hidden from public views (hg_leads) |
| `field_featured` | daterange | Featured period → sticky flag |
| `field_vendor` | entity_reference → taxonomy `vendor` | Private: vendor emails for lead routing. **Never exposed** |
| `field_image` | image | Main photo (image styles: property_card, large, wide, …) |
| `field_city_image` | image (multiple) | Gallery |
| `field_description`, `field_property_details`, `body` | text_with_summary | Marketing text (contains amenities as prose; there is no amenities field) |
| `field_contact_us` | paragraphs `faq` (`field_title`, `field_description`) | Per-listing FAQ, 0–10 items |
| `field_trade` | taxonomy `trade` | For Sale / Featured |

Other content types: `page` (9), `guide` (2, unpublished drafts), `banner`, `testimonials`, `trading`, `work_together`, `contact_us`.

### Data quality that affects Richa

- **No listing has "Details confirmed on" set**, so every price and size is "as listed on the website" and Richa must say so.
- Open owner questions (from earlier work) on HFL 2/3 BHK prices, Trehan price, Essentia size, Shyam Villas rate/size, CubiX size ("11300 - 1600" is flagged as unclear and never used to filter), Krish Seasons "+ EDC/IDC".
- Plot prices are stored as a **rate per square yard** in `field_money` ("16K / Sq Yard"); `field_price_from` = rate × smallest plot.
- BHK data is inconsistent (Krish Icon: beds 3, title "1, 2 & 3 BHK"; Essentia: term 3BHK, beds 2, title "2 BHK"). The search combines all three sources.

## 3. Existing enquiry workflow

| Webform | Where | Fields | Handlers |
|---|---|---|---|
| `property_contact_form` | Every listing (AJAX, inline thank-you) | full_name*, mobile_number*, message, timeline, partner_help, hidden property_id/property_title/routed_to, UTM/attribution, captcha | vendor_routing (emails the listing's vendor), action, email (office) |
| `buyer_requirement` | /buyer-requirement | name*, mobile*, email, looking_to*, property_types*, cities, locality, budget*, bhk, timeline*, home_loan, … | email |
| `contact_us` | /contact-us | name, email, phone, interest, message | email |
| `list_property` | /list-your-property | owner listings (supply, not buyer leads) | email |

`hg_leads` then:
- sends GA4 `generate_lead` server-side for saved buyer submissions;
- adds "HOT:" and Call/WhatsApp links to office emails;
- tracks the sales status of each submission in table `hg_leads_status` (New → Contacted → Qualified → **Visit booked** → Visited → Negotiation → Won/Lost) on **/admin/leads**, with stale-save protection;
- reports at /admin/reports/leads (+ CSV).

Phone validation: Indian mobile pattern on the webforms. WhatsApp: links via `hg_whatsapp` in the theme (no WhatsApp API).

## 4. Modules and dependencies Richa can use

- Drupal core HTTP client (Guzzle) for the AI provider: **no new Composer package needed**.
- `flood` service for rate limiting; core page cache for the public search API.
- `webform` + `hg_leads` for leads and site visits (Phase 4).

## 5. Database

Standard Drupal entity tables (`node_field_data`, `node__field_*`, `taxonomy_term_field_data`, `webform_submission*`), plus `hg_leads_status`. Phases 1–2 add **no tables**. Conversation storage (Phase 3) is planned in `RICHA_AI_DATABASE_DESIGN.md`.

## 6. Recommended integration approach

1. **One source of property facts:** `PropertySearchService` over published, unsold `luxury_listings`, with entity access checks. The AI may only state what the service returns.
2. **No second lead system.** Richa's enquiries and site-visit requests are saved as `property_contact_form` submissions (lead_source = "richa"). Vendor routing, office email, GA4, /admin/leads and status tracking then all work unchanged. "Pending confirmation" for a site visit = lead status *New* with the requested date/time; the team sets *Visit booked* once confirmed.
3. AI calls are server-side only. The key is in settings.php, never in config, JS or git.
4. Chat first (this stage). Voice and avatar later, behind provider-independent interfaces.

## 7. Missing information and blockers

| Item | Needed for | Status |
|---|---|---|
| OpenAI API key (paid account) | Phase 3 chat | **Owner to provide**. Goes in `sites/default/settings.local.php` (gitignored), never `settings.production.php` |
| OpenAI model choice | Phase 3 | Owner/developer to choose; configurable |
| Richa photo as a file | Widget | Sent in chat only; save as `modules/custom/heaven_gold_richa_ai/images/richa.jpg` |
| Privacy policy update for AI chat (conversation storage, AI processing) | Before switching Richa on | Owner/legal |
| Listing details confirmed ("Details confirmed on") | Trustworthy answers | Owner, on /admin/listings |
| Voice (OpenAI Realtime) and avatar (Anam / Simli) accounts | Later phases | Out of scope for now (owner decision) |
