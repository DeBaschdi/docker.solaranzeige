#!/usr/bin/php
<?php
/*
 * Copyright (C) 2026 Bastian Kleinschmidt
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * This file is part of Solaranzeige Docker.
 *
 * Solaranzeige Docker is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, version 3 of the License.
 *
 * Solaranzeige Docker is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with Solaranzeige Docker. If not, see <https://www.gnu.org/licenses/>.
 */

$existing = '/var/www/html/pheditor.php';
$bundled = '/opt/solaranzeige/defaults/www/html/pheditor.php';
if (!is_file($existing)) {
    exit(0);
}
$current = file_get_contents($existing);
$replacement = file_get_contents($bundled);
if (!str_contains($current, "define('VERSION', '2.0.0');")) {
    exit(0);
}

foreach (['PASSWORD', 'ACCESS_IP'] as $setting) {
    $pattern = "~^define\('" . $setting . "', '[^'\r\n]*'\);~m";
    if (preg_match($pattern, $current, $match)) {
        $replacement = preg_replace_callback($pattern, static fn() => $match[0], $replacement, 1);
    }
}

$previous = '/solaranzeige/upgrade-backups';
if (!is_dir($previous) && !mkdir($previous, 0750, true)) {
    exit(1);
}
$backup = $previous . '/pheditor-before-2.1.3.php';
if (!file_exists($backup)) {
    if (!copy($existing, $backup)) {
        exit(1);
    }
    chmod($backup, 0600);
}
$staged = tempnam(dirname($existing), '.pheditor-');
if ($staged === false || file_put_contents($staged, $replacement) === false) {
    exit(1);
}
chmod($staged, 0664);
chown($staged, (int) (getenv('USER_ID') ?: 99));
chgrp($staged, (int) (getenv('GROUP_ID') ?: 100));
if (!rename($staged, $existing)) {
    unlink($staged);
    exit(1);
}
