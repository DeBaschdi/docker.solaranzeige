#!/usr/bin/php
<?php

/****************************************************************************
//  Solaranzeige.de                              (c) Ulrich Kunz 2016 - 2023
//  Stromdaten von der Strombörse sammeln für die Solaranzeige
//  Die Konfiguration steht in der tibber.ini
//  Die Stromdaten werden nur alle 2 Stunden geholt und
//  in eine Datenbank geschrieben!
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
$Tracelevel = 3;
chdir( "/var/www/html/" );
setlocale( LC_TIME, NULL ); // Damit der Wochentag in Deutsch geschrieben wird.
$INI_Datei = "tibber.ini";
if (is_file( $INI_Datei )) {
  $INI_Daten = ini_lesen( $INI_Datei );
  if ($INI_Daten == false) {
    exit;
  }
  $tibber = true;
}
else {
  exit;
}
$Ergebnis = array();

/*********************************************************************
//  Tibber Preise holen   Tibber Preise holen   Tibber Preise holen
*********************************************************************/
if ($tibber === true) {
  if (isset($INI_Daten["Allgemein"]["Land"]) and strtoupper( $INI_Daten["Allgemein"]["Land"] ) == "AT") {
    // Ist noch Dummy!
    $URL = "https://api.tibber.com/v1-beta/gql";
  }
  else {
    $URL = "https://api.tibber.com/v1-beta/gql";
  }

  /************************************************************************
  //  InfluxDB  Zugangsdaten ...stehen in der user.config.php
  //  falls nicht, sind das hier die default Werte.
  ************************************************************************/
  $aktuelleDaten["InfluxAdresse"] = $INI_Daten["Datenbank"]["InfluxAdresse"];
  $aktuelleDaten["InfluxPort"] = $INI_Daten["Datenbank"]["InfluxPort"];
  $aktuelleDaten["InfluxUser"] = $INI_Daten["Datenbank"]["InfluxUser"];
  $aktuelleDaten["InfluxPassword"] = $INI_Daten["Datenbank"]["InfluxPassword"];
  $aktuelleDaten["InfluxDBName"] = $INI_Daten["Datenbank"]["InfluxDBName"];
  $aktuelleDaten["InfluxDaylight"] = $INI_Daten["Datenbank"]["InfluxDaylight"];
  $aktuelleDaten["InfluxDBLokal"] = $INI_Daten["Datenbank"]["InfluxDBLokal"];
  $aktuelleDaten["InfluxSSL"] = $INI_Daten["Datenbank"]["InfluxSSL"];
  if (date( "H" ) % 2 != 0 and date( "i" ) == "50") { // Nicht verändern! Hat sonst um 23:50 Auswirkungen.
  // if (date( "H" ) % 2 != 0 and date( "i" ) == "50" and date("H") != "23") { // Nicht verändern! Hat sonst um 23:50 Auswirkungen.
  // if (1==1) {  // Nur zum Test

    sleep( mt_rand( 1, 9 ));
    log_schreiben( "-------------------- Start tibber.php ---------------------", "TIBB", 0, $Tracelevel, 1 );


    /*************************************************************
    //  Preise holen
    *************************************************************/
    $TibberDaten["GET_POST"] = "POST";
    $TibberDaten["HTTPHeader"] = ['Authorization: Bearer '.$INI_Daten["Allgemein"]["API_Token"], 'Content-Type: application/json'];
    $TibberDaten["URL"] = $URL;
    $TibberDaten["Daten"] = '{ "query": "{ viewer { homes { currentSubscription{ status priceInfo{ current{ total energy tax startsAt level} today { total energy tax startsAt } tomorrow {total energy tax startsAt } }  } } } }" }';
    $rc = curl_daten_senden( $TibberDaten );
    if (substr( $rc, 0, 12 ) == "Curl Fehler!") {
      log_schreiben( $rc, "", __LINE__, $Tracelevel, 2 );
      goto Ausgang;
    }
    log_schreiben( "Aktuelle Tibber Börsenpreise empfangen.", "", __LINE__, 3, 3 );
    $Ergebnis = json_decode( $rc, true );
    // log_schreiben( print_r($Ergebnis,1), "", $Tracelevel, 1 );
    if ( count( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["today"] ) == 0) {
      log_schreiben( "Es sind in der Tibber APP mehr als 1 Standort eingetragen. (Häuser) Der 1. Standort muss der Richtige sein. Bitte ändern. -> Ende", "TIBB", __LINE__, $Tracelevel, 1 );
      goto Ausgang;
    }
    $j = 0;
    //  Daten von Heute!
    for ($i = 0; $i < (count( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["today"] ) + count( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["tomorrow"] )); $i++) {
      if ($i < 24) {
        $Daten[$i]["Timestamp"] = strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["today"][$i]["startsAt"], 0, - 10 ));
        $Daten[$i]["Preis_kWh"] = $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["today"][$i]["total"];
        $Daten[$i]["Stunde"] = date( "H", strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["today"][$i]["startsAt"], 0, - 10 )));
        $Daten[$i]["Sortierung"] = 0;
      }
      elseif (count( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["tomorrow"] ) > 0) {
        $Daten[$i]["Timestamp"] = strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["tomorrow"][$j]["startsAt"], 0, - 10 ));
        $Daten[$i]["Preis_kWh"] = $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["tomorrow"][$j]["total"];
        $Daten[$i]["Stunde"] = date( "H", strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["tomorrow"][$j]["startsAt"], 0, - 10 )));
        $Daten[$i]["Sortierung"] = 0;
        $j++;
      }
      $Daten[$i]["Query"] = $INI_Daten["Allgemein"]["Measurement1"]." Datum=\"".date( "d.m.Y H:i:s", $Daten[$i]["Timestamp"] )."\",Preis_kWh=".$Daten[$i]['Preis_kWh'].",Sortierung=".$Daten[$i]['Sortierung'].",Stunde=".$Daten[$i]['Stunde']."  ".($Daten[$i]['Timestamp']);
      log_schreiben( $Daten[$i]["Query"], "", __LINE__, $Tracelevel, 4 );
    }
    $Anzahl = ($i);
    if ($Anzahl == 48) {
      $Anzahl = 47;
    }
    elseif ($Anzahl == 24) {
      $Anzahl = 23;
    }
    $DatenSort = sort_col( $Daten, "Preis_kWh" );
    $k = 1; // Neu 2.10.23 k = 1 vorher 0
    for ($i = $Anzahl; $i >= 0; $i--) {
      if ($DatenSort[$i]["Timestamp"] >= time( ) - 3600) {
        $DatenSort[$i]["Sortierung"] = $k;
        // Alt, funktioniert so nicht.
        // if (date( "H" ) == 23) {
        if ($i == $Anzahl) {
          // Den alten Tag auf 0 setzen.
          $DatenSort[$i]["Sortierung"] = 0;
        }
        $DatenSort[$i]["Query"] = $INI_Daten["Allgemein"]["Measurement1"]." Datum=\"".date( "d.m.Y H:i:s", $DatenSort[$i]["Timestamp"] )."\",Preis_kWh=".$DatenSort[$i]['Preis_kWh'].",Sortierung=".$DatenSort[$i]['Sortierung'].",Stunde=".$DatenSort[$i]['Stunde']."  ".($DatenSort[$i]['Timestamp']);
        log_schreiben( $DatenSort[$i]["Query"], "", __LINE__, $Tracelevel, 4 );
        $k++;
      }
    }
    $Daten = sort_col( $DatenSort, "Stunde" );
    for ($i = 0; $i < $Anzahl; $i++) {
      $aktuelleDaten["Query"] = $Daten[$i]["Query"]."\n";
      if (empty($aktuelleDaten["Query"])) {
        continue;
      }
      log_schreiben( $aktuelleDaten["Query"], "   ", __LINE__, $Tracelevel, 4 );

      /***************************************************************
      //  Daten werden in die Influx Datenbank gespeichert.
      //  Lokal und Remote bei Bedarf.
      ***************************************************************/
      if ($INI_Daten["Datenbank"]["Remote"]) {
        $rc = daten_speichern( $aktuelleDaten );
        if (substr( $rc, 0, 3 ) != "OK.") {
          log_schreiben( "Remote: ".$rc, "", __LINE__, $Tracelevel, 1 );
        }
        if ($INI_Daten["Datenbank"]["Lokal"]) {
          $aktuelleDaten["InfluxDBName"] = $aktuelleDaten["InfluxDBLokal"];
          $rc = daten_speichern( $aktuelleDaten );
          if (substr( $rc, 0, 3 ) != "OK.") {
            log_schreiben( "Lokal: ".$rc, "", __LINE__, $Tracelevel, 1 );
          }
        }
      }
      else {
        $aktuelleDaten["InfluxDBName"] = $aktuelleDaten["InfluxDBLokal"];
        $rc = daten_speichern( $aktuelleDaten );
        if (substr( $rc, 0, 3 ) != "OK.") {
          log_schreiben( "Lokal: ".$rc, "", __LINE__, $Tracelevel, 1 );
        }
      }
    }
    if (isset($Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["status"])) {
      log_schreiben( "Auslesestatus: ".$Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["status"], "", __LINE__, $Tracelevel, 1 );
      log_schreiben( "Preisniveau: ".$Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["current"]["level"], "", __LINE__, $Tracelevel, 1 );
      log_schreiben( "Aktueller Preis: ".$Ergebnis["data"]["viewer"]["homes"][0]["currentSubscription"]["priceInfo"]["current"]["total"], "", __LINE__, $Tracelevel, 1 );
    }
    log_schreiben( "-------------------- Stop  tibber.php ---------------------", "TIBB", 0, $Tracelevel, 1 );
  }
  if (date( "i" ) == "01") {
    //if ( 1 == 1 ) {   // Für Testzwecke..
    sleep( mt_rand( 1, 9 ));
    log_schreiben( "-------------------- Start tibber.php ---------------------", "TIBB", 0, $Tracelevel, 1 );

    /*************************************************************
    //  Verbrauchsdaten holen
    //  Erst Abfrage ob erlaubt und welche ID benutzt wird.
    *************************************************************/
    $TibberDaten["GET_POST"] = "POST";
    $TibberDaten["HTTPHeader"] = ['Authorization: Bearer '.$INI_Daten["Allgemein"]["API_Token"], 'Content-Type: application/json'];
    $TibberDaten["URL"] = $URL;
    $TibberDaten["Daten"] = '{ "query": "{ viewer { homes { id features { realTimeConsumptionEnabled } } } }" }';
    $rc = curl_daten_senden( $TibberDaten );
    if (substr( $rc, 0, 12 ) == "Curl Fehler!") {
      log_schreiben( $rc, "", __LINE__, $Tracelevel, 2 );
      goto Ausgang;
    }
    $Ergebnis = json_decode( $rc, true );
    $ID = $Ergebnis["data"]["viewer"]["homes"][0]["id"];
    $LiveDaten = (int) $Ergebnis["data"]["viewer"]["homes"][0]["features"]["realTimeConsumptionEnabled"];
    if ($LiveDaten == 1) {

      /***********************************************************
      //  Verbrauchsdaten holen
      //  Jetzt die Livedaten abholen.
      ***********************************************************/
      log_schreiben( "id: ".$ID." LiveDaten: ".$LiveDaten, "", __LINE__, $Tracelevel, 4 );
      log_schreiben( "Stündliche Verbrauchsdaten werden ausgelesen.", "", __LINE__, $Tracelevel, 2 );
      $TibberDaten["GET_POST"] = "POST";
      $TibberDaten["HTTPHeader"] = ['Authorization: Bearer '.$INI_Daten["Allgemein"]["API_Token"], 'Content-Type: application/json'];
      $TibberDaten["URL"] = $URL;
      $TibberDaten["Daten"] = '{ "query": "{ viewer { homes { consumption (resolution: HOURLY, last: 2) { nodes { from to consumption consumptionUnit unitPrice cost currency }   }   } } }" }';
      $rc = curl_daten_senden( $TibberDaten );
      if (substr( $rc, 0, 12 ) == "Curl Fehler!") {
        log_schreiben( $rc, "", __LINE__, $Tracelevel, 2 );
        goto Ausgang;
      }
      $Ergebnis = json_decode( $rc, true );
      //log_schreiben( print_r($Ergebnis,1), "",__LINE__, $Tracelevel, 2 );
      if (empty($Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"])) {
        log_schreiben( "Es liegen ( bis jetzt ) keine Daten vor.", "", __LINE__, $Tracelevel, 2 );
        goto Ausgang;
      }
      $Daten[0]["EineStundeAb"] = "EineStundeAb=".date( "H", strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["from"], 0, - 10 ))).",";
      $Daten[0]["Datum"] = "Datum=\"".date( "d.m.Y", strtotime( substr( $Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["from"], 0, - 10 )))."\",";
      $Daten[0]["Verbrauch"] = "Verbrauch=".round( $Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["consumption"], 3 ).",";
      $Daten[0]["Masseinheit"] = "Masseinheit=\"".$Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["consumptionUnit"]."\",";
      $Daten[0]["Preis"] = "Preis=".$Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["unitPrice"].",";
      $Daten[0]["Kosten"] = "Kosten=".round( $Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["cost"], 10 ).",";
      $Daten[0]["Waehrung"] = "Waehrung=\"".$Ergebnis["data"]["viewer"]["homes"][0]["consumption"]["nodes"][0]["currency"]."\"  ";
      $aktuelleDaten["Query"] = $INI_Daten["Allgemein"]["Measurement2"]." ".$Daten[0]['Datum'].$Daten[0]['EineStundeAb'].$Daten[0]['Verbrauch'].$Daten[0]['Masseinheit'].$Daten[0]["Preis"].$Daten[0]["Kosten"].$Daten[0]["Waehrung"].time( )."\n";
      log_schreiben( print_r( $Ergebnis, 1 ), "", __LINE__, $Tracelevel, 4 );

      /***************************************************************
      //  Daten werden in die Influx Datenbank gespeichert.
      //  Lokal und Remote bei Bedarf.
      ***************************************************************/
      if ($INI_Daten["Datenbank"]["Remote"]) {
        $rc = daten_speichern( $aktuelleDaten );
        if (substr( $rc, 0, 3 ) != "OK.") {
          log_schreiben( "Remote: ".$rc, "", __LINE__, $Tracelevel, 1 );
        }
        if ($INI_Daten["Datenbank"]["Lokal"]) {
          $aktuelleDaten["InfluxDBName"] = $aktuelleDaten["InfluxDBLokal"];
          $rc = daten_speichern( $aktuelleDaten );
          if (substr( $rc, 0, 3 ) != "OK.") {
            log_schreiben( "Lokal: ".$rc, "", __LINE__, $Tracelevel, 1 );
          }
        }
      }
      else {
        $aktuelleDaten["InfluxDBName"] = $aktuelleDaten["InfluxDBLokal"];
        $rc = daten_speichern( $aktuelleDaten );
        if (substr( $rc, 0, 3 ) != "OK.") {
          log_schreiben( "Lokal: ".$rc, "", __LINE__, $Tracelevel, 1 );
        }
      }
    }
    else {
      log_schreiben( "Verbrauchsdaten (noch) nicht freigeschaltet.", "", __LINE__, $Tracelevel, 1 );
    }
    Ausgang:
    /******/
    log_schreiben( "-------------------- Stop  tibber.php ---------------------", "TIBB", 0, $Tracelevel, 1 );
  }
  $aktuelleDaten = array();
}
else {
  log_schreiben( "Tibber Preise ausgeschaltet.", "", $Tracelevel, 1 );
}
exit;

