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
//  Es dient dem Auslesen des JBD BMS über die serielle Schnittstelle (9600 Baud)
//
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
$Device = "BMS"; // BMS = Batterie-Management-System
$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "---------   Start  jbd_bms.php  ------  Regler 103  ----- ", "|--", 6 );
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
$funktionen->log_schreiben( "Hardware Version: ".$Platine, "   ", 7 );
$funktionen->log_schreiben( "USB Port: ".$USBRegler, "   ", 7 );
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
  //  Ab hier wird der JBD BMS ausgelesen.      ( Ist noch nicht fertig!! )
  //  Command code:
  //  $CommandHex = "dda50300fffd77"; // JBD BMS send all
  //  $CommandHex = "dda50400fffc77"; // JBD BMS Cell Data
  //  $CommandHex = "dda50500fffb77"; // JBD BMS send Device Namel
  //  03 to read basic information and status
  //  04 read battery cell voltage
  //  05 to read the Device Name
  ****************************************************************************/

  $CommandHex = "dd"."a5"."05"."00"."fffb"."77"; // JBD BMS send all
  stream_set_blocking($USB1, false);
  fread($USB1, 1024);
  $buffer = "";
  fputs($USB1, hex2bin($CommandHex));
  for ($i = 1; $i <= 20; $i++) {
    usleep(100000);
    $buffer .= fread($USB1, 1024);
    //$funktionen->log_schreiben( bin2hex($buffer), "   ", 10 );
    if (substr(bin2hex($buffer),0,2) == "00") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "77") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "dd" and substr(bin2hex($buffer),-2) == "77") {
      break;
    }
  }
  $Ergebnis = bin2hex($buffer);
  $Ergebnis = substr($Ergebnis,0,(hexdec(substr($Ergebnis,6,2))*2)+14);
  $funktionen->log_schreiben( $Ergebnis, "   ", 10 );  
  if (substr($Ergebnis,2,2) != "05" or substr($Ergebnis,4,2) == "80") {
    $funktionen->log_schreiben( "Empfangene Daten sind falsch. [05]", "   ", 1 );
    goto Ausgang;
  }
  $funktionen->log_schreiben("Seriennummer: ".$funktionen->Hex2string( substr($Ergebnis,8,-6)),"   ",5);
  $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->Hex2string( substr($Ergebnis,8,-6));

  $CommandHex = "dd"."a5"."03"."00"."fffd"."77"; // JBD BMS send all
  $buffer = "";
  fputs($USB1, hex2bin($CommandHex));
  for ($i = 1; $i <= 20; $i++) {
    usleep(100000);
    $buffer .= fread($USB1, 1024);
    //$funktionen->log_schreiben( bin2hex($buffer), "   ", 10 );
    if (substr(bin2hex($buffer),0,2) == "00") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "77") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "dd" and substr(bin2hex($buffer),-2) == "77") {
      break;
    }
  }
  $Ergebnis = bin2hex($buffer);
  $Ergebnis = substr($Ergebnis,0,(hexdec(substr($Ergebnis,6,2))*2)+14);
  $funktionen->log_schreiben( $Ergebnis, "   ", 10 );  
  if (substr($Ergebnis,2,2) != "03" or substr($Ergebnis,4,2) == "80") {
    $funktionen->log_schreiben( "Empfangene Daten sind falsch [03].", "   ", 1 );
    goto Ausgang;
  }


  $aktuelleDaten["Pack1"]["Spannung"] = hexdec( substr($Ergebnis,8,4))/100;
  $aktuelleDaten["Pack1"]["Strom"] = $funktionen->hexdecs( substr($Ergebnis,12,4))/100;
  $aktuelleDaten["Pack1"]["Ah_total"] = hexdec( substr($Ergebnis,16,4))/100;
  $aktuelleDaten["Pack1"]["Ah_nominal"] = hexdec( substr($Ergebnis,20,4))/100;
  $aktuelleDaten["Pack1"]["cycle"] = hexdec( substr($Ergebnis,24,4));
  $aktuelleDaten["Pack1"]["Cell16_Status.Text"] = base_convert(substr($Ergebnis,32,4),16,2);
  $aktuelleDaten["Pack1"]["Cell32_Status.Text"] = base_convert(substr($Ergebnis,36,4),16,2);
  $aktuelleDaten["Pack1"]["Fehler.Text"] = base_convert(substr($Ergebnis,40,4),16,2);
  $aktuelleDaten["Batterie"]["SOC"] = hexdec(substr($Ergebnis,46,2));
  $aktuelleDaten["Pack1"]["Anz_Zellen"] = hexdec(substr($Ergebnis,50,2));
  $aktuelleDaten["Pack1"]["Temp_Anz"] = hexdec(substr($Ergebnis,52,2));

  for ($i = 1; $i <= $aktuelleDaten["Pack1"]["Temp_Anz"]; $i++) {
    $aktuelleDaten["Pack1"]["Temp".$i] = (hexdec( substr($Ergebnis,(50+(4*$i)),4))/10) -273.15;
  }


  $aktuelleDaten["Batterie"]["Leistung"] =round(( $aktuelleDaten["Pack1"]["Spannung"] * $aktuelleDaten["Pack1"]["Strom"]),1);


  $CommandHex = "dd"."a5"."04"."00"."fffc"."77"; // JBD BMS send all
  $buffer = "";
  fputs($USB1, hex2bin($CommandHex));
  for ($i = 1; $i <= 30; $i++) {
    usleep(100000);
    $buffer .= fread($USB1, 1024);
    if (substr(bin2hex($buffer),0,2) == "00") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "77") {
      $buffer = substr($buffer,1);
    }
    if (substr(bin2hex($buffer),0,2) == "dd" and substr(bin2hex($buffer),-2) == "77") {
      break;
    }
  }
  // 4 abziehen, wegen Schleife darunter)
  $Ergebnis = bin2hex($buffer);
  $Ergebnis = substr($Ergebnis,0,(hexdec(substr($Ergebnis,6,2))*2)+14);
  $funktionen->log_schreiben( $Ergebnis, "   ", 10 );  
  if (substr($Ergebnis,2,2) != "04" or substr($Ergebnis,4,2) == "80") {
    $funktionen->log_schreiben( "Empfangene Daten sind falsch. [04]", "   ", 1 );
    goto Ausgang;
  }
  $Ergebnis = substr($Ergebnis,4);
  for ($i = 1; $i <= $aktuelleDaten["Pack1"]["Anz_Zellen"]; $i++) {
    $aktuelleDaten["Pack1"]["Zelle".$i] = hexdec( substr($Ergebnis,(4*$i),4))/1000;
  }



  stream_set_blocking($USB1, true);


  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/jdb_bms_math.php" )) {
    include 'jdb_bms_math.php'; // Falls etwas neu berechnet werden muss.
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

  if (date("Y.W") <= "2024.16") {
    // Woche 31
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  }
  else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Modell.Text"] = "JBD BMS 1 Pack";

  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"]+10);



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
if (isset($aktuelleDaten["Pack1"]["Spannung"])) {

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


$funktionen->log_schreiben( "---------   Stop   jbd_bms.php    ----------------------- ", "|--", 6 );
return;
?>
