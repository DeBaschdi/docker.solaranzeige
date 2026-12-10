#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2016 - 2022] [Ulrich Kunz]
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
//  Es dient dem Auslesen von Geräten, angeschlossen an die HomeMatic
//  Das Gerät wird wie ein Wechselrichter konfiguriert. Bitte in der
//  user.config.php die IP Adresse der HomeMatic und den Port = 80 eintragen.
//
//  Die Geräte, die ausgelesen werden sollen, werden in der user.config.php
//  eingetragen.
//
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 *****************************************************************************
$aktuelleDaten = array();
$HM_Geraetetyp = array();
$HM_Seriennummer = array();

$HM_Geraetetyp[1] = "HM-CC-RT-DN";     // Heizungsthermostat
$HM_Seriennummer[1] = "OEQ2419985";    // Wohnzimmer

$HM_Geraetetyp[2] = "HmIP-eTRV-B";     // Heizungsthermostat
$HM_Seriennummer[2] = "00201D89A8A446";// Badezimmer

$HM_Geraetetyp[3] = "HmIP-STHD";       // Wandthermostat
$HM_Seriennummer[3] = "000E9BE9967967";// Badezimmer

$HM_Geraetetyp[4] = "HM-CC-RT-DN";     // Heizungsthermostat
$HM_Seriennummer[4] = "OEQ2421488";    // Küche

 ****************************************************************************/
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
$aktuelleDaten = array();
$Device = "HM"; // HM = HomeMatic
$Start = time(); // Timestamp festhalten
$Version = "";
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("---- [Regler 72]---   Start  hm_geraet.php    -------- [" . $Dateidatum . "] ------", "|--", 5);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten["WattstundenGesamtHeute"] = 0;
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
setlocale(LC_TIME, "de_DE.utf8");
$funktionen->log_schreiben("HomeMatic: " . $WR_IP . " Port: " . $WR_Port . " GeräteID: " . $WR_Adresse, "   ", 7);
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

/************************************************************
//  Prüfen ob dir Homematic Zentrale erreichbar ist.
//
 ************************************************************/
