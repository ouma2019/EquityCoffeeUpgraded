# Equity Coffee — API v1 Documentation

> Public API for the global specialty coffee trade. Authentication, lots, offers, suppliers, the Open Trust Score, market intelligence, an AI deal copilot, EUDR-as-a-Service, and signed webhooks.

**Base URL:** `https://equitycoffee.coffee/api/v1`  
**Auth:** `Authorization: Bearer ec_live_…`  
**Content type:** JSON

---

## Authentication

```bash
curl https://equitycoffee.coffee/api/v1/lots \
  -H "Authorization: Bearer ec_live_YOUR_KEY"
```

Plans:
| Plan | Rate limit | Copilot | Webhooks |
|---|---|---|---|
| Free | 60 / min | 5 / day | – |
| Pro  | 600 / min | 200 / day | ✓ |
| Enterprise | 6,000 / min | unlimited | ✓ |

Scopes: `read:lots, read:offers, read:suppliers, read:intelligence, copilot:search, eudr:write, webhooks:write, admin`.

---

## Errors

```json
{
  "ok": false,
  "error": {
    "code": "VALIDATION",
    "message": "lot_id required.",
    "request_id": "a1b2c3d4e5f60718"
  }
}
```

| Status | Code | Meaning |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Missing/invalid key |
| 403 | `INSUFFICIENT_SCOPE` / `FORBIDDEN` | Key valid but not allowed |
| 404 | `NOT_FOUND` | Resource not found |
| 405 | `METHOD_NOT_ALLOWED` | Wrong HTTP method |
| 409 | `CONFLICT` | Idempotency collision |
| 422 | `VALIDATION` | Bad input |
| 429 | `RATE_LIMIT` / `QUOTA_EXCEEDED` | Slow down / upgrade |
| 5xx | `INTERNAL` / `UPSTREAM` | Server error / OpenAI issue |

---

## Pagination

All list endpoints accept `?page=1&per_page=25` (max 100). Response envelope:

```json
{
  "ok": true,
  "data": [ ... ],
  "meta": { "total": 1234, "page": 1, "per_page": 25, "total_pages": 50 }
}
```

---

## Lots

### `GET /lots`

Query params: `origin, process, varietal, grade, min_score, available, eudr, q, page, per_page`.

```bash
curl "https://equitycoffee.coffee/api/v1/lots?origin=Ethiopia&process=washed&min_score=84" \
  -H "Authorization: Bearer $KEY"
```

### `GET /lots/{id}`

Full detail including price, certifications, port, incoterm, EUDR status.

---

## Offers

### `GET /offers`
`lot_id, origin, min_qty, available_before, page, per_page`.

### `GET /offers/{id}`

---

## Suppliers

### `GET /suppliers`
`country, min_trust, q, page, per_page`.

### `GET /suppliers/{slug}`
Full supplier profile + current trust score.

### `GET /suppliers/{slug}/trust-score`
Score breakdown by component (verification, documents, on-time, disputes, response, repeat).

---

## Open Trust Standard

### `GET /trust-score`

Returns the public methodology — no auth needed.

```json
{
  "standard": "Equity Coffee Open Trust Score (ECOTS)",
  "version": "1.0",
  "license": "CC BY 4.0",
  "components": [
    { "key": "verification", "weight": 20, "description": "..." },
    ...
  ]
}
```

Use this to display trust scores from Equity Coffee suppliers in your own UI, or fork the standard. Partners can submit external scores via `POST /trust-score/submit`.

---

## Coffee Intelligence

### `GET /intelligence/index`

30-day origin × process price index.

### `GET /intelligence/origins/{country}`

180-day daily series for a single origin.

### `GET /intelligence/demand`

30-day RFQ count per origin.

---

## AI Deal Copilot

### `POST /copilot/search`

```bash
curl -X POST https://equitycoffee.coffee/api/v1/copilot/search \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"query":"find me 84+ washed Ethiopian SHB under $5/lb available before March"}'
```

