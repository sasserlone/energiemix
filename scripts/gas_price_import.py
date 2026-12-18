"""Import the published ACER EU LNG price assessment."""

import csv
from datetime import date
from decimal import Decimal, InvalidOperation
import io
import logging
from urllib.request import urlopen


SOURCE = "https://aegis.acer.europa.eu/terminal/price_assessments/historical_data"
PRICE_COLUMN = "EU PRICE (EUR/MWh)"


def parse_prices(content):
    reader = csv.DictReader(io.StringIO(content))
    if not reader.fieldnames or not {"DATE", PRICE_COLUMN}.issubset(reader.fieldnames):
        raise ValueError("ACER-Preisspalten fehlen im CSV-Export.")

    prices = {}
    for row in reader:
        if row["DATE"] is None or row[PRICE_COLUMN] is None:
            raise ValueError("Unvollständige Zeile im ACER-CSV-Export.")
        day = date.fromisoformat(row["DATE"])
        value = row[PRICE_COLUMN].strip()
        if not value:
            continue
        try:
            price = Decimal(value)
        except InvalidOperation as error:
            raise ValueError(f"{day}: Ungültiger EU-LNG-Preis.") from error
        if not price.is_finite() or (day in prices and prices[day] != price):
            raise ValueError(f"{day}: Ungültiger oder mehrdeutiger EU-LNG-Preis.")
        prices[day] = price
    if not prices:
        raise ValueError("ACER lieferte keine EU-LNG-Preise.")

    return prices


def sync_gas_prices(connection):
    with urlopen(SOURCE, timeout=30) as response:
        encoding = response.headers.get_content_charset() or "utf-8-sig"
        prices = parse_prices(response.read().decode(encoding))

    with connection.cursor() as cursor:
        cursor.executemany(
            "INSERT INTO gas_price_day (data_date, eur_per_mwh) VALUES (%s, %s) "
            "ON DUPLICATE KEY UPDATE eur_per_mwh = VALUES(eur_per_mwh)",
            sorted(prices.items()),
        )
    logging.info("ACER EU LNG: %d Tagespreise von %s bis %s verarbeitet.", len(prices), min(prices), max(prices))
