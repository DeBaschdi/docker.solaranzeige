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

# Solaranzeige Docker

[Deutsch](AGENTS_de.md)

Read [DEVELOPMENT.md](DEVELOPMENT.md) for the module map and tests. [README.md](README.md) covers installation. [ADMIN.md](ADMIN.md) covers configuration and operation.

Preserve the five mount paths, environment switches, cron configuration, documented commands and existing measurement names. Check fresh startup and migration whenever a change touches persisted files. Test on disposable volumes. Keep private site configuration, credentials and meter captures out of the repository.

Keep upstream application files and their notices intact. Document the source and local integration of each component in [VENDOR.md](vendor/VENDOR.md). Apply the project AGPL notice to the files written for this Docker project. Keep the English and German guides consistent with the code and update the Compose and Unraid examples when a public setting changes.
