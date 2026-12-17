"""Import the published German gas storage fill levels from GIE AGSI+."""

from datetime import date, datetime, timedelta
from decimal import Decimal, InvalidOperation
import logging
import time
from zoneinfo import ZoneInfo


API = "https://agsi.gie.eu/api"
COUNTRY = "DE"
FIRST_DAY = date(2011, 1, 1)
PAGE_SIZE = 300
ONE_DAY = timedelta(days=1)
BERLIN = ZoneInfo("Europe/Berlin")


def fetch_readings(fetch_json, api_key, start, end, before_request):
    params = {"country": COUNTRY, "from": start.isoformat(), "to": end.isoformat(), "size": PAGE_SIZE}
    response = fetch_json(
        API, params | {"page": 1},
        headers={
            "x-key": api_key,
            "Accept": "application/json",
            "User-Agent": "Energiemix/1.0 (+https://energiemix.yokunto.de)",
        },
        before_request=before_request, max_rate_retries=1,
    )
    if not isinstance(response, dict) or not isinstance(response.get("data"), list):
        raise RuntimeError("AGSI+ lieferte keine gültigen Tagesdaten.")
    if int(response["last_page"]) not in (0, 1):
        raise ValueError("AGSI+ meldet eine ungültige Seitenanzahl.")

    readings = {}
    for row in response["data"]:
        if row["code"].upper() != COUNTRY:
            raise ValueError("AGSI+ meldet ein unerwartetes Land.")
        day = date.fromisoformat(row["gasDayStart"])
        try:
            fill = Decimal(str(row.get("full")))
        except InvalidOperation:
            continue
        if start <= day <= end and fill.is_finite() and fill >= 0:
            readings[day] = fill
    return readings


def sync_gas_storage(connection, fetch_json, api_key, *, start=None, end=None):
    if not api_key or not api_key.strip() or "\r" in api_key or "\n" in api_key:
        raise ValueError("AGSI_API_KEY fehlt oder ist ungültig.")

    today = datetime.now(BERLIN).date()
    end = end or today
    if start is None:
        with connection.cursor() as cursor:
            cursor.execute("SELECT MAX(gas_day) FROM gas_storage_day WHERE country = %s", (COUNTRY,))
            latest = cursor.fetchone()[0]
        start = FIRST_DAY if latest is None else max(FIRST_DAY, min(latest, end) - 6 * ONE_DAY)
    if not FIRST_DAY <= start <= end <= today:
        raise ValueError("Ungültiger Zeitraum für den Gasspeicherimport.")

    next_request = 0.0

    def wait_between_requests():
        nonlocal next_request
        delay = next_request - time.monotonic()
        if delay > 0:
            time.sleep(delay)
        next_request = time.monotonic() + 1.1

    count = 0
    logging.info("Gasspeicherimport DE: %s bis %s.", start, end)
    while start <= end:
        block_end = min(end, start + (PAGE_SIZE - 1) * ONE_DAY)
        readings = fetch_readings(fetch_json, api_key, start, block_end, wait_between_requests)
        if readings:
            connection.begin()
            try:
                with connection.cursor() as cursor:
                    cursor.executemany(
                        "INSERT INTO gas_storage_day (country, gas_day, fill_percent) VALUES (%s, %s, %s) "
                        "ON DUPLICATE KEY UPDATE fill_percent = VALUES(fill_percent)",
                        [(COUNTRY, day, value) for day, value in sorted(readings.items())],
                    )
                connection.commit()
            except Exception:
                connection.rollback()
                raise
            count += len(readings)
        logging.info("Gasspeicher DE %s bis %s: %d Tageswerte verarbeitet.", start, block_end, len(readings))
        start = block_end + ONE_DAY
    logging.info("Gasspeicherimport DE beendet. %d Tageswerte verarbeitet.", count)
