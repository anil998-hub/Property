# Richa AI: API

All responses are JSON with `X-Robots-Tag: noindex`.

Access needs:
- the permission "Use the Richa AI assistant" (granted to visitors on install), and
- Richa switched on, or an administrator ("Administer Richa AI") for testing.

Otherwise the API returns **403**.

Built: the two read-only property endpoints and the chat endpoints. Planned (not built): `/leads` and `/site-visits` (Phase 4, through the existing enquiry form), and later `/voice/session` and `/avatar/session`.

## GET /api/richa/properties

Searches published, unsold listings. Cacheable: it holds no visitor data, and it's invalidated when listings or terms change.

| Parameter | Example | Meaning |
|---|---|---|
| `q` | `Mujhe Tapukara mein 100 gaj ka plot chahiye, budget 20 lakh` | Free text (English/Hindi/Hinglish, max 300 chars), read by QueryParser; project names ("Nidhivan", "Krish Icon") are recognised |
| `city` | `tapukara` or `bhiwadi,tapukara` | bhiwadi, tapukara, dharuhera |
| `state` | `rajasthan` | rajasthan (Bhiwadi, Tapukara), haryana (Dharuhera) |
| `type` | `plot` | plot, apartment, villa, commercial |
| `min_budget`, `max_budget` | `2000000` | Rupees |
| `plot_size` | `100` | Square yards (gaj) |
| `size_sqft` | `900` | Square feet |
| `bedrooms` | `2` | BHK |
| `project` | `nidhivan` | Text in the title |
| `limit` | `5` | 1–20 (default from settings) |

Explicit parameters override what `q` says. An unknown city, state or type gives **no results** and is reported in `filters.unmatched`. Invalid numbers are ignored.

Example response (shortened):

```json
{
  "total": 1,
  "filters": {"cities": ["tapukara"], "property_type": "plot", "max_budget": 2000000, "plot_size_sq_yd": 100},
  "understood": {"cities": ["tapukara"], "property_type": "plot", "plot_size_sq_yd": 100, "max_budget": 2000000, "language": "hinglish"},
  "results": [{
    "nid": 23,
    "title": "Nidhivan Plots Residency, Tapukara",
    "url": "https://…/nidhivan-plots-residency-tapukara-rajasthan",
    "property_type": "plot", "city": "Tapukara", "state": "Rajasthan",
    "price_text": "16K / Sq Yard", "price_from": 800000, "price_from_text": "₹8 lakh",
    "rate_per_sq_yd": 16000,
    "size": {"unit": "sq_yd", "values": [50, 100, 150], "min": 50, "max": 150, "clear": true, "text": "50,100,150 sq Yard"},
    "indicative_price_for_requested_size": {"size_sq_yd": 100, "price": 1600000, "price_text": "₹16 lakh", "note": "Listed rate × size. Indicative only: …"},
    "bedrooms": [], "availability": "Listed for sale", "details_confirmed_on": null,
    "rera_number": null, "possession": null, "amenities": [],
    "summary": "…", "image": {"url": "…", "alt": "…"}, "featured": false
  }],
  "notice": "Prices and sizes as listed on the website. Indicative only, …"
}
```

Sorting: featured listings first, then lowest starting price.

## POST /api/richa/chat/start and POST /api/richa/chat

Same-site only. Each request needs:
- `Content-Type: application/json`
- the header `X-Richa-Client: 1`, which a cross-site page can't send without a refused preflight
- an `Origin` (or `Referer`) whose host is this site

Not cached.

**Start**, after the visitor accepts the notice:

```json
{"consent": true, "page": "/nidhivan-plots-residency-tapukara-rajasthan"}
```

→ `{"conversation": "<uuid>", "token": "<48 hex>", "reply": "<welcome>"}`. The browser keeps both in sessionStorage.

**Message**:

```json
{"conversation": "<uuid>", "token": "…", "message": "100 gaj plot ka price?", "language": "auto|en|hi|hinglish", "page": "/"}
```

→ `{"reply": "…", "cards": [{"id", "title", "url", "image", "city", "price", "size"}], "ok": true}`. `ok` is false when the AI failed and the reply is the fallback ("please call or WhatsApp…").

| Error | Status |
|---|---|
| Missing header or not JSON | 400 `bad_request` |
| Other site | 403 `bad_origin` |
| No consent | 400 `consent_required` |
| Unknown conversation or wrong token | 404 `no_conversation` |
| Empty message / over 1000 characters | 400 `empty` / `too_long` |
| Over 6 messages a minute or `chat.per_ip_per_hour` per IP, or 10 new chats an hour per IP | 429 `rate_limited` |
| Over `chat.max_messages_per_chat` | 429 `chat_limit` |
| Over `chat.daily_cap` AI answers today (whole site) | 503 `busy` |
| Richa switched off (visitors) | 403 |

## POST /api/richa/leads

Sent by the enquiry form in the chat window. It has the same protection as the chat (JSON, `X-Richa-Client: 1`, same-site Origin, conversation token).

```json
{"conversation": "<uuid>", "token": "…", "draft": "<16 hex from the chat reply's form>",
 "name": "Asha Verma", "mobile": "99887 76655", "consent": true,
 "attribution": {"lead_source": "google / organic", "landing_page": "/…"}, "page": "/…"}
```

| Result | Status |
|---|---|
| `{"status": "saved", "sid": 123, "kind": "site_visit", "message": "Thank you, Asha! …"}` | 200 |
| `{"status": "duplicate", "sid": 120, "message": "We already have your request from today…"}` | 200 |
| `{"status": "error", "field": "name" \| "mobile" \| "consent", "message": "…"}` | 400 |
| Expired or unknown draft | 400 |
| Over 5 sent leads an hour from one IP | 429 |

The chat reply (`POST /api/richa/chat`) also includes `"form": {"draft", "kind", "summary": ["Site visit request", "Property: …", "Preferred: …"]}` when Richa prepared one; otherwise `null`.

## GET /api/richa/properties/{id}

One listing, same fields plus `faq` (question/answer pairs from the listing's FAQ). **404** `{"error":"not_found"}` if the node isn't a published, unsold listing the visitor may view.