/*************************************************************************
Für weitere Daten:

$TibberDaten["Daten"] = '{ "query": "{subscription{liveMeasurement(homeId:"719e4e0f-7aef-4a9c-84f4-edfrbf63d494"){timestamp power accumulatedConsumption accumulatedCost currency minPower averagePower  maxPower}}}" }';


subscription{
liveMeasurement(homeId:"719e4e0f-7aef-4a9c-84f4-edfrbf63d494"){
timestamp
power                       => aktuelle Leistung
accumulatedConsumption      => Energie seit Mitternacht
accumulatedCost             => Kosten seit Mitternacht
currency                    => "Euro"
minPower                    => Minimale Leistung seit Mitternacht
averagePower                => Durchschnittsleistung seit Mitternacht
maxPower                    => Max Leistung seit Mitternacht
}
}
**************************************************************************/
/**************************************************************************
//  Funktionen für den Script
//
**************************************************************************/
function daten_speichern( $daten ) {
  if (isset($daten["InfluxSSL"]) and $daten["InfluxSSL"] == true) {
    $ch = curl_init( 'https://'.$daten["InfluxAdresse"].'/write?db='.$daten["InfluxDBName"].'&precision=s' );
  }
  else {
    $ch = curl_init( 'http://'.$daten["InfluxAdresse"].'/write?db='.$daten["InfluxDBName"].'&precision=s' );
  }
  $i = 1;
  do {
    curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
    curl_setopt( $ch, CURLOPT_TIMEOUT, 9 ); //timeout in second s
    curl_setopt( $ch, CURLOPT_PORT, $daten["InfluxPort"] );
    curl_setopt( $ch, CURLOPT_POSTFIELDS, $daten["Query"] );
    if (!empty($daten["InfluxUser"]) and !empty($daten["InfluxPassword"])) {
      curl_setopt( $ch, CURLOPT_USERPWD, $daten["InfluxUser"].":".$daten["InfluxPassword"] );
    }
    if (isset($daten["InfluxSSL"]) and $daten["InfluxSSL"] == true) {
      curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, false );
      curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
    }
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
    $result = curl_exec( $ch );
    $rc_info = curl_getinfo( $ch );
    $Ausgabe = json_decode( $result, true );
    if (curl_errno( $ch )) {
      $Meldung = "Curl Fehler! Daten nicht zur InfluxDB gesendet! Curl ErrNo. ".curl_errno( $ch );
    }
    elseif ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
      $Meldung = "OK. Daten zur InfluxDB  gesendet.";
      break;
    }
    elseif (empty($Ausgabe["error"])) {
      $i++;
      continue;
    }
    else {
      $Meldung = "Daten nicht zur InfluxDB gesendet! info: ".print_r( $rc_info, 1 );
    }
    $i++;
    sleep( 2 );
  } while ($i < 3);
  curl_close( $ch );
  unset($ch);
  return $Meldung;
}

