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
//  Es dient dem Auslesen des Wechselrichters KACO über MODBUS TCP
//  Das Auslesen wird hier mit einer Schleife durchgeführt. Wie oft die Daten
//  ausgelesen und gespeichert werden steht in der user.config.php
//
//  S/N    Familie              Typ       Modbus Protokoll
//  ---    -------------------- --------  ------------------------------------
//
 ***************************************************************************/
// Wartezeit für das Lesen der MODBUS Daten.
$Timebase = 50000; // Kann in der config noch angepasst werden.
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
$Tracelevel = 7; //  1 bis 10  10 = Debug
$Version = "";
$RemoteDaten = true;
$Start = time(); // Timestamp festhalten
$Dateidatum = date("d.m.Y", filemtime(__FILE__));
$funktionen->log_schreiben("------- [106] -------   Start  kaco_neu.php   ----- [".$Dateidatum."] -- ", "|--", 6);
$funktionen->log_schreiben("Zentraler Timestamp: " . $zentralerTimestamp, "   ", 8);
$aktuelleDaten = array();
$aktuelleDaten["zentralerTimestamp"] = $zentralerTimestamp;
$aktuelleDaten["KeineSonne"] = false;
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

/*****************************************************************************
//  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
//  pro Tag zu speichern.
//  Achtung! Dieser Wert wird jeden Tag um Mitternacht auf 0 gesetzt.
//
*****************************************************************************/
$StatusFile = $Pfad."/database/".$GeraeteNummer.".WhProTag.txt";
if (file_exists($StatusFile)) {
  /***************************************************************************
  //  Daten einlesen ...
  ***************************************************************************/
  $aktuelleDaten["Summen"]["Wh_Heute"] = file_get_contents($StatusFile);
  $aktuelleDaten["Summen"]["Wh_Heute"] = round($aktuelleDaten["Summen"]["Wh_Heute"],2);
  $funktionen->log_schreiben("Wh_Heute: ".$aktuelleDaten["Summen"]["Wh_Heute"],"   ",8);
  if (empty($aktuelleDaten["Summen"]["Wh_Heute"])){
      $aktuelleDaten["Summen"]["Wh_Heute"] = 0;
  }
  if (date("H:i") == "00:00" or date("H:i") == "00:01") {   // Jede Nacht 0 Uhr
    $aktuelleDaten["Summen"]["Wh_Heute"] = 0;       //  Tageszähler löschen
    $rc = file_put_contents($StatusFile,"0");
    $funktionen->log_schreiben("Wh_Heute gelöscht.","    ",5);
  }
}
else {
  $aktuelleDaten["Summen"]["Wh_Heute"] = 0;
  /***************************************************************************
  //  Inhalt der Status Datei anlegen.
  ***************************************************************************/
  $rc = file_put_contents($StatusFile,"0");
  if ($rc === false) {
    $funktionen->log_schreiben("Konnte die Datei kwhProTag_ax.txt nicht anlegen.","   ",5);
  }
}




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

$COM1 = fsockopen($WR_IP, $WR_Port, $errno, $errstr, 5);   // 5 = Timeout in Sekunden
if (!is_resource($COM1)) {
  $funktionen->log_schreiben("Kein Kontakt zum Wechselrichter ".$WR_IP."  Port: ".$WR_Port,"XX ",3);
  $funktionen->log_schreiben("Exit.... ","XX ",9);
  goto Ausgang;
}

