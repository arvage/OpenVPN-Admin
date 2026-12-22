<?php
// Traffic history: written by traffic-collector.php, read by the admin panel.

const SAMPLE_SECONDS  = 10;
const SAMPLE_KEEP     = 172800; // 10-second detail is kept for two days
const HISTORY_SECONDS = 300;

// Bytes moved since the previous reading of the tunnel counters, or null when
// there is nothing to compare: first reading, long gap, or restarted counters.
function tunnelDelta(?array $prev, ?array $cur): ?array {
  if (!$prev || !$cur) return null;
  $seconds = (int)round($cur['time'] - $prev['time']);
  if ($seconds < 1 || $seconds > 60 || $cur['in'] < $prev['in'] || $cur['out'] < $prev['out']) return null;
  return ['seconds' => $seconds, 'down' => $cur['out'] - $prev['out'], 'up' => $cur['in'] - $prev['in']];
}

// Same per user, from two readings of the OpenVPN status file. Each reading is
// ['time' => int, 'clients' => list]. A user with several connections is summed.
function userDeltas(?array $prev, array $cur): array {
  if (!$prev) return [];
  $seconds = $cur['time'] - $prev['time'];
  if ($seconds < 1 || $seconds > 60) return [];
  $key = function ($c) { return $c['common_name'] . '|' . $c['real_address'] . '|' . $c['connected_since']; };
  $old = [];
  foreach ($prev['clients'] as $c) $old[$key($c)] = $c;

  $users = [];
  foreach ($cur['clients'] as $c) {
    if ($c['common_name'] === 'UNDEF') continue; // still signing in
    $before = $old[$key($c)] ?? null;
    // Counters of a connection opened since the last reading started at zero
    if (!$before && $c['connected_since'] < $prev['time']) continue;
    $name = $c['common_name'];
    $users[$name] = $users[$name] ?? ['seconds' => $seconds, 'down' => 0, 'up' => 0];
    $users[$name]['down'] += max(0, $c['bytes_sent']     - ($before['bytes_sent'] ?? 0));
    $users[$name]['up']   += max(0, $c['bytes_received'] - ($before['bytes_received'] ?? 0));
  }
  return $users;
}

function storeTraffic(PDO $bdd, int $ts, string $user, array $d): void {
  foreach (['traffic_sample' => SAMPLE_SECONDS, 'traffic_history' => HISTORY_SECONDS] as $table => $step) {
    $bdd->prepare("INSERT INTO $table (user_id, ts, seconds, down_bytes, up_bytes) VALUES (?, ?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds), down_bytes = down_bytes + VALUES(down_bytes), up_bytes = up_bytes + VALUES(up_bytes)")
        ->execute([$user, intdiv($ts, $step) * $step, $d['seconds'], $d['down'], $d['up']]);
  }
}

function getHistorySettings(PDO $bdd): array {
  return $bdd->query('SELECT traffic_days, log_days FROM history_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
}

function purgeHistory(PDO $bdd, int $now): void {
  $s      = getHistorySettings($bdd);
  $cutoff = $now - max(1, (int)$s['traffic_days']) * 86400;
  $delete = function (string $sql, int $limit_ts) use ($bdd) {
    $req = $bdd->prepare("$sql LIMIT 10000"); // short locks
    do { $req->execute([$limit_ts]); } while ($req->rowCount() === 10000);
  };
  $delete('DELETE FROM traffic_sample WHERE ts < ?', max($cutoff, $now - SAMPLE_KEEP));
  $delete('DELETE FROM traffic_history WHERE ts < ?', $cutoff);
  $delete('DELETE FROM auth_failure WHERE ts < ?', $cutoff);
  if ((int)$s['log_days'] > 0) {
    $delete('DELETE FROM log WHERE COALESCE(log_end_time, log_start_time) < FROM_UNIXTIME(?)', $now - (int)$s['log_days'] * 86400);
  }
}

function logAuthFailure(PDO $bdd, string $username, string $ip, string $reason): void {
  try {
    $bdd->prepare('INSERT INTO auth_failure (ts, username, client_ip, reason) VALUES (?, ?, ?, ?)')
        ->execute([time(), substr($username, 0, 128), substr($ip, 0, 45), substr($reason, 0, 255)]);
  } catch (Exception $e) {
    // Recording must never decide a sign-in
  }
}

// Average rates between two times, about 100 to 200 points. Times without data
// are left out, so the chart can show them as gaps.
function readTraffic(PDO $bdd, int $from, int $to, string $user): array {
  $fine = $from >= time() - SAMPLE_KEEP && $to - $from <= 6 * 3600;
  $step = $fine ? SAMPLE_SECONDS : HISTORY_SECONDS;
  $bucket = $step;
  foreach ([30, 60, 120, 300, 600, 1800, 3600, 7200, 14400, 43200] as $b) {
    if ($b < $step) continue;
    $bucket = $b;
    if (($to - $from) / $b <= 200) break;
  }
  $req = $bdd->prepare("SELECT FLOOR(ts / $bucket) * $bucket AS t, SUM(down_bytes) * 8 / SUM(seconds) AS down, SUM(up_bytes) * 8 / SUM(seconds) AS up
    FROM " . ($fine ? 'traffic_sample' : 'traffic_history') . " WHERE user_id = ? AND ts >= ? AND ts < ? GROUP BY t ORDER BY t");
  $req->execute([$user, $from, $to]);
  $points = [];
  foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $r) $points[] = ['t' => (int)$r['t'], 'down' => (int)$r['down'], 'up' => (int)$r['up']];
  return ['bucket' => $bucket, 'points' => $points];
}
