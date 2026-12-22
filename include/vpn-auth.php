<?php
// OpenVPN auth-user-pass-verify handler, started by scripts/login.sh.
// Exit codes: 0 = accept, 1 = reject, 2 = decision comes later.
//
// OpenVPN is single-threaded, so anything that waits on the network or on a
// person runs in a background worker that reports through auth_control_file.
if (PHP_SAPI !== 'cli') exit(1);

ini_set('display_errors', '0');
require __DIR__ . '/connect.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/directory.php';
if (is_readable(__DIR__ . '/history.php')) require __DIR__ . '/history.php';

const SSO_TIMEOUT        = 180;
const SSO_MAX_PENDING    = 25;
const SSO_MAX_PENDING_IP = 10;

$username = (string)getenv('username');
$password = (string)getenv('password');

function setReason(string $msg): void {
  $file = getenv('auth_failed_reason_file');
  if ($file) @file_put_contents($file, preg_replace('/[^\x20-\x7e]/', ' ', $msg));
}

function clientIp(): string {
  return getenv('untrusted_ip') ?: getenv('untrusted_ip6') ?: getenv('trusted_ip') ?: getenv('trusted_ip6') ?: '';
}

// Shown on the Traffic History page
function recordFailure(string $why): void {
  global $bdd, $username;
  if (function_exists('logAuthFailure')) logAuthFailure($bdd, $username, clientIp(), $why);
}

function reject(string $log, ?string $reason = null): void {
  global $username;
  recordFailure($reason ?? ucfirst($log));
  if ($reason) setReason($reason);
  echo "$username: $log\n";
  exit(1);
}

function finish(bool $ok, ?string $reason = null): void {
  if (!$ok) recordFailure($reason ?? 'Sign-in failed.');
  $file = getenv('auth_control_file');
  // OpenVPN removes the file when the client goes away. Do not recreate it.
  clearstatcache();
  if (!$file || !file_exists($file)) exit(0);
  if (!$ok && $reason) setReason($reason);
  file_put_contents($file, $ok ? '1' : '0');
  exit(0);
}

function startWorker(array $args): void {
  $cmd = 'exec setsid ' . implode(' ', array_map('escapeshellarg', array_merge([PHP_BINARY, __FILE__], $args)));
  exec("($cmd) </dev/null >/dev/null 2>&1 &");
  exit(2);
}

$settings = getAuthSettings($bdd);
$mode     = $argv[1] ?? 'verify';

// ──────────────────── BACKGROUND WORKERS ────────────────────

if ($mode === 'ad-worker') {
  try {
    $r = adAuthenticate($settings, $username, $password);
    $error = $r['ok'] ? admitDirectoryUser($bdd, $username, 'ad', $r['id'], $r['mail']) : $r['error'];
  } catch (Throwable $e) {
    error_log('OpenVPN-Admin AD worker: ' . $e->getMessage());
    $error = 'Sign-in failed because of a server error.';
  }
  finish($error === null, $error);
}

if ($mode === 'sso-worker') {
  $hash = $argv[2] ?? '';
  $req  = $bdd->prepare('SELECT status, reason, expires_at FROM auth_request WHERE request_hash = ?');
  try {
    while (true) {
      $req->execute([$hash]);
      $row = $req->fetch(PDO::FETCH_ASSOC);
      $req->closeCursor();
      if (!$row) finish(false, 'Sign-in request not found.');
      if ($row['status'] === 'approved') finish(true);
      if ($row['status'] === 'denied')   finish(false, $row['reason']);
      if ($row['expires_at'] < time())   finish(false, 'Browser sign-in timed out.');
      clearstatcache();
      if (!file_exists((string)getenv('auth_control_file'))) {
        $bdd->prepare("UPDATE auth_request SET status = 'denied', reason = 'The VPN client disconnected.' WHERE request_hash = ? AND status = 'pending'")
            ->execute([$hash]);
        recordFailure('The VPN client disconnected before the browser sign-in was finished.');
        exit(0);
      }
      sleep(1);
    }
  } catch (Throwable $e) {
    error_log('OpenVPN-Admin SSO worker: ' . $e->getMessage());
    finish(false, 'Sign-in failed because of a server error.');
  }
}

// ──────────────────── INITIAL CHECK ────────────────────

if ($username === '' || strlen($username) > VPN_USERNAME_MAX || !preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
  reject('bad username.');
}

$user = findVpnUser($bdd, $username);
if ($user && !vpnUserIsActive($user)) reject('account disabled or outside its dates.');

// With "auth-gen-token ... external-auth", renegotiations and reconnects carry a
// token that OpenVPN has already checked. Re-check only that the user may connect.
$state = getenv('session_state');
if ($state !== false && $state !== 'Initial') {
  if ($state === 'Authenticated' && $user) { echo "$username: session token ok.\n"; exit(0); }
  reject("session token refused ($state).", 'Your VPN session has expired. Please connect again.');
}

$source = resolveAuthSource($user, $username, $settings);

if ($source === 'local') {
  if (passEqual($password, $user['user_pass'])) { echo "$username: authentication ok.\n"; exit(0); }
  reject('wrong password.');
}
if ($source === null) reject('unknown user.');
if (!getenv('auth_control_file')) reject('directory sign-in needs OpenVPN 2.6 or later on the server.');

if ($source === 'ad') startWorker(['ad-worker']);

// Entra ID: ask the client to open the browser. The typed password is ignored.
$methods = explode(',', (string)getenv('IV_SSO'));
if (in_array('webauth', $methods, true))      { $method = 'webauth'; $prefix = 'WEB_AUTH::'; }
else if (in_array('openurl', $methods, true)) { $method = 'openurl'; $prefix = 'OPEN_URL:'; }
else reject('client does not support browser sign-in.', 'This VPN client does not support browser sign-in. Please update it.');

$ip  = clientIp();
$now = time();
$bdd->prepare('DELETE FROM auth_request WHERE expires_at < ?')->execute([$now - 86400]);
$req = $bdd->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(client_ip = ?), 0) AS same_ip FROM auth_request WHERE status = 'pending' AND expires_at >= ?");
$req->execute([$ip, $now]);
$pending = $req->fetch(PDO::FETCH_ASSOC);
if ($pending['total'] >= SSO_MAX_PENDING || $pending['same_ip'] >= SSO_MAX_PENDING_IP) {
  reject('too many pending sign-ins.', 'Too many sign-ins are waiting. Try again in a few minutes.');
}

$token = bin2hex(random_bytes(32));
$hash  = hash('sha256', $token);
$bdd->prepare('INSERT INTO auth_request (request_hash, username, client_ip, expires_at) VALUES (?, ?, ?, ?)')
    ->execute([$hash, $username, $ip, $now + SSO_TIMEOUT]);

file_put_contents((string)getenv('auth_pending_file'),
  SSO_TIMEOUT . "\n$method\n$prefix" . ssoRedirectUri($settings) . "?r=$token\n");
putenv('password'); // the browser flow never needs it
startWorker(['sso-worker', $hash]);
