#!/usr/bin/php
<?php

/****************************************************************************
//  Solaranzeige.de                              (c) Ulrich Kunz 2016 - 2023
//  die gesammelten Stromdaten von der Strombörse werden zur Steuerung benutzt.
//  Die Konfiguration steht in der strompreisSteuerung.ini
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
$Tracelevel = 3;
chdir( "/var/www/html/" );
setlocale( LC_TIME, NULL ); // Damit der Wochentag in Deutsch geschrieben wird.
$ts = strtotime( date( "Y/m/d H:i" ));
$Mitternacht = strtotime( "today", $ts ); // Heute als Timestamp
$Anzahl = 0;
$Max = 0;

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

/****************************************************************************
//  InfluxDB  Zugangsdaten ...stehen in der user.config.php
//  falls nicht, sind das hier die default Werte.
*****************************************************************************/
$Daten["InfluxAdresse"] = "localhost";
$Daten["InfluxPort"] = 8086;
$Daten["InfluxDBLokal"] = $INI_Daten["Datenbank"]["InfluxDBLokal"];
$Daten["RW"] = "query";
$Daten["GET_POST"] = "GET";
log_schreiben( "Grundlage der Steuerung ist die INI Datei: ".$INI_Datei, "", __LINE__, $Tracelevel, 3 );
log_schreiben( "Logdatei: ".$LogDateiName, "", __LINE__, $Tracelevel, 4 );
if (isset($INI_Daten["Allgemein"]["Aktivierung"])) {
  $Aktiv = strrev( substr( $INI_Daten["Allgemein"]["Aktivierung"], - 10 ));
  log_schreiben( "Aktiviert bis: ".date( "d.m.Y", $Aktiv ), "", __LINE__, $Tracelevel, 2 );
}

