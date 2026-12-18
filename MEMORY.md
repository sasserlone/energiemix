# Projektstand

## 11.12.2026

- Die Startseite unter `public/index.php` zeigt den täglichen Strommix der öffentlichen Nettostromerzeugung Deutschlands. Sie öffnet den laufenden Kalendertag in der Zeitzone Europe/Berlin und bietet eine Datumsauswahl. Das Tortendiagramm und die Tabelle verwenden dieselben Tagesmengen. `public/style.css` enthält das Layout und die Darstellung des Diagramms. Die bisherige Platzhalterseite `public/index.html` wurde entfernt.
- `src/energy-mix.php` ruft `/v2/public_power?country=de` von Energy-Charts serverseitig per PHP-cURL ab. Die Berechnung verwendet die Intervalllänge der API und rechnet MW in GWh um. Sie berücksichtigt abgeschlossene Intervalle und Erzeugungsreihen mit positiver Tagessumme. Last, Stromhandel und der Stromverbrauch der Pumpspeicher gehen nicht in die Erzeugung ein. Der Datenstand weist bei Teiltagen die verfügbare Zahl der Intervalle aus. Die Seite nennt Energy-Charts.info und die Lizenz CC BY 4.0.
- Die Apache-VHosts `/etc/apache2/sites-available/energiemix.yokunto.de.conf` und `/etc/apache2/sites-available/energiemix.yokunto.de-le-ssl.conf` verwenden jetzt `DirectoryIndex index.php`. Apache-Konfiguration geprüft und Dienst neu geladen.
- PHP-Syntaxprüfung, Berechnung mit Beispieldaten, Live-API-Prüfungen für Tage mit 92, 96 und 100 Viertelstunden sowie HTTP-Prüfungen für Startseite, historische und ungültige Datumsangaben, CSS und internes PHP-Modul bestanden. Keine UI-Tests durchgeführt.

### Modulstruktur nach dem Vorbild von www.yokunto.de

- `public/index.php` enthält den Seitenrahmen. `public/modul.php` lädt aus `src/modules/` ausschließlich registrierte Module. `src/objects/Modules.php` registriert `tagesmix` als Standardmodul. Das Modul ist über `/`, `/?modul=tagesmix` und als HTML-Fragment über `/modul.php?modul=tagesmix` erreichbar. Bestehende Datumslinks funktionieren weiter.
- `src/modules/tagesmix.php` enthält Datumsauswahl, Datenstand, Tortendiagramm, Tabelle und Quellenangabe. API-Abruf und Berechnung liegen in `src/objects/EnergyMix.php`. `src/objects/View.php` enthält die Ausgabehelfer. Das Stylesheet liegt jetzt unter `public/css/styles.css`.
- PHP-Syntaxprüfung, HTTP-Prüfungen für Routen und Statuscodes, Vergleich der bisherigen PHP-Ausgabe mit gespeicherten API-Daten und PHP-Prüfung eines simulierten API-Ausfalls bestanden. Der Live-Abruf war erfolgreich, bei Wiederholungen lieferte Energy-Charts HTTP 429. Keine UI-Tests durchgeführt.

### Anmeldung und Nutzerverwaltung

- Die Module `anmeldung` und `userverwaltung` sind registriert. Die Nutzerverwaltung prüft Administratorrechte im gemeinsamen Modul-Router und erneut bei schreibenden Aktionen. Sie ermöglicht Kontenanlage und Änderungen an E-Mail, Passwort und Rolle. Der öffentliche Tagesmix bleibt ohne Anmeldung aufrufbar.
- Anmeldung und Verwaltung verwenden PHP-Sitzungen, Passwort-Hashes, CSRF-Tokens und eine Begrenzung auf acht Anmeldeversuche je IP in fünf Minuten. Eine Passwortänderung widerruft bestehende Sitzungen des betroffenen Kontos. Administratoren können ihre eigene Rolle nicht ändern.
- Die vorhandene `public/.env` wurde in den Projektstamm verschoben, auf `0640` für `admin:www-data` gesetzt und über `.gitignore` von Git ausgeschlossen. `config/database.php` verwendet die vorhandenen `DB_*`-Werte. Die Datenbank `energiemix` enthält die Tabellen `users` und `login_attempts`. Da `energiemix@%` das Passwort aus der Datei nicht akzeptierte und nur USAGE hatte, wurde `energiemix@localhost` mit dem Passwort aus der Datei und den benötigten Tabellenrechten eingerichtet.
- Die Ersteinrichtung erfolgt mit `php scripts/users.php create-admin BENUTZERNAME E-MAIL` im Terminal. Auf dem Server wurde kein Anwendungskonto angelegt. Installation, Konfiguration und Modulzugänge stehen in `README.md`.
- PHP-Syntax, DB-Zugriff unter `www-data`, Schreibsperre, Passwortvalidierung und Sitzungswechsel, Drosselung mit temporärer Tabelle und die HTTP-Statuscodes der öffentlichen und geschützten Routen geprüft. Die `.env` ist über HTTP nicht abrufbar. Die Nutzertabelle blieb leer. Keine UI-Tests durchgeführt.

### Historische Daten und Import

- Das Administratormodul `import` übernimmt bis zu 31 aufeinanderfolgende Kalendertage vor heute aus Energy-Charts. Der Import überspringt gespeicherte Tage, ruft den fehlenden Bereich gebündelt ab und meldet Tage mit unvollständigen oder fehlenden Daten.
- `database/historical_data.sql` legt `historical_data` an. Die Tabelle enthält je Berliner Kalendertag einen JSON-Datensatz mit Messintervallen, Intervalllänge und Einheit. Der Primärschlüssel verhindert Duplikate und bestehende Datensätze bleiben beim erneuten Import erhalten.
- Der Tagesmix liest vergangene Tage zuerst aus MariaDB und speichert vollständige Live-Daten bei einem fehlenden historischen Eintrag. Der laufende Tag kommt von der API. Der öffentliche Tagesmix fällt bei DB-Fehlern auf die API zurück.
- Das Schema wurde auf dem Server eingespielt. `energiemix@localhost` hat SELECT und INSERT auf `historical_data`. Ein Live-Import speicherte den 10.11.2026 bis 10.12.2026, der anschließende Tagesaufruf ergänzte den 09.11.2026.
- PHP-Syntax, Datumsgrenzen, Sommer- und Winterzeit mit 92 und 100 Intervallen, fehlende und unvollständige API-Daten, Wiederholungsimporte ohne API-Aufruf, der Cache-Aufbau durch den Tagesmix, Rückfall bei DB-Ausfall, Import-POST mit CSRF-Prüfung und HTTP-Zugriffsschutz geprüft. Keine UI-Tests oder Testkonten.

### Monatsmix

- Das öffentliche Modul `monatsmix` ist in der Hauptnavigation verlinkt. Es öffnet den laufenden Berliner Kalendermonat und bietet eine Monatsauswahl. Jede Tagesmenge in GWh erscheint als gestapelter Balken, dessen Segmente die Farben und Erzeugungsmengen der Energieträger aus dem Tagesmix verwenden.
- `HistoricalData::findRange()` liest den Monat mit einer Bereichsabfrage aus `historical_data`. Die Ansicht verwendet die vorhandene Tagesberechnung, markiert fehlende Tage und verlinkt gespeicherte Tage mit dem Tagesmix. Die Monatsansicht benötigt keinen Live-Abruf von Energy-Charts.
- PHP-Syntax, HTTP-Statuscodes für gültige, fehlende und ungültige Monate sowie ein simulierter DB-Fehler geprüft. Die Ausgabe für einen vollständigen Monat lief ohne cURL. Monatsgrenzen, 31 Tagesplätze, fehlende Tage und die GWh-Segmenthöhe am Tag der Zeitumstellung wurden anhand gespeicherter Werte geprüft. Keine UI-Tests durchgeführt und keine Testkonten angelegt.

### Tortenansicht im Monatsmix

- Im Monatsmix lässt sich zwischen Balkendiagramm und Tortendiagramm umschalten. Balken sind die Standardansicht. Die Ansichten sind über `view=bars` und `view=pie` verlinkt. Die Umschaltung erhält den Monat, die Datumsauswahl erhält die gewählte Ansicht.
- Die Monatstorte summiert die GWh je Energieträger aus den gespeicherten Tagen und berechnet daraus die Anteile. Bei unvollständigen Monaten bezieht sich die Summe auf die erfassten Tage. Tagesmix und Monatsmix verwenden für Torte und Wertetabelle das gemeinsame Template `src/modules/mix-pie.php`.
- PHP-Syntax und HTTP-Routen geprüft. Die serverseitige Ausgabe wurde auf Ansichtswechsel, Monatswerte und gewichtete Anteile, leere und unvollständige Monate sowie unveränderte Tageswerte geprüft. Die Monatstorte lief ohne cURL. Keine UI-Tests oder Testkonten.

