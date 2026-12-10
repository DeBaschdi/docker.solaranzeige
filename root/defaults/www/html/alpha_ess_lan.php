<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2023]  [Ulrich Kunz]
//  Mit freundlicher Unterstützung von "Solibu"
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
//  Es dient dem Auslesen des Wechselrichters ALPHA ESS Hi10 Modbus-TCP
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
$RemoteDaten = true;
$Start = time( ); // Timestamp festhalten
$funktionen->log_schreiben( "----------------------   Start  alpha_ess_lan.php   --------------------- ", "|--", 6 );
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

$funktionen->log_schreiben( "Hardware Version: ".$Platine, "o  ", 8 );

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

/*****************************************************************************
//  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
//  pro Tag zu speichern.
//
*****************************************************************************/
$StatusFile = $Pfad."/database/".$GeraeteNummer.".WhProTag.txt";
if (!file_exists( $StatusFile )) {

  /***************************************************************************
  //  Inhalt der Status Datei anlegen, wenn nicht existiert.
  ***************************************************************************/
  $rc = file_put_contents( $StatusFile, "0" );
  if ($rc === false) {
    $funktionen->log_schreiben( "Konnte die Datei whProTag_delta.txt nicht anlegen.", 5 );
  }
  $aktuelleDaten["Summen"]["WattstundenGesamtHeute"] = 0;
}
else {
  $aktuelleDaten["Summen"]["WattstundenGesamtHeute"] = file_get_contents( $StatusFile );
  $funktionen->log_schreiben( "WattstundenGesamtHeute: ".$aktuelleDaten["Summen"]["WattstundenGesamtHeute"], "   ", 8 );
}
$COM1 = fsockopen( $WR_IP, $WR_Port, $errno, $errstr, 5 );
if (!is_resource( $COM1 )) {
  $funktionen->log_schreiben( "Kein Kontakt zum Wechselrichter ".$WR_IP.", Port: ".$WR_Port.", Fehlermeldung: ".$errstr, "XX ", 3 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 9 );
  goto Ausgang;
}
$i = 1;
do {
  $funktionen->log_schreiben( "Die Daten werden ausgelesen...", "+  ", 9 );
  $aktuelleDaten["Produkt.Text"] = "Alpha ESS Hi10";
  $aktuelleDaten["Firmware.Text"] = "1.0";

  /****************************************************************************
  //  Neue Software Version   Handuch V. 1.23
  //
  //  Ergebniswerte:
  //  $aktuelleDaten["Firmware"]                Nummer
  //  $aktuelleDaten["Produkt"]                 Text
  //  $aktuelleDaten["Objekt"]                  Text
  //
  //
  //  BMU-SW-Version"] = 157                Batterie Management Einheit
  //  LMU-SW-Version"] = 239                Lokale Management Einheit
  //  ISO-SW-Version"] = 155                Landesversion
  //
  ****************************************************************************/
  $Befehl["DeviceID"] = $WR_ID;
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "0000"; // Meter
  $Befehl["RegisterCount"] = "0037"; //hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $funktionen->log_schreiben( $rc, "   ", 9 );
  $aktuelleDaten["Netz"]["EinspeisungGesamt"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( 10 ) * 4)), 8 )) * 10);
  $aktuelleDaten["Netz"]["BezugGesamt"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( 12 ) * 4)), 8 )) * 10);
  $aktuelleDaten["Netz"]["Spannung_R"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 14 ) * 4)), 4 ));
  $aktuelleDaten["Netz"]["Spannung_S"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 15 ) * 4)), 4 ));
  $aktuelleDaten["Netz"]["Spannung_T"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 16 ) * 4)), 4 ));
  $aktuelleDaten["Netz"]["Strom_R"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 17 ) * 4)), 4 )) / 10;
  $aktuelleDaten["Netz"]["Strom_S"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 18 ) * 4)), 4 )) / 10;
  $aktuelleDaten["Netz"]["Strom_T"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 19 ) * 4)), 4 )) / 10;
  $aktuelleDaten["Netz"]["Frequenz"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "1A" ) * 4)), 4 )) / 100);
  $aktuelleDaten["Netz"]["Wirkleistung_R"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "1B" ) * 4)), 8 ));
  $aktuelleDaten["Netz"]["Wirkleistung_S"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "1D" ) * 4)), 8 ));
  $aktuelleDaten["Netz"]["Wirkleistung_T"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "1F" ) * 4)), 8 ));
  $aktuelleDaten["Netz"]["WirkleistungGesamt"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "21" ) * 4)), 8 ));

  /****** PV-Zähler Betrieb ******************/
  $Befehl["RegisterAddress"] = "0144"; // 0x90 PV Meter Running Data
  $Befehl["RegisterCount"] = "0027"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $funktionen->log_schreiben( $rc, "   ", 9 );
  $aktuelleDaten["PV"]["EinspeisungGesamt"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "0" ) * 4)), 8 )) * 10);
  $aktuelleDaten["PV"]["BezugGesamt"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "2" ) * 4)), 8 )) * 10);
  $aktuelleDaten["PV"]["Wirkleistung_R"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "0B" ) * 4)), 8 )));
  $aktuelleDaten["PV"]["Wirkleistung_S"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "0D" ) * 4)), 8 )));
  $aktuelleDaten["PV"]["Wirkleistung_T"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "0F" ) * 4)), 8 )));
  $aktuelleDaten["PV"]["LeistungGesamt"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "11" ) * 4)), 8 )));

  /***** Batterie ****/
  $Befehl["RegisterAddress"] = "0256"; // 0x100 Battery
  $Befehl["RegisterCount"] = "0049"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $funktionen->log_schreiben( $rc, "   ", 9 );
  $aktuelleDaten["Batterie"]["Spannung"] = (hexdec( substr( $rc, ((hexdec( "0" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["Strom"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "1" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["SOC"] = (hexdec( substr( $rc, ((hexdec( "2" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["Status"] = (substr( $rc, ((hexdec( "3" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["Relaisstatus"] = (substr( $rc, ((hexdec( "4" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["MaxTemp"] = (hexdec( substr( $rc, ((hexdec( "10" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["BMU-SW-Version"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "15" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["LMU-SW-Version"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "16" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["ISO-SW-Version"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "17" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["Batterieanzahl"] = hexdec( substr( $rc, ((hexdec( "18" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["Kapazitaet"] = (hexdec( substr( $rc, ((hexdec( "19" ) * 4)), 4 )));
  $aktuelleDaten["Batterie"]["SOH"] = (hexdec( substr( $rc, ((hexdec( "1B" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["Warnungen"] = base_convert( substr( $rc, ((hexdec( "1C" ) * 4)), 4 ), 16, 2 );
  $aktuelleDaten["Batterie"]["Fehler"] = base_convert( substr( $rc, ((hexdec( "1E" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Batterie"]["LadeenergieGesamt"] = (hexdec( substr( $rc, ((hexdec( "20" ) * 4)), 8 )) * 10);
  $aktuelleDaten["Batterie"]["EntladeenergieGesamt"] = (hexdec( substr( $rc, ((hexdec( "22" ) * 4)), 8 )) * 10);
  $aktuelleDaten["Batterie"]["Netzladeenergie"] = (hexdec( substr( $rc, ((hexdec( "24" ) * 4)), 8 )) * 10);
  $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "26" ) * 4)), 4 ));
  $aktuelleDaten["Batterie"]["RemainingTime"] = (hexdec( substr( $rc, ((hexdec( "27" ) * 4)), 4 )));
  $aktuelleDaten["Batterie"]["ImplementationChargeSOC"] = (hexdec( substr( $rc, ((hexdec( "28" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["ImplementationDischargeSOC"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "29" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["RemainingChargeSOC"] = (hexdec( substr( $rc, ((hexdec( "2A" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["RemainingDischargeSOC"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "2B" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Batterie"]["MaxChargePower"] = (hexdec( substr( $rc, ((hexdec( "2C" ) * 4)), 4 )));
  $aktuelleDaten["Batterie"]["MaxDischargePower"] = ($funktionen->hexdecs( substr( $rc, ((hexdec( "2D" ) * 4)), 4 )));
  $funktionen->log_schreiben( "BMU - LMU - ISO  SW-Versionen:   ".$aktuelleDaten["Batterie"]["BMU-SW-Version"]." - ".$aktuelleDaten["Batterie"]["LMU-SW-Version"]." - ".$aktuelleDaten["Batterie"]["ISO-SW-Version"], "   ", 2 );

  /******** Wechselrichter ***********/
  $Befehl["RegisterAddress"] = "1024"; //0x400 Inverter
  $Befehl["RegisterCount"] = "0053"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $funktionen->log_schreiben( $rc, "   ", 9 );
  $aktuelleDaten["Inverter"]["AC_Spannung_R"] = (hexdec( substr( $rc, ((hexdec( "0" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Spannung_S"] = (hexdec( substr( $rc, ((hexdec( "1" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Spannung_T"] = (hexdec( substr( $rc, ((hexdec( "2" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Strom_R"] = (hexdec( substr( $rc, ((hexdec( "3" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Strom_S"] = (hexdec( substr( $rc, ((hexdec( "4" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Strom_T"] = (hexdec( substr( $rc, ((hexdec( "5" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_Leistung_R"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "6" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_Leistung_S"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "8" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_Leistung_T"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "A" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_Leistung"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "C" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_BackupSpannung_R"] = (hexdec( substr( $rc, ((hexdec( "E" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupSpannung_S"] = (hexdec( substr( $rc, ((hexdec( "F" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupSpannung_T"] = (hexdec( substr( $rc, ((hexdec( "10" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupStrom_R"] = (hexdec( substr( $rc, ((hexdec( "11" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupStrom_S"] = (hexdec( substr( $rc, ((hexdec( "12" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupStrom_T"] = (hexdec( substr( $rc, ((hexdec( "13" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["AC_BackupLeistung_R"] = hexdec( substr( $rc, ((hexdec( "14" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_BackupLeistung_S"] = hexdec( substr( $rc, ((hexdec( "16" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_BackupLeistung_T"] = hexdec( substr( $rc, ((hexdec( "18" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["AC_BackupLeistung"] = hexdec( substr( $rc, ((hexdec( "1A" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["BackupFrequenz"] = (hexdec( substr( $rc, ((hexdec( "1C" ) * 4)), 4 )) / 100);
  $aktuelleDaten["Inverter"]["PV_Spannung1"] = (hexdec( substr( $rc, ((hexdec( "1D" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom1"] = (hexdec( substr( $rc, ((hexdec( "1E" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung1"] = hexdec( substr( $rc, ((hexdec( "1F" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["PV_Spannung2"] = (hexdec( substr( $rc, ((hexdec( "21" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom2"] = (hexdec( substr( $rc, ((hexdec( "22" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung2"] = hexdec( substr( $rc, ((hexdec( "23" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["PV_Spannung3"] = (hexdec( substr( $rc, ((hexdec( "25" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom3"] = (hexdec( substr( $rc, ((hexdec( "26" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung3"] = hexdec( substr( $rc, ((hexdec( "27" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["PV_Spannung4"] = (hexdec( substr( $rc, ((hexdec( "29" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom4"] = (hexdec( substr( $rc, ((hexdec( "2A" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung4"] = hexdec( substr( $rc, ((hexdec( "2B" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["PV_Spannung5"] = (hexdec( substr( $rc, ((hexdec( "2D" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom5"] = (hexdec( substr( $rc, ((hexdec( "2E" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung5"] = hexdec( substr( $rc, ((hexdec( "2F" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["PV_Spannung6"] = (hexdec( substr( $rc, ((hexdec( "31" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Strom6"] = (hexdec( substr( $rc, ((hexdec( "32" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["PV_Leistung6"] = hexdec( substr( $rc, ((hexdec( "33" ) * 4)), 8 ));
  $aktuelleDaten["Inverter"]["Temperatur"] = (hexdec( substr( $rc, ((hexdec( "35" ) * 4)), 4 )) / 10);
  $aktuelleDaten["Inverter"]["Warnungen"] = base_convert( substr( $rc, ((hexdec( "36" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Inverter"]["Warnungen2"] = base_convert( substr( $rc, ((hexdec( "38" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Inverter"]["Fehler"] = base_convert( substr( $rc, ((hexdec( "3A" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Inverter"]["Fehler2"] = base_convert( substr( $rc, ((hexdec( "3C" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Inverter"]["LeistungGesamt"] = (hexdec( substr( $rc, ((hexdec( "3E" ) * 4)), 8 )) * 100);
  $aktuelleDaten["Inverter"]["Arbeitsmodus"] = (hexdec( substr( $rc, ((hexdec( "40" ) * 4)), 4 )));
  $aktuelleDaten["Inverter"]["FehlerEx"] = base_convert( substr( $rc, ((hexdec( "4B" ) * 4)), 8 ), 16, 2 );
  $aktuelleDaten["Inverter"]["FehlerEx2"] = base_convert( substr( $rc, ((hexdec( "4D" ) * 4)), 8 ), 16, 2 );

  /**** Wechselrichter Info *****/
  $Befehl["RegisterAddress"] = "1600"; // 0x0640 Inverter Info
  $Befehl["RegisterCount"] = "0014"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $funktionen->log_schreiben( $rc, "   ", 9 );
  $aktuelleDaten["Inverter"]["Master-SW-Version.Text"] = $funktionen->Hex2String( substr( $rc, ((hexdec( 0 ) * 4)), 20 ));
  $aktuelleDaten["Inverter"]["Slave-SW-Version.Text"] = $funktionen->Hex2String( substr( $rc, ((hexdec( "05" ) * 4)), 20 ));
  $aktuelleDaten["Inverter"]["SN.Text"] = $funktionen->Hex2String( substr( $rc, ((hexdec( "0A" ) * 4)), 40 ));
  $funktionen->log_schreiben( "WR Master/Slave/SN:  ".$aktuelleDaten["Inverter"]["Master-SW-Version.Text"]."/".$aktuelleDaten["Inverter"]["Slave-SW-Version.Text"]."/".$aktuelleDaten["Inverter"]["SN.Text"], "   ", 5 );

  /**** EMS Version *****/
  $Befehl["RegisterAddress"] = "1867"; // 0x074B
  $Befehl["RegisterCount"] = "0004"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];

/*************   ausgeschaltet 17.10.2023  *******************************/
//  if (substr($rc,0,4) == "0000") {
//    $aktuelleDaten["EMS"]["SW-Version.Text"] = $rc;
//  }
//  else {

  $aktuelleDaten["EMS"]["SW-Version.Text"] = $funktionen->hexdecs( substr( $rc, ((hexdec( 0 ) * 4)), 4 )).".".$funktionen->hexdecs( substr( $rc, ((hexdec( 1 ) * 4)), 4 )).".".$funktionen->hexdecs( substr( $rc, ((hexdec( 2 ) * 4)), 4 ))."/".$funktionen->hexdecs( substr( $rc, ((hexdec( 3 ) * 4)), 4 ));

//  }

  $funktionen->log_schreiben( "EMS Software Version:  ".$aktuelleDaten["EMS"]["SW-Version.Text"], "   ", 5 );

  /**** System - Konfiguration *****/
  $Befehl["RegisterAddress"] = "2048"; // 0x0800 System Config
  $Befehl["RegisterCount"] = "0012"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $aktuelleDaten["System"]["Netzeinspeisung"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "00" ) * 4)), 4 ));
  $aktuelleDaten["System"]["Netzeinspeisung_Prozent"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "00" ) * 4)), 4 ));
  $aktuelleDaten["System"]["Modus"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "05" ) * 4)), 4 ));
  $aktuelleDaten["System"]["MeterCT"] = $funktionen->hexdecs( substr( $rc, ((hexdec( "06" ) * 4)), 4 ));
  $funktionen->log_schreiben( $rc, "   ", 9 );

  /**** System - Laufzeitdaten *****/
  $Befehl["RegisterAddress"] = "2256"; // 0x08D0 System Running Data
  $Befehl["RegisterCount"] = "0006"; // hex
  $CRC = bin2hex( $funktionen->crc16( hex2bin( $Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"] )));
  $rc = $funktionen->modbus_tcp_lesen( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex" );
  if ($rc == false) {
    $funktionen->log_schreiben( "Datenfehler! Adresse: ".$Befehl["RegisterAddress"], "   ", 7 );
    $i++;
    continue;
  }
  $rc = $rc["Wert"];
  $aktuelleDaten["System"]["PV_InvEnergy"] = (hexdec( substr( $rc, ((hexdec( "00" ) * 4)), 8 )) * 10);
  $aktuelleDaten["System"]["PV_SysTotal"] = (hexdec( substr( $rc, ((hexdec( "02" ) * 4)), 8 )) * 10);
  $aktuelleDaten["System"]["SystemFault"] = $funktionen->d2b( hexdec( substr( $rc, (hexdec( "04" ) * 4), 8 )), 16, 2 );
  $funktionen->log_schreiben( $rc, "   ", 9 );

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
  ****************************************************************************/
  $aktuelleDaten["Inverter"]["PV_Leistung"] = ($aktuelleDaten["Inverter"]["PV_Leistung1"] + $aktuelleDaten["Inverter"]["PV_Leistung2"] + $aktuelleDaten["Inverter"]["PV_Leistung3"] + $aktuelleDaten["Inverter"]["PV_Leistung4"] + $aktuelleDaten["Inverter"]["PV_Leistung5"] + $aktuelleDaten["Inverter"]["PV_Leistung6"]);
  $funktionen->log_schreiben( print_r( $aktuelleDaten, 1 ), "   ", 8 );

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
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
  ****************************************************************************/
  if (file_exists( "/var/www/html/alpha_ess_lan_math.php" )) {
    include 'alpha_ess_lan_math.php'; // Falls etwas neu berechnet werden muss.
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
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben( "Schleife ".$i." Ausgang...", "   ", 8 );
    break;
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
  $i++;
} while (($Start + 54) > time( ));
fclose( $COM1 );
if (isset($aktuelleDaten["Inverter"]["Temperatur"]) and isset($aktuelleDaten["Regler"])) {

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
//  Der Aufwand wird betrieben, da der Wechselrichter mit sehr wenig Licht
//  tagsüber sich ausschaltet und der Zähler sich zurück setzt.
//  Achtung! Dieser Wert wird jeden Tag um Mitternacht auf 0 gesetzt.
//  Leistung in Watt / 60 Minuten, da 60 mal in der Stunde addiert wird.
*****************************************************************************/
if (file_exists( $StatusFile )) {

  /***************************************************************************
  //  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
  //  pro Tag zu speichern.
  //  Jede Nacht 0 Uhr Tageszähler auf 0 setzen
  ***************************************************************************/
  if (date( "H:i" ) == "00:00" or date( "H:i" ) == "00:01") {
    $rc = file_put_contents( $StatusFile, "0" );
    $funktionen->log_schreiben( "WattstundenGesamtHeute  gesetzt.", "o- ", 5 );
  }

  /***************************************************************************
  //  Daten einlesen ...   ( Watt * Stunden ) pro Tag = Wh
  ***************************************************************************/
  $whProTag = file_get_contents( $StatusFile );
  $whProTag = ($whProTag + ($aktuelleDaten["Inverter"]["PV_Leistung"]) / 60);
  $rc = file_put_contents( $StatusFile, round( $whProTag, 2 ));
  $funktionen->log_schreiben( "WattstundenGesamtHeute: ".round( $whProTag, 2 ), "   ", 5 );
}

/*********/
Ausgang:
/*********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben( "----------------------   Stop   alpha_ess_lan.php   --------------------- ", "|--", 6 );
return;
?>
