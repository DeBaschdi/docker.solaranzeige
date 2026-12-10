#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2020]  [Ulrich Kunz]
//
//  Dieses Programm ist freie Software. Sie können es unter den Bedingungen
//  der GNU General Public License, wie von der Free Software Foundation
//  veröffentlicht, weitergeben und/oder modifizieren, entweder gemäß
//  Version 3 der Lizenz oder (nach Ihrer Option) jeder späteren Version.
//
//  Die Veröffentlichung dieses Programms erfolgt in der Hoffnung, daß es
//  Ihnen von Nutzen sein wird, aber OHNE IRGENDEINE GARANTIE, sogar ohne
//  die implizite Garantie der MARKTREIFE oder der VERWENDBARKEIT FÜR EINEN
//  BESTIMMTEN ZWECK. Details finden Sie in der GNU General Public License.
//
//  Ein original Exemplar der GNU General Public License finden Sie hier:
//  http://www.gnu.org/licenses/
//
//  Dies ist ein Programmteil des Programms "Solaranzeige"
//
//  Es dient dem Auslesen der Effekta AX-M Geräte bis zu 9 parallel über eine
//  Hidraw Schnittstelle [ RS485 Schnittstelle mit USB Adapter
//  Protokoll Version P30
//
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 *****************************************************************************/
$path_parts = pathinfo($argv[0]);
$Pfad = $path_parts['dirname'];
if (!is_file($Pfad . "/1.user.config.php")) {
  // Handelt es sich um ein Multi Regler System?
  require $Pfad . "/user.config.php";
}
require_once $Pfad . "/phpinc/funktionen.inc.php";
if (!isset($funktionen)) {
  $funktionen = new funktionen();
}
// Im Fall, dass man die Device manuell eingeben muss
if (isset($USBDevice) and !empty($USBDevice)) {
  $USBRegler = $USBDevice;
}
$Tracelevel = 7; //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Start = time(); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 111] -----  Start  ax_parallel.php  -- " . $Dateidatum . "] ---", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");
if (!is_file($Pfad . "/1.user.config.php")) {
  if ((int) substr(trim($FreierSpeicher), 0, -1) < 6) {
    // Minimum von 6 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben(substr(trim($FreierSpeicher), 0, -1) . " GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2);
    $funktionen->log_schreiben("Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2);
  }
}

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 6);

$USB = $funktionen->openUSB($USBRegler);
if (!is_resource($USB)) {
  $funktionen->log_schreiben("USB Port kann nicht geöffnet werden. [1]", "XX ", 7);
  $funktionen->log_schreiben("Exit.... ", "XX ", 7);
  goto Ausgang;
}
$funktionen->log_schreiben("USB Port: " . $USBRegler, "   ", 7);

/************************************************************************************
//  Sollen Befehle an den Wechselrichter gesendet werden?
//  Start "Befehl senden"
 ************************************************************************************/

/*****************************************************************************
//  Ende "Befehl senden"
 *****************************************************************************/
stream_set_blocking($USB, false);