### Jahresmix

- Das öffentliche Modul `jahresmix` bietet eine Jahresauswahl und verwendet mit dem Monatsmix die gemeinsame Vorlage `src/modules/period-mix.php`. Die Standardansicht zeigt die in MariaDB gespeicherte Erzeugung als gestapelte Monatsbalken. Die Balken verlinken auf den jeweiligen Monatsmix. Unvollständige Monate sind mit einem Stern markiert, fehlende Monate mit einem grauen Strich.
- Die Jahrestorte summiert die GWh pro Energieträger aus den gespeicherten Tagen des gewählten Jahres und berechnet die Anteile aus den Jahressummen. Beide Ansichten lesen ausschließlich aus `historical_data`.
- PHP-Syntax und HTTP-Statuscodes geprüft. Für 2025 wurden zwölf Monatsbalken, die Monatssumme für Oktober, die Jahressumme und der gewichtete Solaranteil gegen MariaDB geprüft. Weitere Prüfungen umfassten ein leeres Schaltjahr, einen unvollständigen Monat, einen simulierten DB-Ausfall, beide Jahresansichten ohne cURL und den Vergleich der Monatsdiagramme mit der bisherigen Ausgabe. Keine UI-Tests oder Testkonten.

### Fortlaufender historischer Import

- Der bisherige Bereichsimport wurde durch einen Startknopf und ein Protokoll im Textfeld ersetzt. Die POST-Route bleibt auf Administratoren beschränkt und prüft das CSRF-Token. Sie sucht in `historical_data` den jüngsten fehlenden abgeschlossenen Tag ab gestern, überspringt vorhandene Tage und bearbeitet pro Anfrage einen Tag. Die Untergrenze dieses API-Endpunkts liegt beim 01.01.2015. Unvollständige Tage werden protokolliert und bei einem später gestarteten Lauf erneut berücksichtigt.
- Das Skript `public/js/import.js` wartet zwischen den Startzeitpunkten zweier Abrufe mindestens zwei Sekunden. HTTP 429 wird vom PHP-Endpunkt mit `Retry-After: 60` und dem betroffenen Datum zurückgegeben. Das Skript setzt nach einer Minute am selben Tag fort. Der Lauf kann über die Schaltfläche gestoppt werden und benötigt die geöffnete Seite.
- PHP- und JavaScript-Syntax, Gastzugriff auf Import und reguläre Datenansichten, JSON-Endpunkt mit temporärer MariaDB-Tabelle und simulierten API-Antworten sowie der Zwei-Sekunden-Takt und die 429-Wartezeit mit virtuellen Timern geprüft. Bei der Datenbankprüfung war der 31.12.2023 der jüngste fehlende Tag. Keine UI-Tests oder Testkonten.

### Zweijahresblöcke im Minutentakt

- Der Einzelimport im Zwei-Sekunden-Takt wurde durch einen Abruf pro Minute mit bis zu zwei Jahren ersetzt. Jeder Block endet am jüngsten fehlenden Tag im Suchzeitraum. Gespeicherte Einträge im Block bleiben erhalten. Ergebnis und unvollständige Tage stehen im Protokoll. Danach sucht der Import vor dem Block weiter, frühestens bis zum 01.01.2015.
- Bei HTTP 429 wird derselbe Block nach mindestens 60 Sekunden erneut versucht. Ein höherer Wert aus `Retry-After` hat Vorrang. Ein zuvor geöffneter Import-Tab mit der alten Einzelimport-Logik wird zum Neuladen aufgefordert. Für Blockanfragen beträgt das cURL-Zeitlimit 45 Sekunden. PHP erhöht das Speicherlimit bei Bedarf nur in der Importanfrage auf 384 MiB.
- Energy-Charts lieferte für 19.12.2021 bis 18.12.2023 alle 730 Tage und 70.080 Intervalle in einer Antwort von rund 42 MB. Der Import derselben Antwort in eine temporäre Tabelle prüfte 729 Neueinträge, den Erhalt eines vorhandenen Tages und 92 bzw. 100 Intervalle an Tagen der Zeitumstellung. Die Verarbeitung benötigte rund 9 Sekunden bei 232 MiB PHP-Spitze. PHP- und JavaScript-Syntax, HTTP-Zugriffsschutz, Blockwechsel, früher Zeitbereich, Minutentakt und 429-Wartezeit mit virtuellen Timern geprüft. Keine UI-Tests oder Testkonten.

### Stundenbalken im Tagesmix

- Der Tagesmix bietet neben der bisherigen Tagestorte gestapelte Stundenbalken in GWh. `EnergyMix::calculateDailyMix()` ermittelt die Stundenwerte bei Bedarf aus denselben Messintervallen. Datum und Diagrammansicht bleiben beim Umschalten bzw. bei der Datumsauswahl erhalten. Die Torte bleibt die Standardansicht.
- `day-bars.php` markiert unvollständige und fehlende Stunden und zeigt bei der Zeitumstellung 23 bzw. 25 Stunden. Die beiden 02-Uhr-Stunden im Herbst werden getrennt dargestellt. Tages-, Monats- und Jahresmix verwenden `mix-bars.php` für die Balken und `mix-views.php` für die Umschaltung.
- PHP-Syntax, HTTP-Statuscodes, Stunde aus gespeicherten Viertelstundenwerten, Sommer- und Winterzeit sowie fehlende, doppelte und noch laufende Messintervalle geprüft. Die Ausgabe der Tagesmix-Torte und die bisherigen Balkensegmente in Monats- und Jahresmix wurden verglichen. Keine UI-Tests oder Testkonten.

### GWh- und Prozentansicht der Stundenbalken

- Die Stundenbalken im Tagesmix bieten einen Schalter zwischen GWh (`unit=gwh`, Standard) und Prozent (`unit=percent`). Die Prozentachse reicht von 0 bis 100. Jeder Abschnitt wird durch die Summe der erfassten Erzeugung seiner Stunde geteilt. Tooltips und zugängliche Beschreibungen geben die Werte in der gewählten Einheit an.
- Die Einheit bleibt beim Datumswechsel und beim Wechsel zur Torte und zurück erhalten. Fehlende Stunden bleiben markiert, unvollständige Stunden beziehen sich auf die verfügbaren Messwerte. Für Stunden mit 0 GWh ist kein Prozentabschnitt darstellbar. Monats- und Jahresbalken behalten die GWh-Skala.
- PHP-Syntax, HTTP-Statuscodes, Monats- und Tagesroute, Erhalt der Auswahl und Summe der Prozentsegmente je Stunde anhand gespeicherter Werte geprüft. Teilstunden, fehlende Messwerte und 0 GWh wurden mit Beispieldaten geprüft. Keine UI-Tests oder Testkonten.

### GWh- und Prozentansicht im Monats- und Jahresmix

- Die Tagesbalken im Monatsmix und die Monatsbalken im Jahresmix nutzen denselben Einheitenschalter wie die Stundenbalken. Die Standardansicht bleibt GWh. Prozentanteile beziehen sich jeweils auf die erfasste Erzeugung des einzelnen Balkens. Für Teilmonate werden die gespeicherten Tage als Bezugsgröße erläutert. Die Auswahl bleibt beim Wechsel des Zeitraums und der Diagrammansicht erhalten.
- Das gemeinsame Template erzeugt Segmentbeschriftungen und zugängliche Prozentangaben für alle Balkenansichten. PHP-Syntax, HTTP-Routen, Auswahl und 100-Prozent-Summen anhand eines vollständigen Monats und Jahres geprüft. Einzelne Solar-Anteile und der Hinweis für einen Teilmonat wurden gegen gespeicherte Werte geprüft. Keine UI-Tests oder Testkonten.

### Gesamtmix über alle importierten Jahre