Response:
```json
{
  "ok": true,
  "query": "find me 84+ washed Ethiopian SHB under $5/lb available before March",
  "filters": {
    "origin": "Ethiopia", "process": "washed", "min_score": 84,
    "max_price_per_lb": 5, "available_before": "2026-03-01",
    "eudr_required": false, "sample_required": false
  },
  "matches": [
    {
      "lot_id": 4112,
      "title": "Yirgacheffe Worka Sakaro · 86 score",
      "url": "https://equitycoffee.coffee/lot/yirgacheffe-worka-sakaro-4112",
      "fit_score": 94,
      "reasoning": "Exact origin/process; 86 cupping score above your 84 floor; FOB $4.85/lb under cap; sample available.",
      "origin": "Ethiopia", "process": "washed",
      "cupping_score": 86,
      "price": { "amount": 4.85, "currency": "USD", "unit": "lb" },
      "eudr_status": "compliant", "sample_available": true
    }
  ],
  "meta": { "model": "gpt-5.2", "returned": 7 }
}
```

### `POST /copilot/match`

Match an existing lot to open buyer RFQs. Returns ranked RFQs each with a 1-paragraph outreach message you can send.

```bash
curl -X POST https://equitycoffee.coffee/api/v1/copilot/match \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"lot_id": 4112}'
```

---

## EUDR-as-a-Service

### `POST /eudr/dossier`

```json
{
  "lot_id": 4112,
  "producer": { "name": "Yirgacheffe CFC", "country": "ET" },
  "commodity": { "kind": "coffee", "form": "green", "quantity_kg": 18000 },
  "geolocations": [
    { "lat": 6.157, "lng": 38.213, "plot_id": "A1" },
    { "lat": 6.159, "lng": 38.217, "plot_id": "A2" }
  ],
  "supply_chain": [
    { "step": "cooperative", "party": "Yirgacheffe CFC", "country": "ET" },
    { "step": "exporter",    "party": "Heleph Coffee",    "country": "ET" },
    { "step": "importer",    "party": "Roaster Co",       "country": "DE" }
  ]
}
```

Response (201):
```json
{ "ok": true, "dossier": { "id": 24, "status": "ready_for_signature", "missing": [], "pdf_url": null, "public_proof_url": null } }
```

Send `X-Idempotency-Key: <uuid>` to safely retry.

### `GET /eudr/dossier/{id}`
Returns dossier + signed PDF URL when ready.

---

## Webhooks

### `POST /webhooks`

```bash
curl -X POST https://equitycoffee.coffee/api/v1/webhooks \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"url":"https://yourapp.com/hooks/ec","events":["lot.created","offer.accepted","deal.settled","eudr.dossier.created"]}'
```

Response:
```json
{ "ok": true, "data": { "id": 7, "url": "...", "secret": "<save-this>", "events": [...] } }
```

### Event names
`lot.created`, `lot.updated`, `lot.unpublished`,  
`offer.created`, `offer.accepted`, `offer.rejected`,  
`deal.created`, `deal.signed`, `deal.shipped`, `deal.settled`, `deal.disputed`,  
`eudr.dossier.created`, `eudr.dossier.signed`,  
`trust.score.recomputed`,  
`*` = subscribe to everything.

### Verifying signatures

Every delivery has `X-EC-Signature: sha256=<hex>` computed as
`hmac_sha256(secret, raw_body)`. Verify before parsing:

```js
const expected = 'sha256=' + crypto.createHmac('sha256', secret).update(rawBody).digest('hex');
const ok = crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(req.headers['x-ec-signature']));
```

Failed deliveries retry: 60s, 5m, 30m, 2h, 6h, 12h, 24h (then dropped).

---

## Real-time

### Server-Sent Events: `/api/sse/notifications.php`

Browser session-authenticated:
```js
const es = new EventSource('/api/sse/notifications.php', { withCredentials: true });
es.addEventListener('notification', (e) => console.log(JSON.parse(e.data)));
```

---

## Client examples

### Node
```js
const fetch = (await import('node-fetch')).default;
const res = await fetch('https://equitycoffee.coffee/api/v1/lots?origin=Ethiopia', {
  headers: { Authorization: `Bearer ${process.env.EC_API_KEY}` }
});
const { data } = await res.json();
```

### Python
```py
import requests, os
r = requests.get('https://equitycoffee.coffee/api/v1/lots',
                 headers={'Authorization': f"Bearer {os.environ['EC_API_KEY']}"},
                 params={'origin': 'Ethiopia', 'min_score': 84})
print(r.json())
```

### PHP
```php
$ch = curl_init('https://equitycoffee.coffee/api/v1/lots?origin=Ethiopia');
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . getenv('EC_API_KEY')],
]);
$data = json_decode(curl_exec($ch), true);
```

---

## Status & support

- Status page: `https://status.equitycoffee.coffee`
- API support: `api@equitycoffee.coffee`
- Discord (developers): `https://discord.gg/equitycoffee`
