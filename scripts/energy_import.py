#!/usr/bin/env python3
"""Move stored Energy-Charts days into interval rows and update them from the API."""

import argparse
from collections import defaultdict
from contextlib import nullcontext
from datetime import UTC, date, datetime, time as clock_time, timedelta
from email.utils import parsedate_to_datetime
import json
import logging
import math
import os
from pathlib import Path
import re
from tempfile import NamedTemporaryFile
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen
from zoneinfo import ZoneInfo

import pymysql
from energy_price_import import sync_prices
from energy_trade_import import sync_trade
from gas_price_import import sync_gas_prices
from gas_storage_import import sync_gas_storage
from price_map_import import sync_price_map


ROOT = Path(__file__).resolve().parents[1]
BERLIN = ZoneInfo("Europe/Berlin")
ONE_DAY = timedelta(days=1)
FIRST_FULL_DAY = date(2015, 1, 2)
API = "https://api.energy-charts.info/v2/public_power"
TOTAL_POWER_API = "https://api.energy-charts.info/v2/total_power"
GENERATORS = frozenset(json.loads((ROOT / "config/energy-sources.json").read_text()))
INDICATORS = tuple(json.loads((ROOT / "config/energy-indicators.json").read_text()))
STATE_DIR = Path("/var/lib/energiemix")


def read_settings():
    settings = {}
    path = ROOT / ".env"
    if path.is_file():
        for line in path.read_text().splitlines():
            match = re.fullmatch(r"\s*(DB_[A-Z_]+|AGSI_API_KEY)\s*=\s*(.*)", line)
            if match:
                key, value = match.groups()
                value = value.strip()
                if len(value) >= 2 and value[0] in "'\"" and value[0] == value[-1]:
                    value = value[1:-1]
                settings[key] = value

    def setting(key, default=None):
        return os.environ.get(key, settings.get(key, default))

    return setting


def connect(*, local_infile=False):
    setting = read_settings()
    host = setting("DB_HOST", "localhost")
    required = [setting(key) for key in ("DB_NAME", "DB_USER", "DB_PASSWORD")]
    if not required[0] or not required[1] or required[2] is None:
        raise ValueError("DB_NAME, DB_USER und DB_PASSWORD müssen konfiguriert sein.")
    return pymysql.connect(
        host=host, port=int(setting("DB_PORT", "3306")),
        unix_socket=setting("DB_SOCKET", "/run/mysqld/mysqld.sock") if host == "localhost" else None,
        database=required[0], user=required[1], password=required[2],
        charset="utf8mb4", autocommit=True, connect_timeout=5, local_infile=local_infile,
    )


def interval_minutes(payload):
    minutes = payload.get("interval_minutes")
    if payload.get("unit") != "MW" or type(minutes) is not int or not 1 <= minutes <= 1440:
        raise ValueError("Unerwartete Einheit oder Intervalllänge von Energy-Charts.")
    return minutes


def utc_timestamp(record):
    stamp = datetime.fromisoformat(record["timestamp"])
    if stamp.tzinfo is None or stamp.microsecond:
        raise ValueError("Energy-Charts lieferte einen ungültigen Zeitstempel.")
    return stamp.astimezone(UTC)


def normalize_day(day, minutes, records, *, require_positive=True):
    start = datetime.combine(day, clock_time.min, BERLIN).astimezone(UTC)
    end = datetime.combine(day + ONE_DAY, clock_time.min, BERLIN).astimezone(UTC)
    duration = timedelta(minutes=minutes)
    rows_by_time = {}
    observed = set()
    totals = defaultdict(float)
    for record in records:
        stamp = utc_timestamp(record)
        if stamp < start or stamp + duration > end or (stamp - start) % duration or stamp in observed:
            continue
        values = record["values"]
        for source, power in values.items():
            if re.fullmatch(r"[a-z0-9_]{1,80}", source) is None:
                raise ValueError(f"{day}: Ungültiger Energieträger.")
            if power is not None and (type(power) not in (int, float) or not math.isfinite(power)):
                raise ValueError(f"{day}: Ungültiger Messwert.")
            if source in GENERATORS and power is not None:
                totals[source] += power * minutes / 60 / 1000
                observed.add(stamp)

        rows_by_time.setdefault(stamp, {}).update(values)

    if len(observed) != (end - start) // duration or (require_positive and not any(value > 0 for value in totals.values())):
        return None

    rows = [
        (stamp.replace(tzinfo=None), source, power)
        for stamp, readings in sorted(rows_by_time.items())
        for source, power in sorted(readings.items())
    ]
    return day, minutes, dict(totals), rows