- Das öffentliche Modul `gesamtmix` verwendet dieselbe Diagrammvorlage wie Monats- und Jahresmix. Die Balken gruppieren die gespeicherten Tageswerte nach Jahr. Sie sind in GWh und Prozent verfügbar und verlinken auf das jeweilige Jahr. Die Gesamttorte summiert die Werte je Energieträger über die importierte Historie. Unvollständige und fehlende Jahre sind markiert.
- `HistoricalData::dateBounds()` bestimmt den Zeitraum anhand der vorhandenen Einträge. `findRange()` liest die Messwerte ungepuffert und stellt beim Abschluss die vorherige PDO-Einstellung wieder her. Dadurch benötigt der Gesamtmix keine API-Aufrufe und hält nur die Jahressummen im Speicher.
- PHP-Syntax, HTTP-Routen, zwölf Jahresbalken für 2015–2026, 100-Prozent-Summen, Gesamterzeugung und Solaranteil gegen MariaDB geprüft. Leere und lückenhafte Historien wurden in temporären Tabellen geprüft. Beim vollständigen Abruf ohne cURL wurden rund 2 MiB PHP-Spitze und 8,6 Sekunden gemessen. Keine UI-Tests oder Testkonten.

### Normalisierte Messwerte und Python-Importjob

- `database/energy_source_date.sql` legt `energy_source_date` mit Zeitstempel in UTC, API-Reihen-ID und Originalwert an. `energy_source_day` speichert Intervalllänge und Tagessummen je Energieträger. Beide Tabellen werden gemeinsam in einer Transaktion geschrieben. `historical_data` bleibt als Quelle der wiederholbaren Migration erhalten.
- `scripts/energy_import.py` migriert Altbestände in Batches und lädt künftig fehlende abgeschlossene Tage aus Energy-Charts. Ein MariaDB-Lock verhindert gleichzeitige Läufe. Der Job prüft die letzten sieben abgeschlossenen Tage und holt bei einem Rückstand fehlende Tage nach. Bei HTTP 429 beachtet er `Retry-After` und wartet mindestens 60 Sekunden. Python und PHP teilen die Erzeugungsreihen aus `config/energy-sources.json`.
- Die systemd-Units unter `deploy/systemd/` sind installiert. `energiemix-import.timer` läuft täglich um 03:15 Uhr Europe/Berlin. `energiemix-import.path` startet den Job bei manueller Anforderung aus dem geschützten Importmodul. Das Serverprotokoll liegt unter `/var/lib/energiemix/import.log`. Der erste Lauf über die Pfad-Unit endete erfolgreich und fand keine fehlenden Tage.
- Auf dem Server wurden 4.362 Tage vom 02.01.2015 bis 11.12.2026 übertragen. Quelle und Ziel enthalten jeweils 9.037.824 Messwerte und 93.896 fehlende Werte. Der Wiederholungslauf der Migration fand 0 offene Tage. Die Diagramme verwenden die neuen Tabellen. Die Tagesansicht kann fehlende oder laufende Tage live anzeigen, gespeichert wird ausschließlich durch Python.
- PHP-, JavaScript- und Python-Syntax, systemd-Units, HTTP-Routen und Zugriffsschutz geprüft. UTC-Zeiten an der Zeitumstellung, SQL-NULL, Transaktionsrollback, API-Liveabruf, Python-Direktimport in temporäre Tabellen und 429-Wartezeit geprüft. Drei repräsentative Diagrammausgaben entsprechen der bisherigen Historie. Keine UI-Tests oder Testkonten.

## 12.12.2026

### Backup-Modul

- Das Administratormodul `backup` (`/?modul=backup`) erstellt mit `mariadb-dump` einen vollständigen Dump der Datenbank `energiemix` und legt ihn als ZIP unter `/var/lib/energiemix/backups` ab. Ein abweichender Pfad lässt sich über `BACKUP_DIR` in der `.env` setzen. `config/database.php` liest dafür jetzt alle `[A-Z_]+`-Schlüssel aus der `.env` und liefert zusätzlich `backup_dir`.
- `src/objects/Backup.php` startet `mariadb-dump` per `proc_open` mit Array-Kommando, also ohne Shell. Die Zugangsdaten stehen in einer temporären `--defaults-file`-Datei (0600) im Backup-Verzeichnis, damit das Passwort nicht in `ps` erscheint. Optionen: `--single-transaction --quick --skip-lock-tables --default-character-set=utf8mb4 --databases energiemix`.
- Der Dump landet zuerst in einer temporären `.dump-*`-Datei im Zielverzeichnis und wird dann per ZipArchive als `energiemix-JJJJ-MM-TT_HHMMSS.sql` in `energiemix-JJJJ-MM-TT_HHMMSS.zip` gepackt. Das Archiv wird erst nach Erfolg umbenannt, temporäre Dateien werden im `finally` gelöscht. Eine `flock`-Sperre auf `.backup.lock` verhindert parallele Läufe.
- Deflate-Stufe 1 ist bewusst gesetzt: Messung am 12.12.2026 bei 794 MB Dump – Stufe 1 braucht 18 s und ergibt 131 MB, Stufe 6 und 9 brauchen je rund 209 s bei 104 MB. Der Export selbst dauert 43–48 s, der gesamte Vorgang bei 9,0 Mio. Zeilen rund 63 s.
- Der Server war während der Messungen I/O-limitiert (zeitweise nur etwa 4 MB/s beim Lesen und Schreiben); die ZIP-Dauer schwankte dadurch stark zwischen 18 und 211 s. `ZipArchive::open()` liefert im Fehlerfall einen Code statt `true` und scheitert sonst still mit `numFiles = 0`.
- Download läuft über `?modul=backup&aktion=download&datei=...` mit `session_write_close()`, `ob_end_clean()` und `readfile()`. Dateinamen werden gegen `^energiemix-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?\.zip$` geprüft, damit kein Pfadwechsel möglich ist. Erstellen und Löschen prüfen das CSRF-Token; der Adminschutz kommt aus `Modules::requiresAdmin` und einer erneuten Rollenprüfung im Modul.
- Geprüft: PHP-Syntax, Gast-Zugriff (403), Admin-Ausgabe, CSRF-Fehler, unbekannte Aktion, ungültiger Downloadname, Traversal-Versuch, Sperre bei parallelem Lauf sowie Erstellen, Auflisten und Löschen eines Backups. Ein vollständiger Restore des ZIP-Archivs in eine temporäre Datenbank ergab identische Zeilenzahlen in allen fünf Tabellen (9.037.824 / 4.362 / 4.362 / 1 / 1); der Import dauerte wegen der I/O-Last etwa 19 Minuten. `unzip` fehlt auf dem Server, entpackt wurde mit `ZipArchive::extractTo`; die Testdatenbank und alle Testdateien wurden entfernt. Keine UI-Tests, keine Testkonten.

### Weitere Tageswerte unter dem Tortendiagramm

- Der Tagesmix zeigt unter der Torte Netzlast, Residuallast, die Erneuerbaren-Anteile an Netzlast und Erzeugung, Stromverbrauch der Pumpspeicher und den grenzüberschreitenden Handelssaldo. Alle Werte stammen aus den bereits geladenen Messintervallen. Die Leistungsreihen werden in GWh summiert. Die Anteile sind Mittelwerte der verfügbaren Intervalle. Der Pumpspeicherverbrauch wird mit umgekehrtem Vorzeichen ausgegeben, ein negativer Handelssaldo als Nettoexport.
- Die Berechnung berücksichtigt abgeschlossene Intervalle je Messreihe und unterscheidet 0 von fehlenden Daten. PHP-Syntax, Werte für den 10.12.2026 gegen MariaDB, HTTP-Routen, Datenlücken, Duplikate und die Tagesgrenze bei der Zeitumstellung geprüft. Keine UI-Tests oder Testkonten.

### Energieträgergruppen im Tagesmix

- Die Torte und die Stundenbalken des Tagesmixes lesen ihre Gruppen aus `energy_source_group`. Die Gruppen summieren die bisher pro Erzeugungsreihe ausgewiesenen Mengen. Die zusätzlichen Tageswerte bleiben separate Kennzahlen. Monats-, Jahres- und Gesamtmix verwenden weiterhin die Einzelreihen.
- In MariaDB wurden acht fehlende Zuordnungen als „Sonstige“ ergänzt. Die zuvor gepflegten Gruppen haben Vorrang. `database/energy_source_group.sql` stellt die Tabelle und Startzuordnungen bereit. Das Dienstkonto hat SELECT auf die Tabelle.
- PHP-Syntax, Summen und Gruppenwerte anhand gespeicherter Messdaten, sechs Gruppen am 10.12.2026, historische Kernenergie, Sommerzeit-Rückstellung, HTTP-Routen und wiederholtes Einspielen des Mappings geprüft. Keine UI-Tests oder Testkonten.

