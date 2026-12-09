# Richa AI: database design

## Phases 1–2 (built)

**No new tables in Phases 1–2** (the RAG table is below). Richa reads the existing entity tables (`node_field_data`, `node__field_*`, `taxonomy_term_field_data`, `paragraph*`) through the Entity API. Configuration lives in `heaven_gold_richa_ai.settings`. The AI key is **not** stored in the database or config.

## Retrieval index (built): table `richa_chunk`

| Column | Type | Notes |
|---|---|---|
| `id` | serial | |
| `nid` | int | Source node |
| `delta` | int | Passage order within the node |
| `source_type` | varchar 32 | listing, listing_faq, page, policy, guide |
| `title` | varchar 255 | Source page title |
| `url` | varchar 255 | Relative path, for reference; answers use the live URL |
| `text` | mediumtext | The passage (public site text only) |
| `text_hash` | varchar 64 | sha256 of `text`: unchanged passages keep their embedding |
| `embedding` | longblob, null | float32 vector, unit length (1,536 dims ≈ 6 KB) |
| `embedding_model` | varchar 64 | Model that made the vector; a model change re-embeds |
| `changed` | int | |

Indexes: `nid`, `embedding_model`. It contains no visitor data, and `drush richa:index` can rebuild it at any time. Created by the module's install (new sites) or `heaven_gold_richa_ai_update_10001` (sites that already had the module).

## Phase 3 (built): conversations

Created by module install (new sites) or `heaven_gold_richa_ai_update_10002`. As built:
- `richa_conversation` stores `token_hash` (sha256 of the browser's secret token), `consent` (time the notice was accepted), `ip_hash` (salted), `page`, `language` and `message_count`.
- `richa_message` stores `role` = user/assistant/tool; tool rows keep the tool name and arguments in `tool_data`.
- Assistant rows end with a hidden "[Listings shown in this answer: id …]" note for follow-up questions. It's never sent to the visitor.
- Phone numbers and emails are replaced by `[phone]` / `[email]` before storage.
- Cron deletes conversations older than `chat.retention_days` (default 90).

The planned design follows. Column names differ slightly from what was built.

| Table `richa_conversation` | Type | Notes |
|---|---|---|
| `id` | serial | |
| `uuid` | varchar 36 | Public reference sent to the browser (never the numeric id) |
| `session_hash` | varchar 64 | Hash of the visitor's session, so a conversation can't be read from another browser |
| `language` | varchar 12 | en / hi / hinglish |
| `consent` | tinyint | Visitor agreed to the chat notice (AI, storage period) |
| `lead_sid` | int, null | webform_submission.sid when the chat produced a lead |
| `created`, `changed` | int | |

| Table `richa_message` | Type | Notes |
|---|---|---|
| `id` | serial | |
| `conversation_id` | int | |
| `role` | varchar 16 | user / assistant / tool |
| `content` | text | Phone numbers and emails masked before storage |
| `tool_name` | varchar 64, null | |
| `created` | int | |

Retention: messages deleted by cron after N days (setting, default 90). A lead keeps only its webform submission.

## Phase 4 (planned): leads and site visits

**No new lead table.** They're saved as `property_contact_form` submissions:
- `lead_source` = `richa`
- `property_id` / `property_title`
- `message` holds the requirement and, for a visit, the requested date and time

Status and follow-up stay in the existing `hg_leads_status` table, on /admin/leads. A requested visit stays **New** (pending confirmation) until the team sets **Visit booked**.
