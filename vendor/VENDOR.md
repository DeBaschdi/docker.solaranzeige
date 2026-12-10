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

# Bundled components

[Deutsch](VENDOR_de.md) · [Development](../DEVELOPMENT.md)

The Docker integration is AGPL-3.0-only. Bundled components retain the copyright and licence terms of their source releases.

| Component | Source and version | Integration |
| --- | --- | --- |
| Solaranzeige | Ulrich Kunz, Solaranzeige 7.0.2 64-bit Trixie Raspberry Pi image | Application and templates under `root/defaults/www/html`. The upstream notices remain in the source files. The GPL text used by upstream GPL-covered components is provided in [GPL-3.0.txt](GPL-3.0.txt). [Solaranzeige](https://solaranzeige.de/solaranzeige.php) |
| Solaranzeige dashboards | Dashboard definitions exported from Grafana in the same Raspberry Pi image | JSON under `root/defaults/grafana/dashboards`. The Docker distribution omits unsupported Angular panels. |
| Docker templates and support helper | Existing `solar_config` distribution | Defaults under `root/defaults/solaranzeige`. The existing helper runs on request and retrieves the files used for the established support tunnel. [Source](https://github.com/DeBaschdi/solar_config) |
| Pheditor | 2.1.3 | Source and [MIT licence](pheditor/LICENSE) under `vendor/pheditor`. The project carries changes for its existing volume paths. [Upstream release](https://github.com/pheditor/pheditor/releases/tag/2.1.3) |
| PVForecast | 2.11.04, source commit `25d05dd67fd73b55569d5650d82f73db1cc75acf` | Fetched at image build time. The Docker build adapts a NumPy conversion in the DWD reader. [Source](https://github.com/StefaE/PVForecast/tree/25d05dd67fd73b55569d5650d82f73db1cc75acf) |
| PHP, InfluxDB, Grafana and Grafana plugins | Versions pinned in the Dockerfiles and plugin installer | Installed at build time under their respective upstream licences. |
| CA certificate bundle | Mozilla roots | The repository's historical `root/cacert.crt` retains its original notice. Runtime trust comes from the current image's CA bundle. |

The Docker build and application updater apply container-specific compatibility edits to copies of the four upstream hardware-probe scripts. The original source copies stay intact in the repository.