### Aufklappbare Gruppen in der Tagesmix-Tabelle

- Die Wertetabelle neben der Tagestorte zeigt zunächst die Gruppen aus `energy_source_group`. Jede Gruppe lässt sich unabhängig auf- und zuklappen. Ihre eingerückten Reihen zeigen die GWh der beteiligten Energieträger und ihren jeweiligen Anteil an der gesamten erfassten Erzeugung des Tages.
- Die Berechnung liefert Gruppen und Einzelwerte aus denselben Messdaten. `mix-groups.js` verwaltet die sichtbaren Zeilen und den Status `aria-expanded`. PHP- und JavaScript-Syntax, Gruppenzuordnung und Einzelwerte gegen MariaDB, unabhängiges Umschalten sowie die HTTP-Auslieferung geprüft. Keine UI-Tests oder Testkonten.

### Energieträgergruppen und Zusatzwerte in Monats-, Jahres- und Gesamtmix

- Alle drei Module verwenden in Torte und Balken die Zuordnungen aus `energy_source_group`. Die Tabelle neben der Torte lässt sich pro Gruppe aufklappen. Die Einzelanteile beziehen sich auf die gesamte erfasste Erzeugung des gewählten Zeitraums.
- Unter der Torte erscheinen die sechs Zusatzwerte des Tagesmixes für den gewählten Zeitraum. Energiemengen werden in GWh summiert. Die beiden Erneuerbaren-Anteile werden über verfügbare Messwerte nach Intervalllänge gewichtet. PHP und Python teilen die Definitionen in `config/energy-indicators.json`.
- `energy_source_day.indicators` speichert Summe und Anzahl der Messwerte pro Zusatzreihe und Tag. Der Python-Importjob schreibt diese Werte zusammen mit den Tagessummen. `backfill-indicators` hat auf dem Server die 4.362 bereits importierten Tage ergänzt. Ein Wiederholungslauf fand 0 offene Tage.
- Geprüft wurden PHP-, JavaScript- und Python-Syntax, Gruppentabellen, Balken und HTTP-Ausgabe aller drei Module, Kennzahlen gegen MariaDB-Rohdaten, Intervallgewichtung, fehlende Werte und Python-Import mit temporären Tabellen. Keine UI-Tests oder Testkonten.

## 13.12.2026

### Messwerttabelle in `energy_source_time` umbenannt

- `database/energy_source_time.sql` benennt die vorhandene `energy_source_date` per `RENAME TABLE` um und legt bei Neuinstallationen die Tabelle direkt unter dem neuen Namen an. PHP und der Python-Importer verwenden `energy_source_time`.
- Auf dem Server blieben die InnoDB-Tabellen-ID, 9.039.840 Zeilen, 93.896 fehlende Messwerte und die Grenzen der IDs und Zeitstempel erhalten. Das Dienstkonto hat SELECT und INSERT auf dem neuen Namen. Timer und Pfad-Unit sind wieder aktiv.
- PHP- und Python-Syntax, identische HTTP-Ausgabe eines gespeicherten Tages, Neuinstallation, wiederholbare Umbenennung sowie `INSERT`, `LOAD DATA` und Backfill in einer temporären Datenbank geprüft. Keine UI-Tests oder Testkonten.

### Day-Ahead-Preise im bestehenden Importjob

- `database/energy_price.sql` legt `energy_price_time` für native Intervalle in UTC, `energy_price_day` für Tagespreise und `energy_price_import` für den fortsetzbaren Import je Gebotszone an. Das Schema und die Rechte für das Dienstkonto sind auf dem Server eingerichtet.
- `scripts/energy_price_import.py` liest die Gebotszonen aus dem OpenAPI-Katalog, sucht beim Erstimport ab 01.01.2000 und aktualisiert im bestehenden systemd-Job anschließend die Historie und die verfügbaren Preise bis zum Folgetag. Der Preisabruf verwendet dieselbe 429-Behandlung wie der Erzeugungsimport und wartet zwischen Anfragen mindestens 31 Sekunden. Die Preise bleiben intern in der Datenbank.
- Der Tagespreis ist nach Intervalllänge gewichtet. Minimum, Maximum und Abdeckung beziehen sich auf die verfügbaren Preise. Ein Abruf mit geringerer Abdeckung ersetzt keinen gespeicherten Tag. Zusammenfassung, Intervalle und Fortschritt werden gemeinsam gespeichert.
- Preise bleiben in der Originalwährung je MWh. `energy_price_import.currency` speichert das Währungskürzel der Gebotszone. Der Live-Abruf von `UA-IPS` liefert `UAH` und den Zeitzonennamen `Europe/Kiev`, den der Import auf `Europe/Kyiv` abbildet.
- Geprüft wurden Preisrevisionen, stabile IDs, negative und fehlende Preise, Sommerzeitwechsel, Wiederanlauf und HTTP 429 mit `Retry-After`. Der Live-Abgleich für `DE-LU` bestätigte 24 Stundenpreise am 30.09.2025, 96 Viertelstundenpreise am 01.10.2025 und den Tagesmittelwert aus den gespeicherten Intervallen. Keine UI-Tests oder Testkonten.
- Der Erstimport hat alle 57 Gebotszonen geprüft. Für 56 Zonen wurden 6.159.300 Einzelpreise und 197.378 Tagespreise vom 01.01.2015 bis zum bereits veröffentlichten 14.12.2026 gespeichert. `UA-BEI` lieferte keine Daten. `UA-IPS` wurde nach der Anpassung an UAH gezielt nachgeladen. Die Intervallzahlen stimmen je Zone zwischen beiden Tabellen überein. Timer und Pfad-Unit sind aktiv.

### Gestapelte Flächendiagramme in den Mixmodulen

- Der gemeinsame Ansichtsumschalter bietet für Tages-, Monats-, Jahres- und Gesamtmix `view=area` neben `view=bars` und `view=pie`. Die Flächen teilen sich Daten, Stapelreihenfolge und Skalierung mit den Balken. Zeiträume ohne Werte unterbrechen die Flächen. Ein einzelner vorhandener Wert füllt die Breite seines Intervalls.
- Die Auswahl bleibt beim Wechsel von Zeitraum und Einheit erhalten. Verlinkte Intervalle führen in der Flächenansicht mit derselben Einheit zum feineren Zeitraum. Die Flächen werden aus Prozentkoordinaten als CSS-Polygone gerendert.
- Geprüft wurden PHP-Syntax, gestapelte Flächenkoordinaten mit Datenlücke und Einzelintervall, HTTP-Ausgabe aller vier Module und Diagrammtypen, Einheitenlinks sowie der Tag mit doppelter 02-Uhr-Stunde. Keine UI-Tests oder Testkonten.

### Einblendbare Day-Ahead-Preislinie in den Mixmodulen

- `price=1` blendet in den Balken- und Flächenansichten aller vier Module die Day-Ahead-Preise aus MariaDB auf einer eigenen rechten Achse in €/MWh ein. Der Preisfilter bleibt in den Links zum Einheiten-, Ansichts- und Zeitraumwechsel erhalten. Die Intervallbeschriftungen enthalten bei aktivierter Kurve die verfügbaren Preise.
- Die Tagesansicht platziert die nativen Preisintervalle anhand der UTC-Zeit im Berliner Liefertag. Die übrigen Ansichten zeigen Tages-, Monats- und Jahresmittel und gewichten die gespeicherten Tagespreise nach bepreisten Minuten. Historische Daten verwenden `DE-AT-LU` bis einschließlich 30.09.2018, danach `DE-LU`. Negative Preise und Datenlücken werden dargestellt.
- Geprüft wurden PHP-Syntax, HTTP-Ausgabe und Umschaltlinks aller vier Module, historische 24 Stundenpreise und 92/100 Viertelstundenpreise an den beiden Zeitumstellungstagen, der gewichtete Jahrespreis beim Gebotszonenwechsel 2018 sowie Liniensegmente bei Datenlücken. Keine UI-Tests oder Testkonten.

### Europäische Strompreiskarte `pricemap`

