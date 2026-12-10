#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2016]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des RCT Wechselrichtzers über die
//  LAN Schnittstelle.
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
//
*****************************************************************************/
$path_parts = pathinfo($argv[0]);
$Pfad = $path_parts['dirname'];
if (!is_file($Pfad."/1.user.config.php")) {
  // Handelt es sich um ein Multi Regler System?
  require($Pfad."/user.config.php");
}

require_once($Pfad."/phpinc/funktionen.inc.php");
if (!isset($funktionen)) {
  $funktionen = new funktionen();
}
// Im Fall, dass man die Device manuell eingeben muss
if (isset($USBDevice) and !empty($USBDevice)) {
  $USBRegler = $USBDevice;
}

$Tracelevel = 7;  //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Device = "WR"; // WR = Wechselrichter
$Version = "";
$Start = time();  // Timestamp festhalten
$funktionen->log_schreiben("-------------   Start  rct_wr.php    -------------------------- ","|--",6);

$funktionen->log_schreiben("Zentraler Timestamp: ".$zentralerTimestamp,"   ",8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;

setlocale(LC_TIME,"de_DE.utf8");
$funktionen->log_schreiben( "RCT: ".$WR_IP." Port: ".$WR_Port." GeräteID: ".$WR_Adresse, "   ", 6 ); 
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

$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5);   // 5 = Timeout in Sekunden
if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter ".$WR_IP."  Port: ".$WR_Port,"XX ",3);
  $funktionen->log_schreiben("Exit.... ","XX ",9);
  goto Ausgang;
}

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...","+  ",7);

  /****************************************************************************
  //  Ab hier wird der Wechselrichter ausgelesen.
  //
  //  function rct_auslesen($COM1,$Register,$Laenge,$Typ,$UnitID,$Befehl="03")
  //
  // $aktuelleDaten["AC_Spannung_R"]
  // $aktuelleDaten["AC_Spannung_S"]
  // $aktuelleDaten["AC_Spannung_T"]
  // $aktuelleDaten["Anz_PV_Strings"]
  // $aktuelleDaten["PV1_Spannung"]
  // $aktuelleDaten["PV2_Spannung"]
  // $aktuelleDaten["PV1_Strom"]
  // $aktuelleDaten["PV2_Strom"]
  // $aktuelleDaten["PV_Leistung"]
  // $aktuelleDaten["PV1_Leistung"]
  // $aktuelleDaten["PV2_Leistung"]
  // $aktuelleDaten["AC_Leistung"]
  // $aktuelleDaten["AC_Frequenz"]
  // $aktuelleDaten["WattstundenGesamtHeute"]
  // $aktuelleDaten["Hausverbrauch"]
  // $aktuelleDaten["AC_Leistung_R"]
  // $aktuelleDaten["AC_Leistung_S"]
  // $aktuelleDaten["AC_Leistung_T"]
  // $aktuelleDaten["Bezug"]
  // $aktuelleDaten["Einspeisung"]
  //
  //
  // Ab läuft stabil ab Firmware Version 2.3.5234
  //
  ****************************************************************************/

    $Command = "01";
    $Laenge = "04";
    $Form = "float";

    $ID = "CF053085";
    // rct_auslesen($COM,$Command,$Laenge,$ID,$Form = "float") {
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Spannung_R"] = $Ergebnis["Wert"];
    }
    else {
      $funktionen->log_schreiben("Lesefehler...","+  ",7);
      goto Ausgang;
    }

    $ID = "54B4684E";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Spannung_S"] = $Ergebnis["Wert"];
    }
    else {
      $funktionen->log_schreiben("Lesefehler....","+  ",7);
      goto Ausgang;
    }

    $ID = "2545E22D2D";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Spannung_T"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "B55BA2CE";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV1_Spannung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "B0041187";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV2_Spannung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "DB11855B";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV1_Leistung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "0CB5D21B";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV2_Leistung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "BD55905F";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["WattstundenGesamtHeute"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "1AC87AA0";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Hausverbrauch"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "27BE51D9";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Leistung_R"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "F5584F90";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Leistung_S"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "B221BCFA";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Leistung_T"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $aktuelleDaten["AC_Leistung"] = round($aktuelleDaten["AC_Leistung_R"] + $aktuelleDaten["AC_Leistung_S"] + $aktuelleDaten["AC_Leistung_T"]);


    $ID = "A7FA5C5D";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Batterie_Spannung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "959930BF";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["SOC_1"] = round(($Ergebnis["Wert"]*100),1);
    }
    else {
      goto Ausgang;
    }

    $ID = "8B4BE168";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["SOC_2"] = round(($Ergebnis["Wert"]*100),1);
    }
    else {
      goto Ausgang;
    }



    $ID = "8B9FF008";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["SOC_Zielwert"] = round(($Ergebnis["Wert"]*100),1);
    }
    else {
      goto Ausgang;
    }

    $funktionen->log_schreiben("SOC Zielwert: ".$aktuelleDaten["SOC_Zielwert"],"   ",10);

    $ID = "381B8BF9";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["SOH"] = round(($Ergebnis["Wert"]*100),1);
    }
    else {
      goto Ausgang;
    }

    $funktionen->log_schreiben("SoH: ".$aktuelleDaten["SOH"],"   ",10);
     

    $ID = "BF9B6042";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"String");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Softwareversion"] = ($Ergebnis["Wert"]);
    }
    else {
      goto Ausgang;
    }

    $funktionen->log_schreiben("Softwareversion: ".$aktuelleDaten["Softwareversion"],"   ",2);


    $ID = "400F015B";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Batterie_Leistung"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    if ($aktuelleDaten["Batterie_Leistung"] > 0 ) {
      $aktuelleDaten["Batterie_Entladung"] = $aktuelleDaten["Batterie_Leistung"]; 
      $aktuelleDaten["Batterie_Ladung"] = 0; 
    }
    else {
      $aktuelleDaten["Batterie_Ladung"] = abs($aktuelleDaten["Batterie_Leistung"]); 
      $aktuelleDaten["Batterie_Entladung"] = 0; 
    }


    $ID = "902AFAFB";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Temperatur"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "F79D41D9";         // Neu 28.7.25
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Temperatur1"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "4F735D10";        // Neu 28.7.25
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Temperatur2"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "5F33284E";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"U32");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["DeviceStatus"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "37F9D5CA";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"Hex");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["FehlerCode"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "B1EF67CE";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"float");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["WattstundenGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "7924ABD9";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"String");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Firmware"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "1C4A665F";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"float");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["AC_Frequenz"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }



    $ID = "FBD94C1F";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"float");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Batterie_Ah"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "91617C58";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["GridPower"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "E96F1844";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["ExternalPower"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "C0DF2978";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,"U32");
    if (is_array($Ergebnis)) {
      $aktuelleDaten["BatZyklen"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "FC724A9E";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV1_EnergieGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "68EEFD3D";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["PV2_EnergieGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    //  Ab hier neu vom 6.2.2024

    $ID = "27C828F4";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["EinspeisungGesamtsumme"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }


    $ID = "44D4C533";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["EinspeisungGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "1BFA5A33";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["BezugGesamtsumme"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "62FBE7DC";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["BezugGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "79C0A724";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["WR_EnergieGesamtsumme"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "B1EF67CE";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["WR_EnergieGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "7E096024";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["HausverbrauchGesamtsumme"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "EFF4B537";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["HausverbrauchGesamt"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "A59C8428";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["GeneratorEingang"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    $ID = "71765BD8";
    $Ergebnis = $funktionen->rct_auslesen($COM1,$Command,$Laenge,$ID,$Form);
    if (is_array($Ergebnis)) {
      $aktuelleDaten["Batterie_Status"] = $Ergebnis["Wert"];
    }
    else {
      goto Ausgang;
    }

    /********************************************************/

    if ($aktuelleDaten["GridPower"] > 0) {
      $aktuelleDaten["Bezug"] = $aktuelleDaten["GridPower"];
      $aktuelleDaten["Einspeisung"] = 0;
    }
    else {
      $aktuelleDaten["Einspeisung"] = abs($aktuelleDaten["GridPower"]);
      $aktuelleDaten["Bezug"] = 0;
    }



    $aktuelleDaten["PV_Leistung"] = $aktuelleDaten["PV1_Leistung"] + $aktuelleDaten["PV2_Leistung"];




    $aktuelleDaten["Anz_PV_Strings"] = 2; // Dummy, diesen Wert liefert das Gerät nicht
    $aktuelleDaten["PV1_Strom"] = 0;      // Dummy, diesen Wert liefert das Gerät nicht
    $aktuelleDaten["PV2_Strom"] = 0;      // Dummy, diesen Wert liefert das Gerät nicht
    $aktuelleDaten["Anz_MPP_Trackers"] = $aktuelleDaten["Anz_PV_Strings"];
    $aktuelleDaten["ModellID"] = substr($aktuelleDaten["Firmware"],5,2);
    $aktuelleDaten["Effizienz"] = 0;      // Dummy, diesen Wert liefert das Gerät nicht
    // $aktuelleDaten["Batterie_Status"] = 0;// Dummy, diesen Wert liefert das Gerät nicht
    $aktuelleDaten["Produkt"] = "RCT Wechselrichter";
    $funktionen->log_schreiben("Seriennummer: ".$aktuelleDaten["Firmware"],"   ",2);

    if ($aktuelleDaten["SOC_2"] > 0) {
      $aktuelleDaten["SOC"] = round((($aktuelleDaten["SOC_1"] + $aktuelleDaten["SOC_2"]) / 2 ),0);
    }
    else {
      $aktuelleDaten["SOC"] = $aktuelleDaten["SOC_1"];
    }
    $funktionen->log_schreiben("SOC: ".$aktuelleDaten["SOC"].", SOC_1: ".$aktuelleDaten["SOC_1"].", SOC_2: ".$aktuelleDaten["SOC_2"],"   ",2);

    $funktionen->log_schreiben(var_export($aktuelleDaten,1),"   ",8);

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
  ****************************************************************************/






  /***************************************************************************
  //  Falls ein ErrorCode vorliegt, wird er hier in einen lesbaren
  //  Text umgewandelt, sodass er als Fehlermeldung gesendet werden kann.
  //  Die Funktion ist noch nicht überall implementiert.
  ***************************************************************************/
  $FehlermeldungText = "";


  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
  ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Objekt"] = $Objekt;
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"]+10);

  $funktionen->log_schreiben(var_export($aktuelleDaten,1),"   ",8);


  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if ( file_exists ("/var/www/html/rct_wr_math.php")) {
    include 'rct_wr_math.php';  // Falls etwas neu berechnet werden muss.
  }



  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
  **************************************************************************/
  if ($MQTT) {
    $funktionen->log_schreiben("MQTT Daten zum [ $MQTTBroker ] senden.","   ",1);
    require($Pfad."/mqtt_senden.php");
  }

  /****************************************************************************
  //  Zeit und Datum
  ****************************************************************************/
  //  Der Regler hat keine interne Uhr! Deshalb werden die Daten vom Raspberry benutzt.
  $aktuelleDaten["Timestamp"] = time();
  $aktuelleDaten["Monat"]     = date("n");
  $aktuelleDaten["Woche"]     = date("W");
  $aktuelleDaten["Wochentag"] = strftime("%A",time());
  $aktuelleDaten["Datum"]     = date("d.m.Y");
  $aktuelleDaten["Uhrzeit"]   = date("H:i:s");



  /****************************************************************************
  //  InfluxDB  Zugangsdaten ...stehen in der user.config.php
  //  falls nicht, sind das hier die default Werte.
  ****************************************************************************/
  $aktuelleDaten["InfluxAdresse"] = $InfluxAdresse;
  $aktuelleDaten["InfluxPort"] = $InfluxPort;
  $aktuelleDaten["InfluxUser"] =  $InfluxUser;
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
      $rc = $funktionen->influx_remote_test();
      if ($rc) {
        $rc = $funktionen->influx_remote($aktuelleDaten);
        if ($rc) {
          $RemoteDaten = false;
        }
      }
      else {
        $RemoteDaten = false;
      }
    }
    if ($InfluxDB_local) {
      $rc = $funktionen->influx_local($aktuelleDaten);
    }
  }
  else {
    $rc = $funktionen->influx_local($aktuelleDaten);
  }




  if (is_file($Pfad."/1.user.config.php")) {
    // Ausgang Multi-Regler-Version
    $Zeitspanne = (7 - (time() - $Start));
    $funktionen->log_schreiben("Multi-Regler-Ausgang. ".$Zeitspanne,"   ",2);
    if ($Zeitspanne > 0) {
      sleep($Zeitspanne);
    }
    break;
  }
  else {
    $funktionen->log_schreiben("Schleife: ".($i)." Zeitspanne: ".(floor((56 - (time() - $Start))/($Wiederholungen-$i+1))),"   ",9);
    sleep(floor((56 - (time() - $Start))/($Wiederholungen-$i+1)));
  }
  if ($Wiederholungen <= $i or $i >= 1) {  
    //  Die RCT Wechselrichter dürfen nur einmal pro Minute ausgelesen werden!
    $funktionen->log_schreiben("Schleife ".$i." Ausgang...","   ",5);
    break;
  }

  $i++;
} while (($Start + 54) > time());




/*********************************************************************
//  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
//  übertragen.
*********************************************************************/
if (isset($Homematic) and $Homematic == true) {
  $funktionen->log_schreiben("Daten werden zur HomeMatic übertragen...","   ",8);
  require($Pfad."/homematic.php");
}

/*********************************************************************
//  Sollen Nachrichten an einen Messenger gesendet werden?
//  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
//  Gerät aktiviert sein.
*********************************************************************/
if (isset($Messenger) and $Messenger == true) {
  $funktionen->log_schreiben("Nachrichten versenden...","   ",8);
  require($Pfad."/meldungen_senden.php");
}

$funktionen->log_schreiben("OK. Datenübertragung erfolgreich.","   ",7);

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben("-------------   Stop   rct_wr.php    -------------------------- ","|--",6);

return;






?>
