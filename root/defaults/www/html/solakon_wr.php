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
//  Es dient dem Auslesen des Wechselrichters Solakon mit MODBUS TCP
//  Modell: MQ2200-M-H
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 *****************************************************************************/
$Timer = 100000;  // 100000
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
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$RemoteDaten = true;
$Start = time(); // Timestamp festhalten
$funktionen->log_schreiben( "---- [Regler 116] -----  Start  solakon_wr.php    ---- [".$Dateidatum."] ------ ", "|--", 6 );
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

$funktionen->log_schreiben("WR_ID: " . $WR_ID . " WR_IP: " . $WR_IP, "+  ", 7);
$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5); // 5 = Timeout in Sekunden

if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
  $funktionen->log_schreiben("Exit.... ", "XX ", 9);
  goto Ausgang;
}



$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird der Wechselrichter per MODBUS TCP ausgelesen.
  //  Solakon Wechselrichter
  //  LAN      LAN      LAN      LAN      LAN      LAN      LAN      LAN     LAN
  //  LAN      LAN      LAN      LAN      LAN      LAN      LAN      LAN     LAN
  //  modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase = 600000)
   ****************************************************************************/
  $Befehl["DeviceID"] = $WR_ID;
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "30000"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 30000 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Modellname.Text"] = substr($rc["Wert"], 0, 64);

  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "30016"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 30016 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Seriennummer.Text"] = substr($rc["Wert"], 0, 64);

  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "36100"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 36100 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Meter1_SN.Text"] = substr($rc["Wert"], 0, 64);


  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "36200"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 36200 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Meter2_SN.Text"] = substr($rc["Wert"], 0, 64);


 $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "37002"; // in Dezimal
  $Befehl["RegisterCount"] = "0003";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37002 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["BMS1_Status"] = hexdec(substr($rc["Wert"], 0, 4));

  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "37005"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37005 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["BMS_Main_SN.Text"] = substr($rc["Wert"], 0, 64);

  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "37032"; // in Dezimal
  $Befehl["RegisterCount"] = "0001";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37032 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Anzahl_BMS"] = hexdec(substr($rc["Wert"], 0, 4));


  if ($aktuelleDaten["Service"]["Anzahl_BMS"] == 1) {

    $Befehl["BefehlFunctionCode"] = "03";
    $Befehl["RegisterAddress"] = "37097"; // in Dezimal
    $Befehl["RegisterCount"] = "0010";    // in Hex
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37097 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Info"]["BMS1_SN.Text"] = substr($rc["Wert"], 0, 64);


    $Befehl["BefehlFunctionCode"] = "03";
    $Befehl["RegisterAddress"] = "37609"; // in Dezimal
    $Befehl["RegisterCount"] = "0020";    // in Hex
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37609 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["BMS"]["BMS1_Spannung"] = hexdec(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_Temperatur"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_SOC"] = hexdec(substr($rc["Wert"], 12, 4));
    $aktuelleDaten["Batterie"]["SOC"] = hexdec(substr($rc["Wert"], 12, 4));
    // 16
    // 20
    // 24
    // 28
    $aktuelleDaten["BMS"]["BMS1_MaxTemp"] = hexdec(substr($rc["Wert"], 32, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_MinTemp"] = hexdec(substr($rc["Wert"], 36, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_MaxCellSpannung"] = hexdec(substr($rc["Wert"], 40, 4))/1000;
    $aktuelleDaten["BMS"]["BMS1_MinCellSpannung"] = hexdec(substr($rc["Wert"], 44, 4))/1000;
    // 48
    // 52
    // 56
    $aktuelleDaten["BMS"]["BMS1_SOH"] = hexdec(substr($rc["Wert"], 60, 4));


    $Befehl["BefehlFunctionCode"] = "03";
    $Befehl["RegisterAddress"] = "37632"; // in Dezimal
    $Befehl["RegisterCount"] = "0003";    // in Hex
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37632 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["BMS"]["BMS1_RestEnergie"] = hexdec(substr($rc["Wert"], 0, 4))*10;
    $aktuelleDaten["BMS"]["BMS1_Ah"] = hexdec(substr($rc["Wert"], 4, 4))/10;
    $aktuelleDaten["BMS"]["BMS1_Nennleistung"] = hexdec(substr($rc["Wert"], 12, 4))*10;


    if (!empty($aktuelleDaten["Info"]["Meter1_SN.Text"])) {

      $Befehl["BefehlFunctionCode"] = "03";
      $Befehl["RegisterAddress"] = "38801"; // in Dezimal
      $Befehl["RegisterCount"] = "0020";    // in Hex
      $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
      if ($rc == false) {
        $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 38801 ", "   ", 5);
        goto Ausgang;
      }
      $funktionen->log_schreiben("Meter1: ".$rc["Wert"], "   ", 5);
      $funktionen->log_schreiben("Meter1 wird noch nicht ausgelesen. Bitte per eMail melden: support@solaranzeige.de", "   ", 5);
    }

    if (!empty($aktuelleDaten["Info"]["Meter2_SN.Text"])) {

      $Befehl["BefehlFunctionCode"] = "03";
      $Befehl["RegisterAddress"] = "38901"; // in Dezimal
      $Befehl["RegisterCount"] = "0020";    // in Hex
      $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
      if ($rc == false) {
        $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 38901 ", "   ", 5);
        goto Ausgang;
      }
      $funktionen->log_schreiben("Meter2: ".$rc["Wert"], "   ", 5);
      $funktionen->log_schreiben("Meter2 wird noch nicht ausgelesen. Bitte per eMail melden: support@solaranzeige.de", "   ", 5);
    }





    if ($aktuelleDaten["Service"]["Anzahl_BMS"] == 2) {

      $Befehl["BefehlFunctionCode"] = "03";
      $Befehl["RegisterAddress"] = "37113"; // in Dezimal
      $Befehl["RegisterCount"] = "0010";    // in Hex
      $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "String", $Timer);
      $funktionen->log_schreiben($rc["Wert"], "   ", 5);
      if ($rc == false) {
        $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 37113 ", "   ", 5);
        goto Ausgang;
      }
      $aktuelleDaten["Info"]["BMS2_SN.Text"] = substr($rc["Wert"], 0, 64);
      $funktionen->log_schreiben("BMS 2 wird noch nicht ausgelesen. Bitte per eMail melden: support@solaranzeige.de", "   ", 5);
    }
  }

  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "39050"; // in Dezimal
  $Befehl["RegisterCount"] = "0020";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39050 ", "   ", 5);
    goto Ausgang;
  }

  // 0 - 50
  $aktuelleDaten["PV"]["Anz_Strings"] = hexdec(substr($rc["Wert"], 4, 4));
  $aktuelleDaten["PV"]["Anz_MPPT"] = hexdec(substr($rc["Wert"], 8, 4));
  $aktuelleDaten["PV"]["Nennleistung"] = $funktionen->hexdecs(hexdec(substr($rc["Wert"], 12, 8)));
  // 16 - 54
  // 20 - 55
  // 24 - 56
  // 28 - 57
  // 32 - 58
  // 36 - 59
  // 40 - 60
  // 44 - 61
  // 48 - 62
  $aktuelleDaten["Service"]["Status1"] = hexdec(substr($rc["Wert"], 52, 4));
  // 56 - 64
  $aktuelleDaten["Service"]["Status2"] = hexdec(substr($rc["Wert"], 60, 8));
  $aktuelleDaten["Service"]["Alarm1"] = hexdec(substr($rc["Wert"], 68, 4));
  $aktuelleDaten["Service"]["Alarm2"] = hexdec(substr($rc["Wert"], 72, 4));
  $aktuelleDaten["Service"]["Alarm3"] = hexdec(substr($rc["Wert"], 76, 4));

  $funktionen->log_schreiben("39050: ".substr($rc["Wert"],0), "   ", 10);




  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "39070"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39070 ", "   ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["PV"]["PV1_Spannung"] = hexdec(substr($rc["Wert"], 0, 4))/10;
  $aktuelleDaten["PV"]["PV1_Strom"] = hexdec(substr($rc["Wert"], 4, 4))/100;
  $aktuelleDaten["PV"]["PV2_Spannung"] = hexdec(substr($rc["Wert"], 8, 4))/10;
  $aktuelleDaten["PV"]["PV2_Strom"] = hexdec(substr($rc["Wert"], 12, 4))/100;
  $aktuelleDaten["PV"]["PV3_Spannung"] = hexdec(substr($rc["Wert"], 16, 4))/10;
  $aktuelleDaten["PV"]["PV3_Strom"] = hexdec(substr($rc["Wert"], 20, 4))/100;
  $aktuelleDaten["PV"]["PV4_Spannung"] = hexdec(substr($rc["Wert"], 24, 4))/10;
  $aktuelleDaten["PV"]["PV4_Strom"] = hexdec(substr($rc["Wert"], 28, 4))/100;


  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "39118"; // in Dezimal
  $Befehl["RegisterCount"] = "0002";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39070 ", "   ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["PV"]["Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 8));



  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "39123"; // in Dezimal
  $Befehl["RegisterCount"] = "0020";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39123 ", "   ", 5);
    goto Ausgang;
  }

  if (!empty($aktuelleDaten["Info"]["Meter1_SN.Text"]) or !empty($aktuelleDaten["Info"]["Meter2_SN.Text"])) {
    $aktuelleDaten["AC"]["Spannung_R"] = hexdec(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["AC"]["Spannung_S"] = hexdec(substr($rc["Wert"], 4, 4))/10;
    $aktuelleDaten["AC"]["Spannung_T"] = hexdec(substr($rc["Wert"], 8, 4))/10;
    $aktuelleDaten["AC"]["Strom_R"] = $funktionen->hexdecs(substr($rc["Wert"], 12, 8))/1000;
    $aktuelleDaten["AC"]["Strom_S"] = $funktionen->hexdecs(substr($rc["Wert"], 20, 8))/1000;
    $aktuelleDaten["AC"]["Strom_T"] = $funktionen->hexdecs(substr($rc["Wert"], 28, 8))/1000;
  }
  // 36 - 32
  // 40 - 33
  $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 44, 8));
  // 52 - 36
  // 56 - 37
  $aktuelleDaten["AC"]["Leistungsfaktor"] = $funktionen->hexdecs(substr($rc["Wert"], 60, 4))/1000;
  $aktuelleDaten["AC"]["Frequenz"] = $funktionen->hexdecs(substr($rc["Wert"], 64, 4))/100;
  // 68 - 40 
  $aktuelleDaten["AC"]["Temperatur"] = $funktionen->hexdecs(substr($rc["Wert"], 72, 4))/10;
  // 76 - 42
  // 80 - 43
  // 84 - 44
  // 88 - 45
  // 92 - 46
  // 96 - 47
  //100 - 48
  $aktuelleDaten["AC"]["Gesamtenergie"] = hexdec(substr($rc["Wert"], 104, 8)) * 10;
  $aktuelleDaten["AC"]["EnergieHeute"] = hexdec(substr($rc["Wert"], 112, 8)) * 10;

  $funktionen->log_schreiben("39123: ".substr($rc["Wert"],0), "   ", 10);



  $Befehl["RegisterAddress"] = "39227"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39219 ", "   ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["Batterie"]["Bat1_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 4)) / 10;
  $aktuelleDaten["Batterie"]["Bat1_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 8)) / 1000;
  $aktuelleDaten["Batterie"]["Bat1_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 12, 8));
  $aktuelleDaten["Batterie"]["Bat2_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 20, 4)) / 10;
  $aktuelleDaten["Batterie"]["Bat2_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 24, 8)) / 1000;
  $aktuelleDaten["Batterie"]["Bat2_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 32, 8));
  $aktuelleDaten["Batterie"]["Gesamtleistung"] = $funktionen->hexdecs(substr($rc["Wert"], 40, 8));


  $funktionen->log_schreiben("39219: ".substr($rc["Wert"],0), "   ", 10);





  $Befehl["RegisterAddress"] = "39279"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39279 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["PV"]["PV1_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 8));
  $aktuelleDaten["PV"]["PV2_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 8));
  $aktuelleDaten["PV"]["PV3_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 16, 8));
  $aktuelleDaten["PV"]["PV4_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 24, 8));

  $funktionen->log_schreiben("39279: ".substr($rc["Wert"],0), "   ", 10);

  /********  ausgeschaltet  3.4.2026 *************************************

  $Befehl["RegisterAddress"] = "39327"; // in Dezimal
  $Befehl["RegisterCount"] = "0020";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39327 ", "   ", 5);
    goto Ausgang;
  }

  $aktuelleDaten["PV"]["MPPT1_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 4))/10;
  $aktuelleDaten["PV"]["MPPT1_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 4))/100;
  $aktuelleDaten["PV"]["MPPT1_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 8));
  $aktuelleDaten["PV"]["MPPT2_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 16, 4))/10;
  $aktuelleDaten["PV"]["MPPT2_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 20, 4))/100;
  $aktuelleDaten["PV"]["MPPT2_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 24, 8));
  $aktuelleDaten["PV"]["MPPT3_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 32, 4))/10;
  $aktuelleDaten["PV"]["MPPT3_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 36, 4))/100;
  $aktuelleDaten["PV"]["MPPT3_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 40, 8));
  $aktuelleDaten["PV"]["MPPT4_Spannung"] = $funktionen->hexdecs(substr($rc["Wert"], 48, 4))/10;
  $aktuelleDaten["PV"]["MPPT4_Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 52, 4))/100;
  $aktuelleDaten["PV"]["MPPT4_Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 56, 8));

  *************************************************************************/

  $Befehl["RegisterAddress"] = "39601"; // in Dezimal
  $Befehl["RegisterCount"] = "0020";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 39601 ", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["Wh_Gesamt"] = hexdec(substr($rc["Wert"], 0, 8))*10;
  $aktuelleDaten["Summen"]["Wh_GesamtHeute"] = hexdec(substr($rc["Wert"], 8, 8))*10;
  $aktuelleDaten["Summen"]["Wh_Ladeenergie"] = hexdec(substr($rc["Wert"], 16, 8))*10;
  $aktuelleDaten["Summen"]["Wh_LadeenergieHeute"] = hexdec(substr($rc["Wert"], 24, 8))*10;
  $aktuelleDaten["Summen"]["Wh_EntladeenergieGesamt"] = hexdec(substr($rc["Wert"], 32, 8))*10;
  $aktuelleDaten["Summen"]["Wh_EntladeenergieHeute"] = hexdec(substr($rc["Wert"], 40, 8))*10;


  $Befehl["RegisterAddress"] = "46000"; // in Dezimal
  $Befehl["RegisterCount"] = "0010";    // in Hex
  $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
  if ($rc == false) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 45000 ", "   ", 5);
  }

  $funktionen->log_schreiben("46000: ".substr($rc["Wert"],0), "   ", 10);

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/

  /**************************************************************************
  //  Falls ein ErrorCode vorliegt, wird er hier in einen lesbaren
  //  Text umgewandelt, sodass er als Fehlermeldung gesendet werden kann.
  //  Die Funktion ist noch nicht überall implementiert.
   **************************************************************************/
  $FehlermeldungText = "";

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);
  if (date("Y.W") <= "2026.14") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/solakon_wr_math.php")) {
    include 'solakon_wr_math.php'; // Falls etwas neu berechnet werden muss.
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
  //  Zeit und Datum
   ****************************************************************************/
  //  Der Regler hat keine interne Uhr! Deshalb werden die Daten vom Raspberry benutzt.
  $aktuelleDaten["Statistik"]["Timestamp"] = time();
  $aktuelleDaten["Statistik"]["Monat"] = date("n");
  $aktuelleDaten["Statistik"]["Woche"] = date("W");
  $aktuelleDaten["Statistik"]["Wochentag.Text"] = strftime("%A", time());
  $aktuelleDaten["Info"]["Datum.Text"] = date("d.m.Y");
  $aktuelleDaten["Statistik"]["Uhrzeit.Text"] = date("H:i:s");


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
    $Zeitspanne = (6 - (time() - $Start));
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
      sleep(round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN));
    }
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 8);
    break;
  }
  $i++;
} while (($Start + 54) > time());
if (isset($aktuelleDaten["Info"]["Seriennummer.Text"])) {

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

/*************/
Ausgang:

/*************/
if ($LanAnschluss) {
  if (is_resource($COM1)) {
    fclose($COM1);
  }
} else {
  if (is_resource($USB1)) {
    fclose($USB1);
  }
}
$funktionen->log_schreiben("-----------------------  Stop   solakon_wr.php   ------------------------ ", "|--", 6);
return;
?>