#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2023]  [Ulrich Kunz]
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
//  Es dient dem Auslesen der LG ESS Wechselrichter mit MODBUS TCP
//  Schnittstelle.
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 ***************************************************************************/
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
$Timebase = 100000;
$funktionen->log_schreiben("----------------------   Start  lg_ess_wr.php   --------------------- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");
if (!is_file($Pfad . "/1.user.config.php")) {
  if ((int) substr(trim($FreierSpeicher), 0, -1) < 4) {
    // Minimum von 4 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben(substr(trim($FreierSpeicher), 0, -1) . " GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2);
    $funktionen->log_schreiben("Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2);
  }
}
//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 7);

if (empty($WR_Adresse)) {
  $WR_ID = "01";
} elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
} elseif (strlen($WR_Adresse) == 2) {
  $WR_ID = str_pad(dechex(substr($WR_Adresse, -2)), 2, "0", STR_PAD_LEFT);
} else {
  $WR_ID = dechex($WR_Adresse);
}
$funktionen->log_schreiben("IP: " . $WR_IP . " Port: " . $WR_Port . " WR_ID: " . $WR_ID, "+  ", 7);

$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5);
if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zur Wallbox " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
  $funktionen->log_schreiben("Exit.... ", "XX ", 3);
  goto Ausgang;
}

/************************************************************************************
//  Sollen Befehle an den Wechselrichter gesendet werden?
//
 ************************************************************************************/
