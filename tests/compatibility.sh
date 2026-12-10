#!/bin/bash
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

set -euo pipefail

candidate=${1:?Usage: compatibility.sh CANDIDATE OLD_IMAGE}
old_image=${2:?Usage: compatibility.sh CANDIDATE OLD_IMAGE}
project=solaranzeige-compat-$$
volumes=()
mounts=()
for mount in /solaranzeige /pvforecast /var/www /var/lib/influxdb /var/lib/grafana; do
    volume=$project-${mount##*/}
    docker volume create "$volume" >/dev/null
    volumes+=("$volume")
    mounts+=(-v "$volume:$mount")
done
name=$project
cleanup() {
    docker rm -f "$name" >/dev/null 2>&1 || true
    docker volume rm "${volumes[@]}" >/dev/null
}
trap cleanup EXIT

inside() { docker exec "$name" "$@"; }
wait_http() {
    for attempt in {1..240}; do
        if inside curl --max-time 2 -fsS "$1" >/dev/null 2>&1; then return; fi
        if [[ $(docker inspect -f '{{.State.Running}}' "$name") != true ]]; then break; fi
        sleep 1
    done
    docker logs --tail 20 "$name" >&2
    inside tail -10 /var/www/log/grafana/console.log 2>/dev/null >&2 || true
    printf 'HTTP endpoint unreachable: %s\n' "$1" >&2
    return 1
}
start_candidate() {
    docker run -d --name "$name" --network none -e UPDATE=no "${mounts[@]}" "$@" "$candidate" >/dev/null
}
stop_container() { docker stop -t 25 "$name" >/dev/null; docker rm "$name" >/dev/null; }
assert_ports_closed() {
    for port in "$@"; do
        inside bash -c "! timeout 2 bash -c 'echo >/dev/tcp/127.0.0.1/$port' 2>/dev/null"
    done
}

echo 'Offline fresh install'
start_candidate
wait_http http://127.0.0.1/
wait_http http://127.0.0.1:8086/ping
wait_http http://127.0.0.1:3000/api/health
inside bash -n /solaranzeige/support
inside test -x /solaranzeige/support
inside cmp /solaranzeige/support /opt/solaranzeige/defaults/solaranzeige/support
inside grep -Fxq 'Solaranzeige Version 7.0.2' /etc/motd
startup_log=$(docker logs "$name" 2>&1)
grep -q 'Docker image 1.0.0' <<<"$startup_log"
grep -Fxq 'Solaranzeige 7.0.2' <<<"$startup_log"
inside sh -ec '
    for script in usb_init multi_usb_init regler_auslesen multi_regler_auslesen; do
        php -l "/var/www/html/$script.php"
        grep -Fq "Docker Image 1.0.0" "/var/www/html/$script.php"
    done
    grep -Fq "df -l -BG --output=avail /var/www" /var/www/html/multi_regler_auslesen.php
    ! grep -Eq "vcgencmd|echo 200" /var/www/html/regler_auslesen.php /var/www/html/multi_regler_auslesen.php
'
inside curl -fsS http://127.0.0.1/pheditor.php >/dev/null
inside curl -fsS -c /tmp/pheditor-cookie --data-urlencode pheditor_password=solar http://127.0.0.1/pheditor.php >/dev/null
editor_token=$(inside curl -fsS -b /tmp/pheditor-cookie http://127.0.0.1/pheditor.php | sed -n 's/.*token = "\([a-f0-9]\{64\}\)".*/\1/p')
[[ $editor_token =~ ^[0-9a-f]{64}$ ]]
inside test -L /solaranzeige/config/cron/solaranzeige_cron
inside test -L /solaranzeige/config/pvforecast/config.ini
inside ln -s /tmp /solaranzeige/config/outside-probe
[[ $(inside curl -fsS -b /tmp/pheditor-cookie 'http://127.0.0.1/pheditor.php?path=/outside-probe/') == '[]' ]]
inside rm /solaranzeige/config/outside-probe
editor_terminal=$(inside curl -fsS -b /tmp/pheditor-cookie --data-urlencode action=terminal \
    --data-urlencode "token=$editor_token" --data-urlencode command=pwd \
    --data-urlencode dir=/solaranzeige/config http://127.0.0.1/pheditor.php)
[[ -z "$editor_terminal" ]]
for editor_path in /www/html/pheditor-smoke.ini /pvforecast/live/pheditor-smoke.ini; do
    encoded=$(printf '%s' "$editor_path" | base64 -w0)
    inside curl -fsS -b /tmp/pheditor-cookie --data-urlencode action=save \
        --data-urlencode "token=$editor_token" --data-urlencode "file=$encoded" \
        --data-urlencode data=verified http://127.0.0.1/pheditor.php | grep -q '"error":false'
done
inside grep -qx verified /var/www/html/pheditor-smoke.ini
inside grep -qx verified /pvforecast/pheditor-smoke.ini
inside curl -fsS -b /tmp/pheditor-cookie 'http://127.0.0.1/pheditor.php?path=/www/html/' | grep -q 'user.config.neu.php'
inside curl -fsS http://127.0.0.1/ | grep -q 'VGZH87355T94S'
inside curl -fsS http://127.0.0.1/ | grep -q 'docker.wattmorgen'
inside php -r 'exit(!class_exists("Mosquitto\\Client"));'
inside pvforecast-python -c 'import pvlib, pandas, scipy, pysolcast, influxdb, influxdb_client'
inside sh -ec '
    mosquitto_sub -h 127.0.0.1 -t solaranzeige/smoke -C 1 -W 5 >/tmp/mqtt &
    subscriber=$!
    sleep 1
    php -r '\''$client=new Mosquitto\Client; $client->connect("127.0.0.1",1883); $client->publish("solaranzeige/smoke","verified",1); $client->loop(1000);'\''
    wait "$subscriber"
    grep -qx verified /tmp/mqtt
'
inside sh -ec '
    curl -fsSG http://127.0.0.1:8086/query --data-urlencode "q=SHOW DATABASES" >/dev/null
    EDITOR=true /solaranzeige/setup
    php -l /var/www/html/user.config.php
    curl -fsSG http://127.0.0.1:8086/query --data-urlencode "q=SHOW DATABASES" | grep -q solaranzeige
    test -s /pvforecast/config.ini
    test -s /pvforecast/solcast_light_config.ini
'
stop_container
start_candidate -e GRAFANA=no -e INFLUXDB=no -e MOSQUITTO=no
wait_http http://127.0.0.1/
assert_ports_closed 3000 8086 1883
inside crontab -l | grep -q pvforecast-python
inside grep -qx verified /var/www/html/pheditor-smoke.ini
inside grep -qx verified /pvforecast/pheditor-smoke.ini
stop_container
start_candidate -e GRAFANA=no -e INFLUXDB=yes -e MOSQUITTO=no
wait_http http://127.0.0.1:8086/ping
assert_ports_closed 3000 1883
stop_container

# Rebuild the fixture with files and databases produced by the previous image.
for volume in "${volumes[@]}"; do docker volume rm "$volume" >/dev/null; done
docker run -d --name "$name" --network none --entrypoint bash "${mounts[@]}" "$old_image" -ec '
    mkdir -p /var/www/html /var/www/log /var/lib/grafana /pvforecast /solaranzeige
    printf "<?php\n\$Regler=0;\n// preserve-user-setting\n" >/var/www/html/user.config.php
    printf "<?php\n// preserve-custom-math\n" >/var/www/html/1.math.php
    printf "existing forecast config\n" >/pvforecast/config.ini
    cp /etc/cron.d/solaranzeige_cron /solaranzeige/solaranzeige_cron
    printf "#!/bin/bash\n# old setup marker\n" >/solaranzeige/setup
    influxd -config /etc/influxdb/influxdb.conf >/tmp/influx.log 2>&1 &
    grafana-server -homepath /usr/share/grafana -config /etc/grafana/grafana.ini cfg:default.paths.data=/var/lib/grafana >/tmp/grafana.log 2>&1 &
    wait
' >/dev/null
echo 'Previous release creates the test data'
wait_http http://127.0.0.1:8086/ping
wait_http http://127.0.0.1:3000/api/health
inside curl -fsS -XPOST 'http://127.0.0.1:8086/query' --data-urlencode 'q=CREATE DATABASE solaranzeige_migration'
inside curl -fsS -XPOST 'http://127.0.0.1:8086/write?db=solaranzeige_migration' --data-binary 'migration power=1384i'
inside curl -fsS -u admin:admin -H 'Content-Type: application/json' --data \
    '{"dashboard":{"uid":"migration-probe","title":"Migration probe","schemaVersion":39,"panels":[{"id":1,"type":"timeseries","title":"Persisted panel","gridPos":{"h":8,"w":12,"x":0,"y":0}},{"id":2,"type":"agenty-flowcharting-panel","title":"Angular panel","gridPos":{"h":8,"w":12,"x":12,"y":0}}]}}' \
    http://127.0.0.1:3000/api/dashboards/db >/dev/null
stop_container
echo 'Upgrade with existing volumes'
start_candidate
wait_http http://127.0.0.1/
wait_http http://127.0.0.1:8086/ping
wait_http http://127.0.0.1:3000/api/health
inside grep -q preserve-user-setting /var/www/html/user.config.php
inside test -L /solaranzeige/setup
inside grep -q 'old setup marker' /solaranzeige/upgrade-backups/setup-before-7.0.2
inside grep -q preserve-custom-math /var/www/html/1.math.php
inside grep -q 'existing forecast config' /pvforecast/config.ini
inside test -s /solaranzeige/upgrade-backups/grafana-before-13.db
inside curl -fsSG http://127.0.0.1:8086/query --data-urlencode 'db=solaranzeige_migration' --data-urlencode 'q=SELECT power FROM migration' | grep -q 1384
profile=$(inside curl -fsS -u admin:admin http://127.0.0.1:3000/api/dashboards/uid/migration-probe)
grep -q 'Persisted panel' <<<"$profile"
! grep -q 'agenty-flowcharting-panel' <<<"$profile"
inside grep -q 'agenty-flowcharting-panel' /solaranzeige/upgrade-backups/grafana-before-13.db
echo 'Fresh install, disabled services and existing-volume migration verified'
