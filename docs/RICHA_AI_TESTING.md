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

## Chat (Phase 3), local, 9 December 2026, real OpenAI calls

### Choosing the model

The same questions went to each model through `ChatService`: the 6 from the brief, plus RERA/guaranteed returns, "are you a person?", and a Hindi question. The instructions were improved between rounds:
- Richa uses feminine Hindi forms and addresses visitors neutrally;
- she shows options first, then asks;
- she only offers what her tools can do;
- the language is detected in code.

| Model | Average time | Result |
|---|---|---|
| gpt-4.1-mini | 2.8–3.6 s | Good. Once answered Hinglish in Devanagari; repeated RERA on every line; stated listing claims as fact |
| gpt-5-mini, minimal reasoning | 3.6–6.3 s | Honest. Mixed languages; once offered to find "school names and distances", which it can't |
| gpt-5-mini, low reasoning | 8.4 s (up to 19 s) | Best answers, too slow for chat |
| gpt-5.4-mini | 3.4 s | Good. Answered a Hindi question in Hinglish |
| **gpt-4.1** | **2.7 s** | **Chosen.** Right language every time (pure English, proper Devanagari), neutral address, "the listing says…", short lists with links |

### End to end (HTTP API and Chrome)

| Test | Result |
|---|---|
| No client header / other site / GET / no consent | 400 / 403 / 405 / 400 |
| Fake conversation / wrong token / 1001 characters | 404 / 404 / 400 |
| Burst limit (6 a minute) | 429 on the 7th message within a minute: seen for real |
| Daily cap reached (simulated) | 503 "Richa is resting for today…", no AI call |
| "Compare two properties in Bhiwadi" → "Compare the first two" | Lists 4 Bhiwadi listings; follow-up calls compare_properties for Trehan Heights and Krish Icon |
| Language menu set to हिंदी, English question | Answer in Hindi |
| Phone number and email typed | Richa doesn't take them, points to Call/WhatsApp/form; stored as `[phone]` / `[email]` |
| Hindi text in the database | Stored correctly (utf8mb4) |
| Widget, desktop 1280 and phone 390 | Button clear of WhatsApp/Call and of the phone action bar; notice; 4 suggestions; answers with cards; full screen on phone; no sideways scroll |
| `<img onerror>` and `javascript:` link typed | Shown as text; no image, link or alert |
| Chat survives moving to another page | Yes (sessionStorage) |
| Esc | Closes from anywhere (fixed after the first test) |
| Browser errors | None from Richa. The 404s are local copies missing uploaded images; the same image loads on the live site |
| Retention purge | Runs; nothing older than 90 days |

Automated: **48 passed, 0 failed** (masking cases added).

**Not tested:** real visitors on the live site; behaviour with many people at once; production PHP time limits on slow AI answers (longest seen locally was 19 s, with a slow model).

## Leads and site visits (Phase 4), local, 10 December 2026

| Test | Result |
|---|---|
| "I want to visit Nidhivan Plots this Sunday morning" | Form: Nidhivan, Sun 13 Dec 2026, Morning; Richa asks for name and mobile in the form |
| Bad mobile / no consent / unknown draft / name `<b>` | 400 with field messages |
| Valid send | Lead saved on `property_contact_form`, linked to the listing (node 23). Attribution kept ("google / organic"; in the browser test "facebook / paid-or-social" with fbclid). Office email sent ("Property enquiry: Nidhivan … (google / organic)") |
| Same draft sent twice | Second refused (draft used) |
| Same visit, same mobile ("98765 43210" vs "+91 98765 43210") | Duplicate. A different date is a new lead; an enquiry about the same listing is a new lead |
| Past date / visit without property / unknown or sold listing | Refused, with instructions for Richa |
| Phone number in the note | Masked |
| "team se call karwa do" (general) | Form without property; requirement in the note |
| Named project while the chat was about another city | Found by name (Nidhivan = Tapukara) |
| "Call me about Krish Icon" ×3, Hinglish visit, Hindi "कॉल चाहिए" | Form every time (5/5); search first, correct listing id |
| Browser, phone size | Form checks name, mobile and consent before sending; "✓ Sent" and thank-you; no JS errors |
| GA4 (real gtag, Google blocked) | One `generate_lead` (lead_source `richa_chat`) |
| Leads page | "Site visit requested: Tue 15 Dec 2026, Evening (4–7pm) · Via Richa chat"; CSV still 23 columns |
| Privacy policy script | Updates the chat section; second run does nothing |

Bugs found and fixed while testing:
- the lead limit counted typos;
- Richa said "I'm arranging a call" without the form;
- a named project was searched only in the current city;
- a guessed listing id with no retry;
- "I've sent your request" before the visitor had sent anything;
- an invented visit time.

Automated: **58 passed, 0 failed** (contact-intent cases added).

## Admin chat pages (Phase 7), local, 10 December 2026

Test chats were created directly (no AI): normal, with a lead (through the real lead service), failed answer, Hindi, script tag with a phone number, and opened only.

| Test | Result |
|---|---|
| Visitor opens list / chat / delete | 403 / 403 / 403 |
| Totals | 5 chats (opened-only excluded), 1 lead (20%), 1 failed answer, AI answers today |
| Filters | "Only chats with a lead" → 1; search "Krish" → 1; search "%" doesn't match everything |
| Chat with lead | Question → searched listings → showed form (site visit 13 Dec, morning) → lead saved (88) → thank-you; link to the lead |
| Script tag typed by visitor | Shown escaped (`&lt;script&gt;`), never as markup; phone shown as [phone] |
| Failed answer | Marked "AI failed (provider_error)" |
| Unknown chat | 404 |
| Delete chat | Confirmation (lead kept) → chat and messages deleted, logged with user |
| Leads page | "Via Richa chat" links to the chat |
| Roles | Only administrator has "View Richa chats" |

Automated: 58 passed, 0 failed.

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
