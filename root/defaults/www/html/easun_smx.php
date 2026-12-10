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
//  Es dient dem Auslesen des EASUN Power SMX II Wechselrichter mit MODBUS RTU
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
$Tracelevel = 7; //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Start = time( ); // Timestamp festhalten
$Timebase = 100000;
$funktionen->log_schreiben( "----------------------   Start  easun_smx.php   --------------------- ", "|--", 6 );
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

  $Befehl["DeviceID"] = $WR_ID;               // In HEX
  $Befehl["RegisterAddress"] = "000B";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "0001";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Info"]["ProduktTyp"] = (int) $rc["Wert"];

  $Befehl["RegisterAddress"] = "0035";        // In HEX
  $Befehl["RegisterCount"] = "0002";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Service"]["Seriennummer"] = substr($rc["Wert"],2,2).substr($rc["Wert"],6,2);
  $funktionen->log_schreiben( "Seriennummer: ".$aktuelleDaten["Service"]["Seriennummer"], "   ", 5 );


  $Befehl["RegisterAddress"] = "0100";        // In HEX
  $Befehl["RegisterCount"] = "000F";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Batterie"]["SOC"] = hexdec(substr($rc["Wert"],0,4));
  $aktuelleDaten["Batterie"]["Spannung"] = hexdec(substr($rc["Wert"],4,4)) / 10;
  $aktuelleDaten["Batterie"]["Strom"] = $funktionen->hexdecs(substr($rc["Wert"],8,4)) / 10;
  $aktuelleDaten["Batterie"]["Temperatur"] = hexdec(substr($rc["Wert"],12,4));
  $aktuelleDaten["Load_DC"]["Spannung"] = hexdec(substr($rc["Wert"],16,4)) / 10;
  $aktuelleDaten["Load_DC"]["Strom"] = $funktionen->hexdecs(substr($rc["Wert"],20,4)) / 100;
  $aktuelleDaten["Load_DC"]["Leistung"] = hexdec(substr($rc["Wert"],24,4));
  $aktuelleDaten["PV"]["Spannung"] = hexdec(substr($rc["Wert"],28,4)) / 10;
  $aktuelleDaten["PV"]["Strom"] = hexdec(substr($rc["Wert"],32,4)) / 10;
  $aktuelleDaten["PV"]["Leistung"] = hexdec(substr($rc["Wert"],36,4));
  $aktuelleDaten["Batterie"]["Status"] = hexdec(substr($rc["Wert"],44,4));
  $aktuelleDaten["Batterie"]["LadeleistungGesamt"] = hexdec(substr($rc["Wert"],56,4));




  $Befehl["RegisterAddress"] = "0210";        // In HEX
  $Befehl["RegisterCount"] = "0001";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Devicestatus"] = hexdec($rc["Wert"]);



  $Befehl["RegisterAddress"] = "0213";        // In HEX
  $Befehl["RegisterCount"] = "0013";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Netz"]["Spannung"] = hexdec(substr($rc["Wert"],0,4)) / 10;
  $aktuelleDaten["Netz"]["Strom"] = hexdec(substr($rc["Wert"],4,4)) / 10;
  $aktuelleDaten["Netz"]["Frequenz"] = hexdec(substr($rc["Wert"],8,4)) / 100;
  $aktuelleDaten["Inverter"]["Spannung"] = hexdec(substr($rc["Wert"],12,4)) / 10;
  $aktuelleDaten["Inverter"]["Strom"] = hexdec(substr($rc["Wert"],16,4)) / 10;
  $aktuelleDaten["Inverter"]["Frequenz"] = hexdec(substr($rc["Wert"],20,4)) / 100;
  $aktuelleDaten["Load"]["Strom"] = hexdec(substr($rc["Wert"],24,4)) / 10;
  $aktuelleDaten["Load"]["Wirkleistung"] = hexdec(substr($rc["Wert"],32,4));
  $aktuelleDaten["Batterie"]["Netz_Ladestrom"] = hexdec(substr($rc["Wert"],44,4)) / 10;
  $aktuelleDaten["Batterie"]["Netz_Ladefaktor"] = hexdec(substr($rc["Wert"],48,4));
  $aktuelleDaten["Service"]["HeatsinkATemp"] = hexdec(substr($rc["Wert"],52,4)) / 10;
  $aktuelleDaten["Service"]["HeatsinkBTemp"] = hexdec(substr($rc["Wert"],56,4)) / 10;
  $aktuelleDaten["Service"]["HeatsinkCTemp"] = hexdec(substr($rc["Wert"],60,4)) / 10;



  $Befehl["RegisterAddress"] = "E000";        // In HEX
  $Befehl["RegisterCount"] = "0009";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["PVmaxAmpere"] = hexdec(substr($rc["Wert"],4,4))/10;
  $aktuelleDaten["Service"]["BatterieSpannung"] = hexdec(substr($rc["Wert"],12,4));
  $aktuelleDaten["Service"]["Batterietyp"] = hexdec(substr($rc["Wert"],16,4));


  $Befehl["RegisterAddress"] = "E20F";        // In HEX
  $Befehl["RegisterCount"] = "0001";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Ladeprioritaet"] = hexdec(substr($rc["Wert"],4,4));



  $Befehl["RegisterAddress"] = "F02D";        // In HEX
  $Befehl["RegisterCount"] = "0020";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $rc = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($rc == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Summen"]["Ah_BatterieladungHeute"] = hexdec(substr($rc["Wert"],0,4));
  $aktuelleDaten["Summen"]["Ah_BatterieentladungHeute"] = hexdec(substr($rc["Wert"],4,4));
  $aktuelleDaten["Summen"]["Wh_PV_EnergieHeute"] = hexdec(substr($rc["Wert"],8,4)) * 100;
  $aktuelleDaten["Summen"]["Wh_HausverbrauchHeute"] = hexdec(substr($rc["Wert"],12,4)) * 100;
  // 31 - 16
  // 32 - 20
  // 33 - 24
  $aktuelleDaten["Summen"]["Ah_BatterieladungGesamt"] = hexdec(substr($rc["Wert"],32,4).substr($rc["Wert"],28,4));
  $aktuelleDaten["Summen"]["Ah_BatterieEntladungGesamt"] = hexdec(substr($rc["Wert"],40,4).substr($rc["Wert"],36,4));
  $aktuelleDaten["Summen"]["Wh_PV_EnergieGesamt"] = hexdec(substr($rc["Wert"],48,4).substr($rc["Wert"],44,4)) * 100;


  //  $funktionen->log_schreiben( print_r( $rc, 1 ), "   ", 5 );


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
  $aktuelleDaten["Info"]["Produkt.Text"] = "EASUN Power SMX II";
  $aktuelleDaten["zentralerTimestamp"] = ( $aktuelleDaten["zentralerTimestamp"] + 10 );  

  if (date( "Y.W" ) <= "2024.11") {
    // Woche xx
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/easun_smx_math.php" )) {
    include 'easun_smx_math.php'; // Falls etwas neu berechnet werden muss.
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
if (isset($aktuelleDaten["Batterie"]["Status"])) {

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


$funktionen->log_schreiben( "----------------------   Stop   easun_smx.php   --------------------- ", "|--", 6 );
return;
?>

