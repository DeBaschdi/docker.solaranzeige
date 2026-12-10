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

# Mitgelieferte Komponenten

[English](VENDOR.md) · [Entwicklung](../DEVELOPMENT_de.md)

Für die eigene Docker-Integration gilt AGPL-3.0-only. Mitgelieferte Komponenten behalten die Urheber- und Lizenzhinweise ihrer Quellen.

| Komponente | Herkunft und Version | Einbindung |
| --- | --- | --- |
| Solaranzeige | Ulrich Kunz, Solaranzeige 7.0.2 Trixie, Raspberry-Pi-Image für 64 Bit | Anwendung und Vorlagen unter `root/defaults/www/html`. Die vorhandenen Hinweise bleiben in den Originaldateien. Für die GPL-lizenzierten Komponenten liegt der [GPL-Text](GPL-3.0.txt) bei. [Solaranzeige](https://solaranzeige.de/solaranzeige.php) |
| Solaranzeige-Dashboards | Grafana-Definitionen aus demselben Raspberry-Pi-Image | JSON unter `root/defaults/grafana/dashboards`. Die Docker-Version lässt inkompatible Angular-Panels weg. |
| Docker-Vorlagen und Supportskript | Bisherige Distribution aus `solar_config` | Vorgaben unter `root/defaults/solaranzeige`. Das unveränderte Supportskript lädt bei manuellem Aufruf die Dateien für den bestehenden Rücktunnel. [Quellen](https://github.com/DeBaschdi/solar_config) |
| Pheditor | 2.1.3 | Quellcode und [MIT-Lizenz](pheditor/LICENSE) unter `vendor/pheditor`. Das Projekt enthält Anpassungen für die bestehenden Volume-Pfade. [Upstream-Release](https://github.com/pheditor/pheditor/releases/tag/2.1.3) |
| PVForecast | 2.11.04, Quellstand `25d05dd67fd73b55569d5650d82f73db1cc75acf` | Das Image lädt PVForecast beim Build und passt eine NumPy-Konvertierung für den DWD-Abruf an. [Quellen](https://github.com/StefaE/PVForecast/tree/25d05dd67fd73b55569d5650d82f73db1cc75acf) |
| PHP, InfluxDB, Grafana und Grafana-Plugins | Versionsangaben in Dockerfiles und Plugin-Installation | Installation beim Build unter den jeweiligen Originallizenzen. |
| CA-Zertifikate | Mozilla-Wurzelzertifikate | Die historische Datei `root/cacert.crt` behält ihren Originalhinweis. Zur Laufzeit verwendet der Container das Zertifikatspaket seines Images. |

Der Docker-Build und der Anwendungsupdater passen Kopien der vier Originalskripte für die Hardwareabfrage an. Die Originalquellen bleiben im Repository erhalten.
