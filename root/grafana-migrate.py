#!/usr/bin/env python3
# Copyright (C) 2026 Bastian Kleinschmidt
# SPDX-License-Identifier: AGPL-3.0-only
#
# This file is part of Solaranzeige Docker.
#
# Solaranzeige Docker is free software: you can redistribute it and/or modify
# it under the terms of the GNU Affero General Public License as published by
# the Free Software Foundation, version 3 of the License.
#
# Solaranzeige Docker is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
# GNU Affero General Public License for more details.
#
# You should have received a copy of the GNU Affero General Public License
# along with Solaranzeige Docker. If not, see <https://www.gnu.org/licenses/>.

"""Remove discontinued Angular panels before upgrading the Grafana database."""

import json
import sqlite3
import sys
from contextlib import closing

REMOVED_TYPES = {"agenty-flowcharting-panel", "yesoreyeram-boomtable-panel"}


def remove_unsupported_panels(dashboard):
    removed = 0
    for collection in ("panels", "rows"):
        children = dashboard.get(collection)
        if not isinstance(children, list):
            continue
        compatible = []
        for child in children:
            if isinstance(child, dict):
                if child.get("type") in REMOVED_TYPES:
                    removed += 1
                    continue
                removed += remove_unsupported_panels(child)
            compatible.append(child)
        dashboard[collection] = compatible
    return removed


with closing(sqlite3.connect(sys.argv[1])) as database, database:
    for dashboard_id, raw in database.execute("SELECT id, data FROM dashboard WHERE is_folder=0"):
        dashboard = json.loads(raw)
        if not isinstance(dashboard, dict):
            continue
        removed = remove_unsupported_panels(dashboard)
        if removed:
            database.execute("UPDATE dashboard SET data=? WHERE id=?", (json.dumps(dashboard), dashboard_id))
            print(f"Grafana dashboard {dashboard_id}: removed {removed} unsupported panels")
