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
//  Es dient dem Auslesen des SolPlanet Wechselrichters mit MODBUS TCP
//  Schnittstelle.
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
***************************************************************************/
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
$Tracelevel = 10; //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Start = time( ); // Timestamp festhalten
$Timebase = 100000;
$funktionen->log_schreiben( "----------------------   Start  solplanet_wr.php   --------------------- ", "|--", 6 );
$funktionen->log_schreiben( "Zentraler Timestamp: ".$zentralerTimestamp, "   ", 8 );
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale( LC_TIME, "de_DE.utf8" );
if (!is_file( $Pfad."/1.user.config.php" )) {
  if ((int) substr( trim( $FreierSpeicher ), 0, - 1 ) < 4) {
    // Minimum von 4 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben( substr( trim( $FreierSpeicher ), 0, - 1 )." GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2 );
    $funktionen->log_schreiben( "Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2 );
  }
}
//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben( "Hardware Version: ".$Platine, "   ", 7 );


if (empty($WR_Adresse)) {
  $WR_ID = "01";
}
elseif (strlen( $WR_Adresse ) == 1) {
  $WR_ID = str_pad( dechex( $WR_Adresse ), 2, "0", STR_PAD_LEFT );
}
elseif (strlen( $WR_Adresse ) == 2) {
  $WR_ID = str_pad( dechex( substr( $WR_Adresse, - 2 )), 2, "0", STR_PAD_LEFT );
}
else {
  $WR_ID = dechex( $WR_Adresse );
}
$funktionen->log_schreiben( "IP: ".$WR_IP." Port: ".$WR_Port. " WR_ID: ".$WR_ID, "+  ", 7 );

$COM1 = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 );
if (!is_resource( $COM1 )) {
  $funktionen->log_schreiben( "Kein Kontakt zur Wallbox ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 3 );
  goto Ausgang;
}

/************************************************************************************
//  Sollen Befehle an die Wärmepumpe gesendet werden?
//  Alle Holding register können geändert werden.
************************************************************************************/
// Nach nicht implementiert
/***********************************************************************************/

$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 9 );

  /****************************************************************************
  //  Ab hier wird die Wärmepumpe ausgelesen.
  //  
  ****************************************************************************/

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "0001";         // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0010";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Temperaturen"]["Aussentemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],0,4))/10;	//  RegisterAdresse 1
  $aktuelleDaten["Temperaturen"]["Ruecklauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],4,4))/10;			//  RegisterAdresse 2
  $aktuelleDaten["Temperaturen"]["Warmwasser"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],8,4))/10;		//  RegisterAdresse 3
  $aktuelleDaten["Temperaturen"]["Vorlauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],16,4))/10;			//  RegisterAdresse 5
  $aktuelleDaten["Temperaturen"]["WaermequelleIn"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],20,4))/10;	//  RegisterAdresse 6
  $aktuelleDaten["Temperaturen"]["WaermequelleOut"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],24,4))/10;	//  RegisterAdresse 7
  $aktuelleDaten["Temperaturen"]["Heizkreis2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],32,4))/10;		//  RegisterAdresse 9
  $aktuelleDaten["Temperaturen"]["Heizkreis3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],36,4))/10;		//  RegisterAdresse 10
  $aktuelleDaten["Temperaturen"]["Raumtemperatur1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],40,4))/10;	//  RegisterAdresse 11
  $aktuelleDaten["Temperaturen"]["Raumtemperatur2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],44,4))/10;	//  RegisterAdresse 12
  $aktuelleDaten["Temperaturen"]["Raumfeuchte1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],48,4))/10;		//  RegisterAdresse 13
  $aktuelleDaten["Temperaturen"]["Raumfeuchte2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],52,4))/10;		//  RegisterAdresse 14

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "19";           // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0002";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Temperaturen"]["VorlaufKuehlen"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],0,4))/10;	//  RegisterAdresse 19
  $aktuelleDaten["Temperaturen"]["RueklaufKuehlen"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],4,4))/10;	//  RegisterAdresse 20

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "53";           // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0008";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Temperaturen"]["RuecklaufSoll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],0,4))/10;		//  RegisterAdresse 53
  $aktuelleDaten["Temperaturen"]["Heizkreis2Soll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],4,4))/10;	//  RegisterAdresse 54
  $aktuelleDaten["Temperaturen"]["Heizkreis3Soll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],8,4))/10;	//  RegisterAdresse 55
  $aktuelleDaten["Temperaturen"]["WarmwasserSoll"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],20,4))/10;	//  RegisterAdresse 58

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "0103";         // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0003";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Status"] = hexdec(substr($Ergebnis["Wert"],0,4));		//  RegisterAdresse 103
  $aktuelleDaten["Service"]["Sperre"] = hexdec(substr($Ergebnis["Wert"],4,4));		//  RegisterAdresse 104
  $aktuelleDaten["Service"]["Stoerung"] = hexdec(substr($Ergebnis["Wert"],8,4));	//  RegisterAdresse 105

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "5015";         // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0003";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Betriebsmodus"] = hexdec(substr($Ergebnis["Wert"],0,4));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "0071";         // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0009";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["Zusatzumwaelzpumpe"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],0,4));		//  RegisterAdresse 71
  $aktuelleDaten["Summen"]["Verdichter1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],4,4));			//  RegisterAdresse 72
  $aktuelleDaten["Summen"]["Verdichter2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],8,4));			//  RegisterAdresse 73
  $aktuelleDaten["Summen"]["Primaerpumpe"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],12,4));			//  RegisterAdresse 74
  $aktuelleDaten["Summen"]["HeizstabPuffer"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],16,4));		//  RegisterAdresse 75
  $aktuelleDaten["Summen"]["Heizungsumwaelzpumpe"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],20,4));	//  RegisterAdresse 76
  $aktuelleDaten["Summen"]["TWLadepumpe"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],24,4));			//  RegisterAdresse 77
  $aktuelleDaten["Summen"]["HeizstabTW"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],28,4));			//  RegisterAdresse 78
  $aktuelleDaten["Summen"]["Schwimmbadpumpe"] = $funktionen->hexdecs(substr($Ergebnis["Wert"],32,4));		//  RegisterAdresse 79

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "5096";         // In HEX
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0006";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $heizen1 = $funktionen->hexdecs(substr($Ergebnis["Wert"],0,4));		//  RegisterAdresse 5096
  $heizen2 = $funktionen->hexdecs(substr($Ergebnis["Wert"],4,4));		//  RegisterAdresse 5097
  $heizen3 = $funktionen->hexdecs(substr($Ergebnis["Wert"],8,4));		//  RegisterAdresse 5098
  $warmwasser1 = $funktionen->hexdecs(substr($Ergebnis["Wert"],12,4));	//  RegisterAdresse 5099
  $warmwasser2 = $funktionen->hexdecs(substr($Ergebnis["Wert"],16,4));	//  RegisterAdresse 5100
  $warmwasser3 = $funktionen->hexdecs(substr($Ergebnis["Wert"],20,4));	//  RegisterAdresse 5101
  
  $aktuelleDaten["Summen"]["Heizen"] = ($heizen3 * 100000000000) + ($heizen2 * 10000000) + ($heizen1 * 1000);
  $aktuelleDaten["Summen"]["Warmwasser"] = ($warmwasser3 * 100000000000) + ($warmwasser2 * 10000000) + ($warmwasser1 * 1000);

  /****************************************************************************
  //  Coils Auslesen Ausgabe nur Ja / Nein  1/0
  ****************************************************************************/

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "41";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Verdichter1"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "42";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Verdichter2"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "43";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Primaerpumpe"] = hexdec(substr($Ergebnis["Wert"],0,2));
  
  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "44";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["HeizstabPuffer"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "45";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["HeizungspumpeHK1"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "46";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Warmwasserpumpe"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "49";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Zusatzumwaelzpumpe"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "50";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["HeizstabTW"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "51";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0001";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["HeizungspumpeHK2"] = hexdec(substr($Ergebnis["Wert"],0,2));

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "47";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0002";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $MischerM21Auf = hexdec(substr($Ergebnis["Wert"],4,2));	//  RegisterAdresse 47
  $MischerM21Zu = hexdec(substr($Ergebnis["Wert"],0,2));	//  RegisterAdresse 48
  if ($MischerM21Auf == 0 && $MischerM21Zu == 1) {
	  $aktuelleDaten["Service"]["MischerM21"] = 0;
  }
  elseif ($MischerM21Auf == 1 && $MischerM21Zu == 0) {
	  $aktuelleDaten["Service"]["MischerM21"] = 2;
  }
  elseif ($MischerM21Auf == 1 && $MischerM21Zu == 1) {
	  $aktuelleDaten["Service"]["MischerM21"] = 1;
  }
  else {
	  $aktuelleDaten["Service"]["MischerM21"] = 0;
  }

  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = "52";           // In HEX
  $FunktionsCode = "01";             // in HEX
  $RegisterAnzahl = "0002";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $MischerM22Auf = hexdec(substr($Ergebnis["Wert"],0,2));	//  RegisterAdresse 52
  $MischerM22Zu = hexdec(substr($Ergebnis["Wert"],4,2));	//  RegisterAdresse 53
  if ($MischerM22Auf == 0 && $MischerM22Zu == 1) {
	  $aktuelleDaten["Service"]["MischerM22"] = 0;
  }
  elseif ($MischerM22Auf == 1 && $MischerM22Zu == 0) {
	  $aktuelleDaten["Service"]["MischerM22"] = 2;
  }
  elseif ($MischerM22Auf == 1 && $MischerM22Zu == 1) {
	  $aktuelleDaten["Service"]["MischerM22"] = 1;
  }
  else {
	  $aktuelleDaten["Service"]["MischerM22"] = 0;
  }

  // print_r($Ergebnis);
  // print_r($aktuelleDaten);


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
  $aktuelleDaten["Info"]["Produkt.Text"] = "Weishaupt Wärmepumpe";
  $aktuelleDaten["zentralerTimestamp"] = ( $aktuelleDaten["zentralerTimestamp"] + 10 );  

  if (date( "Y.W" ) <= "2023.51") {
    // Woche xx
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/weishaupt_wp_math.php" )) {
    include 'weishaupt_wp_math.php'; // Falls etwas neu berechnet werden muss.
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
    $funktionen->log_schreiben( "Schleife: ".($i)." Zeitspanne: ".(floor( (56 - (time( ) - $Start)) / ($Wiederholungen - $i + 1))), "   ", 9 );
    sleep( floor( (56 - (time( ) - $Start)) / ($Wiederholungen - $i + 1)));
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
  }
  $i++;
} while (($Start + 54) > time( ));
if (isset($aktuelleDaten["Service"]["Status"])) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
  *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $funktionen->log_schreiben( "Daten werden zur HomeMatic übertragen...", "   ", 8 );
    require ($Pfad."/homematic.php");
  }

  /*********************************************************************
  //  Sollen Nachrichten an einen Messenger gesendet werden?
  //  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
  //  Gerät aktiviert sein.
  *********************************************************************/
  if (isset($Messenger) and $Messenger == true) {
    $funktionen->log_schreiben( "Nachrichten versenden...", "   ", 8 );
    require ($Pfad."/meldungen_senden.php");
  }
  $funktionen->log_schreiben( "OK. Datenübertragung erfolgreich.", "   ", 7 );
}
else {
  $funktionen->log_schreiben( "Keine gültigen Daten empfangen.", "!! ", 6 );
}

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben( "----------------------   Stop   solplanet_wr.php   --------------------- ", "|--", 6 );
return;
?>
