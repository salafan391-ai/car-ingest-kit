"""Car-data ingest — Pattern B (poll, no endpoint, no token).

Runs on a schedule (cron / serverless timer / systemd timer). Fetches the
latest export and upserts on car_ids. This example uses SQLite so it runs
standalone — swap `upsert_car` for your real DB.

    pip install requests
    # cron:  */15 * * * *  python /path/poller.py

The JSON feed is private: every fetch carries your API key (X-API-Key). Any host
that can make an HTTP request on a timer can consume it — no inbound endpoint.
Set R2_GATEWAY_KEY in the environment.
"""
import os
import json
import sqlite3
import requests

# Stable "latest" pointer the sender publishes through the gateway, per module.
LATEST_URL = "https://car-data-gateway.ama89999.workers.dev/lotte/latest.json"
DEST = "pdf"                                  # which entry of latest.json["files"] to pull
GATEWAY_KEY = os.environ.get("R2_GATEWAY_KEY", "")   # your feed API key (JSON only)
HEADERS = {"X-API-Key": GATEWAY_KEY} if GATEWAY_KEY else {}

DB = "cars.db"


def resolve_url():
    """Follow the latest pointer -> the actual export URL (both keyed)."""
    meta = requests.get(LATEST_URL, timeout=30, headers=HEADERS).json()
    files = meta.get("files") or {}
    # Prefer DEST; fall back to any available destination.
    return files.get(DEST) or next(iter(files.values()))


def main():
    url = resolve_url()
    cars = requests.get(url, timeout=60, headers=HEADERS).json()
    con = sqlite3.connect(DB)
    con.execute("""CREATE TABLE IF NOT EXISTS cars (
        car_id TEXT PRIMARY KEY, vin TEXT, title TEXT, year INTEGER,
        make TEXT, model TEXT, price INTEGER, mileage INTEGER, fuel TEXT,
        color TEXT, images TEXT, inspection_image TEXT, markers TEXT,
        auction_date TEXT)""")
    n = 0
    for car in cars:
        upsert_car(con, car)
        n += 1
    con.commit(); con.close()
    print(f"[poll] upserted {n} cars from {url}")


def upsert_car(con, car):
    con.execute("""
        INSERT INTO cars (car_id, vin, title, year, make, model, price, mileage,
                          fuel, color, images, inspection_image, markers, auction_date)
        VALUES (:car_id,:vin,:title,:year,:make,:model,:price,:mileage,
                :fuel,:color,:images,:inspection_image,:markers,:auction_date)
        ON CONFLICT(car_id) DO UPDATE SET
            title=excluded.title, price=excluded.price, mileage=excluded.mileage,
            images=excluded.images, inspection_image=excluded.inspection_image,
            markers=excluded.markers, auction_date=excluded.auction_date
    """, {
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
        "images": json.dumps(car.get("images") or []),
        "inspection_image": car.get("inspection_image") or "",
        "markers": json.dumps(car.get("markers") or {}, ensure_ascii=False),
        "auction_date": car.get("auction_date") or "",
    })


if __name__ == "__main__":
    main()
