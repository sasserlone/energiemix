# Energiemix

Energiemix zeigt die öffentliche Nettostromerzeugung Deutschlands pro Kalendertag. Die Seite rechnet die Leistungswerte der Energy-Charts-API in GWh um und stellt Mengen und Anteile je Energieträger dar.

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
   ```

   Alternativ kann ein Konto mit CREATE-Berechtigung `php scripts/users.php migrate` ausführen. Für den laufenden Betrieb braucht das Dienstkonto SELECT, INSERT und UPDATE auf `users` sowie SELECT, INSERT, UPDATE und DELETE auf `login_attempts`.

4. Das erste Administratorkonto aus einem Terminal im Projektverzeichnis anlegen. Das Skript fragt das Passwort verdeckt ab und prüft beim Schreiben, ob die Nutzertabelle noch leer ist.

   ```sh
   php scripts/users.php create-admin BENUTZERNAME E-MAIL
   ```

## Module

| Modul | Aufruf | Funktion |
| --- | --- | --- |
| Tagesmix | `/` oder `/?modul=tagesmix` | Öffentliches Tortendiagramm mit Datumsauswahl, Energiemengen, Anteilen und Datenstand in der Zeitzone Europe/Berlin. |
| Anmeldung | `/?modul=anmeldung` | Anmeldung mit Benutzername und Passwort. Die Abmeldung erfolgt über die Hauptnavigation. Pro IP-Adresse sind acht Anmeldeversuche innerhalb von fünf Minuten möglich. |
| Nutzerverwaltung | `/?modul=userverwaltung` | Administratoren sehen die Konten, legen weitere Konten an und bearbeiten E-Mail-Adresse, Passwort und Rolle. |

Ein Benutzerkonto erhält Zugriff auf die öffentlichen Module und kann sich anmelden. Die Rolle Administrator schaltet die Nutzerverwaltung frei. Administratoren können ihre eigene Rolle nicht ändern. Ein neues Passwort beendet die bestehenden Sitzungen des betroffenen Kontos.

Die Anwendung erwartet mindestens 12 Zeichen und höchstens 72 UTF-8-Bytes pro Passwort. Sie speichert Passwort-Hashes und verwendet für schreibende Formulare CSRF-Tokens.
