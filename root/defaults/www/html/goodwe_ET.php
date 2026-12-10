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
//  Es dient dem Auslesen des Wechselrichters Goodwe ET-Serie über eine RS485
//  Schnittstelle mit USB Adapter.
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 *****************************************************************************/
$path_parts = pathinfo($argv[0]);
$Pfad = $path_parts['dirname'];
if (!is_file($Pfad . "/1.user.config.php")) {
  // Handelt es sich um ein Multi Regler System?
  require $Pfad . "/user.config.php";
}
require_once $Pfad . "/phpinc/funktionen.inc.php";
if (!isset($funktionen)) {
  $funktionen = new funktionen();
}
// Im Fall, dass man die Device manuell eingeben muss
if (isset($USBDevice) and !empty($USBDevice)) {
  $USBRegler = $USBDevice;
}
$Tracelevel = 7; //  1 bis 10  10 = Debug
$RemoteDaten = true;
$Start = time(); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("---- [Regler 64] -----   Start  goodwe_ET.php  ---- [" . $Dateidatum . "] ----", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");
if (!is_file($Pfad . "/1.user.config.php")) {
  if ((int) substr(trim($FreierSpeicher), 0, -1) < 6) {
    // Minimum von 6 GB freier speicher muss zur Verfügung stehen.
    $funktionen->log_schreiben(substr(trim($FreierSpeicher), 0, -1) . " GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2);
    $funktionen->log_schreiben("Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2);
  }
}

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

if (empty($WR_Adresse)) {
  $WR_ID = "01";
} elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
} elseif (strlen($WR_Adresse) == 2) {
  $WR_ID = str_pad(dechex(substr($WR_Adresse, -2)), 2, "0", STR_PAD_LEFT);
} else {
  $WR_ID = dechex($WR_Adresse);
}
$funktionen->log_schreiben("WR_ID: " . $WR_ID, "+  ", 8);
$USB1 = $funktionen->openUSB($USBRegler);
if (!is_resource($USB1)) {
  $funktionen->log_schreiben("USB Port kann nicht geöffnet werden. [1]", "XX ", 7);
  $funktionen->log_schreiben("Exit.... ", "XX ", 7);
  goto Ausgang;
}
$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);
  $aktuelleDaten["Modell"] = "";
  /****************************************************************************
  //  Ab hier wird der Regler ausgelesen.
  //
  //  This is a map document of standard MODBUS RTU protocol for only
  //  GoodWe energy storage inverters compatible with LV battery –
  //  ES, EM, SBP series. Inverter Address: Can be assigned from 1-247.
  //  247 is factory default assignment.
  //  Communication baud rate: The default baud rate is 9600 bps,
  //  which is adjustable up
  //
   ****************************************************************************/
  $Befehl["DeviceID"] = strtoupper($WR_ID);
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = dechex(35000);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Modbus_Version"] = hexdec($rc["data"]);
  $funktionen->log_schreiben("DeviceID: (HEX) " . strtoupper($WR_ID), "   ", 8);
  $Befehl["RegisterAddress"] = dechex(35001);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Nennleistung"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35002);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["AC_Output_Type"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35003);
  $Befehl["RegisterCount"] = "0008";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->hex2string($rc["data"]);
  $funktionen->log_schreiben("S/N: " . $aktuelleDaten["Service"]["Seriennummer.Text"], "   ", 5);
  $Befehl["RegisterAddress"] = dechex(35011);
  $Befehl["RegisterCount"] = "0005";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Device_Type.Text"] = $funktionen->hex2string($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Keine gültigen Daten empfangen.", "!! ", 4);
    goto Ausgang;
  }
  if (empty($aktuelleDaten["Service"]["Device_Type.Text"])) {
    $funktionen->log_schreiben("Baugleiches Gerät.", "   ", 4);
    $aktuelleDaten["Service"]["Device_Type.Text"] = "Typ unbekannt";
  } elseif (strpos($aktuelleDaten["Service"]["Device_Type.Text"], "ES") != false) {
    $aktuelleDaten["Modell"] = "ES";
  }
  $Befehl["RegisterAddress"] = dechex(35103);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV1_Spannung"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35104);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV1_Strom"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35105);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV1_Leistung"] = (hexdec($rc["data"]));
  $Befehl["RegisterAddress"] = dechex(35107);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV2_Spannung"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35108);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV2_Strom"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35109);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV2_Leistung"] = (hexdec($rc["data"]));
  $Befehl["RegisterAddress"] = dechex(35111);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV3_Spannung"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35112);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV3_Strom"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35113);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV3_Leistung"] = (hexdec($rc["data"]));
  $Befehl["RegisterAddress"] = dechex(35115);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV4_Spannung"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35116);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV4_Strom"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35117);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV4_Leistung"] = (hexdec($rc["data"]));
  $Befehl["RegisterAddress"] = dechex(35119);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["PV_Mode"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35121);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Spannung"] = (hexdec($rc["data"]) / 10);
  $aktuelleDaten["AC"]["Spannung_R"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35122);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Strom_R"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35123);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Frequenz"] = (hexdec($rc["data"]) / 100);
  $Befehl["RegisterAddress"] = dechex(35125);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Leistung_R"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35126);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Spannung_S"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35127);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Strom_S"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35130);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Leistung_S"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35131);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Spannung_T"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35132);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Strom_T"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35135);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Leistung_T"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35138);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["PV_Leistung"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35140);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35170);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Backup_Verbrauch"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35172);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["AC_Verbrauch"] = $funktionen->hexdecs($rc["data"]);

  $aktuelleDaten["AC"]["Verbrauch"] = $aktuelleDaten["AC"]["AC_Verbrauch"] + $aktuelleDaten["AC"]["Backup_Verbrauch"];

  $Befehl["RegisterAddress"] = dechex(35174);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["WR_Temperatur"] = ($funktionen->hexdecs($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35180);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["Spannung"] = (hexdec($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35181);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["Strom"] = ($funktionen->hexdecs($rc["data"]) / 10);
  $Befehl["RegisterAddress"] = dechex(35183);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35184);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Batterie_Mode"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35187);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["WR_Mode"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35189);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["FehlerCode"] = hexdec($rc["data"]);
  $aktuelleDaten["Service"]["FehlerBit.Text"] = $funktionen->d2b($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(35191);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_PVLeistungGesamt"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(35193);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_Heute"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(35195);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_EinspeisungGesamt"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(35199);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_NetzeinspeisungHeute"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(35200);
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_NetzbezugGesamt"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(35202);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Wh_NetzbezugHeute"] = (hexdec($rc["data"]) * 100);
  $Befehl["RegisterAddress"] = dechex(36000);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["MeterType"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(36008);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Einspeisung_Bezug"] = $funktionen->hexdecs($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(37002);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["BMS_Status"] = hexdec($rc["data"]);
  $Befehl["RegisterAddress"] = dechex(37007);
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["SOC"] = hexdec($rc["data"]);

  /****************************************************************************
  //  GOODWE MODELL ES     GOODWE MODELL ES      GOODWE MODELL ES
  //  GOODWE MODELL ES     GOODWE MODELL ES      GOODWE MODELL ES
  //  Stromzähler Werte, falls vorhanden
  //
   ****************************************************************************/
  if ($aktuelleDaten["Modell"] == "ES") {

    $Befehl["RegisterAddress"] = dechex(36000);
    $Befehl["RegisterCount"] = "0024";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);

    $aktuelleDaten["Meter"]["Com-Mode"] = hexdec(substr($rc["data"], 0, 4));
    $aktuelleDaten["Meter"]["Connect-Status"] = hexdec(substr($rc["data"], 12, 4));
    $aktuelleDaten["Meter"]["Com-Status"] = substr($rc["data"], 16, 4);
    $aktuelleDaten["Meter"]["Leistung_R"] = $funktionen->hexdecs(substr($rc["data"], 20, 4));
    $aktuelleDaten["Meter"]["Leistung_S"] = $funktionen->hexdecs(substr($rc["data"], 24, 4));
    $aktuelleDaten["Meter"]["Leistung_T"] = $funktionen->hexdecs(substr($rc["data"], 28, 4));
    $aktuelleDaten["Meter"]["Leistung"] = $funktionen->hexdecs(substr($rc["data"], 32, 4));
    //  36
    $aktuelleDaten["Meter"]["Leistung_Faktor_R"] = $funktionen->hexdecs(substr($rc["data"], 40, 4)) / 1000;
    $aktuelleDaten["Meter"]["Leistung_Faktor_S"] = $funktionen->hexdecs(substr($rc["data"], 44, 4)) / 1000;
    $aktuelleDaten["Meter"]["Leistung_Faktor_T"] = $funktionen->hexdecs(substr($rc["data"], 48, 4)) / 1000;
    $aktuelleDaten["Meter"]["Leistung_Faktor"] = $funktionen->hexdecs(substr($rc["data"], 52, 4)) / 1000;
    $aktuelleDaten["Meter"]["Frequenz"] = hexdec(substr($rc["data"], 56, 4)) / 100;
    $aktuelleDaten["Meter"]["Einspeisung"] = $funktionen->hexdecs(substr($rc["data"], 60, 8));
    $aktuelleDaten["Meter"]["Bezug"] = $funktionen->hexdecs(substr($rc["data"], 68, 8));

    $Befehl["RegisterAddress"] = dechex(36052);
    $Befehl["RegisterCount"] = "0028";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Meter"]["Spannung_R"] = hexdec(substr($rc["data"], 0, 4)) / 10;
    $aktuelleDaten["Meter"]["Spannung_S"] = hexdec(substr($rc["data"], 4, 4)) / 10;
    $aktuelleDaten["Meter"]["Spannung_T"] = hexdec(substr($rc["data"], 8, 4)) / 10;
    $aktuelleDaten["Meter"]["Strom_R"] = hexdec(substr($rc["data"], 12, 4)) / 10;
    $aktuelleDaten["Meter"]["Strom_S"] = hexdec(substr($rc["data"], 16, 4)) / 10;
    $aktuelleDaten["Meter"]["Strom_T"] = hexdec(substr($rc["data"], 20, 4)) / 10;

  }

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/

  /**************************************************************************
  //  Falls ein ErrorCode vorliegt, wird er hier in einen lesbaren
  //  Text umgewandelt, sodass er als Fehlermeldung gesendet werden kann.
  //  Die Funktion ist noch nicht überall implementiert.
   **************************************************************************/
  $FehlermeldungText = "";
  //  $aktuelleDaten["Diag_Binary"] = base_convert(dechex($aktuelleDaten["Diag_Status"]),16,2);
  $funktionen->log_schreiben("Produkt:  " . $aktuelleDaten["Service"]["Device_Type.Text"], "   ", 5);
  $funktionen->log_schreiben("Energie Heute:  " . $aktuelleDaten["Summen"]["Wh_Heute"]." Wh", "   ", 5);
  $funktionen->log_schreiben("Batterie SOC:  " . $aktuelleDaten["Batterie"]["SOC"]." %", "   ", 5);

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler; // muss so bleiben
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = $aktuelleDaten["Service"]["Device_Type.Text"];
  $aktuelleDaten["Info"]["Firmware.Text"] = "0.0";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/goodwe_ET_math.php")) {
    include 'goodwe_ET_math.php'; // Falls etwas neu berechnet werden muss.
  }

  if (date("Y.W") <= "2024.28") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
   **************************************************************************/
  if ($MQTT and strtoupper($MQTTAuswahl) != "OPENWB") {
    $funktionen->log_schreiben("MQTT Daten zum [ $MQTTBroker ] senden.", "   ", 1);
    require $Pfad . "/mqtt_senden.php";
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
      $rc = $funktionen->influx_remote_test();
      if ($rc) {
        $rc = $funktionen->influx_remote($aktuelleDaten);
        if ($rc) {
          $RemoteDaten = false;
        }
      } else {
        $RemoteDaten = false;
      }
    }
    if ($InfluxDB_local) {
      $rc = $funktionen->influx_local($aktuelleDaten);
    }
  } else {
    $rc = $funktionen->influx_local($aktuelleDaten);
  }
  if (is_file($Pfad . "/1.user.config.php")) {
    // Ausgang Multi-Regler-Version
    $Zeitspanne = (9 - (time() - $Start));
    $funktionen->log_schreiben("Multi-Regler-Ausgang. " . $Zeitspanne, "   ", 2);
    if ($Zeitspanne > 0) {
      sleep($Zeitspanne);
    }
    break;
  } else {
    $funktionen->log_schreiben("Schleife: " . ($i) . " Zeitspanne: " . (floor((56 - (time() - $Start)) / ($Wiederholungen - $i + 1))), "   ", 9);
    sleep(floor((56 - (time() - $Start)) / ($Wiederholungen - $i + 1)));
  }
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 8);
    break;
  }
  $i++;
} while (($Start + 54) > time());
if (isset($aktuelleDaten["Service"]["Modbus_Version"]) and !empty($aktuelleDaten["Service"]["Seriennummer.Text"])) {

  /*********************************************************************
  //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
  //  übertragen.
   *********************************************************************/
  if (isset($Homematic) and $Homematic == true) {
    $funktionen->log_schreiben("Daten werden zur HomeMatic übertragen...", "   ", 8);
    require $Pfad . "/homematic.php";
  }

  /*********************************************************************
  //  Sollen Nachrichten an einen Messenger gesendet werden?
  //  Bei einer Multi-Regler-Version sollte diese Funktion nur bei einem
  //  Gerät aktiviert sein.
   *********************************************************************/
  if (isset($Messenger) and $Messenger == true) {
    $funktionen->log_schreiben("Nachrichten versenden...", "   ", 8);
    require $Pfad . "/meldungen_senden.php";
  }
  $funktionen->log_schreiben("OK. Datenübertragung erfolgreich.", "   ", 7);
} else {
  $funktionen->log_schreiben("Keine gültigen Daten empfangen.", "!! ", 6);
}
/***********/
Ausgang:
/***********/

if (is_resource($USB1)) {
  fclose($USB1);
}

$funktionen->log_schreiben("----------------------   Stop   goodwe_ET.php  ---------------------- ", "|--", 6);
return;
?>