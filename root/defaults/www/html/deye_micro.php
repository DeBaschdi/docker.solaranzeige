#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016-2020]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des Deye Micowechselrichter über das LAN
//  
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
$Timeout = 600000; // 0,6 Sekunden
$Version = "";
$Start = time( ); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben( "--- [Regler 96] --- Start  deye_micro.php --- [".$Dateidatum."] ----", "|--", 6 );
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale( LC_TIME, "de_DE.utf8" );

$funktionen->log_schreiben( "Hardware Version: ".$Platine, "o  ", 8 );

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


/*****************************************************************************
//  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
//  pro Tag zu speichern.
//  Achtung! Dieser Wert wird jeden Tag um Mitternacht auf 0 gesetzt.
//
*****************************************************************************/
$StatusFile = $Pfad."/database/".$GeraeteNummer.".WhProTag.txt";
if (file_exists($StatusFile)) {
  /***************************************************************************
  //  Daten einlesen ...
  ***************************************************************************/
  $aktuelleDaten["WattstundenGesamtHeute"] = file_get_contents($StatusFile);
  $aktuelleDaten["Summen"]["Wh_GesamtHeute"] = round($aktuelleDaten["WattstundenGesamtHeute"],2);
  $funktionen->log_schreiben("WattstundenGesamtHeute: ".$aktuelleDaten["WattstundenGesamtHeute"],"   ",8);
  if (empty($aktuelleDaten["WattstundenGesamtHeute"])){
      $aktuelleDaten["WattstundenGesamtHeute"] = 0;
  }
  if (date("H:i") == "00:00" or date("H:i") == "00:01") {   // Jede Nacht 0 Uhr
    $aktuelleDaten["WattstundenGesamtHeute"] = 0;       //  Tageszähler löschen
    $rc = file_put_contents($StatusFile,"0");
    $funktionen->log_schreiben("WattstundenGesamtHeute gelöscht.","    ",5);
  }
}
else {
  $aktuelleDaten["WattstundenGesamtHeute"] = 0;
  /***************************************************************************
  //  Inhalt der Status Datei anlegen.
  ***************************************************************************/
  $rc = file_put_contents($StatusFile,"0");
  if ($rc == false) {
    $funktionen->log_schreiben("Konnte die Datei x.WhProTag.txt nicht anlegen.","   ",5);
  }
}



if ( $funktionen->tageslicht() ) {

  //Create a UDP socket
  if (!($sock = socket_create( AF_INET, SOCK_DGRAM, SOL_UDP ))) {
    $errorcode = socket_last_error( );
    $errormsg = socket_strerror( $errorcode );
    $funktionen->log_schreiben( "UDP Socket konnte nicht geöffnet werden", "XX ", 3 );
    $funktionen->log_schreiben( "Kein Kontakt zur Wallbox ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
    $funktionen->log_schreiben( $errormsg, "XX ", 3 );
    goto Ausgang;
  }
  if (!socket_bind( $sock, "0.0.0.0", $WR_Port )) { // Bind an localhost
    $errorcode = socket_last_error( );
    $errormsg = socket_strerror( $errorcode );
    $funktionen->log_schreiben( "UDP Socket Bind Fehler", "XX ", 3 );
    $funktionen->log_schreiben( $errormsg, "XX ", 3 );
    goto Ausgang;
  }
  socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));  // 5
}
else {
  $funktionen->log_schreiben( "Es ist dunkel... ", "X  ", 7 );
  goto Ausgang;
}

$funktionen->log_schreiben( "UDP localhost Socket Bind OK. Port: ".$WR_Port." ID: ".$WR_ID, "   ", 7 );

