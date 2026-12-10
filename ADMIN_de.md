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

# Solaranzeige Docker betreiben

[English](ADMIN.md) · [Installation](README.md) · [Entwicklung](DEVELOPMENT_de.md) · [Mitgelieferte Komponenten](vendor/VENDOR_de.md)

## Inhalt

- [Installation und Einrichtung](#installation-und-einrichtung)
- [Daten und Konfiguration](#daten-und-konfiguration)
- [Updates und Wiederherstellung](#updates-und-wiederherstellung)
- [Externe Dienste, MQTT und Geräte](#externe-dienste-mqtt-und-geräte)
- [PVForecast](#pvforecast)
- [Protokolle und Fernwartung](#protokolle-und-fernwartung)

## Installation und Einrichtung

Verwende das Tag für deine Architektur oder das plattformübergreifende `latest`. Für ältere AMD64-NAS gibt es das separate Tag `legacy` auf Debian Buster. Die [README](README.md) listet Optionen, Ports und Einhängepunkte.

1. Binde alle fünf persistenten Verzeichnisse ein. Setze `USER_ID` und `GROUP_ID` passend zu Eigentümer und Gruppe der bearbeitbaren Anwendungsdateien.
2. Starte den Container. Öffne Quick Access am zugeordneten HTTP-Port und führe `docker exec -it Solaranzeige /solaranzeige/setup` aus.
3. Trage Gerätetyp und Adresse in `user.config.php` ein. Starte den Container neu und prüfe die erste erfolgreiche Abfrage in `solaranzeige.log`. Richte Grafana ein und ändere das Standardkennwort des Datei-Editors.
4. Bei mehreren Reglern konfigurierst du jedes Gerät einzeln und wählst den Multi-Regler-Job in der persistenten Cron-Datei. Lasse am Ende der Datei einen Zeilenumbruch stehen.

## Daten und Konfiguration

| Einhängepunkt | Persistente Inhalte |
| --- | --- |
| `/solaranzeige` | Dienstkonfiguration unter `config/`, Cron-Datei, Setup und Support, Migrationssicherungen |
| `/var/www` | Geräte- und Benutzerkonfiguration, eigene Math-Dateien, Programmdateien und Protokolle unter `log/` |
| `/var/lib/influxdb` | Lokale InfluxDB-1.x-Datenbanken und Metadaten |
| `/var/lib/grafana` | Konten, Dashboards, Datenquellen und Plugins |
| `/pvforecast` | PVForecast-Dateien, `config.ini` und `solcast_light_config.ini` |

Pheditor öffnet `/solaranzeige/config`. Die Verknüpfungen führen zum aktiven Cron-Zeitplan, zu den Webdateien und zu beiden PVForecast-Konfigurationsdateien. Das Terminal im Browser ist deaktiviert. Starte den Container nach einer Änderung der Dienstkonfiguration neu. Beim Start übernimmt er die persistenten Konfigurationsdateien für Mosquitto, InfluxDB und Grafana.

## Updates und Wiederherstellung

Sichere alle fünf Volumes bei gestopptem Container. Merke dir das Image-Tag oder den Digest. Lege den Ersatzcontainer mit denselben Einhängepunkten und Parametern an.

- Das Image-Update kann Systempakete und die mitgelieferte Anwendung ändern. Eigene Konfiguration, Math-Dateien und Cron-Zeiten werden übernommen. Unter `/solaranzeige/upgrade-backups` liegen Kopien ersetzter Dateien und der Grafana-SQLite-Datenbank.
- `docker exec -it Solaranzeige update` holt die von Ulrich Kunz auf `solaranzeige.de` veröffentlichte Solaranzeige. Das Skript prüft die PHP-Dateien und die veröffentlichte Version vor der Installation. Ein älterer Serverstand wird übersprungen. `UPDATE=yes` prüft nach der Einrichtung bei jedem Start. Mit `UPDATE=no` bleibt die installierte Anwendung aktiv.
- Grafana 13 hat keinen Angular-Support mehr. Die Migration entfernt Flowcharting- und Boom-Table-Panels. Die bisherigen Definitionen stehen in der Grafana-Sicherung. Betroffene Panels lassen sich in Grafana 13 neu aufbauen.
- Prüfe eigene Math-Dateien vor der Umstellung auf PHP 8.3. Ältere Dateien können auf einen Wert als Array zugreifen, obwohl die Solaranzeige dort eine Zeichenkette liefert.
- Für die Rückkehr zum alten Stand stoppst du den neuen Container, stellst alle Volumes aus der Sicherung vor der Migration wieder her und startest das bisherige Image.

## Externe Dienste, MQTT und Geräte

Schalte interne Dienste über `GRAFANA=no`, `INFLUXDB=no` oder `MOSQUITTO=no` einzeln ab. Trage die externen Adressen in Solaranzeige, Grafana oder PVForecast ein. Quick Access und der Editor bleiben auch bei drei abgeschalteten Diensten erreichbar. Gib den MQTT-Port nur für die benötigten Clients frei. Der mitgelieferte Broker erlaubt an seinem Listener anonyme Verbindungen.

Reiche serielle Adapter über die Docker-Gerätezuordnung durch und trage den passenden Gerätepfad ein. Für einen SMA Energy Meter braucht der Container Zugang zum UDP-Multicast des Zählers. Prüfe, ob die Netzwerkanbindung das Multicast-Segment erreicht und ob das Reglerprotokoll Daten zeigt. Bei Wechselrichtern im LAN prüfst du die Geräteeinstellungen und den Zugriff aus dem Container.

## PVForecast

Das Image liefert PVForecast mit Python-Umgebung aus. In `/pvforecast/config.ini` stellst du Anbieter und InfluxDB-Ziel ein. Für SolCastLight gibt es `solcast_light_config.ini`. Aktiviere den passenden Zeitplan in `/solaranzeige/solaranzeige_cron`, starte neu und prüfe die Forecast-Messreihe in InfluxDB. Einmaliger Abruf:

```sh
docker exec Solaranzeige sh -c 'cd /pvforecast && pvforecast-python PVForecasts.py'
```

`pvforecast.update` aktualisiert PVForecast unabhängig von Solaranzeige und erhält beide INI-Dateien.

## Protokolle und Fernwartung

`docker logs Solaranzeige` zeigt Image-Version, installierte Solaranzeige-Version und das Anwendungsprotokoll. In `/var/www/log/update.log` findest du Meldungen des Anwendungsupdates, in `/var/www/log/grafana/console.log` den Grafana-Start. `/etc/motd` zeigt den aktiven Anwendungsstand.

Starte für einen vereinbarten Supporttermin mit Ulrich Kunz wie bisher `docker exec -it Solaranzeige /solaranzeige/support`. Das mitgelieferte Skript startet SSH im Container und baut den bisherigen Rücktunnel auf. Ein Container-Neustart beendet die Sitzung. Der Administrator startet die Fernwartung über die Konsole.