def store_days(connection, days, *, bulk=False):
    with (NamedTemporaryFile(mode="w", encoding="ascii") if bulk else nullcontext()) as batch:
        if batch is not None:
            for _, _, _, rows in days:
                for stamp, source, power in rows:
                    value = r"\N" if power is None else str(power)
                    batch.write(f"{stamp}\t{source}\t{value}\n")
            batch.flush()

        connection.begin()
        try:
            with connection.cursor() as cursor:
                if batch is not None:
                    cursor.execute(
                        "LOAD DATA LOCAL INFILE %s INTO TABLE energy_source_time (date_time, energy_typ, power)",
                        (batch.name,),
                    )
                    if cursor.warning_count or cursor.rowcount != sum(len(day[3]) for day in days):
                        raise RuntimeError("Die Anzahl der importierten Messwerte stimmt nicht.")
                for day, minutes, totals, rows in days:
                    if batch is None:
                        cursor.executemany(
                            "INSERT INTO energy_source_time (date_time, energy_typ, power) VALUES (%s, %s, %s)", rows
                        )
                    stats = {}
                    for _, source, power in rows:
                        if source in INDICATORS and power is not None:
                            readings = stats.setdefault(source, [0.0, 0])
                            readings[0] += power
                            readings[1] += 1
                    cursor.execute(
                        "INSERT INTO energy_source_day (data_date, interval_minutes, totals, indicators) "
                        "VALUES (%s, %s, %s, %s)",
                        (day, minutes, json.dumps(totals, separators=(",", ":"), allow_nan=False),
                         json.dumps(stats, separators=(",", ":"), allow_nan=False)),
                    )
            connection.commit()
        except Exception:
            connection.rollback()
            raise


def migrate(connection):
    with connection.cursor() as cursor:
        cursor.execute("SELECT @@local_infile")
        bulk = bool(cursor.fetchone()[0])
        cursor.execute(
            "SELECT h.data_date FROM historical_data h LEFT JOIN energy_source_day d "
            "ON d.data_date = h.data_date WHERE d.data_date IS NULL ORDER BY h.data_date"
        )
        pending = [row[0] for row in cursor]
    logging.info("Migration: %d Tage offen.", len(pending))

    total_rows = 0
    for offset in range(0, len(pending), 64):
        batch = pending[offset:offset + 64]
        with connection.cursor() as cursor:
            cursor.execute(
                "SELECT data_date, payload FROM historical_data WHERE data_date IN ("
                + ", ".join(["%s"] * len(batch)) + ") ORDER BY data_date", batch,
            )
            days = []
            for day, encoded in cursor:
                payload = json.loads(encoded)
                parsed = normalize_day(day, interval_minutes(payload), payload["data"])
                if parsed is None:
                    raise ValueError(f"Historische Werte für {day} sind unvollständig.")
                days.append(parsed)
        store_days(connection, days, bulk=bulk)
        total_rows += sum(len(day[3]) for day in days)
        if offset % 128 == 0 or offset + len(days) == len(pending):
            logging.info("Migration: %d/%d Tage, %d Messwerte.", offset + len(days), len(pending), total_rows)


def backfill_indicators(connection):
    with connection.cursor() as cursor:
        cursor.execute("SELECT data_date FROM energy_source_day WHERE indicators IS NULL ORDER BY data_date")
        pending = [row[0] for row in cursor]
        logging.info("Zusatzwerte: %d Tage offen.", len(pending))
        series = ", ".join(["%s"] * len(INDICATORS))
        for offset in range(0, len(pending), 128):
            updates = []
            for day in pending[offset:offset + 128]:
                start = datetime.combine(day, clock_time.min, BERLIN).astimezone(UTC).replace(tzinfo=None)
                end = datetime.combine(day + ONE_DAY, clock_time.min, BERLIN).astimezone(UTC).replace(tzinfo=None)
                cursor.execute(
                    "SELECT energy_typ, SUM(power), COUNT(power) FROM energy_source_time "
                    f"WHERE date_time >= %s AND date_time < %s AND energy_typ IN ({series}) "
                    "AND power IS NOT NULL GROUP BY energy_typ",
                    (start, end, *INDICATORS),
                )
                stats = {source: [float(total), count] for source, total, count in cursor}
                updates.append((json.dumps(stats, separators=(",", ":"), allow_nan=False), day))

            connection.begin()
            try:
                cursor.executemany("UPDATE energy_source_day SET indicators = %s WHERE data_date = %s AND indicators IS NULL", updates)
                connection.commit()
            except Exception:
                connection.rollback()
                raise
        logging.info("Zusatzwerte für %d Tage übernommen.", len(pending))


