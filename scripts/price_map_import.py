"""Import publicly reusable day-ahead prices from supplemental map sources."""

import csv
from datetime import UTC, date, datetime, time, timedelta
import io
import json
import logging
import math
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen
from zoneinfo import ZoneInfo


ZONES = json.loads((Path(__file__).resolve().parents[1] / "config/price-map-zones.json").read_text())
EMBER = "https://files.ember-energy.org/public-downloads/price/outputs/european_wholesale_electricity_price_data_daily.csv"
NORDIC = {"norway": "www.hvakosterstrommen.no", "sweden": "www.elprisetjustnu.se"}
BERLIN = ZoneInfo("Europe/Berlin")
ONE_DAY = timedelta(days=1)


def open_data(url):
    return urlopen(Request(url, headers={"User-Agent": "Energiemix/1.0 (+https://energiemix.yokunto.de)"}), timeout=12)


def ember_prices():
    countries = {zone["ember"]: key for key, zone in ZONES.items() if "ember" in zone}
    with open_data(EMBER) as response:
        rows = csv.DictReader(io.TextIOWrapper(response, encoding="utf-8-sig", newline=""))
        return [
            (date.fromisoformat(row["Date"]), countries[row["ISO3 Code"]], "ember", float(row["Price (EUR/MWhe)"]))
            for row in rows if row["ISO3 Code"] in countries and row["Price (EUR/MWhe)"]
        ]


def nordic_average(intervals, day):
    start = datetime.combine(day, time.min, BERLIN).astimezone(UTC)
    end = datetime.combine(day + ONE_DAY, time.min, BERLIN).astimezone(UTC)
    cursor = start
    weighted = []
    for row in intervals:
        left = datetime.fromisoformat(row["time_start"])
        right = datetime.fromisoformat(row["time_end"])
        if left.tzinfo is None or right.tzinfo is None:
            return None
        left, right = left.astimezone(UTC), right.astimezone(UTC)
        if left != cursor or not left < right <= end:
            return None
        weighted.append(float(row["EUR_per_kWh"]) * (right - left).total_seconds())
        cursor = right
    return math.fsum(weighted) * 1000 / (end - start).total_seconds() if cursor == end else None


def sync_price_map(connection):
    batches = []
    try:
        batches.extend(ember_prices())
    except (OSError, KeyError, ValueError) as error:
        logging.warning("Preiskarte: Ember derzeit nicht verfügbar: %s", error)

    today = datetime.now(BERLIN).date()
    for zone, details in ZONES.items():
        source = details.get("feed")
        if source is None:
            continue
        for day in (today - ONE_DAY, today, today + ONE_DAY):
            try:
                with open_data(f"https://{NORDIC[source]}/api/v1/prices/{day:%Y/%m-%d}_{zone}.json") as response:
                    average = nordic_average(json.load(response), day)
                if average is not None and math.isfinite(average):
                    batches.append((day, zone, source, average))
            except HTTPError as error:
                with error:
                    if error.code == 404:
                        continue
                    logging.warning("Preiskarte %s am %s: HTTP %s", zone, day, error.code)
            except (OSError, TypeError, KeyError, ValueError) as error:
                logging.warning("Preiskarte %s am %s: %s", zone, day, error)

    prices = [row for row in batches if math.isfinite(row[3])]
    if not prices:
        raise RuntimeError("Keine ergänzenden Preise für die Preiskarte erhalten.")
    with connection.cursor() as cursor:
        cursor.executemany(
            "INSERT INTO energy_price_map_day (data_date, kurzel, source, price) VALUES (%s, %s, %s, %s) "
            "ON DUPLICATE KEY UPDATE source = VALUES(source), price = VALUES(price)", prices,
        )
    logging.info("Preiskarte: %d ergänzende Tagespreise verarbeitet.", len(prices))