- Das öffentliche Modul zeigt Day-Ahead-Tagesmittel aus `energy_price_day` auf einer OpenStreetMap. Mit Leaflet 1.9.4 erhalten die Gebotszonen eine Farbskala von Grün über Gelb zu Rot, Preisbeschriftungen und anklickbare Details. Eine Preistabelle bietet die Werte auch ohne Kartenansicht.
- Die SQL-Abfrage gibt ausschließlich die 16 von Energy-Charts unter CC BY 4.0 ausgewiesenen Gebotszonen in EUR aus. Pro Liefertag stehen maximal 15 aktuelle Zonen zur Verfügung. Bis 30.09.2018 verwendet die Karte für Deutschland, Luxemburg und Österreich die gemeinsame Gebotszone `DE-AT-LU`.
- Lokale Gebotszonengrenzen stammen aus `entsoe-py` (`2de114ce6dba908dcf7e02179278371514ffcd9b`) und wurden als GeoJSON mit Mapshaper vereinfacht. Quellen und Lizenzen stehen in `public/data/european-price-zones-LICENSE.txt`.
- Geprüft wurden PHP- und JavaScript-Syntax, HTTP-Routen und Datumsgrenzen, GeoJSON-Geometrien, historische Gebotszonen, die Begrenzung auf öffentlich lizenzierte Preise sowie vier Tageswerte für den 13.12.2026 gegen die Datenbank. Keine UI-Tests oder Testkonten.

### Erweiterte Gebotszonendeckung der Preiskarte

- Das GeoJSON deckt 48 aktuelle Gebotszonen ab. Die zusätzlichen Grenzen stammen aus `entsoe-py` und aus dem CC-BY-4.0-Gebotszonendatensatz von electricity-spot.com. Mittel- und Süditalien verwenden vor 2021 drei historische Polygone. Gebotszonen ohne verfügbaren Preis erscheinen grau.
- `energy_price_map_day` speichert öffentlich nutzbare Tagespreise mit ihrer Quelle getrennt vom vorhandenen Energy-Charts-Import. Der tägliche Job ergänzt vier norwegische und drei schwedische Zonen aus Hva koster strømmen? und Elpriset just nu und weitere Länder mit nationalen Tagesmitteln von Ember. Nordic-Intervalle müssen den Liefertag lückenlos abdecken, auch an Tagen der Zeitumstellung. Ein Fehler im ergänzenden Import unterbricht den Energy-Charts-Preisimport nicht.
- Der Erstlauf schrieb 56.925 ergänzende Tagespreise. Am 13.12.2026 sind 23 Gebotszonen öffentlich bepreist, am 12.12.2026 sind es 39. Angemeldete Administratoren haben zusätzlich eine private Ansicht mit bereits importierten Energy-Charts-Preisen in EUR. Am 13.12.2026 enthält sie 43 bepreiste Gebotszonen. Preise anderer Währungen werden auf der EUR-Skala ausgelassen.
- Geprüft wurden PHP-, JavaScript- und Python-Syntax, HTTP-Ausgabe und Datumsgrenzen, historische GeoJSON-Varianten, Zugriffstrennung zwischen öffentlicher und interner Ansicht, Quellenangaben, norwegische und schwedische Referenzpreise sowie Mittelwerte mit 23 und 25 Stunden. Keine UI-Tests oder Testkonten.

### Interne Preiskarte für Benutzerkonten

- Verifizierte Sitzungen mit der Rolle `user` oder `admin` erhalten die interne Preiskarte mit den EUR-Tagespreisen aus `energy_price_day`. Gäste sehen die öffentlich nutzbaren Preisreihen. `Vary: Cookie` unterscheidet die HTTP-Varianten. Interne Antworten verwenden `Cache-Control: private, no-store`.
- Geprüft wurden PHP-Syntax, die serverseitige Ausgabe für Gäste und beide Rollen gegen die Datenbank sowie die öffentliche HTTP-Ausgabe mit `Vary: Cookie`. Rollenangaben in der URL schalten die interne Ansicht nicht frei. Keine UI-Tests oder Testkonten.

### Zeitregler der Preiskarte

- Die Karte lädt die für die aktuelle Rolle zulässigen Preise eines Berliner Liefertags einmalig und wechselt lokal zwischen Tagesmittel und einzelnen Uhrzeiten. Der Regler schaltet in Viertelstundenschritten. Native Stundenpreise bleiben für ihre tatsächliche Laufzeit gültig. Fehlende Intervalle bleiben grau. Die Farbskala der Uhrzeitansicht ist über den Liefertag konstant.
- `energy_price_map_time` speichert die ergänzenden norwegischen und schwedischen Originalintervalle mit UTC-Beginn und -Ende. Der bestehende Importjob aktualisiert sie gemeinsam mit den Tagesmitteln. Der erste Lauf hat 1.152 Intervalle gespeichert. Ember-Tageswerte erscheinen weiterhin in der Tagesmittelansicht.
- Geprüft wurden PHP-, JavaScript- und Python-Syntax, die öffentliche HTTP-Ausgabe und der serverseitige Preisabgleich gegen MariaDB, historische Stundenpreise, Datenlücken und die Zeitumstellung mit 92 und 100 Viertelstunden. Rollen `user` und `admin` erhalten dieselben internen Intervalle. Keine UI-Tests oder Testkonten.

## 14.12.2026

### Tag- und Nachtmodus

- Ein gemeinsamer Schalter im Seitenkopf steuert die Darstellung aller Module. `theme.js` wendet vor dem ersten Seitenaufbau die in `localStorage` gespeicherte Auswahl oder die Systemeinstellung an. Änderungen der Systemeinstellung werden bis zur manuellen Auswahl übernommen. Offene Tabs übernehmen gespeicherte Änderungen.
- Die CSS-Farbwerte gelten für Diagramme, Formulare und Preiskarte. Im Nachtmodus sind die OpenStreetMap-Kacheln abgedunkelt, die Farben der Preiszonen und der Preisskala bleiben vergleichbar.
- Geprüft wurden PHP-, JavaScript- und CSS-Syntax, die HTTP-Ausgabe aller Module, Systemeinstellung und gespeicherte Auswahl, Änderungen in anderen Tabs, gesperrter Browserspeicher und Textkontraste beider Farbpaletten. Keine UI-Tests oder Testkonten.
- Die Nachtpalette verwendet neutrale Grautöne für Flächen, Rahmen und Kartenkacheln sowie einen gedämpften Akzent für Links und Schalter. Datenfarben und Tagespalette behalten ihre Werte. CSS-Syntax, Textkontraste und HTTP-Auslieferung des aktualisierten Stylesheets geprüft.

### Oben angeheftete Hauptnavigation

- Der gemeinsame Seitenkopf bleibt mit `position: sticky` am oberen Fensterrand. Er bleibt im Dokumentfluss, damit auch die mehrzeilige Navigation auf schmalen Bildschirmen ihren Platz behält. Der deckende Hintergrund folgt dem Tag- oder Nachtmodus. Der Seitenkopf liegt über den Kartenebenen von Leaflet.
- CSS-Syntax und HTTP-Auslieferung im Tagesmix und in der Preiskarte geprüft. Keine UI-Tests oder Testkonten.

### Zusatzwerte unter den Energieträgern

- Die gemeinsame Tortenvorlage platziert die Zusatzwerte in allen vier Mixmodulen direkt unter der Energieträgertabelle. Das Tortendiagramm belegt die andere Spalte, bei schmalen Bildschirmen steht es vor der Tabelle.
- PHP-Syntax und die HTML-Reihenfolge aller vier Module mit jeweils sechs Zusatzwerten geprüft. Keine UI-Tests oder Testkonten.

### Zeitraumwahl neben dem Diagrammumschalter

- Kalenderdatum, Monat und Jahr stehen im Tages-, Monats- und Jahresmix direkt hinter dem Diagrammumschalter. Bei wenig Platz bricht das Formular in die nächste Zeile um. Der Gesamtmix umfasst weiterhin alle importierten Jahre.
- PHP- und CSS-Syntax sowie HTTP-Ausgabe aller vier Module geprüft. Die Formulare behalten Diagrammtyp, Einheit und Preiseinblendung bei und bleiben bei ungültigen oder leeren Zeiträumen erreichbar. Keine UI-Tests oder Testkonten.

### Gemeinsames Modul Strommix

- `strommix` ist der Standard und der einzige Eintrag für den Strommix in der Hauptnavigation. Vier Schaltflächen im Diagrammbereich wechseln zwischen Tages-, Monats-, Jahres- und Gesamtmix. Links behalten Diagrammtyp, Einheit und Preiseinblendung bei und leiten den passenden Zeitraum aus der aktuellen Auswahl ab.
- Formulare, Diagrammumschalter und Links in feinere Zeiträume verwenden die neue Strommix-Route. Die bisherigen Modul-URLs werden auf dieselbe Ansicht geroutet. Die drei separaten Einstiegsvorlagen für Monats-, Jahres- und Gesamtmix sind entfernt.
- PHP- und CSS-Syntax, neue und alte HTTP-Routen, Hauptnavigation sowie Links, Formulare und Preiseinblendung aller vier Ansichten geprüft. Keine UI-Tests oder Testkonten.

