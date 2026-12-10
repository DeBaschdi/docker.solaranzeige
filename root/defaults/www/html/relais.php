#!/usr/bin/php
<?php

/****************************************************************************
//  Solaranzeige.de                              (c) Ulrich Kunz 2016 - 2023
//  Stromdaten von der Strombörse sammeln für die Solaranzeige
//  Die Konfiguration steht in der tibberSteuerung.ini
//  Beschreibung der Steuerung:
//
//
//
//
//
//
*****************************************************************************
//  Tracelevel:
//  0 = keine LOG Meldungen
//  1 = Nur Fehlermeldungen
//  2 = Fehlermeldungen und Warnungen
//  3 = Fehlermeldungen, Warnungen und Informationen
//  4 = Debugging
*****************************************************************************/
$Tracelevel = 4;
chdir( "/var/www/html/" );
setlocale( LC_TIME, NULL ); // Damit der Wochentag in Deutsch geschrieben wird.
if (isset($argv[1])) {
  // Es wurde ein Argument mit aufgegeben. 
  $Relaisnummer = $argv[1];
}

if (isset($argv[2])) {
  // Es wurde ein Argument mit aufgegeben. 
  $Kontakt = strtolower($argv[2]);
}

/*****************************************************************************
//  Auslesen der INI Datei um die Steuerungsgrundlagen zu erfahren.
*****************************************************************************/
$INI_Datei = "strompreisSteuerung.ini";
if (is_file( $INI_Datei )) {
  $INI_Daten = ini_lesen( $INI_Datei );
  if ($INI_Daten == false) {
    exit;
  }
}
else {
  exit;
}
$LogDateiName = $INI_Daten["Allgemein"]["Logdatei"];
log_schreiben( "", "STRT", "", $Tracelevel, 1 );

/******************************************************************************
// RELAIS    RELAIS    RELAIS    RELAIS    RELAIS    RELAIS    RELAIS    RELAIS
// Hier werden alle Relais ausgelesen und die Kontaktstellung bestimmt
// $Relais[1]["Kontakt"] == 1
// $i = Relaisnummer!
******************************************************************************/
for ($i = 1; $i <= count( $INI_Daten["Relais"]["Name"] ); $i++) {
  $Relais[$i]["Aktiv"] = true;
  if (strtoupper( $INI_Daten["Relais"]["Aktiv"][$i] ) == "JA") {
    $Relais[$i] = relaisStatus( $INI_Daten["Relais"], $i );
    $Relais[$i]["Kontakt_neu"] = $Relais[$i]["Kontakt"];
    if (isset($Relais[$i]["Fehlermeldung"])) {
      log_schreiben( "Relais ".$i." Kontakt: ".$Relais[$i]["Fehlermeldung"], "", __LINE__, $Tracelevel, 1 );
      $Relais[$i]["Aktiv"] = false;
      log_schreiben( "Programm beendet.", "", __LINE__, $Tracelevel, 1 );
      goto Ausgang;
    }
  }
  else {
    $Relais[$i]["Aktiv"] = false;
  }
}


if (isset($Relaisnummer)) {
  if (isset($Kontakt)) {
    $INI_Daten["Relais"]["Schalten"][$Relaisnummer] = $Kontakt;
  }
  else {
    $INI_Daten["Relais"]["Schalten"][$Relaisnummer] = "toggle";
  }
  print_r(relaisSchalten($INI_Daten["Relais"],$Relaisnummer));
}
else {
  for ($i = 1; $i <= count( $INI_Daten["Relais"]["Name"] ); $i++) {
    if (strtoupper($INI_Daten["Relais"]["Aktiv"][$i]) == "JA" ) {
      $INI_Daten["Relais"]["Schalten"][$i] = "toggle";
      print_r(relaisSchalten($INI_Daten["Relais"],$i));
   }
  }
}

/*************/
Ausgang:

/*************/
log_schreiben( "", "STOP", "", $Tracelevel, 1 );

/*************/
exit;

