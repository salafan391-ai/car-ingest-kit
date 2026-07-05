# Car-data ingest — receiver kit (any language)

Everything a website needs to receive the auction car data. **No framework
required** — it's a tiny HTTP + JSON contract. Copy the receiver for your
stack from this folder, or roll your own from the spec below.

---

## The contract in 3 steps

1. **Get told** new data is ready — a `POST` to your endpoint (webhook), _or_
   just **poll** a known public URL on a schedule (no endpoint needed).
2. **`GET` the JSON** from a public R2 URL → an **array of car objects**.
3. **Upsert** each car into your DB, keyed on **`car_ids`** (insert or update).

That's the whole thing. Steps 2–3 are ~20 lines in any language.

---

## Pattern A — Webhook (push)

The sender calls your endpoint when a new export is published.

```
POST https://<your-site>/ingest/r2/
Header:  X-Ingest-Token: <SHARED_TOKEN>
Body:    { "r2_url": "https://pub-08cf22ed84b040d8baafb1e3cad62dc7.r2.dev/lotte/detail_json_2026-07-06_pdf.json" }
```

Your handler:
1. Reject if `X-Ingest-Token` header ≠ your `INGEST_TOKEN`. → `401`
2. Respond `200 {"ok": true, "status": "started"}` **immediately** (do the
   import in the background so the sender isn't held open).
3. `GET` the `r2_url` → parse the JSON array.
4. Upsert every car on `car_ids`.

Register your URL with the sender (in `autobell/run_config.json`):
```json
"ingest": {
  "token": "<SHARED_TOKEN>",
  "receivers": { "mysite": "https://mysite.com/ingest/r2/" }
}
```

## Pattern B — Poll (pull, no endpoint) ⭐ most universal

Because the data sits at a **public R2 URL**, a site doesn't need an inbound
endpoint or the token at all. Fetch a stable URL on a timer (cron / serverless
schedule / WordPress cron) and upsert. Works for PHP hosts, static-ish sites,
spreadsheets — anything that can make an HTTP request on a schedule.

> The sender publishes a stable **`latest.json`** pointer per module, e.g.
> `https://pub-…r2.dev/lotte/latest.json` → `{ "url": "…/detail_json_2026-07-06_pdf.json", "date": "2026-07-06", "count": 1010 }`.
> Poll `latest.json`, follow `url`, upsert. (Ask if this pointer isn't published yet for your module.)

---

## The car JSON (each element of the array)

Upsert key: **`car_ids`** (unique, stable). `car_identifire` is the VIN
(informational — do **not** key on it).

| field | type | example |
|---|---|---|
| `car_ids` | string (unique key) | `"KS202605040054"` |
| `car_identifire` | string (VIN, info only) | `"KMTGC41DDSU275266"` |
| `title` | string | `"G80 (G) 19\"B/기본ECS"` |
| `year` | int | `2025` |
| `make_en` / `make` | string | `"genesis"` |
| `models_en` / `models` | string | `"G80"` |
| `price` | int (target currency) | `116368` |
| `price_krw` | int (KRW) | `1163680000` |
| `mileage` | string/int (km) | `"37641"` |
| `fuel_en` / `fuel` | string | `"Gasoline"` |
| `color_en` / `color` | string | `"black"` |
| `mission_en` | string | transmission |
| `images` | string[] (URLs) | `["https://…/image_1.jpg", …]` |
| `inspection_image` | string (URL) | `"https://…/inspection.jpg"` |
| **`markers`** | object | inspection markers — see below |
| `auction_date` | string | `"06/07/2026 09:00 AM"` |
| `auction_name` | string | `"lotte"` |

Also present (optional): `color`, `doors`, `seats`, `power`, `cc`, `options`,
`features`, `points`, `score`, `vin`, `generation`, `shape`, `wheel`, `entry`.

### `markers` — inspection damage (structured)
```json
"markers": {
  "front_bumper":     { "status": "repaired", "code": "Q" },
  "hood":             { "status": "replaced", "code": "X1" },
  "left_front_door":  { "status": "replaced", "code": "XX" }
}
```
- key = panel name; `status` ∈ `repaired` | `replaced` | `good`;
  `code` = the source's real inspection code (`X`,`XX`,`W`,`Q`,`P`,`R`,`Z`,`C`,`G`,`X1`…).
- Store it as JSON/JSONB (or a text column). May be `{}`/absent for cars with no inspection sheet.

---

## Rules that keep it safe
- **Idempotent**: always upsert on `car_ids` (the same file may be sent twice).
- **Unknown fields**: ignore fields you don't use — the schema grows over time.
- **Ack fast, import async**: return `200` before importing so the sender's
  POST doesn't time out.
- **Auth (webhook)**: constant-time compare the token; `401` on mismatch.

---

## Files here
- `receiver_node.js`   — Express webhook receiver
- `receiver_php.php`   — plain PHP webhook receiver (no framework)
- `receiver_python.py` — Flask webhook receiver
- `poller.py`          — Pattern B (poll a URL → upsert into SQLite)