### Datum und Datenstand unter dem Tagesmix

- Das gewählte Datum, die Abdeckung der Erzeugungsintervalle und gegebenenfalls die Uhrzeit des letzten Datenstands stehen als kleine Statuszeile unter dem Tagesdiagramm.
- PHP- und CSS-Syntax sowie HTTP-Ausgabe aller drei Diagrammtypen mit einem vollständigen historischen Tag und die laufende Tagesansicht mit 71 von 96 Intervallen um 17:45 Uhr geprüft. Keine UI-Tests oder Testkonten.

### Zeitraum und Datenabdeckung unter den übrigen Mixdiagrammen

- Monats-, Jahres- und Gesamtmix zeigen den Zeitraum und die Zahl der Tage mit Daten in derselben kleinen Statuszeile unter dem Diagramm wie der Tagesmix.
- PHP- und CSS-Syntax und die HTML-Reihenfolge von Torte, Balken und Fläche in allen vier Ansichten geprüft. Keine UI-Tests oder Testkonten.

### Modul Stromhandel

- `stromhandel` zeigt geplante kommerzielle Ein- und Ausfuhren Deutschlands in GWh. Tageshandel zeigt Stunden, Monatshandel Tage, Jahreshandel Monate und Gesamthandel Jahre. Der Import steht oberhalb der Nulllinie, der Export darunter. Links führen in feinere Zeiträume. Zeitumstellung, unvollständige und fehlende Zeiträume sind berücksichtigt.
- `energy_trade_import.py` liest die Grenzwerte aus Energy-Charts `/v2/cbet`, trennt die Richtungen pro Grenze und speichert Intervall- und Tagessummen atomar in `energy_trade_time` und `energy_trade_day`. Der bestehende Job aktualisiert den Stromhandel. Der Erstlauf speicherte 4.366 Tage vom 01.01.2015 bis 14.12.2026 mit 419.132 Intervallen. Beide Tabellen ergaben übereinstimmende Import- und Exportsummen.
- PHP-, Python- und CSS-Syntax, die vier HTTP-Ansichten, 23- und 25-Stunden-Tage, ungültige Datumsangaben, gleichzeitigen Import und Export, Nullwerte und Grenzwertlücken geprüft. Keine UI-Tests oder Testkonten.

### Einheitlicher Strommix-Titel und Lucide-Symbole

- Alle vier Ansichten verwenden die Modulüberschrift „Strommix Deutschland“. Die Zeitraumwahl zeigt „Tag“, „Monat“, „Jahr“ und „Gesamt“.
- Die Diagrammwahl nutzt `chart-column`, `chart-area` und `chart-pie` mit deutschen Tooltips und zugänglichen Namen. Der Modusschalter im Seitenkopf nutzt `sun-moon` und behält seine Checkbox-Semantik. Die vier SVG-Symbole liegen zusammen mit der ISC-Lizenz in `public/assets/`.
- PHP- und CSS-Syntax, alle vier HTTP-Ansichten, Diagrammlinks, Tooltips, zugängliche Namen und die Auslieferung des SVG mit dem richtigen MIME-Typ geprüft. Keine UI-Tests oder Testkonten.

### Gemeinsame Bedienleiste im Strommix

- Die beschrifteten Gruppen „Intervall“ und „Chart“ stehen in der gemeinsamen Leiste am Diagramm. In den Ansichten Tag, Monat und Jahr folgt die Zeitauswahl als dritte Gruppe. Auf schmalen Bildschirmen können die Gruppen umbrechen.
- PHP- und CSS-Syntax, die Reihenfolge der Gruppen und die Formulareinstellungen anhand der HTTP-Ausgabe aller vier Ansichten geprüft. Die Zeitauswahl bleibt auch bei einem Zeitraum ohne Daten vorhanden. Keine UI-Tests oder Testkonten.
- Intervallgruppe, Chartgruppe, Zeiteingabe und „Anzeigen“ verwenden dieselbe Höhe von 2,75 rem. CSS-Syntax und Auslieferung in allen vier Ansichten geprüft.

### Pfeile neben der Zeitauswahl im Strommix

- Das gemeinsame Formular zeigt links und rechts der Zeiteingabe Lucide-Chevrons mit Tooltips. Sie wechseln um einen Tag, Monat oder ein Jahr und behalten Diagrammtyp, Einheit und Preiseinblendung bei. Links in zukünftige Zeiträume sind deaktiviert. Die Feather-abgeleiteten Symbole ergänzen den lokalen SVG-Sprite mit MIT-Lizenzhinweis.
- PHP- und CSS-Syntax, SVG-Auslieferung, Schaltjahr, Monats- und Jahreswechsel sowie die deaktivierte Vorwärtsnavigation für den aktuellen Monat und das aktuelle Jahr geprüft. Keine UI-Tests oder Testkonten.

### Kompakter Titel im Strommix

- Alle vier Strommix-Ansichten verwenden einen kleineren Titel und geringere vertikale Abstände zur Hauptnavigation und Bedienleiste.
- PHP- und CSS-Syntax sowie HTTP-Ausgabe aller vier Ansichten geprüft. Keine UI-Tests oder Testkonten.
- Stromhandel und Preiskarte verwenden mit `intro-compact` dieselbe Titelgröße und dieselben Abstände wie der Strommix. PHP- und CSS-Syntax sowie die gemeinsame Stylesheet-Auslieferung geprüft.

### Bedienleiste und Diagrammansichten im Stromhandel

- Die Stromhandel-Leiste zeigt „Intervall“ mit Tag, Monat, Jahr und Gesamt, „Charts“ mit Lucide-Symbolen und anschließend die Zeitauswahl mit Pfeilen. Strommix und Stromhandel teilen die Vorlagen `chart-views.php` und `period-date-form.php`. Intervallwechsel, Datumsnavigation, Formular und Detailverweise behalten die gewählte Handelsansicht bei.
- Die Linien verwenden dieselbe signierte Skala wie die Balken und unterbrechen bei Lücken. Die Torte zeigt Import und Export als Anteile an der Summe beider Handelsrichtungen.
- PHP- und CSS-Syntax, alle zwölf HTTP-Kombinationen, Zeitnavigation über den Schalttag, deaktivierte Vorwärtsnavigation, SVG-Auslieferung und Linienkoordinaten bei Lücken geprüft. Keine UI-Tests oder Testkonten.

### Import und Export im Liniendiagramm vergleichen

- Beide Handelsmengen verwenden eine gemeinsame GWh-Skala ab null. Die Fläche zwischen den Linien übernimmt die Farbe der höheren Linie und wechselt am berechneten Schnittpunkt. Bei Datenlücken unterbrechen Linien und Fläche.
- PHP- und CSS-Syntax, SVG-Koordinaten bei Schnittpunkten, Gleichstand, Lücken und Nullwerten sowie die HTTP-Ausgabe aller vier Linienansichten und der Balken- und Tortenansicht im Jahreshandel geprüft.

### Direkte Zeitauswahl in Strommix und Stromhandel

- Die gemeinsame Zeitauswahl lädt Tag, Monat oder Jahr nach einer bestätigten Änderung über das Formular neu. Die Schaltfläche „Anzeigen“ entfällt in beiden Modulen. Diagrammeinstellungen und Zeitraum-Pfeile bleiben erhalten.
- PHP-, JavaScript- und CSS-Syntax, den Aufruf beim Änderungsereignis mit Node.js und die HTTP-Ausgabe aller acht Ansichten sowie der Preiskarte geprüft.

### Zeitintervalle der Preiskarte

- Die Intervallwahl über der Preisüberschrift bietet Tag, Monat, Jahr und Gesamt. Der Regler schaltet zwischen Viertelstunden, Tages-, Monats- oder Jahresmitteln. Die erste Position zeigt das Mittel für den ausgewählten Zeitraum. Tag, Monat und Jahr verwenden die gemeinsame Zeitauswahl mit Pfeilen.
- Die Periodenmittel basieren auf den gespeicherten Tagespreisen und gewichten die verfügbaren Werte nach bepreisten Minuten. Ergänzende Tagesmittel füllen Lücken. Die Rollen- und Währungsfilter gelten auch für die aggregierten Werte. Karte und Tabelle berücksichtigen die historischen Gebotszonen beim Wechsel der Reglerposition.
- PHP- und JavaScript-Syntax, Reglerlogik mit Node.js, die vier HTTP-Ansichten samt Schaltjahr, Zeitumstellung und Gebotszonenwechsel sowie Gewichtung, Quellenvorrang und Filter per Datenbankabgleich geprüft.

