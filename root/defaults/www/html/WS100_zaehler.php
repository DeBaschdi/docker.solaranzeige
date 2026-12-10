#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2016]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des SmartMeter  Solarlog 380 über die
//  RS485 Schnittstelle
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
*****************************************************************************/
$Tracelevel = 7; //  1 bis 10  10 = Debug
$path_parts = pathinfo( $argv[0] );
$Pfad = $path_parts['dirname'];
$DBStruktur = "einfach";
if (!is_file( $Pfad."/1.user.config.php" )) {
  // Handelt es sich um ein Multi Regler System?
  require ($Pfad."/user.config.php");
}
// Im Fall, dass man die Device manuell eingeben muss
if (isset($USBDevice) and !empty($USBDevice)) {
  $USBRegler = $USBDevice;
}
require_once ($Pfad."/phpinc/funktionen.inc.php");
if (!isset($funktionen)) {
  $funktionen = new funktionen( );
}
// Im Fall, dass die Datenbank Struktur geändert werden soll
//  Mögliche Werte sind "einfach", "mehrfach"
if (isset($WS100DB)) {
  $DBStruktur = $WS100DB;
}
$Version = "";
$Timebase = 60000;  // normaler Wert ist 50000
$Device = "ME"; // ME = Smart Meter (Stromzähler)
$RemoteDaten = true;
// Achtung Änderung! Die Adresse $WR_Adresse muss in Dezimal eingegeben werden!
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
$funktionen->log_schreiben( "WR_ID: ".$WR_ID, "+  ", 8 );
$Befehl = array("DeviceID" => $WR_ID, "BefehlFunctionCode" => "04", "RegisterAddress" => "3001", "RegisterCount" => "0001");
$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "---------   Start  WS100_zaehler.php  ------------------------- ", "|--", 6 );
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

$funktionen->log_schreiben( "Hardware Version: ".$Platine, "o  ", 8 );

