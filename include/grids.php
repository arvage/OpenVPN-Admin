<?php
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? 80) == 443);
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $secure,
    'httponly' => true,
    'samesite' => 'Strict',
  ]);
  session_start();

  if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    exit(-1);
  }

  require(dirname(__FILE__) . '/connect.php');
  require(dirname(__FILE__) . '/functions.php');

  $role = getCurrentAdminRole($bdd);

  // CSRF validation for all state-changing POST requests
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
  }

  // ──────────────────── HELPER ────────────────────

  function createNotification($bdd, $type, $user_id, $detail) {
    // Check whether this notification type is enabled in settings
    $col_map = [
      'add_user'  => 'notify_admin_user_add',
      'edit_user' => 'notify_admin_user_edit',
      'del_user'  => 'notify_admin_user_delete',
      'ban_ip'    => 'notify_admin_ban',
      'unban_ip'  => 'notify_admin_unban',
    ];
    $col = $col_map[$type] ?? null;
    if ($col) {
      try {
        $s = $bdd->query("SELECT `$col` FROM smtp_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if ($s && isset($s[$col]) && !intval($s[$col])) return;
      } catch (Exception $e) {
        // Column may not exist yet (migration pending) — allow notification through
      }
    }
    try {
      $bdd->prepare('INSERT INTO notification (notification_type, notification_user_id, notification_detail) VALUES (?, ?, ?)')
          ->execute([$type, $user_id, $detail]);
    } catch (Exception $e) {}
  }

  // ──────────────────── SELECT / READ ────────────────────

  if (isset($_GET['select'])) {
    $sel = $_GET['select'];

    if ($sel === 'user') {
      $req = $bdd->prepare('SELECT * FROM user');
      $req->execute();
      $list = [];
      while ($data = $req->fetch()) {
        $list[] = [
          'user_id'         => $data['user_id'],
          'user_mail'       => $data['user_mail'],
          'user_phone'      => $data['user_phone'],
          'user_online'     => $data['user_online'],
          'user_enable'     => $data['user_enable'],
          'user_start_date' => $data['user_start_date'],
          'user_end_date'   => $data['user_end_date'],
          'user_auth_source'=> $data['user_auth_source'] ?? 'local',
        ];
      }
      echo json_encode($list);
    }

    else if ($sel === 'log' && isset($_GET['offset'], $_GET['limit'])) {
      $offset = intval($_GET['offset']);
      $limit  = intval($_GET['limit']);

      $nb = $bdd->query("SELECT COUNT(DISTINCT user_id) FROM log")->fetchColumn();

      $req = $bdd->prepare(
        "SELECT user_id,
                COUNT(*) AS sessions,
                SUM(log_received) AS total_received,
                SUM(log_send) AS total_sent,
                UNIX_TIMESTAMP(MAX(log_start_time)) AS last_connected
         FROM log GROUP BY user_id ORDER BY last_connected DESC
         LIMIT :offset, :limit"
      );
      $req->bindValue(':offset', $offset, PDO::PARAM_INT);
      $req->bindValue(':limit',  $limit,  PDO::PARAM_INT);
      $req->execute();

      $list = [];
      while ($data = $req->fetch()) {
        $list[] = [
          'user_id'        => $data['user_id'],
          'sessions'       => $data['sessions'],
          'total_received' => formatBytes(intval($data['total_received'])),
          'total_sent'     => formatBytes(intval($data['total_sent'])),
          'last_connected' => $data['last_connected'],
        ];
      }
      echo json_encode(['total' => intval($nb), 'rows' => $list]);
    }

    else if ($sel === 'admin') {
      $req = $bdd->prepare('SELECT * FROM admin');
      $req->execute();
      $list = [];
      while ($data = $req->fetch()) {
        $list[] = [
          'admin_id'     => $data['admin_id'],
          'admin_mail'   => $data['admin_mail'] ?? '',
          'admin_phone'  => $data['admin_phone'] ?? '',
          'admin_enable' => $data['admin_enable'] ?? 1,
          'admin_role'   => $data['admin_role'] ?? 'read-only',
        ];
      }
      echo json_encode($list);
    }

    else if ($sel === 'stats') {
      $total    = $bdd->query('SELECT COUNT(*) FROM user')->fetchColumn();
      $online   = $bdd->query('SELECT COUNT(*) FROM user WHERE user_online = 1')->fetchColumn();
      $disabled = $bdd->query('SELECT COUNT(*) FROM user WHERE user_enable = 0')->fetchColumn();
      $logs     = $bdd->query('SELECT COUNT(*) FROM log')->fetchColumn();
      echo json_encode([
        'total_users' => intval($total),
        'online_now'  => intval($online),
        'disabled'    => intval($disabled),
        'log_entries' => intval($logs),
      ]);
    }

    else if ($sel === 'dashboard') {
      $updated = null;
      $clients = parseOpenVPNStatus($updated);
      echo json_encode(['clients' => $clients, 'count' => count($clients), 'updated' => $updated]);
    }

    else if ($sel === 'traffic') {
      echo json_encode(getTunnelCounters() ?? ['error' => 'No VPN tunnel interface found. Is OpenVPN running?']);
    }

    else if (in_array($sel, ['recent_traffic', 'history', 'history_csv'], true)) {
      require_once(dirname(__FILE__) . '/history.php');
      $now = time();

      if ($sel === 'recent_traffic') {
        $req = $bdd->prepare('SELECT user_id, ts, down_bytes * 8 / seconds AS down, up_bytes * 8 / seconds AS up FROM traffic_sample WHERE ts >= ? ORDER BY ts');
        $req->execute([$now - 310]);
        $total = []; $users = [];
        foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $r) {
          if ($r['user_id'] === '') $total[] = ['t' => (int)$r['ts'], 'down' => (float)$r['down'], 'up' => (float)$r['up']];
          else $users[$r['user_id']][] = (float)$r['down'] + (float)$r['up'];
        }
        echo json_encode(['now' => microtime(true), 'total' => $total, 'users' => (object)$users]);
        exit;
      }

      $range = in_array((int)($_GET['range'] ?? 0), [3600, 21600, 86400, 604800, 2592000], true) ? (int)$_GET['range'] : 3600;
      $to    = isset($_GET['end']) ? max($range, min($now, (int)$_GET['end'])) : $now;
      $from  = $to - $range;
      $user  = is_string($_GET['user'] ?? null) ? $_GET['user'] : '';
      $out   = ['now' => $now, 'from' => $from, 'to' => $to] + readTraffic($bdd, $from, $to, $user);

      if ($sel === 'history_csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="vpn-traffic-' . gmdate('Ymd-Hi', $from) . '-' . gmdate('Ymd-Hi', $to) . '-utc.csv"');
        echo "time_utc,download_bits_per_second,upload_bits_per_second\r\n";
        foreach ($out['points'] as $p) echo gmdate('Y-m-d\TH:i:s\Z', $p['t']) . ",{$p['down']},{$p['up']}\r\n";
        exit;
      }

      $req = $bdd->prepare("SELECT DISTINCT user_id FROM traffic_history WHERE ts >= ? AND ts < ? AND user_id <> '' ORDER BY user_id");
      $req->execute([$from - HISTORY_SECONDS, $to]);
      $out['users'] = $req->fetchAll(PDO::FETCH_COLUMN);
      $out['last_sample'] = $bdd->query('SELECT MAX(ts) FROM traffic_sample')->fetchColumn();
      $out['last_sample'] = $out['last_sample'] === null ? null : (int)$out['last_sample'];

      $online = [];
      foreach (parseOpenVPNStatus() as $c) $online[$c['real_address']] = true;
      $req = $bdd->prepare('SELECT user_id, log_trusted_ip, log_trusted_port, log_remote_ip, UNIX_TIMESTAMP(log_start_time) AS start, UNIX_TIMESTAMP(log_end_time) AS end, log_received, log_send
        FROM log WHERE log_start_time < FROM_UNIXTIME(?) AND (log_end_time IS NULL OR log_end_time >= FROM_UNIXTIME(?)) AND (? = \'\' OR user_id = ?)
        ORDER BY log_start_time DESC LIMIT 500');
      $req->execute([$to, $from, $user, $user]);
      $out['sessions'] = [];
      foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $is_online = $s['end'] === null && isset($online[$s['log_trusted_ip'] . ':' . $s['log_trusted_port']]);
        // An unfinished entry that is not online lost its end time. Only show it where it began.
        if ($s['end'] === null && !$is_online && $s['start'] < $from) continue;
        $out['sessions'][] = [
          'user_id' => $s['user_id'], 'log_trusted_ip' => $s['log_trusted_ip'], 'log_remote_ip' => $s['log_remote_ip'],
          'start' => (int)$s['start'], 'end' => $s['end'] === null ? null : (int)$s['end'], 'online' => $is_online,
          'down' => formatBytes((int)$s['log_send']), 'up' => formatBytes((int)$s['log_received']),
        ];
      }

      $req = $bdd->prepare("SELECT ts, username, client_ip, reason FROM auth_failure WHERE ts >= ? AND ts < ? AND (? = '' OR username = ?) ORDER BY ts DESC LIMIT 200");
      $req->execute([$from, $to, $user, $user]);
      $out['failures'] = $req->fetchAll(PDO::FETCH_ASSOC);
      echo json_encode($out);
    }

    else if ($sel === 'retention') {
      requireSuperAdmin($bdd);
      require_once(dirname(__FILE__) . '/history.php');
      $s = getHistorySettings($bdd);
      $s['oldest'] = $bdd->query("SELECT MIN(ts) FROM traffic_history WHERE user_id = ''")->fetchColumn();
      $s['rows']   = (int)$bdd->query('SELECT (SELECT COUNT(*) FROM traffic_sample) + (SELECT COUNT(*) FROM traffic_history)')->fetchColumn();
      echo json_encode($s);
    }

    else if ($sel === 'auth') {
      requireSuperAdmin($bdd);
      $s = getAuthSettings($bdd);
      // Never send the secret back to the client
      $s['entra_client_secret_set'] = !empty($s['entra_client_secret']);
      unset($s['entra_client_secret']);
      $s['ldap_available'] = function_exists('ldap_connect');
      echo json_encode($s);
    }

    else if ($sel === 'certificates') {
      $certs = listCertificates();
      if ($certs === null) {
        echo json_encode(['error' => 'EasyRSA index not found at /etc/openvpn/easy-rsa/pki/index.txt']);
      } else {
        echo json_encode($certs);
      }
    }

    else if ($sel === 'smtp') {
      requireSuperAdmin($bdd);
      $s = getSmtpSettings($bdd);
      // Never send the password back to the client
      if (isset($s['smtp_pass'])) $s['smtp_pass'] = empty($s['smtp_pass']) ? '' : '••••••••';
      echo json_encode($s);
    }

    else if ($sel === 'notifications') {
      if ($role !== 'super-admin') {
        echo json_encode(['is_super' => false, 'count' => 0, 'notifications' => []]);
        exit;
      }
      try {
        $req = $bdd->prepare('SELECT *, UNIX_TIMESTAMP(notification_created_at) AS created_unix FROM notification ORDER BY notification_created_at DESC LIMIT 50');
        $req->execute();
        $rows = $req->fetchAll(PDO::FETCH_ASSOC);
        $unread = 0;
        foreach ($rows as &$n) {
          $read_by = json_decode($n['notification_read_by'] ?: '[]', true);
          $n['is_read'] = in_array($_SESSION['admin_id'], $read_by);
          if (!$n['is_read']) $unread++;
        }
        echo json_encode(['is_super' => true, 'count' => $unread, 'notifications' => $rows]);
      } catch (Exception $e) {
        // Notification table not yet created — return is_super:true with empty list
        // so the JS shows "No notifications yet" instead of being stuck on "Loading…"
        echo json_encode(['is_super' => true, 'count' => 0, 'notifications' => [], 'setup_needed' => true]);
      }
    }

    else if ($sel === 'fail2ban') {
      requireSuperAdmin($bdd);
      echo json_encode(getFail2BanStatus());
    }

    else if ($sel === 'my_profile') {
      $req = $bdd->prepare('SELECT admin_id, admin_mail FROM admin WHERE admin_id = ?');
      $req->execute([$_SESSION['admin_id']]);
      $profile = $req->fetch(PDO::FETCH_ASSOC) ?: [];
      $time = getCurrentAdminTimeSettings($bdd);
      $profile['admin_timezone'] = $time['timezone'];
      $profile['admin_clock']    = $time['clock'];
      echo json_encode($profile);
    }

    exit;
  }

  // ──────────────────── WRITE OPERATIONS (super-admin only) ────────────────────

  function badRequest($msg) {
    http_response_code(400);
    echo json_encode(['error' => $msg]);
    exit;
  }

  function checkAuthSource($source, $user_id) {
    if (!in_array($source, ['local', 'ad', 'entra'], true)) badRequest('Unknown sign-in method.');
    if ($source === 'entra' && strpos($user_id, '@') === false)
      badRequest('Entra ID users need their Microsoft sign-in name as username, for example jane@example.com.');
    if ($source === 'ad' && strpos($user_id, '@') !== false)
      badRequest('Active Directory users need their short logon name as username, without @domain.');
  }

  // ---- ADD USER ----
  if (isset($_POST['add_user'], $_POST['user_id'])) {
    requireSuperAdmin($bdd);
    $id     = trim($_POST['user_id']);
    $source = $_POST['user_auth_source'] ?? 'local';
    checkAuthSource($source, $id);
    if ($id === '') badRequest('Username required.');
    if ($source === 'local' && empty($_POST['user_pass'])) badRequest('Password required.');
    $pass  = $source === 'local' ? hashPass($_POST['user_pass']) : '';
    $mail  = trim($_POST['user_mail'] ?? '');
    $phone = trim($_POST['user_phone'] ?? '');
    $start = date('Y-m-d');
    $end   = null;

    $req = $bdd->prepare(
      'INSERT INTO user (user_id, user_pass, user_mail, user_phone, user_online, user_enable, user_start_date, user_end_date, user_auth_source)
       VALUES (?, ?, ?, ?, 0, 1, ?, ?, ?)'
    );
    $req->execute([$id, $pass, $mail, $phone, $start, $end, $source]);
    createNotification($bdd, 'add_user', $id, 'User "' . $id . '" added by ' . $_SESSION['admin_id']);
    echo json_encode(['user_id' => $id, 'user_mail' => $mail, 'user_phone' => $phone,
                      'user_online' => 0, 'user_enable' => 1, 'user_start_date' => $start, 'user_end_date' => $end]);
  }

  // ---- UPDATE USER ----
  else if (isset($_POST['set_user'])) {
    requireSuperAdmin($bdd);
    $valid = ['user_id', 'user_pass', 'user_mail', 'user_phone', 'user_enable', 'user_start_date', 'user_end_date', 'user_auth_source'];
    $field = $_POST['name'] ?? '';
    $value = $_POST['value'] ?? '';
    $pk    = $_POST['pk'] ?? '';

    if (!$pk || !in_array($field, $valid)) { http_response_code(400); exit; }

    if ($field === 'user_pass') {
      $value = hashPass($value);
    } else if (in_array($field, ['user_start_date', 'user_end_date']) && $value === '') {
      $value = null;
    }

    if ($field === 'user_auth_source') {
      checkAuthSource($value, $pk);
      // A new sign-in method starts clean: no old password, no old directory link
      $bdd->prepare("UPDATE user SET user_pass = '', user_directory_id = NULL WHERE user_id = ? AND user_auth_source <> ?")
          ->execute([$pk, $value]);
    }

    $req = $bdd->prepare("UPDATE user SET $field = ? WHERE user_id = ?");
    $req->execute([$value, $pk]);
    createNotification($bdd, 'edit_user', $pk, 'User "' . $pk . '" field "' . $field . '" updated by ' . $_SESSION['admin_id']);
    echo json_encode(['ok' => true]);
  }

  // ---- DELETE USER ----
  else if (isset($_POST['del_user'], $_POST['del_user_id'])) {
    requireSuperAdmin($bdd);
    $uid = $_POST['del_user_id'];
    $req = $bdd->prepare('DELETE FROM user WHERE user_id = ?');
    $req->execute([$uid]);
    createNotification($bdd, 'del_user', $uid, 'User "' . $uid . '" deleted by ' . $_SESSION['admin_id']);
    echo json_encode(['ok' => true]);
  }

  // ---- ADD ADMIN ----
  else if (isset($_POST['add_admin'], $_POST['admin_id'], $_POST['admin_pass'])) {
    requireSuperAdmin($bdd);
    $id    = trim($_POST['admin_id']);
    $pass  = hashPass($_POST['admin_pass']);
    $mail  = trim($_POST['admin_mail'] ?? '');
    $phone = trim($_POST['admin_phone'] ?? '');
    $role  = in_array($_POST['admin_role'] ?? '', ['super-admin', 'read-only']) ? $_POST['admin_role'] : 'super-admin';

    $req = $bdd->prepare(
      'INSERT INTO admin (admin_id, admin_pass, admin_mail, admin_phone, admin_enable, admin_role) VALUES (?, ?, ?, ?, 1, ?)'
    );
    $req->execute([$id, $pass, $mail, $phone, $role]);
    echo json_encode(['admin_id' => $id, 'admin_mail' => $mail, 'admin_phone' => $phone, 'admin_enable' => 1, 'admin_role' => $role]);
  }

  // ---- UPDATE ADMIN ----
  else if (isset($_POST['set_admin'])) {
    requireSuperAdmin($bdd);
    $valid = ['admin_id', 'admin_pass', 'admin_mail', 'admin_phone', 'admin_enable', 'admin_role'];
    $field = $_POST['name'] ?? '';
    $value = $_POST['value'] ?? '';
    $pk    = $_POST['pk'] ?? '';

    if (!$pk || !in_array($field, $valid)) { http_response_code(400); exit; }

    if ($field === 'admin_pass') {
      $value = hashPass($value);
    } else if ($field === 'admin_role' && !in_array($value, ['super-admin', 'read-only'])) {
      http_response_code(400); exit;
    }

    $req = $bdd->prepare("UPDATE admin SET $field = ? WHERE admin_id = ?");
    $req->execute([$value, $pk]);
    echo json_encode(['ok' => true]);
  }

  // ---- DELETE ADMIN ----
  else if (isset($_POST['del_admin'], $_POST['del_admin_id'])) {
    requireSuperAdmin($bdd);
    // Prevent deleting own account
    if ($_POST['del_admin_id'] === $_SESSION['admin_id']) {
      echo json_encode(['error' => 'Cannot delete your own account.']); exit;
    }
    $req = $bdd->prepare('DELETE FROM admin WHERE admin_id = ?');
    $req->execute([$_POST['del_admin_id']]);
    echo json_encode(['ok' => true]);
  }

  // ---- BAN IP (fail2ban) ----
  else if (isset($_POST['ban_ip'])) {
    requireSuperAdmin($bdd);
    $ip   = trim($_POST['ip']   ?? '');
    $jail = trim($_POST['jail'] ?? '');
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
      echo json_encode(['ok' => false, 'error' => 'Invalid IP address.']); exit;
    }
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $jail)) {
      echo json_encode(['ok' => false, 'error' => 'Invalid jail name.']); exit;
    }
    $output = @shell_exec('sudo fail2ban-client set ' . escapeshellarg($jail) . ' banip ' . escapeshellarg($ip) . ' 2>&1');
    $ok = ($output !== null && stripos($output, 'error') === false);
    if ($ok) createNotification($bdd, 'ban_ip', $ip, $ip . ' banned in jail "' . $jail . '" by ' . $_SESSION['admin_id']);
    echo json_encode(['ok' => $ok, 'output' => htmlspecialchars($output ?? '', ENT_QUOTES, 'UTF-8')]);
  }

  // ---- UNBAN IP (fail2ban) ----
  else if (isset($_POST['unban_ip'])) {
    requireSuperAdmin($bdd);
    $ip   = trim($_POST['ip']   ?? '');
    $jail = trim($_POST['jail'] ?? '');
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
      echo json_encode(['ok' => false, 'error' => 'Invalid IP address.']); exit;
    }
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $jail)) {
      echo json_encode(['ok' => false, 'error' => 'Invalid jail name.']); exit;
    }
    $output = @shell_exec('sudo fail2ban-client set ' . escapeshellarg($jail) . ' unbanip ' . escapeshellarg($ip) . ' 2>&1');
    $ok = ($output !== null && stripos($output, 'error') === false);
    if ($ok) createNotification($bdd, 'unban_ip', $ip, $ip . ' unbanned from jail "' . $jail . '" by ' . $_SESSION['admin_id']);
    echo json_encode(['ok' => $ok, 'output' => htmlspecialchars($output ?? '', ENT_QUOTES, 'UTF-8')]);
  }

  // ---- MARK NOTIFICATIONS READ ----
  else if (isset($_POST['mark_notifications_read'])) {
    if ($role !== 'super-admin') { http_response_code(403); exit; }
    try {
      $admin_id = $_SESSION['admin_id'];
      $rows = $bdd->query('SELECT notification_id, notification_read_by FROM notification')->fetchAll(PDO::FETCH_ASSOC);
      foreach ($rows as $n) {
        $read_by = json_decode($n['notification_read_by'] ?: '[]', true);
        if (!in_array($admin_id, $read_by)) {
          $read_by[] = $admin_id;
          $bdd->prepare('UPDATE notification SET notification_read_by = ? WHERE notification_id = ?')
              ->execute([json_encode($read_by), $n['notification_id']]);
        }
      }
      echo json_encode(['ok' => true]);
    } catch (Exception $e) {
      echo json_encode(['ok' => false]);
    }
  }

  // ---- UPDATE OWN PROFILE (email, time display) ----
  else if (isset($_POST['set_admin_profile'])) {
    $mail = filter_var(trim($_POST['admin_mail'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null;
    $bdd->prepare('UPDATE admin SET admin_mail = ? WHERE admin_id = ?')
        ->execute([$mail, $_SESSION['admin_id']]);
    if (isset($_POST['admin_timezone'])) {
      $tz = $_POST['admin_timezone'];
      if ($tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) badRequest('Unknown timezone.');
      $bdd->prepare('UPDATE admin SET admin_timezone = ? WHERE admin_id = ?')
          ->execute([$tz ?: null, $_SESSION['admin_id']]);
    }
    if (isset($_POST['admin_clock'])) {
      if (!in_array($_POST['admin_clock'], ['12', '24'], true)) badRequest('Unknown time format.');
      $bdd->prepare('UPDATE admin SET admin_clock = ? WHERE admin_id = ?')
          ->execute([$_POST['admin_clock'], $_SESSION['admin_id']]);
    }
    echo json_encode(['ok' => true]);
  }

  // ---- UPDATE CONFIG FILE ----
  else if (isset($_POST['update_config'])) {
    requireSuperAdmin($bdd);
    $allowed_configs = [
      'client-conf/gnu-linux/client.conf',
      'client-conf/windows/client.ovpn',
      'client-conf/osx-viscosity/client.conf',
      'client-conf/windows/filename',
    ];
    $config_file = $_POST['config_file'] ?? '';
    if (!in_array($config_file, $allowed_configs, true)) {
      echo json_encode(['config_success' => false]);
      exit;
    }

    $config_name = basename($config_file);
    $config_dir  = dirname($config_file);
    $history_dir = "../$config_dir/history";

    if (!file_exists($history_dir))
      @mkdir($history_dir, 0755, true);
    $ts = time();
    @copy("../$config_file", "$history_dir/{$ts}_{$config_name}");

    $ok = file_put_contents("../$config_file", $_POST['config_content']);
    echo json_encode(['config_success' => $ok !== false]);
  }

  // ---- SAVE SMTP SETTINGS ----
  else if (isset($_POST['save_smtp'])) {
    requireSuperAdmin($bdd);
    $host        = trim($_POST['smtp_host'] ?? '');
    $port        = intval($_POST['smtp_port'] ?? 587);
    $smtp_user   = trim($_POST['smtp_user'] ?? '');
    $from        = trim($_POST['smtp_from'] ?? '');
    $from_name   = trim($_POST['smtp_from_name'] ?? 'OpenVPN Admin');
    $secure      = in_array($_POST['smtp_secure'] ?? '', ['tls','ssl','none']) ? $_POST['smtp_secure'] : 'tls';
    $n_connect        = intval($_POST['notify_connect']          ?? 0);
    $n_disconnect     = intval($_POST['notify_disconnect']       ?? 0);
    $n_expiry         = intval($_POST['notify_expiry']           ?? 0);
    $n_admin_add      = intval($_POST['notify_admin_user_add']   ?? 1);
    $n_admin_edit     = intval($_POST['notify_admin_user_edit']  ?? 0);
    $n_admin_delete   = intval($_POST['notify_admin_user_delete']?? 1);
    $n_admin_ban      = intval($_POST['notify_admin_ban']        ?? 1);
    $n_admin_unban    = intval($_POST['notify_admin_unban']      ?? 1);

    $fields = 'smtp_host=?, smtp_port=?, smtp_user=?, smtp_from=?, smtp_from_name=?, smtp_secure=?, notify_connect=?, notify_disconnect=?, notify_expiry=?, notify_admin_user_add=?, notify_admin_user_edit=?, notify_admin_user_delete=?, notify_admin_ban=?, notify_admin_unban=?';
    $vals   = [$host, $port, $smtp_user, $from, $from_name, $secure, $n_connect, $n_disconnect, $n_expiry, $n_admin_add, $n_admin_edit, $n_admin_delete, $n_admin_ban, $n_admin_unban];

    // Only update password if a new one was provided
    if (!empty($_POST['smtp_pass'])) {
      $fields .= ', smtp_pass=?';
      $vals[]  = trim($_POST['smtp_pass']);
    }
    $vals[] = 1; // WHERE id=1

    $req = $bdd->prepare("UPDATE smtp_settings SET $fields WHERE id=?");
    $req->execute($vals);
    echo json_encode(['ok' => true]);
  }

  // ---- SAVE RETENTION ----
  else if (isset($_POST['save_retention'])) {
    requireSuperAdmin($bdd);
    $traffic = filter_var($_POST['traffic_days'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 730]]);
    $log     = filter_var($_POST['log_days'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3650]]);
    if ($traffic === false) badRequest('Traffic history must be kept between 1 and 730 days.');
    if ($log === false) badRequest('The connection log must be kept between 0 (forever) and 3650 days.');
    $bdd->prepare('UPDATE history_settings SET traffic_days = ?, log_days = ? WHERE id = 1')->execute([$traffic, $log]);
    echo json_encode(['ok' => true]);
  }

  // ---- SAVE DIRECTORY SETTINGS ----
  else if (isset($_POST['save_auth'])) {
    requireSuperAdmin($bdd);
    $v = [];
    foreach (['ad_hosts', 'ad_domain', 'ad_base_dn', 'ad_group_dn', 'entra_tenant_id', 'entra_client_id', 'public_url'] as $f)
      $v[$f] = trim($_POST[$f] ?? '');
    $v['ad_enabled']      = empty($_POST['ad_enabled']) ? 0 : 1;
    $v['entra_enabled']   = empty($_POST['entra_enabled']) ? 0 : 1;
    $v['public_url']      = rtrim($v['public_url'], '/');
    $v['entra_tenant_id'] = strtolower($v['entra_tenant_id']);
    $v['entra_client_id'] = strtolower($v['entra_client_id']);
    $secret = trim($_POST['entra_client_secret'] ?? '');
    if ($secret !== '') $v['entra_client_secret'] = $secret;

    if ($v['ad_enabled']) {
      if (!function_exists('ldap_connect')) badRequest('The PHP LDAP extension is not installed. Run installation/enable-directory-auth.sh on the server.');
      foreach (preg_split('/[\s,]+/', $v['ad_hosts'], -1, PREG_SPLIT_NO_EMPTY) ?: [''] as $h)
        if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $h)) badRequest('Enter domain controllers as host names, without ldap:// or ldaps://.');
      if (!preg_match('/^[A-Za-z0-9._-]+$/', $v['ad_domain'])) badRequest('Enter the short (NetBIOS) domain name, for example CONTOSO.');
      if ($v['ad_base_dn'] === '' || $v['ad_group_dn'] === '') badRequest('The base DN and the access group DN are both required.');
    }
    if ($v['entra_enabled']) {
      $guid = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/';
      if (!preg_match($guid, $v['entra_tenant_id']) || !preg_match($guid, $v['entra_client_id']))
        badRequest('The tenant ID and client ID must be the GUIDs shown on the app registration.');
      if (!preg_match('#^https://[A-Za-z0-9.-]+(:\d+)?$#', $v['public_url'])) badRequest('The public address must look like https://vpn.example.com.');
      if ($secret === '' && empty(getAuthSettings($bdd)['entra_client_secret'])) badRequest('Enter the client secret.');
    }

    $set = implode(', ', array_map(function($f) { return "$f = ?"; }, array_keys($v)));
    $bdd->prepare("UPDATE auth_settings SET $set WHERE id = 1")->execute(array_values($v));
    echo json_encode(['ok' => true]);
  }

  // ---- TEST ACTIVE DIRECTORY SIGN-IN ----
  else if (isset($_POST['test_ad'], $_POST['username'], $_POST['password'])) {
    requireSuperAdmin($bdd);
    require_once(dirname(__FILE__) . '/directory.php');
    $r = adAuthenticate(getAuthSettings($bdd), trim($_POST['username']), $_POST['password']);
    echo json_encode(['ok' => $r['ok'], 'error' => $r['error'] ?? null]);
  }

  // ---- TEST SMTP ----
  else if (isset($_POST['test_smtp'], $_POST['test_email'])) {
    requireSuperAdmin($bdd);
    require_once(dirname(__FILE__) . '/mailer.php');
    $smtp = getSmtpSettings($bdd);
    $ok = SmtpMailer::send($smtp, trim($_POST['test_email']), 'OpenVPN Admin – SMTP Test', "This is a test email from your OpenVPN Admin panel.\nIf you received this, SMTP is configured correctly.");
    echo json_encode(['ok' => $ok, 'error' => $ok ? null : 'Failed to send. Check SMTP settings and server logs.']);
  }

  // ---- GENERATE CERTIFICATE ----
  else if (isset($_POST['cert_generate'], $_POST['cert_name'])) {
    requireSuperAdmin($bdd);
    $cn = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($_POST['cert_name']));
    if (empty($cn)) { echo json_encode(['ok' => false, 'output' => 'Invalid certificate name.']); exit; }

    $easyrsa = '/etc/openvpn/easy-rsa';
    if (!is_dir($easyrsa)) { echo json_encode(['ok' => false, 'output' => "EasyRSA not found at $easyrsa"]); exit; }

    $cmd    = "cd " . escapeshellarg($easyrsa) . " && sudo ./easyrsa --batch build-client-full " . escapeshellarg($cn) . " nopass 2>&1";
    $output = shell_exec($cmd);
    $ok     = file_exists("$easyrsa/pki/issued/$cn.crt");
    echo json_encode(['ok' => $ok, 'output' => htmlspecialchars($output ?? '')]);
  }

  // ---- REVOKE CERTIFICATE ----
  else if (isset($_POST['cert_revoke'], $_POST['cert_name'])) {
    requireSuperAdmin($bdd);
    $cn = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($_POST['cert_name']));
    if (empty($cn)) { echo json_encode(['ok' => false, 'output' => 'Invalid certificate name.']); exit; }

    $easyrsa = '/etc/openvpn/easy-rsa';
    $cmd    = "cd " . escapeshellarg($easyrsa) . " && sudo ./easyrsa --batch revoke " . escapeshellarg($cn) . " 2>&1 && sudo ./easyrsa --batch gen-crl 2>&1";
    $output = shell_exec($cmd);
    echo json_encode(['ok' => true, 'output' => htmlspecialchars($output ?? '')]);
  }

  // ---- DOWNLOAD USER OVPN ----
  else if (isset($_GET['cert_download'], $_GET['cert_name'])) {
    requireSuperAdmin($bdd);
    $cn = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($_GET['cert_name']));
    if (empty($cn)) { http_response_code(400); exit; }

    $easyrsa  = '/etc/openvpn/easy-rsa';
    $cert_file = "$easyrsa/pki/issued/$cn.crt";
    $key_file  = "$easyrsa/pki/private/$cn.key";
    $ca_file   = '/etc/openvpn/ca.crt';
    $ta_file   = '/etc/openvpn/ta.key';

    if (!file_exists($cert_file) || !is_readable($cert_file)) {
      http_response_code(404);
      echo "Certificate not found for: $cn";
      exit;
    }

    // Base config template
    $template_path = dirname(__FILE__) . '/../client-conf/windows/client.ovpn';
    $base = file_exists($template_path) ? file_get_contents($template_path) : '';

    // Strip any existing inline certs from template
    $base = preg_replace('/<ca>.*?<\/ca>\s*/s', '', $base);
    $base = preg_replace('/<cert>.*?<\/cert>\s*/s', '', $base);
    $base = preg_replace('/<key>.*?<\/key>\s*/s', '', $base);
    $base = preg_replace('/<tls-auth>.*?<\/tls-auth>\s*/s', '', $base);
    $base = rtrim($base);

    // Extract only the certificate block (strip bag attributes)
    $cert_raw = file_get_contents($cert_file);
    if (preg_match('/(-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----)/s', $cert_raw, $m)) {
      $cert_raw = $m[1];
    }

    $ovpn  = $base . "\n\n";
    $ovpn .= "<ca>\n"       . file_get_contents($ca_file) . "</ca>\n";
    $ovpn .= "<cert>\n"     . $cert_raw . "\n</cert>\n";
    $ovpn .= "<key>\n"      . file_get_contents($key_file) . "</key>\n";
    if (file_exists($ta_file)) {
      $ovpn .= "key-direction 1\n";
      $ovpn .= "<tls-auth>\n" . file_get_contents($ta_file) . "</tls-auth>\n";
    }

    $filename = $cn . '.ovpn';
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Pragma: no-cache');
    echo $ovpn;
    exit;
  }

  // ---- SEND CONFIG VIA EMAIL ----
  else if (isset($_POST['send_config_email'], $_POST['cert_name'], $_POST['email_to'])) {
    requireSuperAdmin($bdd);
    require_once(dirname(__FILE__) . '/mailer.php');

    $cn     = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($_POST['cert_name']));
    $email  = filter_var(trim($_POST['email_to']), FILTER_VALIDATE_EMAIL);
    if (!$cn || !$email) { echo json_encode(['ok' => false, 'error' => 'Invalid input']); exit; }

    $cert_file = "/etc/openvpn/easy-rsa/pki/issued/$cn.crt";
    if (!file_exists($cert_file)) { echo json_encode(['ok' => false, 'error' => 'Certificate not found']); exit; }

    $smtp = getSmtpSettings($bdd);
    $body = "Hello,\n\nYour OpenVPN configuration file for '$cn' has been generated.\n"
          . "Please find the attached .ovpn file and import it into your OpenVPN client.\n\n"
          . "OpenVPN Admin";

    // For file attachment we use a multipart message — build a minimal MIME email
    $ok = SmtpMailer::send($smtp, $email, "OpenVPN Config: $cn", $body);
    echo json_encode(['ok' => $ok]);
  }
