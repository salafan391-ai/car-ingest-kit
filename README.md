# Car-data ingest — receiver kit (any language)

Everything a website needs to receive the auction car data. **No framework
required** — it's a tiny HTTP + JSON contract. Copy the receiver for your
stack from this folder, or roll your own from the spec below.

---

## The contract in 3 steps

1. **Get told** new data is ready — a `POST` to your endpoint (webhook), _or_
   just **poll** a known URL on a schedule (no endpoint needed).
2. **`GET` the JSON** from the data URL → an **array of car objects**.
3. **Upsert** each car into your DB, keyed on **`car_ids`** (insert or update).

That's the whole thing. Steps 2–3 are ~20 lines in any language.

---

## Authentication — the feed is private, images are public

The **JSON feed** is served through an access gateway and requires **your API
key** on every fetch. You'll be given:

- a **gateway base URL**, e.g. `https://car-data-gateway.ama89999.workers.dev`
- a **site API key**, e.g. `k_yoursite_1a2b3c…` — keep it secret; it's revocable.

Send it as a header on the data fetch (either form works):
```
X-API-Key: <your key>          # preferred
?key=<your key>                # query-string alternative
```
Responses: `200` with a valid key, `401` if missing, `403` if wrong/revoked.

> **Images stay public.** The image URLs inside the JSON (`images`,
> `inspection_image`) are on a public host and load in a browser `<img>` with
> **no key** — never put your key in front of images. The key is only for the
> **JSON** fetch, done server-side by your receiver/poller.

Set the key from the environment in every sample here: `R2_GATEWAY_KEY`.

---

## Pattern A — Webhook (push)

The sender calls your endpoint when a new export is published, handing you the
gateway URL of the file.

```
POST https://<your-site>/ingest/r2/
Header:  X-Ingest-Token: <SHARED_TOKEN>
Body:    { "r2_url": "https://car-data-gateway.ama89999.workers.dev/lotte/detail_json_2026-07-06_pdf.json" }
```

Your handler:
1. Reject if `X-Ingest-Token` header ≠ your `INGEST_TOKEN`. → `401`
2. Respond `200 {"ok": true, "status": "started"}` **immediately** (do the
   import in the background so the sender isn't held open).
3. `GET` the `r2_url` **with your `X-API-Key`** → parse the JSON array.
4. Upsert every car on `car_ids`.

Register your URL + get your API key from the sender (config in
`autobell/run_config.json`):
```json
"ingest": {
  "token": "<SHARED_TOKEN>",
  "receivers": { "mysite": "https://mysite.com/ingest/r2/" }
}
```

## Pattern B — Poll (pull, no endpoint) ⭐ most universal

No inbound endpoint or shared token needed — just your **API key**. Fetch a
stable pointer on a timer (cron / serverless schedule / WordPress cron), follow
it, and upsert. Works for PHP hosts, static-ish sites, spreadsheets — anything
that can make an HTTP request on a schedule.

> The sender publishes a stable **`latest.json`** pointer per module through the
> gateway, e.g. `https://car-data-gateway.ama89999.workers.dev/lotte/latest.json`:
> ```json
> { "module": "lotte", "date": "2026-07-06",
>   "files": { "pdf": "https://…gateway…/lotte/detail_json_2026-07-06_pdf.json",
>              "alfaqihcars": "https://…gateway…/lotte/…_alfaqihcars.json" } }
> ```
> Poll `latest.json` **with your key**, pick a destination from `files`, `GET`
> that URL **with your key**, upsert. Every request carries `X-API-Key`.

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
| `images` | string[] (public URLs) | `["https://…/image_1.jpg", …]` |
| `inspection_image` | string (public URL) | `"https://…/inspection.jpg"` |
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
- **Key the JSON fetch**: send `X-API-Key` on every data/`latest.json` request.
  Images need no key.
- **Idempotent**: always upsert on `car_ids` (the same file may be sent twice).
- **Unknown fields**: ignore fields you don't use — the schema grows over time.
- **Ack fast, import async**: return `200` before importing so the sender's
  POST doesn't time out.
- **Auth (webhook)**: constant-time compare the `X-Ingest-Token`; `401` on mismatch.

---

## Files here
- `receiver_node.js`   — Express webhook receiver
- `receiver_php.php`   — plain PHP webhook receiver (no framework)
- `receiver_python.py` — Flask webhook receiver
- `poller.py`          — Pattern B (poll a URL → upsert into SQLite)
- `laravel/`           — drop-in Laravel receiver (controller + migration + poll command); see `laravel/README.md`

All four samples read the feed API key from `R2_GATEWAY_KEY` and send it as `X-API-Key`.
