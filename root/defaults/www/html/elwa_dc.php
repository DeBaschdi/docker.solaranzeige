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
//  Es dient dem Auslesen des ELWA DC Heizstabsteuerung über die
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
$funktionen->log_schreiben( "WR_ID: ".$WR_ID, "+  ", 7 );
$Befehl = array("DeviceID" => $WR_ID, "BefehlFunctionCode" => "03", "RegisterAddress" => "3001", "RegisterCount" => "0001");
$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "---------   Start  elwa_dc.php  ------------------------- ", "|--", 6 );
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

//  Nach em Öffnen des Port muss sofort der Regler ausgelesen werden, sonst
//  sendet er asynchrone Daten!
$USB1 = $funktionen->openUSB( $USBRegler );
if (!is_resource( $USB1 )) {
  $funktionen->log_schreiben( "USB Port kann nicht geöffnet werden. [1]", "XX ", 7 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 7 );
  goto Ausgang;
}
$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", ">  ", 9 );

  /****************************************************************************
  //  Ab hier wird der ELWA DC ausgelesen.
  //
  ****************************************************************************/
  $Befehl["DeviceID"] = $WR_ID; // In HEX
  $Befehl["RegisterAddress"] = dechex( 1001 ); // In HEX
  $Befehl["BefehlFunctionCode"] = "03"; // in HEX
  $Befehl["RegisterCount"] = "0001"; // in HEX
  $Befehl["Datentyp"] = "Hex"; // String
  $rc = $funktionen->modbus_rtu_auslesen( $USB1, $Befehl );
  if ($rc == false) {
    $funktionen->log_schreiben( "Falsches Protokoll ... Exit.... ", "!! ", 5 );
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Mode"] = hexdec( $rc["Wert"] );
  $Befehl["RegisterAddress"] = dechex( 1002 ); // In HEX
  $Befehl["BefehlFunctionCode"] = "03"; // in HEX
  $Befehl["RegisterCount"] = "0003"; // in HEX
  $Befehl["Datentyp"] = "Hex"; // String
  $rc = $funktionen->modbus_rtu_auslesen( $USB1, $Befehl );
  if ($rc == false) {
    $funktionen->log_schreiben( "Falsches Protokoll ... Exit.... ", "!! ", 5 );
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Sicherung"] = hexdec( substr( $rc["Wert"], 0, 4 ));
  $aktuelleDaten["Service"]["DC_Relais"] = hexdec( substr( $rc["Wert"], 4, 4 ));
  $aktuelleDaten["Service"]["AC_Relais"] = hexdec( substr( $rc["Wert"], 8, 4 ));
  $Befehl["RegisterAddress"] = dechex( 1005 ); // In HEX
  $Befehl["BefehlFunctionCode"] = "03"; // in HEX
  $Befehl["RegisterCount"] = "0006"; // in HEX
  $Befehl["Datentyp"] = "Hex"; // String
  $rc = $funktionen->modbus_rtu_auslesen( $USB1, $Befehl );
  if ($rc == false) {
    $funktionen->log_schreiben( "Falsches Protokoll ... Exit.... ", "!! ", 5 );
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Temperatur"] = hexdec( substr( $rc["Wert"], 0, 4 )) / 10;
  $aktuelleDaten["Service"]["Wassertemp_min"] = hexdec( substr( $rc["Wert"], 4, 4 )) / 10;
  $aktuelleDaten["Service"]["Wassertemp_max"] = hexdec( substr( $rc["Wert"], 8, 4 )) / 10;
  $aktuelleDaten["Service"]["DC_Temp_set"] = hexdec( substr( $rc["Wert"], 12, 4 )) / 10;
  $aktuelleDaten["Service"]["AC_Temp_set"] = hexdec( substr( $rc["Wert"], 16, 4 )) / 10;
  $aktuelleDaten["Service"]["Internal_Temp"] = hexdec( substr( $rc["Wert"], 20, 4 ));
  $Befehl["RegisterAddress"] = dechex( 1011 ); // In HEX
  $Befehl["BefehlFunctionCode"] = "03"; // in HEX
  $Befehl["RegisterCount"] = "0007"; // in HEX
  $Befehl["Datentyp"] = "Hex"; // String
  $rc = $funktionen->modbus_rtu_auslesen( $USB1, $Befehl );
  if ($rc == false) {
    $funktionen->log_schreiben( "Falsches Protokoll ... Exit.... ", "!! ", 5 );
    goto Ausgang;
  }
  $aktuelleDaten["DC"]["Isolation"] = hexdec( substr( $rc["Wert"], 0, 4 ));
  $aktuelleDaten["DC"]["Spannung"] = hexdec( substr( $rc["Wert"], 4, 4 )) / 10;
  $aktuelleDaten["DC"]["Strom"] = hexdec( substr( $rc["Wert"], 8, 4 )) / 1000;
  $aktuelleDaten["DC"]["Leistung"] = hexdec( substr( $rc["Wert"], 12, 4 ));
  $aktuelleDaten["Summen"]["DC_Wh_GesamtHeute"] = hexdec( substr( $rc["Wert"], 16, 4 ));
  $aktuelleDaten["Summen"]["DC_Wh_Gesamt"] = hexdec( substr( $rc["Wert"], 20, 4 )) * 1000;
  $aktuelleDaten["Summen"]["AC_Wh_GesamtHeute"] = hexdec( substr( $rc["Wert"], 24, 4 )) * 1000;
  $funktionen->log_schreiben( "Aktuelle Leistung: ".$aktuelleDaten["DC"]["Leistung"]." Watt.", "   ", 5 );
  $Befehl["RegisterAddress"] = dechex( 1020 ); // In HEX
  $Befehl["BefehlFunctionCode"] = "03"; // in HEX
  $Befehl["RegisterCount"] = "0003"; // in HEX
  $Befehl["Datentyp"] = "Hex"; // String
  $rc = $funktionen->modbus_rtu_auslesen( $USB1, $Befehl );
  if ($rc == false) {
    $funktionen->log_schreiben( "Falsches Protokoll ... Exit.... ", "!! ", 5 );
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["AC_Boost_Mode"] = hexdec( substr( $rc["Wert"], 0, 4 ));
  $aktuelleDaten["Service"]["Sensor_Temp"] = hexdec( substr( $rc["Wert"], 4, 4 )) / 10;
  $aktuelleDaten["Service"]["Boost_Temp"] = hexdec( substr( $rc["Wert"], 8, 4 )) / 10;

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "ELWA DC";
  $aktuelleDaten["Info"]["Modell.Text"] = "ELWA_DC";
  $funktionen->log_schreiben( var_export( $aktuelleDaten, 1 ), "   ", 8 );

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/elwa_dc_math.php" )) {
    include 'elwa_dc_math.php'; // Falls etwas neu berechnet werden muss.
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
    $funktionen->log_schreiben( "OK. Daten gelesen.", "   ", 9 );
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
  }
  $i++;
} while (($Start + 56) > time( ));
if (isset($aktuelleDaten["DC"]["Spannung"]) and isset($aktuelleDaten["Regler"])) {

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
/***********/
Ausgang:
/***********/
if (is_resource($USB1)) {
  fclose($USB1);
}

$funktionen->log_schreiben( "---------   Stop   elwa_dc.php    ----------------------- ", "|--", 6 );
return;
?>
