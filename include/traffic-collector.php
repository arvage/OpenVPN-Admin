<?php
// Records traffic every 10 seconds and deletes expired history.
// Runs as the openvpn-admin-traffic systemd service, which restarts it on errors.
if (PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/connect.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/history.php';

$tunnel = null;
$status = null;
$purged = 0;

while (true) {
  $ts = time();
  $current = getTunnelCounters();
  $delta   = tunnelDelta($tunnel, $current);
  if ($delta) storeTraffic($bdd, $ts, '', $delta);
  $tunnel = $current;

  clearstatcache();
  $updated = null;
  $clients = parseOpenVPNStatus($updated);
  if ($updated && (!$status || $updated !== $status['time'])) {
    $reading = ['time' => $updated, 'clients' => $clients];
    foreach (userDeltas($status, $reading) as $user => $d) storeTraffic($bdd, $ts, (string)$user, $d);
    $status = $reading;
  }

  if ($ts - $purged >= 3600) {
    purgeHistory($bdd, $ts);
    $purged = $ts;
  }
  sleep(SAMPLE_SECONDS - time() % SAMPLE_SECONDS);
}
