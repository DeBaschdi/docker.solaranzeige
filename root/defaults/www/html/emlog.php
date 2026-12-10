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
//  Es dient dem Auslesen des Ahoy DTU über das LAN.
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
$RemoteDaten = true;
$aktuelleDaten = array();
$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "-------------------   Start  emlog.php   --------------------- ", "|--", 6 );
$funktionen->log_schreiben( "Zentraler Timestamp: ".$zentralerTimestamp, "   ", 8 );
$aktuelleDaten["Info"]["zentralerTimestamp"] = $zentralerTimestamp;
$Version = "";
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
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

$COM = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 );
if (!is_resource( $COM )) {
  $funktionen->log_schreiben( "Kein Kontakt zur OpenDTU ".$WR_IP."  Port: ".$WR_Port, "XX ", 3 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 3 );
  goto Ausgang;
}
$k = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 9 );

  /****************************************************************************
  //  Ab hier wird der Emlog ausgelesen.
  //
  ****************************************************************************/
  for ($t = 1; $t < 5; $t++) {
    $URL = "pages/getinformation.php?heute&datum=".date( "Ymd" )."&meterindex=".$t;
    $Daten = $funktionen->read( $WR_IP, $WR_Port, $URL );
    if ($Daten === false) {
      $funktionen->log_schreiben( "Parameter sind falsch... nochmal lesen.", "   ", 3 );
      if ($i >= 2) {
        $funktionen->log_schreiben( var_export( $funktionen->read( $WR_IP, $WR_Port, $URL ), 1 ), "o=>", 9 );
        break;
      }
      $i++;
      continue;
    }
    $aktuelleDaten["Zaehler".$t]["Bezug_Zaehlerstand_Gesamt"] = $Daten["Stand180"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Zaehlerstand_Tarif1"] = $Daten["Stand181"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Zaehlerstand_Tarif2"] = $Daten["Stand182"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Zaehlerstand_Gesamt"] = $Daten["Stand280"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Zaehlerstand_Tarif1"] = $Daten["Stand281"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Zaehlerstand_Tarif2"] = $Daten["Stand282"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Leistung_Gesamt"] = $Daten["Leistung170"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Leistung_R"] = $Daten["Leistung171"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Leistung_S"] = $Daten["Leistung172"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Leistung_T"] = $Daten["Leistung173"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Leistung_Gesamt"] = $Daten["Leistung270"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Leistung_R"] = $Daten["Leistung271"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Leistung_S"] = $Daten["Leistung272"];
    $aktuelleDaten["Zaehler".$t]["Lieferung_Leistung_T"] = $Daten["Leistung273"];
    $aktuelleDaten["Zaehler".$t]["Bezug_Energie_Gesamt"] = round( $Daten["Kwh180"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Bezug_Energie_Tarif1"] = round( $Daten["Kwh181"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Bezug_Energie_Tarif2"] = round( $Daten["Kwh182"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Energie_Gesamt_Heute"] = round( $Daten["Kwh280"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Energie_Tarif1_Heute"] = round( $Daten["Kwh281"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Energie_Tarif2_Heute"] = round( $Daten["Kwh282"] * 1000, 3 );
    $aktuelleDaten["Zaehler".$t]["Bezug_Betrag_Gesamt"] = round( $Daten["Betrag180"], 2 );
    $aktuelleDaten["Zaehler".$t]["Bezug_Betrag_Tarif1"] = round( $Daten["Betrag181"], 2 );
    $aktuelleDaten["Zaehler".$t]["Bezug_Betrag_Tarif2"] = round( $Daten["Betrag182"], 2 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Betrag_Gesamt"] = round( $Daten["Betrag280"], 2 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Betrag_Tarif1"] = round( $Daten["Betrag281"], 2 );
    $aktuelleDaten["Zaehler".$t]["Lieferung_Betrag_Tarif2"] = round( $Daten["Betrag282"], 2 );
    $aktuelleDaten["Zaehler".$t]["Waehrung.Text"] = $Daten["Waehrung"];
  }

  /***************************************************************************
  //  Ende Laderegler auslesen
  ***************************************************************************/
  $FehlermeldungText = "";

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Modell.Text"] = "Emlog";
  $aktuelleDaten["Info"]["zentralerTimestamp"] = ($aktuelleDaten["Info"]["zentralerTimestamp"] + 10);

  /***************************************************************************/
  if (date( "Y.W" ) <= "2023.46") {
    // Woche 46
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/emlog_math.php" )) {
    include 'emlog_math.php'; // Falls etwas neu berechnet werden muss.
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
  else {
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
    $funktionen->log_schreiben( "Schleife: ".($k)." Zeitspanne: ".(floor( (56 - (time( ) - $Start)) / ($Wiederholungen - $k + 1))), "   ", 9 );
    sleep( floor( (56 - (time( ) - $Start)) / ($Wiederholungen - $k + 1)));
  }
  if ($Wiederholungen <= $k or $k >= 6) {
    $funktionen->log_schreiben( "Schleife ".$k." Ausgang...", "   ", 5 );
    break;
  }
  $k++;
} while (($Start + 54) > time( ));
if (isset($aktuelleDaten["Zaehler".$WR_Adresse]["Bezug_Zaehlerstand_Gesamt"])) {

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
/******/

if (is_resource($COM)) {
  fclose($COM);
}


$funktionen->log_schreiben( "-------------------   Stop   emlog.php   ---------------------- ", "|--", 6 );
return;
?>