/**************************************************************************
//  ENDE   ENDE   ENDE   ENDE   ENDE   ENDE   ENDE   ENDE   ENDE   ENDE
**************************************************************************/
/**************************************************************************
//  Funktionen für den Script
//
**************************************************************************/
function sort_col( $table, $colname ) {
  $tn = $ts = $temp_num = $temp_str = array();
  foreach ($table as $key => $row) {
    if (is_numeric( substr( $row[$colname], 0, 1 ))) {
      $tn[$key] = $row[$colname];
      $temp_num[$key] = $row;
    }
    else {
      $ts[$key] = $row[$colname];
      $temp_str[$key] = $row;
    }
  }
  unset($table);
  array_multisort( $tn, SORT_ASC, SORT_NUMERIC, $temp_num );
  array_multisort( $ts, SORT_ASC, SORT_STRING, $temp_str );
  return array_merge( $temp_num, $temp_str );
}

/**************************************************************************
//  Datenbankfunktionen
//
**************************************************************************/
function datenbank( $Daten ) {
  $Daten["INIT"] = 'http://'.$Daten["InfluxAdresse"].'/'.$Daten["RW"].'?db='.$Daten["InfluxDBLokal"].'&precision=s';
  $Ergebnis = array();
  $Ergebnis["Ausgabe"] = false;
  if ($Daten["GET_POST"] == "GET") {
    $URL = "&q=".urlencode( $Daten["URL"] );
    $ch = curl_init( $Daten["INIT"].$URL );
    curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "GET" );
    curl_setopt( $ch, CURLOPT_TIMEOUT, 15 ); //timeout in second s
    curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 12 );
    curl_setopt( $ch, CURLOPT_PORT, $Daten["InfluxPort"] );
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
  }
  else {
    $ch = curl_init( $Daten["INIT"] );
    curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
    curl_setopt( $ch, CURLOPT_TIMEOUT, 15 ); //timeout in second s
    curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 12 );
    curl_setopt( $ch, CURLOPT_PORT, $Daten["InfluxPort"] );
    curl_setopt( $ch, CURLOPT_POSTFIELDS, $Daten["Daten"] );
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
  }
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

/**************************************************************************
//  Tibber Daten lesen
**************************************************************************/
function curl_daten_senden( $daten ) {
  $ch = curl_init( $daten["URL"] );
  curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $daten["GET_POST"] );
  curl_setopt( $ch, CURLOPT_TIMEOUT, 4 ); //timeout in second s
  curl_setopt( $ch, CURLOPT_HTTPHEADER, $daten["HTTPHeader"] );
  curl_setopt( $ch, CURLOPT_POSTFIELDS, $daten["Daten"] );
  curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
  $result = curl_exec( $ch );
  $rc_info = curl_getinfo( $ch );
  if (curl_errno( $ch )) {
    $Meldung = "Curl Fehler! Daten nicht empfangen! ".curl_error( $ch );
  }
  elseif ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
    $Meldung = json_decode( $result, true );
  }
  else {
    $Meldung = "Curl Fehler! Daten nicht empfangen! Info: ".trim( $result );
  }
  return $Meldung;
}

/**************************************************************************
//  INI Datei lesen. Ausgabe ist ein Array
**************************************************************************/
function ini_lesen( $INI_Datei ) {
  $ini = array();
  if (file_exists( $INI_Datei )) {
    $ini = parse_ini_file( $INI_Datei, true, INI_SCANNER_TYPED );
    return $ini;
  }
  return false;
}

