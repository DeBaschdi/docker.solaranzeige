#!/usr/bin/php
<?php

/******************************************************************************
//  Mehrere Regler / Wechselrichter / BMS auslesen.
//  Für jedes Gerät muss es eine eigene user.config.php geben, die mit
//  1 bis 6 durchnummerriert sein müssen.
//  Beispiel: 1.user.config.php und 2.user.config.php usw.
//  Weitere informationen im PDF Dokument "Multi_Regler_Installation.pdf"
******************************************************************************/
$path_parts = pathinfo( $argv[0] );
$Pfad = $path_parts['dirname'];
$mra_Start = time( ); // Timestamp festhalten
$zentralerTimestamp = time( );
date_default_timezone_set('Europe/Berlin');
setlocale( LC_TIME, "de_DE.utf8" );
if (is_file( $Pfad."/1.user.config.php" )) {
  require ($Pfad."/1.user.config.php");
}
else {
  log_schreiben( "Es ist keine '1.user.config.php' vorhanden.", "!! ", 6 );
  log_schreiben( "Fehler! Ende...", "!! ", 6 );
  exit;
}
if (is_file( "/sys/firmware/devicetree/base/model" )) {
  //  Auf welcher Platine läuft die Software?
  $Platine = trim(file_get_contents( "/sys/firmware/devicetree/base/model" ));
}
else {
  $Platine = "unbekannt";
}


/****************************************************************************
//  Erst einmal prüfen ob der Script schon läuft
//  Der PHP Script darf nur einmal laufen, da sonst der COM Port besetzt ist.
****************************************************************************/
$runningScript = $_SERVER['SCRIPT_NAME'];
// echo "Scriptname: ".$runningScript;
if (!empty($runningScript)) {
  // Pruefe wie oft das Hauptscript schon laeuft
  // Es werden auch die Parameter berücksichtigt.
  $output = shell_exec( "ps ax | grep {$runningScript} | grep -v grep | grep -v bash | grep -v bin/sh| wc -l" );
  // Ergebnis groesser 1: Script laeuft bereits
  // 1 wird immer geliefert, da das Script sich selbst auch sieht
  // echo "Info: Anzahl PHP Scripte laufen: ".trim($output);
  if ((int) $output > 1) {
    log_schreiben( "Zu viele PHP Scripte: ".basename( $argv[0] ), "   ", 6 );
    log_schreiben( "|---> Stop  PHP Script: ".basename( $argv[0] )." **************", "!! ", 6 );
    exit;
  }
}
log_schreiben( "Multi Regler Auslesen [Start].", "   ", 6 );
$BenutzerArray = array();
$shell_befehl = "vcgencmd measure_temp | egrep -o '[0-9]*\.[0-9]*'";
$RaspiTemp = shell_exec( $shell_befehl );
$shell_befehl = "df -l -BG --output=avail / | sed -e 1d";
$FreierSpeicher = shell_exec( $shell_befehl );
if ((int) substr( trim( $FreierSpeicher ), 0, - 1 ) < 4) {
  // Minimum von 4 GB freier speicher muss zur Verfügung stehen.
  log_schreiben( substr( trim( $FreierSpeicher ), 0, - 1 )." GB freier Speicher steht auf der SD-Karte / USB Stick zur Verfügung.", "!! ", 2 );
  log_schreiben( "Das ist zu wenig! Ist der gesamte Speicherplatz freigegeben? Bitte prüfen!", "!! ", 2 );
}

