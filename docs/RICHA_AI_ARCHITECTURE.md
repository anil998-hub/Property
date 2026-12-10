# Richa AI: architecture

Module: `modules/custom/heaven_gold_richa_ai` (machine name `heaven_gold_richa_ai`). Depends on node, taxonomy, image, hg_leads.

**Current scope (owner decision, December 2026): text chat only.** Voice and the talking avatar come later.

## Phases

| Phase | Content | Status |
|---|---|---|
| 0 | Discovery (`RICHA_AI_DISCOVERY.md`) | Done |
| 1 | Module, settings page, permissions, requirements check | Done (local) |
| 2 | Property search service + public read-only API | Done (local) |
| 3 | Chat: OpenAI service, tool calling, widget, rate limiting | Done (local). Photo file still to add |
| 4 | Leads and site-visit requests via the existing enquiry form | Done (local) |
| 5 | Voice | Deferred |
| 6 | Talking avatar | Deferred |
| 7 | Admin conversation view, analytics, hardening | Chat pages done (local); hardening ongoing |

## Components

```
Visitor ──> (Phase 3) richa-widget.js ──POST /api/richa/chat──> ChatController
                                                                  │
                                         ConversationService ─────┤ (history, consent, retention)
                                                                  │
                                         OpenAiService ───────────┤ server-side HTTPS, key from settings.php
                                              │ tool calls        │
                                              ▼                   │
             ToolRegistry: search_properties ─────> PropertySearchService ──> luxury_listings (published, unsold, access-checked)
                           get_property_details ──> PropertySearchService::getDetails (incl. FAQ)
                           compare_properties ───> PropertySearchService (2–3 nids)
                           create_property_lead ─> webform property_contact_form submission (Phase 4)
                           request_site_visit ──> same, with requested date/time (Phase 4)
                           transfer_to_sales_team > phone / WhatsApp links
```

### Built so far

| Class / file | Role |
|---|---|
| `Service\QueryParser` | Reads filters and language from a message (English, Hindi, Hinglish). Deterministic. Never guesses missing values |
| `Service\ListingTextParser` | Turns size and price text into numbers ("50,100,150 sq Yard", "16K / Sq Yard", "69-72 Lakh"). Flags unclear sizes |
| `Service\PropertySearchService` | The only source of property facts: filters, project-name matching, details + FAQ, indicative price for a requested plot size |
| `Controller\PropertyApiController` | `GET /api/richa/properties`, `GET /api/richa/properties/{id}` |
| `Form\RichaSettingsForm` | Configuration » Heaven Gold » Richa AI |
| `heaven_gold_richa_ai.install` | Grants "use richa ai assistant" to visitors; Status report line (key set? switched on?) |

## Chat (Phase 3)

| Class / file | Role |
|---|---|
| `Controller\ChatController` | `POST /api/richa/chat/start` (after the visitor accepts the notice) and `POST /api/richa/chat` |
| `Service\ChatService` | One turn: system prompt + last 12 messages + visitor message → OpenAI Chat Completions with tools; up to 4 tool rounds. Detects the message language and tells the model which one to answer in. Safe fallback text on any provider error |
| `Service\RichaTools` | Strict tool schemas, re-validated in PHP: `search_properties`, `get_property_details`, `compare_properties`, `search_knowledge`, `contact_sales`. Returns compact facts for the model and cards for the window. Remembers listing ids for follow-ups ("compare the first two") |
| `Service\ConversationStore` | Tables `richa_conversation` and `richa_message`; random conversation id plus secret token (only its hash is stored); phone numbers and emails masked; purge after `chat.retention_days` (cron) |
| `js/richa-widget.js`, `css/richa-widget.css` | Floating button above the WhatsApp/Call circles (above the action bar on phone listing pages). Notice and consent, language menu, suggestions, property cards, Call/WhatsApp, new chat. Full screen on phones. All server text escaped; only links to this site, WhatsApp or `tel:` |
| `heaven_gold_richa_ai_page_attachments()` | Adds the window to public pages when Richa is switched on. While off, only administrators see it, so it can be tested on the live site |

Model: configurable. It was chosen by testing 6 models on the same questions (see `RICHA_AI_TESTING.md`): **gpt-4.1**, average 2.7 s, best language and honesty. Voice and avatar are deferred.

## Leads and site visits (Phase 4)

Two steps, so the AI can never send a lead on its own, and contact details never go to the AI provider:

1. **Prepare (AI):** the tool `prepare_enquiry` gets `kind` (enquiry / site_visit), `property_id` (must come from a search), `preferred_date` (today to +60 days), `preferred_time` (morning / afternoon / evening, only if said), `timeline` and a short `note`. `RichaLeadService::prepare()` validates it and keeps a draft for 30 minutes (key/value store `heaven_gold_richa_ai.lead_drafts`).
2. **Send (visitor):** the chat window shows a form for name and mobile, with a consent tick box. `POST /api/richa/leads` → `RichaLeadService::submit()`:
   - validates the name, the Indian mobile number (same pattern as the enquiry forms) and the draft;
   - saves a `property_contact_form` submission: full_name, mobile_number, property_id/title, timeline, page_url, plus the visitor's original source (lead_source, UTM, gclid/fbclid, landing page from `hg_attribution_v1`). The message starts "Sent from the Richa AI chat." and, for a visit, "SITE VISIT REQUEST (pending confirmation): <date>, <time>.";
   - the listing's vendor routing, the office email, `/admin/leads` and its statuses then work unchanged. A visit stays **New** until the team sets **Visit booked**.