/*****************************************************************************
//  Überprüfen der INI Angaben ob sie richtig und logisch sind.
//
// $i = Schaltpunktnummer!
*****************************************************************************/
for ($i = 1; $i <= count( $INI_Daten["Schaltpunkte"]["ZeitspanneVon"] ); $i++) {
  if (!isset($INI_Daten["Allgemein"]["Version"]) or $INI_Daten["Allgemein"]["Version"] != 1) {
    // Es handelt sich um eine falsche INI Datei
    log_schreiben( "Fehler! Die INI-Datei Versionsnummer fehlt oder es ist die falsche Version.", "", __LINE__, $Tracelevel, 1 );
    goto Ausgang;
  }
  if (isset($INI_Daten["Schaltpunkte"]["MinEinschaltzeit"][$i])) {
    if ($INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] < $INI_Daten["Schaltpunkte"]["MinEinschaltzeit"][$i]) {
      log_schreiben( "Fehler! Die MaxEinschaltzeit[".$i."] darf nicht 0 sein! Sie muss mindestens so groß sei wie die MinEinschaltzeit[".$i."]", "", __LINE__, $Tracelevel, 1 );
      goto Ausgang;
    }
  }
  if ($INI_Daten["Schaltpunkte"]["ZeitspanneVon"][$i] == "00:00") {
    // Default Start um Mitternacht
    if ($INI_Daten["Schaltpunkte"]["ZeitspanneDauer"][$i] > 1440) {
      log_schreiben( "Berichtigung Dauer 1440 Minuten.", "", __LINE__, $Tracelevel, 4 );
      $ZeitspanneDauer = 1440;
    }
    else {
      $ZeitspanneDauer = $INI_Daten["Schaltpunkte"]["ZeitspanneDauer"][$i];
    }
  }
  else {
    // Start zu einem beliebigen Zeitpunkt
    if ($INI_Daten["Schaltpunkte"]["ZeitspanneDauer"][$i] > 960) {
      log_schreiben( "Berichtigung Dauer 960 Minuten.", "", __LINE__, $Tracelevel, 4 );
      $ZeitspanneDauer = 960;
    }
    else {
      $ZeitspanneDauer = $INI_Daten["Schaltpunkte"]["ZeitspanneDauer"][$i];
    }
  }
  if (strtotime( date( "Y/m/d ".$INI_Daten["Schaltpunkte"]["ZeitspanneVon"][$i] ))) {
    $Schaltpunkt[$i]["ZeitspanneVon"] = strtotime( date( "Y/m/d ".$INI_Daten["Schaltpunkte"]["ZeitspanneVon"][$i] ));
  }
  else {
    log_schreiben( "Uhrzeit in Schaltpunkt ".$i." falsch eingegeben: ".$INI_Daten["Schaltpunkte"]["ZeitspanneVon"][$i], "", __LINE__, $Tracelevel, 1 );
    goto Ausgang;
  }
  if ($ZeitspanneDauer < 300) {
    log_schreiben( "Die Zeitspanne darf nicht kleiner als 5 Stunden sein. (300) => Schaltpunkt [".$i."]", "", __LINE__, $Tracelevel, 1 );
    goto Ausgang;
  }
  $Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time >= now()-1h ';
  $rc = datenbank( $Daten );
  if ($rc["Ausgabe"] == false) {
    log_schreiben( "Fehler!  Daten können nicht gelesen werden: ".$Daten["URL"], "", __LINE__, $Tracelevel, 1 );
  }
  $Schaltpunkt[$i]["ZeitspanneBis"] = ($Schaltpunkt[$i]["ZeitspanneVon"] + ($ZeitspanneDauer * 60));
  $Schaltpunkt[$i]["OK"] = false;
}
$Schaltpunkt[$i]["aktuellerStrompreis"] = $rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][0][2];
log_schreiben( "aktueller Strompreis:  ".$rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][0][2], "", __LINE__, $Tracelevel, 2 );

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
    // log_schreiben( "Relais ".$i." ".print_r($Relais[$i],1), "", __LINE__, $Tracelevel, 2 );
    if (isset($Relais[$i]["Kontakt"])) {
      $Relais[$i]["Kontakt_neu"] = $Relais[$i]["Kontakt"];
      if (isset($Relais[$i]["Fehlermeldung"])) {
        log_schreiben( "Relais ".$i." Kontakt: ".print_r( $Relais[$i]["Fehlermeldung"], 1 ), "", __LINE__, $Tracelevel, 1 );
        $Relais[$i]["Aktiv"] = false;
        log_schreiben( "Programm beendet.", "", __LINE__, $Tracelevel, 1 );
        goto Ausgang;
      }
      else {
        log_schreiben( "Relais ".$i." Kontakt: ".$Relais[$i]["Kontakt"]." [ 0 = AUS, 1 = EIN ]", "", __LINE__, $Tracelevel, 2 );
        $RestEinschaltdauerRelais[$i] = einschaltdauer( $i, 0, 1 );
        $EinschaltStop_Relais[$i] = einschaltstop( $i, 0, 1 );
        // Schaltpunkt 1 ist hier noch fix
        log_schreiben( "Relais ".$i." Einschaltdauer: ".$RestEinschaltdauerRelais[$i]." StopTimestamp: ".$EinschaltStop_Relais[$i]." ZeitspanneBisAlt: ".$Schaltpunkt[1]["ZeitspanneBis"]."  ".date( "d.m.Y H:i:s", $Schaltpunkt[1]["ZeitspanneBis"] ), "", __LINE__, $Tracelevel, 4 );
      }
    }
    else {
      // Schaltpunkt 1 ist hier noch fix
      log_schreiben( "Fehler! Relais ".$i." Einschaltdauer: ".$RestEinschaltdauerRelais[$i]." StopTimestamp: ".$EinschaltStop_Relais[$i]." ZeisspanneBisAlt: ".$Schaltpunkt[1]["ZeitspanneBis"]."  ".date( "d.m.Y H:i:s", $Schaltpunkt[1]["ZeitspanneBis"] ), "", __LINE__, $Tracelevel, 4 );
    }
  }
  else {
    $Relais[$i]["Aktiv"] = false;
  }
}
if ($Aktiv <= time( )) {
  log_schreiben( "Aktivierungscode nicht vorhanden oder abgelaufen. Bitte melden: hilfe@solaranzeige.de", "", __LINE__, $Tracelevel, 1 );
  goto Ausgang;
}
elseif ($Aktiv < (time( ) + 2764800)) {
  // 32 Tage vor Ablauf
  log_schreiben( "Aktivierungscode endet bald. Bitte melden: hilfe@solaranzeige.de", "", __LINE__, $Tracelevel, 1 );
}