$Befehl = array("DeviceID" => $WR_ID, "BefehlFunctionCode" => "03", "RegisterAddress" => "0000", "RegisterCount" => "0001");
if ($HF2211) {
  // HF2211 WLAN Gateway wird benutzt
  $Timebase = 100000;  // muss eventuell noch angepasst werden auf 100000 - 150000
  $USB1 = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 ); // 5 Sekunden Timeout
  if ($USB1 === false) {
    $funktionen->log_schreiben( "Kein Kontakt zum Wechselrichter ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
    $funktionen->log_schreiben( "Exit.... ", "XX ", 3 );
    goto Ausgang;
  }
}
else {
  //  Nach em Öffnen des Port muss sofort der Regler ausgelesen werden, sonst
  //  sendet er asynchrone Daten!
  $USB1 = $funktionen->openUSB( $USBRegler );
  if (!is_resource( $USB1 )) {
    $funktionen->log_schreiben( "USB Port kann nicht geöffnet werden. [1]", "XX ", 7 );
    $funktionen->log_schreiben( "Exit.... ", "XX ", 7 );
    goto Ausgang;
  }
}
$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", ">  ", 9 );

  /****************************************************************************
  //  Ab hier wird der WS100 Zähler ausgelesen.
  //
  ****************************************************************************/
  if ($DBStruktur == "mehrfach") {
    $Befehl["RegisterAddress"] = "1000";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0006";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl,($Timebase+ 40000) );
    if ($rc === false) {
      $funktionen->log_schreiben( "Das Gerät sendet keine Daten zurück.", "!! ", 5 );
      goto Ausgang;
    }
    $Seriennummer = "ID".$WR_Adresse;
    $funktionen->log_schreiben( "Seriennummer: ".$Seriennummer, ">  ", 5 );
    $funktionen->log_schreiben( "Mehrere Geräte benutzen die selbe Datenbank!", "   ", 7 );
    $aktuelleDaten[$Seriennummer]["Seriennummer.Text"] = substr( $rc["data"], 0, 12 );

    $Befehl["RegisterAddress"] = "0100";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    if ($rc === false) {
      $funktionen->log_schreiben( "Das Gerät sendet keine Daten zurück.", "!! ", 5 );
      goto Ausgang;
    }
    $aktuelleDaten[$Seriennummer]["Spannung"] = round( hexdec( $rc["data"] ) / 1000, 1 );
    $Befehl["RegisterAddress"] = "0102";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Strom"] = round( $funktionen->hexdecs( $rc["data"] ) / 1000, 1 );
    $Befehl["RegisterAddress"] = "0104";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Leistung"] = $funktionen->hexdecs( $rc["data"] );
    $Befehl["RegisterAddress"] = "0106";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Scheinleistung"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "0108";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Blindleistung"] = $funktionen->hexdecs( $rc["data"] );
    $Befehl["RegisterAddress"] = "010A";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Frequenz"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "010B";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Powerfaktor"] = $funktionen->hexdecs( $rc["data"] )/ 1000;
    $Befehl["RegisterAddress"] = "010E";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["AusgangsenergieTotal"] = hexdec( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "0118";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["BezugsenergieTotal"] = hexdec( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "0122";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["WirkenergieTotal"] = $funktionen->hexdecs( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "012C";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["BlindenergieAusgangTotal"] = hexdec( $rc["data"]) * 10 ;
    $Befehl["RegisterAddress"] = "0136";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["BlindenergieBezugTotal"] = $funktionen->hexdecs( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "0140";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["BlindenergieTotal"] = ($funktionen->hexdecs( $rc["data"] ) *10 );


    $Befehl["RegisterAddress"] = "0172";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["EnergieTotalReset"] = hexdec( $rc["data"] ) * 10;

    $Befehl["RegisterAddress"] = "0174";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["BlindenergieTotalReset"] = hexdec( $rc["data"] ) * 10;


    $Befehl["RegisterAddress"] = "1003";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["ModbusID.Text"] = hexdec($rc["data"]);

    $Befehl["RegisterAddress"] = "1004";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Firmware"] = $rc["data"];

    $Befehl["RegisterAddress"] = "100F";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["CombinedCode"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "1010";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["DemandMode"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "1011";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["DemandCycle"] = hexdec( $rc["data"] );

    $Befehl["RegisterAddress"] = "1018";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten[$Seriennummer]["Betriebszeit"] = hexdec( $rc["data"] );
  }
  else {
    $Befehl["RegisterAddress"] = "1000";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0006";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, ($Timebase + 40000) );
    if ($rc === false) {
      $funktionen->log_schreiben( "Das Gerät sendet keine Daten zurück.", "!! ", 5 );
      goto Ausgang;
    }
    $Seriennummer = substr( $rc["data"], 0, 12 );
    $funktionen->log_schreiben( "Seriennummer: ".$Seriennummer, ">  ", 5 );
    $aktuelleDaten["Service"]["Seriennummer.Text"] = $Seriennummer;
    $Befehl["RegisterAddress"] = "0100";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    if ($rc === false) {
      $funktionen->log_schreiben( "Das Gerät sendet keine Daten zurück.", "!! ", 5 );
      goto Ausgang;
    }
    $aktuelleDaten["AC"]["Spannung"] = round( hexdec( $rc["data"] ) / 1000, 1 );
    $Befehl["RegisterAddress"] = "0102";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Strom"] = round( $funktionen->hexdecs( $rc["data"] ) / 1000, 1 );
    $Befehl["RegisterAddress"] = "0104";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs( $rc["data"] );
    $Befehl["RegisterAddress"] = "0106";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Scheinleistung"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "0108";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Blindleistung"] = $funktionen->hexdecs( $rc["data"] );
    $Befehl["RegisterAddress"] = "010A";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Frequenz"] = hexdec( $rc["data"] ) / 10;
    $Befehl["RegisterAddress"] = "010B";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["AC"]["Powerfaktor"] = $funktionen->hexdecs( $rc["data"] );
    $Befehl["RegisterAddress"] = "010E";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["AusgangsenergieTotal"] = hexdec( $rc["data"] ) / 100;
    $Befehl["RegisterAddress"] = "0118";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["BezugsenergieTotal"] = $funktionen->hexdecs( $rc["data"] ) / 100;
    $Befehl["RegisterAddress"] = "0122";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["WirkenergieTotal"] = $funktionen->hexdecs( $rc["data"] ) / 100;
    $Befehl["RegisterAddress"] = "012C";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["BlindenergieAusgangTotal"] = hexdec( $rc["data"] ) / 100 ;
    $Befehl["RegisterAddress"] = "0136";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["BlindenergieBezugTotal"] = $funktionen->hexdecs( $rc["data"] ) / 100;
    $Befehl["RegisterAddress"] = "0140";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["BlindenergieTotal"] = ($funktionen->hexdecs( $rc["data"] ) / 100 );

    $Befehl["RegisterAddress"] = "0172";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["EnergieTotalReset"] = hexdec( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "0174";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Summen"]["BlindenergieTotalReset"] = hexdec( $rc["data"] ) * 10;
    $Befehl["RegisterAddress"] = "1003";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["ModbusID.Text"] = hexdec($rc["data"]);

    $Befehl["RegisterAddress"] = "1004";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Info"]["Firmware.Text"] = $rc["data"];
    $Befehl["RegisterAddress"] = "1007";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0004";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["Zeitangabe.Text"] = substr( $rc["data"], 6, 2 ).".".substr( $rc["data"], 4, 2 ).".".substr( $rc["data"], 2, 2 )." ".substr( $rc["data"], 10, 2 ).":".substr( $rc["data"], 12, 2 ).":".substr( $rc["data"], 14, 2 );

    $Befehl["RegisterAddress"] = "100F";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["CombinedCode"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "1010";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["DemandMode"] = hexdec( $rc["data"] );
    $Befehl["RegisterAddress"] = "1011";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["DemandCycle"] = hexdec( $rc["data"] );

    $Befehl["RegisterAddress"] = "1018";
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->huawei_auslesen( $USB1, $Befehl, $Timebase );
    $aktuelleDaten["Service"]["Betriebszeit"] = hexdec( $rc["data"] );
  }

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "WS100 Zähler";
  $aktuelleDaten["Info"]["Modell.Text"] = "WS100-19L3";
  // if ($WR_Adresse == 11)
  $funktionen->log_schreiben( var_export( $aktuelleDaten, 1 ), "   ", 8 );

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/WS100_zaehler_math.php" )) {
    include 'WS100_zaehler_math.php'; // Falls etwas neu berechnet werden muss.
  }

  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
  **************************************************************************/
  if ($MQTT) {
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
  elseif ($InfluxDB_local) {
    $funktionen->log_schreiben( "InfluxDBName: ".$InfluxDBLokal, "   ", 8 );
    $rc = $funktionen->influx_local( $aktuelleDaten );
  }
  if (is_file( $Pfad."/1.user.config.php" )) {
    // Ausgang Multi-Regler-Version
    //$Zeitspanne = (9 - (time( ) - $Start));
    //$funktionen->log_schreiben( "Multi-Regler-Ausgang. ".$Zeitspanne, "   ", 2 );
    //if ($Zeitspanne > 0) {
    //  sleep( $Zeitspanne );
    //}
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
    $funktionen->log_schreiben( "OK. Daten gelesen.", "   ", 9 );
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
  }
  $i++;
} while (($Start + 56) > time( ));
if (isset($aktuelleDaten[$Seriennummer]["Firmware"]) and isset($aktuelleDaten["Regler"])) {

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
Ausgang:

if (is_resource($USB1)) {
  fclose($USB1);
}

/******/
$funktionen->log_schreiben( "---------   Stop   WS100_zaehler.php    ----------------------- ", "|--", 6 );
return;
?>
