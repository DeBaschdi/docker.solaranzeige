#!/usr/bin/php
<?php

/*************************************************************
//                                       (c) Ulrich Kunz 2018
//  Wetterdaten sammeln für die Solaranzeige
//  Die Konfiguration steht in der user.config.php
//  Bei einer Multi-Regler-Version steht sie in
//  1.user.config.php
//  Die Wetterdaten werden nur einmal pro Minute geholt und
//  nur in eine Datenbank geschrieben!
//  Entweder user.config.php oder 1.user.config.php
//
 *************************************************************/
$PV_Nennleistung = 5.0; // 5 kWp als default.
setlocale(LC_TIME, NULL); // Damit der Wochentag in Deutsch geschrieben wird.
$path_parts = pathinfo($argv[0]);
$Pfad = $path_parts['dirname'];
if (is_file($Pfad . "/1.user.config.php")) {
  // Handelt es sich um ein Multi Regler System?
  require $Pfad . "/1.user.config.php";
} else {
  require $Pfad . "/user.config.php";
}
require_once $Pfad . "/phpinc/funktionen.inc.php";
if (!isset($funktionen)) {
  $funktionen = new funktionen();
}
date_default_timezone_set('Europe/Berlin'); // Damit nicht UTC genommen wird
$Tracelevel = 7; //  1 bis 10  10 = Debug
$Ergebnis = array();
$aktuelleDaten = array();
$funktionen = new funktionen();
$funktionen->log_schreiben("---------------- Start wetterdaten.php --------------------", "|--", 6);

/*********************************************************************
//  WETTERDATEN     WETTERDATEN     WETTERDATEN     WETTERDATEN
 *********************************************************************/