def retry_seconds(value):
    if not value:
        return 60
    try:
        seconds = int(value)
    except ValueError:
        try:
            seconds = math.ceil((parsedate_to_datetime(value) - datetime.now(UTC)).total_seconds())
        except (ValueError, TypeError, OverflowError):
            seconds = 60
    return max(60, seconds)


def fetch_block(start, end):
    return fetch_json(API, {'country': 'de', 'start': start.isoformat(), 'end': end.isoformat()})


def fetch_json(endpoint, params=None, *, before_request=None, headers=None, max_rate_retries=None):
    url = f"{endpoint}?{urlencode(params)}" if params else endpoint
    request = Request(url, headers=headers) if headers else url
    rate_retries = 0
    while True:
        if before_request is not None:
            before_request()
        try:
            with urlopen(request, timeout=60) as response:
                return json.load(response)
        except HTTPError as error:
            if error.code == 404:
                error.close()
                return None
            if error.code != 429 or (max_rate_retries is not None and rate_retries >= max_rate_retries):
                raise
            rate_retries += 1
            delay = retry_seconds(error.headers.get("Retry-After"))
            error.close()
            logging.warning("HTTP 429 für %s %s. Neuer Versuch in %d Sekunden.", endpoint, params or '', delay)
            time.sleep(delay)


def sync(connection, end=None):
    if end is None:
        end = datetime.now(BERLIN).date() - ONE_DAY
    with connection.cursor() as cursor:
        cursor.execute("SELECT MAX(data_date) FROM energy_source_day")
        latest = cursor.fetchone()[0]
        start = FIRST_FULL_DAY if latest is None else max(FIRST_FULL_DAY, min(latest + ONE_DAY, end - 6 * ONE_DAY))
        cursor.execute("SELECT data_date FROM energy_source_day WHERE data_date BETWEEN %s AND %s", (start, end))
        existing = {row[0] for row in cursor}

    missing = [start + timedelta(days=n) for n in range((end - start).days + 1)
               if start + timedelta(days=n) not in existing]
    if not missing:
        logging.info("Import: Alle geprüften Tage bis %s sind bereits gespeichert.", end)
        return

    logging.info("Import gestartet. %d fehlende Tage von %s bis %s.", len(missing), missing[0], missing[-1])
    next_request = 0.0
    saved = 0
    while missing:
        start = missing[0]
        limit = start.replace(year=start.year + 2, day=28 if (start.month, start.day) == (2, 29) else start.day)
        batch = [day for day in missing if day < limit]
        missing = missing[len(batch):]
        if next_request > time.monotonic():
            time.sleep(max(0, next_request - time.monotonic()))
        payload = fetch_block(start, batch[-1])
        next_request = time.monotonic() + 60
        if payload is None or payload.get("data") == []:
            logging.warning("Keine Werte für %s bis %s verfügbar.", start, batch[-1])
            continue

        minutes = interval_minutes(payload)
        pending = set(batch)
        records_by_day = defaultdict(list)
        for record in payload["data"]:
            day = utc_timestamp(record).astimezone(BERLIN).date()
            if day in pending:
                records_by_day[day].append(record)
        del payload

        for day in batch:
            parsed = normalize_day(day, minutes, records_by_day.pop(day, []))
            if parsed is None:
                logging.warning("%s: Unvollständige Messwerte, bleibt für einen späteren Import offen.", day)
                continue
            store_days(connection, [parsed])
            saved += 1
        logging.info("Block %s bis %s verarbeitet. Insgesamt %d Tage gespeichert.", start, batch[-1], saved)

    logging.info("Import beendet. %d Tage neu gespeichert.", saved)


