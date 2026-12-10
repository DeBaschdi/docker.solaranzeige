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
//  Es dient dem Auslesen der Solarfocus Wärmepumpe mit MODBUS TCP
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
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 112] ---  Start  solarfocus_wp.php  -- " . $Dateidatum . "] ---", "|--", 6);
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
//  Sollen Befehle an die Wärmepumpe gesendet werden?
//  Alle Holding register können geändert werden.
 ************************************************************************************/
// Noch nicht implementiert
/***********************************************************************************/

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird die Solarfocus Wärmepumpe ausgelesen.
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

  // Heizkreis 1
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "1100"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "0008"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  // $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 5);
  $aktuelleDaten["Heizkreis1"]["Vorlauftemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 1100
  $aktuelleDaten["Heizkreis1"]["Raumtemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 4, 4)) / 10; //  RegisterAdresse 1101
  $aktuelleDaten["Heizkreis1"]["Feuchte"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4)); //  RegisterAdresse 1102
  $aktuelleDaten["Heizkreis1"]["Begrenzungstermostat"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 1103
  $aktuelleDaten["Heizkreis1"]["Heizkreispumpe"] = hexdec(substr($Ergebnis["Wert"], 20, 4)); //  RegisterAdresse 1105
  $aktuelleDaten["Heizkreis1"]["Mischerstellung"] = hexdec(substr($Ergebnis["Wert"], 24, 4)); //  RegisterAdresse 1106
  $aktuelleDaten["Heizkreis1"]["Status"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 1107

  // Heizkreis 2
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "1150"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "0008"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }

  if (hexdec(substr($Ergebnis["Wert"], 28, 4)) == 7) {
    $Heizkreis2 = false;
  } else {
    $aktuelleDaten["Heizkreis2"]["Vorlauftemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 1150
    $aktuelleDaten["Heizkreis2"]["Raumtemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 4, 4)) / 10; //  RegisterAdresse 1151
    $aktuelleDaten["Heizkreis2"]["Feuchte"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4)); //  RegisterAdresse 1152
    $aktuelleDaten["Heizkreis2"]["Begrenzungstermostat"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 1153
    $aktuelleDaten["Heizkreis2"]["Heizkreispumpe"] = hexdec(substr($Ergebnis["Wert"], 20, 4)); //  RegisterAdresse 1155
    $aktuelleDaten["Heizkreis2"]["Mischerstellung"] = hexdec(substr($Ergebnis["Wert"], 24, 4)); //  RegisterAdresse 1156
    $aktuelleDaten["Heizkreis2"]["Status"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 1157
    $Heizkreis2 = true;

  }

  // Heizkreis 1
  // Holding Register!
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "32602"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0001"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Heizkreis1"]["Heizen-Kuehlen"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 32602

  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "32603"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0001"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Heizkreis1"]["Betriebsart"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 32603

  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "32606"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0001"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Heizkreis1"]["Raumtemperatur_ext"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 32606

  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "32607"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0001"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Heizkreis1"]["Feuchte_ext"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 32607

  /****************************************************************************/

  // Heizkreis 2
  // Holding Register!
  if ($Heizkreis2 == true) {
    $GeraeteAdresse = $WR_ID; // In HEX
    $RegisterAdresse = "32652"; // In Dezimal
    $FunktionsCode = "03"; // in HEX
    $RegisterAnzahl = "0001"; // in HEX
    $DatenTyp = "Hex"; // in Hex
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
      $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Heizkreis2"]["Heizen-Kuehlen"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 32652

    $GeraeteAdresse = $WR_ID; // In HEX
    $RegisterAdresse = "32653"; // In Dezimal
    $FunktionsCode = "03"; // in HEX
    $RegisterAnzahl = "0001"; // in HEX
    $DatenTyp = "Hex"; // in Hex
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
      $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Heizkreis2"]["Betriebsart"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 32653

    $GeraeteAdresse = $WR_ID; // In HEX
    $RegisterAdresse = "32656"; // In Dezimal
    $FunktionsCode = "03"; // in HEX
    $RegisterAnzahl = "0001"; // in HEX
    $DatenTyp = "Hex"; // in Hex
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
      $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Heizkreis2"]["Raumtemperatur_ext"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 32656

    $GeraeteAdresse = $WR_ID; // In HEX
    $RegisterAdresse = "32657"; // In Dezimal
    $FunktionsCode = "03"; // in HEX
    $RegisterAnzahl = "0001"; // in HEX
    $DatenTyp = "Hex"; // in Hex
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if ($Ergebnis === false or $Ergebnis["Befehl"] == 83) {
      $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Heizkreis2"]["Feuchte_ext"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 32657
  }

  // Puffer 1 falls vorhanden
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "1900"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "0006"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  // $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 5);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 84) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if (hexdec(substr($Ergebnis["Wert"], 16, 4)) == 0) {
    $Puffer1 = false;
  } else {
    $Puffer1 = true;
    $aktuelleDaten["Puffer1"]["Temperatur_oben"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 1900
    $aktuelleDaten["Puffer1"]["Temperatur_unten"] = hexdec(substr($Ergebnis["Wert"], 4, 4)) / 10; //  RegisterAdresse 1901
    $aktuelleDaten["Puffer1"]["Ladepumpe"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 1903
    $aktuelleDaten["Puffer1"]["Status"] = hexdec(substr($Ergebnis["Wert"], 16, 4)); //  RegisterAdresse 1904
    $aktuelleDaten["Puffer1"]["Freigabeart"] = hexdec(substr($Ergebnis["Wert"], 20, 4)); //  RegisterAdresse 1905
  }

  /*** Ausgeschaltet 25.1.2026
  // Puffer 2 falls vorhanden
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "1920"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "0006"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or  $Ergebnis["Befehl"] == 84) {
  $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
  goto Ausgang;
  }
  if (hexdec(substr($Ergebnis["Wert"], 16, 4)) < 2 ) {
  $Puffer2 = false;
  } else {
  $Puffer2 = true;
  $aktuelleDaten["Puffer2"]["Temperatur_oben"] = hexdec(substr($Ergebnis["Wert"], 0, 4))/10; //  RegisterAdresse 1920
  $aktuelleDaten["Puffer2"]["Temperatur_unten"] = hexdec(substr($Ergebnis["Wert"], 4, 4))/10; //  RegisterAdresse 1921
  $aktuelleDaten["Puffer2"]["Ladepumpe"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 1923
  $aktuelleDaten["Puffer2"]["Status"] = hexdec(substr($Ergebnis["Wert"], 16, 4)); //  RegisterAdresse 1924
  $aktuelleDaten["Puffer2"]["Freigabeart"] = hexdec(substr($Ergebnis["Wert"], 20, 4)); //  RegisterAdresse 1925
  }
   ********/

  // Boiler 1 falls vorhanden
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "500"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "0003"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 84) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  if (hexdec(substr($Ergebnis["Wert"], 4, 4)) == 0) {
    $Boiler1 = false;
  } else {
    $Boiler1 = true;
    $aktuelleDaten["Boiler1"]["Temperatur"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 500
    $aktuelleDaten["Boiler1"]["Status"] = hexdec(substr($Ergebnis["Wert"], 4, 4)); //  RegisterAdresse 501
    $aktuelleDaten["Boiler1"]["Freigabeart"] = hexdec(substr($Ergebnis["Wert"], 8, 4)); //  RegisterAdresse 502
  }

  // Wärmepumpe
  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "2300"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "001E"; // in HEX (30)
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 84) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  // $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 5);
  $aktuelleDaten["Waermepumpe"]["Vorlauftemperatur"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 2300
  $aktuelleDaten["Waermepumpe"]["Ruecklauftemperatur"] = hexdec(substr($Ergebnis["Wert"], 4, 4)) / 10; //  RegisterAdresse 2301
  $aktuelleDaten["Waermepumpe"]["Durchfluss"] = hexdec(substr($Ergebnis["Wert"], 8, 4)); //  RegisterAdresse 2302
  $aktuelleDaten["Waermepumpe"]["Kompressordrehzahl"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 2303
  $aktuelleDaten["Waermepumpe"]["EVU-Lock"] = hexdec(substr($Ergebnis["Wert"], 16, 4)); //  RegisterAdresse 2304
  $aktuelleDaten["Waermepumpe"]["Defrost"] = hexdec(substr($Ergebnis["Wert"], 24, 4)); //  RegisterAdresse 2306
  $aktuelleDaten["Waermepumpe"]["Boilerladung"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 2307
  $aktuelleDaten["Waermepumpe"]["Th-Wh_Gesamtenergie"] = hexdec(substr($Ergebnis["Wert"], 40, 8)); //  RegisterAdresse 2310
  $aktuelleDaten["Waermepumpe"]["Th-Wh_Trinkwasser"] = hexdec(substr($Ergebnis["Wert"], 48, 8)); //  RegisterAdresse 2312
  $aktuelleDaten["Waermepumpe"]["Th-Wh_Heizung"] = hexdec(substr($Ergebnis["Wert"], 56, 8)); //  RegisterAdresse 2314
  $aktuelleDaten["Waermepumpe"]["El-Wh_Gesamtenergie"] = hexdec(substr($Ergebnis["Wert"], 64, 8)); //  RegisterAdresse 2316
  $aktuelleDaten["Waermepumpe"]["El-Wh_Trinkwasser"] = hexdec(substr($Ergebnis["Wert"], 72, 8)); //  RegisterAdresse 2318
  $aktuelleDaten["Waermepumpe"]["El-Wh_Heizung"] = hexdec(substr($Ergebnis["Wert"], 80, 8)); //  RegisterAdresse 2320
  $aktuelleDaten["Waermepumpe"]["Leistung"] = hexdec(substr($Ergebnis["Wert"], 88, 4)); //  RegisterAdresse 2322
  $aktuelleDaten["Waermepumpe"]["Leistung_kuehlen"] = hexdec(substr($Ergebnis["Wert"], 92, 4)); //  RegisterAdresse 2323
  $aktuelleDaten["Waermepumpe"]["Leistung_heizen"] = hexdec(substr($Ergebnis["Wert"], 96, 4)); //  RegisterAdresse 2324
  // 100
  // 108
  $aktuelleDaten["Waermepumpe"]["Status"] = hexdec(substr($Ergebnis["Wert"], 116, 4)); //  RegisterAdresse 2330


  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "2500"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "000A"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 84) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Waermepumpe"]["Leistung_PV"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 2500
  $aktuelleDaten["Waermepumpe"]["Gesamtverbrauch"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 2500
  $aktuelleDaten["Waermepumpe"]["Verbrauch_WP"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 2500
  $aktuelleDaten["Waermepumpe"]["Netzbezug"] = hexdec(substr($Ergebnis["Wert"], 24, 8)); //  RegisterAdresse 2500
  $aktuelleDaten["Waermepumpe"]["Einspeisung"] = hexdec(substr($Ergebnis["Wert"], 32, 8)); //  RegisterAdresse 2500

  $GeraeteAdresse = $WR_ID; // In HEX
  $RegisterAdresse = "2400"; // In Dezimal
  $FunktionsCode = "04"; // in HEX
  $RegisterAnzahl = "000A"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false or $Ergebnis["Befehl"] == 84) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Kessel"]["Temperatur"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10; //  RegisterAdresse 2400
  $aktuelleDaten["Kessel"]["Status"] = hexdec(substr($Ergebnis["Wert"], 4, 4)); //  RegisterAdresse 2401
  // 8
  // 12
  // 16
  // 20
  // 24
  // 28
  $aktuelleDaten["Kessel"]["Aussentemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 32, 4)) / 10; //  RegisterAdresse 2408


  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "Solarfocus Wärmepumpe";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2026.04") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/solarfocus_wp_math.php")) {
    include 'ferolli_wp_math.php'; // Falls etwas neu berechnet werden muss.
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
if (isset($aktuelleDaten["Waermepumpe"]["Leistung"])) {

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
$funktionen->log_schreiben("--------------------  Stop   solarfocus_wp.php   ----------------- ", "|--", 6);
return;
?>

