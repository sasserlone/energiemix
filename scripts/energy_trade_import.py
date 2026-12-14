"""Import German scheduled cross-border electricity exchanges."""

from collections import defaultdict
from datetime import UTC, date, datetime, time as clock_time, timedelta
import logging
from math import fsum, isfinite
import time
from zoneinfo import ZoneInfo


API = "https://api.energy-charts.info/v2/cbet"
BERLIN = ZoneInfo("Europe/Berlin")
FIRST_DAY = date(2015, 1, 1)
ONE_DAY = timedelta(days=1)


def trade_days(payload, start, end):
    minutes = payload.get("interval_minutes")
    if payload.get("unit") != "GW" or type(minutes) is not int or minutes not in (15, 30, 60):
        raise ValueError("Unerwartete Einheit oder Intervalllänge der Stromhandelsdaten.")
    days = defaultdict(dict)
    for record in payload["data"]:
        stamp = datetime.fromisoformat(record["timestamp"])
        if stamp.tzinfo is None or stamp.second or stamp.microsecond or stamp.minute % minutes:
            raise ValueError("Ungültiger Zeitstempel im Stromhandel.")
        day = stamp.astimezone(BERLIN).date()
        if not start <= day <= end:
            continue
        values = [value for border, value in record["values"].items() if border != "sum" and value is not None]
        if not values:
            continue
        if any(type(value) not in (int, float) or not isfinite(value) for value in values):
            raise ValueError("Ungültiger Grenzwert im Stromhandel.")
        imports = fsum(value for value in values if value > 0) * minutes / 60
        exports = -fsum(value for value in values if value < 0) * minutes / 60
        stamp = stamp.astimezone(UTC).replace(tzinfo=None)
        days[day][stamp] = (stamp, minutes, imports, exports)
    return days


def store_trade_days(connection, days):
    connection.begin()
    try:
        with connection.cursor() as cursor:
            for day, by_time in sorted(days.items()):
                rows = list(by_time.values())
                covered = sum(row[1] for row in rows)
                cursor.execute("SELECT covered_minutes FROM energy_trade_day WHERE data_date = %s", (day,))
                previous = cursor.fetchone()
                if previous is not None:
                    if previous[0] > covered:
                        continue
                    start = datetime.combine(day, clock_time.min, BERLIN).astimezone(UTC).replace(tzinfo=None)
                    end = datetime.combine(day + ONE_DAY, clock_time.min, BERLIN).astimezone(UTC).replace(tzinfo=None)
                    cursor.execute("DELETE FROM energy_trade_time WHERE date_time >= %s AND date_time < %s", (start, end))
                cursor.executemany(
                    "INSERT INTO energy_trade_time (date_time, interval_minutes, import_gwh, export_gwh) VALUES (%s, %s, %s, %s)", rows,
                )
                cursor.execute(
                    "INSERT INTO energy_trade_day (data_date, import_gwh, export_gwh, covered_minutes) VALUES (%s, %s, %s, %s) "
                    "ON DUPLICATE KEY UPDATE import_gwh=VALUES(import_gwh), export_gwh=VALUES(export_gwh), covered_minutes=VALUES(covered_minutes)",
                    (day, fsum(row[2] for row in rows), fsum(row[3] for row in rows), covered),
                )
        connection.commit()
    except Exception:
        connection.rollback()
        raise


def sync_trade(connection, fetch_json):
    today = datetime.now(BERLIN).date()
    with connection.cursor() as cursor:
        cursor.execute("SELECT MAX(data_date) FROM energy_trade_day")
        latest = cursor.fetchone()[0]
    start = FIRST_DAY if latest is None else max(FIRST_DAY, min(latest + ONE_DAY, today - 6 * ONE_DAY))
    next_request = 0.0
    while start <= today:
        end = min(today, start + timedelta(days=729))
        time.sleep(max(0, next_request - time.monotonic()))
        next_request = time.monotonic() + 31
        payload = fetch_json(API, {"country": "de", "start": start.isoformat(), "end": end.isoformat()})
        days = {} if payload is None else trade_days(payload, start, end)
        if not days:
            logging.warning("Stromhandel: Keine Werte von %s bis %s.", start, end)
            break
        store_trade_days(connection, days)
        logging.info("Stromhandel %s bis %s: %d Tage verarbeitet.", start, end, len(days))
        start = end + ONE_DAY