//  Noch nicht implementiert
/***********************************************************************************/

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird der ESS Wechselrichter ausgelesen.
  //
   ****************************************************************************/

  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "0004"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "000F"; // in HEX
  $DatenTyp = "String"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Hersteller: ".$Ergebnis["Wert"], "   ", 7);
    $aktuelleDaten["Info"]["Hersteller.Text"] = $Ergebnis["Wert"];
  }


  $RegisterAdresse = "0020"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "000F"; // in HEX
  $DatenTyp = "String"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Modell: ".$Ergebnis["Wert"], "   ", 7);
    $aktuelleDaten["Info"]["Modell.Text"] = $Ergebnis["Wert"];
  }

  $RegisterAdresse = "0052"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "000F"; // in HEX
  $DatenTyp = "String"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Seriennummer: ".$Ergebnis["Wert"], "   ", 7);
    $aktuelleDaten["Service"]["Seriennummer.Text"] = $Ergebnis["Wert"];
  }


  $RegisterAdresse = "0070"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0028"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Ergebnis in Hex: ".$Ergebnis["Wert"], "   ", 10);
    $SF = (hexdec(substr($Ergebnis["Wert"], 24, 4))*10);
    $aktuelleDaten["AC"]["Strom"] = (hexdec(substr($Ergebnis["Wert"], 8, 4)) / $SF);
    $aktuelleDaten["AC"]["Strom_R"] = (hexdec(substr($Ergebnis["Wert"], 12, 4)) / $SF);
    $aktuelleDaten["AC"]["Strom_S"] = (hexdec(substr($Ergebnis["Wert"], 16, 4)) / $SF);
    $aktuelleDaten["AC"]["Strom_T"] = (hexdec(substr($Ergebnis["Wert"], 20, 4)) / $SF);

    $SF = (hexdec(substr($Ergebnis["Wert"], 52, 4))*10);
    $aktuelleDaten["AC"]["Spannung_R"] = (hexdec(substr($Ergebnis["Wert"], 40, 4)) / $SF);
    $aktuelleDaten["AC"]["Spannung_S"] = (hexdec(substr($Ergebnis["Wert"], 44, 4)) / $SF);
    $aktuelleDaten["AC"]["Spannung_T"] = (hexdec(substr($Ergebnis["Wert"], 48, 4)) / $SF);

    $aktuelleDaten["AC"]["Leistung"] = hexdec(substr($Ergebnis["Wert"], 56, 4));
    // 60
    $SF = (hexdec(substr($Ergebnis["Wert"], 68, 4))*10);
    $aktuelleDaten["AC"]["Frequenz"] = (hexdec(substr($Ergebnis["Wert"], 64, 4)) / $SF);
    // 72
    // 76
    // 80
    // 84
    // 88
    // 92
    $aktuelleDaten["Summen"]["Wh_Heute"] = hexdec(substr($Ergebnis["Wert"], 96, 8));
    // 104
    $aktuelleDaten["PV"]["Strom1"] = hexdec(substr($Ergebnis["Wert"], 108, 4));
    // 112
    $aktuelleDaten["PV"]["Spannung1"] = hexdec(substr($Ergebnis["Wert"], 116, 4));
    // 120
    $aktuelleDaten["PV"]["Leistung1"] = (hexdec(substr($Ergebnis["Wert"], 124, 4)));
    // 128
    $aktuelleDaten["Service"]["Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 132, 4)) / 10;
    // 136
    $aktuelleDaten["Service"]["Temperatur2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 140, 4)) / 10;
    // 144
    // 148
    $aktuelleDaten["Service"]["Geraetestatus"] = hexdec(substr($Ergebnis["Wert"], 152, 4));


    $aktuelleDaten["PV"]["Leistung"] = $aktuelleDaten["PV"]["Leistung1"];
    $aktuelleDaten["AC"]["Leistung_R"] = ($aktuelleDaten["AC"]["Spannung_R"] * $aktuelleDaten["AC"]["Strom_R"]);
    $aktuelleDaten["AC"]["Leistung_S"] = ($aktuelleDaten["AC"]["Spannung_S"] * $aktuelleDaten["AC"]["Strom_S"]);
    $aktuelleDaten["AC"]["Leistung_T"] = ($aktuelleDaten["AC"]["Spannung_T"] * $aktuelleDaten["AC"]["Strom_T"]);

  }


  $RegisterAdresse = "0238"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0040"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Ergebnis in Hex: ".$Ergebnis["Wert"], "   ", 10);
    $aktuelleDaten["Batterie"]["NennAh"] = hexdec(substr($Ergebnis["Wert"], 8, 4));
    $aktuelleDaten["Batterie"]["NennWh"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
    $aktuelleDaten["Batterie"]["MaxLadung"] = hexdec(substr($Ergebnis["Wert"], 16, 4));
    $aktuelleDaten["Batterie"]["MaxEntladung"] = hexdec(substr($Ergebnis["Wert"], 20, 4));
    // 24
    // 28
    // 32
    // 36
    // 40
    $aktuelleDaten["Batterie"]["SOC"] = hexdec(substr($Ergebnis["Wert"], 44, 4))/10;
    $aktuelleDaten["Batterie"]["Entladetiefe"] = hexdec(substr($Ergebnis["Wert"], 48, 4))/10;
    // 52
    // 56
    // 60
    $aktuelleDaten["Batterie"]["Ladestatus"] = hexdec(substr($Ergebnis["Wert"], 64, 4));
    $aktuelleDaten["Batterie"]["Controlmode"] = hexdec(substr($Ergebnis["Wert"], 68, 4));
    // 72
    // 76
    // 80
    $aktuelleDaten["Batterie"]["Type"] = hexdec(substr($Ergebnis["Wert"], 84, 4));
    $aktuelleDaten["Batterie"]["Status"] = hexdec(substr($Ergebnis["Wert"], 88, 4));      // Offset 22
    // 92
    // 96
    // 100
    // 104
    // 108
    // 112
    // 116
    // 120
    // 124
    // 128
    // 132
    $aktuelleDaten["Batterie"]["Spannung"] = hexdec(substr($Ergebnis["Wert"], 136, 4))/10;      // Offset 34
    $aktuelleDaten["Batterie"]["MaxSpannung"] = hexdec(substr($Ergebnis["Wert"], 140, 4))/10;      // Offset 34
    $aktuelleDaten["Batterie"]["MinSpannung"] = hexdec(substr($Ergebnis["Wert"], 144, 4))/10;      // Offset 34
    // 148
    // 152
    // 156
    // 160
    // 164
    // 168
    // 172
    $aktuelleDaten["Batterie"]["Strom"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 176, 4))/10;      // Offset 44
    $aktuelleDaten["Batterie"]["MaxLadestrom"] = hexdec(substr($Ergebnis["Wert"], 180, 4))/10;             // Offset 45
    $aktuelleDaten["Batterie"]["MaxEntladestrom"] = hexdec(substr($Ergebnis["Wert"], 184, 4))/10;          // Offset 46
    $aktuelleDaten["Batterie"]["Gesamtleistung"] = hexdec(substr($Ergebnis["Wert"], 188, 4))/10;           // Offset 47


  }


  $RegisterAdresse = "0302"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0014"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if ($Ergebnis["Befehl"] != 83) {
    // Daten sind gültig ...  LG ESS-Home
    $funktionen->log_schreiben("Ergebnis in Hex: ".$Ergebnis["Wert"], "   ", 10);
    $aktuelleDaten["Meter"]["Leistung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 8));      // Offset 2
    // 12
    // 16
    $aktuelleDaten["Meter"]["Spannung_R"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 20, 4))/10;      // Offset 5
    $aktuelleDaten["Meter"]["Spannung_S"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 4))/10;      // Offset 6
    $aktuelleDaten["Meter"]["Spannung_T"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 28, 4))/10;      // Offset 7
    // 32
    $aktuelleDaten["Meter"]["Frequenz"] = hexdec(substr($Ergebnis["Wert"], 36, 4))/10;      // Offset 9
    // 40
    $aktuelleDaten["Meter"]["Bezug"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 44, 16));      // Offset 11
    // 48
    // 52
    // 56
    $aktuelleDaten["Meter"]["Einspeisung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 60, 16));      // Offset 15
    // 64
    // 68
    // 72
    // 76
    $aktuelleDaten["Meter"]["PV_Energie"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 80, 8));      // Offset 20


  }



  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "LG ESS";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2026.10") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/lg_ess_wr_math.php")) {
    include 'lg_ess_wr_math.php'; // Falls etwas neu berechnet werden muss.
  }

  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
   **************************************************************************/
  if ($MQTT and strtoupper($MQTTAuswahl) != "OPENWB") {
    $funktionen->log_schreiben("MQTT Daten zum [ $MQTTBroker ] senden.", "   ", 1);
    require $Pfad . "/mqtt_senden.php";
  }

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
if (isset($aktuelleDaten["Service"]["Geraetestatus"]) or isset($aktuelleDaten["Meter"]["Bezug"])) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
   *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $funktionen->log_schreiben("Daten werden zur HomeMatic übertragen...", "   ", 8);
    require $Pfad . "/homematic.php";
  }

  /*********************************************************************
  //  Sollen Nachrichten an einen Messenger gesendet werden?
  //  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
  //  Gerät aktiviert sein.
   *********************************************************************/
  if (isset($Messenger) and $Messenger == true) {
    $funktionen->log_schreiben("Nachrichten versenden...", "   ", 8);
    require $Pfad . "/meldungen_senden.php";
  }
  $funktionen->log_schreiben("OK. Datenübertragung erfolgreich.", "   ", 7);
} else {
  $funktionen->log_schreiben("Keine gültigen Daten empfangen.", "!! ", 6);
}

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben("----------------------   Stop   lg_ess_wr.php   --------------------- ", "|--", 6);
return;
?>


