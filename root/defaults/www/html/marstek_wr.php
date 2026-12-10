#!/usr/bin/php
<?php

/*****************************************************************************
//  Solaranzeige Projekt             Copyright (C) [2015-2023]  [Ulrich Kunz]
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
//  Es dient dem Auslesen des Wechselrichters Marstek Venus E mit MODBUS TCP
//  Dazwischen ist ein Waveshare Adapter Modbus RTU nach Modbus TCP
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//
 *****************************************************************************/
$Timer = 100000; // Siehe Zeile 78 und 88 !!!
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
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$RemoteDaten = true;
$Start = time(); // Timestamp festhalten
$funktionen->log_schreiben( "---- [Regler 110] -----  Start  marstek_wr.php    ---- [".$Dateidatum."] ------ ", "|--", 6 );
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

if ($WR_IP == "0.0.0.0") {
  $funktionen->log_schreiben("WR_ID: " . $WR_ID . " USB: " . $USBRegler, "+  ", 7);
  $USB1 = $funktionen->openUSB($USBRegler);
  $LanAnschluss = false;
  $Timer = 40000; // Milli Sekunden bei USB Anschluss (schneller)
  if (!is_resource($USB1)) {
    $funktionen->log_schreiben("USB Port kann nicht geöffnet werden. [1]", "XX ", 7);
    $funktionen->log_schreiben("Exit.... ", "XX ", 7);
    goto Ausgang;
  }
} else {
  $funktionen->log_schreiben("WR_ID: " . $WR_ID . " WR_IP: " . $WR_IP, "+  ", 7);
  $COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5); // 5 = Timeout in Sekunden
  $LanAnschluss = true;
  $Timer = 200000; // Milli Sekunden bei LAN Anschluss (langsamer)
  if (!is_resource($COM1)) {
    $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter " . $WR_IP . "  Port: " . $WR_Port, "XX ", 3);
    $funktionen->log_schreiben("Exit.... ", "XX ", 9);
    goto Ausgang;
  }
}


