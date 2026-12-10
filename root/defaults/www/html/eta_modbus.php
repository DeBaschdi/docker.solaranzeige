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
$Timebase = 1000;  // normal: 10000
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 113] ---  Start  eta_modbus.php  -- " . $Dateidatum . "] ---", "|--", 6);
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
//  Sollen Befehle an den Ofen gesendet werden?
//  Start "Befehl senden".
************************************************************************************/
if (file_exists( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" )) {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' vorhanden----", "|- ", 5 );
  $Inhalt = file_get_contents( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  $Befehle = explode( "\n", trim( $Inhalt ));
  $funktionen->log_schreiben( "Befehle: ".print_r( $Befehle, 1 ), "|- ", 9 );
  for ($i = 0; $i < count( $Befehle ); $i++) {
    if ($i >= 4) {
      //  Es werden nur maximal 5 Befehle pro Datei verarbeitet!
      break;
    }

    /**************************************************************************
    //  In der Datei "befehle.ini.php" müssen alle gültigen Befehle aufgelistet
    //  werden, die man benutzen möchte.
    //  Achtung! Genau darauf achten, dass der Befehl richtig geschrieben wird,
    //  damit das Gerät keinen Schaden nimmt.
    //
    //  Siehe Dokument:  Befehle_senden.pdf
    **************************************************************************/
    if (file_exists( $Pfad."/befehle.ini.php" )) {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist vorhanden----", "|- ", 9 );
      $INI_File = parse_ini_file( $Pfad.'/befehle.ini.php', true );
      $Regler113 = $INI_File["Regler113"];
      $funktionen->log_schreiben( "Befehlsliste: ".print_r( $Regler113, 1 ), "|- ", 9 );
      foreach ($Regler113 as $Template) {
        $Subst = $Befehle[$i];
        $l = strlen( $Template );
        for ($p = 1; $p < $l;++$p) {
          if ($Template[$p] == "#") {
            $Subst[$p] = "#";
          }
        }
        if ($Template == $Subst) {
          break;
        }
      }
      if ($Template != $Subst) {
        $funktionen->log_schreiben( "Dieser Befehl ist nicht zugelassen. ".$Befehle[$i], "|o ", 3 );
        $funktionen->log_schreiben( "Die Verarbeitung der Befehle wird abgebrochen.", "|o ", 3 );
        break;
      }
    }
    else {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist nicht vorhanden----", "|- ", 3 );
      break;
    }

    /*************************************************************************
    //  Gültiger Befehl ist z.B. id1170_1802
    //  Damit wird das Register 1170 mit dem Wert 1802 beschrieben.
    *************************************************************************/
    $Wert = false;
    $Antwort = "";
    if (strlen( $Befehle[$i] ) > 4) {
      $Teile = explode( "_", $Befehle[$i] );
      $Befehl["DeviceID"] = $WR_ID;
      $Befehl["BefehlFunctionCode"] = "10";
      $Befehl["RegisterAddress"] = substr($Teile[0],2);
      $Befehl["RegisterCount"] = "0002";
      $Befehl["Befehl"] = str_pad( dechex( $Teile[1] ), 8, "0", STR_PAD_LEFT );
      $funktionen->log_schreiben( "Befehl: ".print_r( $Befehl, 1 ), "    ", 7 );
      // modbus_tcp_schreiben( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $Befehlsdaten, $Timebase = 600000) {
      // modbus_tcp_schreiben( $COM1, "01"           , "10"          , "1012"          , "0006"         , "40c0000040c0000040c00000");
      $rc = $funktionen->modbus_tcp_schreiben( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], $Befehl["Befehl"], $Timer );
      $funktionen->log_schreiben($Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$Befehl["Befehl"], "   ", 7 );
      if ($rc == true) {
        $wert = true;
        $funktionen->log_schreiben( "Befehlsausführung war erfolgreich.", "   ", 7 );
        $funktionen->log_schreiben( "Register ". $Befehl["RegisterAddress"] ." Wert: ".$Teile[1], "   ", 2 );
      }
      else {
        $Wert = false;
        $funktionen->log_schreiben( "Befehlsausführung war nicht erfolgreich! ", "XX ", 2 );
        $funktionen->log_schreiben( "Register ". $Befehl["RegisterAddress"] ." Wert: ".$Teile[1], "XX ", 2 );
      }
    }
    else {
      $funktionen->log_schreiben( "Befehl ungültig: ".$Befehle[$i], "    ", 2 );
    }
    sleep( 1 ); // Nach dem ein Register beschrieben wurde, muss eine Pause eingelegt werden.
  }
  $rc = unlink( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  if ($rc) {
    $funktionen->log_schreiben( "Datei  /pipe/".$GeraeteNummer.".befehl.steuerung  gelöscht.", "    ", 8 );
  }
}
else {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' nicht vorhanden----", "|- ", 9 );
}

/*****************************************************************************
//  Ende "Befehl senden"
*****************************************************************************/


$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird der ETA Holzkessel ausgelesen.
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
  $RegisterAdresse = "1000"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1000] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Eingang"]["Versorgung"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1000  immer 2 Byte
  $aktuelleDaten["Eingang"]["Wassermangel"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1002  immer 2 Byte
  $aktuelleDaten["Eingang"]["STB"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 1004  immer 2 Byte
  $aktuelleDaten["Eingang"]["Isoliertuer"] = hexdec(substr($Ergebnis["Wert"], 24, 8)); //  RegisterAdresse 1006  immer 2 Byte
  if (strtoupper(substr($Ergebnis["Wert"], 32, 8)) == "7FFFFFFF") {
    $funktionen->log_schreiben("Restsauerstoff ".substr($Ergebnis["Wert"], 32, 8), "   ", 9);
    $aktuelleDaten["Eingang"]["Restsauerstoff"] = "0";
  }
  else {
    $aktuelleDaten["Eingang"]["Restsauerstoff"] = hexdec(substr($Ergebnis["Wert"], 32, 8))/100; //  RegisterAdresse 1008  immer 2 Byte
  }
  $aktuelleDaten["Eingang"]["Abgas"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1010  immer 2 Byte
  $aktuelleDaten["Eingang"]["Kesseltemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1012  immer 2 Byte
  $aktuelleDaten["Eingang"]["Ruecklauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 8))/10; //  RegisterAdresse 1014  immer 2 Byte
  $aktuelleDaten["Eingang"]["Sicherung24V"] = hexdec(substr($Ergebnis["Wert"], 64, 8)); //  RegisterAdresse 1016  immer 2 Byte
  $aktuelleDaten["Eingang"]["Schalter-WT-Reinigung"] = hexdec(substr($Ergebnis["Wert"], 72, 8)); //  RegisterAdresse 1018  immer 2 Byte
  $aktuelleDaten["Eingang"]["Waerme_Vorlauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 80, 8))/10; //  RegisterAdresse 1020  immer 2 Byte
  $aktuelleDaten["Eingang"]["Waerme_Ruecklauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 88, 8))/10; //  RegisterAdresse 1022  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Abgasgeblaese-Umin"] = hexdec(substr($Ergebnis["Wert"], 96, 8))/10; //  RegisterAdresse 1024  immer 2 Byte




  $RegisterAdresse = "1026"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0004"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1000] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Ausgang"]["Abgasgeblaese"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1026  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Abgasgeblaese_Anforderung"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1028  immer 2 Byte




  $RegisterAdresse = "1030"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1030] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Ausgang"]["Abgasgeblaese_Zustand"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1030  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Abgasgeblaese_soll_Drehzahl"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1032  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Abgasgeblaese_ist_Drehzahl"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 1034  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_oben"] = hexdec(substr($Ergebnis["Wert"], 24, 8))/10; //  RegisterAdresse 1036  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_oben_soll"] = hexdec(substr($Ergebnis["Wert"], 32, 8))/10; //  RegisterAdresse 1038  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_oben_Zustand"] = hexdec(substr($Ergebnis["Wert"], 40, 8)); //  RegisterAdresse 1040  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_oben_ist"] = hexdec(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1042  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_unten"] = hexdec(substr($Ergebnis["Wert"], 56, 8))/10; //  RegisterAdresse 1044  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_unten_Anforderung"] = hexdec(substr($Ergebnis["Wert"], 64, 8)); //  RegisterAdresse 1046  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_unten_Sollstellung"] = hexdec(substr($Ergebnis["Wert"], 72, 8))/10; //  RegisterAdresse 1048  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_unten_Zustand"] = hexdec(substr($Ergebnis["Wert"], 80, 8)); //  RegisterAdresse 1050  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Stellmotor_unten_Iststellung"] = hexdec(substr($Ergebnis["Wert"], 88, 8))/10; //  RegisterAdresse 1052  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Kesselpumpe"] = hexdec(substr($Ergebnis["Wert"], 96, 8))/10; //  RegisterAdresse 1054  immer 2 Byte


  $RegisterAdresse = "1056"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0004"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1030] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Ausgang"]["Kesselpumpe_Anforderung"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1056  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Kesselpumpe_Ausgang"] = hexdec(substr($Ergebnis["Wert"], 8, 8))/10; //  RegisterAdresse 1058  immer 2 Byte





  $RegisterAdresse = "1060"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1060] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Ausgang"]["Kesselpumpe_Zustand"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1060  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 8))/10; //  RegisterAdresse 1062  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer_Anforderung"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 1064  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer_soll_Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 8))/10; //  RegisterAdresse 1066  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer_Zustand"] = hexdec(substr($Ergebnis["Wert"], 32, 8)); //  RegisterAdresse 1068  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer_ist_Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1070  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Ruecklaufmischer_Position"] = hexdec(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1072  immer 2 Byte
  $aktuelleDaten["Ausgang"]["Waermetauscher_Reinigung"] = hexdec(substr($Ergebnis["Wert"], 56, 8)); //  RegisterAdresse 1074  immer 2 Byte
  $aktuelleDaten["Zaehler"]["Volllaststunden"] = hexdec(substr($Ergebnis["Wert"], 64, 8)); //  RegisterAdresse 1076  immer 2 Byte
  $aktuelleDaten["Zaehler"]["Laufzeit_Abgasgeblaese"] = hexdec(substr($Ergebnis["Wert"], 72, 8)); //  RegisterAdresse 1078  immer 2 Byte
  $aktuelleDaten["Zaehler"]["Volllaststunden_seit_Reinigung"] = hexdec(substr($Ergebnis["Wert"], 80, 8)); //  RegisterAdresse 1080  immer 2 Byte
  $aktuelleDaten["Zaehler"]["Volllaststunden_seit_Wartung"] = hexdec(substr($Ergebnis["Wert"], 88, 8)); //  RegisterAdresse 1082  immer 2 Byte
  $aktuelleDaten["Zaehler"]["Zaehler_Heizbetriebe"] = hexdec(substr($Ergebnis["Wert"], 96, 8)); //  RegisterAdresse 1084  immer 2 Byte


  $RegisterAdresse = "1086"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0004"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1086] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Kessel"]["Pelletsbrenner"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1086  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kesseltemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1088  immer 2 Byte




  $RegisterAdresse = "1090"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1090] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Kessel"]["Kessel_soll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 8))/10; //  RegisterAdresse 1090  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Anforderung_Leistung"] = hexdec(substr($Ergebnis["Wert"], 8, 8))/10; //  RegisterAdresse 1092  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Anforderung_Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 16, 8))/10; //  RegisterAdresse 1094  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Ruecklauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 8))/10; //  RegisterAdresse 1096  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Ruecklauf_soll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 32, 8))/10; //  RegisterAdresse 1098  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Ruecklauf_spreizung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1100  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Abgas"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1102  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kessel_Abgas_soll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 8))/10; //  RegisterAdresse 1104  immer 2 Byte
  if (strtoupper(substr($Ergebnis["Wert"], 64, 8)) == "7FFFFFFF") {
    $aktuelleDaten["Kessel"]["Kessel_Restsauerstoff"] = 0;
  } else {
    $aktuelleDaten["Kessel"]["Kessel_Restsauerstoff"] = hexdec(substr($Ergebnis["Wert"], 64, 8))/100; //  RegisterAdresse 1106  immer 2 Byte
  }
  $aktuelleDaten["Kessel"]["Kessel_Ruecklauf_O2_soll"] = hexdec(substr($Ergebnis["Wert"], 72, 8))/100; //  RegisterAdresse 1108  immer 2 Byte
  $aktuelleDaten["Twin_Eingang"]["Aschebox"] = hexdec(substr($Ergebnis["Wert"], 80, 8)); //  RegisterAdresse 1110  immer 2 Byte






  $RegisterAdresse = "1112"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1112] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Twin_Eingang"]["Rost_geschlossen"] = hexdec(substr($Ergebnis["Wert"], 0, 8)); //  RegisterAdresse 1112  immer 2 Byte
  $aktuelleDaten["Twin_Eingang"]["Glutbett"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1114  immer 2 Byte
  $aktuelleDaten["Twin_Eingang"]["Pelletsbehaelter"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 1116  immer 2 Byte
  if (strtoupper(substr($Ergebnis["Wert"], 24, 8)) == "7FFFFFFF") {
    $aktuelleDaten["Twin_Eingang"]["Restsauerstoff"] = 0;
  } else {
    $aktuelleDaten["Twin_Eingang"]["Restsauerstoff"] = hexdec(substr($Ergebnis["Wert"], 24, 8))/100; //  RegisterAdresse 1118  immer 2 Byte
  }
  $aktuelleDaten["Twin_Eingang"]["Kessel"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 32, 8))/10; //  RegisterAdresse 1120  immer 2 Byte
  $aktuelleDaten["Twin_Eingang"]["Ruecklauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1122  immer 2 Byte
  $aktuelleDaten["Twin_Eingang"]["Abgas"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1124  immer 2 Byte
  $aktuelleDaten["Twin_Ausgang"]["Stockerschnecke"] = hexdec(substr($Ergebnis["Wert"], 56, 8))/10; //  RegisterAdresse 1126  immer 2 Byte
  $aktuelleDaten["Twin_Ausgang"]["Entaschung"] = hexdec(substr($Ergebnis["Wert"], 64, 8))/10; //  RegisterAdresse 1128  immer 2 Byte
  $aktuelleDaten["Twin_Ausgang"]["Zuendung"] = hexdec(substr($Ergebnis["Wert"], 72, 8)); //  RegisterAdresse 1130  immer 2 Byte
  $aktuelleDaten["Twin_Ausgang"]["Saugturbine"] = hexdec(substr($Ergebnis["Wert"], 80, 8)); //  RegisterAdresse 1132  immer 2 Byte


  $RegisterAdresse = "1134"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0018"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1134] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Twin_Ausgang"]["Luftschieber"] = hexdec(substr($Ergebnis["Wert"], 0, 8))/10; //  RegisterAdresse 1134  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Volllaststunden"] = hexdec(substr($Ergebnis["Wert"], 8, 8)); //  RegisterAdresse 1136  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Gesamtverbrauch"] = hexdec(substr($Ergebnis["Wert"], 16, 8))/10; //  RegisterAdresse 1138  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Volllaststunden_seit_Reinigung"] = hexdec(substr($Ergebnis["Wert"], 24, 8)); //  RegisterAdresse 1140  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Volllaststunden_seit_Wartung"] = hexdec(substr($Ergebnis["Wert"], 32, 8)); //  RegisterAdresse 1142  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Inhalt_Pelletsbehaelter"] = hexdec(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1144  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Verbrauch_seit_Entaschung"] = hexdec(substr($Ergebnis["Wert"], 48, 8))/10; //  RegisterAdresse 1146  immer 2 Byte
  $aktuelleDaten["Twin_Zaehler"]["Verbrauch_seit_Aschebox_entleeren"] = hexdec(substr($Ergebnis["Wert"], 56, 8))/10; //  RegisterAdresse 1148  immer 2 Byte
  $aktuelleDaten["Puffer"]["Fuehler_1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 64, 8))/10; //  RegisterAdresse 1150  immer 2 Byte
  $aktuelleDaten["Puffer"]["Fuehler_2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 72, 8))/10; //  RegisterAdresse 1152  immer 2 Byte
  $aktuelleDaten["Puffer"]["Fuehler_3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 80, 8))/10; //  RegisterAdresse 1154  immer 2 Byte


  $RegisterAdresse = "1156"; // In Dezimal
  $FunktionsCode = "03"; // in HEX
  $RegisterAnzahl = "0012"; // in HEX
  $DatenTyp = "Hex"; // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("[1156] Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ", "!! ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Puffer"]["Aussentemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 8))/10; //  RegisterAdresse 1156  immer 2 Byte
  $aktuelleDaten["Puffer"]["Ladezustand"] = hexdec(substr($Ergebnis["Wert"], 8, 8))/10; //  RegisterAdresse 1158  immer 2 Byte
  $aktuelleDaten["Puffer"]["Verbraucher"] = hexdec(substr($Ergebnis["Wert"], 16, 8)); //  RegisterAdresse 1160  immer 2 Byte
  $aktuelleDaten["Heizkoerper"]["Vorlauf"] = hexdec(substr($Ergebnis["Wert"], 24, 8))/10; //  RegisterAdresse 1162  immer 2 Byte
  $aktuelleDaten["Heizkoerper"]["Heizkreis"] = hexdec(substr($Ergebnis["Wert"], 32, 8)); //  RegisterAdresse 1164  immer 2 Byte
  $aktuelleDaten["Lager"]["Vorrat"] = hexdec(substr($Ergebnis["Wert"], 40, 8))/10; //  RegisterAdresse 1166  immer 2 Byte
  $aktuelleDaten["FWM"]["Durchfluss"] = hexdec(substr($Ergebnis["Wert"], 48, 8))/1000; //  RegisterAdresse 1168  immer 2 Byte
  $aktuelleDaten["Twin"]["Pellet_Brenner"] = hexdec(substr($Ergebnis["Wert"], 56, 8)); //  RegisterAdresse 1170  immer 2 Byte
  $aktuelleDaten["Kessel"]["Kesselstatus"] = hexdec(substr($Ergebnis["Wert"], 64, 8)); //  RegisterAdresse 1172  immer 2 Byte

  $funktionen->log_schreiben("Pellet Brenner: ".hexdec(substr($Ergebnis["Wert"], 56, 8)), "   ", 7);
  $funktionen->log_schreiben($Ergebnis["Wert"], "   ", 10);


  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "ETA SH-Twin";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2026.06") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/eta_modbus_math.php")) {
    include 'eta_modbus_math.php'; // Falls etwas neu berechnet werden muss.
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
if (isset($aktuelleDaten["Puffer"]["Verbraucher"])) {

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
$funktionen->log_schreiben("--------------------  Stop   eta_modbus.php   ----------------- ", "|--", 6);
return;
?>

