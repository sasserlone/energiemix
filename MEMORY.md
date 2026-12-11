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
