#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016 - 2021] [Ulrich Kunz]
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
//  Es dient dem Auslesen der Venus GX, CCGX, Cerbo GX Geräten von Victron
//  über die Modbus TCP Schnittstelle
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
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
$Unit = false;
$Device = "WR"; // WR = Wechselrichter
$Version = "";
$Timebase = 60000;
$Start = time(); // Timestamp festhalten
$Unit_IDs = str_replace(" ", "", $WR_Adresse);
$UnitID = explode(",", $Unit_IDs);

$funktionen->log_schreiben("-------------   Start  venus_gx.php    ---- [ 07.08.24 ] -------- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

$funktionen->log_schreiben("folgende Geräte-ID's sollen ausgelesen werden: " . $WR_Adresse, "   ", 6);
$UID = explode(",", $WR_Adresse);

$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 10); // 10 = Timeout in Sekunden
if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
  $funktionen->log_schreiben("Exit.... ", "XX ", 9);
  goto Ausgang;
}
$k = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 7);

  /****************************************************************************
  //  Ab hier wird der Venus GX ausgelesen.
  //
  //    $aktuelleDaten["Firmware"]
  //    $aktuelleDaten["Seriennummer"]
  //    $aktuelleDaten["Produkt"]
  //    $aktuelleDaten["Leistungsklasse"]
  //    $aktuelleDaten["Phasen"]
  //    $aktuelleDaten["Temperatur"]
  //    $aktuelleDaten["PV1_Spannung"]
  //    $aktuelleDaten["PV2_Spannung"]
  //    $aktuelleDaten["PV1_Strom"]
  //    $aktuelleDaten["PV2_Strom"]
  //    $aktuelleDaten["DC_Leistung"]
  //    $aktuelleDaten["AC_Spannung_R"]
  //    $aktuelleDaten["AC_Spannung_S"]
  //    $aktuelleDaten["AC_Spannung_T"]
  //    $aktuelleDaten["Frequenz"]
  //    $aktuelleDaten["PV_Power_Heute"]
  //    $aktuelleDaten["PV_Energie_Monat"]
  //    $aktuelleDaten["System_Status"]
  //    $aktuelleDaten["Status"]
  //    $aktuelleDaten["WattstundenGesamtHeute"]
  //    $aktuelleDaten["WattstundenGesamt"]
  //    $aktuelleDaten["Bezug"]
  //    $aktuelleDaten["Einspeisung"]
  //    $aktuelleDaten["Batterie_Spannung"]
  //    $aktuelleDaten["PV1_Leistung"]
  //    $aktuelleDaten["PV2_Leistung"]
  //
  //  function modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp )
  //
  //    com.victronenergy.system = 5000
  //    com.victronenergy.vebus  = 5001
  //    com.victronenergy.solarcharger = 5002
  //    com.victronenergy.grid = 5003
  //    com.victronenergy.battery = 5004
  //    com.victronenergy.pvinverter = 5005
   ****************************************************************************/
  // com.victronenergy.system
  // UnitID = 100
  $GeraeteAdresse = "64";
  $FunktionsCode = "03";
  $RegisterAdresse = 800; // Dezimal
  $RegisterAnzahl = "0006"; // Hex
  $DatenTyp = "Zeichenkette";
  $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
  if (is_array($Ergebnis)) {
    if ($Ergebnis["Befehl"] == "83") {
      $funktionen->log_schreiben("Dieses Register gibt es nicht. [No. 800]", "   ", 5);
      $aktuelleDaten["Unit_100"]["Firmware.Text"] = "0";
    } else {
      $funktionen->log_schreiben("Seriennummer: " . strtoupper($Ergebnis["Wert"]), "   ", 5);
      $aktuelleDaten["Unit_100"]["Firmware.Text"] = strtoupper($Ergebnis["Wert"]);
    }
  } else {
    $funktionen->log_schreiben("Lesefehler => Ausgang.", "   ", 5);
    goto Ausgang;
  }

  for ($i = 0; $i < count($UnitID); $i++) {

    $funktionen->log_schreiben("Unit ID original: " . $UnitID[$i], "   ", 9);

    switch ($UnitID[$i]) {

      case 0:
        $UnitID[$i] = 100;
        break;
      case 256:
        $UnitID[$i] = 247;
        break;
      case 257:
        $UnitID[$i] = 246;
        break;
      case 258:
        $UnitID[$i] = 245;
        break;
      case 260:
        $UnitID[$i] = 243;
        break;
      case 261:
        $UnitID[$i] = 242;
        break;
      case 273:
        $UnitID[$i] = 230;
        break;
      case 274:
        $UnitID[$i] = 229;
        break;
      case 275:
        $UnitID[$i] = 228;
        break;
      case 277:
        $UnitID[$i] = 223;
        break;
      case 278:
        $UnitID[$i] = 224;
        break;
      case 279:
        $UnitID[$i] = 226;
        break;
      case 288:
        $UnitID[$i] = 239;
        break;
      case 289:
        $UnitID[$i] = 238;
        break;
      case 290:
        $UnitID[$i] = 237;
        break;
      case 291:
        $UnitID[$i] = 236;
        break;
      case 292:
        $UnitID[$i] = 235;
        break;
      case 293:
        $UnitID[$i] = 233;
        break;
      case 294:
        $UnitID[$i] = 232;
        break;
      case 295:
        $UnitID[$i] = 231;
        break;
      case 296:
        $UnitID[$i] = 234;
        break;
      default:
        break;
    }

    $funktionen->log_schreiben("Unit ID: " . $UnitID[$i], "   ", 9);

    // UnitID = 100
    // com.victronenergy.system
    if ($UnitID[$i] == "100") {
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 808; // Dezimal
      $RegisterAnzahl = "0010"; // Hex
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      $venus["PV-AC coupled on output L1"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
      $venus["PV-AC coupled on output L2"] = hexdec(substr($Ergebnis["Wert"], 4, 4));
      $venus["PV-AC coupled on output L3"] = hexdec(substr($Ergebnis["Wert"], 8, 4));
      $venus["PV-AC coupled on input L1"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
      $venus["PV-AC coupled on input L2"] = hexdec(substr($Ergebnis["Wert"], 16, 4));
      $venus["PV-AC coupled on input L3"] = hexdec(substr($Ergebnis["Wert"], 20, 4));
      $venus["PV-AC coupled on generator L1"] = hexdec(substr($Ergebnis["Wert"], 24, 4));
      $venus["PV-AC coupled on generator L2"] = hexdec(substr($Ergebnis["Wert"], 28, 4));
      $venus["PV-AC coupled on generator L3"] = hexdec(substr($Ergebnis["Wert"], 32, 4));
      $venus["AC_Consumption_L1"] = hexdec(substr($Ergebnis["Wert"], 36, 4));
      $venus["AC_Consumption_L2"] = hexdec(substr($Ergebnis["Wert"], 40, 4));
      $venus["AC_Consumption_L3"] = hexdec(substr($Ergebnis["Wert"], 44, 4));
      $venus["Grid_L1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 4));
      $venus["Grid_L2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 52, 4));
      $venus["Grid_L3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 4));
      $venus["Active_input_source"] = substr($Ergebnis["Wert"], 60, 4);
      $GeraeteAdresse = "64"; // UnitID = 100
      $RegisterAdresse = 840; // Dezimal
      $RegisterAnzahl = "0007"; // Hex
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      $venus["Battery-Voltage"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10;
      $venus["Battery-Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 4, 4)) / 10;
      $venus["Battery-Power"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4));
      $venus["Battery-State_of_charge"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
      $venus["Battery-State"] = hexdec(substr($Ergebnis["Wert"], 16, 4));
      $venus["Battery-Consumed-Amphours"] = hexdec(substr($Ergebnis["Wert"], 20, 4)) * 10;
      $venus["Battery-Time_to_go"] = hexdec(substr($Ergebnis["Wert"], 24, 4));
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_R"] = $venus["Grid_L1"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_S"] = $venus["Grid_L2"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_T"] = $venus["Grid_L3"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Spannung"] = $venus["Battery-Voltage"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Strom"] = $venus["Battery-Current"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Leistung"] = $venus["Battery-Power"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_SOC"] = $venus["Battery-State_of_charge"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Status"] = $venus["Battery-State"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Kritische_Lasten_R"] = $venus["PV-AC coupled on output L1"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Kritische_Lasten_S"] = $venus["PV-AC coupled on output L2"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Kritische_Lasten_T"] = $venus["PV-AC coupled on output L3"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Verbrauch_R"] = $venus["AC_Consumption_L1"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Verbrauch_S"] = $venus["AC_Consumption_L2"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Verbrauch_T"] = $venus["AC_Consumption_L3"];
      $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
      $Unit = true;
    }

    /*************************************************************************/
    // Multiplus
    // com.victronenergy.vebus

    switch ($UnitID[$i]) {
      case 227:
      case 228:
      case 229:
      case 237:
        $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
        $RegisterAdresse = 3; // Dezimal 3
        $RegisterAnzahl = "0042"; // Hex 42
        $DatenTyp = "Hex";
        $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
        if ($Ergebnis["Befehl"] == "83") {
          $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
        } else {
          $venus["Input_Voltage_Phase1"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 10;
          $venus["Input_Voltage_Phase2"] = hexdec(substr($Ergebnis["Wert"], 4, 4)) / 10;
          $venus["Input_Voltage_Phase3"] = hexdec(substr($Ergebnis["Wert"], 8, 4)) / 10;
          $venus["Input_Current_Phase1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 12, 4)) / 10;
          $venus["Input_Current_Phase2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 16, 4)) / 10;
          $venus["Input_Current_Phase3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 20, 4)) / 10;
          $venus["Input_Frequency1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 4)) / 100;
          $venus["Input_Frequency2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 28, 4)) / 100;
          $venus["Input_Frequency3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 32, 4)) / 100;
          $venus["Input_Power1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 36, 4)) * 10;
          $venus["Input_Power2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 4)) * 10;
          $venus["Input_Power3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 44, 4)) * 10;
          $venus["Output_Voltage_Phase1"] = hexdec(substr($Ergebnis["Wert"], 48, 4)) / 10;
          $venus["Output_Voltage_Phase2"] = hexdec(substr($Ergebnis["Wert"], 52, 4)) / 10;
          $venus["Output_Voltage_Phase3"] = hexdec(substr($Ergebnis["Wert"], 56, 4)) / 10;
          $venus["Output_Current_Phase1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 60, 4)) / 10;
          $venus["Output_Current_Phase2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 64, 4)) / 10;
          $venus["Output_Current_Phase3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 68, 4)) / 10;
          $venus["Output_Frequency"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 72, 4)) / 100;
          $venus["Active_input_current_limit"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 76, 4)) / 10;
          $venus["Output_Power1"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 80, 4)) * 10;
          $venus["Output_Power2"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 84, 4)) * 10;
          $venus["Output_Power3"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 88, 4)) * 10;
          $venus["Battery_Voltage"] = hexdec(substr($Ergebnis["Wert"], 92, 4)) / 100;
          $venus["Battery_Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 96, 4)) / 10;
          $venus["Phase_Count"] = hexdec(substr($Ergebnis["Wert"], 100, 4));
          $venus["Active_Input"] = hexdec(substr($Ergebnis["Wert"], 104, 4));
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Anz_Phasen"] = $venus["Phase_Count"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Spannung_R"] = $venus["Output_Voltage_Phase1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Spannung_S"] = $venus["Output_Voltage_Phase2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Spannung_T"] = $venus["Output_Voltage_Phase3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Strom_R"] = $venus["Output_Current_Phase1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Strom_S"] = $venus["Output_Current_Phase2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Strom_T"] = $venus["Output_Current_Phase3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_R"] = $venus["Output_Power1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_S"] = $venus["Output_Power2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_Leistung_T"] = $venus["Output_Power3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Spannung_R"] = $venus["Input_Voltage_Phase1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Spannung_S"] = $venus["Input_Voltage_Phase2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Spannung_T"] = $venus["Input_Voltage_Phase3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Strom_R"] = $venus["Input_Current_Phase1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Strom_S"] = $venus["Input_Current_Phase2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Strom_T"] = $venus["Input_Current_Phase3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Leistung_R"] = $venus["Input_Power1"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Leistung_S"] = $venus["Input_Power2"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["AC_IN_Leistung_T"] = $venus["Input_Power3"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Spannung"] = $venus["Battery_Voltage"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Strom"] = $venus["Battery_Current"];
          $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
          $Unit = true;
        }
        break;

      default:
        break;
    }

    /*************************************************************************/
    //  Solar Ladegeräte
    //  com.victronenergy.solarcharger

    switch ($UnitID[$i]) {
      case 1:
      case 2:
      case 3:
      case 215:
      case 216:
      case 223:
      case 224:
      case 226:
      case 228:
      case 229:
      case 235:
      case 236:
      case 237:
      case 238:
      case 239:

        $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
        $RegisterAdresse = 771; // Dezimal 771
        $RegisterAnzahl = "0015"; // Dezimal 21
        $DatenTyp = "Hex";
        $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
        if ($Ergebnis["Befehl"] == "83") {
          $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
        } else {
          $venus["Battery_Voltage_"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 100;
          $venus["Battery_Current_"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 4, 4)) / 10;
          $venus["Battery_Temperature_"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4)) / 10;
          $venus["Charger_ON_OFF"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
          $venus["Charger_State"] = hexdec(substr($Ergebnis["Wert"], 16, 4));
          $venus["PV_Voltage"] = hexdec(substr($Ergebnis["Wert"], 20, 4)) / 100;
          $venus["PV_Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 4)) / 10;
          $venus["Equalization_pending"] = hexdec(substr($Ergebnis["Wert"], 28, 4)); // Adresse 778
          $venus["Equalization_time_pending"] = hexdec(substr($Ergebnis["Wert"], 32, 4)) / 10; // Adresse 779
          //36
          //40
          //44
          //48
          $venus["Yield_today"] = hexdec(substr($Ergebnis["Wert"], 52, 4)) / 10; // Adresse 784
          $venus["Max_charge_power_today"] = hexdec(substr($Ergebnis["Wert"], 56, 4)); // Adresse 785
          $venus["Yield_yesterday"] = hexdec(substr($Ergebnis["Wert"], 60, 4)) / 10;
          //64
          $venus["Error_Code"] = hexdec(substr($Ergebnis["Wert"], 68, 4));
          $venus["PV_Power"] = hexdec(substr($Ergebnis["Wert"], 72, 4)) / 10;
          $venus["User_Yield"] = hexdec(substr($Ergebnis["Wert"], 76, 4)) / 10; // Adresse 790
          $venus["MPP_operation_mode"] = hexdec(substr($Ergebnis["Wert"], 80, 4)); // Adresse 791
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Spannung"] = $venus["PV_Voltage"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Strom"] = $venus["PV_Current"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Energie_Heute"] = $venus["Yield_today"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Leistung"] = $venus["PV_Power"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Ladegeraet_Status"] = $venus["Charger_State"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Spannung"] = $venus["Battery_Voltage_"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Strom"] = $venus["Battery_Current_"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Temperatur"] = $venus["Battery_Temperature_"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Energie_Gesamt"] = $venus["User_Yield"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["maxWattHeute"] = $venus["Max_charge_power_today"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["PV_Energie_Gestern"] = $venus["Yield_yesterday"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["MPP_Operation_Mode"] = $venus["MPP_operation_mode"];
          $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
          $Unit = true;
        }
        $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
        break;

      default:
        break;

    }

    /*************************************************************************/
    // com.victronenergy.grid   Grid - Zähler

    if ($UnitID[$i] == "30" or $UnitID[$i] == "31" or $UnitID[$i] == "32" or $UnitID[$i] == "33" or $UnitID[$i] == "34" or $UnitID[$i] == "35" or $UnitID[$i] == "40") {
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 2600; // Dezimal 2600
      $RegisterAnzahl = "0026"; // Dezimal 38
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 10);
      if ($Ergebnis["Befehl"] == "83") {
        $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
      } else {
        $venus["Grid-L1-Power"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 0, 4));
        $venus["Grid-L2-Power"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 4, 4));
        $venus["Grid-L3-Power"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4));
        $venus["Grid-L1-Energy_from_net"] = hexdec(substr($Ergebnis["Wert"], 12, 4)) * 10;
        $venus["Grid-L2-Energy_from_net"] = hexdec(substr($Ergebnis["Wert"], 16, 4)) * 10;
        $venus["Grid-L3-Energy_from_net"] = hexdec(substr($Ergebnis["Wert"], 20, 4)) * 10;
        $venus["Grid-L1-Energy_to_net"] = hexdec(substr($Ergebnis["Wert"], 24, 4)) * 10;
        $venus["Grid-L2-Energy_to_net"] = hexdec(substr($Ergebnis["Wert"], 28, 4)) * 10;
        $venus["Grid-L3-Energy_to_net"] = hexdec(substr($Ergebnis["Wert"], 32, 4)) * 10;
        $venus["Seriennummer"] = $funktionen->Hex2String(trim(substr($Ergebnis["Wert"], 36, 28)));
        $venus["Grid-L1-Voltage"] = hexdec(substr($Ergebnis["Wert"], 64, 4)) / 10;
        $venus["Grid-L1-Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 68, 4)) / 10;
        $venus["Grid-L2-Voltage"] = hexdec(substr($Ergebnis["Wert"], 72, 4)) / 10;
        $venus["Grid-L2-Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 76, 4)) / 10;
        $venus["Grid-L3-Voltage"] = hexdec(substr($Ergebnis["Wert"], 80, 4)) / 10;
        $venus["Grid-L3-Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 84, 4)) / 10;
        $venus["Grid-L1-Energy_from_net-total"] = hexdec(substr($Ergebnis["Wert"], 88, 8)) * 10;
        $venus["Grid-L2-Energy_from_net-total"] = hexdec(substr($Ergebnis["Wert"], 96, 8)) * 10;
        $venus["Grid-L3-Energy_from_net-total"] = hexdec(substr($Ergebnis["Wert"], 104, 8)) * 10;
        $venus["Grid-L1-Energy_to_net-total"] = hexdec(substr($Ergebnis["Wert"], 112, 8)) * 10;
        $venus["Grid-L2-Energy_to_net-total"] = hexdec(substr($Ergebnis["Wert"], 120, 8)) * 10;
        $venus["Grid-L3-Energy_to_net-total"] = hexdec(substr($Ergebnis["Wert"], 128, 8)) * 10;
        $venus["Total_Energy_from_net"] = hexdec(substr($Ergebnis["Wert"], 136, 8)) * 10;
        $venus["Total_Energy_to_net"] = hexdec(substr($Ergebnis["Wert"], 144, 8)) * 10;
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Leistung_R"] = $venus["Grid-L1-Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Leistung_S"] = $venus["Grid-L2-Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Leistung_T"] = $venus["Grid-L3-Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Bezug_R"] = $venus["Grid-L1-Energy_from_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Bezug_S"] = $venus["Grid-L2-Energy_from_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Bezug_T"] = $venus["Grid-L3-Energy_from_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Einspeisung_R"] = $venus["Grid-L1-Energy_to_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Einspeisung_S"] = $venus["Grid-L2-Energy_to_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Einspeisung_T"] = $venus["Grid-L3-Energy_to_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Spannung_R"] = $venus["Grid-L1-Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Spannung_S"] = $venus["Grid-L2-Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Spannung_T"] = $venus["Grid-L3-Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Strom_R"] = $venus["Grid-L1-Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Strom_S"] = $venus["Grid-L2-Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Strom_T"] = $venus["Grid-L3-Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Leistung"] = ($venus["Grid-L1-Power"] + $venus["Grid-L2-Power"] + $venus["Grid-L3-Power"]);
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Bezug"] = ($venus["Grid-L1-Energy_from_net"] + $venus["Grid-L2-Energy_from_net"] + $venus["Grid-L3-Energy_from_net"]);
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Einspeisung"] = ($venus["Grid-L1-Energy_to_net"] + $venus["Grid-L2-Energy_to_net"] + $venus["Grid-L3-Energy_to_net"]);
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Bezug_Gesamtleistung"] = $venus["Total_Energy_from_net"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Netz_Einspeisung_Gesamtleistung"] = $venus["Total_Energy_to_net"];
        $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
        $Unit = true;
      }
    }

    /*************************************************************************/
    // Batterie
    // com.victronenergy.battery

    switch ($UnitID[$i]) {
      case 1:
      case 2:
      case 3:
      case 223:
      case 225:
      case 229:
      case 238:

        $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
        $RegisterAdresse = 259; // Dezimal 259
        $RegisterAnzahl = "001E"; // Dezimal 30
        $DatenTyp = "Hex";
        $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
        if ($Ergebnis["Befehl"] == "83") {
          $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
        } else {
          $venus["Battery_Voltage*"] = hexdec(substr($Ergebnis["Wert"], 0, 4)) / 100;
          $venus["Starterbattery_Voltage"] = hexdec(substr($Ergebnis["Wert"], 4, 4)) / 100;
          $venus["Battery_Current*"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4)) / 10;
          $venus["Battery_Temperature*"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 12, 4)) / 10;
          //16
          //20
          //24
          $venus["State_of_charge*"] = hexdec(substr($Ergebnis["Wert"], 28, 4)) / 10; // 266
          //32
          //36
          //40
          //44
          //48
          //52
          //56
          //60
          //64
          //68
          //72
          //76
          //80
          //84
          //88
          //92
          //96
          $venus["Batterie_Charge_Cycle"] = hexdec(substr($Ergebnis["Wert"], 100, 4)); // Adresse 284
          $venus["Batterie_Full_discharges"] = hexdec(substr($Ergebnis["Wert"], 104, 4)); // Adresse 285

          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Spannung"] = $venus["Battery_Voltage*"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Strom"] = $venus["Battery_Current*"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Temperatur"] = $venus["Battery_Temperature*"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_SOC"] = $venus["State_of_charge*"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Ladezyklen"] = $venus["Batterie_Charge_Cycle"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_Entladungen"] = $venus["Batterie_Full_discharges"];

          $RegisterAdresse = 300; // Dezimal 300
          $RegisterAnzahl = "0012"; // Hex 42
          $DatenTyp = "Hex";
          $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
          // 0
          // 4
          // 8
          // 12
          $venus["State_of_health"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 16, 4)) / 10;
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Bat_SOH"] = $venus["State_of_health"];
          $RegisterAdresse = 1282; // Dezimal 1282
          $RegisterAnzahl = "0012"; // Hex 42
          $DatenTyp = "Hex";
          $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
          $venus["State"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
          $venus["Error"] = hexdec(substr($Ergebnis["Wert"], 4, 4));
          $venus["System_switch"] = hexdec(substr($Ergebnis["Wert"], 8, 4));
          $venus["Balancing"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
          $venus["Number_of_batteries"] = hexdec(substr($Ergebnis["Wert"], 16, 4));
          $venus["Batteries_parallel"] = hexdec(substr($Ergebnis["Wert"], 20, 4));
          $venus["Batteries_series"] = hexdec(substr($Ergebnis["Wert"], 24, 4));
          $venus["Number_of_cells_per_battery"] = hexdec(substr($Ergebnis["Wert"], 28, 4));
          $venus["Minimum_cell_voltage"] = hexdec(substr($Ergebnis["Wert"], 32, 4)) / 100;
          $venus["Maximum_cell_voltage"] = hexdec(substr($Ergebnis["Wert"], 36, 4)) / 100;
          $venus["Shutdowns_with_error"] = hexdec(substr($Ergebnis["Wert"], 40, 4));
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Anz_Zellen_pro_Batterie"] = $venus["Number_of_cells_per_battery"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Balancing"] = $venus["Balancing"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Max_Zellen_Spannung"] = $venus["Maximum_cell_voltage"];
          $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Min_Zellen_Spannung"] = $venus["Minimum_cell_voltage"];
          $funktionen->log_schreiben(var_export($Ergebnis, 1), "   ", 10);
          $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
          $Unit = true;
        }
        $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
        break;

      default:
        break;

    }
    /*************************************************************************/
    //  Temperaturfühler
    //  com.victronenergy.temperatur
    if ($UnitID[$i] == "24" or $UnitID[$i] == "25" or $UnitID[$i] == "26" or $UnitID[$i] == "27" or $UnitID[$i] == "28" or $UnitID[$i] == "29") {
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 3300; // Dezimal 3300
      $RegisterAnzahl = "0009"; // Hex 9
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      if ($Ergebnis["Befehl"] == "83") {
        $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
      } else {
        $venus["ProductID"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
        $venus["Temperature_Scale_Factor"] = hexdec(substr($Ergebnis["Wert"], 4, 4));
        $venus["Temperature_Offset"] = hexdec(substr($Ergebnis["Wert"], 8, 4));
        $venus["Temperature_Type"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
        $venus["Temperature"] = hexdec(substr($Ergebnis["Wert"], 16, 4)) / 100;
        $venus["Temperature_Status"] = hexdec(substr($Ergebnis["Wert"], 20, 4));
        $venus["Humidity"] = hexdec(substr($Ergebnis["Wert"], 24, 4));
        $venus["Sensor_battery_voltage"] = hexdec(substr($Ergebnis["Wert"], 28, 4));
        $venus["Atmospheric_pressure"] = hexdec(substr($Ergebnis["Wert"], 32, 4));

        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Temperatur_Typ"] = $venus["Temperature_Type"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Temperatur"] = $venus["Temperature"];

        $funktionen->log_schreiben(var_export($Ergebnis, 1), "   ", 10);
        $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
        $Unit = true;
      }
    }

    /*************************************************************************/
    //  Zähler, OpenDTU
    //  com.victronenergy.pvinverter

    switch ($UnitID[$i]) {
      case 20:
      case 21:
      case 22:
      case 32:
      case 34:
      case 35:
      case 36:
      case 37:
      case 38:
      case 41:
      case 42:
      case 101:
      case 102:
      case 103:
      case 104:
      case 105:
      //    if ($UnitID[$i] == "20" or $UnitID[$i] == "41" or $UnitID[$i] == "42" or $UnitID[$i] == "32" or $UnitID[$i] == "34" or $UnitID[$i] == "35" or $UnitID[$i] == "36" or $UnitID[$i] == "37" or $UnitID[$i] == "38") {
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 1026; // Dezimal 1026
      $RegisterAnzahl = "0019"; // Hex 9
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      if ($Ergebnis["Befehl"] == "83") {
        $funktionen->log_schreiben("Nur Info: Geräte-ID: " . $UnitID[$i] . ", Speicherstelle: " . $RegisterAdresse, "   ", 7);
      } else {
        $venus["Position"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
        $venus["L1 Voltage"] = hexdec(substr($Ergebnis["Wert"], 4, 4)) / 10;
        $venus["L1 Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 8, 4)) / 10;
        $venus["L1 Power"] = hexdec(substr($Ergebnis["Wert"], 12, 4));
        $venus["L1 Energy"] = hexdec(substr($Ergebnis["Wert"], 16, 4)) * 10;
        $venus["L2 Voltage"] = hexdec(substr($Ergebnis["Wert"], 20, 4)) / 10;
        $venus["L2 Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 4)) / 10;
        $venus["L2 Power"] = hexdec(substr($Ergebnis["Wert"], 28, 4));
        $venus["L2 Energy"] = hexdec(substr($Ergebnis["Wert"], 32, 4)) * 10;
        $venus["L3 Voltage"] = hexdec(substr($Ergebnis["Wert"], 36, 4)) / 10;
        $venus["L3 Current"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 4)) / 10;
        $venus["L3 Power"] = hexdec(substr($Ergebnis["Wert"], 44, 4));
        $venus["L3 Energy"] = hexdec(substr($Ergebnis["Wert"], 48, 4)) * 10;
        $venus["Serial"] = (substr($Ergebnis["Wert"], 52, 28));

        $venus["L1 EnergyTotal"] = hexdec(substr($Ergebnis["Wert"], 80, 8)) * 10;
        $venus["L2 EnergyTotal"] = hexdec(substr($Ergebnis["Wert"], 88, 8)) * 10;
        $venus["L3 EnergyTotal"] = hexdec(substr($Ergebnis["Wert"], 96, 8)) * 10;

        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Spannung_R"] = $venus["L1 Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Strom_R"] = $venus["L1 Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Leistung_R"] = $venus["L1 Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Energie_R"] = $venus["L1 Energy"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Spannung_S"] = $venus["L2 Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Strom_S"] = $venus["L2 Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Leistung_S"] = $venus["L2 Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Energie_S"] = $venus["L2 Energy"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Spannung_T"] = $venus["L3 Voltage"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Strom_T"] = $venus["L3 Current"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Leistung_T"] = $venus["L3 Power"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Energie_T"] = $venus["L3 Energy"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["Seriennummer.Text"] = hex2bin(trim($venus["Serial"], "00"));
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["EnergieTotal_R"] = $venus["L1 EnergyTotal"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["EnergieTotal_S"] = $venus["L2 EnergyTotal"];
        $aktuelleDaten["Unit_" . trim($UnitID[$i])]["EnergieTotal_T"] = $venus["L3 EnergyTotal"];

        $funktionen->log_schreiben(var_export($Ergebnis, 1), "   ", 10);
        $funktionen->log_schreiben(var_export($venus, 1), "   ", 10);
        $Unit = true;
      }
      break;

      default:
        break;

    }
    /*************************************************************************/
    // com.victronenergy.evcharger

    if ($UnitID[$i] == "40") {
      $venus = array();
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 3802; // Dezimal  3800 + 3801 bringen Fehler!
      $RegisterAnzahl = "001A"; // Hex
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      $venus["Firmware"] = hexdec(substr($Ergebnis["Wert"], 0, 8));
      $venus["Serial"] = $funktionen->Hex2String(trim(substr($Ergebnis["Wert"], 8, 24)));
      $venus["Model"] = $funktionen->Hex2String(trim(substr($Ergebnis["Wert"], 32, 16)));
      $venus["MaximumChargeCurrent"] = hexdec(substr($Ergebnis["Wert"], 48, 4));
      $venus["Mode"] = hexdec(substr($Ergebnis["Wert"], 52, 4));
      $venus["EnergyConsumedByCharger"] = hexdec(substr($Ergebnis["Wert"], 56, 8)) * 10;
      $venus["L1Power"] = hexdec(substr($Ergebnis["Wert"], 64, 4));
      $venus["L2Power"] = hexdec(substr($Ergebnis["Wert"], 68, 4));
      $venus["L3Power"] = hexdec(substr($Ergebnis["Wert"], 72, 4));
      $venus["TotalPower"] = hexdec(substr($Ergebnis["Wert"], 76, 4));
      $venus["ChargingTime"] = hexdec(substr($Ergebnis["Wert"], 80, 4)) * 100;
      $venus["ChargeCurrent"] = hexdec(substr($Ergebnis["Wert"], 84, 4));
      $venus["Status"] = hexdec(substr($Ergebnis["Wert"], 88, 4));
      $venus["SetChargeCurrent"] = hexdec(substr($Ergebnis["Wert"], 92, 4));
      $venus["StartStopCharging"] = hexdec(substr($Ergebnis["Wert"], 96, 4));
      $venus["Position"] = hexdec(substr($Ergebnis["Wert"], 100, 4));

      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Firmware.Text"] = $venus["Firmware"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Seriennummer.Text"] = $venus["Serial"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Modell.Text"] = $venus["Model"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_maxLadestrom"] = $venus["MaximumChargeCurrent"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Mode"] = $venus["Mode"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Energieaufnahme"] = $venus["EnergyConsumedByCharger"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Leistung_R"] = $venus["L1Power"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Leistung_S"] = $venus["L2Power"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Leistung_T"] = $venus["L3Power"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Gesamtleistung"] = $venus["TotalPower"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Ladezeit"] = $venus["ChargingTime"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Ladestrom"] = $venus["ChargeCurrent"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Status"] = $venus["Status"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Stromvorgabe"] = $venus["SetChargeCurrent"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_EinAus"] = $venus["StartStopCharging"];
      $aktuelleDaten["Unit_" . trim($UnitID[$i])]["WB_Position"] = $venus["Position"];

      $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 10);
      $funktionen->log_schreiben(print_r($venus, 1), "   ", 10);
      $Unit = true;
    }
    if ($UnitID[$i] == "5999") {
      // Nur zum Testen verwenden!
      $GeraeteAdresse = str_pad(dechex($UnitID[$i]), 2, "0", STR_PAD_LEFT);
      $RegisterAdresse = 1000; // Dezimal 3100
      $RegisterAnzahl = "0004"; // Hex 22
      $DatenTyp = "Hex";
      $Ergebnis = $funktionen->modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase);
      $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 1);
      $Unit = true;
    }
    if ($Unit == false) {
      if (isset($UnitID[$i])) {
        $funktionen->log_schreiben("eMail an: support@solaranzeige.de  Fehlende Geräte-ID ist: " . $UnitID[$i], "ERR", 5);
        $funktionen->log_schreiben("Die Geräte-ID ist noch nicht implementiert. Bitte melden Sie sich:", "ERR", 5);
        $funktionen->log_schreiben(print_r($Ergebnis,1), "ERR", 10);
      }
    }
    $funktionen->log_schreiben("Ende - Unit ID: " . $UnitID[$i], "   ", 8);
    $Unit = false;
  }

  /***************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/
  //print_r( $venus );
  //print_r( $aktuelleDaten);
  // exit;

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
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["Info"]["Produkt.Text"] = "Cerbo GX";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2026.18") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/venus_gx_math.php")) {
    include 'venus_gx_math.php'; // Falls etwas neu berechnet werden muss.
  }

  /**************************************************************************
  //  Alle ausgelesenen Daten werden hier bei Bedarf als mqtt Messages
  //  an den mqtt-Broker Mosquitto gesendet.
  //  Achtung! Die Übertragung dauert ca. 30 Sekunden!
   **************************************************************************/
  if ($MQTT) {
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
    $Zeitspanne = (7 - (time() - $Start));
    $funktionen->log_schreiben("Multi-Regler-Ausgang. " . $Zeitspanne, "   ", 2);
    if ($Zeitspanne > 0) {
      sleep($Zeitspanne);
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
  if ($Wiederholungen <= $k or $k >= 1) {
    //  Die RCT Wechselrichter dürfen nur einmal pro Minute ausgelesen werden!
    $funktionen->log_schreiben("Schleife " . $k . " Ausgang...", "   ", 5);
    break;
  }
  $k++;
} while (($Start + 54) > time());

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

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben("-------------   Stop   venus_gx.php    -------------------------- ", "|--", 6);
return;
?>

