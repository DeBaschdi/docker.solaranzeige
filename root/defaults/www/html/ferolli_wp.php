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
//  Es dient dem Auslesen der Ferolli Wärmepumpe mit MODBUS RTU
//  Schnittstelle.
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 ***************************************************************************/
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
$Timebase = 100000;
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("--- [Regler 107] ---  Start  ferolli_wp.php  -- ".$Dateidatum."] ---", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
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
$funktionen->log_schreiben("Hardware Version: " . $Platine, "   ", 7);

if (empty($WR_Adresse)) {
  $WR_ID = "01";
} elseif (strlen($WR_Adresse) == 1) {
  $WR_ID = str_pad(dechex($WR_Adresse), 2, "0", STR_PAD_LEFT);
} elseif (strlen($WR_Adresse) == 2) {
  $WR_ID = str_pad(dechex(substr($WR_Adresse, -2)), 2, "0", STR_PAD_LEFT);
} else {
  $WR_ID = dechex($WR_Adresse);
}


$USB1 = $funktionen->openUSB( $USBRegler );
if (!is_resource( $USB1 )) {
  $funktionen->log_schreiben( "USB Port ".$USBRegler." kann nicht geöffnet werden. [1]", "XX ", 7 );
  $funktionen->log_schreiben( "Exit.... ", "XX ", 7 );
  goto Ausgang;
}
$funktionen->log_schreiben( "USB Port: ".$USBRegler, "   ", 7 );


/************************************************************************************
//  Sollen Befehle an die Wärmepumpe gesendet werden?
//  Alle Holding register können geändert werden.
 ************************************************************************************/
// Noch nicht implementiert
/***********************************************************************************/

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  /****************************************************************************
  //  Ab hier wird die Ferolli Wärmepumpe ausgelesen.
  //  und Baugleiche.
   ****************************************************************************/
  /**************************************************************************
  //  MODBUS RTU auslesen
  //  $Befehl["DeviceID"]
  //  $Befehl["BefehlFunctionCode"]
  //  $Befehl["RegisterAddress"]
  //  $Befehl["RegisterCount"]
  //  $Befehl["DatenTyp"]
  //  
  **************************************************************************/
  $Befehl["DeviceID"] = $WR_ID;               // In HEX
  $Befehl["RegisterAddress"] = "0000";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "000f";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $Ergebnis = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($Ergebnis == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Service"]["Status"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 0
  $aktuelleDaten["Service"]["Betriebsart"] = hexdec(substr($Ergebnis["Wert"], 4, 4)); //  RegisterAdresse 1
  $aktuelleDaten["Service"]["VorgabeWassertemperatur"] = hexdec(substr($Ergebnis["Wert"], 10, 2)); //  RegisterAdresse 2
  $aktuelleDaten["Service"]["VorgabeRaumtemperatur"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 3
  $aktuelleDaten["Service"]["VorgabeWassertank"] = hexdec(substr($Ergebnis["Wert"], 16, 4)); //  RegisterAdresse 4
  $aktuelleDaten["Service"]["Funktionseinstellungen"] = substr($Ergebnis["Wert"], 20, 4); 
  $aktuelleDaten["Service"]["Zone1_Wetterkurve"] = hexdec(substr($Ergebnis["Wert"], 26, 2)); 
  $aktuelleDaten["Service"]["Zone2_Wetterkurve"] = hexdec(substr($Ergebnis["Wert"], 24, 2)); 
  $aktuelleDaten["Service"]["Zwangswassererwaermung"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 28, 4)); 
  $aktuelleDaten["Service"]["TBH_Zwang"] = hexdec(substr($Ergebnis["Wert"], 32, 4)); 
  $aktuelleDaten["Service"]["IBH1_Zwang"] = hexdec(substr($Ergebnis["Wert"], 36, 4)); 
  $aktuelleDaten["Service"]["t_SG_Max"] = hexdec(substr($Ergebnis["Wert"], 40, 4)); 
  $aktuelleDaten["Service"]["Zone1_Wassertemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 44, 4)); 
  $aktuelleDaten["Service"]["Zone2_Wassertemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 4)); 

  // $funktionen->log_schreiben(print_r($Ergebnis, 1), "   ", 5);

  $Befehl["RegisterAddress"] = "0064";        // In HEX
  $Befehl["BefehlFunctionCode"] = "03";       // in HEX
  $Befehl["RegisterCount"] = "002e";          // in HEX
  $Befehl["Datentyp"] = "Hex";                // String
  $Ergebnis = $funktionen->modbus_rtu_auslesen($USB1,$Befehl);
  if ($Ergebnis == false) {
    $funktionen->log_schreiben("Falsches Protokoll ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Betrieb"]["Frequenz"] = hexdec(substr($Ergebnis["Wert"], 0, 4)); //  RegisterAdresse 100
  $aktuelleDaten["Betrieb"]["Modus"] = hexdec(substr($Ergebnis["Wert"], 4, 4)); //  RegisterAdresse 101
  $aktuelleDaten["Betrieb"]["Luefter_UMin"] = hexdec(substr($Ergebnis["Wert"], 8, 4)); //  RegisterAdresse 102
  $aktuelleDaten["Betrieb"]["Offenheit_PMV"] = hexdec(substr($Ergebnis["Wert"], 12, 4)); //  RegisterAdresse 103
  $aktuelleDaten["Temperaturen"]["Wasser_Eintritt"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 16, 4)); //  RegisterAdresse 104
  $aktuelleDaten["Temperaturen"]["Wasser_Austritt"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 20, 4)); //  RegisterAdresse 105
  $aktuelleDaten["Temperaturen"]["Kondensator"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 24, 4)); //  RegisterAdresse 106
  $aktuelleDaten["Temperaturen"]["Aussen"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 28, 4)); //  RegisterAdresse 107
  $aktuelleDaten["Temperaturen"]["Kompressor_Auslass"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 32, 4)); //  RegisterAdresse 108
  $aktuelleDaten["Temperaturen"]["Kompressor_Ansaug"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 36, 4)); //  RegisterAdresse 109
  $aktuelleDaten["Temperaturen"]["Wasseraustritt"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 40, 4)); //  RegisterAdresse 110
  $aktuelleDaten["Temperaturen"]["Zone2_Wasservorlauf"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 44, 4)); //  RegisterAdresse 111
  $aktuelleDaten["Temperaturen"]["Kuehlmittel_Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 48, 4)); //  RegisterAdresse 112
  $aktuelleDaten["Temperaturen"]["Kuehlgas_Temperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 52, 4)); //  RegisterAdresse 113
  $aktuelleDaten["Temperaturen"]["Raumtemperatur"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 56, 4)); //  RegisterAdresse 114
  $aktuelleDaten["Temperaturen"]["Wassertank"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 60, 4)); //  RegisterAdresse 115
  $aktuelleDaten["Betrieb"]["Hochdruck_Aussengeraet.Bar"] = hexdec(substr($Ergebnis["Wert"], 64, 4))/100; //  RegisterAdresse 116
  $aktuelleDaten["Betrieb"]["Niederdruck_Aussengeraet.Bar"] = hexdec(substr($Ergebnis["Wert"], 68, 4))/100; //  RegisterAdresse 117
  $aktuelleDaten["Betrieb"]["Betriebsstrom"] = hexdec(substr($Ergebnis["Wert"], 72, 4)); //  RegisterAdresse 118
  $aktuelleDaten["Betrieb"]["Spannung_Aussengeraet"] = hexdec(substr($Ergebnis["Wert"], 76, 4)); //  RegisterAdresse 119
  //  $aktuelleDaten["Betrieb"]["Hydraulikmodulstrom1"] = hexdec(substr($Ergebnis["Wert"], 80, 4)); //  RegisterAdresse 120
  //  $aktuelleDaten["Betrieb"]["Hydraulikmodulstrom2"] = hexdec(substr($Ergebnis["Wert"], 84, 4)); //  RegisterAdresse 121
  $aktuelleDaten["Betrieb"]["Betriebsstunden"] = hexdec(substr($Ergebnis["Wert"], 88, 4)); //  RegisterAdresse 122
  // Register 123
  $aktuelleDaten["Betrieb"]["Stromausfall"] = hexdec(substr($Ergebnis["Wert"], 96, 4)); //  RegisterAdresse 124
  $aktuelleDaten["Betrieb"]["Fehler1"] = hexdec(substr($Ergebnis["Wert"], 100, 4)); //  RegisterAdresse 125
  $aktuelleDaten["Betrieb"]["Fehler2"] = hexdec(substr($Ergebnis["Wert"], 104, 4)); //  RegisterAdresse 126
  $aktuelleDaten["Betrieb"]["Fehler3"] = hexdec(substr($Ergebnis["Wert"], 108, 4)); //  RegisterAdresse 127
  // Register 128
  // Register 129
  $aktuelleDaten["Service"]["HW_Version"] = hexdec(substr($Ergebnis["Wert"], 120, 4)); //  RegisterAdresse 130
  $aktuelleDaten["Service"]["Controler_Version"] = hexdec(substr($Ergebnis["Wert"], 124, 4)); //  RegisterAdresse 131
  $aktuelleDaten["Service"]["Zielfrequenz"] = hexdec(substr($Ergebnis["Wert"], 128, 4)); //  RegisterAdresse 132
  $aktuelleDaten["Service"]["DC_Busstrom"] = hexdec(substr($Ergebnis["Wert"], 132, 4)); //  RegisterAdresse 133
  $aktuelleDaten["Service"]["DC_Busspannung"] = hexdec(substr($Ergebnis["Wert"], 136, 4)); //  RegisterAdresse 134
  $aktuelleDaten["Temperaturen"]["TF_Modul"] = $funktionen->hexdecs(substr($Ergebnis["Wert"], 140, 4)); //  RegisterAdresse 135
  $aktuelleDaten["Service"]["Wetterkurve1"] = hexdec(substr($Ergebnis["Wert"], 144, 4)); //  RegisterAdresse 136
  $aktuelleDaten["Service"]["Wetterkurve2"] = hexdec(substr($Ergebnis["Wert"], 148, 4)); //  RegisterAdresse 137
  $aktuelleDaten["Betrieb"]["Wasserfluss"] = hexdec(substr($Ergebnis["Wert"], 152, 4))/100; //  RegisterAdresse 138
  // Register 139
  $aktuelleDaten["Betrieb"]["Hydraulikleistung"] = hexdec(substr($Ergebnis["Wert"], 160, 4))*10; // in Watt => RegisterAdresse 140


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
  $aktuelleDaten["Info"]["Produkt.Text"] = "Ferolli Wärmepumpe";
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);

  if (date("Y.W") <= "2024.49") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/ferolli_wp_math.php")) {
    include 'ferolli_wp_math.php'; // Falls etwas neu berechnet werden muss.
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
    $Zeitspanne = (2 - (time() - $Start));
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
if (isset($aktuelleDaten["Service"]["Status"])) {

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


/***********/
$funktionen->log_schreiben("--------------------  Stop   ferolli_wp.php   ----------------- ", "|--", 6);
return;
?>

