# Richa AI: testing

## Automated

PHPUnit isn't installed in this project (no dev Composer packages). The parser tests exist in two forms that share one set of cases (`tests/fixtures/parser-cases.php`):

| Runner | Command |
|---|---|
| Without PHPUnit (works now) | `vendor/bin/drush php:script modules/custom/heaven_gold_richa_ai/tests/run-parser-tests.php` |
| PHPUnit (when dev packages are installed) | `vendor/bin/phpunit -c core modules/custom/heaven_gold_richa_ai/tests/src/Unit` |

The 33 cases cover:
- the 6 sample conversations from the brief
- Hindi (Devanagari) and Hinglish messages
- budget ranges, minimums and maximums in lakh and crore
- plot sizes in gaj, sq yd and sq ft, and bedrooms
- that nothing is guessed from messages that don't mention a filter
- every size and price format found in the 14 listings

The runner was also checked against two deliberately wrong expectations, and it reported both.

**Result, 8 December 2026: 33 passed, 0 failed.**

## Manual API checks (local, 8 December 2026)

| Test | Result |
|---|---|
| "Mujhe Tapukara mein plot chahiye" | 4 Tapukara plots (Nidhivan, Navjeevan, Krish Seasons, Ekta Enclave) |
| "Show properties under 30 lakh" | Nidhivan (from ₹8 lakh), Navjeevan (₹22 lakh), Trehan Heights (₹26 lakh). Krish Icon (₹31.31 lakh) correctly excluded |
| "100 gaj plot ka price kya hai?" | 5 plots, each with indicative price for 100 sq yd (Nidhivan ₹16 lakh … Shyam Villas ₹67 lakh) |
| Brief example: Tapukara, 100 gaj, budget 20 lakh | Only Nidhivan, indicative ₹16 lakh |
| "Compare two properties in Bhiwadi" | Bhiwadi listings (comparison itself is Phase 3) |
| Hindi "तपूकड़ा में प्लॉट" | Same 4 Tapukara plots |
| Project names: "nidhivan", "krish icon", "krish projects", "HFL presidency" | 1, 1, 3 (all Krish), 2 |
| Unknown city/state/type ("mumbai", "punjab", "castle") | 0 results, reported in `unmatched` |
| Listing marked sold (temporarily, local) | Detail 404, search by name 0 results; restored afterwards |
| Non-listing node, unpublished guide, missing id | 404 |
| Visitor while switched off | 403 |
| Admin while switched off | 200 (testing) |
| Settings page as visitor / admin | 403 / 200 |
| Public pages (home, city, listing, contact, guides) | Unchanged, 200 |

## Retrieval (RAG), local, 8 December 2026

Automated: chunking (headings, ✅ bullets, script removal, 300 words → 3 overlapping passages), tokens and stemming, vector storage and similarity. With the parser cases: **39 passed, 0 failed**.

| Test | Result |
|---|---|
| Index build | 166 passages from 22 pages; draft guides and the front page left out |
| "Is there a school or college near Nidhivan?" | Nidhivan FAQ: "Government schools, girls college, hospitals…" |
| "Do you share my phone number with others?" | Privacy Policy, "What we collect" |
| "Who is Heaven Gold Real Estate?" | About Us |
| "Which projects are near the Honda plant?" | "property near Honda plant Bhiwadi" page, then Ekta Enclave |
| Hindi "स्कूल पास में है?" without key | No passages: expected, needs embeddings |
| Unpublish About Us / republish (local) | Its 4 passages removed from answers at once, back on republish |
| Links in answers | Live URL of the page (correct domain), not the stored one |
| Embeddings with a **simulated** OpenAI API (Guzzle mock, nothing sent) | 166 passages in 3 batches of ≤ 64; key sent in header; re-index of unchanged text → 0 new calls; hybrid mode used |
| Provider error (simulated HTTP 401) | Falls back to keyword search; log shows only "embeddings failed: HTTP 401" |
| Settings page "Rebuild index now" | Works; says embeddings skipped (no key) |

### With the real OpenAI key (text-embedding-3-small), 9 December 2026

All 166 passages were embedded.

| Question | Best similarity | Top result |
|---|---|---|
| "What facilities are near Nidhivan?" | 0.60 | Nidhivan FAQ "What facilities are available nearby?" |
| "Nidhivan mein kaunsi facilities hain?" (Hinglish) | 0.60 | Same |
| "निधिवन में कौन सी सुविधाएं हैं?" (Hindi, **as typed**) | **0.17**: no better than unrelated passages (median 0.10) | Wrong |
| Same Hindi, romanised first ("nidhivan mein kaun si suvidhaen hain?") | 0.38 | Nidhivan FAQ: correct |
| "कृष आइकॉन रेडी टू मूव है?" romanised | 0.36 | Krish Icon "Is Krish Icon ready to move?": correct |
| "होंडा प्लांट के पास घर" romanised | 0.45 | "property near Honda plant Bhiwadi": correct |
| "क्या मेरा नंबर किसी और को दिया जाएगा?" romanised | 0.24 | Wrong ("नंबर" → "nanbar") |
| "kya mera number kisi aur ko diya jayega?" (Hinglish) | hybrid | Privacy Policy: correct |

Conclusion: Devanagari is romanised before search (`Service\Transliterator`). That fixes 3 of 4 Hindi questions, at no cost. For the rest, the chat (Phase 3) will pass the knowledge tool an English version of the question.

Admin test page `/admin/config/heaven-gold/richa-ai/test` (permission "Administer Richa AI"; visitors get 403) was checked with:
- typed questions;
- example buttons, including Hindi: mode hybrid, 3 Nidhivan FAQ passages;
- a source filter (Terms and privacy);
- a `<script>` typed into the question, which is shown as text, not run.

No error messages appeared. Automated tests: **43 passed, 0 failed** (with transliteration cases).

## Still to test (later phases)

Chat:
- tool-argument validation
- AI provider failures and timeouts
- rate limiting
- consent and retention

Leads:
- lead creation and duplicate detection
- site-visit requests
- unauthorised access to admin conversation views
