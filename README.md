# Energiemix

Energiemix zeigt die öffentliche Nettostromerzeugung Deutschlands für einzelne Tage, Monate und Jahre sowie für die gesamte importierte Historie. Die Anwendung rechnet die Leistungswerte von Energy-Charts in GWh um und stellt Mengen und Anteile je Energieträger dar.

## Technik

Die Anwendung verwendet PHP 8.4 mit cURL, PDO MySQL, mbstring und PHP-Sitzungen, MariaDB sowie Apache mit HTTPS. Der Import läuft mit Python ab Version 3.11 und PyMySQL als systemd-Job. `public/` ist das Webroot. `public/index.php` enthält den Seitenrahmen. `public/modul.php` lädt die in `src/objects/Modules.php` registrierten Module aus `src/modules/`. Stylesheets liegen in `public/css/`. Die Strompreiskarte lädt Leaflet 1.9.4 und OpenStreetMap-Kartenkacheln im Browser. Die Gebotszonengrenzen liegen als lokale GeoJSON-Datei vor.

## Installation und Konfiguration

1. Apache auf `public/` als DocumentRoot und `index.php` als DirectoryIndex konfigurieren. Der PHP-Prozess benötigt Schreibzugriff auf den PHP-Sitzungsspeicher sowie ausgehenden HTTPS-Zugriff auf `api.energy-charts.info`. Für das Backup-Modul werden zusätzlich die PHP-Erweiterung `zip` und `mariadb-dump` aus dem Paket `mariadb-client` benötigt.
2. Im Projektstamm außerhalb des Webroots eine `.env` anlegen. PHP und der Python-Job müssen die Datei lesen können. Passwort und Datei gehören nicht ins Git-Repository.

   ```dotenv
   DB_USER=energiemix
   DB_PASSWORD=
   DB_NAME=energiemix
   AGSI_API_KEY=
   ```

   `DB_PASSWORD` mit dem Passwort des MariaDB-Dienstkontos befüllen. Standardmäßig nutzt die Anwendung `localhost`. Optional lassen sich `DB_HOST` und `DB_PORT` konfigurieren. Python verwendet für `localhost` den Socket `/run/mysqld/mysqld.sock`, der sich mit `DB_SOCKET` überschreiben lässt. Gesetzte gleichnamige Umgebungsvariablen haben Vorrang. Bei Werten mit Leerzeichen am Rand den gesamten Wert mit einfachen oder doppelten Anführungszeichen einschließen.

3. Die Datenbank `energiemix` bereitstellen und das Schema mit einem berechtigten MariaDB-Konto einspielen. Der Import kann wiederholt werden.

   ```sh
   sudo mariadb energiemix < database/users.sql
   sudo mariadb energiemix < database/energy_source_time.sql
   sudo mariadb energiemix < database/energy_source_group.sql
   sudo mariadb energiemix < database/energy_price.sql
   sudo mariadb energiemix < database/energy_price_map.sql
   sudo mariadb energiemix < database/energy_trade.sql
   sudo mariadb energiemix < database/gas_storage.sql
   sudo mariadb energiemix < database/gas_power.sql
   sudo mariadb energiemix < database/gas_price.sql
   ```

   Für das Nutzerschema kann alternativ ein Konto mit CREATE-Berechtigung `php scripts/users.php migrate` ausführen. Für den laufenden Betrieb braucht das Dienstkonto SELECT, INSERT und UPDATE auf `users`, SELECT, INSERT, UPDATE und DELETE auf `login_attempts`, SELECT und INSERT auf `energy_source_time` und `energy_source_day` sowie SELECT auf `energy_source_group`. Für die einmalige Migration braucht es zusätzlich SELECT auf der bisherigen Tabelle `historical_data`. Zum Ergänzen der Zusatzwerte für bereits importierte Tage braucht es UPDATE auf der Spalte `energy_source_day.indicators`.

   Bei einem Upgrade benennt `database/energy_source_time.sql` eine vorhandene `energy_source_date` direkt in `energy_source_time` um. Während des Upgrades Timer und Pfad-Unit des Imports anhalten und einen laufenden Import zuerst abschließen lassen. Nach dem Einspielen des Schemas SELECT und INSERT auf die umbenannte Tabelle vergeben. MariaDB überträgt tabellenbezogene Rechte bei der Umbenennung nicht. Die alten Rechte können anschließend entzogen und die Units wieder gestartet werden.

   Für den Preisimport benötigt das Dienstkonto SELECT, INSERT, UPDATE und DELETE auf `energy_price_time`. Auf `energy_price_day` und `energy_price_import` benötigt es SELECT, INSERT und UPDATE. Bei bestehenden Installationen das Preisschema und die Rechte vor dem ersten Lauf des aktualisierten Jobs einrichten.

   Für die zusätzlichen Preise der Preiskarte benötigt das Dienstkonto SELECT, INSERT und UPDATE auf `energy_price_map_day` sowie SELECT, INSERT und DELETE auf `energy_price_map_time`. Der bestehende Job aktualisiert die Tabellen. Für den gezielten Erstimport kann `sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py sync-pricemap` ausgeführt werden.

   Für den Stromhandel braucht das Dienstkonto SELECT, INSERT und DELETE auf `energy_trade_time` sowie SELECT, INSERT und UPDATE auf `energy_trade_day`. Der bestehende Job aktualisiert den Stromhandel. Ein gezielter Erstlauf ist mit `sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py sync-trade` möglich.

   Für die Gasspeicherwerte benötigt das Dienstkonto SELECT, INSERT und UPDATE auf `gas_storage_day`. Ein gezielter Erstlauf ist mit `sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py sync-gas-storage` möglich. Der reguläre Importjob ruft AGSI+ ebenfalls ab.

   Für die gesamte Nettostromerzeugung aus Erdgas benötigt das Dienstkonto SELECT, INSERT und UPDATE auf `gas_power_day`. Der reguläre Importjob aktualisiert die Tageswerte. Die Historie lässt sich mit `sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py sync-gas-power --from 2015-01-01` importieren.

   Für den EU-LNG-Preis benötigt das Dienstkonto SELECT, INSERT und UPDATE auf `gas_price_day` und ausgehenden HTTPS-Zugriff auf `aegis.acer.europa.eu`. Der reguläre Job lädt die öffentlich zugängliche ACER-Historie ohne API-Schlüssel. Ein gezielter Import ist mit `sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py sync-gas-prices` möglich.