/******/
function sort_col( $table, $colname ) {
  $tn = $ts = $temp_num = $temp_str = array();
  foreach ($table as $key => $row) {
    if (is_numeric( $row[$colname])) {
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
//  Tibber Daten lesen
**************************************************************************/
function curl_daten_senden( $daten ) {
  $ch = curl_init( $daten["URL"] );
  curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $daten["GET_POST"] );
  curl_setopt( $ch, CURLOPT_TIMEOUT, 9 ); //timeout in second s
  curl_setopt( $ch, CURLOPT_HTTPHEADER, $daten["HTTPHeader"] );
  curl_setopt( $ch, CURLOPT_POSTFIELDS, $daten["Daten"] );
  curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
  $result = curl_exec( $ch );
  $rc_info = curl_getinfo( $ch );
  $Ausgabe = json_decode( $result, true );
  if (curl_errno( $ch )) {
    $Meldung = "Curl Fehler! Daten nicht empfangen! Curl Error ".print_r( $rc_info, 1 );
  }
  elseif ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
    $Meldung = $result;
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
//  Log Eintrag in die Logdatei schreiben
//  $LogMeldung = Die Meldung ISO Format
//  $Tracelevel = 1 Es sollen nur Fehler gelogt werden.
//  $Loglevel = 2   Loglevel 1-4   4 = Trace
**************************************************************************/
function log_schreiben( $LogMeldung, $Titel = "", $Line = 0, $Tracelevel = 1, $Loglevel = 1, $UTF8 = 0 ) {
  if ($Line == 0) {
    $Line = " ";
  }
  if ($Loglevel > 4) {
    $Loglevel = 4;
  }
  $LogDateiName = "../log/tibber.log";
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

?>