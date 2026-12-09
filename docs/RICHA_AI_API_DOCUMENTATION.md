# Richa AI: API

All responses are JSON with `X-Robots-Tag: noindex`.

Access needs:
- the permission "Use the Richa AI assistant" (granted to visitors on install), and
- Richa switched on, or an administrator ("Administer Richa AI") for testing.

Otherwise the API returns **403**.

Built: the two read-only property endpoints. Planned (not built): `POST /api/richa/chat`, `/leads`, `/site-visits`, and later `/voice/session`, `/avatar/session`.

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

## GET /api/richa/properties/{id}

One listing, same fields plus `faq` (question/answer pairs from the listing's FAQ). **404** `{"error":"not_found"}` if the node isn't a published, unsold listing the visitor may view.
