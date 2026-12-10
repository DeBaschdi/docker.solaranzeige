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
//  Es dient dem Auslesen von Shelly H&T Sensoren mit WLAN Schnittstelle
//  die sich sporadisch selber melden.
/********************************************************************************
//  Tracelevel:
//  0 = keine LOG Meldungen
//  1 bis 9 (normal ist 7)
//  10 = Debugging
//
//  Die Shelly Geräte senden unterschiedliche Daten:
//  -------------------------------------------------
//  $_GET["hum"]
//  $_GET["temp"]
//  $_GET["id"]
//
//  $_SERVER["REMOTE_ADDR"]
//  $_SERVER["REMOTE_USER"]
//
//  Hier kann die Datenbank und das Measurement geändert werden.
//  $DatenbanknameNeu = "shelly";
//  $MeasurementNeu = "shellyHT";
********************************************************************************/
$Tracelevel = 7;
$DatenbanknameNeu = "";
$MeasurementNeu = "";
/*******************************************************************************/
// error_reporting(E_ERROR | E_WARNING | E_PARSE | E_NOTICE | E_STRICT);
$Pfad = dirname( __FILE__ );
require_once ($Pfad."/phpinc/funktionen.inc.php");
$funktionen = new funktionen( );

if (empty($DatenbanknameNeu)) {
  $Datenbankname = "solaranzeige";
}
else {
  $Datenbankname = $DatenbanknameNeu;
  $funktionen->log_schreiben("Neuer Datenbankname: ".$Datenbankname , "H&T", 6 );
}

$funktionen->log_schreiben( print_r($_GET,1), "H&T", 9 );

$URL = "status";
$Daten = $funktionen->read( $_SERVER["REMOTE_ADDR"], 80, $URL );
$funktionen->log_schreiben( "Variable: ".print_r( $Daten, 1 ), "    ", 9 );
if (isset($Daten["tmp"]["tC"])) {
  $Luftfeuchte = $Daten["hum"]["value"];
  $Batterie = $Daten["bat"]["voltage"];
  $Grund = $Daten["act_reasons"]["0"];
  $Temperatur = $Daten["tmp"]["tC"];
  $Valid = $Daten["is_valid"];

  if (empty($MeasurementNeu)) {
    $Measurement = str_replace( "-", "", $_GET["id"] );
  }
  else {
    $Measurement = $MeasurementNeu;
  }
  if ((int) $Valid == 1) {
    $query = $Measurement." Luftfeuchte=".$Luftfeuchte.",Batterie=".$Batterie.",Temperatur=".$Temperatur.",Grund=\"".$Grund."\"";
    $ch = curl_init( 'http://localhost/write?db='.$Datenbankname.'&precision=s' );
    $rc = datenbank( $ch, $query );
  }
  $funktionen->log_schreiben( "Daten empfangen. Grund: ".$Grund.", Temperatur: ".$Temperatur." °C, Batterie: ".$Batterie." Volt", "H&T", 5 );
  $funktionen->log_schreiben( "Wifi Signalstärke: ".$Daten["wifi_sta"]["rssi"], "H&T", 7 );
  $funktionen->log_schreiben( "Measurement: ".$Measurement, "H&T", 5 );
}
else {
    $Temperatur = 0;
    $Luftfeuchte = 0;
    $Batterie = 0;
    $Batteriestatus = 0;
    $Stromversorgung = 0;
  //
  $URL = "rpc/shelly.getstatus";
  $Daten = $funktionen->read( $_SERVER["REMOTE_ADDR"], 80, $URL );
  if (isset($Daten["temperature:0"])) {
    $Temperatur = $Daten["temperature:0"]["tC"];
  }
  if (isset($Daten["humidity:0"])) {
    $Luftfeuchte = $Daten["humidity:0"]["rh"];
  }
  if (isset($Daten["devicepower:0"])) {
    $Batterie = $Daten["devicepower:0"]["battery"]["V"];
    $Batteriestatus = $Daten["devicepower:0"]["battery"]["percent"];
    $Stromversorgung = $Daten["devicepower:0"]["external"]["present"];
  }
  if (empty($MeasurementNeu)) {
    $Measurement = "plusht".substr($_GET["id"],-3);
  }
  else {
    $Measurement = $MeasurementNeu;
  }

  if (isset($Daten["temperature:0"])) {
    $query = $Measurement." Luftfeuchte=".$Luftfeuchte.",Batterie=".$Batterie.",Temperatur=".$Temperatur.",Luftfeuchte=".$Luftfeuchte.",Batteriestatus=".$Batteriestatus.",Stromversorgung=".$Stromversorgung."\n";
    $ch = curl_init( 'http://localhost/write?db='.$Datenbankname.'&precision=s' );
    $rc = datenbank( $ch, $query );
  }
  $funktionen->log_schreiben( "Daten empfangen. Luftfeuchte: ".$Luftfeuchte.", Temperatur: ".$Temperatur." °C, Batterie: ".$Batterie." Volt", "H&T", 5 );
  $funktionen->log_schreiben( "Wifi Signalstärke: ".$Daten["wifi"]["rssi"], "H&T", 7 );
  $funktionen->log_schreiben( "Measurement: ".$Measurement, "H&T", 5 );
}

if (date( "Y.W" ) <= "2024.10") {
  // Woche xx
  $funktionen->log_schreiben( "Datenbankergebnis: ".print_r($rc,1)." Query: ".$query, "H&T", 5 );
}
else {
  $funktionen->log_schreiben( "Datenbankergebnis: ".print_r($rc,1)." Query: ".$query, "H&T", 8 );
}



?>
<!DOCTYPE html>
<html>
<head>
<meta content="text/html; charset=ISO-8859-1" http-equiv="content-type">
<title>Logging</title></head>
<body>
OK.
</body></html>
<?php
return;

/********************************/
function datenbank( $ch, $query = "" ) {
  $Ergebnis = array();
  $Ergebnis["Ausgabe"] = false;
  curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
  curl_setopt( $ch, CURLOPT_TIMEOUT, 15 ); //timeout in second s
  curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 12 );
  curl_setopt( $ch, CURLOPT_PORT, 8086 );
  curl_setopt( $ch, CURLOPT_POSTFIELDS, $query );
  curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
  $Ergebnis["result"] = curl_exec( $ch );
  $Ergebnis["rc_info"] = curl_getinfo( $ch );
  $Ergebnis["JSON_Ausgabe"] = json_decode( $Ergebnis["result"], true, 10 );
  $Ergebnis["errorno"] = curl_errno( $ch );
  if ($Ergebnis["rc_info"]["http_code"] == 200 or $Ergebnis["rc_info"]["http_code"] == 204) {
    $Ergebnis["Ausgabe"] = true;
  }
  curl_close( $ch );
  unset($ch);
  return $Ergebnis;
}

?>