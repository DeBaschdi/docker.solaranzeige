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

# docker.solaranzeige
<img src="https://raw.githubusercontent.com/DeBaschdi/docker.solaranzeige/master/root/defaults/solaranzeige/splash.png" height="100" width="150">

[Administration](ADMIN.md) · [Development](DEVELOPMENT.md) · [Bundled components](vendor/VENDOR.md) · [Betrieb auf Deutsch](ADMIN_de.md)

### Prerequisites
You will need to have `docker` installed on your system and the user you want to run it needs to be in the `docker` group.

The `latest` tag selects AMD64, ARMv7 or ARM64 automatically. The `:amd64`, `:arm32v7` and `:arm64v8` tags select an architecture explicitly. The separate `:legacy` tag is for older AMD64 Synology systems.

## Technical info for docker GUIs (e.g. Synology, UnRaid, OpenMediaVault)
To learn how to manually start the container or about available parameters (you might need for your GUI used) see the following example:

```
docker run \
  -d \
  -e USER_ID="99" \
  -e GROUP_ID="100" \
  -e TIMEZONE="Europe/Berlin" \
  -e UPDATE="yes" \
  -e MOSQUITTO="yes" \
  -e INFLUXDB="yes" \
  -e GRAFANA="yes" \
  -p 3000:3000 \
  -p 1883:1883 \
  -p 8080:80 \
  -v {SOLARANZEIGE_STORAGE}:/solaranzeige \
  -v {INFLUXDB_STORAGE}:/var/lib/influxdb \
  -v {GRAFANA_STORAGE}:/var/lib/grafana \
  -v {PVFORECAST_STORAGE}:/pvforecast \
  -v {WWW_STORAGE}:/var/www \
  --name=Solaranzeige \
  --restart unless-stopped \
  --tmpfs /tmp \
  --tmpfs /var/log \
  takealug/solaranzeige:tag
```

The available parameters in detail:

| Parameter | Optional | Values/Type | Default | Description |
| ---- | --- | --- | --- | --- |
| `USER_ID` | yes | [integer] | 99 | UID to run Solaranzeige as |
| `GROUP_ID` | yes | [integer] | 100 | GID to run Solaranzeige as |
| `TIMEZONE` | yes | [string] | Europe/Berlin | Timezone for the container |
| `-p` | no | [integer] | 3000:3000 | Map Grafana Listenport inside this Container to Host Device Listen Port (Bridge Mode) |
| `-p` | no | [integer] | 1883:1883 | Map Mosquitto Listenport inside this Container to Host Device Listen Port (Bridge Mode) |
| `-p` | no | [integer] | 8080:80 | Map the Apache HTTP port to the host |
| `UPDATE` | yes | yes, no | yes | Check for a Solaranzeige application update at startup after setup |
| `MOSQUITTO` | yes | yes, no | yes | Turn On / Off mosquitto service inside this Container |
| `INFLUXDB` | yes | yes, no | yes | Run the bundled InfluxDB service |
| `GRAFANA` | yes | yes, no | yes | Run the bundled Grafana service |

Frequently used volumes:
 
| Volume | Optional | Description |
| ---- | --- | --- |
| `SOLARANZEIGE_STORAGE` | no | The directory to persist /solaranzeige with Crontab Settings to |
| `INFLUXDB_STORAGE` | no | The directory to to persist /var/lib/influxdb to |
| `GRAFANA_STORAGE` | no | The directory to to persist /var/lib/grafana to |
| `PVFORECAST_STORAGE` | no | The directory to to persist /pvforecast to |
| `WWW_STORAGE` | no | The directory to to persist /var/www to |

When passing volumes please replace the name including the surrounding curly brackets with existing absolute paths with correct permissions.


> **Note:** `INFLUXDB_STORAGE` persist the Database for Grafana. 
> **Note:** `GRAFANA_STORAGE` persist Grafana settings and Dashboards. 
> **Note:** `WWW_STORAGE` persist logfiles and all script-files from solaranzeige.de. 
> **Note:** `PVFORECAST_STORAGE` persist PVForecast data from https://github.com/StefaE/PVForecast
>

## Docker image 1.0.0

