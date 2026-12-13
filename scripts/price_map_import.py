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


def nordic_intervals(records, day):
    start = datetime.combine(day, time.min, BERLIN).astimezone(UTC)
    end = datetime.combine(day + ONE_DAY, time.min, BERLIN).astimezone(UTC)
    cursor = start
    intervals = []
    for row in records:
        left = datetime.fromisoformat(row["time_start"])
        right = datetime.fromisoformat(row["time_end"])
        if left.tzinfo is None or right.tzinfo is None:
            return None
        left, right = left.astimezone(UTC), right.astimezone(UTC)
        if left != cursor or not left < right <= end:
            return None
        value = float(row["EUR_per_kWh"]) * 1000
        if not math.isfinite(value):
            return None
        intervals.append((left.replace(tzinfo=None), right.replace(tzinfo=None), value))
        cursor = right
    return intervals if cursor == end else None


def sync_price_map(connection):
    batches = []
    series = []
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
                    intervals = nordic_intervals(json.load(response), day)
                if intervals:
                    seconds = (intervals[-1][1] - intervals[0][0]).total_seconds()
                    average = math.fsum(value * (right - left).total_seconds() for left, right, value in intervals) / seconds
                    batches.append((day, zone, source, average))
                    series.append((zone, source, intervals))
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
    connection.begin()
    try:
        with connection.cursor() as cursor:
            cursor.executemany(
                "INSERT INTO energy_price_map_day (data_date, kurzel, source, price) VALUES (%s, %s, %s, %s) "
                "ON DUPLICATE KEY UPDATE source = VALUES(source), price = VALUES(price)", prices,
            )
            for zone, source, intervals in series:
                cursor.execute(
                    "DELETE FROM energy_price_map_time WHERE kurzel = %s AND date_time >= %s AND date_time < %s",
                    (zone, intervals[0][0], intervals[-1][1]),
                )
                cursor.executemany(
                    "INSERT INTO energy_price_map_time (kurzel, date_time, end_time, source, price) VALUES (%s, %s, %s, %s, %s)",
                    [(zone, left, right, source, value) for left, right, value in intervals],
                )
        connection.commit()
    except Exception:
        connection.rollback()
        raise
    logging.info("Preiskarte: %d ergänzende Tagespreise und %d Intervalle verarbeitet.",
                 len(prices), sum(len(intervals) for _, _, intervals in series))
