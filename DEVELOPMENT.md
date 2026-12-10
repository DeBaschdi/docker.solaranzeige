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

# Solaranzeige Docker development

[Deutsch](DEVELOPMENT_de.md) · [Installation](README.md) · [Administration](ADMIN.md) · [Bundled components](vendor/VENDOR.md)

## Contents

- [Builds and source files](#builds-and-source-files)
- [Startup, migration and updates](#startup-migration-and-updates)
- [Devices, data and the web interface](#devices-data-and-the-web-interface)
- [Testing and releases](#testing-and-releases)

## Builds and source files

| Area | Files | Responsibility |
| --- | --- | --- |
| Image builds | [Dockerfile.amd64](Dockerfile.amd64), [Dockerfile.arm64v8](Dockerfile.arm64v8), [Dockerfile.arm32v7](Dockerfile.arm32v7), [Dockerfile.amd64_legacy](Dockerfile.amd64_legacy) | PHP, Grafana, InfluxDB, architecture and image version |
| System and dependencies | [install-modern](root/install-modern), [install-legacy](root/install-legacy), [install-forecast](root/install-forecast), [install-grafana-plugins](root/install-grafana-plugins) | System packages, PHP extensions, Python environment and Grafana plugins |
| Container integration | [Compose](docker-compose.yml), [Unraid template](Templates/Unraid/my-Solaranzeige.xml), [manifest](multi-arch-manifest.yaml) | Mounts, ports, service switches and tag mapping |
| Solaranzeige sources | [Packaged defaults](root/defaults), [application version](root/version), [component inventory](vendor/VENDOR.md) | Upstream files and Docker defaults |
| Startup and service lifecycle | [entrypoint](root/entrypoint), [solaranzeige.process](root/solaranzeige.process), [solaranzeige_cron](root/solaranzeige_cron) | Initialise volumes, migrate, set permissions, launch services and record both versions |
| Updater and setup | [solaranzeige.setup](root/solaranzeige.setup), [solaranzeige.update](root/solaranzeige.update), [solaranzeige.install-files](root/solaranzeige.install-files) | Initial configuration, staged upstream update and per-file backup |
| Compatibility | [Hardware probes](root/solaranzeige.docker-compat), [Grafana migration](root/grafana-migrate.py), [Pheditor migration](root/pheditor-upgrade.php) | Adapt Raspberry Pi assumptions and migrate prior persisted data |
| Web interface | [Quick Access](root/defaults/www/html/index.php), [Pheditor](vendor/pheditor) | Status, recent logs and editing mounted configuration |
| Isolated test | [compatibility.sh](tests/compatibility.sh) | Offline startup, service switches, MQTT round trip, editing and old-volume migration |

The three primary architectures use Debian 13 Slim. The separate legacy build uses Debian Buster and compiles PHP against that system. ARMv7 stays on InfluxDB 1.8.10 until a newer supported 32-bit build exists. Keep the four Dockerfiles aligned when changing application installation or runtime switches.

## Startup, migration and updates

The entry point seeds persistent configuration, upgrades the application once per bundled version and backs up replaced files. File-level exclusions keep user and per-device PHP configuration, custom math and editor settings. The process script starts Apache and the enabled services and follows the application log. It installs the cron schedule only after setup. Docker's default path and the old volume aliases are compatibility interfaces.

From a new Raspberry Pi release, inspect the package inventory, application files, Grafana dashboard definitions and the official updater. Import the original sources and record provenance under `vendor/`. Adapt dependencies and small hardware probes outside those source files. The updater checks `motd`, stages files, applies the hardware adaptation and checks PHP before touching the persistent web files. It leaves service packages and settings alone.

## Devices, data and the web interface

Preserve upstream controller numbers, measurement and field names, timestamps, calculation files and the paths used by existing dashboards. Verify real or captured input for changed reads. For SMA, cover Modbus inverters and the Energy Meter UDP multicast decoder separately. Check a fresh write to InfluxDB, including derived values from the user's math file if available. Use a disposable destination and omit credentials and device identifiers from fixtures.

Quick Access reads the application log and links to Grafana, the editor and automation. Keep Pheditor upstream version and local modifications documented. Changing its directory aliases requires testing both navigation and an actual save under each mounted path. Ensure the file still exists with the edited content after container recreation.

## Testing and releases

```sh
docker build -f Dockerfile.amd64 -t solaranzeige:development .
bash tests/compatibility.sh solaranzeige:development takealug/solaranzeige:amd64
```

The test creates disposable named volumes, starts the previous image to seed data, then upgrades those volumes. The candidate runs with networking disabled. For provider-backed forecasts and meter inputs use a separate disposable test instance with only the required network access. Test a real forecast write and verify independently enabled and disabled services. Run the package and startup checks on ARMv7, ARM64 and the target legacy NAS before publishing those tags.

Set the same image version in all four Dockerfiles, update the version table and guides, confirm the platform names in the manifest, and build and test each image. Record the active application version independently. Include package pins, compatibility changes and operational differences in the release notes.
