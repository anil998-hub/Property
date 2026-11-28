# Property — Performance Audit Report

Site: Property (Drupal 10.6.15, theme `property`, base theme `claro`)
Local URL: http://localhost/Property/ — the docroot is the project root (no `web/` directory).
Audit date: 2026-11-27 · Round 2: 2026-11-28

> Status: **All stages complete, in two rounds.** The audit and baseline are in §1–3, the changes in §4, before/after results in §5, regression testing in §6, and remaining work in §7–9.
>
> **Headline (median of 3 Lighthouse runs, baseline → final):**
> - Desktop scores went from **69–76 to 84–95** on all five pages.
> - Mobile scores went from **23–46 to 46–76**.
> - Mobile TBT is now **7–657 ms**, down from 369–1,581 ms at baseline and 233–2,178 ms after Round 1.
> - Page weight dropped from **≈4.4 MB to ≈0.65–1.16 MB**, and requests from **159–197 to 23–55**.
> - Mobile LCP dropped from **12–25 s to 4.2–6.4 s**, and CLS is ≤ 0.006 everywhere.
> - Mobile is still **not** at the Core Web Vitals LCP target. The remaining bottleneck is CSS weight and style/layout work, covered in §7.
> - The image optimizations (#14–16) can't be measured locally (§5.4).

---

## 1. How it was measured

- **Lighthouse 12.2.1** (CLI, headless Chrome) with the default **mobile** preset (simulated slow 4G, 4× CPU slowdown) and the **desktop** preset.
- **3 runs per page per form factor.** The tables show the median run by performance score, and the individual scores are listed in brackets.
- Server caches were warmed with two anonymous requests per page before each suite, so the numbers reflect normal anonymous visitors.
- The LCP element was identified separately with Puppeteer (`largest-contentful-paint` entries) because Lighthouse's LCP-element gatherer errored in headless mode.
- The pages tested:

| Key | Page | URL |
|---|---|---|
| home | Homepage | `/` |
| listing | Property listing (city) | `/property/city/bhiwadi` |
| detail | Property detail | `/trehan-heights-sector-94-bhiwadi` |
| search | Search | `/site-search?keys=bhiwadi` |
| login | Login | `/user/login` |

**Important caveats for local measurements**

1. **233 of 281 uploaded files are missing locally.** `sitesbackup.zip` only contains uploads up to June 2026, so most property, banner and gallery images return 404. Local page weight is therefore *under*-stated for images, and the local LCP element is text. In production the LCP will most likely be the hero/banner or the first gallery image.
2. Twig debug is enabled in the local `sites/default/services.yml`, which adds about 736 HTML comments to the homepage. That file is gitignored and local-only.
3. XAMPP serves everything over HTTP/1.1 on localhost, so the network timings are simulated by Lighthouse, not real.

---

## 2. Baseline (before any change)

| Page | Form factor | Score [runs] | FCP | LCP | TBT | CLS | Speed Index | TTFB | Transfer | Requests | DOM nodes |
|---|---|---|---|---|---|---|---|---|---|---|---|
| home | desktop | **72** [56,72,74] | 2.05 s | 2.67 s | 52 ms | 0.000 | 2.66 s | 58 ms | 4,404 KB | 191 | 2,310 |
| home | mobile | **30** [27,30,44] | 10.04 s | 13.30 s | 1,581 ms | 0.000 | 10.04 s | 53 ms | 4,415 KB | 195 | 2,332 |
| listing | desktop | **76** [70,76,77] | 1.87 s | 2.70 s | 0 ms | 0.001 | 1.87 s | 61 ms | 3,967 KB | 166 | 343 |
| listing | mobile | **43** [34,43,46] | 9.11 s | 24.26 s | 369 ms | 0.123 | 9.11 s | 37 ms | 3,967 KB | 166 | 348 |
| detail | desktop | **71** [71,71,75] | 2.34 s | 2.36 s | 0 ms | 0.000 | 4.02 s | 3,442 ms | 4,438 KB | 197 | 730 |
| detail | mobile | **34** [28,34,40] | 8.92 s | 12.12 s | 931 ms | 0.000 | 12.02 s | 4,128 ms | 4,437 KB | 197 | 737 |
| search | desktop | **69** [66,69,69] | 2.05 s | 3.04 s | 0 ms | 0.002 | 2.83 s | 385 ms | 4,171 KB | 174 | 524 |
| search | mobile | **23** [12,23,31] | 9.11 s | 25.13 s | 725 ms | 0.312 | 9.11 s | 223 ms | 4,263 KB | 174 | 535 |
| login | desktop | **71** [65,71,73] | 1.94 s | 3.38 s | 0 ms | 0.001 | 1.94 s | 57 ms | 3,868 KB | 159 | 187 |
| login | mobile | **46** [46,46,51] | 9.76 s | 15.30 s | 409 ms | 0.000 | 9.76 s | 381 ms | 3,868 KB | 159 | 187 |

The homepage on mobile transfers **95 stylesheets (1,055 KB)**, **55 scripts (2,180 KB)** and **7 fonts (644 KB)**, all uncompressed. Main-thread work is 17.7 s, of which 4.8 s is JS boot-up.

Lighthouse's top opportunities, which were the same on every page:

| Opportunity | Estimated saving (mobile) |
|---|---|
| Enable text compression | 4.9–13.0 s · ~2.1–2.4 MB |
| Reduce unused JavaScript | up to 8.9 s · ~1.65 MB |
| Reduce unused CSS | 4.0–4.9 s · ~800 KB |
| Minify CSS | ~1.1 s · ~197 KB |
| Preconnect to required origins | 0.6–0.9 s |
| Server response time (detail page) | 4.1 s |

Real-browser LCP on mobile, without throttling:

| Page | LCP element |
|---|---|
| home | the banner `<h1 class="title">` text (the hero image 404s locally) |
| listing | the first property card title link |
| detail | a breadcrumb `<li>` with the property title |
| search | the first result title link |
| login | the footer e-mail link |

---

## 3. Audit findings, ranked by impact

### 3.1 High impact

| # | Finding | Evidence |
|---|---|---|
| H1 | **No text compression at all.** `mod_deflate` is loaded in XAMPP but has no rules. With aggregation off, Drupal's pre-gzipped aggregates are not used either. | The homepage HTML is sent as 389 KB raw, and `9f4d736d37718fcb.css` as 722 KB raw. |
| H2 | **CSS and JS aggregation are disabled** (`system.performance` `css.preprocess: false` and `js.preprocess: false`), and the tracked `config/sync` has the same values. | 95 CSS and 54–55 JS requests per page. |
| H3 | **About 1.5 MB of dead JavaScript is loaded on every page.** The theme library ships 26 hashed Next.js webpack chunks (`1517-*.js`, `4488-*.js`, `main-app-*.js`, …). Each one only calls `(self.webpackChunk_N_E ||= []).push(...)`, and the webpack runtime (`webpack-*.js`) is commented out in `property.libraries.yml` and referenced nowhere else, so none of this code ever executes. | Lighthouse reports "Reduce unused JavaScript ≈ 1.65 MB". |
| H4 | **Property detail pages bypass the Internal Page Cache.** The property enquiry webform contains a **Math captcha** (`webform.webform.property_contact_form`), and an uncacheable captcha makes the captcha module trigger the page-cache kill switch. Every anonymous visit to a property page is fully rendered in PHP. | `X-Drupal-Cache: UNCACHEABLE (response policy)`, TTFB 3.4–4.1 s. |
| H5 | **Render-blocking third-party CSS.** Two Google Fonts stylesheets load Roboto and Google Sans, which are not used: the body font is `Lexend` and headings use `Manrope`. **Font Awesome is loaded twice** (6.0.0 and 6.5.1). | 2 extra origins on the critical path. |
| H6 | **A 722 KB legacy stylesheet** (`9f4d736d37718fcb.css`, ~37,000 lines including all of Bootstrap) is loaded everywhere, and about 800 KB of CSS is unused per page. | Lighthouse "unused CSS". |

### 3.2 Medium impact

| # | Finding |
|---|---|
| M1 | **Claro (the admin theme) is the front-end base theme**, so about 70 Claro stylesheets are attached on public pages. |
| M2 | **The detail gallery serves the original uploads** (`file_url(...fileuri)`) with no image style or `srcset`. The first, above-the-fold gallery image is `loading="lazy"`, which delays the likely production LCP. |
| M3 | **N+1 loading in `property.theme`.** `property_preprocess_views_view()` and `property_preprocess_views_view_unformatted()` call `$term_storage->load()` once per term, and the first also runs one `COUNT` entity query per term, on every render of the `property` view. |
| M4 | **The homepage DOM is large** (about 2,300–2,470 nodes, 389 KB of HTML). `views-view--property.html.twig` prints `{{ rows }}` twice (two layout variants), and each card links its node about 4 times. |
| M5 | **MySQL is under-provisioned for uncached requests.** `innodb_buffer_pool_size` is 16 MB but the database is 63 MB, and `table_open_cache` is 64 while Drupal has 178 tables. |
| M6 | **`polyfills-*.js` (112 KB) runs on every browser.** Next.js only serves it to legacy browsers (`nomodule`). |
| M7 | **`system.performance` `cache.page.max_age` is 0**, so anonymous pages get `Cache-Control: no-cache, private` and browsers or CDNs cannot cache HTML. |

### 3.3 Low impact or informational

- The database is healthy: all 178 tables are InnoDB, all have primary keys, the largest table is 5.6 MB, and the cache tables are small. No index work is needed.
- Static assets already get `Cache-Control: max-age=31536000` from Drupal's `.htaccess` (`mod_expires`), and keep-alive is on.
- PHP 8.2.4 has OPcache enabled and `memory_limit` is 512M.
- The Views use tag-based caching, and Dynamic Page Cache and BigPipe are enabled.
- **Corrected during Stage 2:** Lexend *is* loaded, through an `@import` at the top of `9f4d736d37718fcb.css`. The baseline audit missed it because it only searched for `@font-face` rules. That import URL contains a literal `&amp;`, so Google returns **only Lexend**. Manrope (headings), Mulish and Poppins never load. This was an existing design bug, **fixed in Round 2 with your approval** (§4.2, #17).
- `.md` files in the docroot were served publicly (`/README.md` returned 200), and that included this report. **Fixed in Round 2** (§4.2, #18): `*.md` now returns 403.

---

## 4. Changes made

Git commit `9736b77` (branch `anil`, clean before the work started) is the backup for every tracked file below. Nothing has been committed.

### 4.1 Round 1 (2026-11-27)

| # | Change | Fixes | Risk | File(s) |
|---|---|---|---|---|
| 1 | **CSS and JS aggregation enabled** (`css.preprocess` and `js.preprocess` set to `true`) and exported to config sync | H2, and gzip for CSS/JS through Drupal's pre-compressed aggregates (H1) | Low | `config/sync/system.performance.yml` (DB updated as well) |
| 2 | **HTML and text compression.** A `mod_deflate` block is added through a Drupal scaffold *append* file, so `composer install` no longer overwrites it. Drupal's `*.css.gz`/`*.js.gz` already set `no-gzip`, so nothing is compressed twice. | H1 | Low | `assets/scaffold/htaccess-append.txt` (new), `composer.json` (`extra.drupal-scaffold.file-mapping` only), `.htaccess` (regenerated by scaffold) |
| 3 | **Stopped loading 27 dead Next.js chunk files** (~1.5 MB). The files stay on disk, and the library comment explains why. | H3 | Low: the code never executed, which the browser checks confirmed | `themes/custom/property/property.libraries.yml` |
| 4 | **`polyfills-*.js` loads with `nomodule` and `preprocess: false`**, so modern browsers skip it | M6 | Low | `property.libraries.yml` |
| 5 | **Removed the duplicate Font Awesome 6.0.0** (6.5.1 is a superset and stays) | H5 | Low | `property.libraries.yml` |
| 6 | **Removed the two Google Fonts `<link>`s** (Roboto, Google Sans), which nothing renders | H5 | Low: rendered markup is identical (§6) | `property.libraries.yml` |
| 7 | **`preconnect` hints** for `cdn.jsdelivr.net` and `cdnjs.cloudflare.com` (plain and CORS) | Lighthouse "preconnect" opportunity | Low | `property.theme` (`property_page_attachments_alter()`) |
| 8 | **First detail-gallery image is eager-loaded with `fetchpriority="high"`** instead of `loading="lazy"`. The other gallery images stay lazy. | Part of M2 (likely production LCP) | Low | `templates/layout/node--luxury_listings.html.twig` |
| 9 | **Removed the N+1 queries in theme preprocess.** Terms load once per request with `loadMultiple()`, and the per-term counts are computed once per request with the same query as before. The template variables are unchanged. | M3 | Low: output is byte-identical (§6) | `property.theme` (`_property_vocabulary_terms()`, `_property_term_counts()`) |

### 4.2 Round 2 (2026-11-28): the open items you approved

| # | Change | Fixes | Risk | File(s) |
|---|---|---|---|---|
| 10 | **Off-screen Swiper sliders initialise only when within 300 px of the viewport** (`IntersectionObserver`), for `.property`, `.together` and `.mobile-test`. Each still gets the same config. Sliders that are `display:none` on desktop no longer start at all, and before they were invisible anyway. `.searching` is unchanged (it has its own resize logic). `.mobile-search` is deliberately **not** lazy, because the theme CSS keeps it hidden until Swiper initialises it. | Mobile TBT / main-thread work (§7.1) | Low–moderate: autoplay now starts when a slider scrolls into view, not at page load | `themes/custom/property/js/custom.js` (`propertyLazySwiper()`) |
| 11 | **Google Tag loads after `load` and idle.** A copy of google_tag 2.0.9's `gtag.js` is used, identical except that the `googletagmanager.com/gtag/js` injection is deferred. All `gtag()` calls (consent, config, events) still queue immediately in `dataLayer` with their original timestamps. Swapped in via `hook_library_info_alter()`, and the module is not patched. | TBT | Low–moderate: visitors who leave before the page finishes loading are not counted. Re-check the file when google_tag is updated. | `themes/custom/property/js/gtag-deferred.js` (new), `property.theme` (`property_library_info_alter()`) |
| 12 | **Homepage hero preloaded** with `<link rel="preload" as="image" fetchpriority="high">`, on the front page only (with a `url.path.is_front` cache context) | Homepage LCP: A/B measured, §5.3 | Low | `property.theme` |
| 13 | **Hero CSS URL made relative to the stylesheet** (it was root-absolute `/sites/...`, which broke in subdirectory installs such as `localhost/Property/`). Drupal's aggregator rewrites it to the correct base path. Production at a domain root renders exactly as before. | Correctness, and a precondition for #12 | Low | `themes/custom/property/css/custom.css` |
| 14 | **Two new scale-only WebP image styles**, with no crop and no upscale, so aspect ratio never changes: `property_card` (1080 px wide) and `property_gallery` (1680 px wide). The sizes come from the measured largest rendered slot × device pixel ratio: cards need up to **1,029 px** (375 px phone @3×) and the gallery up to **1,664 px** (1440 px @2×). | M2, image weight | Low | `config/sync/image.style.property_card.yml`, `config/sync/image.style.property_gallery.yml` (new) |
| 15 | **Card images in 7 views switched from `webp_no_class` (full-size original) to `property_card`**: dream_apartment, flats, house, property, property_details, property_location, trading. Each config diff is exactly 2 lines (formatter style and its dependency). The testimonial view (200 px avatars) is unchanged. | M2 | Low | `config/sync/views.view.*.yml` (7 files) |
| 16 | **Detail gallery `<img>` tags use `srcset`** (`property_card` 1080w and `property_gallery` 1680w) with `sizes="(max-width: 991px) 100vw, 832px"`, falling back to the original if a style can't be applied. **The Fancybox lightbox still opens the full-resolution originals.** Search-result cards use `property_card` the same way. | M2 | Low | `node--luxury_listings.html.twig`, `views-view-unformatted--site_search.html.twig` |
| 17 | **Google Fonts `&amp;` bug fixed**, as you approved. The import URL now really requests Lexend, Manrope, Mulish and Poppins with `display=swap`, which was the author's original intent. Headings now render in Manrope wherever the CSS uses it, so this is a **visible change**. The URL change is exactly `&amp;` → `&`. | Design bug (§3.3), and `font-display: swap` for every family | Visible change (approved) | `themes/custom/property/css/9f4d736d37718fcb.css` (1 line) |
| 18 | **Markdown files are no longer served** (`*.md` returns 403, including this report and `README.md`). This is part of the same scaffold append as #2. | §7 item "report web-accessible" | Low | `assets/scaffold/htaccess-append.txt`, `.htaccess` |

**Not changed (by decision or pending approval):**
- **MySQL tuning** (recommendation only, §9). It would mean editing XAMPP's global `my.cnf`, which affects other local databases.
- **The Math captcha on the property enquiry form** was kept, so detail pages still bypass the page cache (§7.2).
- **No module was installed, removed or upgraded.** No content or data tables were modified, apart from config rows (`system.performance`, 7 views, 2 new image styles) and normal cache, session and watchdog writes.
- **`cache.page.max_age` is still 0** (see §9, item 6).

**Local-only tooling (nothing installed system-wide):** Node 20.18.1, Lighthouse 12.2.1 and Puppeteer were placed in a scratch directory, outside the project.

---

## 5. Before vs after

Each cell is the median of 3 Lighthouse runs (the same pages, presets and method as §1).
- **Before:** baseline (§2).
- **Round 1:** after changes 1–9.
- **Final:** after all changes 1–18.

The Final run is the first in which the homepage hero image and all four intended font families actually load locally. The page does more legitimate work than in Round 1, so some Round 1 → Final differences on home are expected and are not regressions.

### 5.1 Summary

| Metric | Page | Before (desktop / mobile) | Round 1 | **Final** |
|---|---|---|---|---|
| **Lighthouse performance** | home | 72 / 30 | 93 / 56 | **89 / 46** |
| | listing | 76 / 43 | 93 / 40 | **95 / 52** |
| | detail | 71 / 34 | 88 / 54 | **84 / 62** |
| | search | 69 / 23 | 94 / 48 | **90 / 49** |
| | login | 71 / 46 | 95 / 70 | **94 / 76** ¹ |
| **Mobile TBT** | home | 1,581 ms | 2,178 ms | **657 ms** |
| | listing | 369 ms | 1,932 ms | **617 ms** |
| | detail | 931 ms | 678 ms | **407 ms** |
| | search | 725 ms | 750 ms | **534 ms** |
| | login | 409 ms | 233 ms | **7 ms** |
| **Mobile LCP** | home | 13.30 s | 3.52 s ² | **6.07 s** ² |
| | listing | 24.26 s | 5.75 s | **5.84 s** |
| | detail | 12.12 s | 4.54 s | **4.17 s** |
| | search | 25.13 s | 6.06 s | **6.41 s** |
| **Mobile FCP** | home | 10.04 s | 3.22 s | **5.02 s** ² |
| **CLS (max of all pages)** | | 0.312 | 0.123 | **0.006** |
| **Total transfer (mobile)** | home | 4,415 KB | 1,076 KB | **1,160 KB** ² |
| | detail | 4,437 KB | 1,136 KB | **1,023 KB** |
| **HTTP requests (mobile)** | home | 195 | 59 | **53** |
| | detail | 197 | 47 | **47** |

¹ One of the 3 login-mobile runs failed (Lighthouse error), so that value is the median of 2.

² On the homepage, the Round 1 numbers were measured while the hero image 404'd locally, so the LCP element was the `<h1>` text. In the Final run the 85 KB hero background loads, so it becomes the real LCP element, and the extra transfer is the hero plus the fonts. The Final numbers are the realistic ones for production.

### 5.2 All pages and form factors (Final)

| Page | Form factor | Score [runs] | FCP | LCP | TBT | CLS | SI | TTFB | Transfer | Requests |
|---|---|---|---|---|---|---|---|---|---|---|
| home | desktop | 89 [81,89,90] | 1.31 s | 1.53 s | 0 ms | 0.003 | 1.63 s | 40 ms | 1,149 KB | 55 |
| home | mobile | 46 [38,46,49] | 5.02 s | 6.07 s | 657 ms | 0.000 | 6.59 s | 434 ms | 1,160 KB | 53 |
| listing | desktop | 95 [93,95,98] | 0.91 s | 0.95 s | 26 ms | 0.002 | 1.81 s | 36 ms | 926 KB | 31 |
| listing | mobile | 52 [42,52,63] | 4.14 s | 5.84 s | 617 ms | 0.000 | 4.45 s | 229 ms | 926 KB | 31 |
| detail | desktop | 84 [78,84,94] | 1.36 s | 1.64 s | 50 ms | 0.006 | 2.76 s | 1,820 ms | 1,021 KB | 47 |
| detail | mobile | 62 [60,62,63] | 4.08 s | 4.17 s | 407 ms | 0.000 | 7.06 s | 1,929 ms | 1,023 KB | 47 |
| search | desktop | 90 [78,90,94] | 1.41 s | 1.41 s | 0 ms | 0.003 | 1.41 s | 318 ms | 962 KB | 39 |
| search | mobile | 49 [45,49,54] | 4.61 s | 6.41 s | 534 ms | 0.000 | 6.23 s | 195 ms | 964 KB | 39 |
| login | desktop | 94 [94,94,94] | 1.17 s | 1.21 s | 0 ms | 0.001 | 1.17 s | 335 ms | 849 KB | 26 |
| login | mobile | 76 [71,76] | 3.82 s | 4.35 s | 7 ms | 0.000 | 3.82 s | 41 ms | 653 KB | 23 |

**About the measurements:** with identical code, individual runs of one page vary by up to about 10–20 points on mobile (see the bracketed runs), because Lighthouse's 4× CPU throttle amplifies local machine load. Desktop scores are stable at 84–95. Detail-page TTFB (1.8–1.9 s) is high because those pages still can't be page-cached (§7.2).

### 5.3 Targeted measurements

| Measurement | Result |
|---|---|
| **Hero preload A/B** (home mobile, 3 runs each) | With the preload: FCP 5.02 s, **LCP 6.07 s**. Without it: FCP 4.49 s, **LCP 7.70 s**. The preload costs about 0.5 s of FCP, which is within run noise, and saves about **1.6 s of LCP**, so it was kept. |
| **Main-thread work, listing mobile** (Round 1 → Final) | Script evaluation **3,187 ms → 710 ms**, long tasks **20 → 6**, Swiper cost **3,075 ms → 532 ms** |
| **Main-thread work, home mobile** (Round 1 → Final) | Style & layout 3,555 → 2,088 ms, Swiper 2,491 → 1,512 ms, long tasks 15 → 15 |
| **Google Tag timing** (real Chrome) | `gtag/js` is requested **after** the `load` event (about 2.1 s after it on mobile home), and `dataLayer` still contains `js`, `set` and `config` from page start |

### 5.4 Image changes cannot be measured locally

XAMPP's bundled GD has **no WebP support** (`gd_info()['WebP Support'] = false`). Locally, every WebP-converting style fails, including the site's own pre-existing `webp_no_class`, `wide`, `large`, `medium` and `thumbnail`. On top of that, 99 of the property photos are missing locally. So the card and gallery byte savings from #14–16 **are not in the numbers above**.

The environment the backup came from *does* support WebP: `sitesbackup.zip` contains **71 WebP derivatives generated in May 2026** (`RIFF … Web/P image`). Verify after deploying (§9, item 10).

---

## 6. Regression testing

| Check | Result |
|---|---|
| **Round 1:** rendered body HTML before vs after, for home, both listings, detail, search and login. Asset tags, Twig debug comments and per-request tokens were stripped first. | **Identical on 5 of 6 pages.** On detail, the only differences are the intended first-image attributes and the per-request captcha values. |
| Real Chrome (Puppeteer), mobile and desktop, all 5 pages, **after Round 2**: `Drupal`/`jQuery`, number of `Drupal.behaviors`, Fancybox, Bootstrap and Swiper libraries, **page height** | **Unchanged vs the baseline on all 10 combinations** |
| **Swiper instances**, real Chrome, before and after scrolling the page (`element.swiper`, slide count, autoplay running) | **Home mobile:** `.searching` is initialised at load as before, and `.property` (6 slides), `.together` (6) and `.mobile-test` (12) initialise on scroll with autoplay running. **Home desktop:** `.together` initialises on scroll, and the hidden `.property`/`.mobile-test` don't start (they were invisible before too). **Listing, detail and search on mobile:** `.mobile-search` is initialised at load with autoplay (4, 6 and 10 slides), the same as the baseline. |
| **Regression found and fixed:** the first version of #10 also lazy-loaded `.mobile-search`. That container is hidden until Swiper initialises it, so it never appeared on mobile listing, detail and search pages. It was reverted to eager initialisation and re-verified (row above). | Fixed |
| Browser console errors, excluding 404/500 image errors caused by missing uploads and the missing local WebP support | **0** |
| Logged-in admin: `/`, a detail page, `/admin/content`, `/node/12/edit`, `/node/add/luxury_listings`, the Views UI, the status report, the performance settings, `/form/property-contact-form` | All return **200** with no errors, and none are page-cached (`UNCACHEABLE`, `private`) |
| `config/sync` vs database | **No differences** (`drush config:status`) |
| PHP error log since the changes | **0 new errors** caused by these changes (see the note below) |
| `settings.php`, `config/sync/*.yml` and `*.md` over HTTP | **403**. `robots.txt` is still 200. |

Notes on local-only errors that are not caused by these changes:
- **Image-style admin pages return 500.** `/admin/config/media/image-styles/manage/{style}` gives 500 (`DivisionByZeroError` in `image.admin.inc`) for **every** WebP-converting style, including the pre-existing `wide` and `webp_no_class`. The preview can't be generated without WebP support in GD. `property_thumbnail` (no WebP conversion) works.
- **`public://xmlsitemap does not exist or is not writable`** comes from the missing local upload directories.

**Not tested:** submitting forms, because that would create webform submissions, users or nodes in `real_state_mm`.

---

## 7. Remaining issues

1. **Mobile scores are still below the Core Web Vitals targets** (LCP 4.2–6.4 s with simulated slow 4G). TBT is now 0.4–0.7 s. What's left:
   - **Style & layout (~2.1 s on home mobile).** The 722 KB `9f4d736d37718fcb.css` (~98 KB gzipped) contains all of Bootstrap and many unused rules, on top of a ~2,270-node homepage DOM and about 70 Claro stylesheets (aggregated).
   - **Render-blocking chain:** the Lexend/Manrope `@import` sits inside the big stylesheet, so fonts are discovered late.
   - **Swiper** (1.5 s on home mobile) and Font Awesome (~270 KB of woff2).
2. **Property detail pages bypass the page cache** because of the Math captcha (TTFB 1.8–1.9 s in the Final run). A cache-friendly alternative is reCAPTCHA v3 (already installed, needs site keys) or Honeypot. Either is a spam-protection decision for the team.
3. **The image savings (#14–16) are unmeasured** until they run on an environment with WebP support and the real uploads (§5.4).
4. **233 of 281 uploads are missing locally.**

---

## 8. Prioritized future improvements

| Priority | Item | Expected impact | Effort / risk |
|---|---|---|---|
| 1 | Replace the Math captcha on `property_contact_form` with a cache-compatible method (reCAPTCHA v3 with keys, or Honeypot), so detail pages become page-cacheable | Detail TTFB from about 1.8–4 s to about 50 ms | Low effort; anti-spam decision |
| 2 | Verify #14–16 on staging or production (§9, item 10), then measure the image savings with Lighthouse there | Confirms the image work | Low |
| 3 | Trim `9f4d736d37718fcb.css`: remove the duplicated Bootstrap and unused rules (about 125 KB unused per page) | Style & layout time, FCP and LCP | Medium–high; needs visual regression testing |
| 4 | Move the Google Fonts `@import` to a `<link>` in `<head>` (with `preconnect` to `fonts.gstatic.com`), or self-host the four families. Consider trimming Poppins's 18 weights to the ones used. | Earlier font discovery, FCP | Low–medium |
| 5 | Stop using Claro (admin theme) as the front-end base theme, for example switch to `stable9` and copy only the templates you need | About 70 fewer stylesheets in aggregates, smaller CSS | High; needs visual regression testing |
| 6 | Subset or replace Font Awesome (~270 KB of woff2) with an SVG sprite of the icons actually used | About 250 KB less on mobile | Medium |
| 7 | Render `views-view--property` rows once instead of twice (CSS-responsive layout) | Smaller homepage DOM and HTML | Medium; markup and CSS change |
| 8 | Fix XAMPP locally to match production: a PHP build with GD WebP support (or Imagick) | Lets image styles be tested locally | Low |

---

## 9. Production hosting recommendations

> These recommendations are now implemented as files and a full deployment guide in **`docs/PRODUCTION-HOSTING.md`** (2026-11-28): settings layering, server config examples, the deploy script and a verification checklist. `composer.lock` is now committed. The list below is kept for reference.

1. **PHP 8.3** (the dump was produced on 8.3.29, and drush 13 requires it), with OPcache enabled, `opcache.validate_timestamps=0` (reset it on deploy), `opcache.memory_consumption=256`, and `realpath_cache_size=4096K`.
2. **MySQL/MariaDB:** `innodb_buffer_pool_size` of at least 256M (the DB is 63 MB), `table_open_cache` of at least 400, and the slow query log on with `long_query_time=1`. Local XAMPP has 16M and 64, which were left unchanged by decision.
3. **HTTP/2 or HTTP/3 with TLS.** Enable Brotli if available. Gzip now ships in `.htaccess`, so keep the scaffold append in `composer.json`.
4. **A CDN or reverse proxy** (Cloudflare, Fastly, Varnish) in front of anonymous traffic. Drupal's cache tags keep it correct, and authenticated responses are already `private`.
5. **Redis or Memcached** for Drupal cache bins, to cut database load on cache misses.
6. **Set `system.performance` `cache.page.max_age`** (for example 900–3600 s) on production only, so browsers and CDNs can cache anonymous HTML. Drupal only sends public caching headers for anonymous, cacheable responses. It is left at 0 here to keep local development predictable.
7. **Keep aggregation enabled in production.** To debug CSS/JS locally, override it in `sites/default/settings.local.php` (gitignored) rather than changing `config/sync`:
   ```php
   $config['system.performance']['css']['preprocess'] = FALSE;
   $config['system.performance']['js']['preprocess'] = FALSE;
   ```
8. **Turn off Twig debug** (`sites/default/services.yml`) everywhere except local development.
9. **Commit `composer.lock`** so every environment installs identical versions, and apply the pending core and contrib security updates (core 10.6.23 and others) as a separate, tested task.
10. **After deploying #14–16, do this 1-minute check:**
    - Open a property page and confirm that the gallery and card `<img>` URLs under `/sites/default/files/styles/property_card/…` and `…/property_gallery/…` return **200 `image/webp`**.
    - Confirm that the lightbox still opens the original image.
    - Confirm that `/admin/config/media/image-styles/manage/property_card` opens.

    If the server's PHP lacks WebP support in GD (`php -r 'var_dump(gd_info()["WebP Support"]);'`), the derivatives will fail. In that case, enable WebP in GD (or install Imagick) before deploying. The site's existing `webp_no_class` cards depend on this too.
11. **After deploying #17**, review the headings visually: Manrope, Mulish and Poppins now load as the theme CSS intended.