The Docker image contains the Solaranzeige application and setup templates from Ulrich Kunz’s 7.0.2 Raspberry Pi release. The first boot works offline. The startup log shows the Docker image version and the active Solaranzeige version separately. The Quick Access page, file editor, PVForecast and the existing volume paths remain available.

| Tag | Base image | PHP | Grafana | InfluxDB |
| --- | --- | --- | --- | --- |
| `amd64`, `arm64v8` | Debian 13 Slim | 8.3.33 | 13.2.1 | 1.13.2 |
| `arm32v7` | Debian 13 Slim | 8.3.33 | 13.2.1 | 1.8.10 |
| `legacy` | Debian 10 Buster Slim | 8.3.33 | 13.2.1 | 1.13.2 |

InfluxData publishes the current 1.x build for AMD64 and ARM64. The 32-bit ARM image uses InfluxDB 1.8.10. `latest` selects the matching Debian 13 image. Choose `:legacy` explicitly for older Synology systems.

### Upgrade an existing container

Keep all five volume mounts and stop the old container before taking a backup. Back up the InfluxDB and Grafana volumes as well as the application and configuration volumes. Start the new image with the same mounts. It keeps existing user configurations, MQTT and database settings, custom calculation files, cron schedules and PVForecast settings. It saves replaced application files and the previous Grafana SQLite database under `/solaranzeige/upgrade-backups`.

Grafana 13 removes Angular support. The upgrade removes Flowcharting and Boom Table panels from existing dashboards and keeps their original definitions in the Grafana backup. It replaces the legacy D3 Gauge plugin with its React version. [Grafana Angular migration documentation](https://grafana.com/docs/grafana/latest/developers/angular_deprecation/)

Run `update` in the container and confirm twice to install the latest Solaranzeige application version that Ulrich Kunz publishes on `solaranzeige.de`. This command updates the application files. Docker image updates, including Debian, PHP, Grafana and InfluxDB, come through your container manager. Set `UPDATE=no` to disable automatic application updates at container startup. The updater skips versions older than the installed application. Run `pvforecast.update` for a manual PVForecast update. Its two configuration files are kept. Run `steuerung.setup` to restore the bundled automation files. With `-f`, the command also replaces the automation database after saving a copy.

To roll back, stop the new container and restore the pre-upgrade volumes before starting the previous image.

Keep the `legacy` tag on Buster for older Synology systems. Test the new image on a copy of your volumes on the actual NAS before switching an existing installation.
## First Run / Initial Setup Solaranzeige
Inside this Container you need to run /solaranzeige/setup 
connect to the Container e.g 
```
docker exec -ti Solaranzeige /solaranzeige/setup
```
> **Note:** For initial Setup instructions see https://solaranzeige.de/phpBB3/viewtopic.php?f=5&t=305
>> Please, after you finish your Initial Setup, restart this Container, and select your Grafana - Dashboard

## Modify Crontab Settings (Needed for Wallbox or Multi controller Configuration)
Just edit your Persist {SOLARANZEIGE_STORAGE}/solaranzeige_cron File and restart your Container
dont forget to add an empty Newline at the End of this File.

## Modify all Settings like Grafana / Influx ect vie Webbrowser 
Open your Webbrowser and open Solaranzeiges "Quick Access" e.g. IP:8080 and use "File Editor" , standard password is "solar" 
Change the default editor password after setup. Restart the container after saving service configuration.

<img src="https://raw.githubusercontent.com/DeBaschdi/docker.solaranzeige/master/Templates/Unraid/pheditor.png" width="1000" alt="Pheditor with the Solaranzeige configuration tree open">

## Support my work
If you like my Work, please [![Paypal Donation Page](https://www.paypalobjects.com/en_US/i/btn/btn_donate_SM.gif)](https://www.paypal.com/donate/?hosted_button_id=VGZH87355T94S) - thank you! :-)

## Unraid Template
> **Note:** An Template for Unraid can be found here : https://raw.githubusercontent.com/DeBaschdi/docker.solaranzeige/master/Templates/Unraid/my-Solaranzeige.xml
> Please safe it to into \flash\config\plugins\dockerMan\templates-user, after that you can use this Template in Unraids Webui. Docker > Add Container > Select Template and choose Solaranzeige

<img src="https://raw.githubusercontent.com/DeBaschdi/docker.solaranzeige/master/Templates/Unraid/Screenshot.png" height="325" width="265">