if (date("i") == "50" and (date("H") == 5 or date("H") == 8 or date("H") == 12 or date("H") == 14 or date("H") == 16)) {
  if ($Wetterdaten === true and strlen($APPID) == 32 and $StandortID > 0) {
    $funktionen->log_schreiben("Wetterdaten werden abgeholt.", "WET", 5);

    /*************************************************************
    //  aktuelles Wetter
     *************************************************************/
    $URL = "http://api.openweathermap.org/data/2.5/weather?id=" . $StandortID . "&APPID=" . $APPID . "&lang=de&units=metric";
    $ch = curl_init($URL);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 9);
    curl_setopt($ch, CURLOPT_TIMEOUT, 100);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    for ($i = 1; $i < 4; $i++) {
      $result = curl_exec($ch);
      $rc_info = curl_getinfo($ch);
      if ($rc_info["http_code"] == 200) {
        break;
      }
      $funktionen->log_schreiben("Verbindung zum Wetterserver 'openweathermap.org' zur Zeit gestört. 6 Sekunden warten. i: " . $i, "WET", 6);
      $funktionen->log_schreiben(var_export($rc_info, 1), "WET", 6);
      sleep(6);
    }
    if ($i >= 4) {
      $funktionen->log_schreiben("---------------- Exit 1 wetterdaten.php -------------------", "|--", 6);
      exit;
    }
    $Ergebnis = json_decode($result, true);
    $aktuellesWetter["Datum"] = date("d.m.Y H:i", $Ergebnis["dt"]);
    $aktuellesWetter["Wolkendichte"] = $Ergebnis["clouds"]["all"];
    $aktuellesWetter["Temperatur"] = $Ergebnis["main"]["temp"];
    $aktuellesWetter["Luftdruck"] = $Ergebnis["main"]["pressure"];
    $aktuellesWetter["Luftfeuchte"] = $Ergebnis["main"]["humidity"];
    $aktuellesWetter["Himmel"] = $Ergebnis["weather"]["0"]["description"];
    $aktuellesWetter["Wind"] = substr($Ergebnis["wind"]["speed"], 0, 6);
    if (isset($Ergebnis["wind"]["deg"])) {
      $aktuellesWetter["Windrichtung"] = $Ergebnis["wind"]["deg"];
    } else {
      $aktuellesWetter["Windrichtung"] = 0;
    }

    $aktuellesWetter["Sonnenaufgang"] = date("H:i", $Ergebnis["sys"]["sunrise"]);
    $aktuellesWetter["Sonnenuntergang"] = date("H:i", $Ergebnis["sys"]["sunset"]);
    $aktuellesWetter["Ort"] = $Ergebnis["name"];
    if (isset($Ergebnis["rain"]["3h"])) {
      $aktuellesWetter["Regenmenge"] = round(substr($Ergebnis["rain"]["3h"], 0, 5), 2);
    } elseif (isset($Ergebnis["rain"]["1h"])) {
      $aktuellesWetter["Regenmenge"] = $Ergebnis["rain"]["1h"];
    } else {
      $aktuellesWetter["Regenmenge"] = 0;
    }

    if (isset($Ergebnis["snow"]["3h"])) {
      $aktuellesWetter["Schnee"] = $Ergebnis["snow"]["3h"];
    } elseif (isset($Ergebnis["snow"]["1h"])) {
      $aktuellesWetter["Schnee"] = $Ergebnis["snow"]["1h"];
    } else {
      $aktuellesWetter["Schnee"] = 0;
    }

    $funktionen->log_schreiben("Ort: " . $Ergebnis["name"] . ",  " . $Ergebnis["coord"]["lat"] . " N,  " . $Ergebnis["coord"]["lon"] . " O,  ID: " . $Ergebnis["id"], "WET", 7);
    $funktionen->log_schreiben("Aktuelles Wetter\n" . var_export($aktuellesWetter, 1), "WET", 9);
    $funktionen->log_schreiben("Bericht: " . $Ergebnis["dt"], "WET", 9);
    $funktionen->log_schreiben("Sonnenaufgang: " . $Ergebnis["sys"]["sunrise"], "WET", 9);
    $funktionen->log_schreiben("Sonnenuntergang: " . $Ergebnis["sys"]["sunset"], "WET", 9);
    $funktionen->log_schreiben("\nAktuelles Wetter\n" . var_export($Ergebnis, 1), "WET", 10);

    /****************************************************************************
    //  InfluxDB  Zugangsdaten ...stehen in der user.config.php
    //  falls nicht, sind das hier die default Werte.
     ****************************************************************************/
    $aktuelleDaten["InfluxAdresse"] = $InfluxAdresse;
    $aktuelleDaten["InfluxPort"] = $InfluxPort;
    $aktuelleDaten["InfluxUser"] = $InfluxUser;
    $aktuelleDaten["InfluxPassword"] = $InfluxPassword;
    $aktuelleDaten["InfluxDBName"] = $InfluxDBName;
    $aktuelleDaten["InfluxDaylight"] = $InfluxDaylight;
    $aktuelleDaten["InfluxDBLokal"] = $InfluxDBLokal;
    $aktuelleDaten["InfluxSSL"] = $InfluxSSL;
    $aktuelleDaten["Query"] = "aktuellesWetter ";
    $aktuelleDaten["Query"] .= "Datum=\"" . $aktuellesWetter['Datum'] . "\",Sonnenaufgang=\"" . $aktuellesWetter['Sonnenaufgang'] . "\"";
    $aktuelleDaten["Query"] .= ",Sonnenuntergang=\"" . $aktuellesWetter['Sonnenuntergang'] . "\",Himmel=\"" . $aktuellesWetter['Himmel'] . "\"";
    $aktuelleDaten["Query"] .= ",Wolkendichte=" . $aktuellesWetter['Wolkendichte'] . ",Temperatur=" . $aktuellesWetter['Temperatur'];
    $aktuelleDaten["Query"] .= ",Luftdruck=" . $aktuellesWetter['Luftdruck'] . ",Luftfeuchte=" . $aktuellesWetter['Luftfeuchte'];
    $aktuelleDaten["Query"] .= ",Wind=" . $aktuellesWetter['Wind'] . ",Windrichtung=" . $aktuellesWetter['Windrichtung'];
    $aktuelleDaten["Query"] .= ",Regenmenge=" . $aktuellesWetter['Regenmenge'] . ",Schnee=" . $aktuellesWetter['Schnee'];

    /*********************************************************************
    //  Daten werden in die Influx Datenbank gespeichert.
    //  Lokal und Remote bei Bedarf.
     *********************************************************************/
    if ($InfluxDB_remote) {
      $rc = wetterdaten_speichern($aktuelleDaten);
      $funktionen->log_schreiben("Remote: " . $rc, "WET", 7);
      if ($InfluxDB_local) {
        $aktuelleDaten["InfluxAdresse"] = "localhost";
        $aktuelleDaten["InfluxPort"] = "8086";
        $aktuelleDaten["InfluxDBName"] = $InfluxDBLokal;
        $aktuelleDaten["InfluxSSL"] = false;
        $rc = wetterdaten_speichern($aktuelleDaten);
        $funktionen->log_schreiben("Lokal: " . $rc, "WET", 7);
      }
    } else {
      $aktuelleDaten["InfluxAdresse"] = "localhost";
      $aktuelleDaten["InfluxPort"] = "8086";
      $aktuelleDaten["InfluxDBName"] = $InfluxDBLokal;
      $aktuelleDaten["InfluxSSL"] = false;
      $rc = wetterdaten_speichern($aktuelleDaten);
      $funktionen->log_schreiben("Lokal: " . $rc, "WET", 7);
    }
    $aktuelleDaten = array();
  } else {
    $funktionen->log_schreiben("Wetterdaten ausgeschaltet.", "WET", 6);
  }
}
/*********************************************************************
//  WETTERPROGNOSE  WETTERPROGNOSE  WETTERPROGNOSE  WETTERPROGNOSE
//  Nötige Daten:
//  Länge und Breite
//
//  Max Sonne = 4000 - 6500 Watt  => unter 2000 = keine Sonne
 *********************************************************************/

