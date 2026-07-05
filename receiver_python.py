"""Car-data ingest receiver — Flask (webhook, Pattern A). Framework-light.
    pip install flask requests
    INGEST_TOKEN=<shared token>  python receiver_python.py
Register https://<your-site>/ingest/r2/ with the sender's config.
"""
import hmac
import os
import threading

import requests
from flask import Flask, request, jsonify

app = Flask(__name__)
TOKEN = os.environ.get("INGEST_TOKEN", "")
GATEWAY_KEY = os.environ.get("R2_GATEWAY_KEY", "")   # your feed API key (JSON only)


@app.post("/ingest/r2/")
def ingest():
    if not TOKEN or not hmac.compare_digest(request.headers.get("X-Ingest-Token", ""), TOKEN):
        return jsonify(error="unauthorized"), 401
    r2_url = (request.json or {}).get("r2_url", "").strip()
    if not r2_url:
        return jsonify(error="r2_url required"), 400
    threading.Thread(target=_import, args=(r2_url,), daemon=True).start()  # ack fast
    return jsonify(ok=True, status="started", r2_url=r2_url)


def _import(r2_url):
    try:
        # The feed is private — send the API key. (Harmless on public URLs.)
        headers = {"X-API-Key": GATEWAY_KEY} if GATEWAY_KEY else {}
        cars = requests.get(r2_url, timeout=60, headers=headers).json()
        for car in cars:
            upsert_car(car)
        print(f"[ingest] upserted {len(cars)} cars from {r2_url}", flush=True)
    except Exception as exc:  # noqa: BLE001
        print(f"[ingest] FAILED {r2_url}: {exc}", flush=True)


# ── Replace with your DB. Upsert on car_ids (insert or update). ──────────────
def upsert_car(car):
    row = {
        "car_id": car.get("car_ids"),
        "vin": car.get("car_identifire") or car.get("vin") or "",
        "title": car.get("title") or "",
        "year": car.get("year"),
        "make": car.get("make_en") or car.get("make") or "",
        "model": car.get("models_en") or car.get("models") or "",
        "price": car.get("price") or 0,
        "mileage": int("".join(ch for ch in str(car.get("mileage") or "") if ch.isdigit()) or 0),
        "fuel": car.get("fuel_en") or car.get("fuel") or "",
        "color": car.get("color_en") or car.get("color") or "",
        "images": car.get("images") or [],                # JSON column
        "inspection_image": car.get("inspection_image") or "",
        "markers": car.get("markers") or {},              # JSON column — markers
        "auction_date": car.get("auction_date") or "",
    }
    # e.g. Django:  Car.objects.update_or_create(car_id=row["car_id"], defaults=row)
    # e.g. SQLAlchemy: session.merge(Car(**row))
    # TODO: your upsert here


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=int(os.environ.get("PORT", 8080)))
