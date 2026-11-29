# Search and AI-search visibility

AI answer engines cite pages from search indexes: ChatGPT search mostly uses **Bing**, and Google AI Overviews and Gemini use **Google**. A page that isn't indexed can't be cited, so the steps below are, in order: **get indexed, be identifiable, be mentioned.**

Status on 2026-11-29: crawlers are not blocked. `robots.txt` allows all bots, and Googlebot, Bingbot, GPTBot, OAI-SearchBot, PerplexityBot and ClaudeBot all receive 200. But no page of the site appeared in web search results.

## On-site (done in the repo)

| What | Where |
|---|---|
| Site name "Heaven Gold Real Estate" (page titles, og:site_name) | `config/sync/system.site.yml` |
| `Sitemap:` line in robots.txt | `assets/scaffold/robots-append.txt` (scaffold append, so `composer install` keeps it) |
| Business identity: JSON-LD `RealEstateAgent` + `WebSite` on every page (name, logo, phone, email, areas served, Instagram) | `property_structured_data()` in `themes/custom/property/property.theme` |
| One `<h1>` per page: the property name on listings; a visually hidden page title on landing pages and city/type listings | `node--luxury_listings.html.twig`, `node.html.twig`, `property_preprocess_views_view()` |
| City/type listing titles ("Property for Sale in Bhiwadi") and descriptions | `views.view.dream_apartment.yml`, `views.view.properties.yml` |
| Contact page `<h1>` and meta description | `webform--contact-us.html.twig`, `property_page_attachments_alter()` |
| `llms.txt` (plain-text site summary for AI tools; optional, low impact) | `/llms.txt` |
| Fabricated review markup removed; `/home` → `/` 301; `/home` out of the sitemap | `scripts/seo-content-fixes.php` (run once per environment, see below) |

**Content fixes (once per environment):**
```bash
vendor/bin/drush php:script scripts/seo-content-fixes.php -- --dry-run
vendor/bin/drush php:script scripts/seo-content-fixes.php -- --backup=/root/backups/seo-metatags-$(date +%F).json
vendor/bin/drush cr
```

**Don't add review or rating markup again** unless it comes from real, verifiable customer reviews. Self-written or inflated ratings (such as 5 stars from "10,000" reviews) and `ClaimReview` on listings break Google's structured-data policies and can get rich results removed or the site demoted.

## Off-site (needs an account owner; these matter most)

1. **Google Search Console** (https://search.google.com/search-console): add the property `https://realestate.heavengoldinfotech.com/`. Verify it with the HTML-tag method by putting the code into Drupal at *Admin → Configuration → Search and metadata → Metatag → Global → Site verification*, or send the code to the developer. Then submit `sitemap.xml` and use *URL inspection → Request indexing* for the homepage, the city pages and the main listings.
2. **Bing Webmaster Tools** (https://www.bing.com/webmasters): import the site from Search Console, or verify the same way, then submit the sitemap. This is the index ChatGPT and Copilot draw on.
3. **Google Business Profile**: "Heaven Gold Real Estate" in the *Real estate agency* category, with the same phone, email and website as on the site. Add the office address, photos and opening hours, and ask real clients for reviews. This is the main source for local questions such as "property dealer in Bhiwadi".
4. **Listings and mentions**: JustDial, IndiaMART, 99acres, MagicBricks and Housing.com agent profiles, plus Facebook and YouTube, all with the same name, phone and website link. Add each new profile URL to `sameAs` in `property_structured_data()`.
5. **Content**: keep listings factual and complete (price, size, RERA number, possession date, location and amenities). Add area guides (for example "Plots in Tapukara: prices and approvals"), which AI answers like to cite.

## IndexNow (instant notification to Bing, Yandex and others)

This is already supported by the installed Simple XML Sitemap module, through its bundled `simple_sitemap_engines` submodule. It is **not enabled yet** because enabling it needs approval. Once enabled:
- Set the key **only on production**, in the server-only `sites/default/settings.local.php`:
  ```php
  $settings['simple_sitemap_engines.index_now.key'] = 'a-random-32-character-hex-string';
  ```
  Generate one with: `php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'`
- Without a key, nothing is sent, so local development never pings search engines.
- Turn off the old sitemap "ping" (`enabled: false`); Google and Bing have retired those endpoints.

## Checking progress

- `site:realestate.heavengoldinfotech.com` in Google and in Bing shows which pages are indexed.
- The Search Console and Bing reports cover pages indexed, queries and errors.
- Validate structured data with https://validator.schema.org/ and https://search.google.com/test/rich-results.
- Indexing typically takes days to a few weeks after submission. Showing up in AI answers also depends on how widely the business is mentioned elsewhere.