if (date("i") == "20" and (date("H") % 3 == 0)) {
  if ($Prognosedaten === true) {
    $Einzelwerte = array();
    $funktionen->log_schreiben("Prognosedaten 1 werden abgeholt", "WET", 6);
    $URL = "https://api.forecast.solar/estimate/watthours/day/" . $Breitengrad . "/" . $Laengengrad . "/" . $Winkel . "/" . $Suedausrichtung . "/" . $PV_Nennleistung;
    $ch = curl_init($URL);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_TIMEOUT, 100);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    for ($i = 1; $i < 3; $i++) {

      $result = curl_exec($ch);
      $rc_info = curl_getinfo($ch);
      if ($rc_info["http_code"] == 200) {
        break;
      }
      $funktionen->log_schreiben("Verbindung zum Wetterserver 'forecast.solar' zur Zeit gestört. x Sekunden warten. i: " . $i, "WET", 6);
      sleep(rand(2, 10)); // 2-10s
    }
    if ($i >= 3) {
      $funktionen->log_schreiben(print_r($result, 1), "WET", 6);
      $funktionen->log_schreiben("Konnte Wetterprognoseserver nicht erreichen. " . print_r($rc_info, 1), "WET", 6);
    }
    $Einzelwerte = json_decode($result, true);
    $funktionen->log_schreiben("Solarprognose: " . print_r($Einzelwerte, 1), "WET", 9);
    if ($Einzelwerte["message"]["code"] != 0) {
      $funktionen->log_schreiben("Fehler! Solarprognose: " . print_r($Einzelwerte, 1), "WET", 6);
      $funktionen->log_schreiben("URL: " . $URL, "WET", 6);
      $funktionen->log_schreiben(print_r($rc_info, 1), "WET", 6);
    } else {
      $funktionen->log_schreiben("Verbindung zum Wetterserver 'forecast.solar' erfolgreich.", "WET", 9);
    }
    $WattstundenHeute = current($Einzelwerte["result"]);
    $WattstundenMorgen = next($Einzelwerte["result"]);
  }
  if ($Prognosedaten === true) {
    $Einzelwerte = array();
    $funktionen->log_schreiben("Prognosedaten 2 werden abgeholt", "WET", 6);
    $URL = "https://api.forecast.solar/estimate/watthours/period/" . $Breitengrad . "/" . $Laengengrad . "/" . $Winkel . "/" . $Suedausrichtung . "/" . $PV_Nennleistung;
    $ch = curl_init($URL);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_TIMEOUT, 100);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    for ($i = 1; $i < 3; $i++) {

      $result = curl_exec($ch);
      $rc_info = curl_getinfo($ch);
      if ($rc_info["http_code"] == 200) {
        break;
      }
      $funktionen->log_schreiben("Verbindung zum Wetterserver 'forecast.solar' zur Zeit gestört. x Sekunden warten. i: " . $i, "WET", 6);
      sleep(rand(2, 10)); // 2-10s
    }
    if ($i >= 3) {
      $funktionen->log_schreiben(print_r($result, 1), "WET", 6);
      $funktionen->log_schreiben("Konnte Wetterprognoseserver nicht erreichen. " . print_r($rc_info, 1), "WET", 6);
    }
    $Einzelwerte = json_decode($result, true);
    $funktionen->log_schreiben("URL: " . $URL, "WET", 6);
    $funktionen->log_schreiben("Solarprognose: " . print_r($Einzelwerte, 1), "WET", 9);
    if ($Einzelwerte["message"]["code"] != 0) {
      $funktionen->log_schreiben("Fehler! Solarprognose: " . print_r($Einzelwerte, 1), "WET", 6);
      $funktionen->log_schreiben("URL: " . $URL, "WET", 6);
      $funktionen->log_schreiben(print_r($rc_info, 1), "WET", 6);
    } else {
      $funktionen->log_schreiben("Verbindung zum Wetterserver 'forecast.solar' erfolgreich.", "WET", 6);
    }

    $Keys = array_keys($Einzelwerte["result"]);
    $sql = "";
    for ($e = 0; $e < count($Einzelwerte["result"]); $e++) {
      // Sommer und Winterzeit wird schon vom Prognose Server umgeschaltet!
      if (date('dmY', strtotime($Keys[$e])) == date('dmY')) {
        $WStd = $WattstundenHeute;
      } else {
        $WStd = $WattstundenMorgen;
      }

      if (date("I") == 1) {
        $aktuelleDaten["Timestamp"] = strtotime($Keys[$e]);
        $funktionen->log_schreiben("Sommerzeit!", "WET", 9);
      } else {
        $funktionen->log_schreiben("Winterzeit!", "WET", 9);
        //
        $aktuelleDaten["Timestamp"] = (strtotime($Keys[$e]) + 3600); // Neu 4.3.2023
        //  $aktuelleDaten["Timestamp"] = (strval( intval( $Keys[$i] )));
      }
      $aktuelleDaten["Prognose_Watt"] = $Einzelwerte["result"][$Keys[$e]];
      $aktuelleDaten["Prognose_kWh"] = $WStd;
      $aktuelleDaten["Query"] = "Wetterprognose Datum=\"" . date("d.m.Y", $aktuelleDaten["Timestamp"]) . "\",Prognose_W=" . $aktuelleDaten['Prognose_Watt'] . ",Prognose_Wh=" . $aktuelleDaten['Prognose_kWh'] . " " . $aktuelleDaten["Timestamp"];
      $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "WET", 9);

      /*********************************************************************
      //  Daten werden in die Influx Datenbank gespeichert.
      //  Lokal und Remote bei Bedarf.
       *********************************************************************/

      /****************************************************************************
      //  InfluxDB  Zugangsdaten ...stehen in der user.config.php
      //  falls nicht, sind das hier die default Werte.
       ****************************************************************************/
      $aktuelleDaten["InfluxAdresse"] = $InfluxAdresse;
      $aktuelleDaten["InfluxPort"] = $InfluxPort;
      $aktuelleDaten["InfluxUser"] = $InfluxUser;
      $aktuelleDaten["InfluxPassword"] = $InfluxPassword;
      $aktuelleDaten["InfluxDBName"] = $InfluxDBName;
      $aktuelleDaten["InfluxDaylight"] = $InfluxDaylight;
      $aktuelleDaten["InfluxDBLokal"] = $InfluxDBLokal;
      $aktuelleDaten["InfluxSSL"] = $InfluxSSL;
      if ($InfluxDB_remote) {
        $rc = wetterdaten_speichern($aktuelleDaten);
        $funktionen->log_schreiben("Remote: " . $rc, "WET", 8);
        if ($InfluxDB_local) {
          $aktuelleDaten["InfluxAdresse"] = "localhost";
          $aktuelleDaten["InfluxPort"] = "8086";
          $aktuelleDaten["InfluxDBName"] = $InfluxDBLokal;
          $aktuelleDaten["InfluxSSL"] = false;
          $rc = wetterdaten_speichern($aktuelleDaten);
          $funktionen->log_schreiben("Lokal: " . $rc, "WET", 8);
        }
      } elseif ($InfluxDB_local) {
        $aktuelleDaten["InfluxAdresse"] = "localhost";
        $aktuelleDaten["InfluxPort"] = "8086";
        $aktuelleDaten["InfluxDBName"] = $InfluxDBLokal;
        $aktuelleDaten["InfluxSSL"] = false;
        $rc = wetterdaten_speichern($aktuelleDaten);
        $funktionen->log_schreiben("Lokal: " . $rc, "WET", 8);
      }
    }
  }
}

