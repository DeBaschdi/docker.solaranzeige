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
//  Es dient dem Auslesen des OpenInverterGateway über LAN.
//  Ein Teil von Growatt Wechselrichtern.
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
$AnzStrings = 4;
$aktuelleDaten = array();
$Start = time(); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 117] ----   Start  opendInverterGw.php   --- [".$Dateidatum."] --- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten["Info"]["zentralerTimestamp"] = $zentralerTimestamp;
$Version = "";
setlocale(LC_TIME, "de_DE.utf8");
if (!is_file($Pfad . "/1.user.config.php")) {
    if ((int) substr(trim($FreierSpeicher), 0, -1) < 4) {
        // Minimum von 4 GB freier speicher muss zur Verfügung stehen.
        $funktionen->log_schreiben(substr(trim($FreierSpeicher), 0, -1) . " GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2);
        $funktionen->log_schreiben("Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2);
    }
}

//  Hardware Version ermitteln.
//  $Platine = "Raspberry Pi Model B Plus Rev 1.2";
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 8);

$COM = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5);
if (!is_resource($COM)) {
    $funktionen->log_schreiben("Kein Kontakt zum OpenInverterGateway " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
    $funktionen->log_schreiben("Exit.... ", "XX ", 3);
    goto Ausgang;
}

/************************************************************************************
//  Sollen Befehle an den Wechselrichter gesendet werden?
//
 ************************************************************************************/
//  Diese Funktion fehlt noch.
/************************************************************************************
// Ende, Befehle senden.
************************************************************************************/

$k = 1;
do {
    $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

    /****************************************************************************
    //  Ab hier wird der OpenInverterGateway ausgelesen.
    //
     ****************************************************************************/
    $AnzStrings = 2;

    $funktionen->log_schreiben("IP: ".$WR_IP." Port: ".$WR_Port, "   ", 5);

    $URL = "status";
    $Daten = $funktionen->read($WR_IP, $WR_Port, $URL);
    if ($Daten === false) {
      $funktionen->log_schreiben("Parameter sind falsch... nochmal lesen.", "   ", 3);
      if ($k >= 2) {
        $funktionen->log_schreiben(var_export($funktionen->read($WR_IP, $WR_Port, $URL), 1), "o=>", 5);
        goto Ausgang;
      }
      $k++;
      continue;
    }
    $funktionen->log_schreiben(print_r($Daten,1), "   ", 10);

    if ($Daten["L1ThreePhaseGridVoltage"] > 0) {
      $AnzPhasen = 1;
    }
    if ($Daten["L2ThreePhaseGridVoltage"] > 0) {
      $AnzPhasen = 2;
    }
    if ($Daten["L3ThreePhaseGridVoltage"] > 0) {
      $AnzPhasen = 3;
    }

    $aktuelleDaten["Info"]["Objektname.Text"] = $Daten["Hostname"];
    $funktionen->log_schreiben("Hostname: ".$Daten["Hostname"], "   ", 5);
    $aktuelleDaten["PV"]["Leistung"] = $Daten["PVTotalPower"];
    $aktuelleDaten["PV"]["PV1_Leistung_Heute"] = $Daten["PV1EnergyToday"]*1000;
    $aktuelleDaten["PV"]["PV1_Leistung_Gesamt"] = $Daten["PV1EnergyTotal"]*1000;
    $aktuelleDaten["PV"]["PV2_Leistung_Heute"] = $Daten["PV2EnergyToday"]*1000;
    $aktuelleDaten["PV"]["PV2_Leistung_Gesamt"] = $Daten["PV2EnergyTotal"]*1000;
    $aktuelleDaten["PV"]["String1_Spannung"] = $Daten["PV1Voltage"];
    $aktuelleDaten["PV"]["String2_Spannung"] = $Daten["PV2Voltage"];
    $aktuelleDaten["PV"]["String1_Strom"] = $Daten["PV1InputCurrent"];
    $aktuelleDaten["PV"]["String2_Strom"] = $Daten["PV2InputCurrent"];
    $aktuelleDaten["PV"]["String1_Leistung"] = $Daten["PV1Power"];
    $aktuelleDaten["PV"]["String2_Leistung"] = $Daten["PV2Power"];
    if ($AnzStrings >= 3) {
      $aktuelleDaten["PV"]["PV3_Leistung_Heute"] = $Daten["PV3EnergyToday"]*1000;
      $aktuelleDaten["PV"]["PV3_Leistung_Gesamt"] = $Daten["PV3EnergyTotal"]*1000;
      $aktuelleDaten["PV"]["PV4_Leistung_Heute"] = $Daten["PV4EnergyToday"]*1000;
      $aktuelleDaten["PV"]["PV4_Leistung_Gesamt"] = $Daten["PV4EnergyTotal"]*1000;
      $aktuelleDaten["PV"]["String3_Spannung"] = $Daten["PV3Voltage"];
      $aktuelleDaten["PV"]["String4_Spannung"] = $Daten["PV4Voltage"];
      $aktuelleDaten["PV"]["String3_Strom"] = $Daten["PV3InputCurrent"];
      $aktuelleDaten["PV"]["String4_Strom"] = $Daten["PV4InputCurrent"];
      $aktuelleDaten["PV"]["String3_Leistung"] = $Daten["PV3Power"];
      $aktuelleDaten["PV"]["String4_Leistung"] = $Daten["PV4Power"];
    }
    $aktuelleDaten["Summen"]["PVEnergie_Heute"] = $Daten["PVEnergyToday"]*1000;
    $aktuelleDaten["Summen"]["PVEnergieGesamt"] = $Daten["PVEnergyTotal"]*1000;
    $aktuelleDaten["Summen"]["Energieerzeugung_Heute"] = $Daten["TodayGenerateEnergy"]*1000;
    $aktuelleDaten["Summen"]["EnergieerzeugungGesamt"] = $Daten["TotalGenerateEnergy"]*1000;
    $aktuelleDaten["Summen"]["Energiebezug_Heute"] = $Daten["TodayEnergyToUser"]*1000;
    $aktuelleDaten["Summen"]["EnergiebezugGesamt"] = $Daten["TotalEnergyToUser"]*1000;
    $aktuelleDaten["Summen"]["Energieeinspeisung_Heute"] = $Daten["TodayEnergyToGrid"]*1000;
    $aktuelleDaten["Summen"]["EnergieeinspeisungGesamt"] = $Daten["TotalEnergyToGrid"]*1000;
    $aktuelleDaten["Summen"]["TodayEnergyOfUserLoad"] = $Daten["TodayEnergyOfUserLoad"]*1000;
    $aktuelleDaten["Summen"]["TotalEnergyOfUserLoad"] = $Daten["TotalEnergyOfUserLoad"]*1000;

    $aktuelleDaten["Batterie"]["DeratingMode"] = $Daten["BDCDeratingMode"];
    $aktuelleDaten["Batterie"]["BMS_Status"] = $Daten["BDCSysState"];
    $aktuelleDaten["Batterie"]["BMS_Mode"] = $Daten["BDCSysMode"];
    $aktuelleDaten["Batterie"]["BMS_ErrorCode"] = $Daten["BDCFaultCode"];
    $aktuelleDaten["Batterie"]["BMS_Warnungen"] = $Daten["BDCWarnCode"];
    $aktuelleDaten["Batterie"]["Spannung"] = $Daten["BDCBatteryVoltage"];
    $aktuelleDaten["Batterie"]["Strom"] = $Daten["BDCBatteryCurrent"];
    $aktuelleDaten["Batterie"]["SOC"] = $Daten["BDCStateOfCharge"];
    $aktuelleDaten["Batterie"]["BMS_TemperaturA"] = $Daten["BDCTemperatureA"];
    $aktuelleDaten["Batterie"]["BMS_TemperaturB"] = $Daten["BDCTemperatureB"];
    $aktuelleDaten["Batterie"]["EntladeLeistung"] = $Daten["BDCDischargePower"];
    $aktuelleDaten["Batterie"]["LadeLeistung"] = $Daten["BDCChargePower"];
    $aktuelleDaten["Batterie"]["Wh_EntladenGesamt"] = $Daten["BDCDischargeEnergyTotal"]*1000;
    $aktuelleDaten["Batterie"]["Wh_GeladenGesamt"] = $Daten["BDCChargeEnergyTotal"]*1000;
    $aktuelleDaten["Batterie"]["DischargePowerRate"] = $Daten["BDCDischargePowerRate"];
    $aktuelleDaten["Batterie"]["DischargeStopSOC"] = $Daten["BDCDischargeStopSOC"];
    $aktuelleDaten["Batterie"]["ChargePowerRate"] = $Daten["BDCChargePowerRate"];
    $aktuelleDaten["Batterie"]["ChargeStopSOC"] = $Daten["BDCChargeStopSOC"];
    $aktuelleDaten["Batterie"]["ChargeACEnabled"] = $Daten["BDCChargeACEnabled"];
    $aktuelleDaten["Batterie"]["ConnectState"] = $Daten["BDCConnectState"];

    $aktuelleDaten["AC"]["SystemLeistung"] = $Daten["SystemOutputPower"];
    $aktuelleDaten["AC"]["Leistung"] = $Daten["OutputPower"];
    $aktuelleDaten["AC"]["Scheinleistung"] = $Daten["ReactivePower"];
    $aktuelleDaten["AC"]["TotalForwardPower"] = $Daten["TotalForwardPower"];
    $aktuelleDaten["AC"]["TotalReversePower"] = $Daten["TotalReversePower"];
    $aktuelleDaten["AC"]["Frequenz"] = $Daten["GridFrequency"];
    $aktuelleDaten["AC"]["Spannung_R"] = $Daten["L1ThreePhaseGridVoltage"];
    $aktuelleDaten["AC"]["Strom_R"] = $Daten["L1ThreePhaseGridOutputCurrent"];
    $aktuelleDaten["AC"]["Leistung_R"] = $Daten["L1ThreePhaseGridOutputPower"];
    if ($AnzPhasen == 3) {
      $aktuelleDaten["AC"]["Spannung_S"] = $Daten["L2ThreePhaseGridVoltage"];
      $aktuelleDaten["AC"]["Strom_S"] = $Daten["L2ThreePhaseGridOutputCurrent"];
      $aktuelleDaten["AC"]["Leistung_S"] = $Daten["L2ThreePhaseGridOutputPower"];
      $aktuelleDaten["AC"]["Spannung_T"] = $Daten["L3ThreePhaseGridVoltage"];
      $aktuelleDaten["AC"]["Strom_T"] = $Daten["L3ThreePhaseGridOutputCurrent"];
      $aktuelleDaten["AC"]["Leistung_T"] = $Daten["L3ThreePhaseGridOutputPower"];
      $aktuelleDaten["AC"]["Spannung_RS"] = $Daten["RSThreePhaseGridVoltage"];
      $aktuelleDaten["AC"]["Spannung_ST"] = $Daten["STThreePhaseGridVoltage"];
      $aktuelleDaten["AC"]["Spannung_TR"] = $Daten["TRThreePhaseGridVoltage"];
    }
    $aktuelleDaten["Service"]["GesamteBetriebsdauer"] = $Daten["WorkTimeTotal"];
    $aktuelleDaten["Service"]["Status"] = $Daten["InverterStatus"];
    $aktuelleDaten["Service"]["InverterStatus"] = $Daten["InverterRunState"];
    $aktuelleDaten["Service"]["AnzahlStrings"] = $AnzStrings;
    $aktuelleDaten["Service"]["AnzahlPhasen"] = $AnzPhasen;
    $aktuelleDaten["Service"]["Temperatur"] = $Daten["InverterTemperature"];
    $aktuelleDaten["Service"]["DeratingMode"] = $Daten["DeratingMode"];
    $aktuelleDaten["Service"]["FehlerCode"] = $Daten["InverterFaultMaincode"];
    $aktuelleDaten["Service"]["Warnungen"] = $Daten["InverterWarnMaincode"];
    $aktuelleDaten["Service"]["RealOutputPercent"] = $Daten["RealOutputPercent"];


    /***************************************************************************
    //  Ende Laderegler auslesen
     ***************************************************************************/
    $FehlermeldungText = "";

    /****************************************************************************
    //  Die Daten werden für die Speicherung vorbereitet.
     ****************************************************************************/
    $aktuelleDaten["Regler"] = $Regler;
    $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
    $aktuelleDaten["Info"]["Modell.Text"] = "OpenInverterGateway";
    $aktuelleDaten["Info"]["zentralerTimestamp"] = ($aktuelleDaten["Info"]["zentralerTimestamp"] + 10);

    if (date("Y.W") <= "2024.16") {
      // Woche xx
      $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
    }
    else {
      $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
    }

    /****************************************************************************
    //  User PHP Script, falls gewünscht oder nötig
     ****************************************************************************/
    if (file_exists("/var/www/html/openInverterGw_math.php")) {
        include 'openInverterGw_math.php'; // Falls etwas neu berechnet werden muss.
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
    } else {
        $funktionen->log_schreiben("Schleife: " . ($k) . " Zeitspanne: " . (floor((56 - (time() - $Start)) / ($Wiederholungen - $k + 1))), "   ", 9);
        sleep(floor((56 - (time() - $Start)) / ($Wiederholungen - $k + 1)));
    }
    if ($Wiederholungen <= $k or $k >= 6) {
        $funktionen->log_schreiben("Schleife " . $k . " Ausgang...", "   ", 5);
        break;
    }
    $k++;
} while (($Start + 54) > time());
if (1 == 1) {

    /*********************************************************************
    //  Jede Minute werden bei Bedarf einige Werte zur Homematic Zentrale
    //  übertragen.
     *********************************************************************/
    if (isset($Homematic) and $Homematic == true) {
        $aktuelleDaten["Solarspannung"] = $aktuelleDaten["Solarspannung1"];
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

/**********/
Ausgang:
/**********/

if (is_resource($COM)) {
  fclose($COM);
}

$funktionen->log_schreiben("----------------   Stop   openInverterGw.php   ---------------------- ", "|--", 6);
return;
?>