/**************************************************************************
//  Relaisstatus auslesen
**************************************************************************/
function relaisStatus( $Relais, $Nummer ) {
  $daten["GET_POST"] = "GET";
  $daten["HTTPHeader"] = array();
  $daten["Daten"] = "";
  $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/rpc/Shelly.GetStatus";
  $rc_json = curl_daten_senden( $daten );
  if (is_array( $rc_json )) {
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS 1PM") {
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Leistung"] = (int) $rc_json["switch:0"]["apower"];
      $ausgabe["Spannung"] = $rc_json["switch:0"]["voltage"];
      $ausgabe["Strom"] = $rc_json["switch:0"]["current"];
      $ausgabe["Energie"] = $rc_json["switch:0"]["aenergy"]["total"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS 1") {
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS PLUG S") {
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Leistung"] = (int) $rc_json["switch:0"]["apower"];
      $ausgabe["Spannung"] = $rc_json["switch:0"]["voltage"];
      $ausgabe["Strom"] = $rc_json["switch:0"]["current"];
      $ausgabe["Energie"] = $rc_json["switch:0"]["aenergy"]["total"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }

  }
  else {
    $ausgabe["Fehlermeldung"] = $rc_json;
  }
  return $ausgabe;
}

/**************************************************************************
//  Relais schalten
//  Timer auf 1 Stunde uns 10 Sekunden stellen.
**************************************************************************/
function relaisSchalten( $Relais, $Nummer ) {
  $daten["GET_POST"] = "GET";
  $daten["HTTPHeader"] = array();
  $daten["Daten"] = "";
  if (strtolower( $Relais["Schalten"][$Nummer] ) == "on") {
    $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/relay/0?turn=".strtolower( $Relais["Schalten"][$Nummer] );
    if (strtolower( $Relais["Autotimer"][$Nummer] ) == "ja") {
      $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/relay/0?timer=3600&turn=".strtolower( $Relais["Schalten"][$Nummer] );
    }
  }
  else {
    $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/relay/0?turn=".strtolower( $Relais["Schalten"][$Nummer] );
  }
  $rc_json = curl_daten_senden( $daten );
  if (is_array( $rc_json )) {
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS 1PM") {
      $ausgabe["Kontakt"] = (int) $rc_json["ison"];
      $ausgabe["Timer"] = $rc_json["has_timer"];
      $ausgabe["RestZeit"] = $rc_json["timer_remaining"];
    }
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS 1") {
      $ausgabe["Kontakt"] = (int) $rc_json["ison"];
      $ausgabe["Timer"] = $rc_json["has_timer"];
      $ausgabe["RestZeit"] = $rc_json["timer_remaining"];
    }
    if (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS PLUG S") {
      $ausgabe["Kontakt"] = (int) $rc_json["ison"];
      $ausgabe["Timer"] = $rc_json["has_timer"];
      $ausgabe["RestZeit"] = $rc_json["timer_remaining"];
    }
  }
  else {
    $ausgabe["Fehlermeldung"] = $rc_json;
  }
  return $ausgabe;
}

/**************************************************************************
//  Log Eintrag in die Logdatei schreiben
//  $LogMeldung = Die Meldung ISO Format
//  $Tracelevel = 1 Es sollen nur Fehler gelogt werden.
//  $Loglevel = 2   Loglevel 1-4   4 = Trace
**************************************************************************/
function log_schreiben( $LogMeldung, $Titel = "", $Line = 0, $Tracelevel = 1, $Loglevel = 1, $UTF8 = 0 ) {
  global $LogDateiName;
  if (strlen( $Titel ) < 4) {
    switch ($Loglevel) {

      case 1:
        $Titel = "ERRO";
        break;

      case 2:
        $Titel = "INFO";
        break;

      case 3:
        $Titel = "INFO";
        break;

      case 4:
        $Titel = "TRCE";
        break;

      default:
        $Titel = "    ";
        break;
    }
  }
  if ($Loglevel <= $Tracelevel) {
    if ($UTF8) {
      $LogMeldung = utf8_encode( $LogMeldung );
    }
    if ($handle = fopen( $LogDateiName, 'a' )) {
      //  Schreibe in die geöffnete Datei.
      //  Bei einem Fehler bis zu 3 mal versuchen.
      for ($i = 1; $i < 4; $i++) {
        $rc = fwrite( $handle, date( "d.m. H:i:s" )." ".substr( $Titel, 0, 4 )." [".str_pad( $Line, 5, " ", STR_PAD_LEFT )."] ".$LogMeldung."\n" );
        if ($rc) {
          break;
        }
        sleep( 1 );
      }
      fclose( $handle );
    }
  }
  return true;
}