$funktionen->log_schreiben("---------------- Stop  wetterdaten.php ---------------------", "|--", 6);
exit;
function wetterdaten_speichern($daten) {
  if (isset($daten["InfluxSSL"]) and $daten["InfluxSSL"] == true) {
    $ch = curl_init('https://' . $daten["InfluxAdresse"] . '/write?db=' . $daten["InfluxDBName"] . '&precision=s');
  } else {
    $ch = curl_init('http://' . $daten["InfluxAdresse"] . '/write?db=' . $daten["InfluxDBName"] . '&precision=s');
  }
  $i = 1;
  do {
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_TIMEOUT, 15); //timeout in second s
    curl_setopt($ch, CURLOPT_PORT, $daten["InfluxPort"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $daten["Query"]);
    if (!empty($daten["InfluxUser"]) and !empty($daten["InfluxPassword"])) {
      curl_setopt($ch, CURLOPT_USERPWD, $daten["InfluxUser"] . ":" . $daten["InfluxPassword"]);
    }
    if (isset($daten["InfluxSSL"]) and $daten["InfluxSSL"] == true) {
      curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
      curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $result = curl_exec($ch);
    $rc_info = curl_getinfo($ch);
    $Ausgabe = json_decode($result, true);
    if (curl_errno($ch)) {
      $Meldung = "Curl Fehler! Daten nicht zur InfluxDB gesendet! Curl ErrNo. " . curl_errno($ch);
    } elseif ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
      $Meldung = "OK. Daten zur InfluxDB  gesendet.";
      break;
    } elseif (empty($Ausgabe["error"])) {
      $i++;
      continue;
    } else {
      $Meldung = "Daten nicht zur InfluxDB gesendet! info: " . print_r($rc_info, 1);
    }
    $i++;
    sleep(2);
  } while ($i < 3);
  curl_close($ch);
  unset($ch);
  return $Meldung;
}

?>