def sync_gas_power(connection, *, start=None, end=None):
    last_complete_day = datetime.now(BERLIN).date() - ONE_DAY
    end = end or last_complete_day
    first_day = date(2015, 1, 1)
    if start is None:
        with connection.cursor() as cursor:
            cursor.execute("SELECT MAX(data_date) FROM gas_power_day")
            latest = cursor.fetchone()[0]
        start = max(first_day, min(latest or end, end) - 6 * ONE_DAY)
    if not first_day <= start <= end <= last_complete_day:
        raise ValueError("Ungültiger Zeitraum für die Nettoerzeugung aus Erdgas.")

    while start <= end:
        block_end = min(end, date(start.year + 1, 12, 31))
        payload = fetch_json(TOTAL_POWER_API, {
            "country": "de", "start": start.isoformat(), "end": block_end.isoformat(),
        }, max_rate_retries=2)
        if payload is not None:
            minutes = interval_minutes(payload)
            records_by_day = defaultdict(list)
            for record in payload["data"]:
                power = record["values"].get("fossil_gas")
                if power is not None:
                    stamp = utc_timestamp(record)
                    day = stamp.astimezone(BERLIN).date()
                    if start <= day <= block_end:
                        records_by_day[day].append({"timestamp": record["timestamp"], "values": {"fossil_gas": power}})
            del payload
            readings = []
            for day, records in sorted(records_by_day.items()):
                # The public importer checks timestamp coverage against the local day, including DST.
                normalized = normalize_day(day, minutes, records, require_positive=False)
                if normalized is not None:
                    readings.append((day, normalized[2]["fossil_gas"]))
            if readings:
                with connection.cursor() as cursor:
                    cursor.executemany(
                        "INSERT INTO gas_power_day (data_date, total_gwh) VALUES (%s, %s) "
                        "ON DUPLICATE KEY UPDATE total_gwh = VALUES(total_gwh)", readings,
                    )
            logging.info("Nettoerzeugung aus Erdgas %s bis %s: %d vollständige Tage.", start, block_end, len(readings))
        start = block_end + ONE_DAY
        if start <= end:
            time.sleep(31)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("migrate", "sync", "backfill-indicators", "sync-pricemap", "sync-trade", "sync-gas-storage", "sync-gas-power", "sync-gas-prices"))
    parser.add_argument("--from", dest="start", type=date.fromisoformat, help="Erster Tag für sync-gas-storage oder sync-gas-power")
    parser.add_argument("--to", dest="end", type=date.fromisoformat, help="Letzter Tag für sync-gas-storage oder sync-gas-power")
    args = parser.parse_args()
    command = args.command
    if command not in ("sync-gas-storage", "sync-gas-power") and (args.start is not None or args.end is not None):
        parser.error("--from und --to gelten nur für sync-gas-storage und sync-gas-power.")
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    try:
        with connect(local_infile=command == "migrate") as connection:
            with connection.cursor() as cursor:
                cursor.execute("SELECT GET_LOCK(CONCAT(DATABASE(), ':energy-import'), 0)")
                if cursor.fetchone()[0] != 1:
                    logging.warning("Ein Import oder eine Migration ist bereits aktiv.")
                    return 1
            if command == "sync":
                (STATE_DIR / "import.request").unlink(missing_ok=True)
                try:
                    sync_gas_storage(connection, fetch_json, read_settings()("AGSI_API_KEY"))
                except (ValueError, KeyError, TypeError, OSError, RuntimeError, pymysql.MySQLError) as error:
                    logging.error("Gasspeicherimport fehlgeschlagen: %s", error)
                try:
                    sync_gas_prices(connection)
                except (ValueError, OSError, pymysql.MySQLError) as error:
                    logging.error("Import der EU-LNG-Preise fehlgeschlagen: %s", error)
                sync(connection)
                try:
                    sync_gas_power(connection)
                except (ValueError, KeyError, TypeError, OSError, RuntimeError, pymysql.MySQLError) as error:
                    logging.error("Import der Nettoerzeugung aus Erdgas fehlgeschlagen: %s", error)
                try:
                    sync_trade(connection, fetch_json)
                except (ValueError, KeyError, TypeError, OSError, RuntimeError, pymysql.MySQLError) as error:
                    logging.error("Stromhandelsimport fehlgeschlagen: %s", error)
                try:
                    sync_price_map(connection)
                except (RuntimeError, pymysql.MySQLError) as error:
                    logging.error("Preiskartenimport fehlgeschlagen: %s", error)
                sync_prices(connection, fetch_json)
            elif command == "migrate":
                migrate(connection)
            elif command == "sync-pricemap":
                sync_price_map(connection)
            elif command == "sync-trade":
                sync_trade(connection, fetch_json)
            elif command == "sync-gas-storage":
                sync_gas_storage(connection, fetch_json, read_settings()("AGSI_API_KEY"), start=args.start, end=args.end)
            elif command == "sync-gas-power":
                sync_gas_power(connection, start=args.start, end=args.end)
            elif command == "sync-gas-prices":
                sync_gas_prices(connection)
            else:
                backfill_indicators(connection)
    except (ValueError, KeyError, TypeError, OSError, RuntimeError, pymysql.MySQLError) as error:
        logging.error("%s fehlgeschlagen: %s", command, error)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
