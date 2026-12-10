#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016-2024]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des JK BMS mit Modbus RTU Schnittstelle.
//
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
$Tracelevel = 7; //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Start = time( ); // Timestamp festhalten
$Timebase = 100000;
$funktionen->log_schreiben( "--- [ Regler 104] ----   Start  jk_bms_modbus.php   --- [05.06.24] ------ ", "|--", 6 );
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
$funktionen->log_schreiben( "USB: ".$USBRegler." WR_ID: ".$WR_ID, "+  ", 7 );


$USB1 = $funktionen->openUSB($USBRegler);
if (!is_resource($USB1)) {
  $funktionen->log_schreiben("USB Port kann nicht geöffnet werden. [1]","XX ",7);
  $funktionen->log_schreiben("Exit.... ","XX ",7);
  goto Ausgang;
}

$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 9 );

  /****************************************************************************
  //  Ab hier wird das BMS ausgelesen.
  //  
  ****************************************************************************/

  $Befehl["DeviceID"] = $WR_ID;               // In HEX
  $Befehl["RegisterAddress"] = "106C";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "0002";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Pack0"]["Anz_Zellen"] = hexdec($rc["Wert"]);

  /***************************************************************************
  // Zellen Spannungen auslesen
  ***************************************************************************/

  $Befehl["RegisterAddress"] = "1200";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "004A";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Pack0"]["Zelle1"] = hexdec( substr($rc["Wert"],0,4))/1000;
  $aktuelleDaten["Pack0"]["ZellenVMax"] = $aktuelleDaten["Pack0"]["Zelle1"]; 
  for ($j = 1; $j < $aktuelleDaten["Pack0"]["Anz_Zellen"]; $j++) {
    $aktuelleDaten["Pack0"]["Zelle".($j+1)] = hexdec( substr($rc["Wert"],(4*$j),4))/1000;
    if ( $aktuelleDaten["Pack0"]["ZellenVMax"] < $aktuelleDaten["Pack0"]["Zelle".($j+1)] ) {
       $aktuelleDaten["Pack0"]["ZellenVMax"] = $aktuelleDaten["Pack0"]["Zelle".($j+1)];
    }
  }


  /*************************************************************************
  // Temperatur, Batterie Spannung, Alarme und Leistung auslesen
  ************************************************************************/

  $Befehl["RegisterAddress"] = "128A";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "003A";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }


  $aktuelleDaten["Pack0"]["TempMos"] = $funktionen->hexdecs( substr($rc["Wert"],0,4))/10;
  $aktuelleDaten["Pack0"]["Spannung"] = hexdec( substr($rc["Wert"],12,8))/1000;
  $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs( substr($rc["Wert"],20,8))/1000;
  $aktuelleDaten["Pack0"]["Strom"] = $funktionen->hexdecs( substr($rc["Wert"],28,8))/1000;
  $aktuelleDaten["Pack0"]["Temp1"] = $funktionen->hexdecs( substr($rc["Wert"],36,4))/10;
  $aktuelleDaten["Pack0"]["Temp2"] = $funktionen->hexdecs( substr($rc["Wert"],40,4))/10;
  $aktuelleDaten["Pack0"]["Alarme"] = $funktionen->hexdecs( substr($rc["Wert"],44,8));

  $aktuelleDaten["Pack0"]["Balance_Strom"] = $funktionen->hexdecs( substr($rc["Wert"],52,4))/1000; // Balancer Strom
  $aktuelleDaten["Pack0"]["Balance_Status"] = hexdec( substr($rc["Wert"],56,2));     // Balancer Status
  $aktuelleDaten["Pack0"]["SOC"] = hexdec( substr($rc["Wert"],58,2));                // State of charge
  $aktuelleDaten["Pack0"]["Ah_left"] = hexdec( substr($rc["Wert"],60,8))/1000;       // SOCCapRemain
  $aktuelleDaten["Pack0"]["Ah_nominal"] = hexdec( substr($rc["Wert"],68,8))/1000;   // SOCFullChargeCap
  $aktuelleDaten["Pack0"]["cycle"] = hexdec( substr($rc["Wert"],76,8));             // SOCCycleCount
  $aktuelleDaten["Pack0"]["Ah_cycle_Cap"] = hexdec( substr($rc["Wert"],84,8))/1000;
  // 92
  // 96
  // 100
  $aktuelleDaten["Pack0"]["Ladestatus"] = hexdec( substr($rc["Wert"],108,2));
  $aktuelleDaten["Pack0"]["Entladestatus"] = hexdec( substr($rc["Wert"],110,2));
  // 60

  $Befehl["RegisterAddress"] = "12F8";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "0003";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Pack0"]["Temp3"] = $funktionen->hexdecs( substr($rc["Wert"],0,4))/10;
  $aktuelleDaten["Pack0"]["Temp4"] = $funktionen->hexdecs( substr($rc["Wert"],4,4))/10;
  $aktuelleDaten["Pack0"]["Temp5"] = $funktionen->hexdecs( substr($rc["Wert"],8,4))/10;


  /*************************************************************************
  // BMS Modellnummer, BMS SOC 
  *************************************************************************/

  $Befehl["RegisterAddress"] = "1400";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "002C";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }


  $aktuelleDaten["Pack0"]["Typ.Text"] = $funktionen->hex2string(substr($rc["Wert"],0,32));
  $aktuelleDaten["Batterie"]["SOC"] = $aktuelleDaten["Pack0"]["SOC"];
  $funktionen->log_schreiben( "SOC:".$aktuelleDaten["Batterie"]["SOC"], "   ", 6 );

  /*************************************************************************
  // Zellen mittlere Spannung, Zellenspanungsdifferenz 
  *************************************************************************/

  $Befehl["RegisterAddress"] = "1244";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "0002";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Pack0"]["ZellenVolAve"] = $funktionen->hexdecs( substr($rc["Wert"],0,4))/1000;
  $aktuelleDaten["Pack0"]["ZellenVdifMax"] = $funktionen->hexdecs( substr($rc["Wert"],4,4))/1000;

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
  $aktuelleDaten["Info"]["Produkt.Text"] = "JK BMS";
  $aktuelleDaten["zentralerTimestamp"] = ( $aktuelleDaten["zentralerTimestamp"] + 10 );  

  if (date( "Y.W" ) <= "2024.22") {
    // Woche xx
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/jk_bms_modbus_math.php" )) {
    include 'jk_bms_modbus_math.php'; // Falls etwas neu berechnet werden muss.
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
if (isset($aktuelleDaten["Batterie"]["SOC"])) {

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

if (is_resource($USB1)) {
  fclose($USB1);
}

$funktionen->log_schreiben( "----------------------   Stop   jk_bms_modbus.php   --------------------- ", "|--", 6 );
return;
?>