/******************************************************************************
// Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt
//                                                                           //
//                                                                           //
//      **************************************************************       //
******************************************************************************/
for ($i = 1; $i <= count( $Schaltpunkt ); $i++) {
  log_schreiben( "", "===>", __LINE__, $Tracelevel, 3 );

  /****************************************************************************
  // Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt x
  // Sollanzahl ermitteln.
  ****************************************************************************/
  $RelaisNummer = $INI_Daten["Schaltpunkte"]["RelaisNummer"][$i];
  $SollAnzahl = ceil( ($INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] - $RestEinschaltdauerRelais[$RelaisNummer]) / 60 );
  $Daten["RW"] = "query";
  $Daten["GET_POST"] = "GET";
  if ($EinschaltStop_Relais[$RelaisNummer] > 0) {
    $Schaltpunkt[$i]["ZeitspanneBis"] = $EinschaltStop_Relais[$RelaisNummer];
  }
  elseif ($EinschaltStop_Relais[$RelaisNummer] == 0 and $RestEinschaltdauerRelais[$RelaisNummer] == 0) {
    log_schreiben( "** Alles erledigt, neuer Schaltpunkt kann starten.", "", __LINE__, $Tracelevel, 2 );
  }
  else {
    log_schreiben( "** Start mit Schaltpunkt ".$i, "", __LINE__, $Tracelevel, 2 );
  }
  log_schreiben( "Schaltpunkt ".$i." Relais Nummer: ".$RelaisNummer, "", __LINE__, $Tracelevel, 4 );

  /*************************************************************************************
  //  Alle 10 Minuten den Schaltzustand in die Influx Datenbank schreiben.
  //  Wenn ja, dann Relais ausschalten.
  *************************************************************************************/
  // if (1 == 1){  // Nur zum Testen
  if (substr( date( "i" ), 1, 1 ) == "0" and isset($Relais[$RelaisNummer]["Kontakt"])) {
    log_schreiben( "Eintrag der Kontaktstellung in die Influx Datenbank geschrieben.", "", __LINE__, $Tracelevel, 4 );
    if ($Relais[$RelaisNummer]["Kontakt"] == 0) {
      $Daten["GET_POST"] = "POST";
      $Daten["RW"] = "write";
      $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=0,Stunde=".date( "H" ).",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
      $rc = datenbank( $Daten );
      if ($rc["Ausgabe"] == false) {
        log_schreiben( "Fehler!  Daten können nicht abgespeichert werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
      }
    }
    if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
      $Daten["GET_POST"] = "POST";
      $Daten["RW"] = "write";
      $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=1,Stunde=".date( "H" ).",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
      $rc = datenbank( $Daten );
      if ($rc["Ausgabe"] == false) {
        log_schreiben( "Fehler!  Daten können nicht abgespeichert werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
      }
    }
  }

  /*************************************************************************************
  //  Prüfen ob der Schaltpunkt aktiv ist..
  //  Wenn nein, dann alles löschen.
  *************************************************************************************/
  if (strtoupper( $INI_Daten["Schaltpunkte"]["Aktiv"][$i] ) != "JA") {
    // Schaltpunkt ist ausgeschaltet.
    // Alles löschen und für den nächsten Start vorbereiten.
    // Eingefügt 28.9.2023
    if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
      $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
      $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
      log_schreiben( "Relais ".$j." wurde ausgeschaltet.", "AUS ", __LINE__, $Tracelevel, 3 );
      $Daten["GET_POST"] = "POST";
      $Daten["RW"] = "write";
      $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=0,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$RelaisNummer].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
      $rc = datenbank( $Daten );
      if ($rc["Ausgabe"] == false) {
        log_schreiben( "Fehler!  Daten können nicht geschrieben werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
      }
    }
    if ($RestEinschaltdauerRelais[$RelaisNummer] > 0) {
      $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
    }
    if ($EinschaltStop_Relais[$RelaisNummer] > 0) {
      $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, 0, 3 );
    }
    log_schreiben( "Schaltpunkt ".$i." ausgeschaltet, vorbereitet für den nächsten Einsatz. Weiter zum nächsten Schaltpunkt...", "", __LINE__, $Tracelevel, 2 );
    continue;
  }

  /*************************************************************************************
  //  Endet die Zeitspanne um Mitternacht oder davor, dann alles auf 0 setzen.
  //
  *************************************************************************************/
  if (($Schaltpunkt[$i]["ZeitspanneBis"] - 60) <= time( )) {
    // Ist das Ende der Zeitspanne erreicht? (minus 1 Minute)
    log_schreiben( "Die Zeitspanne endete. Alles auf 0 setzen.", "", __LINE__, $Tracelevel, 2 );
    $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
    $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
    $Daten["GET_POST"] = "POST";
    $Daten["RW"] = "write";
    $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=0,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$RelaisNummer].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
    $rc = datenbank( $Daten );
    if ($rc["Ausgabe"] == false) {
      log_schreiben( "Fehler!  Daten können nicht abgespeichert werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
    }
    $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
    $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, 0, 3 );
  }

  /*************************************************************************************
  //  Ist die maximale Einschaltzeit erreicht? (Nicht wenn nur MaxPreis angegeben wurde)
  //  Wenn ja, dann Relais ausschalten.
  *************************************************************************************/
  if ($INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] > 0) {
    if ($RestEinschaltdauerRelais[$RelaisNummer] >= $INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i]) {
      // Ab hier darf das Relais erst nach Ablauf der Zeitspanne wieder eingeschaltet werden.
      $Relais[$RelaisNummer]["Kontakt_neu"] = 0;
      log_schreiben( "Maximale Einschaltzeit erreicht.", "", __LINE__, $Tracelevel, 3 );
      if ($Schaltpunkt[$i]["ZeitspanneBis"] < time( )) {
        log_schreiben( "Jetzt Laufzeit und Einschaltende zurücksetzen.", "REST", __LINE__, $Tracelevel, 2 );
        // 2 x Reset
        $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
        $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, 0, 3 );
      }
      elseif ($RestEinschaltdauerRelais[$RelaisNummer] > 0) {
        // Falls das Relais noch eingeschaltet, dann hier ausschalten.
        if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
          log_schreiben( "Jetzt das Relais ausschalten aber Laufzeit noch so lassen.", "AUS ", __LINE__, $Tracelevel, 2 );
          // Falls das Relais noch eingeschaltet ist, dann hier ausschalten.
          $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
          $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
          $Daten["GET_POST"] = "POST";
          $Daten["RW"] = "write";
          $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=0,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$RelaisNummer].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
          $rc = datenbank( $Daten );
          if ($rc["Ausgabe"] == false) {
            log_schreiben( "Fehler!  Daten können nicht abgespeichert werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
          }
        }
        elseif ($Relais[$RelaisNummer]["Kontakt"] == 0) {
          if (substr( date( "i" ), 1, 1 ) == "0" ) {
            // Falls Autotimer aktiv, Eintrag in die Datenbank alle 10 Minuten
            $Daten["GET_POST"] = "POST";
            $Daten["RW"] = "write";
            $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$RelaisNummer]."=0,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$RelaisNummer].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
            $rc = datenbank( $Daten );
            if ($rc["Ausgabe"] == false) {
              log_schreiben( "Fehler!  Daten können nicht abgespeichert werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
            }
          }
        }
        // Eingefügt 25.9.2023
        log_schreiben( "Schaltpunkt ".$i." erledigt, weiter zum nächsten Schaltpunkt...", "", __LINE__, $Tracelevel, 3 );
        continue;
      }
    }

    /*************************************************************************
    //  Wenn die Einschaltdauer erreicht ist, dann um Mitternacht alles wieder
    //  auf 0 setzen.
    *************************************************************************/
    if (date( "H:i" ) == "00:00" and $RestEinschaltdauerRelais[$RelaisNummer] == $INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i]) {
      $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
      $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, 0, 3 );
      log_schreiben( "Laufzeitangabe und Timestamp Ende um Mitternacht zurück gesetzt.", "", __LINE__, $Tracelevel, 4 );
    }
  }

  /****************************************************************************
  // Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt x
  // Liegt die Zeit innerhalb der Zeitspanne?
  //
  ****************************************************************************/
  log_schreiben( "XX ".$EinschaltStop_Relais[$RelaisNummer]." > 0 and ".$Schaltpunkt[$i]["ZeitspanneBis"]." >= ".time( ), "", __LINE__, $Tracelevel, 4 );
  if (($Schaltpunkt[$i]["ZeitspanneVon"] <= time( ) and $Schaltpunkt[$i]["ZeitspanneBis"] >= time( )) or ($EinschaltStop_Relais[$RelaisNummer] > 0 and $Schaltpunkt[$i]["ZeitspanneBis"] >= time( ))) {
    // Aktuelle UTC Zeit
    $Schaltpunkt[$i]["ZeitspanneVon"] = time( );
    log_schreiben( "Schaltpunkt ".$i." liegt in der angegebenen Zeitspanne.", "", __LINE__, $Tracelevel, 2 );
    $Schaltpunkt[$i]["OK"] = true;
    $Daten["RW"] = "query";
    $Daten["GET_POST"] = "GET";
    // alt: 26.9.23
    // $Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time >= \''.date( "Y-m-d H:i:00", ($Schaltpunkt[$i]["ZeitspanneVon"] - 10800)).'\' and time <= \''.date( "Y-m-d H:i:00", $Schaltpunkt[$i]["ZeitspanneBis"] - 10800 ).'\'';
    $Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time > \''.date( "Y-m-d H:i:00", ($Schaltpunkt[$i]["ZeitspanneVon"] - 10800)).'\' and time <= \''.date( "Y-m-d H:i:00", $Schaltpunkt[$i]["ZeitspanneBis"] - 10800 ).'\'';
    $rc = datenbank( $Daten );
    if ($rc["Ausgabe"] == false) {
      log_schreiben( "Fehler!  Daten können nicht gelesen werden: ".$Daten["URL"], "", __LINE__, $Tracelevel, 4 );
    }
    for ($h = 1; $h <= count( $rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"] ); $h++) {
      $DB[$i][$h] = $rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][($h - 1)][3];
    }
    rsort( $DB[$i] );
    $Anzahl = ($h - 1);
    if ($SollAnzahl == 0) {
      $AbSort = 0;
    }
    else {
      $AbSort = $DB[$i][($SollAnzahl - 1)];
    }
    $Max = $DB[$i][0];
    if ($Max == 0) {
      log_schreiben( "Max = 0: ".print_r( $DB, 1 ), "", __LINE__, $Tracelevel, 4 );
    }
    log_schreiben( "Anzahl Einträge die in Frage kommen: ".$Anzahl."  Sortierung Ab: ".$AbSort." Max: ".$Max." Sollanzahl: ".$SollAnzahl, "", __LINE__, $Tracelevel, 4 );
    if ($INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] > 0) {
      log_schreiben( "Es werden ".$SollAnzahl." x 1 Stunde benötigt.", "", __LINE__, $Tracelevel, 2 );
    }
    if ($SollAnzahl == 0 and $INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] > 0) {
      // Nicht bei MaxPreis only
      log_schreiben( "Schaltpunkt ".$i." erledigt, weiter zum nächsten Schaltpunkt... ", "", __LINE__, $Tracelevel, 3 );
      // log_schreiben( print_r($DB[$i],1), "",__LINE__, $Tracelevel, 4 );
      if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
        // Neu 29.9.23
        log_schreiben( "Relais ".$RelaisNummer." Kontakt aussschalten", "", __LINE__, $Tracelevel, 4 );
        $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
        $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
      }
      continue;
    }
  }
  else {
    log_schreiben( "Schaltpunkt ".$i." liegt außerhalb der angegebenen Zeitspanne.", "", __LINE__, $Tracelevel, 2 );
    echo "Außerhalb der Zeitspanne.\n";
    $Schaltpunkt[$i]["OK"] = false;
    if ($RestEinschaltdauerRelais[$RelaisNummer] != 0) {
      // Die Restlaufzeit auf 0 setzen.
      $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
      log_schreiben( "Laufzeitangabe zurück gesetzt.", "", __LINE__, $Tracelevel, 2 );
      if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
        log_schreiben( "Jetzt das Relais ausschalten aber Laufzeit noch so lassen.", "AUS ", __LINE__, $Tracelevel, 2 );
        // Falls das Relais noch eingeschaltet ist, dann hier ausschalten.
        $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
        $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
      }
    }
    if ($RestEinschaltdauerRelais[$RelaisNummer] == 0) {
      if ($Relais[$RelaisNummer]["Kontakt"] == 1) {
        log_schreiben( "Jetzt das Relais ausschalten.", "AUS ", __LINE__, $Tracelevel, 2 );
        // Falls das Relais noch eingeschaltet ist, dann hier ausschalten.
        $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
        $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
      }
    }
    log_schreiben( "Schaltpunkt ".$i." erledigt, weiter zum nächsten Schaltpunkt...", "", __LINE__, $Tracelevel, 3 );
    continue;
  }

  /****************************************************************************
  // Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt x
  // Welche Art der Schaltzeitpunkte sind es?
  //
  ****************************************************************************/
  if ($INI_Daten["Schaltpunkte"]["MaxPreis"][$i] > "0") {
    // Alles was niedriger ist als MaxPreis
    $Schaltpunkt[$i]["Art"] = "MaxPreis";
    log_schreiben( "Schaltpunkt ".$i." => 'MaxPreis' ".$INI_Daten["Schaltpunkte"]["MaxPreis"][$i]." €", "", __LINE__, $Tracelevel, 4 );
    log_schreiben( "Preis soll unterhalb von ".$INI_Daten["Schaltpunkte"]["MaxPreis"][$i]." € liegen. Aktueller Strompreis: ".$Schaltpunkt[$i]["aktuellerStrompreis"]." €" , "", __LINE__, $Tracelevel, 2 );
    if ($INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i] > "0") {
      log_schreiben( "Einschaltdauer  ist: ".$RestEinschaltdauerRelais[$RelaisNummer]." Minuten.", "", __LINE__, $Tracelevel, 3 );
      log_schreiben( "Einschaltdauer soll: ".$INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i]." Minuten.", "", __LINE__, $Tracelevel, 2 );
    }
    else {
      log_schreiben( "Einschaltdauer  ist: ".$RestEinschaltdauerRelais[$RelaisNummer]." Minuten.", "", __LINE__, $Tracelevel, 3 );
    }
  }
  elseif (isset($INI_Daten["Schaltpunkte"]["MinEinschaltzeit"][$i]) and $INI_Daten["Schaltpunkte"]["MinEinschaltzeit"][$i] > "0") {
    // Mindestens xx Minuten einschalten
    $Schaltpunkt[$i]["Art"] = "MinEinschaltzeit";
    //$Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time >= \''.date("Y-m-d H:i:00",($Schaltpunkt[$i]["ZeitspanneVon"]-10800)).'\' and time <= \''.date("Y-m-d H:i:00",$Schaltpunkt[$i]["ZeitspanneBis"]-7200).'\'  order by time';
    log_schreiben( "'MinEinschaltzeit' => Die Einschaltzeit ist mindestens ".$INI_Daten["Schaltpunkte"]["MinEinschaltzeit"][$i]." Minuten.", "", __LINE__, $Tracelevel, 2 );
    log_schreiben( "Schaltpunkt ".$i." Sollanzahl Stunden: ".$SollAnzahl, "", __LINE__, $Tracelevel, 4 );
  }
  else {
    // Einschalten bis MaxEinschaltzeit erreicht ist.
    $Schaltpunkt[$i]["Art"] = "Normal";
    log_schreiben( "Schaltpunkt ".$i." => 'Normal' ", "", __LINE__, $Tracelevel, 4 );
    log_schreiben( "Einschaltdauer  ist: ".$RestEinschaltdauerRelais[$RelaisNummer]." Minuten.", "", __LINE__, $Tracelevel, 3 );
    log_schreiben( "Einschaltdauer soll: ".$INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i]." Minuten.", "", __LINE__, $Tracelevel, 2 );
  }

  /****************************************************************************
  // Schaltpunkt x   Schaltpunkt x   Schaltpunkt x   Schaltpunkt x
  // Soll geschaltet werden?.
  ****************************************************************************/
  log_schreiben( "Zeitspanne Relais ".$RelaisNummer." Timestamp: ".$Schaltpunkt[$i]["ZeitspanneBis"]."  bis ".date( "d.m.Y H:i:00", $Schaltpunkt[$i]["ZeitspanneBis"] ), "", __LINE__, $Tracelevel, 3 );
  if ($Schaltpunkt[$i]["Art"] == "Normal") {
    /**************************************************************************
    // Die preiswertesen Stunden heraussuchen und schalten
    // Neu +1  28.9.2023
    //
    **************************************************************************/
    $Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time >= \''.date( "Y-m-d H:i:01", ($Schaltpunkt[$i]["ZeitspanneVon"] - 10800)).'\' and time <= \''.date( "Y-m-d H:i:00", $Schaltpunkt[$i]["ZeitspanneBis"] - 10800 ).'\' and Sortierung >= '.$AbSort;
    $rc = datenbank( $Daten );
    if ($rc["Ausgabe"] == false) {
      log_schreiben( "Fehler!  Daten können nicht gelesen werden: ".$Daten["URL"], "", __LINE__, $Tracelevel, 4 );
    }
    log_schreiben( $Daten["URL"], "", __LINE__, $Tracelevel, 4 );
    for ($k = 0; $k < $SollAnzahl; $k++) {
      log_schreiben( "aktuelle Zeit: ".date( "G" )." Uhr -  nächste Einschaltzeit: ".$rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][$k][4]." Uhr", "", __LINE__, $Tracelevel, (3 + $k) );
      if (date( "G" ) == $rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][$k][4]) {
        if ($Max == 0 and $AbSort == 0) {
          log_schreiben( "Zeit passt. Relais ".$RelaisNummer, " nicht einschalten! Die Sortierung stimmt (noch) nicht.", "", __LINE__, $Tracelevel, 4 );
        }
        else {
          $Relais[$RelaisNummer]["Kontakt_neu"] = 1;
          log_schreiben( "Zeit passt. Relais ".$RelaisNummer, "AN  ", __LINE__, $Tracelevel, 2 );
          $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, ($RestEinschaltdauerRelais[$RelaisNummer] + 1), 2 );
        }
      }
      elseif ($k == 0) {
        // Wenn die aktuelle Stunde nicht mehr passt
        $Relais[$RelaisNummer]["Kontakt_neu"] = 0;
      }
      if ($RestEinschaltdauerRelais[$RelaisNummer] == 0 and $k == 0) {
        if ($EinschaltStop_Relais[$RelaisNummer] == 0) {
          // Realer Stop Timestamp in die Datei schreiben. Nur 1 mal.
          $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, $Schaltpunkt[$i]["ZeitspanneBis"], 2 );
        }
      }
    }
    if ($Relais[$RelaisNummer]["Kontakt_neu"] == 1) {
      // Den realen Timstamp speichern, wenn die 1. Minute von der Dauer
      // angebrochen ist und das Relais das 1. mal eingeschaltet wird.
      // Das wird benötigt, wenn die Dauer über Mitternacht hinausgeht.
      if ($RestEinschaltdauerRelais[$RelaisNummer] == 1) {
        if ($EinschaltStop_Relais[$RelaisNummer] == 0) {
          // Realer Stop Timestamp in die Datei schreiben. Nur 1 mal.
          $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, $Schaltpunkt[$i]["ZeitspanneBis"], 2 );
        }
      }
    }
  }
  elseif ($Schaltpunkt[$i]["Art"] == "MaxPreis") {
    /**************************************************************************
    //  Maximalpreis beachten, mehr nicht.
    //  Das ist recht einfach..
    //
    **************************************************************************/
    $Daten["URL"] = 'select * from '.$INI_Daten["Datenbank"]["Measurement"].' where time >= \''.date( "Y-m-d H:i:00", ($Schaltpunkt[$i]["ZeitspanneVon"] - 10800)).'\' and time <= \''.date( "Y-m-d H:i:00", $Schaltpunkt[$i]["ZeitspanneBis"] - 7200 ).'\' and Preis_kWh <= '.$INI_Daten["Schaltpunkte"]["MaxPreis"][$i];
    $rc = datenbank( $Daten );
    if ($rc["Ausgabe"] == false) {
      log_schreiben( "Fehler!  Daten können nicht gelesen werden: ".$Daten["URL"], "", __LINE__, $Tracelevel, 4 );
    }
    for ($k = 0; $k < count($rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"]); $k++) {
      log_schreiben( "aktuelle Zeit: ".date( "G" )." Uhr -  nächste Einschaltzeit: ".$rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][$k][4]." Uhr > ".$rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][$k][2]." €", "", __LINE__, $Tracelevel, (3 + $k) );
      if (date( "G" ) == $rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][$k][4]) {
        $Relais[$RelaisNummer]["Kontakt_neu"] = 1;
        log_schreiben( "Zeit passt. Relais ".$RelaisNummer, "AN  ", __LINE__, $Tracelevel, 2 );
        $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, ($RestEinschaltdauerRelais[$RelaisNummer] + 1), 2 );
      }
      elseif ($k == 0) {
        // Wenn die aktuelle Stunde nicht mehr passt
        $Relais[$RelaisNummer]["Kontakt_neu"] = 0;
      }
      if ($RestEinschaltdauerRelais[$RelaisNummer] == 0 and $k == 0) {
        if ($EinschaltStop_Relais[$RelaisNummer] == 0) {
          // Realer Stop Timestamp in die Datei schreiben. Nur 1 mal.
          $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, $Schaltpunkt[$i]["ZeitspanneBis"], 2 );
          log_schreiben( "Jetzt Laufzeit und Einschaltende zurücksetzen.", "REST", __LINE__, $Tracelevel, 2 );
        }
      }
    }
    if (!isset($rc["JSON_Ausgabe"]["results"][0]["series"][0]["values"][0])) {
      log_schreiben( "Keine weiteren niedrigen Preise in der Zeitspanner enthalten.", "REST", __LINE__, $Tracelevel, 2 );
      if ($RestEinschaltdauerRelais[$RelaisNummer] > 0 or $EinschaltStop_Relais[$RelaisNummer] > 0) {
        log_schreiben( "Jetzt Laufzeit und Einschaltende zurücksetzen.", "REST", __LINE__, $Tracelevel, 2 );
        // 2 x Reset
        $RestEinschaltdauerRelais[$RelaisNummer] = einschaltdauer( $RelaisNummer, 0, 3 );
        $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, 0, 3 );
      }
    }
    if ($Relais[$RelaisNummer]["Kontakt_neu"] == 1) {
      // Den realen Timstamp speichern, wenn die 1. Minute von der Dauer
      // angebrochen ist und das Relais das 1. mal eingeschaltet wird.
      // Das wird benötigt, wenn die Dauer über Mitternacht hinausgeht.
      if ($RestEinschaltdauerRelais[$RelaisNummer] == 1) {
        if ($EinschaltStop_Relais[$RelaisNummer] == 0) {
          // Realer Stop Timestamp in die Datei schreiben. Nur 1 mal.
          $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, $Schaltpunkt[$i]["ZeitspanneBis"], 2 );
        }
      }
    }
  }

  /*************************************************************************************
  //  Schaltvorgang der Relais falls nötig
  //
  *************************************************************************************/
  for ($j = 1; $j <= count( $INI_Daten["Relais"]["Name"] ); $j++) {
    if (strtoupper( $INI_Daten["Relais"]["Aktiv"][$j] ) == "JA") {
      if ($Relais[$j]["Kontakt"] <> $Relais[$j]["Kontakt_neu"]) {
        log_schreiben( "Relais ".$j." muss geschaltet werden.", "", __LINE__, $Tracelevel, 4 );
        if ($Relais[$j]["Kontakt"] == 0 and $Relais[$j]["Kontakt_neu"] == 1) {
          // EIN schalten
          $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "on";
          $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
          log_schreiben( "Relais ".$j." wurde eingeschaltet.", "AN  ", __LINE__, $Tracelevel, 3 );
          $Daten["GET_POST"] = "POST";
          $Daten["RW"] = "write";
          $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$j]."=1,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$j].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
          $rc = datenbank( $Daten );
          if ($rc["Ausgabe"] == false) {
            log_schreiben( "Fehler!  Daten können nicht geschrieben werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
          }
          if ($RestEinschaltdauerRelais[$RelaisNummer] == 0) {
            $EinschaltStop_Relais[$RelaisNummer] = einschaltstop( $RelaisNummer, $Schaltpunkt[$i]["ZeitspanneBis"], 2 );
          }
        }
        if ($Relais[$j]["Kontakt"] == 1 and $Relais[$j]["Kontakt_neu"] == 0) {
          // AUS schalten
          $INI_Daten["Relais"]["Schalten"][$RelaisNummer] = "off";
          $rc = relaisSchalten( $INI_Daten["Relais"], $RelaisNummer );
          log_schreiben( "Relais ".$j." wurde ausgeschaltet.", "AUS ", __LINE__, $Tracelevel, 3 );
          $Daten["GET_POST"] = "POST";
          $Daten["RW"] = "write";
          $Daten["Daten"] = "Relais   ".$INI_Daten["Relais"]["Name"][$j]."=0,Stunde=".date( "H" ).",Dauer=".$RestEinschaltdauerRelais[$j].",Preis=".$Schaltpunkt[$i]["aktuellerStrompreis"]."  ".time( );
          $rc = datenbank( $Daten );
          if ($rc["Ausgabe"] == false) {
            log_schreiben( "Fehler!  Daten können nicht geschrieben werden: ".$Daten["Daten"], "", __LINE__, $Tracelevel, 4 );
          }
        }
      }
    }
  }
  echo "RestEinschaltdauerRelais ".$RelaisNummer.":".$RestEinschaltdauerRelais[$RelaisNummer]."\n";
  echo "Maxeinschaltzeit: ".$INI_Daten["Schaltpunkte"]["MaxEinschaltzeit"][$i]."\n";
}
//print_r( $rc["JSON_Ausgabe"]["results"][0]["series"] );
print_r( $Schaltpunkt[1] );
print_r( $Relais );
echo "Von: ".date( "d.m.Y H:i", $Schaltpunkt[1]["ZeitspanneVon"] )."\n";
echo "Bis: ".date( "d.m.Y H:i", $Schaltpunkt[1]["ZeitspanneBis"] )."\n";
echo "Anzahl ".$Anzahl."\n";
echo "Max ".$Max."\n";
echo "SollAnzahl ".$SollAnzahl."\n";
echo "Einschaltdauer: ".einschaltdauer( 2, 0, 0 )."\n";
echo "Relais Nummer: ".$RelaisNummer."\n";
//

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
  else {
    $Ergebnis["Ausgabe"] = false;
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
  $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/rpc/Shelly.GetDeviceInfo";
  $rc_json = curl_daten_senden( $daten );
  $ausgabe["Modell"] = $rc_json["model"];
  $ausgabe["Typ"] = $rc_json["app"];
  $daten["URL"] = "http://".$Relais["IP-Adresse"][$Nummer]."/rpc/Shelly.GetStatus";
  $rc_json = curl_daten_senden( $daten );
  // log_schreiben( "Relais  ".print_r($rc_json,1), "", __LINE__, 2, 2 );
  if (is_array( $rc_json )) {
    if (strtoupper( $ausgabe["Modell"] ) == "SNSW-001P16EU") { // 1PM
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Leistung"] = (int) $rc_json["switch:0"]["apower"];
      $ausgabe["Spannung"] = $rc_json["switch:0"]["voltage"];
      $ausgabe["Strom"] = $rc_json["switch:0"]["current"];
      $ausgabe["Energie"] = $rc_json["switch:0"]["aenergy"]["total"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    elseif (strtoupper( $ausgabe["Modell"] ) == "SNPL-00112EU") { // PLUG S
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Leistung"] = (int) $rc_json["switch:0"]["apower"];
      $ausgabe["Spannung"] = $rc_json["switch:0"]["voltage"];
      $ausgabe["Strom"] = $rc_json["switch:0"]["current"];
      $ausgabe["Energie"] = $rc_json["switch:0"]["aenergy"]["total"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    elseif (strtoupper( $ausgabe["Modell"] ) == "SNPM-001PCEU16") { // Mini 1PM
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Leistung"] = (int) $rc_json["switch:0"]["apower"];
      $ausgabe["Spannung"] = $rc_json["switch:0"]["voltage"];
      $ausgabe["Strom"] = $rc_json["switch:0"]["current"];
      $ausgabe["Energie"] = $rc_json["switch:0"]["aenergy"]["total"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    elseif (strtoupper( $ausgabe["Modell"] ) == "SNSW-001X16EU") { // 1
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    elseif (strtoupper( $ausgabe["Modell"] ) == "SNSN-0013A") { // H&T
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    elseif (strtoupper( $ausgabe["Modell"] ) == "SNSW-001X16EU") { // Mini 1
      $ausgabe["Kontakt"] = (int) $rc_json["switch:0"]["output"];
      $ausgabe["Temperatur"] = $rc_json["switch:0"]["temperature"]["tC"];
    }
    else {
      $ausgabe["Fehlermeldung"] = "Das Shelly Relais ist (noch) unbekannt. ".$ausgabe["Typ"]." / ".$ausgabe["Modell"];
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
    elseif (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS PLUG S") {
      $ausgabe["Kontakt"] = (int) $rc_json["ison"];
      $ausgabe["Timer"] = $rc_json["has_timer"];
      $ausgabe["RestZeit"] = $rc_json["timer_remaining"];
    }
    elseif (strtoupper( $Relais["Typ"][$Nummer] ) == "SHELLY PLUS 1") {
      $ausgabe["Kontakt"] = (int) $rc_json["ison"];
      $ausgabe["Timer"] = $rc_json["has_timer"];
      $ausgabe["RestZeit"] = $rc_json["timer_remaining"];
    }
    else {
      $ausgabe["Fehlermeldung"] = "Das Shelly Relais ist (noch) unbekannt.";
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
  if ($Loglevel > 4) {
    $Loglevel = 4;
  }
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
  }
  if ($Befehl == 3) {
    $DauerInMinuten = 0; //  Tageszähler löschen
    $rc = file_put_contents( $StatusFile, "0" );
    log_schreiben( "Einschaltdauer Relais ".$Relais." gelöscht.", "", __LINE__, 3, 3 );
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