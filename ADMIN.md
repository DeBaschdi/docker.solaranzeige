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

# Solaranzeige Docker administration

[Deutsch](ADMIN_de.md) · [Installation](README.md) · [Development](DEVELOPMENT.md) · [Bundled components](vendor/VENDOR.md)

## Contents

- [Installation and setup](#installation-and-setup)
- [Data and configuration](#data-and-configuration)
- [Updates and recovery](#updates-and-recovery)
- [External services, MQTT and devices](#external-services-mqtt-and-devices)
- [PVForecast](#pvforecast)
- [Logs and remote support](#logs-and-remote-support)

## Installation and setup

Use the published architecture tag or the multi-platform `latest` tag. The separate `legacy` tag uses Debian Buster for older AMD64 NAS systems. The [README](README.md) shows the container options, ports and volume mounts.

1. Mount all five persistent directories. Set `USER_ID` and `GROUP_ID` for the owner of the application files and the group that can edit them.
2. Start the container. Open the mapped HTTP port to view Quick Access and follow the setup prompt. Run `docker exec -it Solaranzeige /solaranzeige/setup`.
3. Configure the inverter type and address in `user.config.php`. Restart the container and check `solaranzeige.log` for the first successful read. Set up Grafana and change the default file-editor password.
4. For installations with multiple controllers, edit the settings for each controller and select the multi-controller job in the persistent cron file. Retain the final newline.

## Data and configuration

| Mount | Persistent contents |
| --- | --- |
| `/solaranzeige` | Service configuration under `config/`, cron file, setup and support commands, migration backups |
| `/var/www` | Device and user configuration, calculation files, application files, logs under `log/` |
| `/var/lib/influxdb` | Local InfluxDB 1.x databases and metadata |
| `/var/lib/grafana` | Accounts, dashboards, data sources and plugins |
| `/pvforecast` | PVForecast files, `config.ini` and `solcast_light_config.ini` |

Pheditor opens under `/solaranzeige/config`. Its shortcuts open the active cron schedule, the web files and the two PVForecast settings files. The browser terminal is disabled. Save, then restart if changing a service configuration. The container copies the persisted Mosquitto, InfluxDB and Grafana configuration into place at startup.

## Updates and recovery

Take a consistent backup of all five volumes with the container stopped. Retain the current image tag or digest. Create the replacement container with the same mounts and parameters.

- The image update can change the system packages and the app bundled in the image. Existing user configuration, math files and cron schedules are retained. The migration saves a Grafana SQLite backup and copies of replaced application files in `/solaranzeige/upgrade-backups`.
- `docker exec -it Solaranzeige update` fetches the Solaranzeige application published by Ulrich Kunz on `solaranzeige.de`. It validates the staged PHP and checks the published version before installing it. A server release older than the installed application is skipped. `UPDATE=yes` checks at startup after setup. Use `UPDATE=no` to stay on the installed application.
- Grafana 13 removes Angular support. The migration removes Flowcharting and Boom Table panels from existing dashboards. Their definitions remain in the Grafana backup. For a dashboard that used those panels, rebuild the affected panels in Grafana 13.
- Test custom calculation files on PHP 8.3 before changing a live site. A legacy math file may assume array access on a value that the application supplies as a string.
- To roll back, stop the new container, restore every pre-upgrade mount and start the previous image. Keep the migration backups for inspecting individual files.

## External services, MQTT and devices

Set the corresponding switch to `no` to disable a bundled service (`GRAFANA`, `INFLUXDB`, `MOSQUITTO`). Configure external addresses in Solaranzeige, Grafana or PVForecast as applicable. The HTTP page and file editor remain available with all three turned off. Map the broker port only for clients that need it. The bundled broker configuration allows anonymous clients on its listener.

For a serial adapter, pass the matching device with Docker's device mapping and use the correct device path in Solaranzeige. For an SMA Energy Meter, the container must receive the meter's UDP multicast. Provide a network attachment with access to the meter's multicast segment and check the controller log. For a network inverter, verify the documented connection settings and reachability from the container.

## PVForecast

The image includes PVForecast and its Python environment. Edit `/pvforecast/config.ini` for the selected provider and InfluxDB destination. Configure `solcast_light_config.ini` if using SolCastLight. Enable the corresponding schedule in `/solaranzeige/solaranzeige_cron`, restart, and check the forecast measurement in InfluxDB. To run it once, use:

```sh
docker exec Solaranzeige sh -c 'cd /pvforecast && pvforecast-python PVForecasts.py'
```

`pvforecast.update` updates PVForecast independently of the Solaranzeige application and keeps both INI files.

## Logs and remote support

`docker logs Solaranzeige` shows the Docker image version, the installed Solaranzeige version and the application log. Check `/var/www/log/update.log` for the application updater and `/var/www/log/grafana/console.log` for Grafana startup. `/etc/motd` shows the active application version.

For an agreed support session with Ulrich Kunz, run `docker exec -it Solaranzeige /solaranzeige/support`. The shipped helper uses the existing Solaranzeige support procedure, which starts SSH inside the container and opens the reverse tunnel. Restart the container to end that session. Access is initiated by the administrator from the container console.
