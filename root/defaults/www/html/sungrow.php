#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016 - 2021] [Ulrich Kunz]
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
//  Es dient dem Auslesen des Sungrow Wechselrichters.
//
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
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
$Device = "WR"; // WR = Wechselrichter
$Version = "";
$Timebase = 100000; //  Wie lange soll auf eine Antwort gewartet werden?
$Start = time(); // Timestamp festhalten
$funktionen->log_schreiben("-------------   Start  sungrow.php    -------------------------- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");
$funktionen->log_schreiben("Sungrow: " . $WR_IP . " Port: " . $WR_Port . " GeräteID: " . $WR_Adresse, "   ", 7);
if (!is_file($Pfad . "/1.user.config.php")) {
  if ((int) substr(trim($FreierSpeicher), 0, -1) < 4) {
    // Minimum von 4 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben(" " . substr(trim($FreierSpeicher), 0, -1) . " GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2);
    $funktionen->log_schreiben("Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2);
  }
}

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

if (empty($WR_Adresse)) {
  $WR_ID = "FF";
} elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
} else {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
}
$funktionen->log_schreiben("WR_ID: " . $WR_ID, "+  ", 8);
$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5); // 5 = Connect Timeout in Sekunden
if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
  $funktionen->log_schreiben("Exit.... ", "XX ", 9);
  goto Ausgang;
}
stream_set_timeout($COM1, 25);  // 25 Sekunden

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 8);

  /****************************************************************************
  //  Ab hier wird der Wechselrichter ausgelesen.
  //
  //    $aktuelleDaten["Firmware"]
  //    $aktuelleDaten["Seriennummer"]
  //    $aktuelleDaten["Produkt"]
  //    $aktuelleDaten["Leistungsklasse"]
  //    $aktuelleDaten["Phasen"]
  //    $aktuelleDaten["Temperatur"]
  //    $aktuelleDaten["PV1_Spannung"]
  //    $aktuelleDaten["PV2_Spannung"]
  //    $aktuelleDaten["PV1_Strom"]
  //    $aktuelleDaten["PV2_Strom"]
  //    $aktuelleDaten["DC_Leistung"]
  //    $aktuelleDaten["AC_Spannung_R"]
  //    $aktuelleDaten["AC_Spannung_S"]
  //    $aktuelleDaten["AC_Spannung_T"]
  //    $aktuelleDaten["Frequenz"]
  //    $aktuelleDaten["PV_Power_Heute"]
  //    $aktuelleDaten["PV_Energie_Monat"]
  //    $aktuelleDaten["System_Status"]
  //    $aktuelleDaten["Status"]
  //    $aktuelleDaten["WattstundenGesamtHeute"]
  //    $aktuelleDaten["WattstundenGesamt"]
  //    $aktuelleDaten["Bezug"]
  //    $aktuelleDaten["Einspeisung"]
  //    $aktuelleDaten["Batterie_Spannung"]
  //    $aktuelleDaten["PV1_Leistung"]
  //    $aktuelleDaten["PV2_Leistung"]
  //
  //  function modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp )
  //
  //
   ****************************************************************************/
  $aktuelleDaten["Anz_PV_Strings"] = "2";
  $aktuelleDaten["Anz_MPP_Trackers"] = "2";
  $aktuelleDaten["Effizienz"] = 0;
  $GeraeteAdresse = $WR_ID;
  $FunktionsCode = "04";
  $RegisterAdresse = (4954 - 1); // Dezimal
  $RegisterAnzahl = "000F"; // Hex
  $DatenTyp = "String";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($Ergebnis["Befehl"] == "84") {
      $funktionen->log_schreiben("Das Register 4954 gibt es nicht.", "   ", 8);
      $aktuelleDaten["Firmware"] = "0";
    } else {
      $aktuelleDaten["Firmware"] = $Ergebnis["Wert"];
      $funktionen->log_schreiben("Firmware: " . $aktuelleDaten["Firmware"], "   ", 5);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 4954", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (4990 - 1); // Dezimal
  $RegisterAnzahl = "000A"; // Hex
  $DatenTyp = "String";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($Ergebnis["Befehl"] == "84") {
      $funktionen->log_schreiben("Dieses Register gibt es nicht. [4990]", "   ", 8);
      $aktuelleDaten["Seriennummer"] = "000000";
    } else {
      $aktuelleDaten["Seriennummer"] = $Ergebnis["Wert"];
      $funktionen->log_schreiben("Seriennummer: " . $aktuelleDaten["Seriennummer"], "   ", 5);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 4990", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5000 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "Hex";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($Ergebnis["Befehl"] == "84") {
      $funktionen->log_schreiben("Es werden alle MODBUS Abfragen negativ beantwortet. Ausgang...", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Produkt"] = $Ergebnis["Wert"];
    $aktuelleDaten["ModellID"] = hexdec($Ergebnis["Wert"]);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5000", "   ", 5);
    goto Ausgang;
  }
  if ($aktuelleDaten["ModellID"] > 3327 and $aktuelleDaten["ModellID"] < 3841) {
    $aktuelleDaten["ModellGruppe"] = "SH";
  } else {
    $aktuelleDaten["ModellGruppe"] = "SG";
  }
  $funktionen->log_schreiben("ModellGruppe: " . $aktuelleDaten["ModellGruppe"], "   ", 7);
  $RegisterAdresse = (5001 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Leistungsklasse"] = ($Ergebnis["Wert"] * 100); // in Watt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.  Register: 5001", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5002 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Phasen"] = $Ergebnis["Wert"]; // 0 = 1 Phase,   1 = 3 Phasen mit Nullleiter,    2 = 3 Phasen Drehstrom
    if ($aktuelleDaten["Phasen"] == 0) {
      $funktionen->log_schreiben("Gerät mit 1 Phase.", "   ", 5);
    }
    elseif ($aktuelleDaten["Phasen"] == 1) {
      $funktionen->log_schreiben("Gerät mit 3 Phasen und Nullleiter.", "   ", 5);
    }
    elseif ($aktuelleDaten["Phasen"] == 2) {
      $funktionen->log_schreiben("3 Phasen Drehstrom Gerät.", "   ", 5);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5002", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5003 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($aktuelleDaten["ModellGruppe"] == "SG") {
      $aktuelleDaten["WattstundenGesamtHeute"] = ($Ergebnis["Wert"] * 100);
    } else {
      $aktuelleDaten["WattstundenGesamtHeute"] = ($Ergebnis["Wert"] * 100);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5003", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5004 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($aktuelleDaten["ModellGruppe"] == "SG") {
      $aktuelleDaten["WattstundenGesamt"] = ($Ergebnis["Wert"] * 1000);
    } else {
      $aktuelleDaten["WattstundenGesamt"] = ($Ergebnis["Wert"] * 100);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5004", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5008 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Temperatur"] = ($Ergebnis["Wert"] / 10); // in °C
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5008", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5011 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV1_Spannung"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. Register: 5011", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5013 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV2_Spannung"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5015 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV3_Spannung"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  if ($aktuelleDaten["PV3_Spannung"] > 0) {
    $aktuelleDaten["Anz_PV_Strings"] = "3";
    $aktuelleDaten["Anz_MPP_Trackers"] = "3";
  }
  $RegisterAdresse = (5012 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV1_Strom"] = ($Ergebnis["Wert"] / 10); // in Ampere
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5014 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV2_Strom"] = ($Ergebnis["Wert"] / 10); // in Ampere
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5016 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV3_Strom"] = ($Ergebnis["Wert"] / 10); // in Ampere
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5017 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV_Leistung"] = $Ergebnis["Wert"]; // in Watt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5019 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["AC_Spannung_R"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5020 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["AC_Spannung_S"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5021 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["AC_Spannung_T"] = ($Ergebnis["Wert"] / 10); // in Volt
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (5036 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($aktuelleDaten["ModellGruppe"] == "SG") {
      $aktuelleDaten["AC_Frequenz"] = ($Ergebnis["Wert"] / 10); // in Hertz
    } else {
      $aktuelleDaten["AC_Frequenz"] = ($Ergebnis["Wert"] / 100); // in Hertz
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (6196 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV_Energie_Heute"] = ($Ergebnis["Wert"] * 100); // in Watt/Stunden
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (6227 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PV_Energie_Monat"] = ($Ergebnis["Wert"] * 100); // in Wh
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13000 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "Hex";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["DeviceStatus"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13001 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Status"] = $Ergebnis["Wert"];
    $aktuelleDaten["StatusBit"] = $funktionen->d2b($Ergebnis["Wert"]);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13002 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Energie_Heute"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13003 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Energie_Total"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13005 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Einspeisung_Heute"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13006 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Einspeisung_Total"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13008 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "I32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Hausverbrauch"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13010 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "I32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($Ergebnis["Wert"] > 0) {
      $aktuelleDaten["Einspeisung"] = $Ergebnis["Wert"];
      $aktuelleDaten["Bezug"] = 0;
    } else {
      $aktuelleDaten["Bezug"] = abs($Ergebnis["Wert"]);
      $aktuelleDaten["Einspeisung"] = 0;
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13020 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Spannung"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13021 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Strom"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13022 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";        // geändert von U16 auf I16 1.12.2024   
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Leistung"] = ($Ergebnis["Wert"]);   // eventuell durch 10 teilen
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13023 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";        // geändert von U16 auf I16 1.12.2024
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["SOC"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13024 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["SOH"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13025 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Temperatur"] = ($Ergebnis["Wert"] / 10); // in °C
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13026 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Entladung"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13027 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["BattEntladen_Total"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13029 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Eigenverbrauch_Heute"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13034 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "I32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["AC_Leistung"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13036 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Importierte_Energie_Heute"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13037 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "I32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Importierte_Energie_Total"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13040 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Ladung"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13041 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Gespeicherte_Energie_Total"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13045 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Exportierte_Energie_Heute"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13046 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "I32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Exportierte_Energie_Total"] = ($Ergebnis["Wert"] * 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  $RegisterAdresse = (13050 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["FehlerCode"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }
  if ($aktuelleDaten["ModellGruppe"] == "SG") {
    // SG Modelle
    $RegisterAdresse = (5031 - 1); // Dezimal
    $RegisterAnzahl = "0001"; // HEX
    $DatenTyp = "U16";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Leistung"] = $Ergebnis["Wert"]; // in Watt
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5038 - 1); // Dezimal
    $RegisterAnzahl = "0001"; // HEX
    $DatenTyp = "U16";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["DeviceStatus"] = $Ergebnis["Wert"]; // Zahl
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5081 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["DeviceStatus2"] = $Ergebnis["Wert"];
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5083 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "I32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["ZaehlerWatt"] = $Ergebnis["Wert"];
      if ($Ergebnis["Wert"] < 0) {
        $aktuelleDaten["Einspeisung"] = abs($Ergebnis["Wert"]);
        $aktuelleDaten["Bezug"] = 0;
      } else {
        $aktuelleDaten["Bezug"] = $Ergebnis["Wert"];
        $aktuelleDaten["Einspeisung"] = 0;
      }
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }

    /******************  entfernt 6.8.2023
    $aktuelleDaten["Hausverbrauch"] = ( $aktuelleDaten["AC_Leistung"] + $aktuelleDaten["ZaehlerWatt"]);
    if ($aktuelleDaten["Hausverbrauch"] < 0) {
    $aktuelleDaten["Hausverbrauch"] = 0;
    }
     ******************/
    $RegisterAdresse = (5091 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "I32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Load"] = ($Ergebnis["Wert"]);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5091]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5093 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["EinspeisungHeute"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5093]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5095 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["EinspeisungGesamt"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5095]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5097 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["BezugHeute"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5097]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5099 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["BezugGesamt"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5099]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5101 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["VerbrauchHeute"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5101]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5103 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["VerbrauchGesamt"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5103]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5144 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Energie_Total"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang. [5144]", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5128 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "U32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV_Energie_Monat"] = ($Ergebnis["Wert"] * 100);
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5218 - 1); // Dezimal
    $RegisterAnzahl = "0001"; // HEX
    $DatenTyp = "I16";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Hausverbrauch"] = $Ergebnis["Wert"];
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
    $RegisterAdresse = (5045 - 1); // Dezimal
    $RegisterAnzahl = "0002"; // HEX
    $DatenTyp = "I32S";
    $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["FehlerCode"] = $Ergebnis["Wert"];
    } else {
      $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
      goto Ausgang;
    }
  }

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/
  if ($aktuelleDaten["ModellID"] == 3337) {
    $aktuelleDaten["Modell"] = "SH5K-20";
  } elseif ($aktuelleDaten["ModellID"] == 3334) {
    $aktuelleDaten["Modell"] = "SH3K6";
  } elseif ($aktuelleDaten["ModellID"] == 3335) {
    $aktuelleDaten["Modell"] = "SH4K6";
  } elseif ($aktuelleDaten["ModellID"] == 3331) {
    $aktuelleDaten["Modell"] = "SH5K-V13";
  } elseif ($aktuelleDaten["ModellID"] == 3340) {
    $aktuelleDaten["Modell"] = "SH5K-30";
  } elseif ($aktuelleDaten["ModellID"] == 3338) {
    $aktuelleDaten["Modell"] = "SH3K6-30";
  } elseif ($aktuelleDaten["ModellID"] == 3339) {
    $aktuelleDaten["Modell"] = "SH4K6-30";
  } elseif ($aktuelleDaten["ModellID"] == 3343) {
    $aktuelleDaten["Modell"] = "SH5.0RS";
  } elseif ($aktuelleDaten["ModellID"] == 3351) {
    $aktuelleDaten["Modell"] = "SH3.0RS";
  } elseif ($aktuelleDaten["ModellID"] == 3341) {
    $aktuelleDaten["Modell"] = "SH3.6RS";
  } elseif ($aktuelleDaten["ModellID"] == 3342) {
    $aktuelleDaten["Modell"] = "SH4.6RS";
  } elseif ($aktuelleDaten["ModellID"] == 3344) {
    $aktuelleDaten["Modell"] = "SH6.0RS";
  } elseif ($aktuelleDaten["ModellID"] == 3587) {
    $aktuelleDaten["Modell"] = "SH10RT";
  } elseif ($aktuelleDaten["ModellID"] == 3586) {
    $aktuelleDaten["Modell"] = "SH8.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3584) {
    $aktuelleDaten["Modell"] = "SH5.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3585) {
    $aktuelleDaten["Modell"] = "SH6.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3586) {
    $aktuelleDaten["Modell"] = "SH8.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3587) {
    $aktuelleDaten["Modell"] = "SH10.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3597) {
    $aktuelleDaten["Modell"] = "SH6.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3598) {
    $aktuelleDaten["Modell"] = "SH8.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3599) {
    $aktuelleDaten["Modell"] = "SH10.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 3600) {
    $aktuelleDaten["Modell"] = "SH5.0RT-20";
  } elseif ($aktuelleDaten["ModellID"] == 3601) {
    $aktuelleDaten["Modell"] = "SH6.0RT-20";
  } elseif ($aktuelleDaten["ModellID"] == 3602) {
    $aktuelleDaten["Modell"] = "SH8.0RT-20";
  } elseif ($aktuelleDaten["ModellID"] == 3603) {
    $aktuelleDaten["Modell"] = "SH10.0RT-20";
  } elseif ($aktuelleDaten["ModellID"] == 3616) {
    $aktuelleDaten["Modell"] = "SH5T";
  } elseif ($aktuelleDaten["ModellID"] == 3617) {
    $aktuelleDaten["Modell"] = "SH6T";
  } elseif ($aktuelleDaten["ModellID"] == 3618) {
    $aktuelleDaten["Modell"] = "SH8T";
  } elseif ($aktuelleDaten["ModellID"] == 3619) {
    $aktuelleDaten["Modell"] = "SH10T";
  } elseif ($aktuelleDaten["ModellID"] == 3620) {
    $aktuelleDaten["Modell"] = "SH12T";
  } elseif ($aktuelleDaten["ModellID"] == 3621) {
    $aktuelleDaten["Modell"] = "SH15T";
  } elseif ($aktuelleDaten["ModellID"] == 3622) {
    $aktuelleDaten["Modell"] = "SH20T";
  } elseif ($aktuelleDaten["ModellID"] == 3624) {
    $aktuelleDaten["Modell"] = "SH25T";
  } elseif ($aktuelleDaten["ModellID"] == 9277) {
    $aktuelleDaten["Modell"] = "SG3.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9278) {
    $aktuelleDaten["Modell"] = "SG4.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9264) {
    $aktuelleDaten["Modell"] = "SG5.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9265) {
    $aktuelleDaten["Modell"] = "SG6.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9276) {
    $aktuelleDaten["Modell"] = "SG7.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9266) {
    $aktuelleDaten["Modell"] = "SG8.0RT";
  } elseif ($aktuelleDaten["ModellID"] == 9267) {
    $aktuelleDaten["Modell"] = "SG10RT";
  } elseif ($aktuelleDaten["ModellID"] == 9269) {
    $aktuelleDaten["Modell"] = "SG15RT";
  } elseif ($aktuelleDaten["ModellID"] == 9270) {
    $aktuelleDaten["Modell"] = "SG17RT";
  } elseif ($aktuelleDaten["ModellID"] == 9271) {
    $aktuelleDaten["Modell"] = "SG20RT";
  } else {
    $aktuelleDaten["Modell"] = "unbekannt";
    $funktionen->log_schreiben("Produkt: " . $aktuelleDaten["Produkt"], "   ", 5);
  }
  $funktionen->log_schreiben("Modell: " . $aktuelleDaten["Modell"], "   ", 7);
  $aktuelleDaten["PV1_Leistung"] = round(($aktuelleDaten["PV1_Spannung"] * $aktuelleDaten["PV1_Strom"]), 2);
  $aktuelleDaten["PV2_Leistung"] = round(($aktuelleDaten["PV2_Spannung"] * $aktuelleDaten["PV2_Strom"]), 2);
  $aktuelleDaten["PV3_Leistung"] = round(($aktuelleDaten["PV3_Spannung"] * $aktuelleDaten["PV3_Strom"]), 2);

  /****************************************************************************
  //  Ab hier wird die Sungrow Batterie ausgelesen.
  //
  //    $aktuelleDaten["Batterie_Spannung"]
  //    $aktuelleDaten["Batterie_Strom"]
  //    $aktuelleDaten["Batterie_Temperatur"]
  //    $aktuelleDaten["SOC"]
  //    $aktuelleDaten["SOH"]
  //    $aktuelleDaten["TotalCharge"]
  //    $aktuelleDaten["TotalDischarge"]
  //    $aktuelleDaten["MaxVoltOfCell"]
  //    $aktuelleDaten["PosMaxVoltOfCell"]
  //    $aktuelleDaten["MinVoltOfCell"]
  //    $aktuelleDaten["PosMinVoltOfCell"]
  //    $aktuelleDaten["MinTempOfModule"]
  //    $aktuelleDaten["PosMinTempOfModule"]
  //    $aktuelleDaten["MaxTempOfModule"]
  //    $aktuelleDaten["PosMaxTempOfModule"]
  //    $aktuelleDaten["MaxVoltOfModule_1"]
  //    $aktuelleDaten["MaxVoltOfModule_2"]
  //    $aktuelleDaten["MaxVoltOfModule_3"]
  //    $aktuelleDaten["MaxVoltOfModule_4"]
  //    $aktuelleDaten["MaxVoltOfModule_5"]
  //    $aktuelleDaten["MaxVoltOfModule_6"]
  //    $aktuelleDaten["MaxVoltOfModule_7"]
  //    $aktuelleDaten["MaxVoltOfModule_8"]
  //    $aktuelleDaten["MinVoltOfModule_1"]
  //    $aktuelleDaten["MinVoltOfModule_2"]
  //    $aktuelleDaten["MinVoltOfModule_3"]
  //    $aktuelleDaten["MinVoltOfModule_4"]
  //    $aktuelleDaten["MinVoltOfModule_5"]
  //    $aktuelleDaten["MinVoltOfModule_6"]
  //    $aktuelleDaten["MinVoltOfModule_7"]
  //    $aktuelleDaten["MinVoltOfModule_8"]
  //    $aktuelleDaten["CellTypeOfModule_1"]
  //    $aktuelleDaten["CellTypeOfModule_2"]
  //    $aktuelleDaten["CellTypeOfModule_3"]
  //    $aktuelleDaten["CellTypeOfModule_4"]
  //    $aktuelleDaten["CellTypeOfModule_5"]
  //
   ****************************************************************************/
  $GeraeteAdresse = "C8";
  $RegisterAdresse = (10741 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Spannung"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Keine Batterie gefunden. Register 10741", "   ", 8);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10742 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "I16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Strom"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Keine Batterie gefunden. Register 10742", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10743 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["Batterie_Temperatur"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10743]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10744 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["SOC"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10744]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10745 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["SOH"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10745]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10746 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["TotalCharge"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10746]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10748 - 1); // Dezimal
  $RegisterAnzahl = "0002"; // HEX
  $DatenTyp = "U32S";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["TotalDischarge"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10748]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10757 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfCell"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10757]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10758 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PosMaxVoltOfCell"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10758]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10759 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfCell"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10759]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10760 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PosMinVoltOfCell"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10760]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10761 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxTempOfModule"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10761]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10762 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PosMaxTempOfModule"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10762]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10763 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinTempOfModule"] = ($Ergebnis["Wert"] / 10);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10763]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10764 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["PosMinTempOfModule"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10764]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10765 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_1"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10765]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10766 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_2"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10766]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10767 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_3"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10767]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10768 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_4"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10768]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10769 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_5"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10769]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10770 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_6"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10770]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10771 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_7"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10771]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10772 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MaxVoltOfModule_8"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10772]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10773 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_1"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10773]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10774 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_2"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10774]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10775 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_3"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10775]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10776 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_4"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10776]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10777 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_5"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10777]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10778 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_6"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10778]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10779 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_7"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10779]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10780 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["MinVoltOfModule_8"] = ($Ergebnis["Wert"] / 100);
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10780]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10781 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["CellTypeOfModule_1"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10781]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10782 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["CellTypeOfModule_2"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10782]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10783 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["CellTypeOfModule_3"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10783]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10784 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["CellTypeOfModule_4"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10784]", "   ", 5);
    goto KeineBatterie;
  }
  $RegisterAdresse = (10785 - 1); // Dezimal
  $RegisterAnzahl = "0001"; // HEX
  $DatenTyp = "U16";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    $aktuelleDaten["CellTypeOfModule_5"] = $Ergebnis["Wert"];
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang. [10785]", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Batterie"] = "OK";

  /*************/
  KeineBatterie:

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/

  /***************************************************************************
  //  Falls ein ErrorCode vorliegt, wird er hier in einen lesbaren
  //  Text umgewandelt, sodass er als Fehlermeldung gesendet werden kann.
  //  Die Funktion ist noch nicht überall implementiert.
   ***************************************************************************/
  $FehlermeldungText = "";

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Objekt"] = $Objekt;
  $aktuelleDaten["Produkt"] = $aktuelleDaten["Modell"];
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);
  if (date("Y.W") <= "2023.47") {
    // Woche 47
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/sungrow_math.php")) {
    include 'sungrow_math.php'; // Falls etwas neu berechnet werden muss.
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
  $aktuelleDaten["Timestamp"] = time();
  $aktuelleDaten["Monat"] = date("n");
  $aktuelleDaten["Woche"] = date("W");
  $aktuelleDaten["Wochentag"] = strftime("%A", time());
  $aktuelleDaten["Datum"] = date("d.m.Y");
  $aktuelleDaten["Uhrzeit"] = date("H:i:s");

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
      sleep(round(54 / $Wiederholungen * $i - (time( ) - $Start),0,PHP_ROUND_HALF_DOWN));
    }
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 5);
    break;
  }
  $i++;
} while (($Start + 54) > time());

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

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben("-------------   Stop   sungrow.php    -------------------------- ", "|--", 6);
return;
?>