### Diagrammwahl für die Preiskarte

- Die gemeinsame Chart-Wahl folgt auf „Intervall“ und bietet Balken, Linien und Karte. Die Ansicht bleibt beim Wechsel von Intervall und Datum erhalten. Die Karte ist die Standardansicht und lädt Leaflet.
- Balken verwenden die aktuelle Reglerposition und sortieren vom höchsten zum niedrigsten Preis. Die Linien zeigen den gewählten Zeitraum und markieren die Reglerposition. Gebotszonen sind einzeln zuschaltbar und die Deutschland-Zonen sind vorausgewählt, soweit Preisverläufe vorliegen.
- PHP-, JavaScript-, CSS- und SVG-Syntax, alle zwölf HTTP-Kombinationen sowie Balkensortierung, negative Preise, Lücken und Zonenwahl serverseitig beziehungsweise mit Node.js geprüft.

- Unsichtbare Preislinien korrigiert. Die HSL-Helligkeit wird als Prozentwert aus dem Tag- oder Nachtmodus übernommen. SVG-Linien, Punkte und Legende erhalten dieselbe gültige CSS-Farbe. Die ausgelieferte Monatsansicht Dezember 2026 mit DE-LU, AT und BE sowie die Farbwerte für beide Modi mit Node.js geprüft.

### Seitenbreite und Schrift der Preisdiagramme

- Der gemeinsame Rahmen für Navigation und Inhalt nutzt 90 % der Fensterbreite. Die Preisdiagramme zeichnen ihre SVGs bei Breitenänderungen neu. Die Achsen- und Kategorienbeschriftungen verwenden wie im Strommix und Stromhandel 0,75 rem. Schmale Ansichten lassen sich horizontal scrollen.
- Ausgelieferte CSS- und JavaScript-Dateien, die gemeinsame Seitenbreite in allen drei Modulen sowie Diagrammabmessungen bei schmalen und breiten Ansichten mit Node.js geprüft.

### Kompakte Zonenauswahl und Tooltip der Preislinien

- Die Zonenauswahl zeigt nur Kürzel. Der vollständige Name steht im Tooltip und im zugänglichen Namen der Checkbox. Der Diagramm-Tooltip markiert die nächstgelegene Reglerposition und listet die Werte aller ausgewählten Zonen in €/MWh mit ihren Linienfarben.
- PHP-, JavaScript- und CSS-Syntax sowie die ausgelieferte Zonenauswahl und die Tooltip-Logik mit Dezemberpreisen, geänderter Auswahl, Datenlücken, negativen Preisen und Nullwerten geprüft.

- Die Checkboxen durch kompakte native Umschaltbuttons mit `aria-pressed` ersetzt. Der aktive Button übernimmt die Linienfarbe. Ausgeliefertes Markup, Vorauswahl, Umschalten, Linien, Tooltip und leere Auswahl geprüft.

- Die Umschaltbuttons zeigen lokal eingebundene Länderflaggen aus flag-icons v7.7.0. Das führende Länderkürzel bestimmt die Flagge. Vollständiger Name und Zonenkürzel stehen im Tooltip und im zugänglichen Namen. Alle 34 SVGs per HTTP sowie gemeinsame Flaggen und getrennte Tooltips für NO1 bis NO5 geprüft.

- Die Zonenauswahl zeigt nur Reihen mit einem Preis je erforderlichem Diagrammschritt. Historische Zonen zählen in ihren Gültigkeitszeiträumen. In laufenden Monats-, Jahres- und Gesamtansichten zählen begonnene und bereits veröffentlichte künftige Schritte. Per HTTP in allen Intervallen geprüft, einschließlich Zeitumstellung, Gebotszonenwechsel 2018 und laufendem Monat.

- Die Flaggenbuttons stehen direkt über dem Liniendiagramm. Die Aufklappfunktion entfällt. PHP- und CSS-Syntax sowie die HTTP-Ausgabe aller drei Preisansichten geprüft.

- Die Preisachse im Linien- und Balkendiagramm verwendet Zehnerwerte ohne Nachkommastellen. Die Grenzen werden nach außen gerundet. Das ausgelieferte JavaScript wurde mit dem Screenshot-Wertebereich, negativen und konstanten Preisen sowie der Nulllinie und dem Centformat geprüft.

- Veröffentlichte Preise für künftige Lieferzeiten sind am Zeitregler und im Liniendiagramm als Day-Ahead markiert. Der erste verfügbare künftige Lieferzeitpunkt wird beschriftet und die Markierung rückt mit dem Lieferbeginn weiter. HTTP-Daten und JavaScript mit Tages- und Monatsdaten, Zeitumstellung, Lieferzeitwechsel und fehlenden Preisen geprüft.

- Der Zeitregler steht samt Beschriftung, Reset und Day-Ahead-Hinweis neben der Preisüberschrift. Bei wenig Platz bricht er im selben Kopfbereich um. PHP- und CSS-Syntax sowie HTTP-Ausgabe für Karte, Linien, Balken und ungültige Liefertage geprüft.

- Die Anzahl der Gebotszonen steht auf einer eigenen Zeile. Die Kopfspalte hat eine feste Breite und die Beschriftung über dem Regler bleibt einzeilig, damit sich Regler und Markierung beim Ziehen nicht verschieben. PHP-, JavaScript- und CSS-Syntax sowie wiederholte Wechsel über die Day-Ahead-Grenze und das Weiterrücken zum tatsächlichen Lieferbeginn geprüft.

- Die Strommix-Balken und -Flächen stapeln Erneuerbare unten, darüber Fossile und gegebenenfalls Kernenergie oder weitere Gruppen. Sonstige stehen oben. Die gemeinsame Sortierung gilt für vier Zeiträume und beide Einheiten. 16 HTTP-Ansichten sowie ein kleiner Erneuerbarenanteil im PHP-Test geprüft.

- Die MariaDB-Tabelle `energy_source_group` verwendet `energy_category` für die Strommix-Kategorien und `energy_group` für die feinere Zuordnung. PHP-Abfrage und Installationsschema an das tatsächliche Schema angepasst. Den Datenbankzugriff, alle vier Strommix-Intervalle sowie das wiederholte Einspielen der Startzuordnungen in einer temporären Tabelle geprüft.

- Vor der Börsenpreis-Schaltfläche bieten Balken und Flächen „Kategorie“, „Gruppiert“ und „Detail“. Kategorie nutzt die bisherigen Farben. Gruppen und Einzelreihen folgen einer festen Reihenfolge und verwenden Farbtöne ihrer Kategorien. Die Auswahl bleibt in Diagramm-, Intervall-, Datums-, Einheiten- und Preislinks erhalten. PHP-Syntax und 24 HTTP-Kombinationen sowie Kategorien im Tortendiagramm geprüft.

- Die Tooltips in Strommix-Balken und -Flächen führen je Zeitraum alle Energieträger der gewählten Aufschlüsselung mit einer Zeile pro Wert auf. Balkensegmente übernehmen den Tooltip der ganzen Spalte. PHP-Syntax und HTTP-Ausgabe in beiden Diagrammen, drei Auflösungen und beiden Einheiten geprüft.

- Die Strommix-Tooltips folgen dem Stapel von oben nach unten. Die Hinweise zum Öffnen feinerer Ansichten wurden aus den Texten entfernt. PHP-Syntax und HTTP-Ausgabe für beide Diagrammtypen in allen vier Zeiträumen geprüft, einschließlich der Detailverweise.

- Am 17.12.2026 antwortete die Energy-Charts-API mit HTTP 503. Der Tagesmix nutzt bei einem API-Ausfall die Erzeugungsmesswerte aus dem Wochen-Webdiagramm desselben Anbieters. Der gemeinsame Tagescache hält erfolgreiche Datenstände fünf Minuten bereit und erhält den jüngsten Stand desselben Liefertags bei Abruffehlern. HTTP 200 für Torte, Balken und Fläche mit 37 von 96 Intervallen bis 09:15 Uhr, unveränderte historische Ansicht sowie Cache und Messwertzuordnung geprüft.

