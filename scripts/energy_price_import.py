"""Import Energy-Charts day-ahead prices by bidding zone."""

from collections import Counter, defaultdict
from datetime import UTC, date, datetime, time as clock_time, timedelta
import logging
import math
import re
import time
from zoneinfo import ZoneInfo


API = "https://api.energy-charts.info"
HISTORY_START = date(2000, 1, 1)
ONE_DAY = timedelta(days=1)
INTERVALS = (15, 30, 60)


def normalize_prices(payload, zone, start, end):
    if payload["bidding_zone"] != zone:
        raise ValueError("Unerwartete Gebotszone.")
    timezone = payload["timezone"]
    local = ZoneInfo("Europe/Kyiv" if timezone == "Europe/Kiev" else timezone)
    readings = defaultdict(dict)
    for record in payload["data"]:
        stamp = datetime.fromisoformat(record["timestamp"])
        if stamp.tzinfo is None or stamp.microsecond or stamp.second:
            raise ValueError("Ungültiger Preiszeitstempel.")
        day = stamp.astimezone(local).date()
        if start <= day <= end:
            stamp = stamp.astimezone(UTC).replace(tzinfo=None)
            price = record["values"]["day_ahead_price"]
            if price is not None and (type(price) not in (int, float) or not math.isfinite(price)):
                raise ValueError("Ungültiger Börsenstrompreis.")
            if stamp in readings[day] and readings[day][stamp] != price:
                raise ValueError("Widersprüchliche Preise für denselben Zeitpunkt.")
            readings[day][stamp] = price

    for day, by_time in sorted(readings.items()):
        stamps = sorted(by_time)
        boundary = datetime.combine(day, clock_time.min, local).astimezone(UTC).replace(tzinfo=None)
        next_boundary = datetime.combine(day + ONE_DAY, clock_time.min, local).astimezone(UTC).replace(tzinfo=None)
        gaps = [int((b - a).total_seconds() // 60) for a, b in zip(stamps, stamps[1:])]
        gaps.append(int((next_boundary - stamps[-1]).total_seconds() // 60))
        candidates = Counter(gap for gap in gaps[:-1] if gap in INTERVALS)
        reported = payload.get("interval_minutes")
        if reported in INTERVALS:
            interval = reported
        elif candidates:
            interval = min(candidates, key=lambda gap: (-candidates[gap], gap))
        else:
            interval = min(INTERVALS)
        rows = []
        weights = []
        prices = []
        for stamp, gap in zip(stamps, gaps):
            price = by_time[stamp]
            if price is not None:
                rows.append((stamp, zone, price))
                weights.append(min(gap, interval))
                prices.append(price)
        if rows:
            minutes = sum(weights)
            average = math.fsum(price * weight for price, weight in zip(prices, weights)) / minutes
            yield (day, zone, average, min(prices), max(prices), len(rows), minutes), rows, boundary, next_boundary


def store_prices(connection, zone, start, end, days, currency):
    connection.begin()
    try:
        with connection.cursor() as cursor:
            cursor.execute("SELECT currency FROM energy_price_import WHERE kurzel = %s", (zone,))
            previous = cursor.fetchone()
            if previous and previous[0] and currency and previous[0] != currency:
                raise ValueError(f"Währung für {zone} von {previous[0]} auf {currency} geändert.")
            cursor.execute(
                "SELECT data_date, priced_minutes FROM energy_price_day WHERE kurzel = %s AND data_date BETWEEN %s AND %s",
                (zone, start, end),
            )
            existing = dict(cursor.fetchall())
            summaries = []
            prices = []
            for summary, rows, boundary, next_boundary in days:
                day = summary[0]
                if day in existing:
                    if summary[-1] < existing[day]:
                        continue
                    timestamps = [row[0] for row in rows]
                    slots = ", ".join(["%s"] * len(timestamps))
                    cursor.execute(
                        "DELETE FROM energy_price_time WHERE kurzel = %s AND date_time >= %s AND date_time < %s "
                        f"AND date_time NOT IN ({slots})",
                        (zone, boundary, next_boundary, *timestamps),
                    )
                prices.extend(rows)
                summaries.append(summary)
            if prices:
                cursor.executemany(
                    "INSERT INTO energy_price_time (date_time, kurzel, price) VALUES (%s, %s, %s) "
                    "ON DUPLICATE KEY UPDATE price = VALUES(price)",
                    prices,
                )
                cursor.executemany(
                    "INSERT INTO energy_price_day (data_date, kurzel, price, min_price, max_price, interval_count, priced_minutes) "
                    "VALUES (%s, %s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE price = VALUES(price), "
                    "min_price = VALUES(min_price), max_price = VALUES(max_price), "
                    "interval_count = VALUES(interval_count), priced_minutes = VALUES(priced_minutes)",
                    summaries,
                )
            cursor.execute(
                "INSERT INTO energy_price_import (kurzel, checked_through, currency) VALUES (%s, %s, %s) "
                "ON DUPLICATE KEY UPDATE checked_through = GREATEST(checked_through, VALUES(checked_through)), "
                "currency = COALESCE(VALUES(currency), currency)",
                (zone, end, currency),
            )
        connection.commit()
    except Exception:
        connection.rollback()
        raise
    return len(summaries), len(prices)


def sync_prices(connection, fetch_json):
    catalog = fetch_json(f"{API}/openapi.json")
    zones = catalog["components"]["schemas"]["BiddingZoneV2"]["enum"]
    if not zones or any(not re.fullmatch(r"[A-Z0-9a-z()-]{1,24}", zone) for zone in zones):
        raise ValueError("Ungültige Gebotszonen im Energy-Charts-Katalog.")

    today = datetime.now(ZoneInfo("Europe/Berlin")).date()
    end = today + ONE_DAY
    with connection.cursor() as cursor:
        cursor.execute("SELECT kurzel, checked_through FROM energy_price_import")
        checked = dict(cursor.fetchall())

    logging.info("Preisimport: %d Gebotszonen bis %s.", len(zones), end)
    next_request = 0.0

    def wait_for_slot():
        nonlocal next_request
        time.sleep(max(0, next_request - time.monotonic()))
        next_request = time.monotonic() + 31

    errors = []
    for zone in zones:
        start = min(checked[zone] + ONE_DAY, today - 6 * ONE_DAY) if zone in checked else HISTORY_START
        try:
            payload = fetch_json(
                f"{API}/v2/price", {"bzn": zone, "start": start.isoformat(), "end": end.isoformat()},
                before_request=wait_for_slot,
            )
            currency = None
            days = []
            if payload is not None:
                unit = re.fullmatch(r"([A-Z]{3})/MWh", "".join(payload["unit"].split()))
                if unit is None:
                    raise ValueError(f"Unerwartete Preiseinheit {payload['unit']}.")
                currency = unit[1]
                days = list(normalize_prices(payload, zone, start, end))
            day_count, price_count = store_prices(connection, zone, start, end, days, currency)
        except (KeyError, OSError, TypeError, ValueError) as error:
            errors.append(zone)
            logging.error("Preisimport %s: %s", zone, error)
        else:
            logging.info("Preisimport %s: %d Tagespreise, %d Intervalle.", zone, day_count, price_count)
    if errors:
        raise RuntimeError(f"Preisimport fehlgeschlagen für {', '.join(errors)}.")
    logging.info("Preisimport beendet.")