/***************************************************************************
//  Einen Befehl senden
//
//  ist noch nicht implementiert
// 
//
***************************************************************************/
if (file_exists( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" )) {
// Wird noch nicht benutzt 
//
}
$i = 1;
do {
  $i++;
  if ($i > 10) {
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Produkt.Text"] = "Deye";

  /***************************************************************************
  //  Ab hier wird der Microwechselrichter ausgelesen.
  //
  ***************************************************************************/
  //  Vorbereitung zur Abfrage
  $data = "WIFIKIT-214028-READ";  // Command => "WIFIKIT-214028-READ"
  $funktionen->log_schreiben( "Vorbereiten zur Abfrage: ".$data, "   ", 9 );
  for ($t = 1; $t < 4; $t++) {
    socket_sendto( $sock, $data, strlen( $data ), 0, $WR_IP, $WR_Port );
    usleep( $Timeout );
    // Bis zu 3 mal wird der Befehl gesendet.
    // Receive some data
    // $rc = socket_recvfrom($sock, $buf, 512, MSG_DONTWAIT, $WR_IP, $WR_Port);
    socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));
    $rc = socket_recvfrom( $sock, $buf, 512, 0, $WR_IP, $WR_Port );
    if ($rc > 0) {
      $buf = "";
      socket_sendto( $sock, "+ok", strlen( "+ok" ), 0, $WR_IP, $WR_Port );
      usleep( $Timeout );
      break; 
    }
    elseif ($t == 3 and $i < 3) {
      $funktionen->log_schreiben( "Lesefehler! Neuer Versuch." , "   ", 7);
      continue 2;
    }
    else {
      $err = socket_last_error();
      $errormsg = socket_strerror($err);
      $funktionen->log_schreiben( "Fehler Antwort vom Inverter: ".$errormsg, "   ", 6 );
      $funktionen->log_schreiben( "Lesefehler! Ausgang." , "   ", 7);
      goto Ausgang;
    }
  }
  sleep(2);

  $buf = "";
  $rc = 0;
  $Befehl["ATCMD"] = "AT+INVDATA=8,";
  $Befehl["DeviceID"] = $WR_ID;
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "0000"; // in HEX
  $Befehl["RegisterCount"] = "0012";   // in HEX

  $BefehlBin = hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] );
  $CRC = bin2hex($funktionen->crc16( $BefehlBin ));
  $ATBefehl = $Befehl["ATCMD"].$Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$CRC;
  $ATBefehl = $ATBefehl."\n";
  $OK = false;
  $buffer = "";
  for ($t = 1; $t < 4; $t++) {
    // Bis zu 3 mal wird der Befehl gesendet.
    socket_sendto( $sock, $ATBefehl, strlen( $ATBefehl ), 0, $WR_IP, $WR_Port );
    usleep( $Timeout );
    // Receive some data
    // $rc = socket_recvfrom($sock, $buf, 512, MSG_DONTWAIT, $WR_IP, $WR_Port);
    socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));
    $rc = socket_recvfrom( $sock, $buf, 512, 0, $WR_IP, $WR_Port );
    $buffer = $buffer.str_replace("\x10","",$buf);
    $funktionen->log_schreiben( "rc: ".$rc." ".str_replace("\x10","",$buf), __LINE__, 10 );
    if ($rc == 131 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
    if (substr($buf,0,4) == "+ERR") {
      continue;
    }
    if ($rc == 90 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      $aktuelleDaten["Info"]["Produkt.Text"] = "Deye kompatibler WR";
      break;
    }
  }
  if ($OK) {
    $aktuelleDaten["Info"]["Geraetetyp.Text"] = substr($data, 0, 4);
    if (is_numeric($funktionen->hex2string(substr($data,12,20)))) {
      $aktuelleDaten["Info"]["Seriennummer"] = $funktionen->hex2string(substr($data,12,20));
    } 
    else {
      $aktuelleDaten["Info"]["Seriennummer.Text"] = $funktionen->hex2string(substr($data,12,20));
    }
    $aktuelleDaten["Info"]["Firmware.Text"] = substr($data, 52, 4);
    $aktuelleDaten["Info"]["SollLeistung"] = hexdec(substr($data,64,4))/10;
    $funktionen->log_schreiben( "Sollleistung: ".$aktuelleDaten["Info"]["SollLeistung"].", Firmware Version: ".$aktuelleDaten["Info"]["Firmware.Text"] , "   ", 7);
  }
  else {
    $funktionen->log_schreiben( "Lesefehler! Neuer Versuch." , "   ", 7);
    continue;
  }


  $Befehl["RegisterAddress"] = "0028"; // in HEX
  $Befehl["RegisterCount"] = "0001";   // in HEX

  $BefehlBin = hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] );
  $CRC = bin2hex($funktionen->crc16( $BefehlBin ));
  $ATBefehl = $Befehl["ATCMD"].$Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$CRC;
  $ATBefehl = $ATBefehl."\n";
  $OK = false;
  for ($t = 1; $t < 4; $t++) {
    // Bis zu 3 mal wird der Befehl gesendet.
    socket_sendto( $sock, $ATBefehl, strlen( $ATBefehl ), 0, $WR_IP, $WR_Port );
    usleep( $Timeout );
    // Receive some data
    // $rc = socket_recvfrom($sock, $buf, 512, MSG_DONTWAIT, $WR_IP, $WR_Port);
    socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));
    $rc = socket_recvfrom( $sock, $buf, 512, 0, $WR_IP, $WR_Port );
    $funktionen->log_schreiben( "rc: ".$rc." ".str_replace("\x10","",$buf), __LINE__, 10 );
    if ($rc == 29 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
    if ($rc == 22 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
  }
  if ($OK) {
    $aktuelleDaten["AC"]["Drosselung"] = hexdec(substr($data, 0, 4));
    $aktuelleDaten["AC"]["Leistungsanpassung"] = ($aktuelleDaten["Info"]["SollLeistung"] * $aktuelleDaten["AC"]["Drosselung"])/100;
  }
  else {
    $funktionen->log_schreiben( "Lesefehler! Neuer Versuch." , "   ", 7);
    continue;
  }


  $buf = "";
  $OK = false;
  $Befehl["RegisterAddress"] = "003B"; // in HEX
  $Befehl["RegisterCount"] = "0020";   // in HEX
  $BefehlBin = hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] );
  $CRC = bin2hex($funktionen->crc16( $BefehlBin ));
  $ATBefehl = $Befehl["ATCMD"].$Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$CRC;
  $ATBefehl = $ATBefehl."\n";
  $OK = false;
  for ($t = 1; $t < 4; $t++) {
    // Bis zu 3 mal wird der Befehl gesendet.
    socket_sendto( $sock, $ATBefehl, strlen( $ATBefehl ), 0, $WR_IP, $WR_Port );
    usleep( $Timeout );
    // Receive some data
    // $rc = socket_recvfrom($sock, $buf, 512, MSG_DONTWAIT, $WR_IP, $WR_Port);
    socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));
    $rc = socket_recvfrom( $sock, $buf, 1500, 0, $WR_IP, $WR_Port );
    $funktionen->log_schreiben( "rc: ".$rc." ".str_replace("\x10","",$buf), __LINE__, 10 );
    if ($rc == 209 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
    if ($rc == 142 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
  }
  if ($OK) {
    $aktuelleDaten["Service"]["Status"] = substr($data, 0, 4);
    if (hexdec(substr($data,8,4)) > 0) {
      $aktuelleDaten["Summen"]["Wh_GesamtHeute"] = hexdec(substr($data,8,4))*100;
    }
    $aktuelleDaten["Summen"]["Wh_Gesamt"] = (hexdec(substr($data,16,4))*100 + hexdec(substr($data,20,4))*100);
    $aktuelleDaten["Summen"]["PV1_Wh_Gesamt"] = hexdec(substr($data,24,4))*100;
    $aktuelleDaten["Summen"]["PV2_Wh_Gesamt"] = hexdec(substr($data,28,4))*100;
    $aktuelleDaten["Summen"]["PV3_Wh_Gesamt"] = hexdec(substr($data,32,4))*100;
    $aktuelleDaten["Summen"]["PV4_Wh_Gesamt"] = hexdec(substr($data,36,4))*100;
    $aktuelleDaten["AC"]["Spannung"] = hexdec(substr($data,56,4))/10;
    $aktuelleDaten["AC"]["Strom"] = hexdec(substr($data,68,4))/10;
    $aktuelleDaten["AC"]["Frequenz"] = hexdec(substr($data,80,4))/100;
    $aktuelleDaten["AC"]["Leistung"] = round((hexdec(substr($data,108,4))/10 + hexdec(substr($data,112,4))/10),1);
    if ($rc == 142) {
      $aktuelleDaten["Service"]["Temperatur"] = 0;
    }
    else {
      $aktuelleDaten["Service"]["Temperatur"] = ($funktionen->hexdecs(substr($data,124,4))/100)-10;
      $funktionen->log_schreiben( "Temperatur?? Hexwert: ".substr($data,124,4) , "   ", 7);
    } 
  }
  else {
    $funktionen->log_schreiben( "Lesefehler! Neuer Versuch." , "   ", 7);
    continue;
  }



  $buf = "";
  $OK = false;
  $Befehl["RegisterAddress"] = "006D"; // in HEX
  $Befehl["RegisterCount"] = "0010";   // in HEX
  $BefehlBin = hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] );
  $CRC = bin2hex($funktionen->crc16( $BefehlBin ));
  $ATBefehl = $Befehl["ATCMD"].$Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$CRC;
  $ATBefehl = $ATBefehl."\n";
  $OK = false;
  for ($t = 1; $t < 4; $t++) {
    // Bis zu 3 mal wird der Befehl gesendet.
    socket_sendto( $sock, $ATBefehl, strlen( $ATBefehl ), 0, $WR_IP, $WR_Port );
    usleep( $Timeout );
    // Receive some data
    // $rc = socket_recvfrom($sock, $buf, 512, MSG_DONTWAIT, $WR_IP, $WR_Port);
    socket_set_option( $sock, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 5, "usec" => 0));
    $rc = socket_recvfrom( $sock, $buf, 1500, 0, $WR_IP, $WR_Port );
    $funktionen->log_schreiben( "rc: ".$rc." ".str_replace("\x10","",$buf), __LINE__, 10 );
    if ($rc == 119 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
    if ($rc == 82 and substr($buf,0,3) == "+ok") {
      $buffer = str_replace("\x10","",$buf);
      $data = substr($buffer,strpos($buffer,"=")+7);
      $OK = true;
      break;
    }
  }
  if ($OK) {
    $aktuelleDaten["PV"]["PV1_Spannung"] = hexdec(substr($data, 0, 4))/10;
    $aktuelleDaten["PV"]["PV1_Strom"] = hexdec(substr($data,4,4))/10;
    $aktuelleDaten["PV"]["PV1_Leistung"] = round($aktuelleDaten["PV"]["PV1_Spannung"] * $aktuelleDaten["PV"]["PV1_Strom"],1);
    $aktuelleDaten["PV"]["PV2_Spannung"] = hexdec(substr($data,8,4))/10;
    $aktuelleDaten["PV"]["PV2_Strom"] = hexdec(substr($data,12,4))/10;
    $aktuelleDaten["PV"]["PV2_Leistung"] = round($aktuelleDaten["PV"]["PV2_Spannung"] * $aktuelleDaten["PV"]["PV2_Strom"],1);
    $aktuelleDaten["PV"]["PV3_Spannung"] = hexdec(substr($data,16,4))/10;
    $aktuelleDaten["PV"]["PV3_Strom"] = hexdec(substr($data,20,4))/10;
    $aktuelleDaten["PV"]["PV3_Leistung"] = round($aktuelleDaten["PV"]["PV3_Spannung"] * $aktuelleDaten["PV"]["PV3_Strom"],1);
    $aktuelleDaten["PV"]["PV4_Spannung"] = hexdec(substr($data,24,4))/10;
    $aktuelleDaten["PV"]["PV4_Strom"] = hexdec(substr($data,28,4))/10;
    $aktuelleDaten["PV"]["PV4_Leistung"] = round($aktuelleDaten["PV"]["PV4_Spannung"] * $aktuelleDaten["PV"]["PV4_Strom"],1);
  }
  else {
    $funktionen->log_schreiben( "Lesefehler! Neuer Versuch." , "   ", 7);
    continue;
  }

  if ($t == 3) {
    $i++;
    sleep( 1 );
    continue;
  }
  socket_close( $sock );

  $aktuelleDaten["PV"]["Leistung"] = ($aktuelleDaten["PV"]["PV1_Leistung"] + $aktuelleDaten["PV"]["PV2_Leistung"] + $aktuelleDaten["PV"]["PV3_Leistung"] + $aktuelleDaten["PV"]["PV4_Leistung"]);

  if (empty($aktuelleDaten["Info"]["Seriennummer"])) {
    $funktionen->log_schreiben( "Lesefehler! Exit." , "   ", 5);
    goto Ausgang;
  }


  $FehlermeldungText = "";


  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Modell.Text"] = "Microwechselrichter";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);


  if (date( "Y.W" ) <= "2024.37") {
    // Woche xx
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/deye_micro_math.php" )) {
    include 'deye_micro_math.php'; // Falls etwas neu berechnet werden muss.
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
    $rc = $funktionen->influx_local( $aktuelleDaten );
  }

  if (is_file( $Pfad."/1.user.config.php" )) {
    // Ausgang Multi-Regler-Version
    $Zeitspanne = (7 - (time( ) - $Start));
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
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 5 );
    break;
  }
  $i++;
} while (($Start + 54) > time( ));

/***********/

if (isset($aktuelleDaten["PV"]["Leistung"])) {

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

/*****************************************************************************
//  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
//  pro Tag zu speichern.
//  Achtung! Dieser Wert wird jeden Tag um Mitternacht auf 0 gesetzt.
//  Leistung in Watt / 60 Minuten, da 60 mal in der Stunde addiert wird.
*****************************************************************************/
if (file_exists($StatusFile)) {
  /***************************************************************************
  //  Daten einlesen ...   ( Watt * Stunden ) pro Tag = Wh
  ***************************************************************************/
  $whProTag = file_get_contents($StatusFile);
  // aktuellen Wert in die Datei schreiben:
  $whProTag = ($whProTag + ($aktuelleDaten["PV"]["Leistung"]/60));
  $rc = file_put_contents($StatusFile,$whProTag);
  $funktionen->log_schreiben("WattstundenGesamtHeute: ".round($whProTag,2),"   ",5);
}

/*******/
Ausgang:
/*******/

if (is_resource($sock)) {
  fclose($sock);
}

$funktionen->log_schreiben( "-----------------   Stop   deye_micro.php   ------------------- ", "|--", 6 );
return;
?>
