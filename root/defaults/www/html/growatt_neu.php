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
//  Es dient dem Auslesen des Wechselrichters Growatt über eine RS485
//  Schnittstelle mit USB Adapter. Protokoll Version 1  V3.05  und  2   V1.05
//  Version 1 + 2 ohne Batterieanschluss
//  Version 3 mit Batterieanschluss
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
*****************************************************************************/
$path_parts = pathinfo( $argv[0] );
$Pfad = $path_parts['dirname'];
if (!is_file( $Pfad."/1.user.config.php" )) {
  // Handelt es sich um ein Multi Regler System?
  require ($Pfad."/user.config.php");
}
require_once ($Pfad."/phpinc/funktionen.inc.php");
if (!isset($funktionen)) {
  $funktionen = new funktionen( );
}
// Im Fall, dass man die Device manuell eingeben muss
if (isset($USBDevice) and !empty($USBDevice)) {
  $USBRegler = $USBDevice;
}
$Tracelevel = 7; //  1 bis 10  10 = Debug
$Timer = 300000; // Größer wählen, wenn Lesefehler auftreten.
$RemoteDaten = true;
$Start = time( ); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 108] -----   Start  growatt_neu.php  -- [".$Dateidatum."] ---", "|--", 6);
$funktionen->log_schreiben( "Zentraler Timestamp: ".$zentralerTimestamp, "   ", 8 );
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale( LC_TIME, "de_DE.utf8" );
if (!is_file( $Pfad."/1.user.config.php" )) {
  if ((int) substr( trim( $FreierSpeicher ), 0, - 1 ) < 6) {
    // Minimum von 6 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben( substr( trim( $FreierSpeicher ), 0, - 1 )." GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2 );
    $funktionen->log_schreiben( "Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2 );
  }
}

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

if (empty($WR_Adresse)) {
  $WR_ID = "01";
}
elseif (strlen( $WR_Adresse ) == 1) {
  $WR_ID = str_pad( dechex( $WR_Adresse ), 2, "0", STR_PAD_LEFT );
}
else {
  $WR_ID = str_pad( dechex( substr( $WR_Adresse, - 2 )), 2, "0", STR_PAD_LEFT );
}
$funktionen->log_schreiben( "WR_ID: ".$WR_ID, "+  ", 8 );
if ($HF2211) {
  // HF2211 WLAN Gateway wird benutzt (Noch nicht getestet 8.4.2021)
  $USB1 = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 ); // 5 Sekunden Timeout
  if ($USB1 === false) {
    $funktionen->log_schreiben( "Kein Kontakt zum Wechselrichter ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
    $funktionen->log_schreiben( "Exit.... ", "XX ", 3 );
    goto Ausgang;
  }
  $funktionen->log_schreiben( "IP: ".$WR_IP." Port: ".$WR_Port, "   ", 7 );
}
else {
  $USB1 = $funktionen->openUSB( $USBRegler );
  if (!is_resource( $USB1 )) {
    $funktionen->log_schreiben( "USB Port kann nicht geöffnet werden. [1]", "XX ", 7 );
    $funktionen->log_schreiben( "Exit.... ", "XX ", 7 );
    goto Ausgang;
  }
  $funktionen->log_schreiben( "USB Port: ".$USBRegler, "   ", 7 );
}

/************************************************************************************
//  Sollen Befehle an den Wechselrichter gesendet werden?
//  Start "Befehl senden". Funktioniert nur mit RS485 Schnittstelle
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
    //  QPI ist nur zum Testen ...
    //  Siehe Dokument:  Befehle_senden.pdf
    **************************************************************************/
    if (file_exists( $Pfad."/befehle.ini.php" )) {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist vorhanden----", "|- ", 9 );
      $INI_File = parse_ini_file( $Pfad.'/befehle.ini.php', true );
      $Regler48 = $INI_File["Regler48"];
      $funktionen->log_schreiben( "Befehlsliste: ".print_r( $Regler48, 1 ), "|- ", 10 );
      foreach ($Regler48 as $Template) {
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
    //  Gültiger Befehl ist z.B. 2_1
    //  Damit wird das Register 0002 mit dem Wert 0001 beschrieben.
    *************************************************************************/
    $Wert = false;
    $Antwort = "";
    if (strlen( $Befehle[$i] ) > 2) {
      $Teile = explode( "_", $Befehle[$i] );
      $RegWert = str_pad( dechex( $Teile[1] ), 4, "0", STR_PAD_LEFT );
      $Befehl["DeviceID"] = $WR_ID;
      $Befehl["BefehlFunctionCode"] = "10";
      $Befehl["RegisterAddress"] = str_pad( dechex( $Teile[0] ), 4, "0", STR_PAD_LEFT );
      $Befehl["RegisterCount"] = "0001";
      $Befehl["Befehl"] = $RegWert;
      $funktionen->log_schreiben( "Befehl: ".print_r( $Befehl, 1 ), "    ", 8 );
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      if ($rc["ok"] == true) {
        $wert = true;
        $funktionen->log_schreiben( "Befehlsausführung war erfolgreich.", "   ", 7 );
        $funktionen->log_schreiben( "Register ".hexdec( $Befehl["RegisterAddress"] )." Wert: ".$Befehl["Befehl"], "   ", 2 );
      }
      else {
        $Wert = false;
        $funktionen->log_schreiben( "Befehlsausführung war nicht erfolgreich! ", "XX ", 2 );
        $funktionen->log_schreiben( "Register ".hexdec( $Befehl["RegisterAddress"] )." Wert: ".$Befehl["Befehl"], "XX ", 2 );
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
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 9 );

  // Dummy Variablen
  $aktuelleDaten["Summen"]["EntladenGesamt"] = 0;
  $aktuelleDaten["Summen"]["GeladenGesamt"] = 0;
  $aktuelleDaten["Service"]["Inverter_Status"] = 0;

  /****************************************************************************
  //  Ab hier wird der Regler ausgelesen.
  //
  //  MODBUS RTU Protokoll
  //  Protokoll Serie
  //  1   Allgemeine Serie
  //  2   MAX Serie
  //  3   SPA und SPH Serie
  //  4   SPF Serie  5000 / 6000
  //
  //  Register 73/88 = Protokollversion?    Modbus Version  105 / 305
  //  Holding Register         Holding Register          Holding Register
  //  Holding Register         Holding Register          Holding Register
  ****************************************************************************/
  // Holding Register  Befehl 03
  // Holding Register  Befehl 03
  $Befehl["DeviceID"] = $WR_ID;
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "0009"; // Dezimal 9
  $Befehl["RegisterCount"] = "0003";
  $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
  if ($rc === false or $rc["ok"] == false) {
    $funktionen->log_schreiben( "Keine Antwort vom Wechselrichter. Zu dunkel?", "   ", 7 );
    goto Ausgang;
  }
  $aktuelleDaten["Firmware"] = trim( $funktionen->Hex2String( $rc["data"] ), "\0" );
  $funktionen->log_schreiben( "Firmware: ".print_r( $rc, 1 ), "   ", 9 );
  if (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "DK") {
    $aktuelleDaten["Protokollversion"] = 1;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 4 )) == "DHAA") {
    $aktuelleDaten["Protokollversion"] = 1;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "G.") {
    $aktuelleDaten["Protokollversion"] = 1;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "AL") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "GH") {
    $aktuelleDaten["Protokollversion"] = 2;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "DH") {
    $aktuelleDaten["Protokollversion"] = 2;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "DL") {
    $aktuelleDaten["Protokollversion"] = 2;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 5 )) == "DN1.0") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "DN") {
    $aktuelleDaten["Protokollversion"] = 2;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "RA") {
    $aktuelleDaten["Protokollversion"] = 3; // SPH Modelle
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "TJ") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "YA") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "YH") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "AK") {
    $aktuelleDaten["Protokollversion"] = 3;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "040") {
    $aktuelleDaten["Protokollversion"] = 4; //SPF Modelle
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "067") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "001") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "095") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "100") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 3 )) == "113") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  elseif (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "EA") {
    $aktuelleDaten["Protokollversion"] = 4;
  }
  else {
    $funktionen->log_schreiben( "Modell: ".$aktuelleDaten["Firmware"], "   ", 2 );
    $funktionen->log_schreiben( "Diese Firmware Version ist noch nicht bekannt. Bitte melden: hilfe@solaranzeige.de", "   ", 2 );
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Firmware.Text"] = $aktuelleDaten["Firmware"];
  $funktionen->log_schreiben( "Protokoll Version: ".$aktuelleDaten["Protokollversion"], "   ", 7 );
  //
  if ($aktuelleDaten["Protokollversion"] != 4) {
    $Befehl["RegisterAddress"] = "002C";   //   Dezimal 44
    $Befehl["RegisterCount"] = "0004";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["Service"]["AnzahlStrings"] = hexdec(substr( ($rc["data"]), 0, 2 ));
    $aktuelleDaten["Service"]["AnzahlPhasen"] = hexdec(substr( ($rc["data"]), 2, 2 ));
    $funktionen->log_schreiben( "Debug: ".print_r( $rc, 1 ), "   ", 10 );
    // Input Register  Befehl 04      Input Register        Input Register
    // Input Register  Befehl 04      Input Register        Input Register
    // -----------------
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterAddress"] = "0000"; // Dezimal 0
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["Service"]["Status"] = $rc["data"] + 0;
    if ($aktuelleDaten["Service"]["Status"] == 3) {
      $funktionen->log_schreiben( "Fehlermeldung. Zu dunkel?", "   ", 5 );
      goto Ausgang;
    }
    elseif ($aktuelleDaten["Service"]["Status"] == 0) {
      $funktionen->log_schreiben( "Es ist zu dunkel. Wechselrichter im Schlafmodus.", "   ", 5 );
      goto Ausgang;
    }
    elseif ($rc["ok"] == false) {
      $funktionen->log_schreiben( "Keine Antwort vom Wechselrichter. Zu dunkel?", "   ", 5 );
      goto Ausgang;
    }
    $Befehl["RegisterAddress"] = "0001"; // Dezimal 1
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["Leistung"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "0003"; // Dezimal 3
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String1_Spannung"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "0004"; // Dezimal 4
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String1_Strom"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "0005"; // Dezimal 5
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String1_Leistung"] = hexdec( $rc["data"] ) / 10;
    // --------------------------------------------------------
    $Befehl["RegisterAddress"] = "0007"; // Dezimal 7
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String2_Spannung"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "0008"; // Dezimal 8
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String2_Strom"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "0009"; // Dezimal 9
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["PV"]["String2_Leistung"] = hexdec( $rc["data"] ) / 10;
    // --------------------------------------------------------
    $Befehl["RegisterAddress"] = "0076"; // Dezimal 118
    $Befehl["RegisterCount"] = "0004";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
    $aktuelleDaten["Service"]["InverterModell"] = $rc["data"];
    //
    if ($aktuelleDaten["Protokollversion"] == 1) {
      /******************************************************************
      // Growatt PV Inverter Modbus RS485 RTU Protocol V3.05 (25.4.2013)
      ******************************************************************/
      $Befehl["RegisterAddress"] = "000B"; // Dezimal 11
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs( $rc["data"] ) / 10;
      $funktionen->log_schreiben( "AC_Leistung: ".print_r( $rc, 1 ), "   ", 8 );
      if ($aktuelleDaten["AC"]["Leistung"] < 0) {
        $aktuelleDaten["AC"]["Leistung"] = 0;
      }
      $Befehl["RegisterAddress"] = "000D"; // Dezimal 13
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Frequenz"] = hexdec( $rc["data"] ) / 100;
      $Befehl["RegisterAddress"] = "000E"; // Dezimal 14
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "000F"; // Dezimal 15
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0010"; // Dezimal 16
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0012"; // Dezimal 18
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0013"; // Dezimal 19
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0014"; // Dezimal 20
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0016"; // Dezimal 22
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0017"; // Dezimal 23
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0018"; // Dezimal 24
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "001A"; // Dezimal 26
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Wh_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "001C"; // Dezimal 28
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Wh_Gesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0020"; // Dezimal 32
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["Temperatur"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0028"; // Dezimal 40
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["FehlerCode"] = hexdec($rc["data"]);
      $Befehl["RegisterAddress"] = "0040"; // Dezimal 64
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["Warnungen"] = $rc["data"];
    }
    //  SPH Modelle
    if ($aktuelleDaten["Protokollversion"] == 2 or $aktuelleDaten["Protokollversion"] == 3) {
      /*****************************************************************
      // Growatt Inverter Modbus RTU Protocol_II  V1.05  (9.4.2018)
      *****************************************************************/
      $Befehl["RegisterAddress"] = "0023"; // Dezimal 35
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs( $rc["data"] ) / 10;
      $funktionen->log_schreiben( "AC_Leistung: ".print_r( $rc, 1 ), "   ", 9 );
      $funktionen->log_schreiben( "AC_Leistung: ".$aktuelleDaten["AC"]["Leistung"], "   ", 8 );
      if ($aktuelleDaten["AC"]["Leistung"] < 0) {
        $aktuelleDaten["AC"]["Leistung"] = 0;
      }
      $Befehl["RegisterAddress"] = "0025"; // Dezimal 37
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Frequenz"] = hexdec( $rc["data"] ) / 100;
      $Befehl["RegisterAddress"] = "0026"; // Dezimal 38
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0027"; // Dezimal 39
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0028"; // Dezimal 40
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_R"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "002A"; // Dezimal 42
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "002B"; // Dezimal 43
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "002C"; // Dezimal 44
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_S"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "002E"; // Dezimal 46
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Spannung_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "002F"; // Dezimal 47
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Strom_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0030"; // Dezimal 48
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["AC"]["Leistung_T"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0035"; // Dezimal 53
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Wh_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0037"; // Dezimal 55
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Wh_Gesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "005D"; // Dezimal 93
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      if (strtoupper( substr( $aktuelleDaten["Firmware"], 0, 2 )) == "DK") {
        $aktuelleDaten["Service"]["Temperatur"] = hexdec( $rc["data"] ) / 100;
      }
      else {
        $aktuelleDaten["Service"]["Temperatur"] = hexdec( $rc["data"] ) / 10;
      }
      $Befehl["RegisterAddress"] = "0068"; // Dezimal 104
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["DeratingMode"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "0069"; // Dezimal 105
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["FehlerCode"] = hexdec($rc["data"]);
      $Befehl["RegisterAddress"] = "006E"; // Dezimal 110
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["Warnungen"] = $rc["data"];
      $Befehl["RegisterAddress"] = "0420"; // Dezimal   1056
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["GeladenHeute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "041C"; // Dezimal   1052
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladenHeute"] = hexdec( $rc["data"] ) * 100;
    }
    //
    /***********************************************************************
    //
    //  Protokoll Version 3   Protokoll Version 3   Protokoll Version 3
    //  Protokoll Version 3   Protokoll Version 3   Protokoll Version 3
    //  Version 1.20
    //  Input Register        Input Registern        Input Register
    //  Input Register        Input Registern        Input Register
    ***********************************************************************/
    if ($aktuelleDaten["Protokollversion"] == 3) {
      // Growatt Inverter Modbus RTU Protocol  V1.20  (28.4.2020)
      $Befehl["RegisterAddress"] = "003B"; // Dezimal   59 PV1 Energie Heute
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["PV1_Leistung_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "003D"; // Dezimal   61 PV1 Energie Total
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["PV1_Leistung_Gesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "003F"; // Dezimal   63 PV2 Energie Heute
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["PV2_Leistung_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0041"; // Dezimal   65 PV2 Energie Total
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["PV2_Leistung_Gesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "03E8"; // Dezimal   1000 System Work Mode
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["SystemWorkMode"] = $rc["data"];
      $Befehl["RegisterAddress"] = "03F1"; // Dezimal   1009
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladeLeistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "03F3"; // Dezimal   1011
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["LadeLeistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "03F5"; // Dezimal   1013 Battery voltage
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["Batteriespannung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "03F6"; // Dezimal   1014 SoC
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["SOC"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "03FD"; // Dezimal   1021
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Gesamtverbrauch"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0405"; // Dezimal   1029
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Gesamteinspeisung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "040D"; // Dezimal   1037
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["LoadLeistungGesamt"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0414"; // Dezimal   1044
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Energieerzeugung_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0416"; // Dezimal   1046
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["EnergieerzeugungGesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0418"; // Dezimal   1048
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Energieeinspeisung_Heute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "041A"; // Dezimal   1050
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["EnergieeinspeisungGesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "041E"; // Dezimal   1054
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladenGesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0422"; // Dezimal   1058
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["GeladenGesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0424"; // Dezimal   1060
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Local_load_energy_today"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0426"; // Dezimal   1062
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Summen"]["Local_load_energy_total"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "043B"; // Dezimal   1083
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_Status"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "043D"; // Dezimal   1085
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_ErrorCode"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "043E"; // Dezimal   1086
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_SOC"] = hexdec( $rc["data"] );
      $aktuelleDaten["Batterie"]["SOC"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "043F"; // Dezimal   1087
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_Spannung"] = (hexdec( $rc["data"] ) / 100);
      $aktuelleDaten["Batterie"]["Batteriespannung"] = (hexdec( $rc["data"] ) / 100);
      $Befehl["RegisterAddress"] = "0440"; // Dezimal   1088
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_Strom"] = ($funktionen->hexdecs( $rc["data"] ) / 100);
      $Befehl["RegisterAddress"] = "0441"; // Dezimal   1089
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_Temperatur"] = (hexdec( $rc["data"] ) / 10);
      $Befehl["RegisterAddress"] = "0448"; // Dezimal   1096
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["BMS_SOH"] = hexdec( $rc["data"] );
      $Befehl["RegisterAddress"] = "0454"; // Dezimal   1108
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      if (hexdec( $rc["data"] ) > 0) {
      // if (1==1) {
        $aktuelleDaten["Batterie"]["Zellenspannung1"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0455"; // Dezimal   1109
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung2"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0456"; // Dezimal   1110
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung3"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0457"; // Dezimal   1111
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung4"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0458"; // Dezimal   1112
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung5"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0459"; // Dezimal   1113
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung6"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045A"; // Dezimal   1114
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung7"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045B"; // Dezimal   1115
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung8"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045C"; // Dezimal   1116
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung9"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045D"; // Dezimal   1117
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung10"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045E"; // Dezimal   1118
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung11"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "045F"; // Dezimal   1119
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung12"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0460"; // Dezimal   1120
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung13"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0461"; // Dezimal   1121
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung14"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0462"; // Dezimal   1122
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung15"] = hexdec( $rc["data"] ) / 1000;
        $Befehl["RegisterAddress"] = "0463"; // Dezimal   1123
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["Zellenspannung16"] = hexdec( $rc["data"] ) / 1000;
      }
      //  Input Register        Input Registern        Input Register
      //  Input Register        Input Registern        Input Register
      $Befehl["RegisterAddress"] = "0BB8"; // Dezimal   3000
      $Befehl["RegisterCount"] = "0001";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Service"]["InverterStatus"] = $rc["data"];
      $Befehl["RegisterAddress"] = "0BBD"; // Dezimal 3005
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["String1_Leistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0BC1"; // Dezimal 3009
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["String2_Leistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0BC5"; // Dezimal 3013
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["String3_Leistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0BC9"; // Dezimal 3017
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["PV"]["String4_Leistung"] = hexdec( $rc["data"] ) / 10;
      if ($aktuelleDaten["Batterie"]["BMS_Status"] == 0) {
        $funktionen->log_schreiben( "BMS Status: ".$aktuelleDaten["Batterie"]["BMS_Status"], "   ", 7 );
        $Befehl["BefehlFunctionCode"] = "04";
        $Befehl["RegisterAddress"] = "0C8C"; // Dezimal   3212
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_Status"] = hexdec( $rc["data"] );
        $Befehl["RegisterAddress"] = "0C8D"; // Dezimal   3213
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_ErrorCode"] = hexdec( $rc["data"] );
        $Befehl["RegisterAddress"] = "0C8F"; // Dezimal   3215
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_SOC"] = hexdec( $rc["data"] );
        $aktuelleDaten["Batterie"]["SOC"] = hexdec( $rc["data"] );
        $Befehl["RegisterAddress"] = "0C90"; // Dezimal   3216
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_Spannung"] = (hexdec( $rc["data"] ) / 100);
        $aktuelleDaten["Batterie"]["Batteriespannung"] = (hexdec( $rc["data"] ) / 100);
        $Befehl["RegisterAddress"] = "0C91"; // Dezimal   3217
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_Strom"] = ($funktionen->hexdecs( $rc["data"] ) / 100);
        $Befehl["RegisterAddress"] = "0C92"; // Dezimal   3218
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_Temperatur"] = (hexdec( $rc["data"] ) / 10);
        $Befehl["RegisterAddress"] = "0C96"; // Dezimal   3222
        $Befehl["RegisterCount"] = "0001";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Batterie"]["BMS_SOH"] = hexdec( $rc["data"] );
      }
      $Befehl["RegisterAddress"] = "0C6A"; // Dezimal   3178
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladeLeistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0C6C"; // Dezimal   3180
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["LadeLeistung"] = hexdec( $rc["data"] ) / 10;
      $Befehl["RegisterAddress"] = "0C35"; // Dezimal   3125
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladenHeute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0C37"; // Dezimal   3127
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["EntladenGesamt"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0C39"; // Dezimal   3129
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["GeladenHeute"] = hexdec( $rc["data"] ) * 100;
      $Befehl["RegisterAddress"] = "0C3B"; // Dezimal   3131
      $Befehl["RegisterCount"] = "0002";
      $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
      $aktuelleDaten["Batterie"]["GeladenGesamt"] = hexdec( $rc["data"] ) * 100;

        /***********************************
        // ausgeschaltet 22.12.2025
        //
        $Befehl["RegisterAddress"] = "0BE1"; // Dezimal   3041
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Gesamtverbrauch"] = hexdec( $rc["data"] ) / 10;
        $Befehl["RegisterAddress"] = "0BE3"; // Dezimal   3043
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Gesamteinspeisung"] = hexdec( $rc["data"] ) / 10;
        $Befehl["RegisterAddress"] = "0BE5"; // Dezimal   3045
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["LoadLeistungGesamt"] = hexdec( $rc["data"] ) / 10;
        $Befehl["RegisterAddress"] = "0BE9"; // Dezimal   3049
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Energieerzeugung_Heute"] = hexdec( $rc["data"] ) * 100;
        $Befehl["RegisterAddress"] = "0BEB"; // Dezimal   3051
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["EnergieerzeugungGesamt"] = hexdec( $rc["data"] ) * 100;
        $Befehl["RegisterAddress"] = "0BFF"; // Dezimal   3071
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Energieeinspeisung_Heute"] = hexdec( $rc["data"] ) * 100;
        $Befehl["RegisterAddress"] = "0C01"; // Dezimal   3073
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["EnergieeinspeisungGesamt"] = hexdec( $rc["data"] ) * 100;
        $Befehl["RegisterAddress"] = "0C03"; // Dezimal   3075
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Local_load_energy_today"] = hexdec( $rc["data"] ) * 100;
        $Befehl["RegisterAddress"] = "0C05"; // Dezimal   3077
        $Befehl["RegisterCount"] = "0002";
        $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl );
        $aktuelleDaten["Summen"]["Local_load_energy_total"] = hexdec( $rc["data"] ) * 100;
        ************************/
    }
  }
  //
  /***********************************************************************
  //
  //  Protokoll Version 4   Protokoll Version 4   Protokoll Version 4
  //  Protokoll Version 4   Protokoll Version 4   Protokoll Version 4
  //  V0.11      5000/6000 SPF
  //  Holding Register         Holding Register          Holding Register
  ***********************************************************************/
  if ($aktuelleDaten["Protokollversion"] == 4) {
    //  SPF Modelle
    //  Holding Register
    $Befehl["BefehlFunctionCode"] = "03";
    $Befehl["RegisterAddress"] = "0000"; // Dezimal 0
    $Befehl["RegisterCount"] = "0028";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl, $Timer );
    $aktuelleDaten["Service"]["Standby"] = substr( $rc["data"], 2, 2 );
    $funktionen->log_schreiben( "Raw Data: ".substr( $rc["data"], 0 ), "   ", 9 );
    $aktuelleDaten["Service"]["AC_output"] = substr( $rc["data"], 0, 2 );
    $aktuelleDaten["Service"]["OutputConfig"] = hexdec( substr( $rc["data"], 4, 4 ));
    $aktuelleDaten["Service"]["ChargeConfig"] = hexdec( substr( $rc["data"], 8, 4 ));
    // 03 - 12
    // 04 - 16
    // 05 - 20
    // 06 - 24
    $aktuelleDaten["Service"]["PVModel"] = hexdec( substr( $rc["data"], 28, 4 ));
    $aktuelleDaten["Service"]["ACInModel"] = hexdec( substr( $rc["data"], 32, 4 ));
    $aktuelleDaten["Service"]["FwVersion"] = $funktionen->hex2string( substr( $rc["data"], 36, 12 ));
    // 12 - 48
    // 13 - 52
    // 14 - 56
    // 15 - 60
    // 16 - 64
    // 17 - 68
    $aktuelleDaten["Service"]["OutputVoltType"] = hexdec( substr( $rc["data"], 72, 4 ));
    $aktuelleDaten["Service"]["OutputFreqType"] = hexdec( substr( $rc["data"], 76, 4 ));
    // 20 - 80
    // 21 - 84
    // 22 - 88
    $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->hex2string( substr( $rc["data"], 92, 20 ));
    // 28 - 112
    // 29 - 116
    // 30 - 120
    // 31 - 124
    // 32 - 128
    // 33 - 132
    $aktuelleDaten["Service"]["MaxChargeCurrent"] = hexdec( substr( $rc["data"], 136, 4 ));
    $aktuelleDaten["Service"]["BulkChargeVolt"] = hexdec( substr( $rc["data"], 140, 4 )) / 10;
    $aktuelleDaten["Service"]["FloatChargeVolt"] = hexdec( substr( $rc["data"], 144, 4 )) / 10;
    $aktuelleDaten["Service"]["BatLowUtiVolt"] = hexdec( substr( $rc["data"], 148, 4 )) / 10;
    $aktuelleDaten["Service"]["FloatChargCurrent"] = hexdec( substr( $rc["data"], 152, 4 )) / 10;
    $aktuelleDaten["Service"]["BatteryType"] = hexdec( substr( $rc["data"], 156, 4 ));


    /*******************************************************************************
    //  Input Register
    //  Input Register
    *******************************************************************************/
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterAddress"] = "0000"; // Dezimal 0
    $Befehl["RegisterCount"] = "0053";
    $rc = $funktionen->phocos_pv18_auslesen( $USB1, $Befehl, $Timer );
    $funktionen->log_schreiben( $rc["data"], "   ", 9 );
    $aktuelleDaten["Service"]["Status"] = hexdec( substr( $rc["data"], 0, 4 ));
    $aktuelleDaten["PV"]["String1_Spannung"] = hexdec( substr( $rc["data"], 4, 4 )) / 10;
    $aktuelleDaten["PV"]["String2_Spannung"] = hexdec( substr( $rc["data"], 8, 4 )) / 10;
    $aktuelleDaten["PV"]["String1_Leistung"] = hexdec( substr( $rc["data"], 12, 8 )) / 10;
    $aktuelleDaten["PV"]["String2_Leistung"] = hexdec( substr( $rc["data"], 20, 8 )) / 10;
    $aktuelleDaten["PV"]["Buck1_Strom"] = hexdec( substr( $rc["data"], 28, 4 )) / 10;
    $aktuelleDaten["PV"]["Buck2_Strom"] = hexdec( substr( $rc["data"], 32, 4 )) / 10;
    if ($aktuelleDaten["PV"]["String1_Leistung"] > 0 and $aktuelleDaten["PV"]["String1_Spannung"] > 0) {
      $aktuelleDaten["PV"]["String1_Strom"] = round( ($aktuelleDaten["PV"]["String1_Leistung"] / $aktuelleDaten["PV"]["String1_Spannung"]), 2 );
    }
    else {
      $aktuelleDaten["PV"]["String1_Strom"] = 0;
    }
    if ($aktuelleDaten["PV"]["String2_Leistung"] > 0) {
      $aktuelleDaten["PV"]["String2_Strom"] = round( ($aktuelleDaten["PV"]["String2_Leistung"] / $aktuelleDaten["PV"]["String2_Spannung"]), 2 );
    }
    else {
      $aktuelleDaten["PV"]["String2_Strom"] = 0;
    }
    $aktuelleDaten["AC"]["Leistung"] = hexdec( substr( $rc["data"], 36, 8 )) / 10;
    $aktuelleDaten["AC"]["Scheinleistung"] = hexdec( substr( $rc["data"], 44, 8 )) / 10;
    $aktuelleDaten["AC"]["Ladeleistung"] = hexdec( substr( $rc["data"], 52, 8 )) / 10;
    $aktuelleDaten["Batterie"]["Spannung"] = hexdec( substr( $rc["data"], 68, 4 )) / 100;
    $aktuelleDaten["Batterie"]["SOC"] = hexdec( substr( $rc["data"], 72, 4 ));
    // 76
    $aktuelleDaten["AC"]["Eingangsspannung"] = hexdec( substr( $rc["data"], 80, 4 )) / 10;
    $aktuelleDaten["AC"]["Eingangsfrequenz"] = hexdec( substr( $rc["data"], 84, 4 )) / 100;
    $aktuelleDaten["AC"]["Spannung"] = hexdec( substr( $rc["data"], 88, 4 )) / 10;
    $aktuelleDaten["AC"]["Frequenz"] = hexdec( substr( $rc["data"], 92, 4 )) / 100;
    $aktuelleDaten["Batterie"]["DC_Spannung"] = $funktionen->hexdecs( substr( $rc["data"], 96, 4 )) / 10;
    $aktuelleDaten["Service"]["Temperatur"] = hexdec( substr( $rc["data"], 100, 4 )) / 10;
    $aktuelleDaten["Batterie"]["DC_DC_Temperatur"] = hexdec( substr( $rc["data"], 104, 4 )) / 10;
    $aktuelleDaten["AC"]["Ausgangslast_Prozent"] = hexdec( substr( $rc["data"], 108, 4 )) / 10;
    $aktuelleDaten["Batterie"]["DSP_Port_Spannung"] = hexdec( substr( $rc["data"], 112, 4 )) / 100;
    $aktuelleDaten["Batterie"]["DSP_Bus_Spannung"] = hexdec( substr( $rc["data"], 116, 4 )) / 100;
    $aktuelleDaten["AC"]["Strom"] = hexdec( substr( $rc["data"], 136, 4 )) / 10;
    $aktuelleDaten["AC"]["Inverterstrom"] = hexdec( substr( $rc["data"], 140, 4 )) / 10;
    $aktuelleDaten["AC"]["Eingangsleistung"] = hexdec( substr( $rc["data"], 144, 8 )) / 10;
    $aktuelleDaten["AC"]["Eingangsscheinleistung"] = hexdec( substr( $rc["data"], 152, 8 )) / 10;
    $aktuelleDaten["Service"]["FehlerCodeBit.Text"] = $funktionen->d2b( substr( $rc["data"], 160, 4 ));
    $aktuelleDaten["Service"]["WarnungenBit.Text"] = $funktionen->d2b( substr( $rc["data"], 164, 4 ));
    $aktuelleDaten["Service"]["FehlerCode"] = hexdec( substr( $rc["data"], 168, 4 ));
    $aktuelleDaten["Service"]["Warnungen"] = hexdec( substr( $rc["data"], 172, 4 ));
    $aktuelleDaten["Service"]["Mode"] = hexdec( substr( $rc["data"], 184, 4 ));
    $aktuelleDaten["PV"]["PV1_Leistung_Heute"] = hexdec( substr( $rc["data"], 192, 8 )) * 100;
    $aktuelleDaten["PV"]["PV1_Leistung_Gesamt"] = hexdec( substr( $rc["data"], 200, 8 )) * 100;
    $aktuelleDaten["PV"]["PV2_Leistung_Heute"] = hexdec( substr( $rc["data"], 208, 8 )) * 100;
    $aktuelleDaten["PV"]["PV2_Leistung_Gesamt"] = hexdec( substr( $rc["data"], 216, 8 )) * 100;
    $aktuelleDaten["AC"]["LadeenergieHeute"] = hexdec( substr( $rc["data"], 224, 8 )) * 100;
    $aktuelleDaten["AC"]["LadeenergieGesamt"] = hexdec( substr( $rc["data"], 232, 8 )) * 100;
    $aktuelleDaten["Batterie"]["EntladeenergieHeute"] = hexdec( substr( $rc["data"], 240, 8 )) * 100;
    $aktuelleDaten["Batterie"]["EntladeenergieGesamt"] = hexdec( substr( $rc["data"], 248, 8 )) * 100;
    $aktuelleDaten["AC"]["EntladeenergieHeute"] = hexdec( substr( $rc["data"], 256, 8 )) * 100;
    $aktuelleDaten["AC"]["EntladeenergieGesamt"] = hexdec( substr( $rc["data"], 264, 8 )) * 100;
    $aktuelleDaten["AC"]["Ladestrom"] = hexdec( substr( $rc["data"], 272, 4 )) / 10;
    $aktuelleDaten["AC"]["Entladeleistung"] = hexdec( substr( $rc["data"], 276, 8 )) / 10;
    $aktuelleDaten["Batterie"]["Entladeleistung"] = hexdec( substr( $rc["data"], 292, 8 )) / 10;
    $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs( substr( $rc["data"], 308, 8 )) / 10;
    $aktuelleDaten["Service"]["MPPT_Fan_Speed"] = hexdec( substr( $rc["data"], 324, 4 ));
    $aktuelleDaten["Service"]["Inv_Fan_Speed"] = hexdec( substr( $rc["data"], 328, 4 ));
    $aktuelleDaten["AC"]["Leistung"] = $aktuelleDaten["AC"]["Leistung"];
    $aktuelleDaten["PV"]["Leistung"] = ($aktuelleDaten["PV"]["String1_Leistung"] + $aktuelleDaten["PV"]["String2_Leistung"]);
    $aktuelleDaten["Summen"]["Wh_Heute"] = ($aktuelleDaten["PV"]["PV1_Leistung_Heute"] + $aktuelleDaten["PV"]["PV2_Leistung_Heute"]);
    $aktuelleDaten["Summen"]["Wh_Gesamt"] = ($aktuelleDaten["PV"]["PV1_Leistung_Gesamt"] + $aktuelleDaten["PV"]["PV2_Leistung_Gesamt"]);
    if ($aktuelleDaten["Batterie"]["Leistung"] > 0) {
      $aktuelleDaten["Batterie"]["Entladung"] = $aktuelleDaten["Batterie"]["Leistung"];
      $aktuelleDaten["Batterie"]["Ladung"] = 0;
    }
    else {
      $aktuelleDaten["Batterie"]["Ladung"] = abs( $aktuelleDaten["Batterie"]["Leistung"] );
      $aktuelleDaten["Batterie"]["Entladung"] = 0;
    }
    $aktuelleDaten["Summen"]["Netz_Bezug_Heute"] = ($aktuelleDaten["AC"]["LadeenergieHeute"] + $aktuelleDaten["AC"]["EntladeenergieHeute"]);
    $aktuelleDaten["Summen"]["Netz_Bezug_Gesamt"] = ($aktuelleDaten["AC"]["LadeenergieGesamt"] + $aktuelleDaten["AC"]["EntladeenergieGesamt"]);
  }
  $funktionen->log_schreiben( "Firmware: ".$aktuelleDaten["Info"]["Firmware.Text"]."  Warnungen: ".$aktuelleDaten["Service"]["Warnungen"], "   ", 6 );
  $funktionen->log_schreiben( "Auslesen des Gerätes beendet.", "   ", 7 );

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
  $aktuelleDaten["Info"]["Produkt.Text"] = "Growatt";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  /****************************************************************************
  //  Standard Daten für die HomeMatic Übertragung.
  ****************************************************************************/
  $aktuelleDaten["HM_Solarleistung"] = $aktuelleDaten["PV"]["Leistung"];
  $aktuelleDaten["HM_AC_Leistung"] = $aktuelleDaten["AC"]["Leistung"];
  // $aktuelleDaten["WattstundenGesamtHeute"] = 0;
  $aktuelleDaten["HM_Temperatur"] = $aktuelleDaten["Service"]["Temperatur"];

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/growatt_neu_math.php" )) {
    include 'growatt_neu_math.php'; // Falls etwas neu berechnet werden muss.
  }

  if (date("Y.W") <= "2025.52") {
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
  if ($MQTT and strtoupper( $MQTTAuswahl ) != "OPENWB") {
    $funktionen->log_schreiben( "MQTT Daten zum [ $MQTTBroker ] senden.", "   ", 1 );
    require ($Pfad."/mqtt_senden.php");
  }


  /****************************************************************************
  //  Zeit und Datum
  ****************************************************************************/
  //  Der Regler hat keine interne Uhr! Deshalb werden die Daten vom Raspberry benutzt.
  $aktuelleDaten["Statistik"]["Timestamp"] = time( );
  $aktuelleDaten["Statistik"]["Monat"] = date( "n" );
  $aktuelleDaten["Statistik"]["Woche"] = date( "W" );
  $aktuelleDaten["Statistik"]["Wochentag.Text"] = strftime( "%A", time( ));
  $aktuelleDaten["Statistik"]["Datum.Text"] = date( "d.m.Y" );
  $aktuelleDaten["Statistik"]["Uhrzeit.Text"] = date( "H:i:s" );
  $aktuelleDaten["Info"]["Datum.Text"] = date( "d.m.Y" );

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
      $rc = $funktionen->influx_remote_test( );
      if ($rc) {
        $rc = $funktionen->influx_remote( $aktuelleDaten );
        if ($rc) {
          $RemoteDaten = false;
        }
      }
      else {
        $RemoteDaten = false;
      }
    }
    if ($InfluxDB_local) {
      $rc = $funktionen->influx_local( $aktuelleDaten );
    }
  }
  else {
    $rc = $funktionen->influx_local( $aktuelleDaten );
  }
  if (is_file( $Pfad."/1.user.config.php" )) {
    // Ausgang Multi-Regler-Version
    $Zeitspanne = (9 - (time( ) - $Start));
    $funktionen->log_schreiben( "Multi-Regler-Ausgang. ".$Zeitspanne, "   ", 2 );
    if ($Zeitspanne > 0) {
      sleep( $Zeitspanne );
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
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
  }
  $i++;
} while (($Start + 54) > time( ));
if (isset($aktuelleDaten["Service"]["Temperatur"]) and isset($aktuelleDaten["Regler"])) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
  *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $funktionen->log_schreiben( "Daten werden zur HomeMatic übertragen...", "   ", 7 );
    require ($Pfad."/homematic.php");
  }
  $funktionen->log_schreiben( "OK. Datenübertragung erfolgreich.", "   ", 7 );
}
else {
  $funktionen->log_schreiben( "Keine gültigen Daten empfangen.", "!! ", 6 );
}

/**********/
Ausgang:

/*********************************************************************
//  Sollen Nachrichten an einen Messenger gesendet werden?
//  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
//  Gerät aktiviert sein.
*********************************************************************/
if (isset($Messenger) and $Messenger == true) {
  $funktionen->log_schreiben( "Nachrichten versenden...", "   ", 8 );
  require ($Pfad."/meldungen_senden.php");
}

if (is_resource($USB1)) {
  fclose($USB1);
}

$funktionen->log_schreiben( "----------------------   Stop   growatt_neu.php   --------------------- ", "|--", 6 );
return;
?>