/********/    
for ($mra_i = 1; $mra_i < 7; $mra_i++) {
  if (is_file( $Pfad."/".$mra_i.".user.config.php" )) {
    require ($Pfad."/".$mra_i.".user.config.php");
    log_schreiben( "Verarbeitung von: '".$mra_i.".user.config.php'   Regler: ".$Regler, "   ", 1 );
    $USBRegler = $USBDevice;
    switch ($Regler) {

      case 1:
        // Victron energy Regler  Serie BlueSolar
        require ($Pfad."/ivt_solarregler.php");
        break;

      case 2:
        // Tracer Serie
        require ($Pfad."/steca_solarregler.php");
        break;

      case 3:
        // Tracer Serie
        require ($Pfad."/tracer_regler.php");
        // goto tracer;
        break;

      case 4:
        // Victron energy Regler  Serie BlueSolar
        require ($Pfad."/victron_solarregler.php");
        break;

      case 5:
        // Micro-Wechselrichter  INV250-45
        require ($Pfad."/aec_wechselrichter.php");
        break;

      case 6:
        // Victron energy Batteriemonitore BMV 7xx
        require ($Pfad."/bmv_serie.php");
        break;

      case 7:
        // Steca Solarix PLI 5000 Wechselrichter & Regler
        require ($Pfad."/ax_wechselrichter.php");
        break;

      case 8:
        // InfiniSolar V Serie Wechselrichter
        require ($Pfad."/infini_v_serie.php");
        break;

      case 9:
        // MPPSolar MPI 10kW Hybrid 3 Phasen
        require ($Pfad."/mpi_3phasen_serie.php");
        break;

      case 10:
        // SolarMax S-Serien
        require ($Pfad."/solarmax_s_serie.php");
        break;

      case 11:
        // Phoenix Wechselrichter von Victron
        require ($Pfad."/phoenix_victron.php");
        break;

      case 12:
        // Fronius Symo Serie
        require ($Pfad."/fronius_symo_serie.php");
        break;

      case 13:
        // Joulie-16 BMS von AutarcTech
        require ($Pfad."/joulie_16_bms.php");
        break;

      case 14:
        // Rover von Renogy
        require ($Pfad."/rover_renogy.php");
        break;

      case 15:
        // US2000B von PylonTech
        require ($Pfad."/us2000_bms.php");
        break;

      case 16:
        // SolarEdge Wechselrichter mit MODBUS Zähler
        require ($Pfad."/solaredge_serie.php");
        break;

      case 17:
        // KOSTAL Plenticore Wechselrichter
        require ($Pfad."/kostal_plenticore.php");
        break;

      case 18:
        // S10E von E3/DC Wechselrichter
        require ($Pfad."/e3dc_wechselrichter.php");
        break;

      case 19:
        // eSmart3 Laderegler
        require ($Pfad."/eSmart3.php");
        break;

      case 20:
        // SolarEdge Wechselrichter ohne MODBUS Zähler
        require ($Pfad."/solaredge_ohne.php");
        break;

      case 21:
        // KOSTAL Pico mit USB Anschluss
        require ($Pfad."/kostal_pico.php");
        break;

      case 22:
        // KOSTAL Smart Energy Meter mit MODBUS TCP Anschluss
        require ($Pfad."/kostal_meter.php");
        break;

      case 23:
        // SONOFF POW R2 mit MQTT Anschluss
        require ($Pfad."/sonoff_mqtt.php");
        break;

      case 24:
        // Infini 3KW Hybrid Wechselrichter
        require ($Pfad."/infini_p16.php");
        break;

      case 25:
        // Sonnen Batterie
        require ($Pfad."/sonnen_batterie.php");
        break;

      case 26:
        // MPPSolar 5048 MK und GK
        require ($Pfad."/qpi_p30.php");
        break;

      case 27:
        // SMA Sunny Tripower
        require ($Pfad."/sma_wr.php");
        break;

      case 28:
        // HRDi Marlec Laderegler
        require ($Pfad."/hrdi_laderegler.php");
        break;

      case 29:
        // go-e Charger Wallbox
        require ($Pfad."/go-e_wallbox.php");
        break;

      case 30:
        // Keba Wallbox
        require ($Pfad."/keba_wallbox.php");
        break;

      case 31:
        // Shelly 3EM
        require ($Pfad."/shelly.php");
        break;

      case 32:
        // KACO Wechselrichter
        require ($Pfad."/kaco_wr.php");
        break;

      case 33:
        // Labornetzteil JT-8600
        require ($Pfad."/labornetzteil.php");
        break;

      case 34:
        // SDM630  Smart Meter
        require ($Pfad."/SDM630_meter.php");
        break;

      case 35:
        // Wallbe Wallbox
        require ($Pfad."/wallbe_wallbox.php");
        break;

      case 36:
        // Delta Wechselrichter
        require ($Pfad."/delta_wechselrichter.php");
        break;

      case 37:
        // Simple EVSE Wallbox
        require ($Pfad."/simple_evse.php");
        break;

      case 38:
        // ALPHA ESS Wechselrichter
        require ($Pfad."/alpha_ess.php");
        break;

      case 39:
        // openWB Wallbox
        require ($Pfad."/openWB.php");
        break;

      case 40:
        // Phocos Wechselrichter
        require ($Pfad."/phocos.php");
        break;

      case 41:
        // US3000B von PylonTech
        require ($Pfad."/us3000_bms.php");
        break;

      case 42:
        // PV18 VHM Serie Wechselrichter
        require ($Pfad."/pv18_vhm_serie.php");
        break;

      case 43:
        // Senec Stromspeicher
        require ($Pfad."/senec.php");
        break;

      case 44:
        // Webasto Wallbox
        require ($Pfad."/webasto_wb.php");
        break;

      case 45:
        // Phocos Any-Grid
        require ($Pfad."/phocos_any_grid.php");
        break;

      case 46:
        // Huawei Wechselrichter
        require ($Pfad."/huawei.php");
        break;

      case 47:
        // Phoenix Contact Wallbox
        require ($Pfad."/phoenix_wb.php");
        break;

      case 48:
        // Growatt Wechselrichter
        require ($Pfad."/growatt.php");
        break;

      case 49:
        // Huawei SmartLogger
        require ($Pfad."/huawei_SL.php");
        break;

      case 50:
        // SDM230 1 Phasen Zähler
        require ($Pfad."/SDM230_meter.php");
        break;

      case 51:
        // Siemens PAC2200 3 Phasen Zähler
        require ($Pfad."/pac2200_meter.php");
        break;

      case 52:
        // Goodwe Wechselrichter
        require ($Pfad."/goodwe_wr.php");
        break;

      case 53:
        // Solarlog Pro 380 -Mod
        require ($Pfad."/solarlog380pro.php");
        break;

      case 54:
        // SMA Energy Meter 2.0
        require ($Pfad."/sma_energy.php");
        break;

      case 55:
        // Studer xtender Wechselrichter
        require ($Pfad."/studer_wr.php");
        break;

      case 56:
        // Huawei M1 Modelle
        require ($Pfad."/huawei_M1.php");
        break;

      case 57:
        // Daly BMS China
        require ($Pfad."/daly_bms.php");
        break;

      case 58:
        // SolarEdge Ertragszaehler
        require ($Pfad."/solaredge_smartmeter.php");
        break;

      case 59:
        // EASUN POWER Wechselrichter
        require ($Pfad."/easun_p30.php");
        break;

      case 60:
        // Hardy Barth Wallbox
        require ($Pfad."/hardy_barth.php");
        break;

      case 61:
        // SMARTPI Zähler
        require ($Pfad."/smartpi.php");
        break;

      case 62:
        // Huawei Wechselrichter mit SDongle
        require ($Pfad."/huawei_LAN.php");
        break;

      case 63:
        // cFos Wallbox
        require ($Pfad."/cFos_wb.php");
        break;

      case 64:
        // Goodwe Wechselrichter ET Serie
        require ($Pfad."/goodwe_ET.php");
        break;

      case 65:
        // RCT Wechselrichter
        require ($Pfad."/rct_wr.php");
        break;

      case 66:
        // KOSTAL Piko CI Wechselrichter
        require ($Pfad."/kostal_piko_ci.php");
        break;

      case 67:
        // Goodwe Wechselrichter
        require ($Pfad."/goodwe_wr.php");
        break;

      case 68:
        // Varta Pulse Neo
        require ($Pfad."/varta_pulse.php");
        break;

      case 69:
        // Vestel Wallbox
        require ($Pfad."/vestel_wallbox.php");
        break;

      case 70:
        // Sungrow Wechselrichter
        require ($Pfad."/sungrow.php");
        break;

      case 71:
        // EASUN SMG II Wechselrichter
        require ($Pfad."/easun_smg.php");
        break;

      case 72:
        // HomeMatic Gaszähler
        require ($Pfad."/hm_geraet.php");
        break;

      case 73:
        // SofarSolar Wechselrichter
        require ($Pfad."/sofarsolar_wr.php");
        break;

      case 74:
        // Carlo Gavazzi EM24 Meter
        require ($Pfad."/em24_meter.php");
        break;

      case 75:
        // Hager Meter
        require ($Pfad."/hager_meter.php");
        break;

      case 76:
        // Hoymiles Microwechselrichter
        require ($Pfad."/hoymiles.php");
        break;

      case 77:
        // AX Licom Box von Effekta
        require ($Pfad."/licom-box.php");
        break;

      case 78:
        // Innogy Wallbox
        require ($Pfad."/innogy_wallbox.php");
        break;

      case 79:
        // IAMMETER WEM3080T
        require ($Pfad."/wem3080t.php");
        break;

      case 80:
        // Solax X1 und X3 Modelle
        require ($Pfad."/solax_wr.php");
        break;

      case 81:
        // my-PV THOR
        require ($Pfad."/my-pv-thor.php");
        break;

      case 82:
        // Solis Wechselrichter
        require ($Pfad."/solis_wr.php");
        break;

      case 83:
        // JK-BMS
        require ($Pfad."/JK_bms.php");
        break;

      case 84:
        // SofarSolar Wechselrichter Hybrid mit Batterie
        require ($Pfad."/sofarsolar_wr2.php");
        break;

      case 85:
        // Ökofen Pelletronic
        require ($Pfad."/oekofen.php");
        break;

      case 86:
        // Cerbo GX, CCCGX, Venus OS GX
        require ($Pfad."/venus_gx.php");
        break;

      case 87:
        // SofarSolar Wechselrichter Hybrid mit Batterie
        require ($Pfad."/sofarsolar.php");
        break;

      case 88:
        // Ahoy DTU
        require ($Pfad."/ahoy.php");
        break;

      case 89:
        // OpenDTU
        require ($Pfad."/opendtu.php");
        break;

      case 90:
        // NILAN Wärmepumpe
        require ($Pfad."/nilan_wp.php");
        break;

      case 91:
        // SEPLOS BMS
        require ($Pfad."/seplos_bms.php");
        break;

      case 92:
        // FSP MES BMS
        require ($Pfad."/fsp_mes_bms.php");
        break;

      case 93:
        // Deye Wechselrichter
        require ($Pfad."/deye_wr.php");
        break;

      case 94:
        // WS100 Zähler
        require ($Pfad."/WS100_zaehler.php");
        break;

      case 95:
        // ELWA DC
        require ($Pfad."/elwa_dc.php");
        break;

      case 96:
        // Deye Microwechselrichter
        require ($Pfad."/deye_micro.php");
        break;

      case 97:
        // SDM630 mit LAN
        require ($Pfad."/SDM630_LAN.php");
        break;

      case 98:
        // Alpha ESS mit LAN Anschluss
        require ($Pfad."/alpha_ess_lan.php");
        break;

      case 99:
        // Emlog von Weidmann mit LAN Anschluss
        require ($Pfad."/emlog.php");
        break;

      case 100:
        // ETA Scheitholzkessel
        require ($Pfad."/eta_kessel.php");
        break;

      case 101:
        // Weishaupt Wärmepumpe
        require ($Pfad."/weishaupt_wp.php");
        break;

      case 102:
        // EASUN Power SMX II
        require ($Pfad."/easun_smx.php");
        break;

      case 103:
        // JBD BMS
        require ($Pfad."/jbd_bms.php");
        break;

      case 104:
        // JK BMS mit Modbusschnittstelle
        require ($Pfad."/jk_bms_modbus.php");
        break;

      case 105:
        // POWMr HPM Wechselrichter
        require ($Pfad."/powmr_hpm.php");
        break;

      case 106:
        // Kaco NX3 M2 Wechselrichter
        require ($Pfad."/kaco_neu.php");
        break;

      case 107:
        // Ferolli Wärmepumpe
        require ($Pfad."/ferolli_wp.php");
        break;


      case 108:
        // Growatt alle Modelle
        require ($Pfad."/growatt_neu.php");
        break;

      case 109:
        // Wetterstation Elsner / Eltako
        require ($Pfad."/elsner_ws.php");
        break;

      case 110:
        // Marstek Venus E Speicher
        require ($Pfad."/marstek_wr.php");
        break;

      case 111:
        // Effekta parallel Geräte
        require ($Pfad."/ax_parallel.php");
        break;

      case 112:
        // Solarfocus Wärmepumpe
        require ($Pfad."/solarfocus_wp.php");
        break;

      case 113:
        // ETA Holzkessel
        require ($Pfad."/eta_modbus.php");
        break;

      case 114:
        // Huawei EMMA
        require ($Pfad."/huawei_emma.php");
        break;

      case 115:
        // LG ESS-Home
        require ($Pfad."/lg_ess_wr.php");
        break;

      case 116:
        // Solakon Wechselrichter
        require ($Pfad."/solakon_wr.php");
        break;

      case 117:
        // OpenInverterGateway
        require ($Pfad."/openInverterGw.php");
        break;

      default:

        /*******************************************************************
        //  User PHP Script, falls gewünscht oder nötig
        *******************************************************************/
        if (file_exists( "/var/www/html/user_device.php" )) {
          log_schreiben( "Datei 'user_device.php' gefunden.", "   ", 7 );
          require ($Pfad."/user_device.php"); // Vom Benutzer selber geschriebene Datei.
        }
        else {
          log_schreiben( "Angegebener Regler ungültig. ".$Regler, "   ", 2 );
          log_schreiben("-----------------   Stop  --------------------------------- ","|--",6);
        }
        break;
    }
  }
  if (($mra_Start + 51) <= time( )) { // Läuft die Routine schon mehr als 51 Sekunden?
    log_schreiben( "Multi Regler Auslesen [Stop Timeout].\n", "   ", 6 );
    exit;
  }
  usleep( 600000 );
}
log_schreiben( "Multi Regler Auslesen [Stop].\n", "   ", 6 );
exit;

/**************************************************************************
//  Log Eintrag in die Logdatei schreiben
//  $LogMeldung = Die Meldung ISO Format
//  $Loglevel=5   Loglevel 1-10   10 = Trace
**************************************************************************/
function log_schreiben( $LogMeldung, $Titel = "   ", $Loglevel = 5, $UTF8 = 0 ) {
  Global $Pfad;
  $Tracelevel = 7;
  $LogDateiName = $Pfad."/../log/solaranzeige.log";
  if ($Loglevel <= $Tracelevel) {
    if ($UTF8) {
      $LogMeldung = utf8_encode( $LogMeldung );
    }
    if ($handle = fopen( $LogDateiName, 'a' )) {
      //  Schreibe in die geöffnete Datei.
      //  Bei einem Fehler bis zu 3 mal versuchen.
      for ($i = 1; $i < 4; $i++) {
        $rc = fwrite( $handle, date( "d.m. H:i:s" )." ".substr( $Titel, 0, 3 )."-".$LogMeldung."\n" );
        if ($rc) {
          break;
        }
        sleep( 1 );
      }
      fclose( $handle );
    }
  }
  return true;
}

?>