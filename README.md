# Energiemix

Energiemix zeigt die öffentliche Nettostromerzeugung Deutschlands für einzelne Tage, Monate und Jahre sowie für die gesamte importierte Historie. Die Anwendung rechnet die Leistungswerte von Energy-Charts in GWh um und stellt Mengen und Anteile je Energieträger dar.

## Technik

Die Anwendung verwendet PHP 8.4 mit cURL, PDO MySQL, mbstring und PHP-Sitzungen, MariaDB sowie Apache mit HTTPS. `public/` ist das Webroot. `public/index.php` enthält den Seitenrahmen. `public/modul.php` lädt die in `src/objects/Modules.php` registrierten Module aus `src/modules/`. Stylesheets liegen in `public/css/`.

## Installation und Konfiguration

1. Apache auf `public/` als DocumentRoot und `index.php` als DirectoryIndex konfigurieren. Der PHP-Prozess benötigt Schreibzugriff auf den PHP-Sitzungsspeicher sowie ausgehenden HTTPS-Zugriff auf `api.energy-charts.info`.
2. Im Projektstamm außerhalb des Webroots eine `.env` anlegen. Der PHP-Prozess muss die Datei lesen können. Passwort und Datei gehören nicht ins Git-Repository.

   ```dotenv
   DB_USER=energiemix
   DB_PASSWORD=
   DB_NAME=energiemix
   ```

   `DB_PASSWORD` mit dem Passwort des MariaDB-Dienstkontos befüllen. Standardmäßig verbindet sich PDO über `localhost`. Optional lassen sich `DB_HOST` und `DB_PORT` konfigurieren. Gesetzte gleichnamige Umgebungsvariablen haben Vorrang. Bei Werten mit Leerzeichen am Rand den gesamten Wert mit einfachen oder doppelten Anführungszeichen einschließen.

3. Die Datenbank `energiemix` bereitstellen und das Schema mit einem berechtigten MariaDB-Konto einspielen. Der Import kann wiederholt werden.

   ```sh
   sudo mariadb energiemix < database/users.sql
   sudo mariadb energiemix < database/historical_data.sql
   ```

   Für das Nutzerschema kann alternativ ein Konto mit CREATE-Berechtigung `php scripts/users.php migrate` ausführen. Für den laufenden Betrieb braucht das Dienstkonto SELECT, INSERT und UPDATE auf `users`, SELECT, INSERT, UPDATE und DELETE auf `login_attempts` sowie SELECT und INSERT auf `historical_data`.

4. Das erste Administratorkonto aus einem Terminal im Projektverzeichnis anlegen. Das Skript fragt das Passwort verdeckt ab und prüft beim Schreiben, ob die Nutzertabelle noch leer ist.

   ```sh
   php scripts/users.php create-admin BENUTZERNAME E-MAIL
   ```

## Module

| Modul | Aufruf | Funktion |
| --- | --- | --- |
| Tagesmix | `/` oder `/?modul=tagesmix` | Öffentliche Datumsauswahl mit Umschaltung zwischen Tagestorte und gestapelten Stundenbalken. Die Balken zeigen je Energieträger wahlweise GWh oder Prozentanteile an der jeweiligen Stunde. |
| Monatsmix | `/?modul=monatsmix` | Öffentliche Monatsauswahl mit gestapelten Tagesbalken in GWh oder Prozent und einer Monatstorte. Die Torte zeigt summierte GWh und Prozentanteile je Energieträger. |
| Jahresmix | `/?modul=jahresmix` | Öffentliche Jahresauswahl mit gestapelten Monatsbalken in GWh oder Prozent und einer Jahrestorte. Die Balken verlinken auf den Monatsmix. Die Torte zeigt die summierten GWh und Prozentanteile je Energieträger für das Jahr. |
| Gesamtmix | `/?modul=gesamtmix` | Öffentliche Übersicht aller importierten Jahre. Gestapelte Jahresbalken in GWh oder Prozent verlinken auf den Jahresmix. Die Torte summiert die Erzeugung je Energieträger über die gesamte importierte Historie. |
| Anmeldung | `/?modul=anmeldung` | Anmeldung mit Benutzername und Passwort. Die Abmeldung erfolgt über die Hauptnavigation. Pro IP-Adresse sind acht Anmeldeversuche innerhalb von fünf Minuten möglich. |
| Import | `/?modul=import` | Administratoren starten und stoppen den rückwärts laufenden Import per Knopfdruck. Pro Minute wird ein Bereich von bis zu zwei Jahren abgerufen. Das Textfeld protokolliert die Ergebnisse und Wartepausen. |
| Nutzerverwaltung | `/?modul=userverwaltung` | Administratoren sehen die Konten, legen weitere Konten an und bearbeiten E-Mail-Adresse, Passwort und Rolle. |