$rCurlHandle = curl_init("http://" . $WR_IP);
curl_setopt($rCurlHandle, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($rCurlHandle, CURLOPT_HEADER, TRUE);
curl_setopt($rCurlHandle, CURLOPT_NOBODY, TRUE);
curl_setopt($rCurlHandle, CURLOPT_RETURNTRANSFER, TRUE);
$strResponse = curl_exec($rCurlHandle);
$Connect = curl_errno($rCurlHandle);
$funktionen->log_schreiben(print_r(curl_getinfo($rCurlHandle), 1), "1  ", 9);
curl_close($rCurlHandle);
if ($Connect == 0) {
  //  Verbindung ist OK
  $HM_Verbindung = true;
  $funktionen->log_schreiben("Verbindung zur Homematic Zentrale besteht. IP: " . $WR_IP, "   ", 8);
} else {
  $funktionen->log_schreiben("Keine Verbindung zur Homematic Zentrale! IP: " . $WR_IP . " Fehlernummer: [ " . $Connect . " ]", "   ", 4);
  $HM_Verbindung = false;
  goto Ausgang;
}
$i = 1;
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 7);

  /****************************************************************************
  //  Ab hier wird die HomeMatic ausgelesen.
  //  Es können mehrere Geräte hintereinander ausgelesen werden.
  //  Das Auslesen aller Geräte darf nicht länger als 9 Sekunden dauern.
   ****************************************************************************/
  if ($HM_Verbindung) {
    if (!isset($HM_Seriennummer)) {
      $HM_Seriennummer = array();
    }
    if (!empty($HM_Seriennummer[1])) {

      for ($s = 1; $s <= count($HM_Seriennummer); $s++) {
        if (isset($Homematic_Token)) {

          /*******************************************************************
          //  Geräte auslesen.
          //  XML-API Version 2.x   XML-API Version 2.x   XML-API Version 2.x
           *******************************************************************/
          $rCurlHandle1 = curl_init("http://" . $WR_IP . "/addons/xmlapi/devicelist.cgi?sid=" . $Homematic_Token);
          curl_setopt($rCurlHandle1, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle1, CURLOPT_CONNECTTIMEOUT, 5);
          curl_setopt($rCurlHandle1, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle1, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle1, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle1);
          $rc_info = curl_getinfo($rCurlHandle1);
          if (curl_errno($rCurlHandle1)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic wurde nicht gelesen! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
          if ($rc_info["http_code"] >= 400) {
            $funktionen->log_schreiben("URL Fehler. ", "   ", 1);
            goto Ausgang;
          }
          if (empty($strResponse)) {
            $funktionen->log_schreiben("Die HomeMatic Steuerung kann nicht ausgelesen werden. [ " . $strResponse . " ]", "   ", 1);
            goto Ausgang;
          }
          $funktionen->log_schreiben("Gerät " . $s . " => " . $HM_Seriennummer[$s], "*  ", 8);
          $xml = XMLReader::xml($strResponse);
          if ($xml == false) {
            $funktionen->log_schreiben("Fehler! Die XML-API Daten sind falsch! Exit.", "   ", 1);
            goto Ausgang;
          }
          while ($xml->name !== 'deviceList') {
            $xml->read();
          }
          $dom = $xml->expand(new DOMDocument());
          $doc = (array) simplexml_import_dom($dom);
          if (isset($doc["not_authenticated"])) {
            $funktionen->log_schreiben("Fehler! Der XML-API Token fehlt oder ist falsch! Exit.", "   ", 1);
            goto Ausgang;
          }
          for ($i = 0; $i < count($doc["device"]); $i++) {
            if ((string) $doc["device"][$i]->attributes()["device_type"] == $HM_Geraetetyp[$s]) {
              if ((string) $doc["device"][$i]->attributes()["address"] == $HM_Seriennummer[$s]) {
                $aktuelleDaten[$HM_Seriennummer[$s]]["Device_ID"] = (string) $doc["device"][$i]->attributes()["ise_id"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Seriennummer"] = (string) $doc["device"][$i]->attributes()["address"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Typ"] = (string) $doc["device"][$i]->attributes()["device_type"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Bezeichnung"] = (string) $doc["device"][$i]->attributes()["name"];
                if ((string) $doc["device"][$i]->attributes()["address"] == $HM_Seriennummer[$s]) {
                  break;
                }
              }
            }
          }
          curl_close($rCurlHandle1);
          unset($xml);
          unset($dom);
          unset($doc);
          $aktuelleDaten["Measurement" . $s] = $aktuelleDaten[$HM_Seriennummer[$s]]["Seriennummer"];
          $rCurlHandle2 = curl_init("http://" . $WR_IP . "/addons/xmlapi/state.cgi?device_id=" . $aktuelleDaten[$HM_Seriennummer[$s]]["Device_ID"] . "&sid=" . $Homematic_Token);
          curl_setopt($rCurlHandle2, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle2, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle2, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle2, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle2);
          $rc_info = curl_getinfo($rCurlHandle2);
          if (curl_errno($rCurlHandle2)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic konnte nicht gelesen werden! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
        } else {

          /*******************************************************************
          //  Geräte auslesen.
          //  XML-API Version 1.x   XML-API Version 1.x   XML-API Version 1.x
           *******************************************************************/
          $rCurlHandle1 = curl_init("http://" . $WR_IP . "/config/xmlapi/devicelist.cgi");
          curl_setopt($rCurlHandle1, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle1, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle1, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle1, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle1);
          $rc_info = curl_getinfo($rCurlHandle1);
          if (curl_errno($rCurlHandle1)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic wurde nicht gelesen! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
          if ($rc_info["http_code"] >= 400) {
            $funktionen->log_schreiben("URL Fehler. ", "   ", 1);
            goto Ausgang;
          }
          $funktionen->log_schreiben("Gerät " . $s . " => " . $HM_Seriennummer[$s], "*  ", 8);
          $xml = XMLReader::xml($strResponse);
          while ($xml->name !== 'deviceList') {
            $xml->read();
          }
          $dom = $xml->expand(new DOMDocument());
          $doc = (array) simplexml_import_dom($dom);
          for ($i = 0; $i < count($doc["device"]); $i++) {
            $funktionen->log_schreiben(print_r((array) $doc["device"][$i], 1), "   ", 10);
            if (strtoupper((string) $doc["device"][$i]->attributes()["device_type"]) == strtoupper($HM_Geraetetyp[$s])) {
              if ((string) $doc["device"][$i]->attributes()["address"] == $HM_Seriennummer[$s]) {
                $aktuelleDaten[$HM_Seriennummer[$s]]["Device_ID"] = (string) $doc["device"][$i]->attributes()["ise_id"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Seriennummer"] = (string) $doc["device"][$i]->attributes()["address"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Typ"] = (string) $doc["device"][$i]->attributes()["device_type"];
                $aktuelleDaten[$HM_Seriennummer[$s]]["Bezeichnung"] = (string) $doc["device"][$i]->attributes()["name"];
                if ((string) $doc["device"][$i]->attributes()["address"] == $HM_Seriennummer[$s]) {
                  break;
                }
              }
            }
          }
          curl_close($rCurlHandle1);
          if ($i == (count($doc["device"]))) {
            // Die Seiennummer ist nicht vorhanden bzw. falsch geschrieben.
            $funktionen->log_schreiben("Fehler! Seriennummer nicht vorhanden. (Zahlendreher?): " . $HM_Seriennummer[$s], "   ", 5);
            goto Ausgang;
          }
          unset($xml);
          unset($dom);
          unset($doc);
          $aktuelleDaten["Measurement" . $s] = $aktuelleDaten[$HM_Seriennummer[$s]]["Seriennummer"];
          $rCurlHandle2 = curl_init("http://" . $WR_IP . "/config/xmlapi/state.cgi?device_id=" . $aktuelleDaten[$HM_Seriennummer[$s]]["Device_ID"]);
          curl_setopt($rCurlHandle2, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle2, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle2, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle2, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle2);
          $rc_info = curl_getinfo($rCurlHandle2);
          if (curl_errno($rCurlHandle2)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic konnte nicht gelesen werden! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
        }
        $xml = XMLReader::xml($strResponse);
        while ($xml->name !== 'state') {
          $xml->read();
        }
        $dom = $xml->expand(new DOMDocument());
        $doc = (array) simplexml_import_dom($dom);
        // $funktionen->log_schreiben("Device ".print_r((array) $doc["device"], 1), "   ", 7);
        for ($i = 0; $i < count($doc["device"]); $i++) {
          // $funktionen->log_schreiben("Gerätetyp: " . $HM_Geraetetyp[$s], "   ", 8);
          for ($k = 0; $k < 30; $k++) {
            // $funktionen->log_schreiben( $i." ".$k." ".(string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8 );
            if (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-STH") {
              // Thermostat
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WINDOW_STATE") {
                  // 0 = geschlossen  10 = offen
                  $aktuelleDaten["HM_Seriennummer" . $s]["Fenster_offen"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 10;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte_Unit"] = "%";
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HEATING_COOLING") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Heizen_Kuehlen"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTIVE_PROFILE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AktiveProfile"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "BOOST_MODE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["BoostMode"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["BoostMode"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "SET_POINT_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["SetPointTemperature"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "SWITCH_POINT_OCCURED") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["SwitchPointOccured"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["SwitchPointOccured"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-WTH") {
              // Einstellbares Raum Thermostat
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WINDOW_STATE") {
                  // 0 = geschlossen  10 = offen
                  $aktuelleDaten["HM_Seriennummer" . $s]["Fenster_offen"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 10;
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte_Unit"] = "%";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HEATING_COOLING") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Heizen_Kuehlen"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "PARTY_MODE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["PartyMode"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["PartyMode"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTIVE_PROFILE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AktiveProfile"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "BOOST_MODE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["BoostMode"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["BoostMode"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "SET_POINT_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["SetPointTemperature"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "SWITCH_POINT_OCCURED") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["SwitchPointOccured"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["SwitchPointOccured"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 14)) == "HMIPW-FALMOT-C"  or strtoupper(substr($HM_Geraetetyp[$s], 0, 13)) == "HMIP-FALMOT-C") {
              // Fußbodenheitzung Raum Thermostat Falmot C8 und C12
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                if ( $i > 0 and $i < 13) {
                  // $funktionen->log_schreiben($i . " " . $k . " => " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 7);
                  // $funktionen->log_schreiben((string) $doc["device"][0]->channel[2]["value"], "   ", 7);

                  $Zimmer = (string) $doc["device"][0]->channel[$i]["name"];
                  $aktuelleDaten["HM_Seriennummer" . $s][$i."_Name.Text"] = trim(substr($Zimmer,0,16));

                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LEVEL") {
                    $aktuelleDaten["HM_Seriennummer" . $s][$i."_Level"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                    if (empty($doc["device"][0]->channel[$i]->datapoint[$k]["value"])) {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Level"] = "0";
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE") {
                    $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventilposition"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE_ERROR_POSITION") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventil_Fehler"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventil_Fehler"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE_TOO_TIGHT") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventil_zu_fest"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventil_zu_fest"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE_ADJUSTMENT_TOO_BIG") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventilausschlag_zu_gross"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventilausschlag_zu_gross"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE_ADJUSTMENT_TOO_SMALL") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventilausschlag_zu_klein"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Ventilausschlag_zu_klein"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "FROST_PROTECTION") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "DEW_POINT_ALARM") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 0;
                    }
                    continue;
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "EMERGENCY_OPERATION") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s][$i."_Frostschutz"] = 0;
                    }
                    continue;
                  }

                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 9)) == "HMIP-BWTH") {
              // Einstellbares Raum Thermostat
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WINDOW_STATE") {
                  // 0 = geschlossen  10 = offen
                  $aktuelleDaten["HM_Seriennummer" . $s]["Fenster_offen"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 10;
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte_Unit"] = "%";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "FROST_PROTECTION") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Frostschutz"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Frostschutz"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "PARTY_MODE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["PartyMode"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["PartyMode"] = 0;
                  }
                  continue;
                }
                if ($i == 8) {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY_ALARM") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s]["LuftfeuchteAlarm"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s]["LuftfeuchteAlarm"] = 0;
                    }
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "STATE") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s]["Relaiskontakt"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s]["Relaiskontakt"] = 0;
                    }
                  }
                  continue;
                }
                if ($i == 8) {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY_ALARM") {
                    if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                      $aktuelleDaten["HM_Seriennummer" . $s]["Heizventil"] = 1;
                    } else {
                      $aktuelleDaten["HM_Seriennummer" . $s]["Heizventil"] = 0;
                    }
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 13)) == "HMIP-STE2-PCB") {
              // 2 x Thermometer
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur" . $i] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur" . $i . "_Unit"] = "°C";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (substr($HM_Geraetetyp[$s], 0, 8) == "HmIP-DLD") {
              // Schließanlage
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LOCK_STATE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Status"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 9)) == "HMIP-ETRV" or substr($HM_Geraetetyp[$s], 0, 11) == "HM-CC-RT-DN") {
              // HomeMatic Heizungsregler
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WINDOW_STATE") {
                  // 0 = geschlossen  10 = offen
                  $aktuelleDaten["HM_Seriennummer" . $s]["Fenster_offen"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 10;
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WINDOW_STATE") {
                  // 0 = geschlossen  10 = offen
                  $aktuelleDaten["HM_Seriennummer" . $s]["Fenster_offen"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 10;
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VALVE_STATE" and substr($HM_Geraetetyp[$s], 0, 11) == "HM-CC-RT-DN") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Ventil-Oeffnungsgrad"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 0);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Ventil_Unit"] = "%";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "BATTERY_STATE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LEVEL" and strtoupper(substr($HM_Geraetetyp[$s], 0, 9)) == "HMIP-ETRV") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Ventil-Oeffnungsgrad"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 100, 0);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Ventil_Unit"] = "%";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-SLO") {
              // HomeMatic Sonnensensor
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "CURRENT_ILLUMINATION") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Helligkeit_aktuell"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "AVERAGE_ILLUMINATION") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Helligkeit_durchschnitt"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 9)) == "HMIP-SWDO" or substr($HM_Geraetetyp[$s], 0, 10) == "HM-Sec-SCo") {
              // HomeMatic Türkontakte
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "STATE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Kontakt"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Kontakt"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LOWBAT") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-PSM" or strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-FSM") {
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                //  Steckdose mit Messfunktion / Schalt-Mess-Aktor
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "POWER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Leistung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Leistung_Unit"] = "W";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Spannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Spannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "CURRENT") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Strom"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] / 1000;
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Strom_Unit"] = "A";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "FREQUENCY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Frequenz"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Frequenz_Unit"] = "Hz";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 3);
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "STATE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Status"] = '"' . (string) $doc["device"][0]->channel[3]->datapoint[$k]["value"] . '"';
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-ESI") {
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                //  Strom und Gaszähler
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "GAS_FLOW") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["GAS_Flow"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["GAS_FLOW_Unit"] = "m³/h";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "POWER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Leistung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Leistung_Unit"] = "W";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "GAS_VOLUME") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["GAS_Menge"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["GAS_Menge_Unit"] = "m³";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_1"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 3);
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_2"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 3);
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_3"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 3);
                  $aktuelleDaten["HM_Seriennummer" . $s]["WattstundenGesamt_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "STATE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Status"] = '"' . (string) $doc["device"][0]->channel[3]->datapoint[$k]["value"] . '"';
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 7)) == "HMIP-PS") {
              // Steckdose + Messsteckdose
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 9);
                if ((string) $doc["device"][0]->channel[3]->datapoint[$k]["type"] == "STATE") {
                  $funktionen->log_schreiben(print_r((array) $doc["device"][0]->channel[3]->datapoint[$k], 1), "   ", 9);
                  if ((string) $doc["device"][0]->channel[3]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Kontakt"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Kontakt"] = 0;
                  }
                  break;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 13)) == "HM-WDS10-TH-O") {
              // Außenthermometer & Luftfeuchte
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte_Unit"] = "%";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LOWBAT") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HM-LC-SW") {
              // Fußbodenheizungsventile HM-LC-Sw1-FM , HM-LC-Sw2-FM
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben("s: " . $s . " i: " . $i . " k: " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LOWBAT") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "STATE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Relaiskontakt" . $i] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Relaiskontakt" . $i] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif ($HM_Geraetetyp[$s] == "HM-ES-TX-WM") {
              // Gas und Stromzähler
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "OPERATING_VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Batteriespannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "GAS_ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Kubikmeter_Gas"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Gas_Unit"] = "m³";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "GAS_POWER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Gas_Stunde"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 2);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Gas_Unit"] = "m³";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 1000, 0);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "POWER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Leistung"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Leistung_Unit"] = "W";
                  continue;
                }
                //Datenpunkte von Kanal 1 und 2 haben beim IEC-Sensor identische Bezeichnungen
                //Kanal 1 (=Bezug)
                if ($i == 1) {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "IEC_ENERGY_COUNTER") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Wh_BezugGesamt"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 1000, 0);
                    $aktuelleDaten["HM_Seriennummer" . $s]["Wh_BezugGesamt_Unit"] = "Wh";
                  }
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "IEC_POWER") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["W_Bezug_Leistung"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                    $aktuelleDaten["HM_Seriennummer" . $s]["W_Bezug_Leistung_Unit"] = "W";
                  }
                  continue;
                }
                //Kanal 2 (= Einspeisung)
                if ($i == 2) {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "IEC_ENERGY_COUNTER") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Wh_EinspeisungGesamt"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 1000, 0);
                    $aktuelleDaten["HM_Seriennummer" . $s]["Wh_EinspeisungGesamt_Unit"] = "Wh";
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif ($HM_Geraetetyp[$s] == "HM-ES-PMSw1-DR") {
              // Hutschienen Stromzähler
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ENERGY_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] * 1000, 0);
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Unit"] = "Wh";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "POWER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Leistung"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Verbrauch_Leistung_Unit"] = "W";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "CURRENT") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Strom"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Strom_Unit"] = "A";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Spannung"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Spannung_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "FREQUENCY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Frequenz"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["AC_Frequenz_Unit"] = "Hz";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 10)) == "HMIP-SWO-P" or strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HMIP-SRD") {
              //  Wetterstation
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ACTUAL_TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Feuchtigkeit"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Feuchtigkeit_Unit"] = "% rF";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "ILLUMINATION") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Helligkeit"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["Helligkeit_Unit"] = "";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "RAINING") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Regenbeginn.Text"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Regenbeginn.Text"] = 0;
                  }
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "RAIN_COUNTER") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Regenmenge"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Regenmenge_Unit"] = "mm";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "SUNSHINEDURATION") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Sonnenscheindauer"] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  $aktuelleDaten["HM_Seriennummer" . $s]["Sonnenscheindauer_Unit"] = "Min";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WIND_DIR") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windrichtung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 0);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windrichtung_Unit"] = "Grad";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WIND_SPEED") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windgeschwindigkeit"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windgeschwindigkeit_Unit"] = "km/h";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "WIND_DIR_RANGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windrichtung_Schwankung"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 2);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Windrichtung_Schwankung_Unit"] = "Grad";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HEATER_STATE") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["HeaterState.Text"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["HeaterState.Text"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif ($HM_Geraetetyp[$s] == "HM-WDS30-OT2-SM") {
              // Temperatur Differenz Sensor 5 fach
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur" . $i] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur" . $i . "_Unit"] = "°C";
                  continue;
                }
              }
              else {
                break;
              }
            } elseif (strtoupper(substr($HM_Geraetetyp[$s], 0, 8)) == "HM-CC-TC") {
              // Themperaturregler Innen
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "TEMPERATURE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Temperatur_Unit"] = "°C";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "HUMIDITY") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte"] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 1);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Luftfeuchte_Unit"] = "%";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "LOWBAT") {
                  if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"] == "true") {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 1;
                  } else {
                    $aktuelleDaten["HM_Seriennummer" . $s]["Batterie_leer"] = 0;
                  }
                  continue;
                }
              }
              else {
                break;
              }
            } elseif ($HM_Geraetetyp[$s] == "HmIP-MIO16-PCB") {
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 8);
                // Experimentierboard
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VOLTAGE") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Spannung" . $i] = round((string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"], 2);
                  $aktuelleDaten["HM_Seriennummer" . $s]["Spannung" . $i . "_Unit"] = "V";
                  continue;
                }
                if ((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"] == "VOLTAGE_STATUS") {
                  $aktuelleDaten["HM_Seriennummer" . $s]["Status" . $i] = (string) $doc["device"][0]->channel[$i]->datapoint[$k]["value"];
                  continue;
                }
              }
              else {
                break;
              }
            } else {
              $funktionen->log_schreiben("Gerätetyp noch unbekannt: " . $HM_Geraetetyp[$s] . " Bitte melden: support@solaranzeige.de", "   ", 5);
              if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                $funktionen->log_schreiben($i . " " . $k . " " . (string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"], "   ", 7);
              }
            }
            if (isset($doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
              if (empty((string) $doc["device"][0]->channel[$i]->datapoint[$k]["type"])) {
                break;
              }
            }
          }
        }
        curl_close($rCurlHandle2);
        unset($xml);
        unset($dom);
        unset($doc);
      }
      $aktuelleDaten["Anzahl_Geraete"] = count($HM_Seriennummer);
    }
    else {
      $aktuelleDaten["Anzahl_Geraete"] = 0;
    }
    $aktuelleDaten["Anzahl_Variablen"] = 0;
    if (isset($HM_Systemvariable)) {
      $funktionen->log_schreiben("Systemvariablen: ".print_r($HM_Systemvariable,1), "   ", 10);
      for ($s = 1; $s <= count($HM_Systemvariable); $s++) {
        if (isset($Homematic_Token)) {

          /************************************************************
          //  Systemvariablen auslesen.
          //  HomeMatic XML-API Version 2.x
           ************************************************************/
          $rCurlHandle3 = curl_init("http://" . $WR_IP . "/addons/xmlapi/sysvarlist.cgi?sid=" . $Homematic_Token);
          curl_setopt($rCurlHandle3, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle3, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle3, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle3, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle3);
          $rc_info = curl_getinfo($rCurlHandle3);
          if (curl_errno($rCurlHandle3)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic wurde nicht gelesen! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
          if ($rc_info["http_code"] >= 400) {
            $funktionen->log_schreiben("URL Fehler. ", "   ", 1);
            goto Ausgang;
          }
        } else {

          /************************************************************
          //  Systemvariablen auslesen.
          //  HomeMatic XML-API Version 1.x
           ************************************************************/
          $rCurlHandle3 = curl_init("http://" . $WR_IP . "/config/xmlapi/sysvarlist.cgi");
          curl_setopt($rCurlHandle3, CURLOPT_CUSTOMREQUEST, "GET");
          curl_setopt($rCurlHandle3, CURLOPT_TIMEOUT, 20);
          curl_setopt($rCurlHandle3, CURLOPT_PORT, 80);
          curl_setopt($rCurlHandle3, CURLOPT_RETURNTRANSFER, TRUE);
          $strResponse = curl_exec($rCurlHandle3);
          $rc_info = curl_getinfo($rCurlHandle3);
          if (curl_errno($rCurlHandle3)) {
            $funktionen->log_schreiben("Curl Fehler! HomeMatic wurde nicht gelesen! No. " . curl_errno($ch), "   ", 5);
          }
          if ($rc_info["http_code"] == 200 or $rc_info["http_code"] == 204) {
            $funktionen->log_schreiben("HomeMatic Daten gelesen. ", "*  ", 8);
          }
        }
        $funktionen->log_schreiben("Gerät " . $s . " => " . $HM_Systemvariable[$s], "*  ", 8);
        $xml = XMLReader::xml($strResponse);
        while ($xml->name !== 'systemVariables') {
          $xml->read();
        }
        $dom = $xml->expand(new DOMDocument());
        $doc = (array) simplexml_import_dom($dom);
        $funktionen->log_schreiben(print_r((array) $doc, 1), "1  ", 10);
        for ($i = 0; $i < count($doc["systemVariable"]); $i++) {
          $funktionen->log_schreiben(print_r((array) $doc["systemVariable"][$i], 1), "2  ", 9);
          if ((string) $doc["systemVariable"][$i]->attributes()["name"] == $HM_Systemvariable[$s]) {
            $funktionen->log_schreiben(print_r((array) $doc["systemVariable"][$i], 1), "   ", 9);
            $aktuelleDaten["HM_Systemvariable" . $s]["Name"] = (string) $doc["systemVariable"][$i]->attributes()["name"];
            $aktuelleDaten["HM_Systemvariable" . $s]["Wert"] = (string) $doc["systemVariable"][$i]->attributes()["value"];
            $aktuelleDaten["HM_Systemvariable" . $s]["Typ"] = (string) $doc["systemVariable"][$i]->attributes()["type"];
            $aktuelleDaten["HM_Systemvariable" . $s]["Unit"] = (string) $doc["systemVariable"][$i]->attributes()["unit"];
            if ((string) $doc["systemVariable"][$i]->attributes()["name"] == $HM_Systemvariable[$s]) {
              $aktuelleDaten["Anzahl_Variablen"] = $aktuelleDaten["Anzahl_Variablen"] + 1;
              break;
            }
          }
        }
        curl_close($rCurlHandle3);
      }
    }
  } else {
    goto Ausgang;
  }

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/

  /****************************************************************************
  //  Ab hier werden Werte in die HomeMatic geschrieben.
  //  Es können mehrere Werte hintereinander geschrieben werden.
  //  Das Auslesen und Schreiben aller Werte darf nicht länger als 9 Sekunden
  //  dauern.
   ****************************************************************************/

  /****************************************************************************
  //  ENDE WERTE SCHREIBEN      ENDE WERTE SCHREIBEN      ENDE WERTE SCHREIBEN
   ****************************************************************************/

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Objekt"] = $Objekt;
  $aktuelleDaten["Produkt"] = "HomeMatic";
  $aktuelleDaten["Firmware"] = "unbekannt";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);
  $aktuelleDaten["WattstundenGesamtHeute"] = 0; // dummy
  if (date("Y.W") <= "2025.51") {
    // Woche 3
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

// goto Ausgang;

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/hm_geraet_math.php")) {
    include 'hm_geraet_math.php'; // Falls etwas neu berechnet werden muss.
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
  //  Zeit und Datum
   ****************************************************************************/
  $aktuelleDaten["Timestamp"] = time();
  $aktuelleDaten["Monat"] = date("n");
  $aktuelleDaten["Woche"] = date("W");
  $aktuelleDaten["Wochentag"] = strftime("%A", time());
  $aktuelleDaten["Datum"] = date("d.m.Y");
  $aktuelleDaten["Uhrzeit"] = date("H:i:s");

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
    $funktionen->log_schreiben("Schleife: " . ($s) . " Zeitspanne: " . (floor((56 - (time() - $Start)) / $Wiederholungen)), "   ", 7);
    sleep(floor((56 - (time() - $Start)) / $Wiederholungen));
  }
  if ($Wiederholungen <= $i or $i >= 1) {
    //  Die RCT Wechselrichter dürfen nur einmal pro Minute ausgelesen werden!
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 5);
    break;
  }
  $i++;
} while (($Start + 54) > time());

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

/*************************/
Ausgang:

/*************************/
error_reporting(E_ALL);
$funktionen->log_schreiben("-------------------   Stop   hm_geraet.php    ----------------------------", "|--", 5);
return;
?>