4. Das erste Administratorkonto aus einem Terminal im Projektverzeichnis anlegen. Das Skript fragt das Passwort verdeckt ab und prüft beim Schreiben, ob die Nutzertabelle noch leer ist.

   ```sh
   php scripts/users.php create-admin BENUTZERNAME E-MAIL
   ```

5. Python-Treiber installieren. Bei einer bestehenden Installation die bisherige Historie einmal migrieren und erst danach den Job aktivieren. Bei einer Neuinstallation kann der Job die Historie direkt von Energy-Charts laden.

   ```sh
   sudo apt install python3-pymysql
   sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py migrate
   ```

   Die Migration lässt sich fortsetzen und wiederholen. Sie übernimmt abgeschlossene Tage aus `historical_data`. Bei aktiviertem `local_infile` verwendet sie transaktionale Sammelimporte. Das bisherige Schema steht weiterhin in `database/historical_data.sql`.

   Bei einem Upgrade mit bereits vorhandenen Tagessummen ergänzt nach dem Einspielen des aktualisierten Schemas dieser Befehl die Zusatzwerte aus den gespeicherten Messreihen:

   ```sh
   sudo -u www-data /usr/bin/python3 -B scripts/energy_import.py backfill-indicators
   ```

6. Die Units unter `deploy/systemd/` installieren. Sie verwenden den Projektpfad `/var/www/energiemix.yokunto.de` und den Benutzer `www-data`. Bei einer abweichenden Installation die Pfade und den Benutzer entsprechend anpassen.

   ```sh
   sudo install -d -o www-data -g www-data -m 0750 /var/lib/energiemix
   sudo install -d -o www-data -g www-data -m 0750 /var/lib/energiemix/backups
   sudo install -m 0644 deploy/systemd/energiemix-import.{service,timer,path} /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now energiemix-import.timer energiemix-import.path
   sudo systemctl start energiemix-import.service
   ```

   `/var/lib/energiemix/backups` ist die Ablage für die ZIP-Backups. Ein abweichender Pfad lässt sich über `BACKUP_DIR` in der `.env` setzen. Das Verzeichnis muss für den PHP-Prozess beschreibbar sein und außerhalb des Webroots liegen.

## Darstellung

Strommix, Stromhandel und Preiskarte verwenden denselben kompakten Kopfbereich mit einheitlicher Titelgröße und denselben Abständen.

Der Seitenkopf mit der Hauptnavigation bleibt beim Scrollen am oberen Fensterrand sichtbar. Navigation und Seiteninhalt nutzen 90 % der Fensterbreite. Das Sonne-Mond-Symbol wechselt für alle Module zwischen Tag- und Nachtmodus, einschließlich Diagrammen, Formularen und Preiskarte. Im Nachtmodus sind die Flächen und Kartenkacheln grau. Die Diagramme und die Preiszonen behalten ihre Datenfarben. Ohne eigene Auswahl gilt die Systemeinstellung für helle oder dunkle Darstellung. Eine manuelle Auswahl wird lokal im Browser gespeichert und für weitere Seiten übernommen.

## Module

