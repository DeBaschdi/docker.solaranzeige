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

$log = '/var/www/log/solaranzeige.log';
$lines = [];
exec('tail -n 20 ' . escapeshellarg($log), $lines);
$recent = implode("\n", $lines);
if (isset($_GET['log'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo $recent;
    exit;
}
$imageVersion = trim((string) file_get_contents('/opt/solaranzeige/image-version'));
$installed = '/solaranzeige/.active-solaranzeige-version';
$version = trim((string) file_get_contents(is_readable($installed) ? $installed : '/opt/solaranzeige/version'));
$host = $_SERVER['SERVER_NAME'] ?? 'localhost';
if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
    $host = '[' . $host . ']';
}
$grafanaUrl = 'http://' . $host . ':3000/';
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Solaranzeige · Schnellzugriff</title>
  <style>
    :root { color-scheme: dark; font-family: system-ui, sans-serif; background: #10191d; color: #ebf3f1; }
    body { margin: 0; }
    main { width: min(940px, calc(100% - 32px)); margin: 0 auto; padding: 48px 0 28px; }
    header, nav, footer { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
    header { justify-content: space-between; gap: 20px; margin-bottom: 24px; }
    h1 { margin: 0; font-size: clamp(2rem, 6vw, 3.2rem); letter-spacing: -.045em; }
    h2 { margin: 0 0 12px; font-size: 1.1rem; }
    a { color: #a4e7cd; text-underline-offset: .2em; }
    nav a { border: 1px solid #3b5f56; background: #192d29; color: #d3f8e9; padding: .65rem .85rem; border-radius: 6px; text-decoration: none; }
    a:hover, a:focus-visible { color: #fff; outline-offset: 4px; }
    .version, footer { color: #a9bfba; }
    section { border: 1px solid #324849; border-radius: 8px; padding: 16px; margin: 20px 0; }
    pre { min-height: 7rem; max-height: 46vh; overflow: auto; margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; color: #c1d5d5; font: .83rem/1.6 ui-monospace, monospace; }
    footer { justify-content: space-between; font-size: .9rem; }
    footer p { margin: 0; }
    @media (max-width: 600px) { main { padding-top: 24px; } }
  </style>
</head>
<body>
  <main>
    <header>
      <h1>Solaranzeige</h1>
      <span class="version">Docker <?= htmlspecialchars($imageVersion, ENT_QUOTES, 'UTF-8') ?> · Solaranzeige <?= htmlspecialchars($version, ENT_QUOTES, 'UTF-8') ?></span>
    </header>
    <nav aria-label="Schnellzugriff">
      <a href="<?= htmlspecialchars($grafanaUrl, ENT_QUOTES, 'UTF-8') ?>">Grafana</a>
      <a href="automation.web.php">Steuerung</a>
      <a href="pheditor.php">Datei-Editor</a>
    </nav>
    <section aria-labelledby="log-title">
      <h2 id="log-title">Live-Protokoll</h2>
      <pre id="log"><?= htmlspecialchars($recent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
    </section>
    <footer>
      <p><a href="https://github.com/DeBaschdi/docker.wattmorgen">Wattmorgen</a> · PV-Prognosen je String mit selbstlernendem Schattenprofil</p>
      <a href="https://www.paypal.com/donate/?hosted_button_id=VGZH87355T94S">Über PayPal spenden</a>
    </footer>
  </main>
  <script>
    setInterval(async () => {
      if (document.hidden) return;
      try {
        const response = await fetch('?log=1', {cache: 'no-store'});
        if (response.ok) document.querySelector('#log').textContent = await response.text();
      } catch {
        // Keep the last readable log excerpt until the next refresh.
      }
    }, 5000);
  </script>
</body>
</html>