do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  for ($i = 0; $i < 9; $i++) {

    $Wert = false;
    $Antwort = "";
    $rc = fgets($USB, 4096); // Alte Daten löschen
    $CRC = $funktionen->hex2str(substr("00".dechex($funktionen->CRC16Normal("QPGS" . $i)),-4));
    fputs($USB, "QPGS" . $i);
    usleep(20000);
    fputs($USB, $CRC . "\r");
    usleep(20000); //  [normal 10000] Es dauert etwas, bis die ersten Daten kommen ...
    for ($k = 1; $k < 200; $k++) {
      $rc = fgets($USB, 4096); // 4096
      usleep(100000); // Die Effekta Geraete sind so langsam...
      $Antwort .= trim($rc, "\0");
      if (substr($Antwort, -1) == "\0") {
        $Antwort = trim($Antwort, "\0");
      }
      if (substr($Antwort, 0, 4) == "(NAK") {
        $funktionen->log_schreiben("Gerät [ " . $i . " ] meldet NAK und lässt sich nicht auslesen.('No AcKnowledgment' = keine Zustimmung) [" . substr($Antwort, 0, -3) . "]", "    ", 6);
        $Wert = false;
        break;
      }
      if (substr($Antwort, -1) == "\r" and substr($Antwort, 0, 1) == "(") {
        $Wert = true;
        $rc = "";
        break;
      }
    }
    if ($Wert === false) {
      $funktionen->log_schreiben("Datenübertragung vom Wechselrichter war erfolglos! Continue..", "    ", 6);
      $rc = "";
      if ($i < 9) {
        continue;
      } else {
        break;
      }
    }

    $Teile = explode(" ", substr(trim($Antwort), 1, -2));

    if (strlen($Teile[1]) == 14 and $Teile[1] != "00000000000000") {

      $funktionen->log_schreiben("Gerät [ " . $i . " ] mit S/N " . $Teile[1] . " wird ausgelesen.", "    ", 5);

      $aktuelleDaten[$Teile[1]]["Parallel_Mode"] = $Teile[0] + 0;
      $aktuelleDaten[$Teile[1]]["Modus.Text"] = $Teile[2];
      $aktuelleDaten[$Teile[1]]["Fehler"] = $Teile[3] + 0;
      $aktuelleDaten[$Teile[1]]["Netzspannung"] = $Teile[4] + 0;
      $aktuelleDaten[$Teile[1]]["Netzfrequenz"] = $Teile[5] + 0;
      $aktuelleDaten[$Teile[1]]["AC_Ausgangsspannung"] = $Teile[6] + 0;
      $aktuelleDaten[$Teile[1]]["AC_Ausgangsfrequenz"] = $Teile[7] + 0;
      $aktuelleDaten[$Teile[1]]["AC_Ausgangsscheinleistung"] = $Teile[8] + 0;
      $aktuelleDaten[$Teile[1]]["AC_Ausgangsleistung"] = $Teile[9] + 0;
      $aktuelleDaten[$Teile[1]]["AC_Ausgangslast"] = $Teile[10] + 0;
      $aktuelleDaten[$Teile[1]]["Batteriespannung"] = $Teile[11] + 0;
      $aktuelleDaten[$Teile[1]]["Batteriestrom"] = $Teile[12] + 0;
      $aktuelleDaten[$Teile[1]]["SOC"] = $Teile[13] + 0;
      $aktuelleDaten[$Teile[1]]["Solarspannung"] = $Teile[14] + 0;
      $aktuelleDaten[$Teile[1]]["LadestromGesamt"] = $Teile[15];
      $aktuelleDaten[$Teile[1]]["ScheinleistungGesamt"] = $Teile[16];
      $aktuelleDaten[$Teile[1]]["AC_Gesamtleistung"] = $Teile[17] + 0;
      $aktuelleDaten[$Teile[1]]["Geraetestatus"] = $Teile[18];
      $aktuelleDaten[$Teile[1]]["Status.Text"] = $Teile[19] + 0;
      $aktuelleDaten[$Teile[1]]["Mode_Phasen"] = $Teile[20] + 0;
      $aktuelleDaten[$Teile[1]]["Vorrang"] = $Teile[21] + 0;
      $aktuelleDaten[$Teile[1]]["Max_AmpereSet"] = $Teile[22] + 0;
      $aktuelleDaten[$Teile[1]]["Max_Ampere"] = $Teile[23] + 0;
      $aktuelleDaten[$Teile[1]]["AC_LadestromSet"] = $Teile[24];
      $aktuelleDaten[$Teile[1]]["Solarstrom"] = $Teile[25] + 0;
      $aktuelleDaten[$Teile[1]]["Batterieentladestrom"] = $Teile[26] + 0;
      $aktuelleDaten[$Teile[1]]["PV_Leistung"] = ($aktuelleDaten[$Teile[1]]["Solarspannung"] * $aktuelleDaten[$Teile[1]]["Solarstrom"]);

      switch ($aktuelleDaten[$Teile[1]]["Modus.Text"]) {
        case "P":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 1;
          break;
        case "S":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 2;
          break;
        case "B":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 3;
          break;
        case "L":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 4;
          break;
        case "F":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 5;
          break;
        case "H":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 6;
          break;
        case "Y":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 7;
          break;
        case "T":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 8;
          break;
        case "D":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 9;
          break;
        case "G":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 10;
          break;
        case "C":
          $aktuelleDaten[$Teile[1]]["IntModus"] = 11;
          break;
        default:
          $aktuelleDaten[$Teile[1]]["IntModus"] = 0;
          break;
      }

      /**************************************************************************
      //  Falls ein ErrorCode vorliegt, wird er hier in einen lesbaren
      //  Text umgewandelt, sodass er als Fehlermeldung gesendet werden kann.
      //  Die Funktion ist noch nicht überall implementiert.
       **************************************************************************/
      $FehlermeldungText = "";
      if ($aktuelleDaten[$Teile[1]]["Modus.Text"] == "F") {
        $FehlermeldungText = "Der Wechselrichter meldet einen Fehler. Bitte prüfen.";
        $funktionen->log_schreiben($FehlermeldungText, "** ", 1);
        $funktionen->log_schreiben($aktuelleDaten[$Teile[1]]["Fehler"], "** ", 1);
        if (isset($aktuelleDaten[$Teile[1]]["Fehlermeldung"])) {
          $FehlermeldungText = $aktuelleDaten[$Teile[1]]["Fehlermeldung"];
        }
      }
      if (isset($aktuelleDaten[$Teile[1]]["Fehlermeldung"])) {
        $funktionen->log_schreiben("Fehlermeldung: " . $aktuelleDaten[$Teile[1]]["Fehlermeldung"], "   ", 1);
      }

    } else {
      $funktionen->log_schreiben("[ " . $i . " ] : Gerät meldet sich nicht richtig.", "   ", 8);
      $funktionen->log_schreiben(substr(trim($Antwort), 1, -2), "   ", 8);
    }

  }

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/
  stream_set_blocking($USB, true);

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "Effekta";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/ax_parallel_math.php")) {
    include 'ax_parallel_math.php'; // Falls etwas neu berechnet werden muss.
  }

  if (date("Y.W") <= "2025.32") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
   **************************************************************************/
  if ($MQTT) {
    $funktionen->log_schreiben("MQTT Daten zum [ $MQTTBroker ] senden.", "   ", 1);
    require $Pfad . "/mqtt_senden.php";
  }

  /****************************************************************************
  //  Zeit und Datum
   ****************************************************************************/
  //  Der Regler hat keine interne Uhr! Deshalb werden die Daten vom Raspberry benutzt.
  $aktuelleDaten["Statistik"]["Timestamp"] = time();
  $aktuelleDaten["Statistik"]["Monat"] = date("n");
  $aktuelleDaten["Statistik"]["Woche"] = date("W");
  $aktuelleDaten["Statistik"]["Wochentag.Text"] = strftime("%A", time());
  $aktuelleDaten["Statistik"]["Datum.Text"] = date("d.m.Y");
  $aktuelleDaten["Statistik"]["Uhrzeit.Text"] = date("H:i:s");
  $aktuelleDaten["Info"]["Datum.Text"] = date("d.m.Y");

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
  $aktuelleDaten["Demodaten"] = false;

  /*********************************************************************
  //  Daten werden in die Influx Datenbank gespeichert.
  //  Lokal und Remote bei Bedarf.
   *********************************************************************/
  if ($InfluxDB_remote) {
    // Test ob die Remote Verbindung zur Verfügung steht.
    if ($RemoteDaten) {
      $rc = $funktionen->influx_remote_test();
      if ($rc) {
        $rc = $funktionen->influx_remote($aktuelleDaten);
        if ($rc) {
          $RemoteDaten = false;
        }
      } else {
        $RemoteDaten = false;
      }
    }
    if ($InfluxDB_local) {
      $rc = $funktionen->influx_local($aktuelleDaten);
    }
  } else {
    $rc = $funktionen->influx_local($aktuelleDaten);
  }
  if (is_file($Pfad . "/1.user.config.php")) {
    // Ausgang Multi-Regler-Version
    $Zeitspanne = (9 - (time() - $Start));
    $funktionen->log_schreiben("Multi-Regler-Ausgang. " . $Zeitspanne, "   ", 2);
    if ($Zeitspanne > 0) {
      sleep($Zeitspanne);
    }
    break;
  } else {
    $funktionen->log_schreiben("Schleife: " . ($i) . " Zeitspanne: " . (floor((56 - (time() - $Start)) / ($Wiederholungen - $i + 1))), "   ", 9);
    sleep(floor((56 - (time() - $Start)) / ($Wiederholungen - $i + 1)));
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 8);
    break;
  }
  $i++;
} while (($Start + 54) > time());
if (isset($aktuelleDaten["Regler"])) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
   *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $funktionen->log_schreiben("Daten werden zur HomeMatic übertragen...", "   ", 8);
    require $Pfad . "/homematic.php";
  }
  $funktionen->log_schreiben("OK. Datenübertragung erfolgreich.", "   ", 7);
} else {
  $funktionen->log_schreiben("Keine gültigen Daten empfangen.", "!! ", 6);
}

/**********/
Ausgang:

/*********************************************************************
//  Sollen Nachrichten an einen Messenger gesendet werden?
//  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
//  Gerät aktiviert sein.
 *********************************************************************/
if (isset($Messenger) and $Messenger == true) {
  $funktionen->log_schreiben("Nachrichten versenden...", "   ", 8);
  require $Pfad . "/meldungen_senden.php";
}

if (is_resource($USB)) {
  fclose($USB);
}

$funktionen->log_schreiben("----------------------   Stop   ax_parallel.php   --------------------- ", "|--", 6);
return;
?>
