#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016-2026]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des ETA Holzkessel mit MODBUS TCP Schnittstelle.
//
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
$Timebase = 10000;  // normal: 10000
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 114] ---  Start  huawei_emma.php  -- " . $Dateidatum . "] ---", "|--", 6);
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
  $WR_ID = "00";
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
//  Sollen Befehle an den ETA Holzkessel gesendet werden?
//  Alle Holding register können geändert werden.
 ************************************************************************************/
// Noch nicht implementiert
/***********************************************************************************/

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird der Huawei EMMA Steuerung ausgelesen.
  //
   ****************************************************************************/
  /**************************************************************************
  //  MODBUS TCP auslesen
  //
  //  $GeraeteAdresse
  //  $FunktionsCode
  //  $RegisterAdresse
  //  $RegisterAnzahl
  //  $DatenTyp
  //  $Timebase
  //
   **************************************************************************/

  // 
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "30000"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0019"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Name.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 0, 60));
  $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 60, 40));



  $RegisterAdresse = "30222"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0014"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Modell.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 0, 80));


  // Inverterwerte
  $RegisterAdresse = "30302"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0043"; // 60 in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["Inverter"]["Energie_total"] = hexdec(substr($Ergebnis["Wert"], 0, 16))*10;
  $aktuelleDaten["Inverter"]["Lade-Energie_heute"] = hexdec(substr($Ergebnis["Wert"], 16, 8))*10;
  $aktuelleDaten["Inverter"]["Lade_Energie_total"] = hexdec(substr($Ergebnis["Wert"], 24, 16))*10;
  $aktuelleDaten["Inverter"]["Entlade-Energie_heute"] = hexdec(substr($Ergebnis["Wert"], 40, 8))*10;
  $aktuelleDaten["Inverter"]["Entlade-Energie_total"] = hexdec(substr($Ergebnis["Wert"], 48, 16))*10;
  $aktuelleDaten["Inverter"]["ESS_Lade-Energie"] = hexdec(substr($Ergebnis["Wert"], 64, 8));
  $aktuelleDaten["Inverter"]["ESS_Entlade-Energie"] = hexdec(substr($Ergebnis["Wert"], 72, 8));
  $aktuelleDaten["Inverter"]["ESS_Kapazitaet"] = hexdec(substr($Ergebnis["Wert"], 80, 8));
  $aktuelleDaten["Inverter"]["Verbrauch_heute"] = hexdec(substr($Ergebnis["Wert"], 88, 8))*10;
  $aktuelleDaten["Inverter"]["Verbrauch_total"] = hexdec(substr($Ergebnis["Wert"], 96, 16))*10;
  $aktuelleDaten["Inverter"]["Einspeisung_heute"] = hexdec(substr($Ergebnis["Wert"], 112, 8))*10;
  $aktuelleDaten["Inverter"]["Einspeisung_total"] = hexdec(substr($Ergebnis["Wert"], 120, 16))*10;
  $aktuelleDaten["Inverter"]["Bezug_heute"] = hexdec(substr($Ergebnis["Wert"], 136, 8))*10;
  $aktuelleDaten["Inverter"]["Bezug_total"] = hexdec(substr($Ergebnis["Wert"], 144, 16))*10;
  $aktuelleDaten["Inverter"]["Ertrag_heute"] = hexdec(substr($Ergebnis["Wert"], 160, 8))*10;
  $aktuelleDaten["Inverter"]["Ertrag_total"] = hexdec(substr($Ergebnis["Wert"], 168, 8))*10;
  $aktuelleDaten["PV"]["Ertrag_heute"] = hexdec(substr($Ergebnis["Wert"], 176, 8))*10;
  $aktuelleDaten["PV"]["Ertrag_total"] = hexdec(substr($Ergebnis["Wert"], 184, 16))*10;
  $aktuelleDaten["PV"]["Leistung"] = hexdec(substr($Ergebnis["Wert"], 208, 8));
  $aktuelleDaten["PV"]["Load-Leistung"] = hexdec(substr($Ergebnis["Wert"], 216, 8));
  // 224
  $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 232, 8));
  $aktuelleDaten["Inverter"]["Soll-Leistung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 240, 8));
  $aktuelleDaten["Inverter"]["Ist-Leistung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 248, 8));
  // 256
  $aktuelleDaten["Batterie"]["SOC"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 264, 4))/100;



  $RegisterAdresse = "30801"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0005"; // 60 in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Anzahl_Inverter"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 4));
  $aktuelleDaten["Service"]["Anzahl_Laderegler"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 16, 4));


  $RegisterAdresse = "31639"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0028"; // 34 in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["Meter"]["Spannung_Phase_A_int"] = hexdec(substr($Ergebnis["Wert"], 0, 8))/100;
  $aktuelleDaten["Meter"]["Spannung_Phase_B_int"] = hexdec(substr($Ergebnis["Wert"], 8, 8))/100;
  $aktuelleDaten["Meter"]["Spannung_Phase_C_int"] = hexdec(substr($Ergebnis["Wert"], 16, 8))/100;
  // 24
  // 32
  // 40
  $aktuelleDaten["Meter"]["Strom_Phase_A_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 8))/10;
  $aktuelleDaten["Meter"]["Strom_Phase_B_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 8))/10;
  $aktuelleDaten["Meter"]["Strom_Phase_C_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 64, 8))/10;
  $aktuelleDaten["Meter"]["Leistung_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 72, 8));
  // 80
  $aktuelleDaten["Meter"]["Faktor_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 88, 8));
  // 96
  $aktuelleDaten["Meter"]["Leistung_Phase_A_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 104, 8));
  $aktuelleDaten["Meter"]["Leistung_Phase_B_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 112, 8));
  $aktuelleDaten["Meter"]["Leistung_Phase_C_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 120, 8));


  // Externe Sensoren (fehlen noch)
  $RegisterAdresse = "31895"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0028"; // 60 in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $funktionen->log_schreiben($Ergebnis["Wert"], "   ", 7);

  $aktuelleDaten["MeterSensor"]["Spannung_Phase_A_int"] = hexdec(substr($Ergebnis["Wert"], 0, 8))/100;
  $aktuelleDaten["MeterSensor"]["Spannung_Phase_B_int"] = hexdec(substr($Ergebnis["Wert"], 8, 8))/100;
  $aktuelleDaten["MeterSensor"]["Spannung_Phase_C_int"] = hexdec(substr($Ergebnis["Wert"], 16, 8))/100;
  // 24
  // 32
  // 40
  $aktuelleDaten["MeterSensor"]["Strom_Phase_A_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 8))/10;
  $aktuelleDaten["MeterSensor"]["Strom_Phase_B_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 8))/10;
  $aktuelleDaten["MeterSensor"]["Strom_Phase_C_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 64, 8))/10;
  $aktuelleDaten["MeterSensor"]["Leistung_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 72, 8));
  // 80
  $aktuelleDaten["MeterSensor"]["Faktor_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 88, 8));
  // 96
  $aktuelleDaten["MeterSensor"]["Leistung_Phase_A_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 104, 8));
  $aktuelleDaten["MeterSensor"]["Leistung_Phase_B_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 112, 8));
  $aktuelleDaten["MeterSensor"]["Leistung_Phase_C_int"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 120, 8));




  // Batteriewerte
  $RegisterAdresse = "40000"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0004"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $funktionen->log_schreiben($Ergebnis["Wert"], "   ", 9);
  $aktuelleDaten["Batterie"]["ESS_Mode"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
  $aktuelleDaten["Batterie"]["Batterie_Mode"] = hexdec(substr($Ergebnis["Wert"], 4, 4));
  $aktuelleDaten["Batterie"]["Max_Ladung"] = hexdec(substr($Ergebnis["Wert"], 8, 8));



  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "Huawei EMMA";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2026.32") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/huawei_emma_math.php")) {
    include 'huawei_emma_math.php'; // Falls etwas neu berechnet werden muss.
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
    $Zeitspanne = (7 - (time() - $Start));
    $funktionen->log_schreiben("Multi-Regler-Ausgang. " . $Zeitspanne, "   ", 2);
    if ($Zeitspanne > 0) {
      sleep($Zeitspanne);
    }
    break;
  } 
  else {
    $funktionen->log_schreiben( "Schleife: ".($i)." Zeitspanne 1: ".(54 / $Wiederholungen * $i)." Zeitspanne 2: ".(time( ) - $Start), "   ", 10 );
    if (round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN) < -2 ){
      break;
    }
    elseif (round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN) < 0 ){

    }
    else {
      $funktionen->log_schreiben( "Schleife: ".($i)." sleep: ".round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN), "   ", 8 );
      sleep(1); // sleep(round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN));
    }
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 8);
    break;
  }
  $i++;
} while (($Start + 54) > time());
if (isset($aktuelleDaten["Batterie"]["SOC"])) {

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

/***********/
Ausgang:
/***********/


if (is_resource($COM1)) {
  fclose($COM1);
}

/***********/
$funktionen->log_schreiben("--------------------  Stop   huawei_emma.php   ----------------- ", "|--", 6);
return;
?>

