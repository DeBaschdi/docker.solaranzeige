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
//  Es dient dem Auslesen des Zählers SDM630 über LAN mit MODBUS TCP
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

$Tracelevel = 7; //  1 bis 10  10 = Debug
$Version = "";
$Device = "ME"; // ME = Smart Meter
$RemoteDaten = true;

if (empty($WR_Adresse)) {
  $WR_ID = "01";
}
elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
}
elseif (strlen($WR_Adresse) == 2) {
  $WR_ID = str_pad(dechex(substr($WR_Adresse, - 2)), 2, "0", STR_PAD_LEFT);
}
else {
  $WR_ID = dechex($WR_Adresse);
}
$funktionen->log_schreiben("WR_ID: ".$WR_ID, "+  ", 8);

$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "---------   Start  SDM630_LAN.php  -- Regler 97 ------------ ", "|--", 6 );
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

$COM1 = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 ); // 5 Sekunden Timeout
if ($COM1 === false) {
  $funktionen->log_schreiben( "Kein Kontakt zum Wechselrichter ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 3 );
  goto Ausgang;
}

$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", ">  ", 9 );

  /**************************************************************************
  //  Ab hier wird der Energy Meter ausgelesen.
  //
  //  LAN Version 
  //
  //
  //
  **************************************************************************/

  /****************************************************************************
  //  Ab hier wird der Zähler ausgelesen.
  //  modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase
  ****************************************************************************/

  $Timebase = 500000;

  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", "0000", "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Spannung_R"] = $rc["Wert"];

  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", "0002", "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Spannung_S"] = $rc["Wert"];

  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", "0004", "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Spannung_T"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", "0006", "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Strom_R"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", "0008", "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Strom_S"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("000A"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Strom_T"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("000C"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistung_R"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("000E"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistung_S"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0010"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistung_T"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("001E"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistungsfaktor_R"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0020"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistungsfaktor_S"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0022"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistungsfaktor_T"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("002A"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Spannung"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0030"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Strom"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0034"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistung"] = $rc["Wert"];

  $funktionen->log_schreiben( "AC Leistung: ".$aktuelleDaten["AC"]["Leistung"]." Watt", "   ", 6 );


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("003E"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Leistungsfaktor"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0046"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["AC"]["Frequenz"] = $rc["Wert"];


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0048"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["Wh_GesamtBezug"] = round( $rc["Wert"] * 1000 );


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("004A"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["Wh_GesamtEinspeisung"] = round( $rc["Wert"] * 1000 );


  $rc = $funktionen->modbus_tcp_lesen( $COM1, $WR_ID, "04", hexdec("0054"), "0002", "Float16", $Timebase);
  if ($rc === false) {
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["GesamterLeistungsbedarf"] = $rc["Wert"];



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
  $aktuelleDaten["Info"]["Firmware"] = 0;
  $aktuelleDaten["Info"]["Produkt.Text"] = "SDM630";
  $aktuelleDaten["Info"]["Modell.Text"] = "SDM630";
  $aktuelleDaten["WattstundenGesamtHeute"] = 0; // dummy
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  $funktionen->log_schreiben( var_export( $aktuelleDaten, 1 ), "   ", 8 );

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/SDM630_LAN_math.php" )) {
    include 'SDM630_LAN_math.php'; // Falls etwas neu berechnet werden muss.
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
    $funktionen->log_schreiben( "OK. Daten gelesen.", "   ", 9 );
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
  }
  $i++;
} while (($Start + 56) > time( ));
if (isset($aktuelleDaten["Info"]["Firmware"]) and isset($aktuelleDaten["Regler"])) {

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
/******/
Ausgang:
/*****/
if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben( "---------   Stop   SDM630_LAN.php    ----------------------- ", "|--", 6 );
return;
?>
