#!/usr/bin/php
<?php
/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2020]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des Wechselrichters Solax X3 über eine RS485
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
$funktionen->log_schreiben("--- [Regler 80] ----   Start  solax_wr.php   --- [" . $Dateidatum . "] --- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["Info"]["zentralerTimestamp"] = $zentralerTimestamp;

$aktuelleDaten["KeineSonne"] = false;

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

if (empty($WR_Adresse)) {
  $WR_ID = "01";
} elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
} elseif (strlen($WR_Adresse) == 2) {
  $WR_ID = str_pad(dechex(substr($WR_Adresse, -2)), 2, "0", STR_PAD_LEFT);
} else {
  $WR_ID = dechex($WR_Adresse);
}

$funktionen->log_schreiben("WR_ID: " . $WR_ID . " USB: " . $USBRegler, "   ", 7);

$USB1 = $funktionen->openUSB($USBRegler);
if (!is_resource($USB1)) {
  $funktionen->log_schreiben("USB Port kann nicht geöffnet werden. [1]", "XX ", 7);
  $funktionen->log_schreiben("Exit.... ", "XX ", 7);
  goto Ausgang;
}

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird der Regler ausgelesen.
  //
  //
   ****************************************************************************/

  $aktuelleDaten["Service"]["Fehler1"] = 0;
  $aktuelleDaten["Service"]["Modell.Text"] = "";
  $aktuelleDaten["Summen"]["Laufzeit_Heute"] = 0;

  $Befehl["DeviceID"] = $WR_ID;
  $Befehl["BefehlFunctionCode"] = "03";
  $Befehl["RegisterAddress"] = "0000"; // in HEX
  $Befehl["RegisterCount"] = "0007";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  if ($rc == false or $rc["ok"] == 0 or $rc["data"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->hex2string($rc["data"]);

  $Befehl["RegisterAddress"] = "0007"; // in HEX
  $Befehl["RegisterCount"] = "0007";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Firmenname.Text"] = $funktionen->hex2string($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }

  $Befehl["RegisterAddress"] = "000E"; // in HEX
  $Befehl["RegisterCount"] = "0007";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Modell.Text"] = $funktionen->hex2string($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }

  $Befehl["RegisterAddress"] = "0105"; // in HEX
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Type"] = hexdec($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }

  if ($aktuelleDaten["Service"]["Type"] == 1) {
    $funktionen->log_schreiben("Es handelt sich um ein " . $aktuelleDaten["Service"]["Firmenname.Text"] . " X" . $aktuelleDaten["Service"]["Type"] . " Modell mit 1 Phase.", "   ", 5);
  }
  if ($aktuelleDaten["Service"]["Type"] == 3) {
    $funktionen->log_schreiben("Es handelt sich um ein " . $aktuelleDaten["Service"]["Firmenname.Text"] . " X" . $aktuelleDaten["Service"]["Type"] . " Modell mit 3 Phasen.", "   ", 5);
  }

  $Befehl["RegisterAddress"] = "0107"; // in HEX
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Hybrid"] = hexdec($rc["data"]);
  // Hybrid = 0 = true
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }

  $Befehl["RegisterAddress"] = "0108"; // in HEX
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Meter"] = hexdec($rc["data"]);
  // Meter = 1 = true
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten.", "   ", 5);
    goto Ausgang;
  }

  $Befehl["RegisterAddress"] = "00BA"; // in HEX
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Leistungstyp"] = hexdec($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 00BA", "   ", 5);
    goto Ausgang;
  }


  if ($aktuelleDaten["Service"]["Type"] == 1) {
    /************************************************************************
    // X1 Modelle mit 1 Phase
     ************************************************************************/

    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterAddress"] = "0000"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["AC"]["Spannung"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["AC"]["Strom"] = $funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10;
    $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["AC"]["Spannung"] = 0;
      $aktuelleDaten["AC"]["Strom"] = 0;
      $aktuelleDaten["AC"]["Leistung"] = 0;
    }

    $Befehl["RegisterAddress"] = "0007"; // in HEX
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["AC"]["Frequenz"] = (hexdec(substr($rc["data"], 0, 4)) / 100);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["AC"]["Frequenz"] = 0;
    }

  } elseif ($aktuelleDaten["Service"]["Type"] == 3) {
    /************************************************************************
    // X3 Modelle  mit 3 Phasen
     ************************************************************************/
    $Befehl["BefehlFunctionCode"] = "04";
    $Befehl["RegisterAddress"] = "006A"; // in HEX
    $Befehl["RegisterCount"] = "0004";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["AC"]["Spannung_R"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["AC"]["Strom_R"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
    $aktuelleDaten["AC"]["Leistung_R"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
    $aktuelleDaten["AC"]["Frequenz"] = (hexdec(substr($rc["data"], 12, 4)) / 100);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["AC"]["Spannung_R"] = 0;
      $aktuelleDaten["AC"]["Strom_R"] = 0;
      $aktuelleDaten["AC"]["Leistung_R"] = 0;
      $aktuelleDaten["AC"]["Frequenz"] = 0;
    }

    $Befehl["RegisterAddress"] = "006E"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["AC"]["Spannung_S"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["AC"]["Strom_S"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
    $aktuelleDaten["AC"]["Leistung_S"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["AC"]["Spannung_S"] = 0;
      $aktuelleDaten["AC"]["Strom_S"] = 0;
      $aktuelleDaten["AC"]["Leistung_S"] = 0;
    }

    $Befehl["RegisterAddress"] = "0072"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["AC"]["Spannung_T"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["AC"]["Strom_T"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
    $aktuelleDaten["AC"]["Leistung_T"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["AC"]["Spannung_T"] = 0;
      $aktuelleDaten["AC"]["Strom_T"] = 0;
      $aktuelleDaten["AC"]["Leistung_T"] = 0;
    }

    $Befehl["RegisterAddress"] = "0076"; // in HEX
    $Befehl["RegisterCount"] = "000C";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["EPS"]["Spannung_R"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["EPS"]["Strom_R"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
    $aktuelleDaten["EPS"]["Leistung_R"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
    $aktuelleDaten["EPS"]["Scheinleistung_R"] = $funktionen->hexdecs(substr($rc["data"], 12, 4));

    $aktuelleDaten["EPS"]["Spannung_S"] = (hexdec(substr($rc["data"], 16, 4)) / 10);
    $aktuelleDaten["EPS"]["Strom_S"] = ($funktionen->hexdecs(substr($rc["data"], 20, 4)) / 10);
    $aktuelleDaten["EPS"]["Leistung_S"] = $funktionen->hexdecs(substr($rc["data"], 24, 4));
    $aktuelleDaten["EPS"]["Scheinleistung_S"] = $funktionen->hexdecs(substr($rc["data"], 28, 4));

    $aktuelleDaten["EPS"]["Spannung_T"] = (hexdec(substr($rc["data"], 32, 4)) / 10);
    $aktuelleDaten["EPS"]["Strom_T"] = ($funktionen->hexdecs(substr($rc["data"], 36, 4)) / 10);
    $aktuelleDaten["EPS"]["Leistung_T"] = $funktionen->hexdecs(substr($rc["data"], 40, 4));
    $aktuelleDaten["EPS"]["Scheinleistung_T"] = $funktionen->hexdecs(substr($rc["data"], 44, 4));
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["EPS"]["Spannung_R"] = 0;
      $aktuelleDaten["EPS"]["Strom_R"] = 0;
      $aktuelleDaten["EPS"]["Leistung_R"] = 0;
      $aktuelleDaten["EPS"]["Scheinleistung_R"] = 0;
      $aktuelleDaten["EPS"]["Spannung_S"] = 0;
      $aktuelleDaten["EPS"]["Strom_S"] = 0;
      $aktuelleDaten["EPS"]["Leistung_S"] = 0;
      $aktuelleDaten["EPS"]["Scheinleistung_S"] = 0;
      $aktuelleDaten["EPS"]["Spannung_T"] = 0;
      $aktuelleDaten["EPS"]["Strom_T"] = 0;
      $aktuelleDaten["EPS"]["Leistung_T"] = 0;
      $aktuelleDaten["EPS"]["Scheinleistung_T"] = 0;
    }

    $Befehl["RegisterAddress"] = "008E"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Summen"]["EPS_Energie_Total"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) * 100);
    $aktuelleDaten["Summen"]["EPS_WattstundenGesamtHeute"] = (hexdec(substr($rc["data"], 8, 4)) * 100);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Summen"]["EPS_WattstundenGesamtHeute"] = 0;
      $aktuelleDaten["Summen"]["EPS_Energie_Total"] = 0;
    }

    $Befehl["RegisterAddress"] = "0091"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Summen"]["LadeleistungHeute"] = (hexdec(substr($rc["data"], 0, 4)) * 100);
    $aktuelleDaten["Summen"]["LadeleistungTotal"] = (hexdec(substr($rc["data"], 8, 4) . substr($rc["data"], 4, 4)) * 100);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Summen"]["LadeleistungHeute"] = 0;
      $aktuelleDaten["Summen"]["LadeleistungTotal"] = 0;
    }

    $Befehl["RegisterAddress"] = "0094"; // in HEX
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Summen"]["Energie_Total"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) * 100);
    $aktuelleDaten["Summen"]["Wh_Heute"] = (hexdec(substr($rc["data"], 8, 4)) * 100);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Summen"]["Wh_Heute"] = 0;
      $aktuelleDaten["Summen"]["Energie_Total"] = 0;
    }

    $Befehl["RegisterAddress"] = "0098"; // in HEX
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Summen"]["BezugHeute"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) * 10);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Summen"]["BezugHeute"] = 0;
    }

    $Befehl["RegisterAddress"] = "009A"; // in HEX
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Summen"]["VerbrauchHeute"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) * 10);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Summen"]["VerbrauchHeute"] = 0;
    }

    $Befehl["RegisterAddress"] = "00BA"; // in HEX
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Batterie"]["Batterie_Temperatur_Max"] = ($funktionen->hexdecs(substr($rc["data"], 0, 4)) / 10);
    $aktuelleDaten["Batterie"]["Batterie_Temperatur_Min"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Batterie"]["Batterie_Temperatur_Max"] = 0;
      $aktuelleDaten["Batterie"]["Batterie_Temperatur_Min"] = 0;
    }

    $Befehl["RegisterAddress"] = "011B"; // in HEX
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
    $aktuelleDaten["Batterie"]["SOC"] = hexdec($rc["data"]);
    if ($rc["ok"] == 0) {
      $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
      $aktuelleDaten["Batterie"]["SOC"] = 0;
    }

    $aktuelleDaten["AC"]["Leistung"] = $aktuelleDaten["AC"]["Leistung_R"] + $aktuelleDaten["AC"]["Leistung_S"] + $aktuelleDaten["AC"]["Leistung_T"];

  } else {
    $funktionen->log_schreiben("Unbekanntes Modell. Bitte melden: support@solaranzeige.de", "   ", 5);
  }


  $Befehl["RegisterAddress"] = "0003"; // in HEX
  $Befehl["RegisterCount"] = "0004";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["Spannung1"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
  $aktuelleDaten["PV"]["Spannung2"] = (hexdec(substr($rc["data"], 4, 4)) / 10);
  $aktuelleDaten["PV"]["Strom1"] = (hexdec(substr($rc["data"], 8, 4)) / 10);
  $aktuelleDaten["PV"]["Strom2"] = (hexdec(substr($rc["data"], 12, 4)) / 10);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["PV"]["Spannung1"] = 0;
    $aktuelleDaten["PV"]["Strom1"] = 0;
    $aktuelleDaten["PV"]["Spannung2"] = 0;
    $aktuelleDaten["PV"]["Strom2"] = 0;
  }

  $Befehl["RegisterAddress"] = "002A"; // in HEX
  $Befehl["RegisterCount"] = "0010";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["Spannung3"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
  $aktuelleDaten["PV"]["Strom3"] = (hexdec(substr($rc["data"], 4, 4)) / 10);
  $aktuelleDaten["PV"]["Leistung3"] = (hexdec(substr($rc["data"], 8, 4)));

  $aktuelleDaten["PV"]["Spannung4"] = (hexdec(substr($rc["data"], 16, 4)) / 10);
  $aktuelleDaten["PV"]["Strom4"] = (hexdec(substr($rc["data"], 20, 4)) / 10);
  $aktuelleDaten["PV"]["Leistung4"] = (hexdec(substr($rc["data"], 24, 4)));

  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["PV"]["Spannung3"] = 0;
    $aktuelleDaten["PV"]["Strom3"] = 0;
    $aktuelleDaten["PV"]["Leistung3"] = 0;
    $aktuelleDaten["PV"]["Strom4"] = 0;
    $aktuelleDaten["PV"]["Spannung4"] = 0;
    $aktuelleDaten["PV"]["Strom4"] = 0;
    $aktuelleDaten["PV"]["Leistung4"] = 0;
  }




  $Befehl["RegisterAddress"] = "0008"; // in HEX
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Temperatur"] = hexdec(substr($rc["data"], 0, 4));
  $aktuelleDaten["Service"]["Mode"] = hexdec(substr($rc["data"], 4, 4));
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Service"]["Temperatur"] = 0;
    $aktuelleDaten["Service"]["Mode"] = 0;
  }

  $Befehl["RegisterAddress"] = "0009"; // in HEX
  $Befehl["RegisterCount"] = "0001";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["Status"] = hexdec($rc["data"]);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Batterie"]["Status"] = 0;
  }

  $Befehl["RegisterAddress"] = "000A"; // in HEX
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["PV"]["Leistung1"] = hexdec(substr($rc["data"], 0, 4));
  $aktuelleDaten["PV"]["Leistung2"] = hexdec(substr($rc["data"], 4, 4));
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["PV"]["Leistung1"] = 0;
    $aktuelleDaten["PV"]["Leistung2"] = 0;
  }


  $Befehl["RegisterAddress"] = "0014"; // in HEX
  $Befehl["RegisterCount"] = "0020";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  // $funktionen->log_schreiben("RC: ".$rc["data"], "   ", 5);
  $aktuelleDaten["Batterie"]["Batterie_Spannung1"] = (hexdec(substr($rc["data"], 0, 4)) / 10);
  $aktuelleDaten["Batterie"]["Batterie_Strom1"] = ($funktionen->hexdecs(substr($rc["data"], 4, 4)) / 10);
  $aktuelleDaten["Batterie"]["Batterie_Ladung1"] = $funktionen->hexdecs(substr($rc["data"], 8, 4));
  $aktuelleDaten["Batterie"]["Batterie_Status1"] = hexdec(substr($rc["data"], 12, 4));
  $aktuelleDaten["Batterie"]["Batterie_Temperatur"] = hexdec(substr($rc["data"], 16, 4));
  $aktuelleDaten["Batterie"]["BDCStatus"] = hexdec(substr($rc["data"], 20, 4));
  $aktuelleDaten["Batterie"]["GridStatus"] = hexdec(substr($rc["data"], 24, 4));
  $aktuelleDaten["Service"]["Anz_MPPT"] = hexdec(substr($rc["data"], 28, 4));
  $aktuelleDaten["Batterie"]["Batterie_SOC"] = hexdec(substr($rc["data"], 32, 4));   // Hex 1C
  $aktuelleDaten["Summen"]["OutputEnergy_Charge"] = (hexdec(substr($rc["data"], 40, 4) . substr($rc["data"], 36, 4)) * 100); // Hex 1E
  $aktuelleDaten["Summen"]["OutputEnergy_Charge_today"] = (hexdec(substr($rc["data"], 48, 4)) * 100);                        // Hex 20
  $aktuelleDaten["Summen"]["InputEnergy_Charge"] = (hexdec(substr($rc["data"], 56, 4) . substr($rc["data"], 52, 4)) * 100);  // Hex 22
  $aktuelleDaten["Summen"]["InputEnergy_Charge_today"] = (hexdec(substr($rc["data"], 60, 4)) * 100);                         // Hex 23
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Batterie"]["Batterie_Spannung1"] = 0;
    $aktuelleDaten["Batterie"]["Batterie_Strom1"] = 0;
    $aktuelleDaten["Batterie"]["Batterie_Ladung1"] = 0;
    $aktuelleDaten["Batterie"]["Batterie_Status1"] = 0;
    $aktuelleDaten["Batterie"]["Batterie_Temperatur"] = 0;
    $aktuelleDaten["Batterie"]["Batterie_SOC"] = 0;
    $aktuelleDaten["Summen"]["OutputEnergy_Charge"] = 0;
    $aktuelleDaten["Summen"]["OutputEnergy_Charge_today"] = 0;
    $aktuelleDaten["Summen"]["InputEnergy_Charge"] = 0;
    $aktuelleDaten["Summen"]["InputEnergy_Charge_today"] = 0;
  }



  $Befehl["RegisterAddress"] = "0040"; // in HEX
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Service"]["Fehler1"] = hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4));
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Service"]["Fehler1"] = 0;
  }

  $Befehl["RegisterAddress"] = "0046"; // in HEX
  $Befehl["RegisterCount"] = "0006";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["AC"]["Bezug_Einspeisung"] = $funktionen->hexdecs(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4));
  $aktuelleDaten["Summen"]["EinspeisungGesamt"] = (hexdec(substr($rc["data"], 12, 4) . substr($rc["data"], 8, 4)) * 10);
  $aktuelleDaten["Summen"]["BezugGesamt"] = (hexdec(substr($rc["data"], 20, 4) . substr($rc["data"], 16, 4)) * 10);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["AC"]["Bezug_Einspeisung"] = 0;
    $aktuelleDaten["Summen"]["EinspeisungGesamt"] = 0;
    $aktuelleDaten["Summen"]["BezugGesamt"] = 0;
  }

  $Befehl["RegisterAddress"] = "0050"; // in HEX
  $Befehl["RegisterCount"] = "0004";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["EinspeisungHeute"] = (hexdec(substr($rc["data"], 0, 4)) * 100);
  $aktuelleDaten["Summen"]["AC_LeistungGesamt"] = (hexdec(substr($rc["data"], 12, 4) . substr($rc["data"], 8, 4)) * 100);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Summen"]["EinspeisungHeute"] = 0;
    $aktuelleDaten["Summen"]["AC_LeistungGesamt"] = 0;
  }

  $Befehl["RegisterAddress"] = "0088"; // in HEX
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Laufzeit_Gesamt"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) / 10);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Summen"]["Laufzeit_Gesamt"] = 0;
  }

  $Befehl["RegisterAddress"] = "0091"; // in HEX
  $Befehl["RegisterCount"] = "0006";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["EchargeToday"] = (hexdec(substr($rc["data"], 0, 4)) * 100);
  $aktuelleDaten["Summen"]["EchargeTotal"] = (hexdec(substr($rc["data"], 8, 4) . substr($rc["data"], 4, 4)) * 10);
  $aktuelleDaten["Summen"]["SolarEnergyTotal"] = (hexdec(substr($rc["data"], 16, 4) . substr($rc["data"], 12, 4)) * 10);
  $aktuelleDaten["Summen"]["SolarEnergyToday"] = (hexdec(substr($rc["data"], 20, 4)) * 100);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Summen"]["EchargeToday"] = 0;
    $aktuelleDaten["Summen"]["EchargeTotal"] = 0;
    $aktuelleDaten["Summen"]["SolarEnergyTotal"] = 0;
    $aktuelleDaten["Summen"]["SolarEnergyToday"] = 0;
  }

  $Befehl["RegisterAddress"] = "0114"; // in HEX
  $Befehl["RegisterCount"] = "0006";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Batterie"]["Charge_Discharge_Power"] = $funktionen->hexdecs(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4));
  $aktuelleDaten["Batterie"]["ChargeableElectricCapacity"] = hexdec(substr($rc["data"], 12, 4) . substr($rc["data"], 8, 4));
  $aktuelleDaten["Batterie"]["DischargeableElectricCapacity"] = hexdec(substr($rc["data"], 20, 4) . substr($rc["data"], 16, 4));
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Batterie"]["Charge_Discharge_Power"] = 0;
    $aktuelleDaten["Batterie"]["ChargeableElectricCapacity"] = 0;
    $aktuelleDaten["Batterie"]["DischargeableElectricCapacity"] = 0;
  }

  $Befehl["RegisterAddress"] = "01FA"; // in HEX
  $Befehl["RegisterCount"] = "0002";
  $rc = $funktionen->phocos_pv18_auslesen($USB1, $Befehl);
  $aktuelleDaten["Summen"]["Batterie_Leistung_Gesamt"] = (hexdec(substr($rc["data"], 4, 4) . substr($rc["data"], 0, 4)) / 10);
  if ($rc["ok"] == 0) {
    $funktionen->log_schreiben("Fehler beim Auslesen.", "   ", 5);
    $aktuelleDaten["Summen"]["Batterie_Leistung_Gesamt"] = 0;
  }

  /****************************************************************************
  //  ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN      ENDE REGLER AUSLESEN
   ****************************************************************************/

  $aktuelleDaten["PV"]["Leistung"] = $aktuelleDaten["PV"]["Leistung1"] + $aktuelleDaten["PV"]["Leistung2"] + $aktuelleDaten["PV"]["Leistung3"] + $aktuelleDaten["PV"]["Leistung4"];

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
  $aktuelleDaten["Info"]["Produkt.Text"] = $aktuelleDaten["Service"]["Firmenname.Text"];
  $aktuelleDaten["Info"]["zentralerTimestamp"] = ($aktuelleDaten["Info"]["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2024.30") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/solax_wr_math.php")) {
    include 'solax_wr_math.php'; // Falls etwas neu berechnet werden muss.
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
  //  Der Regler hat keine interne Uhr! Deshalb werden die Daten vom Raspberry benutzt.
  $aktuelleDaten["Statistik"]["Timestamp"] = time();
  $aktuelleDaten["Statistik"]["Monat"] = date("n");
  $aktuelleDaten["Statistik"]["Woche"] = date("W");
  $aktuelleDaten["Statistik"]["Wochentag.Text"] = strftime("%A", time());
  $aktuelleDaten["Info"]["Datum.Text"] = date("d.m.Y");
  $aktuelleDaten["Statistik"]["Uhrzeit.Text"] = date("H:i:s");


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

if (isset($aktuelleDaten["Service"]["Seriennummer.Text"])) {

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

/**********/
Ausgang:
/**********/

if (is_resource($USB1)) {
  fclose($USB1);
}

$funktionen->log_schreiben("----------------------   Stop   solax_wr.php   --------------------- ", "|--", 6);

return;

?>