| Modul | Aufruf | Funktion |
| --- | --- | --- |
| Strommix | `/` oder `/?modul=strommix` | Öffentliche Übersicht mit vier Umschaltern für Tagesmix, Monatsmix, Jahresmix und Gesamtmix im Diagrammbereich. Die Ansichten bieten Torte, Balken und Flächen. |
| Stromhandel | `/?modul=stromhandel` | Deutsche Stromimporte und Stromexporte in GWh als Balken-, Linien- oder Tortendiagramm für Tag, Monat, Jahr und Gesamtzeitraum. |
| Preiskarte | `/?modul=pricemap` | Day-Ahead-Preise in €/MWh als OpenStreetMap, Balken- oder Liniendiagramm mit Zeitregler und Preistabelle für Tag, Monat, Jahr und Gesamtzeitraum. |
| Gasspeicher | `/?modul=gasspeicher` | Füllstand seit 2011, tägliche Füllstandsänderung, Stromerzeugung aus Erdgas und EU-LNG-Preis. |
| Anmeldung | `/?modul=anmeldung` | Anmeldung mit Benutzername und Passwort. Die Abmeldung erfolgt über die Hauptnavigation. Pro IP-Adresse sind acht Anmeldeversuche innerhalb von fünf Minuten möglich. |
| Import | `/?modul=import` | Administratoren können den täglichen Python-Job für Erzeugungsdaten und Börsenstrompreise anfordern. Das Textfeld zeigt das Serverprotokoll. |
| Backup | `/?modul=backup` | Administratoren erstellen ein ZIP-Archiv mit einem vollständigen SQL-Dump aller Tabellen, laden es herunter und löschen nicht mehr benötigte Archive. |
| Nutzerverwaltung | `/?modul=userverwaltung` | Administratoren sehen die Konten, legen weitere Konten an und bearbeiten E-Mail-Adresse, Passwort und Rolle. |

Ein Benutzerkonto erhält Zugriff auf die öffentlichen Module und kann sich anmelden. Die Rolle Administrator schaltet den Import, das Backup und die Nutzerverwaltung frei. Administratoren können ihre eigene Rolle nicht ändern. Ein neues Passwort beendet die bestehenden Sitzungen des betroffenen Kontos.

Die Anwendung erwartet mindestens 12 Zeichen und höchstens 72 UTF-8-Bytes pro Passwort. Sie speichert Passwort-Hashes und verwendet für schreibende Formulare CSRF-Tokens.

## Backups

Das Modul `backup` steht ausschließlich Administratoren zur Verfügung. Es erstellt mit `mariadb-dump` einen vollständigen Dump der Datenbank `energiemix` mit Struktur und Daten und legt ihn als deflate-komprimiertes ZIP-Archiv ab. Der Dateiname lautet `energiemix-JJJJ-MM-TT_HHMMSS.zip`; darin liegt die Datei `energiemix-JJJJ-MM-TT_HHMMSS.sql`. Die Zugangsdaten übergibt das Modul in einer temporären, nur für den Dienstprozess lesbaren Optionsdatei, damit das Passwort nicht in der Prozessliste erscheint. Der Export läuft in einer Transaktion und sperrt die Tabellen nicht.

Die Seite listet die vorhandenen Archive mit Datum und Größe, bietet den Download an und löscht Archive auf Anforderung. Eine automatische Aufbewahrungsfrist gibt es nicht. Für den aktuellen Datenbestand von rund 1 GB benötigt ein Backup etwa eine Minute; die Ausführung läuft ohne PHP-Zeitlimit, damit der Export auch bei einem Browser-Timeout abgeschlossen wird. Das Dienstkonto benötigt SELECT auf allen Tabellen, was für den laufenden Betrieb bereits vergeben ist.

Wiederherstellung (Beispiel, überschreibt die vorhandenen Tabellen):

```sh
sudo apt install unzip
unzip -p /var/lib/energiemix/backups/energiemix-2026-12-12_190633.zip | sudo mariadb
```

Das Archiv enthält `CREATE DATABASE IF NOT EXISTS energiemix` und `USE energiemix`; die Wiederherstellung schreibt daher in die Datenbank `energiemix`. Für einen Test in einer anderen Datenbank diese beiden Zeilen ersetzen.

## Gasspeicher

