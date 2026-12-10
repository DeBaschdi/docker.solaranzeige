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
//  Es dient dem Auslesen des SMARTPI Zählers über das LAN.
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
$Device = "HZ"; // HZ = Heizung
$Start = time( ); // Timestamp festhalten
$Version = "";
$Antwort = "";
$Header = "";
$funktionen->log_schreiben( "-------------   Start  eta_kessel.php   --------------------- ", "|--", 6 );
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
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);


$USB = $funktionen->openUSB( $USBRegler );
if (!is_resource( $USB )) {
  $funktionen->log_schreiben( "USB Port kann nicht geöffnet werden. [1]", "XX ", 7 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 7 );
  goto Ausgang;
}
$funktionen->log_schreiben( "USB Port: ".$USBRegler, "   ", 7 );

/************************************************************************************
//  Sollen Befehle an den Wechselrichter gesendet werden?
//
************************************************************************************/
if (file_exists( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" )) {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' vorhanden----", "|- ", 5 );
  $Inhalt = file_get_contents( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  $Befehle = explode( "\n", trim( $Inhalt ));
  $funktionen->log_schreiben( "Befehle: ".print_r( $Befehle, 1 ), "|- ", 9 );
  for ($i = 0; $i < count( $Befehle ); $i++) {
    if ($i > 10) {
      //  Es werden nur maximal 10 Befehle pro Datei verarbeitet!
      break;
    }

    /*********************************************************************************
    //  In der Datei "befehle.ini.php" müssen alle gültigen Befehle aufgelistet
    //  werden, die man benutzen möchte.
    //  Achtung! Genau darauf achten, dass der Befehl richtig geschrieben wird,
    //  damit das Gerät keinen Schaden nimmt.
    //  QPI ist nur zum Testen ...
    //  Siehe Dokument:  Befehle_senden.pdf
    *********************************************************************************/
    if (file_exists( $Pfad."/befehle.ini.php" )) {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist vorhanden----", "|- ", 9 );
      $INI_File = parse_ini_file( $Pfad.'/befehle.ini.php', true );
      $Regler100 = $INI_File["Regler100"];
      $funktionen->log_schreiben( "Befehlsliste: ".print_r( $Regler100, 1 ), "|- ", 10 );
      $Subst = $Befehle[$i];
      foreach ($Regler100 as $Template) {
        $Subst = $Befehle[$i];
        $l = strlen( $Template );
        for ($p = 1; $p < $l;++$p) {
          if ($Template[$p] == "#") {
            $Subst[$p] = "#";
          }
        }
        if ($Template == $Subst) {
          break;
        }
      }
      if ($Template != $Subst) {
        $funktionen->log_schreiben( "Dieser Befehl ist nicht zugelassen. ".$Befehle[$i], "|o ", 3 );
        $funktionen->log_schreiben( "Die Verarbeitung der Befehle wird abgebrochen.", "|o ", 3 );
        break;
      }
    }
    else {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist nicht vorhanden----", "|- ", 3 );
      break;
    }
    $Wert = false;
    $Antwort = "";
    $http_daten = array();

    /************************************************************************
    //  Ab hier wird der Befehl gesendet.
    //  $Befehle[$i] = aktueller Befehl = Befehl_1 bis Befehl_40
    //  Siehe Protokollbeschreibung
    ************************************************************************/
    $Teile = explode( "_", $Befehle[$i] );
    $funktionen->log_schreiben( print_r( $Teile, 1 ), "    ", 10 );
    stream_set_blocking( $USB, false );
    $Daten = "{IH"; //Startzeichen und Servicekennung
    $Daten .= chr( 2 ); //Anzahl der Nutzdatenbytes
    $Daten .= chr( 1 ); // Prüfsumme
    $Daten .= chr( $Teile[1] ); // LowByte
    $Daten .= chr( 0 ); // Highbyte
    $Daten .= "}"; //Stoppzeichen
    $Antwort = "";
    fputs( $USB, $Daten."\r" );
    for ($k = 1; $k < 50; $k++) {
      $rc = fgets( $USB, 4096 ); // 4096
      usleep( 100000 );
      $Antwort .= $rc;
      if (bin2hex( substr( $Antwort, 0, 1 )) == "7b" and (bin2hex( substr( $Antwort, - 1 )) == "7d" or bin2hex( substr( $Antwort, - 1 )) == "df")) {
        break;
      }
    }
    $funktionen->log_schreiben( utf8_encode( hex2bin( bin2hex( substr( $Antwort, 5, - 1 )))), "   ", 3 );
    stream_set_blocking( $USB, true );
    $funktionen->log_schreiben( "Antwort in HEX: ".bin2hex( $Antwort ), "    ", 8 );
  }
  $rc = unlink( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  if ($rc) {
    $funktionen->log_schreiben( "Datei  /pipe/".$GeraeteNummer.".befehl.steuerung  gelöscht.", "    ", 8 );
  }
}
else {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' nicht vorhanden----", "|- ", 9 );
}
$l = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 8 );

  /****************************************************************************
  //  Ab hier wird der Kessel ausgelesen.
  //  Datenanforderung ETA Kessel
  //  NodeNr: Setzt sich aus der Grundnummer + der Knotenschalterstellung zusammen.
  //  Knotenschalter:
  //  Der Schalter (dip-Switch oder Drehschalter)
  //  befindet sich auf der Platine und steht standardmssig auf  0.
  //  Grundnummer:
  //  Scheitholzkessel: 0x08                 (8 decimal)
  //  Pelletskessel bis 30 kW: 0x10          (16 decimal)
  //  Pelletskessel ab 35 kW: 0x18           (24 decimal)
  //  Hackgutfeuerung: Hauptplatine 0x18     (24 decimal)
  //  Hackgutfeuerung: Drehstromplatine 0x28 (40 decimal)
  //  Heizungserweiterung: 0x20              (32 decimal)
  ****************************************************************************/
  // Scheitholzkessel = Nodenummer 8
  // Bis jetzt nur implementiert
  if ($WR_Adresse == 8) {  // Hex 08
    $funktionen->log_schreiben( "ETA Scheitholzkessel. [8]", "+  ", 7 );
    $aktuelleDaten["Info"]["Modell.Text"] = "ETA Scheitholzkessel";
    stream_set_blocking( $USB, false );
    $Anzahl = 20; // Anzahl der Auszulesenden Parameter
    $INI_Datei = $Pfad."/eta_kessel.ini";

    if (file_exists( $INI_Datei )) {
      $fp = @fopen($INI_Datei, "r");
      $s = 1;
      while($line = fgets($fp))  {
        if ($s > $Anzahl) {
          break;
        }
        if (empty(trim($line))) {
          continue;
        }
        if (substr($line,0,2) == "/*") {
          break;
        }
        $inhalt[$s] = $line;
        $s++;
      }
      $Anzahl = count($inhalt); 

      $funktionen->log_schreiben( "eta_kessel.ini Datei vorhanden. Anzahl Parameter: ".$Anzahl, "+  ", 7 );

      for ($s = 1; $s <= $Anzahl; $s++) {

        $a = "Para".$s;

        switch (trim($inhalt[$s])) {

          case "Tuer":
            $$a = 3;
          break;

          case "Geblaese":
            $$a = 7;
          break;

          case "Kessel":
            $$a = 8;
          break;

          case "Kesselruecklauf":
            $$a = 9;
          break;

          case "PufferUnten":
            $$a = 10;
          break;

          case "PufferMitte":
            $$a = 11;
          break;

          case "PufferOben":
            $$a = 12;
          break;

          case "Boiler":
            $$a = 13;
          break;

          case "Abgas":
            $$a = 15;
          break;

          case "STMotorObenIst":
            $$a = 16;
          break;

          case "STMotorUntenIst":
            $$a = 17;
          break;

          case "HKPumpe1":
            $$a = 22;
          break;

          case "HKPumpe2":
            $$a = 23;
          break;

          case "STMotorObenSoll":;
            $$a = 27;
          break;

          case "STMotorUntenSoll":
            $$a = 28;
          break;

          case "RestSauerstoff":
            $$a = 40;
          break;

          case "Kollektor":
            $$a = 62;
          break;

          case "BoilerUntenSol":
            $$a = 63;
          break;

          case "RaumMK1":
            $$a = 66;
          break;

          case "RaumMK2":
            $$a = 67;
          break;

          case "VorlaufMK1":
            $$a = 68;
          break;

          case "VorlaufMK2":
            $$a = 69;
          break;

          case "Aussentemperatur":
            $$a = 70;
          break;

          case "Pufferladezustand":
            $$a = 75;
          break;

          case "Pufferpumpe":
            $$a = 102;
          break;

          case "BWT_Ruecklauf":
            $$a = 106;
          break;

          case "BWT_Mitte":
            $$a = 107;
          break;

          case "Brenner":
            $$a = 117;
          break;

          case "BoilerObenSol":
            $$a = 161;
          break;

          case "Brauchwasser":
            $$a = 164;
          break;
        }
      }
      unset($a,$s);
    }
    else {

      $Para1 = 8;
      $Para2 = 15;
      $Para3 = 13;
      $Para4 = 164;
      $Para5 = 106;
      $Para6 = 107;
      $Para7 = 75;
      $Para8 = 12;
      $Para9 = 11;
      $Para10 = 10;
      $Para11 = 9;
      $Para12 = 117;
      $Para13 = 62;
      $Para14 = 161;
      $Para15 = 63;
      $Para16 = 70;
      $Para17 = 68;
      $Para18 = 66;
      $Para19 = 69;
      $Para20 = 67;
      $Para21 = 3;
      $Para22 = 102;
      $Para23 = 27;
      $Para24 = 16;
      $Para25 = 28;
      $Para26 = 17;
      $Para27 = 22;
      $Para28 = 23;
      $Para29 = 7;
      $Para30 = 40;
    }


    /******************/
    fgets( $USB, 4096 ); // 4096
    /******************/

    $HighByte = 0; //normalerweise immer 0
    $Intervall = 2; // RefreshTime , aller wieviele Sekunden sollen die Daten von der Heizung gesendet werden
    $Node = $WR_Adresse;
    //Prüfsummenberrechnung
    $PS = ($Anzahl * $Node) + ($Anzahl * $HighByte) + $Intervall;
    for ($i = 1; $i <= $Anzahl; $i++) {
      $a = "Para".$i;
      $PS = $PS + $$a;
    }
    $PS = $PS & 255; // Rest aus Division durch 256
    $Daten = "{MC"; //Startzeichen und Servicekennung
    $Daten .= chr( 1 + ($Anzahl * 3)); //Anzahl der Nutzdatenbytes ( RefreshTime + Anzahl * 3 byte)
    $Daten .= chr( $PS ); //Prfsumme
    $Daten .= chr( $Intervall );
    for ($i = 1; $i <= $Anzahl; $i++) {
      $a = "Para".$i;
      $Daten .= chr( $Node ).chr( $HighByte ).chr( $$a ); //...jeweils 3 byte
    }
    $Daten .= "}"; //Stoppzeichen

    $funktionen->log_schreiben( bin2hex($Daten), "   ", 8 );

    fputs( $USB, $Daten."\r" );
    sleep( 1 );
    for ($k = 1; $k < 200; $k++) {
      $rc = fgets( $USB, 4096 ); // 4096
      usleep( 100000 );
      if (bin2hex( substr( $rc, 0, 1 )) == "7b") {
        $Antwort = $rc;
      }
      if (bin2hex( substr( $Antwort, - 1 )) == "7d") {
        if ((hexdec( bin2hex( substr( $Antwort, 3, 1 ))) + 6) == strlen( $Antwort )) {
          $Header = substr( $Antwort, 1, 2 );
          $Antwort = substr( $Antwort, 5 );
          $Antwort = substr( $Antwort, 0, - 1 );
          $Anzahl = (strlen( $Antwort ) / 5);
          $HexDaten = bin2hex( $Antwort );
          break;
        }
      }
      if (bin2hex( substr( $rc, - 1 )) == "7d") {
        $Antwort .= $rc;
      }
    }
    $funktionen->log_schreiben( "Raw Daten: ".$Header." - ".bin2hex( $Antwort ), "   ", 8 );
    if (isset($HexDaten)) {
      if ($Header == "MD") {
        for ($i = 0; $i < $Anzahl; $i++) {
          $Kesseldaten[hexdec( substr( $HexDaten, ($i * 10 + 2), 4 ))]["Wert"] = $funktionen->hexdecs( substr( $HexDaten, ($i * 10) + 6, 4 ));
        }
      }
      else {
        $funktionen->log_schreiben( "Fehler! ".$Header." - ".bin2hex( $Antwort ), "   ", 7 );
        goto Ausgang;
      }
      $Daten = "{ME"; // Stop der automatischen Sendung
      $Daten .= chr( 0 );
      $Daten .= chr( 0 );
      $Daten .= "}";
      fputs( $USB, $Daten."\r" );
      stream_set_blocking( $USB, true );
      $funktionen->log_schreiben( "Kesseltemperatur: ".($Kesseldaten[8]["Wert"] / 10)." °C", "   ", 7 );
    }
    else {
      $funktionen->log_schreiben( "Fehler! ".$Header." - ".bin2hex( $Antwort ), "   ", 7 );
      $funktionen->log_schreiben( "Daten konnten nicht gelesen werden.", "   ", 3 );
      goto Ausgang;
    }
  }
  /****************************************************************************
  //
  //
  ****************************************************************************/
  elseif ($WR_Adresse == 24) {   // HEX 18
    $funktionen->log_schreiben( "ETA Pelletkessel ab 35kW. [18]", "+  ", 7 );
    $aktuelleDaten["Info"]["Modell.Text"] = "ETA Pelletkessel ab 35kW";
    stream_set_blocking( $USB, false );
    $Anzahl = 14; // Anzahl der Auszulesenden Parameter
    $INI_Datei = $Pfad."/eta_kessel.ini";

    if (file_exists( $INI_Datei )) {
      $fp = @fopen($INI_Datei, "r");
      $s = 1;
      while($line = fgets($fp))  {
        if ($s > $Anzahl) {
          break;
        }
        if (empty(trim($line))) {
          continue;
        }
        if (substr($line,0,2) == "/*") {
          break;
        }
        $inhalt[$s] = $line;
        $s++;
      }
      $Anzahl = count($inhalt); 

      $funktionen->log_schreiben( "eta_kessel.ini Datei vorhanden. Anzahl Parameter: ".$Anzahl, "+  ", 7 );

      for ($s = 1; $s <= $Anzahl; $s++) {

        $a = "Para".$s;

        switch (trim($inhalt[$s])) {

          case "Kessel":
            $$a = 20;
          break;

          case "Kesselruecklauf":
            $$a = 112;
          break;

          case "Fremdwaerme":
            $$a = 88;
          break;

          case "Abgas":
            $$a = 19;
          break;

          case "PufferOben":
            $$a = 77;
          break;

          case "PufferUnten":
            $$a = 78;
          break;

          case "Boiler":
            $$a = 21;
          break;

          case "BoilerUnten":
            $$a = 167;
          break;

          case "Aussen":
            $$a = 22;
          break;

          case "VorlaufMK0":
            $$a = 23;
          break;

          case "RaumMK0":
            $$a = 25;
          break;

          case "VorlaufMK1":;
            $$a = 24;
          break;

          case "RaumMK1":
            $$a = 26;
          break;

          case "Pelletsvorrat":
            $$a = 143;
          break;

        }
      }
      unset($a,$s);
    }
    else {

      $Para1 = 20;
      $Para2 = 112;
      $Para3 = 88;
      $Para4 = 19;
      $Para5 = 77;
      $Para6 = 78;
      $Para7 = 21;
      $Para8 = 167;
      $Para9 = 22;
      $Para10 = 23;
      $Para11 = 25;
      $Para12 = 24;
      $Para13 = 26;
      $Para14 = 143;
    }

    /******************/
    fgets( $USB, 4096 ); // 4096
    /******************/

    $HighByte = 0; //normalerweise immer 0
    $Intervall = 2; // RefreshTime , aller wieviele Sekunden sollen die Daten von der Heizung gesendet werden
    $Node = $WR_Adresse;
    //Prüfsummenberrechnung
    $PS = ($Anzahl * $Node) + ($Anzahl * $HighByte) + $Intervall;
    for ($i = 1; $i <= $Anzahl; $i++) {
      $a = "Para".$i;
      $PS = $PS + $$a;
    }
    $PS = $PS & 255; // Rest aus Division durch 256
    $Daten = "{MC"; //Startzeichen und Servicekennung
    $Daten .= chr( 1 + ($Anzahl * 3)); //Anzahl der Nutzdatenbytes ( RefreshTime + Anzahl * 3 byte)
    $Daten .= chr( $PS ); //Prfsumme
    $Daten .= chr( $Intervall );
    for ($i = 1; $i <= $Anzahl; $i++) {
      $a = "Para".$i;
      $Daten .= chr( $Node ).chr( $HighByte ).chr( $$a ); //...jeweils 3 byte
    }
    $Daten .= "}"; //Stoppzeichen

    $funktionen->log_schreiben( bin2hex($Daten), "   ", 8 );

    fputs( $USB, $Daten."\r" );
    sleep( 1 );
    for ($k = 1; $k < 20; $k++) {
      $rc = fgets( $USB, 4096 ); // 4096
      $funktionen->log_schreiben( $k."Raw Daten ".bin2hex( $rc ), "   ", 8 );
      usleep( 500000 );
      if (bin2hex( substr( $rc, 0, 1 )) == "7b") {
        $Antwort = $rc;
      }
      if (bin2hex( substr( $Antwort, - 1 )) == "df" or bin2hex( substr( $Antwort, - 1 )) == "7d") {
        if ((hexdec( bin2hex( substr( $Antwort, 3, 1 ))) + 6) == strlen( $Antwort )) {
          $Header = substr( $Antwort, 1, 2 );
          $Antwort = substr( $Antwort, 5 );
          $Antwort = substr( $Antwort, 0, - 1 );
          $Anzahl = (strlen( $Antwort ) / 5);
          $HexDaten = bin2hex( $Antwort );
          break;
        }
      }
      if (bin2hex( substr( $rc, - 1 )) == "df" or bin2hex( substr( $rc, - 1 )) == "7d") {
        $Antwort .= $rc;
      }
    }
    $funktionen->log_schreiben( "Raw Daten: ".$Header." - ".bin2hex( $Antwort ), "   ", 8 );
    if (isset($HexDaten)) {
      if ($Header == "MD") {
        for ($i = 0; $i < $Anzahl; $i++) {
          $Kesseldaten[hexdec( substr( $HexDaten, ($i * 10 + 2), 4 ))]["Wert"] = $funktionen->hexdecs( substr( $HexDaten, ($i * 10) + 6, 4 ));
        }
      }
      else {
        $funktionen->log_schreiben( "Fehler! ".$Header." - ".bin2hex( $Antwort ), "   ", 7 );
        goto Ausgang;
      }
      $Daten = "{ME"; // Stop der automatischen Sendung
      $Daten .= chr( 0 );
      $Daten .= chr( 0 );
      $Daten .= "}";
      fputs( $USB, $Daten."\r" );
      stream_set_blocking( $USB, true );
      $funktionen->log_schreiben( "Kesseltemperatur: ".($Kesseldaten[20]["Wert"] / 10)." °C", "   ", 7 );
    }
    else {
      $funktionen->log_schreiben( "Fehler! ".$Header." - ".bin2hex( $Antwort ), "   ", 7 );
      $funktionen->log_schreiben( "Daten konnten nicht gelesen werden.", "   ", 3 );
      goto Ausgang;
    }
  }
  elseif ($WR_Adresse > 8) {
    $funktionen->log_schreiben( "Dieses Modell ist noch nicht implementiert. Bitte melden: support@solaranzeige.de  NodeNr.".$WR_Adresse, "   ", 7 );
    goto Ausgang;
  }
  elseif ($WR_Adresse == 0) {
    $funktionen->log_schreiben( "Bitte die richtige NodeNummer in der user.config.php eingeben: WR_Adresse = 0; gibt es nicht.", "   ", 7 );
    goto Ausgang;
  }
  elseif (!isset($Kesseldaten)) {
    $funktionen->log_schreiben( "Bitte die richtige NodeNummer in der user.config.php eingeben: $WR_Adresse = NodeNummer", "   ", 7 );
    goto Ausgang;
  }

  $funktionen->log_schreiben( "Kesseldaten: ".print_r($Kesseldaten,1), "   ", 8 );

  foreach ($Kesseldaten as $Nummer => $Wert) {
    switch ($Nummer) {

      case 3:
        $aktuelleDaten["Scheitholzkessel"]["Tuer"] = ($Kesseldaten[3]["Wert"]);
        break;

      case 7:
        $aktuelleDaten["Scheitholzkessel"]["Geblaese"] = ($Kesseldaten[7]["Wert"]);
        break;

      case 8:
        $aktuelleDaten["Scheitholzkessel"]["Kessel"] = ($Kesseldaten[8]["Wert"] / 10);
        break;

      case 9:
        $aktuelleDaten["Scheitholzkessel"]["Kesselruecklauf"] = ($Kesseldaten[9]["Wert"] / 10);
        break;

      case 10:
        $aktuelleDaten["Scheitholzkessel"]["PufferUnten"] = ($Kesseldaten[10]["Wert"] / 10);
        break;

      case 11:
        $aktuelleDaten["Scheitholzkessel"]["PufferMitte"] = ($Kesseldaten[11]["Wert"] / 10);
        break;

      case 12:
        $aktuelleDaten["Scheitholzkessel"]["PufferOben"] = ($Kesseldaten[12]["Wert"] / 10);
        break;

      case 13:
        $aktuelleDaten["Scheitholzkessel"]["Boiler"] = ($Kesseldaten[13]["Wert"] / 10);
        break;

      case 15:
        $aktuelleDaten["Scheitholzkessel"]["Abgas"] = ($Kesseldaten[15]["Wert"] / 10);
        break;

      case 16:
        $aktuelleDaten["Scheitholzkessel"]["STMotorObenIst"] = ($Kesseldaten[16]["Wert"] / 10);
        break;

      case 17:
        $aktuelleDaten["Scheitholzkessel"]["STMotorUntenIst"] = ($Kesseldaten[17]["Wert"] / 10);
        break;

      case 22:
        $aktuelleDaten["Scheitholzkessel"]["HKPumpe1"] = ($Kesseldaten[22]["Wert"] / 10);
        break;

      case 23:
        $aktuelleDaten["Scheitholzkessel"]["HKPumpe2"] = ($Kesseldaten[23]["Wert"] / 10);
        break;

      case 27:
        $aktuelleDaten["Scheitholzkessel"]["STMotorObenSoll"] = ($Kesseldaten[27]["Wert"] / 10);
        break;

      case 28:
        $aktuelleDaten["Scheitholzkessel"]["STMotorUntenSoll"] = ($Kesseldaten[28]["Wert"] / 10);
        break;

      case 40:
        $aktuelleDaten["Scheitholzkessel"]["RestSauerstoff"] = ($Kesseldaten[40]["Wert"] / 10);
        break;

      case 62:
        $aktuelleDaten["Scheitholzkessel"]["Kollektor"] = ($Kesseldaten[62]["Wert"] / 10);
        break;

      case 63:
        $aktuelleDaten["Scheitholzkessel"]["BoilerUntenSol"] = ($Kesseldaten[63]["Wert"] / 10);
        break;

      case 66:
        $aktuelleDaten["Scheitholzkessel"]["RaumMK1"] = ($Kesseldaten[66]["Wert"] / 10);
        break;

      case 67:
        $aktuelleDaten["Scheitholzkessel"]["RaumMK2"] = ($Kesseldaten[67]["Wert"] / 10);
        break;

      case 68:
        $aktuelleDaten["Scheitholzkessel"]["VorlaufMK1"] = ($Kesseldaten[68]["Wert"] / 10);
        break;

      case 69:
        $aktuelleDaten["Scheitholzkessel"]["VorlaufMK2"] = ($Kesseldaten[69]["Wert"] / 10);
        break;

      case 70:
        $aktuelleDaten["Scheitholzkessel"]["Aussentemperatur"] = ($Kesseldaten[70]["Wert"] / 10);
        break;

      case 75:
        $aktuelleDaten["Scheitholzkessel"]["Pufferladezustand"] = ($Kesseldaten[75]["Wert"]);
        break;

      case 102:
        $aktuelleDaten["Scheitholzkessel"]["Pufferpumpe"] = ($Kesseldaten[102]["Wert"]);
        break;

      case 106:
        $aktuelleDaten["Scheitholzkessel"]["BWT_Ruecklauf"] = ($Kesseldaten[106]["Wert"] / 10);
        break;

      case 107:
        $aktuelleDaten["Scheitholzkessel"]["BWT_Mitte"] = ($Kesseldaten[107]["Wert"] / 10);
        break;

      case 117:
        $aktuelleDaten["Scheitholzkessel"]["Brenner"] = ($Kesseldaten[117]["Wert"] / 10);
        break;

      case 161:
        $aktuelleDaten["Scheitholzkessel"]["BoilerObenSol"] = ($Kesseldaten[161]["Wert"] / 10);
        break;

      case 164:
        $aktuelleDaten["Scheitholzkessel"]["Brauchwasser"] = ($Kesseldaten[164]["Wert"] / 10);
        break;


      /************  Pellet Öfen  *************************************************************/


      case 19:
        $aktuelleDaten["Pelletkessel35kw"]["Abgas"] = ($Kesseldaten[19]["Wert"] / 10);
        break;

      case 20:
        $aktuelleDaten["Pelletkessel35kw"]["Kessel"] = ($Kesseldaten[20]["Wert"] / 10);
        break;

      case 21:
        $aktuelleDaten["Pelletkessel35kw"]["Boiler"] = ($Kesseldaten[21]["Wert"] / 10);
        break;

      case 22:
        $aktuelleDaten["Pelletkessel35kw"]["Aussen"] = ($Kesseldaten[22]["Wert"] / 10);
        break;

      case 23:
        $aktuelleDaten["Pelletkessel35kw"]["VorlaufMK0"] = ($Kesseldaten[23]["Wert"] / 10);
        break;

      case 24:
        $aktuelleDaten["Pelletkessel35kw"]["VorlaufMK1"] = ($Kesseldaten[24]["Wert"] / 10);
        break;

      case 25:
        $aktuelleDaten["Pelletkessel35kw"]["RaumMK0"] = ($Kesseldaten[25]["Wert"] / 10);
        break;

      case 26:
        $aktuelleDaten["Pelletkessel35kw"]["RaumMK1"] = ($Kesseldaten[26]["Wert"] / 10);
        break;

      case 77:
        $aktuelleDaten["Pelletkessel35kw"]["PufferOben"] = ($Kesseldaten[77]["Wert"] / 10);
        break;

      case 78:
        $aktuelleDaten["Pelletkessel35kw"]["PufferUnten"] = ($Kesseldaten[78]["Wert"] / 10);
        break;

      case 88:
        $aktuelleDaten["Pelletkessel35kw"]["Fremdwaerme"] = ($Kesseldaten[88]["Wert"] / 10);
        break;

      case 112:
        $aktuelleDaten["Pelletkessel35kw"]["Kesselruecklauf"] = ($Kesseldaten[112]["Wert"] / 10);
        break;

      case 143:
        $aktuelleDaten["Pelletkessel35kw"]["Pelletvorrat"] = ($Kesseldaten[143]["Wert"] / 100); // in Tonnen
        break;

      case 167:
        $aktuelleDaten["Pelletkessel35kw"]["BoilerUnten"] = ($Kesseldaten[167]["Wert"] / 10);
        break;

    }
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
  $aktuelleDaten["Info"]["Firmware.Text"] = "1";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date( "Y.W" ) <= "2026.01") {
    // Woche 51
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 5 );
  }
  else {
    $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );
  }


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/eta_kessel_math.php" )) {
    include 'eta_kessel_math.php'; // Falls etwas neu berechnet werden muss.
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
    $funktionen->log_schreiben( "Schleife: ".($l)." Zeitspanne: ".(floor( (55 - (time( ) - $Start)) / ($Wiederholungen - $l + 1))), "   ", 7 );
    sleep( floor( (55 - (time( ) - $Start)) / ($Wiederholungen - $l + 1)));
  }
  if ($Wiederholungen <= $l or $l >= 6) {
    $funktionen->log_schreiben( "Schleife ".$l." Ausgang...", "   ", 5 );
    break;
  }
  $l++;
} while (($Start + 54) > time( ));
/**********************************************************************/

if ($WR_Adresse >= 8) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
  *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $aktuelleDaten["Solarspannung"] = $aktuelleDaten["Solarspannung1"];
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

if (is_resource($USB)) {
  fclose($USB);
}



$funktionen->log_schreiben( "-------------   Stop   eta_kessel.php   ---------------------- ", "|--", 6 );
return;
?>
