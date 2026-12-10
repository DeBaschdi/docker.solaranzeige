<?php
if (!extension_loaded('Mosquitto')) {
  echo "Mosquitto not loaded";
} else {
  echo "Mosquitto loaded\n";
}

  try {
    $client = new Mosquitto\Client("hausautomation");
    $client->connect("localhost", 1883, 60);
    $count=0;
    $count++;
    echo "OK";
  } catch ( \Exception $e) {
    $erg = 'Exception abgefangen: '. $e->getMessage()."\n";
    echo $erg;
    error_log($erg,3,"/var/www/html_err.log");
    throw $e;
  }

?>