$i = 1;
do {
  $funktionen->log_schreiben("Die Daten werden ausgelesen...", "+  ", 9);
  $funktionen->log_schreiben("Timer Wert. [ normal = 200000 µsec ]: " . $Timebase, "   ", 7);

  /****************************************************************************
  //  Ab hier wird der Regler ausgelesen.
  //  verschiedene Modelle
  ****************************************************************************/
  $GeraeteAdresse = $WR_ID;          // In HEX
  $RegisterAdresse = str_pad("40002", 4, "0", STR_PAD_LEFT);
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0042";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  $aktuelleDaten["Info"]["Datum.Text"] = date("d.m.Y");
  $aktuelleDaten["Info"]["ModellID"] = hexdec(substr($Ergebnis["Wert"], 0, 4));
  $aktuelleDaten["Info"]["Produkt.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 8, 64));
  $aktuelleDaten["Service"]["Modell.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 72, 64));
  $aktuelleDaten["Service"]["SW_Version.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 168, 32));
  $aktuelleDaten["Service"]["Seriennummer.Text"] = $funktionen->hex2string(substr($Ergebnis["Wert"], 200, 64));
  $funktionen->log_schreiben("Seriennummer: " . $aktuelleDaten["Service"]["Seriennummer.Text"], "   ", 7);


  $RegisterAdresse = str_pad("40070", 4, "0", STR_PAD_LEFT);
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0032";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }
  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],24, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],24, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],24, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],24, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["AC"]["Strom"] = hexdec(substr($Ergebnis["Wert"], 8, 4)) * $SF;
  $aktuelleDaten["AC"]["Strom_R"] = hexdec(substr($Ergebnis["Wert"],12, 4)) * $SF;
  $aktuelleDaten["AC"]["Strom_S"] = (hexdec(substr($Ergebnis["Wert"],16, 4)) * $SF);
  $aktuelleDaten["AC"]["Strom_T"] = (hexdec(substr($Ergebnis["Wert"],20, 4)) * $SF);

  // 28
  // 32
  // 36
  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],52, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],52, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],52, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],52, 4)) == -2 ) {
    $SF = 0.01;
  }

  $aktuelleDaten["AC"]["Spannung_R"] = hexdec(substr($Ergebnis["Wert"],40, 4)) * $SF;
  $aktuelleDaten["AC"]["Spannung_S"] = hexdec(substr($Ergebnis["Wert"],44, 4)) * $SF;
  $aktuelleDaten["AC"]["Spannung_T"] = hexdec(substr($Ergebnis["Wert"],48, 4)) * $SF;

  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],60, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],60, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],60, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],60, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],60, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["AC"]["Leistung"] = hexdec(substr($Ergebnis["Wert"],56, 4)) * $SF;

  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],68, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],68, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],68, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],68, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],68, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["AC"]["Frequenz"] = hexdec(substr($Ergebnis["Wert"],64, 4)) * $SF;


  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],76, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],76, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],76, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],76, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],76, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["AC"]["Scheinleistung"] = hexdec(substr($Ergebnis["Wert"],72, 4)) * $SF;

  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],84, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],84, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],84, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],84, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],84, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["AC"]["Blindleistung"] = hexdec(substr($Ergebnis["Wert"],80, 4)) * $SF;
  // 88
  // 92
  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],104, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],104, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],104, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],104, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],104, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["Summen"]["Wh_Gesamt"] = hexdec(substr($Ergebnis["Wert"],96, 8)) * $SF;


  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],148, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],148, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],148, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],148, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],148, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["Service"]["Temperatur"] = hexdec(substr($Ergebnis["Wert"],132, 4)) * $SF;


  $RegisterAdresse = str_pad("40208", 4, "0", STR_PAD_LEFT);
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0030";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],8, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],8, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],8, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],8, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],8, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["PV"]["Modul1_Strom"] = hexdec(substr($Ergebnis["Wert"],76, 4)) * $SF;
  $aktuelleDaten["PV"]["Modul2_Strom"] = hexdec(substr($Ergebnis["Wert"],156, 4)) * $SF;
  $aktuelleDaten["PV"]["Strom"] = ($aktuelleDaten["PV"]["Modul1_Strom"] +  $aktuelleDaten["PV"]["Modul2_Strom"]);

  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],12, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],12, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],12, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],12, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],12, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["PV"]["Modul1_Spannung"] = hexdec(substr($Ergebnis["Wert"],80, 4)) * $SF;
  $aktuelleDaten["PV"]["Modul2_Spannung"] = hexdec(substr($Ergebnis["Wert"],160, 4)) * $SF;
  $aktuelleDaten["PV"]["Spannung"] = hexdec(substr($Ergebnis["Wert"],80, 4)) * $SF;


  if ( $funktionen->hexdecs(substr($Ergebnis["Wert"],16, 4)) == 2 ) {
    $SF = 100;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],16, 4)) == 1 ) {
    $SF = 10;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],16, 4)) == 0 ) {
    $SF = 0;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],16, 4)) == -1 ) {
    $SF = 0.1;
  } elseif ( $funktionen->hexdecs(substr($Ergebnis["Wert"],16, 4)) == -2 ) {
    $SF = 0.01;
  }
  $aktuelleDaten["PV"]["Modul1_Leistung"] = hexdec(substr($Ergebnis["Wert"],84, 4)) * $SF;
  $aktuelleDaten["PV"]["Modul2_Leistung"] = hexdec(substr($Ergebnis["Wert"],164, 4)) * $SF;

  $aktuelleDaten["PV"]["Leistung"] = ( $aktuelleDaten["PV"]["Modul1_Leistung"] + $aktuelleDaten["PV"]["Modul2_Leistung"]);


  $RegisterAdresse = str_pad("40258", 4, "0", STR_PAD_LEFT);
  $FunktionsCode = "03";             // in HEX
  $RegisterAnzahl = "0030";          // in HEX
  $DatenTyp = "Hex";                 // in Hex
  $Ergebnis = $funktionen->modbus_tcp_lesen( $COM1, $GeraeteAdresse, $FunktionsCode, $RegisterAdresse, $RegisterAnzahl, $DatenTyp, $Timebase );
  if ($Ergebnis === false) {
    $funktionen->log_schreiben("Wert existiert nicht oder kann nicht ausgelesen werden ... Exit.... ","!! ",5);
    goto Ausgang;
  }

  $aktuelleDaten["Service"]["AC_Type"] = hexdec(substr($Ergebnis["Wert"],8, 4));
  $aktuelleDaten["Service"]["OperatingState"] = hexdec(substr($Ergebnis["Wert"],12, 4));
  $aktuelleDaten["Service"]["Status"] = hexdec(substr($Ergebnis["Wert"],16, 4));
  $aktuelleDaten["Service"]["InverterState"] = hexdec(substr($Ergebnis["Wert"],16, 4));
  $aktuelleDaten["Service"]["GridConnectionState"] = hexdec(substr($Ergebnis["Wert"],20, 4));
  $aktuelleDaten["Service"]["Alarm.Text"] = substr($Ergebnis["Wert"],24, 8);



  // $funktionen->log_schreiben(print_r($Ergebnis,1),"   ",5);
  // $funktionen->log_schreiben("==> ".substr($Ergebnis["Wert"],0),"   ",5);
  // $funktionen->log_schreiben("==> ".substr($Ergebnis["Wert"],120),"   ",5);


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

    if (date("Y.W") <= "2024.33") {
        // Woche 5
        $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 5);
    } else {
        $funktionen->log_schreiben(print_r($aktuelleDaten, 1), "   ", 8);
    }

    /****************************************************************************
    //  User PHP Script, falls gewünscht oder nötig
     ****************************************************************************/
    if (file_exists("/var/www/html/sofarsolar_math.php")) {
        include 'sofarsolar_math.php'; // Falls etwas neu berechnet werden muss.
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
if (isset($aktuelleDaten["Service"])) {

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

/*****************************************************************************
//  Die Status Datei wird dazu benutzt, um die Leistung des Reglers
//  pro Tag zu speichern.
//  Achtung! Dieser Wert wird jeden Tag um Mitternacht auf 0 gesetzt.
//  Leistung in Watt / 60 Minuten, da 60 mal in der Stunde addiert wird.
*****************************************************************************/
if (file_exists($StatusFile) and isset($aktuelleDaten["PV"]["Leistung"])) {
  /***************************************************************************
  //  Daten einlesen ...   ( Watt * Stunden ) pro Tag = Wh
  ***************************************************************************/
  $whProTag = file_get_contents($StatusFile);
  // aktuellen Wert in die Datei schreiben:
  $whProTag = ($whProTag + ($aktuelleDaten["PV"]["Leistung"]/60));
  $rc = file_put_contents($StatusFile,$whProTag);
  $funktionen->log_schreiben("Solarleistung: ".$aktuelleDaten["PV"]["Leistung"]." Watt -  Wh_Heute: ".round($whProTag,2),"   ",5);
}

/**********/
Ausgang:
/**********/

if (is_resource($COM1)) {
  fclose($COM1);
}

$funktionen->log_schreiben("----------------------   Stop   kaco_neu.php   --------------------- ", "|--", 6);
return;
?>