/************************************************************************************
//  Sollen Befehle an den Speicher gesendet werden?
//  Alle Holding register können geändert werden.
************************************************************************************/
if (file_exists( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" )) {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' vorhanden----", "|- ", 5 );
  $Inhalt = file_get_contents( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  $Befehle = explode( "\n", trim( $Inhalt ));
  $funktionen->log_schreiben( "Befehle: ".print_r( $Befehle, 1 ), "|- ", 9 );
  for ($i = 0; $i < count( $Befehle ); $i++) {
    if ($i >= 4) {
      //  Es werden nur maximal 5 Befehle pro Datei verarbeitet!
      break;
    }

    /**************************************************************************
    //  In der Datei "befehle.ini.php" müssen alle gültigen Befehle aufgelistet
    //  werden, die man benutzen möchte.
    //  Achtung! Genau darauf achten, dass der Befehl richtig geschrieben wird,
    //  damit das Gerät keinen Schaden nimmt.
    //  QPI ist nur zum Testen ...
    //  Siehe Dokument:  Befehle_senden.pdf
    **************************************************************************/
    if (file_exists( $Pfad."/befehle.ini.php" )) {
      $funktionen->log_schreiben( "Die Befehlsliste 'befehle.ini.php' ist vorhanden----", "|- ", 9 );
      $INI_File = parse_ini_file( $Pfad.'/befehle.ini.php', true );
      $Regler110 = $INI_File["Regler110"];
      $funktionen->log_schreiben( "Befehlsliste: ".print_r( $Regler110, 1 ), "|- ", 10 );
      foreach ($Regler110 as $Template) {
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
    if (strlen( $Befehle[$i] ) > 4) {
      $Teile = explode( "_", $Befehle[$i] );
      $RegWert = str_pad( dechex( $Teile[1] ), 4, "0", STR_PAD_LEFT );
      $Befehl["DeviceID"] = $WR_ID;
      $Befehl["BefehlFunctionCode"] = "10";
      $Befehl["RegisterAddress"] = substr($Teile[0],1);
      $Befehl["RegisterCount"] = "0001";
      $Befehl["Befehl"] = $RegWert;
      $funktionen->log_schreiben( "Befehl: ".print_r( $Befehl, 1 ), "    ", 10 );
      // modbus_tcp_schreiben( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $Befehlsdaten, $Timebase = 600000) {
      // modbus_tcp_schreiben( $COM1, "01"           , "10"          , "1012"          , "0006"         , "40c0000040c0000040c00000");
      $rc = $funktionen->modbus_tcp_schreiben( $COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], $Befehl["Befehl"], $Timer );
      $funktionen->log_schreiben($Befehl["DeviceID"].$Befehl["BefehlFunctionCode"].$Befehl["RegisterAddress"].$Befehl["RegisterCount"].$Befehl["Befehl"], "   ", 7 );
      if ($rc == true) {
        $wert = true;
        $funktionen->log_schreiben( "Befehlsausführung war erfolgreich.", "   ", 7 );
        $funktionen->log_schreiben( "Register ". $Befehl["RegisterAddress"] ." Wert: ".hexdec($Befehl["Befehl"]), "   ", 2 );
      }
      else {
        $Wert = false;
        $funktionen->log_schreiben( "Befehlsausführung war nicht erfolgreich! ", "XX ", 2 );
        $funktionen->log_schreiben( "Register ". $Befehl["RegisterAddress"] ." Wert: ".hexdec($Befehl["Befehl"]), "XX ", 2 );
      }
    }
    else {
      $funktionen->log_schreiben( "Befehl ungültig: ".$Befehle[$i], "    ", 2 );
    }
  }
  $rc = unlink( $Pfad."/../pipe/".$GeraeteNummer.".befehl.steuerung" );
  if ($rc) {
    $funktionen->log_schreiben( "Datei  /pipe/".$GeraeteNummer.".befehl.steuerung  gelöscht.", "    ", 8 );
  }
}
else {
  $funktionen->log_schreiben( "Steuerdatei '".$GeraeteNummer.".befehl.steuerung' nicht vorhanden----", "|- ", 9 );
}


$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);

  if ($LanAnschluss == false) {

    /****************************************************************************
    //  Ab hier wird der Regler per MODBUS RTU ausgelesen.
    //  Mastek Venus Wechselrichter
    //  RS485     RS485     RS485     RS485     RS485     RS485     RS485
    //  RS485     RS485     RS485     RS485     RS485     RS485     RS485
     ****************************************************************************/

  } else {

    /****************************************************************************
    //  Ab hier wird der Wechselrichter per MODBUS TCP ausgelesen.
    //  Mastek Venus Wechselrichter
    //  LAN      LAN      LAN      LAN      LAN      LAN      LAN      LAN     LAN
    //  LAN      LAN      LAN      LAN      LAN      LAN      LAN      LAN     LAN
    //  modbus_tcp_lesen($COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase = 600000)
     ****************************************************************************/
    $Timer = 100000;
    $Befehl["DeviceID"] = $WR_ID;
    $Befehl["BefehlFunctionCode"] = "03";
    $Befehl["RegisterAddress"] = "31100"; // in Dezimal
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    $aktuelleDaten["Info"]["Firmware.Text"] = substr($rc["Wert"], 0, 8);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 797C ", "   ", 5);
      goto Ausgang;
    }

    $Befehl["RegisterAddress"] = "32100"; // in Dezimal
    $Befehl["RegisterCount"] = "0006";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 7D64 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Batterie"]["Spannung"] = hexdec(substr($rc["Wert"], 0, 4))/100;
    $aktuelleDaten["Batterie"]["Strom"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 4))/100;
    $aktuelleDaten["Batterie"]["Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 8));
    $aktuelleDaten["Batterie"]["SOC"] = hexdec(substr($rc["Wert"], 16, 4));
    $aktuelleDaten["Batterie"]["Energie_total"] = hexdec(substr($rc["Wert"], 20, 4));

    // $funktionen->log_schreiben($rc["Wert"], "   ", 5);

    $Befehl["RegisterAddress"] = "32200"; // in Dezimal
    $Befehl["RegisterCount"] = "0005";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 7DC8 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Netz"]["Spannung"] = hexdec(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["Netz"]["Strom"] = hexdec(substr($rc["Wert"], 4, 4))/100;
    $aktuelleDaten["Netz"]["Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 8));
    $aktuelleDaten["Netz"]["Frequenz"] = hexdec(substr($rc["Wert"], 16, 4))/100;



    $Befehl["RegisterAddress"] = "32300"; // in Dezimal
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 7E2C ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["AC"]["Spannung"] = hexdec(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["AC"]["Strom"] = hexdec(substr($rc["Wert"], 4, 4))/100;
    $aktuelleDaten["AC"]["Leistung"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 8));

    $Befehl["RegisterAddress"] = "33000"; // in Dezimal
    $Befehl["RegisterCount"] = "000C";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 80E8 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Summen"]["Ladeenergie_total"] = hexdec(substr($rc["Wert"], 0, 8))*10;
    $aktuelleDaten["Summen"]["Entladeenergie_total"] = hexdec(substr($rc["Wert"], 8, 8))*10;
    $aktuelleDaten["Summen"]["Ladung_heute"] = hexdec(substr($rc["Wert"], 16, 8))*10;
    $aktuelleDaten["Summen"]["Entladung_heute"] = hexdec(substr($rc["Wert"], 24, 8))*10;
    $aktuelleDaten["Summen"]["Ladung_monatlich"] = hexdec(substr($rc["Wert"], 32, 8))*10;
    $aktuelleDaten["Summen"]["Entladung_monatlich"] = hexdec(substr($rc["Wert"], 40, 8))*10;

    $Befehl["RegisterAddress"] = "35000"; // in Dezimal
    $Befehl["RegisterCount"] = "0003";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 80B8 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Service"]["Temperatur"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["Service"]["MOS1_Temperatur"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 4))/10;
    $aktuelleDaten["Service"]["MOS2_Temperatur"] = $funktionen->hexdecs(substr($rc["Wert"], 8, 4))/10;

    $Befehl["RegisterAddress"] = "35010"; // in Dezimal
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 80C2 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Service"]["maxCell"] = $funktionen->hexdecs(substr($rc["Wert"], 0, 4))/10;
    $aktuelleDaten["Service"]["minCell"] = $funktionen->hexdecs(substr($rc["Wert"], 4, 4))/10;

    $Befehl["RegisterAddress"] = "35100"; // in Dezimal
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 80C2 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Service"]["Status"] = hexdec($rc["Wert"]);

    $Befehl["RegisterAddress"] = "36000"; // in Dezimal
    $Befehl["RegisterCount"] = "0002";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 8CA0 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Service"]["Alarm.Text"] = $rc["Wert"];



    $Befehl["RegisterAddress"] = "36100"; // in Dezimal
    $Befehl["RegisterCount"] = "0001";
    $rc = $funktionen->modbus_tcp_lesen($COM1, $Befehl["DeviceID"], $Befehl["BefehlFunctionCode"], $Befehl["RegisterAddress"], $Befehl["RegisterCount"], "Hex", $Timer);
    if ($rc == false) {
      $funktionen->log_schreiben("Der Wechselrichter sendet keine Daten. Register 80C2 ", "   ", 5);
      goto Ausgang;
    }
    $aktuelleDaten["Service"]["Fehler.Text"] = $rc["Wert"];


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

  /****************************************************************************
  //  Die Daten werden für die Speicherung vorbereitet.
   ****************************************************************************/
  $aktuelleDaten["Regler"] = $Regler;
  $aktuelleDaten["Info"]["Objekt.Text"] = $Objekt;
  $aktuelleDaten["zentralerTimestamp"] = ($aktuelleDaten["zentralerTimestamp"] + 10);
  if (date("Y.W") <= "2025.30") {
    // Woche xx
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
  } else {
    $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
  }

  /****************************************************************************
  //  User PHP Script, falls gewünscht oder nötig
   ****************************************************************************/
  if (file_exists("/var/www/html/deye_wr_math.php")) {
    include 'deye_wr_math.php'; // Falls etwas neu berechnet werden muss.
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
    $Zeitspanne = (6 - (time() - $Start));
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
  if ($Wiederholungen <= $i or $i >= 6) {
    $funktionen->log_schreiben("Schleife " . $i . " Ausgang...", "   ", 8);
    break;
  }
  $i++;
} while (($Start + 54) > time());
if (isset($aktuelleDaten["Info"]["Firmware.Text"])) {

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

/*************/
Ausgang:

/*************/
if ($LanAnschluss) {
  if (is_resource($COM1)) {
    fclose($COM1);
  }
} else {
  if (is_resource($USB1)) {
    fclose($USB1);
  }
}
$funktionen->log_schreiben("-----------------------  Stop   marstek_wr.php   ------------------------ ", "|--", 6);
return;
?>