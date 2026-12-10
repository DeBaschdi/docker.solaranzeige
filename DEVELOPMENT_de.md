<!--
Copyright (C) 2026 Bastian Kleinschmidt
SPDX-License-Identifier: AGPL-3.0-only

This file is part of Solaranzeige Docker.

Solaranzeige Docker is free software: you can redistribute it and/or modify
it under the terms of the GNU Affero General Public License as published by
the Free Software Foundation, version 3 of the License.

Solaranzeige Docker is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License
along with Solaranzeige Docker. If not, see <https://www.gnu.org/licenses/>.
-->

# Solaranzeige Docker entwickeln

[English](DEVELOPMENT.md) · [Installation](README.md) · [Betrieb](ADMIN_de.md) · [Mitgelieferte Komponenten](vendor/VENDOR_de.md)

## Inhalt

- [Builds und Quellcode](#builds-und-quellcode)
- [Start, Migration und Updates](#start-migration-und-updates)
- [Geräte, Daten und Weboberfläche](#geräte-daten-und-weboberfläche)
- [Tests und Releases](#tests-und-releases)

## Builds und Quellcode

| Bereich | Dateien | Aufgabe |
| --- | --- | --- |
| Image-Builds | [AMD64](Dockerfile.amd64), [ARM64](Dockerfile.arm64v8), [ARMv7](Dockerfile.arm32v7), [Legacy](Dockerfile.amd64_legacy) | PHP, Grafana, InfluxDB, Architektur und Image-Version |
| System und Abhängigkeiten | [install-modern](root/install-modern), [install-legacy](root/install-legacy), [install-forecast](root/install-forecast), [install-grafana-plugins](root/install-grafana-plugins) | Systempakete, PHP-Erweiterungen, Python-Umgebung und Grafana-Plugins |
| Container-Einbindung | [Compose](docker-compose.yml), [Unraid-Template](Templates/Unraid/my-Solaranzeige.xml), [Manifest](multi-arch-manifest.yaml) | Volumes, Ports, Dienstschalter und Tags |
| Solaranzeige-Quellen | [Mitgelieferte Dateien](root/defaults), [Programmversion](root/version), [Komponentenliste](vendor/VENDOR_de.md) | Dateien aus dem Original und Docker-Vorgaben |
| Start und Dienste | [entrypoint](root/entrypoint), [solaranzeige.process](root/solaranzeige.process), [solaranzeige_cron](root/solaranzeige_cron) | Volumes, Migration, Berechtigungen, Dienste und Versionsausgabe |
| Einrichtung und Updates | [solaranzeige.setup](root/solaranzeige.setup), [solaranzeige.update](root/solaranzeige.update), [solaranzeige.install-files](root/solaranzeige.install-files) | Einrichtung, vorbereitete Updates und Dateisicherungen |
| Kompatibilität | [Hardwareabfragen](root/solaranzeige.docker-compat), [Grafana-Migration](root/grafana-migrate.py), [Pheditor-Migration](root/pheditor-upgrade.php) | Pi-Anpassungen und Migration dauerhafter Daten |
| Weboberfläche | [Quick Access](root/defaults/www/html/index.php), [Pheditor](vendor/pheditor) | Status, aktuelle Protokolle und Bearbeiten der Konfiguration |
| Isolierter Test | [compatibility.sh](tests/compatibility.sh) | Offline-Start, Dienstschalter, MQTT, Dateiänderungen und Migration |

Die drei Hauptarchitekturen verwenden Debian 13 Slim. Das Legacy-Image verwendet Debian Buster und baut PHP gegen dieses System. ARMv7 bleibt auf InfluxDB 1.8.10, solange kein neuerer unterstützter 32-Bit-Build verfügbar ist. Halte die vier Dockerfiles bei Änderungen an der Installation und den Dienstschaltern konsistent.

## Start, Migration und Updates

Der Einstiegspunkt ergänzt fehlende Konfigurationen und migriert die Anwendung einmal pro mitgelieferter Version. Er sichert ersetzte Dateien und überspringt persönliche PHP-Konfigurationen, Math-Dateien und Editoreinstellungen. Das Prozessskript startet Apache und die aktivierten Dienste und folgt dem Anwendungsprotokoll. Cron wird nach der Einrichtung aktiv. Die gewohnten Einhängepunkte und Verknüpfungen gehören zur Kompatibilität des Images.

Prüfe bei einer neuen Raspberry-Pi-Version Paketstände, Anwendung, Grafana-Definitionen und den offiziellen Updater. Übernimm die Originalquellen und dokumentiere die Herkunft unter `vendor/`. Abhängigkeiten und nötige Docker-Anpassungen an Hardwareabfragen bleiben separat. Der Updater prüft `motd`, lädt die Dateien in ein temporäres Verzeichnis, passt die Hardwareabfragen an und prüft das PHP vor der Installation. Dienstpakete und Einstellungen bleiben dabei erhalten.

## Geräte, Daten und Weboberfläche

Erhalte Reglernummern, Messreihen, Feldnamen, Zeitstempel, Berechnungsdateien und bestehende Dashboard-Pfade. Prüfe geänderte Abfragen mit realen oder aufgezeichneten Eingangsdaten. Teste bei SMA die Modbus-Wechselrichter und den UDP-Multicast-Parser des Energy Meter getrennt. Prüfe den neuen Eintrag in InfluxDB, gegebenenfalls auch die Ergebnisse der eigenen Math-Datei. Nutze ein Wegwerfziel und halte Zugangsdaten und Gerätekennungen aus Testdaten heraus.

Quick Access zeigt das Anwendungsprotokoll und verlinkt Grafana, den Editor und die Steuerung. Dokumentiere die Pheditor-Version und lokale Änderungen. Prüfe bei Änderungen an Verknüpfungen die Navigation und speichere eine Testdatei an jedem betroffenen Einhängepunkt. Kontrolliere nach dem Neuerstellen des Containers, ob der bearbeitete Inhalt noch vorhanden ist.

## Tests und Releases

```sh
docker build -f Dockerfile.amd64 -t solaranzeige:development .
bash tests/compatibility.sh solaranzeige:development takealug/solaranzeige:amd64
```

Der Test erstellt eigene Volumes, legt mit dem vorherigen Image Messwerte und Einstellungen an und migriert diese im Kandidaten. Der Kandidat läuft ohne Netzwerk. Verwende für Wetteranbieter und echte Geräte eine getrennte Testinstanz mit Zugriff auf die benötigten Ziele. Prüfe einen echten Forecast-Eintrag und die Dienstschalter. Führe Paket- und Starttests auf ARMv7, ARM64 und dem betreffenden Legacy-NAS aus, bevor du diese Tags veröffentlichst.

Setze in allen vier Dockerfiles dieselbe Image-Version. Aktualisiere Versionstabelle und Anleitungen, prüfe die Plattformen im Manifest und baue und teste jedes Image. Erfasse die aktive Solaranzeige-Version separat. Halte Paketstände, Kompatibilitätsänderungen und Hinweise für den Betrieb in den Release Notes fest.