Der Importjob lädt den aggregierten deutschen Füllstand aus `https://agsi.gie.eu/api` und speichert ihn pro Land und Gastag in MariaDB (`gas_storage_day`). `AGSI_API_KEY` steht in der serverseitigen `.env` oder in der gleichnamigen Umgebungsvariable. Der Python-Job sendet den Schlüssel im `x-key`-Header und braucht ausgehenden HTTPS-Zugriff auf `agsi.gie.eu`. Das Modul liest die gespeicherten Werte aus MariaDB. [GIE AGSI+-API-Dokumentation](https://www.gie.eu/transparency-platform/GIE_API_documentation_v007.pdf)

Das Diagramm verwendet den Gastag `gasDayStart` und den prozentualen Füllstand `full`. **Jahr** zeigt das laufende Kalenderjahr und bis zu fünf frühere Jahre auf derselben Monatsachse. Der 29. Februar erhält in Schaltjahren einen eigenen Punkt. **Gesamt** zeichnet alle gespeicherten Tageswerte von 2011 bis heute in einer durchgehenden Zeitachse. In beiden Ansichten zeigt ein Tooltip den Gastag und die verfügbaren Füllstände. Die aufklappbare Tabelle zeigt unter **Jahr** die Tageswerte nebeneinander und unter **Gesamt** den letzten gemeldeten Füllstand je Jahr.

Die oberen Tabs wechseln zwischen **Füllstand**, **Zufluss & Entnahme** und **Stromerzeugung**. Eine horizontale Linie trennt die Tabs von der Intervallsteuerung. Unter **Zufluss & Entnahme → Jahr** lässt sich ein einzelnes Kalenderjahr per Eingabefeld oder Pfeilbuttons wählen. **Gesamt** zeigt alle Tagesänderungen im verfügbaren Zeitraum. Das Balkendiagramm zeigt die Änderung des Füllstands gegenüber dem vorherigen Gastag in Prozentpunkten. Orange steht für einen Anstieg, Blau für einen Rückgang. Die gestrichelte Linie zeigt den Mittelwert des gewählten Jahres bzw. des Gesamtzeitraums. Fehlt einer der beiden Messwerte, bleibt die Tagesänderung leer. Tooltip und Tabelle zeigen die berechneten Tagesänderungen.

**Stromerzeugung** vergleicht die öffentliche und die gesamte Nettostromerzeugung aus Erdgas in Deutschland in GWh pro Kalendertag. **Jahr** bietet eine Kalenderjahrauswahl ab 2015 und **Gesamt** zeigt die Tageshistorie seit 2015. Die öffentliche Reihe stammt aus `energy_source_day`. Der Job integriert die MW-Messwerte aus `/v2/total_power` über vollständige Berliner Kalendertage und speichert die gesamte Erzeugung einschließlich industrieller Eigenerzeugung in `gas_power_day`. Der geschätzte Erdgaseinsatz beträgt das 1,9-Fache der gesamten Nettoerzeugung. Die gestrichelte Linie zeigt den Mittelwert der gesamten Nettoerzeugung. [Energy-Charts API](https://api.energy-charts.info/)

**EU-Gaspreis** zeigt die ACER-Preisbewertung für Flüssigerdgas (LNG) in der EU in €/MWh als Linienchart mit Tageswerten und Mittelwertlinie. **Jahr** bietet die Auswahl ab 2023, **Gesamt** zeigt alle veröffentlichten Preiswerte. Der Import übernimmt die Spalte `EU PRICE (EUR/MWh)` aus dem öffentlichen ACER-CSV und speichert den Preis je Veröffentlichungsdatum. Tage ohne veröffentlichten Preis bleiben in Tooltip und Tabelle ohne Messwert. Die Reihe bezieht sich auf LNG-Lieferungen in die EU. [ACER TERMINAL](https://aegis.acer.europa.eu/terminal/price_assessments)

Der Erstimport lädt Tageswerte ab 2011 in Blöcken von höchstens 300 Gastagen. Der bestehende tägliche Job ergänzt neue Gastage und prüft die sechs Tage vor dem letzten gespeicherten Gastag sowie diesen Gastag erneut. Korrigierte Füllstände ersetzen vorhandene Werte. Ausfälle lassen den zuletzt gespeicherten Stand verfügbar. Mit `sync-gas-storage --from JJJJ-MM-TT --to JJJJ-MM-TT` lässt sich ein bestimmter Zeitraum erneut laden.

## Historische Daten

`energy_source_time` speichert je Messintervall und API-Reihe eine Zeile mit `id`, `date_time`, `energy_typ` und `power`. `date_time` bezeichnet den Intervallbeginn in UTC. `energy_typ` ist die Reihen-ID aus `/v2/public_power`. `power` enthält den Originalwert (für Erzeugungsreihen MW, für Anteilsreihen Prozent). Fehlende Messwerte bleiben SQL-NULL. Der Eindeutigkeitsschlüssel liegt auf Zeit und Reihen-ID.

`energy_source_day` hält je Berliner Kalendertag die Intervalllänge, die Erzeugungssummen in GWh und Summen und Messwertzahlen der Zusatzreihen. Der Job schreibt Messzeilen und Tagessummen atomar. Er übernimmt nur Tage mit Erzeugungsdaten für alle erwarteten Intervalle. An Tagen der Zeitumstellung werden bei 15-Minuten-Daten 92 oder 100 Intervalle erwartet. `historical_data` bleibt als Migrationsquelle erhalten.

Der Job läuft täglich um 03:15 Uhr in der Zeitzone Europe/Berlin. Er ergänzt fehlende abgeschlossene Tage seit dem letzten gespeicherten Datum und prüft zusätzlich die letzten sieben abgeschlossenen Tage. Bei leerer Datenbank beginnt er am 02.01.2015. Pro API-Aufruf verarbeitet er bis zu zwei Jahre. Bei HTTP 429 wartet er mindestens 60 Sekunden und berücksichtigt einen höheren `Retry-After`-Wert. Das Protokoll liegt unter `/var/lib/energiemix/import.log`.

Der laufende Tagesmix verwendet vorrangig die Erzeugungsmesswerte der Energy-Charts-API. Bei einem API-Fehler nutzt er das öffentliche Wochen-Webdiagramm desselben Anbieters als Ersatzquelle und kennzeichnet das im Datenstand. Der Webserver hält API-Antworten fünf Minuten im Zustandsverzeichnis bereit (`/var/lib/energiemix/public-power.json` oder unter `ENERGIEMIX_IMPORT_STATE_DIR`). Solange ein Ersatzstand angezeigt wird, fragt er bei Seitenaufrufen nach einer Minute erneut zuerst die API ab. Sind beide Abrufe gestört, zeigt der Tagesmix den zuletzt gespeicherten Stand desselben Liefertags an. Der ausgewiesene Datenstand bezieht sich auf das letzte vollständige Messintervall.

### Stromhandel

Das Modul Stromhandel liest geplante kommerzielle Stromflüsse aus dem Energy-Charts-Endpunkt `/v2/cbet`. Der Importjob trennt pro Messintervall positive und negative Werte je Grenze, rechnet GW mit der Intervalllänge in GWh um und summiert beide Richtungen separat. `energy_trade_time` speichert die Intervallwerte in UTC. `energy_trade_day` speichert die Berliner Tagesmengen und die Zeitabdeckung. Der Erstimport beginnt am 01.01.2015. Folgeläufe ergänzen neue Daten und aktualisieren die letzten sieben Tage einschließlich des laufenden Tages.

Der Tageshandel zeigt Stunden, der Monatshandel Tage, der Jahreshandel Monate und der Gesamthandel Jahre. Die Bedienleiste enthält „Intervall“, „Charts“ und die Zeitauswahl für Tag, Monat oder Jahr. Die Auswahl im Kalender oder eine bestätigte Eingabe lädt den gewählten Zeitraum direkt. Die Zeitauswahl und die Pfeile behalten die gewählte Diagrammansicht bei.

Im Balkendiagramm steht der Import über und der Export unter der Nulllinie. Das Liniendiagramm zeigt beide Mengen auf derselben GWh-Skala ab null. Die Fläche zwischen den Linien übernimmt die Farbe der jeweils größeren Menge und wechselt am Schnittpunkt. Einzelne Zeiträume verlinken auf die feinere Ansicht. Fehlende und unvollständige Zeiträume sind markiert, Datenlücken unterbrechen Linien und Flächen. Die Torte zeigt die Import- und Exportanteile an der gesamten erfassten Handelsmenge im gewählten Zeitraum. Der Tageshandel öffnet den neuesten verfügbaren Tag.

### Börsenstrompreise

Im selben Lauf lädt der Job Day-Ahead-Preise aus `/v2/price` für die im [Energy-Charts-Katalog](https://api.energy-charts.info/openapi.json) aufgeführten Gebotszonen. `kurzel` enthält die Gebotszone, etwa `DE-LU`, `DE-AT-LU` oder `DK1`. Der erste Suchzeitraum beginnt am 01.01.2000. Gespeichert werden die tatsächlich vorhandenen Preise. Folgeläufe holen versäumte Tage auf und aktualisieren das Zeitfenster von sechs Tagen vor heute bis einschließlich morgen, soweit die Preise vorliegen. Der Preisimport wartet zwischen Anfragen mindestens 31 Sekunden. `energy_price_import` hält den zuletzt erfolgreich geprüften Zeitraum je Gebotszone fest, damit ein abgebrochener Erstimport beim nächsten Lauf fortgesetzt werden kann.

`energy_price_time` hält `id`, `date_time` (Intervallbeginn in UTC), `kurzel` und `price` (Originalwährung je MWh). Die Währung steht je Gebotszone als ISO-Kürzel in `energy_price_import.currency`, etwa EUR oder UAH. Die native Stunden- oder Viertelstundenauflösung und negative Preise bleiben erhalten. `energy_price_day` speichert je Lieferdatum in der von der API für die Gebotszone angegebenen Zeitzone den nach Intervalllänge gewichteten Tagespreis, Minimum, Maximum, Anzahl bepreister Intervalle und Anzahl bepreister Minuten. Fehlende Preise fließen nicht in die Mittelwerte ein. Ein unvollständiger API-Abruf überschreibt keinen Tag mit bereits größerer Abdeckung. Einzelwerte, Tagespreise und Fortschritt werden je Gebotszone in einer Transaktion geschrieben.

Die Preise liegen intern in der Datenbank. Die API weist je Gebotszone die Nutzungsbedingungen aus. Für die offen lizenzierten Reihen sind Energy-Charts (Fraunhofer ISE) und Bundesnetzagentur | SMARD.de die Quellen. Für andere Gebotszonen erlaubt die API die private und interne Nutzung. [Energy-Charts API – Day-Ahead-Preise](https://api.energy-charts.info/#/prices%20v2/handler_v2_price_get)

Die Preiskarte zeigt 48 geografische Gebotszonen. Die Intervallwahl steht über der Preisüberschrift. Der Liefertag wird über `date=JJJJ-MM-TT` gewählt. Standard ist der heutige Berliner Kalendertag. Für morgen erscheinen Werte, sobald sie importiert wurden. Die gemeinsame Gebotszone `DE-AT-LU` gilt bis einschließlich 30.09.2018 und wird in periodischen Mitteln getrennt von `DE-LU` und `AT` geführt. Für Mittel- und Süditalien zeigt die Karte die Grenzen zum Ende des gewählten Zeitabschnitts. Graue Flächen stehen für Gebotszonen ohne verfügbaren Preis in der jeweiligen Ansicht. Karte und Preistabelle nennen die Quellen je Wert. [Grenzdaten und Lizenzen](public/data/european-price-zones-LICENSE.txt)

Die öffentliche Karte verwendet die offen lizenzierten Tagespreise aus `energy_price_day` und die getrennt gespeicherten Werte aus `energy_price_map_day`. Der Importjob berechnet für vier norwegische und drei schwedische Gebotszonen Tagesmittel in EUR aus vollständigen Preisintervallen von gestern bis morgen. Für weitere Märkte mit landesweiter Preiszone verwendet er die veröffentlichten nationalen Tagesmittel von Ember. Diese erscheinen gemäß dem jeweiligen Veröffentlichungsstand. Angemeldete Konten mit der Rolle `user` oder `admin` sehen zusätzlich die intern nutzbaren Preise in EUR aus `energy_price_day`. Diese Ansicht wird privat ausgeliefert und darf von Caches nicht gespeichert werden. [Hva koster strømmen?](https://www.hvakosterstrommen.no/strompris-api), [Elpriset just nu](https://www.elprisetjustnu.se/elpris-api), [Ember](https://ember-energy.org/data/european-wholesale-electricity-price-data/)

Im Intervall „Tag“ wechselt der Zeitregler in Viertelstundenschritten durch den gewählten Berliner Liefertag. Karte und Preistabelle verwenden dabei die geltenden Intervalle aus `energy_price_time` sowie die ergänzenden norwegischen und schwedischen Intervalle aus `energy_price_map_time`. Historische Stundenpreise gelten für die gesamte Stunde. Die beiden 02-Uhr-Stunden im Herbst sind durch MESZ und MEZ unterscheidbar. Zonen mit reinen Tagesmitteln oder fehlenden Intervallpreisen bleiben in der Uhrzeitansicht grau.

Im Intervall „Monat“ (`interval=month&month=JJJJ-MM`) zeigt der Regler Tagesmittel, im Intervall „Jahr“ (`interval=year&year=JJJJ`) Monatsmittel und im Intervall „Gesamt“ (`interval=all`) Jahresmittel ab 2015. Die Mittelwerte je Gebotszone verwenden die verfügbaren Tagespreise, gewichtet nach bepreisten Minuten. Ergänzende Tagesmittel ohne Minutenangabe zählen als ganzer Tag und ergänzen fehlende zulässige Primärwerte. Die Farbskala bleibt beim Verschieben innerhalb einer Regleransicht konstant. Die erste Position und die Schaltfläche daneben führen zum Mittel des gesamten gewählten Zeitraums. Die Zugriffsregeln für öffentliche und interne Preise gelten für alle Intervalle.

Die Chart-Schalter hinter „Intervall“ öffnen Balken (`view=bars`), Linien (`view=line`) oder die Karte (`view=map`, Standard). Das Balkendiagramm sortiert die Gebotszonen der aktuellen Reglerposition nach Preis absteigend. Fehlende Preise stehen als Striche am Ende. Das Liniendiagramm zeigt den gesamten gewählten Zeitraum und markiert die Reglerposition. Die verfügbaren Gebotszonen lassen sich einzeln ein- und ausblenden. Linien, Punkte und Legende verwenden je Gebotszone dieselbe Farbe, deren Helligkeit sich an den Tag- und Nachtmodus anpasst. Vorausgewählt sind die im Zeitraum gültigen Deutschland-Zonen `DE-LU` und gegebenenfalls `DE-AT-LU`. Fehlende Preise unterbrechen die Linien. Die Preisdiagramme passen sich der verfügbaren Breite an und verwenden dieselbe Achsenschriftgröße wie Strommix und Stromhandel.

Die Zonenauswahl nutzt Umschaltbuttons mit Länderflaggen. Mehrere Gebotszonen eines Landes teilen dieselbe Flagge. Bei länderübergreifenden Zonen bestimmt das führende Länderkürzel die Flagge. Die aktiven Buttons sind in ihrer Linienfarbe markiert. Beim Darüberfahren erscheinen der vollständige Name und das Kürzel. Der Tooltip im Liniendiagramm markiert den nächstgelegenen Zeitpunkt und zeigt die Werte aller ausgewählten Gebotszonen in €/MWh. Die lokal eingebundenen Flaggen stammen aus flag-icons v7.7.0. [Lizenz der Flaggen](public/assets/flags/LICENSE.txt)

Die Zonenauswahl steht direkt über dem Liniendiagramm. Sie zeigt nur Gebotszonen mit einem Wert für jeden Schritt der gewählten Auflösung. Historische Zonen werden für die Schritte geprüft, in denen sie gültig waren. In laufenden Monats-, Jahres- und Gesamtansichten zählen bereits begonnene Schritte und künftige Schritte, für die Preise vorliegen.

Die Preisachse im Linien- und Balkendiagramm verwendet Vielfache von 10 €/MWh als Grenzen und Beschriftungen. Tooltip und Preistabelle zeigen die Preise mit zwei Nachkommastellen.

Preise für bevorstehende Lieferzeiten sind veröffentlichte Day-Ahead-Preise. Der Regler steht neben der Zeitraumüberschrift und nennt den ersten Lieferzeitpunkt mit verfügbaren künftigen Preisen. Im Liniendiagramm markieren eine getönte Fläche und eine gestrichelte Grenze den entsprechenden Bereich der ausgewählten Zonen. Die Anzeige rückt beim Beginn eines Lieferintervalls weiter. [EPEX SPOT zum Day-Ahead-Handel](https://www.epexspot.com/sites/default/files/2024-02/Trading%20brochure%202024.pdf#page=5)

Die Zahl der Gebotszonen steht auf einer eigenen Zeile. Die Position des Reglers und der Day-Ahead-Markierung bleibt beim Ändern der Auswahl stabil.

### Darstellung der Erzeugungsdaten

Der Tagesmix liest importierte Tage aus MariaDB. Der laufende Tag und fehlende historische Tage können weiterhin direkt bei der API angezeigt werden. Die Übernahme in die Datenbank erfolgt durch den Python-Job.

Der Umschalter der Mixmodule bietet Balkendiagramm (`view=bars`), Flächendiagramm (`view=area`) und Tortendiagramm (`view=pie`). Balken und Flächen stapeln dieselben Energieträgergruppen auf derselben Skala. Erneuerbare liegen unten, darüber folgen Fossile und gegebenenfalls Kernenergie oder weitere Gruppen. Sonstige bilden die oberste Schicht. Die Flächen verbinden benachbarte Werte und unterbrechen die Darstellung bei fehlenden Werten. Beide Zeitreihenansichten bieten GWh (`unit=gwh`) und den prozentualen Anteil an der erfassten Erzeugung des jeweiligen Intervalls (`unit=percent`). Beim Zeitraum- oder Einheitenwechsel bleibt der Diagrammtyp erhalten. Links zu einem feineren Zeitraum übernehmen aus der Flächenansicht auch die Einheit.

„Strommix Deutschland“ öffnet standardmäßig den Tagesmix. Die Schaltflächen „Tag“, „Monat“, „Jahr“ und „Gesamt“ verwenden `mix=tagesmix`, `mix=monatsmix`, `mix=jahresmix` und `mix=gesamtmix`. Sie übernehmen Diagrammtyp, Einheit und die Auswahl der Preislinie. Die bisherigen Links mit einem der vier Modulnamen als `modul`-Parameter öffnen weiterhin die entsprechende Ansicht. Die Diagrammwahl und der Nachtmodus verwenden lokal eingebundene Lucide-Symbole mit Tooltips. [Lizenz der Symbole](public/assets/lucide-LICENSE.txt)

Die gemeinsame Bedienleiste zeigt zuerst „Intervall“ und daneben „Chart“. Im Tages-, Monats- und Jahresmix folgt die Zeitauswahl als dritte Gruppe. Die Auswahl im Kalender oder eine bestätigte Eingabe lädt den gewählten Zeitraum direkt. Die Pfeile neben dem Feld wechseln zum vorherigen oder nächsten Tag, Monat oder Jahr. Beide Wege behalten Diagrammtyp, Einheit und die Auswahl der Preislinie bei. Ab dem aktuellen Zeitraum ist der Vorwärtspfeil deaktiviert. Die Bedienelemente sind gleich hoch und in einer Zeile bündig ausgerichtet. Bei wenig Platz brechen die Gruppen in die nächste Zeile um. Der Gesamtmix umfasst alle importierten Jahre.

In der Balken- und Flächenansicht blendet der Schalter „Börsenstrompreis einblenden“ (`price=1`) die Day-Ahead-Preiskurve mit einer eigenen rechten Achse in €/MWh ein. Die Anzeige liest ausschließlich die gespeicherten Werte für Deutschland aus MariaDB. Bis einschließlich 30.09.2018 verwendet sie `DE-AT-LU`, ab dem 01.10.2018 `DE-LU`. Im Tagesmix bleibt die ursprüngliche Stunden- oder Viertelstundenauflösung erhalten. Monats-, Jahres- und Gesamtmix zeigen Tages-, Monats- beziehungsweise Jahresmittel. Mittel über mehrere Tage werden nach bepreisten Minuten gewichtet. Fehlende Preise unterbrechen die Linie und negative Preise erscheinen auf der Preisskala. Die Auswahl bleibt bei Zeitraum-, Einheiten- und Ansichtswechseln erhalten. Die Preise stammen von Bundesnetzagentur | SMARD.de über Energy-Charts.info.

Der gewählte Zeitraum und die Datenabdeckung stehen in allen vier Ansichten in einer kleinen Statuszeile unter dem Diagramm. Im Tagesmix steht bei laufender Erfassung auch die Uhrzeit des letzten Datenstands dort.

Im Tagesmix ist das Tortendiagramm die Standardansicht. Die Balken- und Flächenansicht summieren die Energie aus abgeschlossenen Messintervallen je Berliner Stunde. Fehlende und unvollständige Stunden sind markiert. Bei der Zeitumstellung enthält das Diagramm 23 oder 25 Stunden. Die beiden 02-Uhr-Stunden im Herbst erscheinen getrennt.

Unter der Energieträgertabelle stehen Netzlast, Residuallast, die Erneuerbaren-Anteile an Netzlast und Erzeugung, der Stromverbrauch der Pumpspeicher und der Saldo des grenzüberschreitenden Stromhandels. Die Leistungsreihen werden über die abgeschlossenen Intervalle in GWh summiert. Die Prozentreihen zeigen den arithmetischen Mittelwert der verfügbaren Intervalle. Der Pumpspeicherverbrauch wird mit umgekehrtem API-Vorzeichen als Verbrauch dargestellt. Beim Handelssaldo steht Plus für Nettoimport und Minus für Nettoexport.

Der Strommix ordnet jeder Erzeugungsreihe über `energy_source_group.energy_source` eine Kategorie aus `energy_category` zu. `energy_group` enthält die feinere Zuordnung, etwa Wind oder Kohle. Alle drei Diagrammtypen bieten dieselben Symbolbuttons mit Tooltips für die Aufschlüsselung. „Kategorie“ (`resolution=category`, Standard) bündelt nach `energy_category`, „Gruppiert“ (`resolution=group`) nach `energy_group` und „Detail“ (`resolution=detail`) zeigt jede Erzeugungsreihe einzeln. Gruppen und Einzelreihen verwenden unterschiedliche Farbtöne ihrer Kategorien. Die gewählte Aufschlüsselung bleibt beim Wechsel von Zeitraum, Diagrammtyp, Einheit oder Preiseinblendung erhalten. Die zusammengefassten Ansichten weisen nicht zugeordnete Erzeugungsreihen als „Sonstige“ aus. Das Installationsschema ergänzt fehlende Zuordnungen. Die zusätzlichen Tageswerte bleiben eigene Kennzahlen.

Die Tooltips der Balken- und Flächendiagramme zeigen pro Zeitraum alle in der Legende aufgeführten Energieträger in je einer Zeile, entsprechend ihrer Lage im Diagramm von oben nach unten. Energieträger ohne Beitrag zum jeweiligen Zeitraum erscheinen mit null.

Die Aufschlüsselungsbuttons der Torte stehen direkt über den Sektoren im Diagrammbereich. Sie ändern die Sektoren. Die Tabelle daneben zeigt bei jeder Aufschlüsselung die Kategorien in fester Reihenfolge. Erneuerbare stehen zuerst, danach folgen Fossile, gegebenenfalls Kernenergie und zuletzt Sonstige.

In den Tabellen neben der Torte lassen sich die Gruppen per Mausklick oder Tastatur aufklappen. Die eingerückten Reihen zeigen die GWh je Energieträger und dessen Anteil an der gesamten Erzeugung des gewählten Zeitraums.

Die Stundenbalken öffnen standardmäßig in GWh (`view=bars&unit=gwh`). In der Prozentansicht (`view=bars&unit=percent`) steht ein voller Balken für die gesamte erfasste Erzeugung dieser Stunde. Bei unvollständigen Stunden beziehen sich die Anteile auf die verfügbaren Messwerte. Beim Datums- oder Diagrammwechsel bleibt die Einheit ausgewählt.

Der Monatsmix liest den gewählten Kalendermonat aus den Tagessummen in `energy_source_day`. Beim Öffnen erscheint der laufende Monat als Balkendiagramm. Tage ohne gespeicherte Werte sind dort markiert. Jeder vorhandene Balken verlinkt auf den Tagesmix für dieses Datum. Die Tortenansicht summiert die GWh der gespeicherten Tage je Energieträger und berechnet die Anteile aus diesen Summen. Bei einem Monatswechsel bleibt die gewählte Ansicht erhalten.

Der Jahresmix verwendet dieselbe Datenbank und beginnt mit dem laufenden Berliner Kalenderjahr. Beim Jahreswechsel bleibt die gewählte Diagrammansicht erhalten. Die Jahrestorte fasst die gespeicherten Tage zusammen. Die Monatsbalken unterscheiden vollständige Monate, unvollständige Monate und Monate ohne Daten. Bei unvollständigen Monaten entspricht der Balken der Summe der erfassten Tage.

Im Monats- und Jahresmix zeigen die Balken standardmäßig GWh. Mit `unit=percent` werden die Anteile pro Balken auf die erfasste Erzeugung des jeweiligen Tages beziehungsweise Monats bezogen. Die gewählte Einheit bleibt beim Wechsel des Zeitraums oder der Diagrammansicht erhalten.

Der Gesamtmix bestimmt den Gesamtzeitraum anhand des frühesten und neuesten Eintrags in `energy_source_day`. Unvollständige Jahre werden mit einem Stern markiert. Ihre Balken beruhen auf den gespeicherten Tagen. Die Prozentansicht verwendet die erfasste Erzeugung des jeweiligen Jahres als Bezugsgröße.

Monats-, Jahres- und Gesamtmix verwenden dieselben Energieträgergruppen wie der Tagesmix. Unter der Energieträgertabelle stehen jeweils die sechs Zusatzwerte des gewählten Zeitraums. Energiemengen werden summiert. Erneuerbaren-Anteile werden über die verfügbaren Messintervalle gemittelt, gewichtet nach Intervalllänge. Die Auswertung nutzt die gespeicherten Tage in MariaDB.