- Die API bleibt Hauptquelle. Während eines Ausfalls kennzeichnet der Tagesmix den Ersatzstand und prüft bei Seitenaufrufen nach einer Minute erneut zuerst die API. Den Wechsel von HTTP 503 zum erfolgreichen API-Abruf mit simulierten Antworten sowie den gekennzeichneten Ersatzstand auf der öffentlichen Seite geprüft.

- Die Strommix-Torte und ihre Tabelle zeigen Erneuerbare, Fossile, gegebenenfalls Kernenergie und zuletzt Sonstige. Die feste Kategorienreihenfolge ist mit den gestapelten Diagrammen geteilt. PHP-Test mit kleinstem Erneuerbarenanteil sowie HTTP-Ausgabe aller vier Zeiträume und eines Tages ohne Kernenergie geprüft.

- Kategorie, Gruppiert und Detail erscheinen als Lucide-Symbolbuttons mit Tooltip in Torte, Balken und Fläche. Die Torte und ihre Tabelle übernehmen Aufschlüsselung, Reihenfolge und Farben der gemeinsamen Zeitreihenansicht. PHP-, CSS- und SVG-Syntax sowie 36 HTTP-Kombinationen aus Diagramm, Zeitraum und Aufschlüsselung geprüft.

- Die drei Tortenbuttons stehen im linken Diagrammbereich und ändern die Aufschlüsselung der Sektoren. Die Tabelle rechts verwendet unabhängig davon die Kategorien. Die identische Tabellenausgabe und die unterschiedlichen Sektoren in zwölf Tortenansichten sowie Balken und Flächen per HTTP geprüft.

- Das Modul `gasspeicher` zeigt den deutschen Gasspeicherfüllstand des aktuellen Kalenderjahrs als Kurve und Tageswerttabelle. GIE AGSI+ wird serverseitig mit `AGSI_API_KEY` abgefragt. Live-Abruf und HTTP-Ausgabe mit 350 Tageswerten bis 16.12.2026 geprüft. Pagination, Datenlücken, Nullfüllstand und Rückgriff auf den Cache bei HTTP 503 mit simulierten Antworten geprüft.

- Die Gasspeicher-Ansicht bietet Tag, Monat, Jahr und Gesamt mit der gemeinsamen Datumsauswahl samt Pfeilen. Tag zeigt einen Messwert, Monat und Jahr zeigen Tageswerte, Gesamt den jeweils letzten gemeldeten Füllstand je Jahr seit 2011. AGSI+-Daten für historische Jahre und Jahresendwerte werden getrennt zwischengespeichert. Alle vier HTTP-Ansichten, Schalttag, Datumspfeile, ungültige Datumsangaben und die 16 Jahresstände geprüft.

- Die Gasspeicher-Ansichten lesen aus `gas_storage_day` in MariaDB. Der bestehende Importjob lädt AGSI+ serverseitig mit `AGSI_API_KEY` in Blöcken von höchstens 300 Gastagen. Er prüft beim täglichen Lauf auch die jüngsten gespeicherten Werte und überschreibt Korrekturen. Der Erstimport und ein gezielter Nachimport für 2016 ergaben 5.829 lückenlose deutsche Tageswerte vom 01.01.2011 bis 16.12.2026. Einen inkrementellen Lauf als Dienstkonto, Datenbankabfrage, sechs HTTP-Ansichten sowie Blockgrenzen und Rollback geprüft.

- Die Gesamtkurve der Gasspeicher verwendet alle Tageswerte seit 2011 mit der zeitlichen Auflösung eines Gastags. Jahresmarken bleiben auf der Achse, und die aufklappbare Tabelle fasst den letzten gemeldeten Wert je Jahr zusammen. Im ausgelieferten Diagramm 5.829 Punkte geprüft und Tag, Monat und Jahr per HTTP kontrolliert.

- Die Gasspeicheransicht zeigt das laufende Jahr und bis zu fünf frei wählbare frühere Jahre. Jahreskurven und Tageswerttabelle richten sich nach Kalendertag und Monat. Der 29. Februar erhält eine eigene Position. Per HTTP die Standardansicht, die Begrenzung auf fünf Vergleichsjahre, ungültige Parametereingaben und die Ausrichtung von Schalt- und Normaljahren geprüft.

- Das Gasspeicherdiagramm zeigt beim Überfahren den Gastag und die gemessenen Füllstände der eingeblendeten Jahre. Eine senkrechte Linie markiert die Position auf der Monatsachse. Per HTTP die bereitgestellten Tooltip-Daten mit der Tageswerttabelle abgeglichen sowie Schalttage und Tage ohne Messwert geprüft.

- Die Gasspeicheransicht bietet wieder **Gesamt** neben **Jahr**. Gesamt zeichnet alle Tageswerte seit 01.01.2011 und zeigt im Tooltip das vollständige Datum. Jahr zeigt das laufende Jahr und bis zu fünf frühere Jahre. Die Auswahl der Vergleichsjahre bleibt beim Wechsel erhalten. Per HTTP 5.829 Tagespunkte und Tooltip-Werte, 16 Jahresstände sowie den Wechsel zwischen den Ansichten geprüft.

- Chart-Buttons wechseln im Gasspeichermodul zwischen Füllstand und Zufluss & Entnahme und behalten das Intervall sowie die Vergleichsjahre bei. Die Balken zeigen tägliche Änderungen in Prozentpunkten über und unter der Nulllinie. Die gestrichelte Linie zeigt den Mittelwert des laufenden Jahres oder des Gesamtzeitraums. Per HTTP 5.828 berechnete Differenzen mit den Füllständen abgeglichen. Navigation, Vorzeichen, Schalttag und Jahreswechsel geprüft. Messlücken und unveränderte Stände zusätzlich mit Beispieldaten geprüft.

- Die Gasspeicher-Tabs stehen ohne sichtbare Überschrift oberhalb der Intervallsteuerung. Zufluss & Entnahme verwendet für ein einzelnes Jahr das Kalenderjahr-Feld mit Pfeilen aus dem Strommix. Beim Wechsel der Ansichten bleiben dieses Jahr und die Vergleichsjahre der Füllstandskurve erhalten. Per HTTP die Reihenfolge der Tabs, Jahresnavigation mit Grenzen, Schaltjahre, ungültige Eingaben und den Erhalt der Auswahlen geprüft.

- Eine horizontale Linie unter den Gasspeicher-Tabs trennt die Diagrammauswahl von der Intervallsteuerung. Die Tabs verwenden dafür denselben unteren Rahmen wie die übrigen Panel-Zeilen. Die HTML-Ausgabe der beiden Diagramme und der Gesamtansicht per HTTP geprüft.

- Der Tab Stromerzeugung zeigt öffentliche und gesamte Nettostromerzeugung aus Erdgas sowie den geschätzten Erdgaseinsatz (gesamte Erzeugung × 1,9) in GWh pro Tag. Jahr bietet die Kalenderjahrauswahl ab 2015, Gesamt die Tageshistorie. Die öffentliche Reihe stammt aus `energy_source_day`. Der bestehende Importjob lädt die gesamte Erzeugung aus Energy-Charts `/v2/total_power` in `gas_power_day`. Die Differenz zwischen 23- und 25-Stunden-Tagen, fehlende Intervalle und vollständige Tage mit Nullwerten wurden mit Beispieldaten geprüft. HTTP-Prüfungen deckten die drei Balkenreihen, Jahresnavigation, Schalttag und bestehende Tabs ab.
  Der Erstimport als Dienstkonto und die anschließende Datenbank- und HTTP-Prüfung bestätigten 4.368 lückenlose Tage für beide Erzeugungsreihen vom 02.01.2015 bis zum 17.12.2026.

- Der Tab **EU-Gaspreis** verwendet die öffentliche ACER-Bewertung für LNG-Lieferungen in die EU. Der Import liest die Spalte `EU PRICE (EUR/MWh)` aus dem TERMINAL-CSV und aktualisiert `gas_price_day` im bestehenden Job. Jahr bietet die Auswahl ab 2023, Gesamt die vollständige Reihe. Der Erstimport als Dienstkonto lieferte 920 veröffentlichte Preise vom 08.03.2023 bis 18.12.2026. Per HTTP die Werte vollständig mit dem CSV abgeglichen sowie Linienpunkte, Jahrwahl, Grenzen und die bestehenden Tabs geprüft. CSV-Testdaten decken fehlende Werte und widersprüchliche Zeilen ab.