Ein Benutzerkonto erhält Zugriff auf die öffentlichen Module und kann sich anmelden. Die Rolle Administrator schaltet den Import und die Nutzerverwaltung frei. Administratoren können ihre eigene Rolle nicht ändern. Ein neues Passwort beendet die bestehenden Sitzungen des betroffenen Kontos.

Die Anwendung erwartet mindestens 12 Zeichen und höchstens 72 UTF-8-Bytes pro Passwort. Sie speichert Passwort-Hashes und verwendet für schreibende Formulare CSRF-Tokens.

## Historische Daten

`historical_data` speichert je Berliner Kalendertag die Messintervalle, Intervalllänge und Einheit aus `/v2/public_power` für Deutschland. Nur Tage mit Erzeugungsdaten für alle erwarteten Intervalle werden gespeichert. An Tagen der Zeitumstellung werden bei 15-Minuten-Daten 92 oder 100 Intervalle erwartet.

Der Import beginnt beim jüngsten fehlenden Tag bis einschließlich gestern und ruft in einer Anfrage die bis zu zwei Jahre davor einschließlich dieses Tages ab. Gespeicherte Tage innerhalb des Blocks bleiben erhalten. Danach verschiebt sich der Suchzeitraum auf den Tag vor dem Block. Der nächste Abruf startet frühestens eine Minute nach Beginn des vorherigen Abrufs. Bei HTTP 429 versucht der Import denselben Block nach mindestens einer Minute erneut und berücksichtigt eine längere Wartezeit aus `Retry-After`. Am 1. Januar 2015 endet der Rückwärtsimport. Unvollständige Tage bleiben offen und können bei einem später gestarteten Lauf erneut versucht werden. Für den laufenden Import muss die Seite geöffnet bleiben.

Für den Zweijahresabruf erhöht der Import das PHP-Speicherlimit bei Bedarf auf 384 MiB und setzt das cURL-Zeitlimit auf 45 Sekunden. Ein niedrigeres PHP-Speicherlimit muss sich zur Laufzeit für diesen Abruf anpassen lassen.

Der Tagesmix liest vergangene Tage zuerst aus MariaDB. Fehlende Tage werden bei der API angefragt und bei vollständigen Daten gespeichert. Der laufende Tag kommt live von der API. Ist MariaDB vorübergehend nicht verfügbar, kann der Tagesmix vergangene Tage weiterhin direkt abrufen.

Im Tagesmix ist das Tortendiagramm die Standardansicht. Die Balkenansicht summiert die Energie aus abgeschlossenen Messintervallen je Berliner Stunde. Fehlende und unvollständige Stunden sind markiert. Bei der Zeitumstellung enthält das Diagramm 23 oder 25 Stunden. Die beiden 02-Uhr-Stunden im Herbst erscheinen getrennt. Beim Datumswechsel bleibt die gewählte Ansicht erhalten.

Die Stundenbalken öffnen standardmäßig in GWh (`view=bars&unit=gwh`). In der Prozentansicht (`view=bars&unit=percent`) steht ein voller Balken für die gesamte erfasste Erzeugung dieser Stunde. Bei unvollständigen Stunden beziehen sich die Anteile auf die verfügbaren Messwerte. Beim Datums- oder Diagrammwechsel bleibt die Einheit ausgewählt.

Der Monatsmix liest den gewählten Kalendermonat ausschließlich aus `historical_data`. Beim Öffnen erscheint der laufende Monat als Balkendiagramm. Tage ohne gespeicherte Werte sind dort markiert. Jeder vorhandene Balken verlinkt auf den Tagesmix für dieses Datum. Die Tortenansicht summiert die GWh der gespeicherten Tage je Energieträger und berechnet die Anteile aus diesen Summen. Bei einem Monatswechsel bleibt die gewählte Ansicht erhalten. Weitere Monate lassen sich mit dem Importmodul ergänzen.

Der Jahresmix verwendet dieselbe Datenbank und beginnt mit dem laufenden Berliner Kalenderjahr. Beim Jahreswechsel bleibt die gewählte Diagrammansicht erhalten. Die Jahrestorte fasst die gespeicherten Tage zusammen. Die Monatsbalken unterscheiden vollständige Monate, unvollständige Monate und Monate ohne Daten. Bei unvollständigen Monaten entspricht der Balken der Summe der erfassten Tage.

Im Monats- und Jahresmix zeigen die Balken standardmäßig GWh. Mit `unit=percent` werden die Anteile pro Balken auf die erfasste Erzeugung des jeweiligen Tages beziehungsweise Monats bezogen. Die gewählte Einheit bleibt beim Wechsel des Zeitraums oder der Diagrammansicht erhalten.

Der Gesamtmix bestimmt den Gesamtzeitraum anhand des frühesten und neuesten Eintrags in `historical_data`. Er liest die Messwerte zeilenweise aus MariaDB. Unvollständige Jahre werden mit einem Stern markiert. Ihre Balken beruhen auf den gespeicherten Tagen. Die Prozentansicht verwendet die erfasste Erzeugung des jeweiligen Jahres als Bezugsgröße.