Details:
- **Duplicates:** the same mobile (last 10 digits), the same property and the same request within 24 hours are not sent again. A different visit date is a new lead.
- **Rate limit:** 5 sent leads an hour per IP. Typos don't count.
- **GA4:** the chat window sends `generate_lead` (lead_source `richa_chat`) once. `hg_leads` skips its queued event for these submissions (`drupal_static('hg_leads_skip_ga_event')`).
- **Safety net:** `ChatService::CONTACT_INTENT` (call me, visit, team se call karwa do, कॉल, विजिट…). If the visitor asks to be contacted and the model ends without a form, one extra round forces `prepare_enquiry`.
- **Leads page:** shows "Site visit requested: <date>" and "Via Richa chat" under the property (`hg_leads` LeadsReport / LeadsManageForm).

## Admin: Richa chats (Phase 7)

| Page | Purpose |
|---|---|
| `/admin/reports/richa` (Reports » Richa chats; also the "Chats" tab) | Totals for the period: chats with a visitor message, visitor messages, leads from chat and conversion %, failed answers, AI answers today / daily cap. Filters: period (7 / 30 days / all), words the visitor wrote, only chats with a lead. List: start time, language, first question (link), messages, page, result (lead HG-…, "form shown, not sent", "asked for contact"). 50 per page |
| `/admin/reports/richa/{id}` | The chat as bubbles (visitor / Richa), tool steps in between (searched listings, showed the enquiry form with date, lead saved), failed answers marked, the hidden "listings shown" note shown as a small line, link to the lead |
| `/admin/reports/richa/{id}/delete` | Deletes one chat (privacy requests); the lead is kept; logged with the user name |

- Permission **"View Richa chats"** (restricted). Only the administrator role has it.
- Everything visitors typed is printed escaped.
- The Leads page links "Via Richa chat" to the chat when the table exists and the user has the permission.

## Retrieval (RAG)

Richa answers questions that the structured fields can't answer from passages of the site's own public text. For example: nearby schools, facilities, FAQ answers, the company, the privacy policy.

| Class | Role |
|---|---|
| `Service\ContentChunker` | HTML → passages of about 120 words, 25-word overlap, each prefixed with page title and heading; one passage per FAQ |
| `Service\KnowledgeIndexer` | Fills table `richa_chunk` from published, unsold listings, published pages (not the front page) and published guides, checked as an anonymous visitor would see them. Re-indexes a node on save, removes it on unpublish or delete. Embeddings added by cron / `drush richa:index`; unchanged passages keep theirs |
| `Service\KnowledgeRetriever` | Hybrid search: BM25 keywords (always) + embedding cosine similarity (when the key is set), merged by reciprocal rank fusion; access re-checked at query time; live URLs for citations |
| `Service\OpenAiClient` | Server-side HTTPS to OpenAI; key from settings.php; 30 s timeout; logs only endpoint and status, never content or key |
| `Drush\Commands\RichaCommands` | `drush richa:index [--no-embed]`, `drush richa:ask "question"` |

Index today: **166 passages from 22 pages**: 14 listings (52 text passages, 86 FAQ answers), 6 pages, Terms and Privacy. The two draft guides join automatically when published. It's small enough to search in PHP; no vector database or Composer package is needed.

Without the key, keyword search works for English and Hinglish. **Hindi questions need the embeddings**, because the site text is English. In Phase 3 the chat will call the retriever as tool `search_knowledge`. Answers must cite the source page. Retrieved text is the listing's own marketing copy, so Richa reports it as "the listing says…". She never turns "good investment" claims into promises.

## Rules built into the design

- **No invented facts.** The AI only repeats what the search service returns. Every result carries `details_confirmed_on`, which is currently empty for all listings. Prices are therefore "as listed, indicative, subject to confirmation". Unclear values are flagged (`size.clear = false`).
- **Indicative plot price** = listed rate per sq yd × requested size, labelled indicative, excluding other charges. Never presented as a quote.
- **No private data:** vendor terms, unpublished, sold or access-restricted listings are never returned.
- **Existing lead pipeline reused** (Phase 4). No parallel lead entity, so the team keeps one Leads page.
- **Secrets** only in settings.php. Config holds only non-secret settings (`heaven_gold_richa_ai.settings`).
- **Switch:** `enabled: false` by default. While off, visitors get 403 from the API and see no widget. Administrators can still test.
- AI disclosure: the widget will say Richa is an AI assistant.