/*****************************************************************************
//  Diese Datei wird dazu benutzt, um die Einschaltdauer festzuhalten.
//  Achtung! Dieser Wert wird nach jedem Schaltvorgang auf 0 gesetzt.
//  $Dauer = in Minuten
//  $Befehl: 0 = NOP, 1 = lesen, 2 = schreiben, 3 = reset
*****************************************************************************/
function einschaltdauer( $Relais = 1, $Dauer = 0, $Befehl = 0 ) {
  $StatusFile = "database/Relais".$Relais."_Einschaltdauer.txt";
  if ($Befehl == 0 or $Befehl == 1) {
    if (file_exists( $StatusFile )) {

      /***************************************************************************
      //  Daten einlesen ...
      ***************************************************************************/
      $DauerInMinuten = file_get_contents( $StatusFile );
      if (empty($DauerInMinuten)) {
        $DauerInMinuten = 0;
      }
    }
    else {
      $DauerInMinuten = 0;

      /***************************************************************************
      //  Inhalt der Status Datei anlegen.
      ***************************************************************************/
      $rc = file_put_contents( $StatusFile, "0" );
      if ($rc === false) {
        log_schreiben( "Konnte die Datei ".$StatusFile." nicht anlegen.", "", __LINE__, 1, 1 );
      }
    }
  }
  if ($Befehl == 2) {
    //  Einschaltdauer schreiben
    $DauerInMinuten = $Dauer;
    $rc = file_put_contents( $StatusFile, $Dauer );
    log_schreiben( "Einschaltdauer Relais ".$Relais." mit ".$Dauer." Minuten gespeichert.", "", __LINE__, 2, 2 );
  }
  if ($Befehl == 3) {
    $DauerInMinuten = 0; //  Tageszähler löschen
    $rc = file_put_contents( $StatusFile, "0" );
    log_schreiben( "Einschaltdauer Relais ".$Relais." gelöscht.", "", __LINE__, 2, 2 );
  }
  return $DauerInMinuten;
}

/*****************************************************************************
//  Diese Datei wird dazu benutzt, um die Einschaltdauer festzuhalten.
//  Achtung! Dieser Wert wird nach jedem Schaltvorgang auf 0 gesetzt.
//  $Stop = Timestamp für das Einschaltende
//  $Befehl: 0 = NOP, 1 = lesen, 2 = schreiben, 3 = reset
*****************************************************************************/
function einschaltstop( $Relais = 1, $Stop = 0, $Befehl = 0 ) {
  $StatusFile = "database/Relais".$Relais."_Stop.txt";
  if ($Befehl == 0 or $Befehl == 1) {
    if (file_exists( $StatusFile )) {

      /***************************************************************************
      //  Daten einlesen ...
      ***************************************************************************/
      $Stop_Timestamp = file_get_contents( $StatusFile );
      if (empty($Stop_Timestamp)) {
        $Stop_Timestamp = 0;
      }
    }
    else {
      $Stop_Timestamp = 0;

      /***************************************************************************
      //  Inhalt der Status Datei anlegen.
      ***************************************************************************/
      $rc = file_put_contents( $StatusFile, "0" );
      if ($rc === false) {
        log_schreiben( "Konnte die Datei ".$StatusFile." nicht anlegen.", "", __LINE__, 1, 1 );
      }
    }
  }
  if ($Befehl == 2) {
    //  Einschaltdauer schreiben
    $Stop_Timestamp = $Stop;
    $rc = file_put_contents( $StatusFile, $Stop_Timestamp );
    log_schreiben( "Einschaltstop Relais ".$Relais." Timestamp ".$Stop." gespeichert.", "", __LINE__, 2, 2 );
  }
  if ($Befehl == 3) {
    $Stop_Timestamp = 0; //  Timestamp löschen
    $rc = file_put_contents( $StatusFile, "0" );
    log_schreiben( "Einschaltstop Relais ".$Relais." gelöscht.", "", __LINE__, 2, 2 );
  }
  return $Stop_Timestamp;
}

?>