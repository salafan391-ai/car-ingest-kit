// Car-data ingest receiver — Node / Express (webhook, Pattern A).
//   npm i express
//   INGEST_TOKEN=<shared token>  node receiver_node.js
// Register https://<your-site>/ingest/r2/ with the sender's config.
const express = require("express");
const crypto = require("crypto");
const app = express();
app.use(express.json({ limit: "2mb" }));

const TOKEN = process.env.INGEST_TOKEN || "";
const GATEWAY_KEY = process.env.R2_GATEWAY_KEY || "";   // your feed API key (JSON only)

function tokenOk(got) {
  const a = Buffer.from(got || ""), b = Buffer.from(TOKEN);
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

app.post("/ingest/r2/", async (req, res) => {
  if (!TOKEN || !tokenOk(req.headers["x-ingest-token"]))
    return res.status(401).json({ error: "unauthorized" });
  const r2Url = (req.body && req.body.r2_url || "").trim();
  if (!r2Url) return res.status(400).json({ error: "r2_url required" });

  // Ack fast, import in the background.
  res.json({ ok: true, status: "started", r2_url: r2Url });

  try {
    // The feed is private — send the API key. (Harmless on public URLs.)
    const headers = GATEWAY_KEY ? { "X-API-Key": GATEWAY_KEY } : {};
    const cars = await (await fetch(r2Url, { headers })).json();  // Node 18+ has global fetch
    for (const car of cars) await upsertCar(car);
    console.log(`[ingest] upserted ${cars.length} cars from ${r2Url}`);
  } catch (e) {
    console.error(`[ingest] FAILED ${r2Url}: ${e.message}`);
  }
});

// ── Replace with your DB. Upsert on car_ids (insert or update). ──────────────
async function upsertCar(car) {
  const row = {
    car_id: car.car_ids,
    vin: car.car_identifire || car.vin || "",
    title: car.title || "",
    year: car.year || null,
    make: car.make_en || car.make || "",
    model: car.models_en || car.models || "",
    price: car.price || 0,
    mileage: parseInt(String(car.mileage).replace(/\D/g, "")) || 0,
    fuel: car.fuel_en || car.fuel || "",
    color: car.color_en || car.color || "",
    images: car.images || [],                 // JSON column
    inspection_image: car.inspection_image || "",
    markers: car.markers || {},               // JSON column — inspection markers
    auction_date: car.auction_date || "",
  };
  // e.g. Postgres:
  //   INSERT INTO cars (...) VALUES (...) ON CONFLICT (car_id) DO UPDATE SET ...
  // e.g. Prisma:
  //   await prisma.car.upsert({ where: { car_id: row.car_id }, create: row, update: row });
  // TODO: your upsert here
}

app.listen(process.env.PORT || 8080, () => console.log("ingest receiver up"));
