<?php
// Browser half of an Entra ID VPN sign-in.
//   sso.php?r=<token>            opened by the VPN client, redirects to Microsoft
//   sso.php?code=...&state=...   Microsoft's redirect back
require __DIR__ . '/include/connect.php';
require __DIR__ . '/include/functions.php';
require __DIR__ . '/include/directory.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function page(string $title, string $message, bool $ok = false): void {
  if (!$ok) http_response_code(400);
  $h = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
  ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title><?= $h($title) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"/>
  <link rel="stylesheet" href="css/index.css"/>
</head>
<body class="login-layout bg-light">
  <main class="container sso-page">
    <div class="alert alert-<?= $ok ? 'success' : 'danger' ?>">
      <h1 class="h5"><?= $h($title) ?></h1>
      <p class="mb-0"><?= $h($message) ?></p>
    </div>
  </main>
</body>
</html><?php
  exit;
}

function deny(PDO $bdd, array $request, string $message): void {
  $bdd->prepare("UPDATE auth_request SET status = 'denied', reason = ? WHERE request_hash = ? AND status = 'pending'")
      ->execute([substr($message, 0, 255), $request['request_hash']]);
  page('VPN sign-in failed', $message);
}

function loadRequest(PDO $bdd, string $column, $token): array {
  $row = null;
  if (is_string($token) && $token !== '') {
    $req = $bdd->prepare("SELECT * FROM auth_request WHERE $column = ? AND status = 'pending' AND expires_at >= ?");
    $req->execute([hash('sha256', $token), time()]);
    $row = $req->fetch(PDO::FETCH_ASSOC);
  }
  if (!$row) page('Link expired', 'This sign-in link has expired or was already used. Connect again from your VPN client.');

  // The browser must share the VPN client's public address. Otherwise someone could
  // start a connection in your name and send you the link to approve it for them.
  $browser = @inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
  if ($browser === false || $browser !== @inet_pton($row['client_ip'])) {
    page('Different network', 'This VPN connection was started from another network address (' . $row['client_ip']
       . '). Open the link on the same device and network as the VPN client. If you did not start a connection, close this page.');
  }
  return $row;
}

$settings = getAuthSettings($bdd);
if (empty($settings['entra_enabled'])) page('Not available', 'Microsoft sign-in is not enabled on this server.');

const SSO_COOKIE = 'ovpn_sso';

if (isset($_GET['r'])) {
  $request  = loadRequest($bdd, 'request_hash', $_GET['r']);
  $state    = bin2hex(random_bytes(32));
  $browser  = bin2hex(random_bytes(32));
  $nonce    = bin2hex(random_bytes(16));
  $verifier = bin2hex(random_bytes(32));
  $bdd->prepare('UPDATE auth_request SET state_hash = ?, browser_hash = ?, nonce = ?, code_verifier = ? WHERE request_hash = ?')
      ->execute([hash('sha256', $state), hash('sha256', $browser), $nonce, $verifier, $request['request_hash']]);
  // Lax, not Strict: the cookie has to come back on Microsoft's redirect
  setcookie(SSO_COOKIE, $browser, [
    'path'     => '/',
    'secure'   => strpos($settings['public_url'], 'https://') === 0,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  header('Location: ' . entraAuthorizeUrl($settings, $request['username'], $state, $nonce, $verifier));
  exit;
}

if (!isset($_GET['state'])) page('Nothing to do', 'Open this page from your VPN client.');

$request = loadRequest($bdd, 'state_hash', $_GET['state']);
$cookie  = $_COOKIE[SSO_COOKIE] ?? '';
if (!is_string($cookie) || !hash_equals((string)$request['browser_hash'], hash('sha256', $cookie))) {
  page('Different browser', 'Finish the sign-in in the same browser window it started in.');
}
setcookie(SSO_COOKIE, '', ['expires' => 1, 'path' => '/']);

if (!isset($_GET['code']) || !is_string($_GET['code'])) {
  error_log('OpenVPN-Admin Entra sign-in refused: ' . substr(preg_replace('/[^\x20-\x7e]/', ' ',
    is_string($_GET['error_description'] ?? null) ? $_GET['error_description'] : 'no code'), 0, 500));
  deny($bdd, $request, 'Microsoft did not allow this sign-in. Your account may not be assigned to the VPN application.');
}

$result = entraRedeemCode($settings, $_GET['code'], $request['code_verifier'], $request['nonce']);
if (!$result['ok']) deny($bdd, $request, $result['error']);
if (strcasecmp($result['username'], $request['username']) !== 0) {
  deny($bdd, $request, 'You signed in to Microsoft as ' . $result['username'] . ', but the VPN client is connecting as ' . $request['username'] . '.');
}

$error = admitDirectoryUser($bdd, $request['username'], 'entra', $result['id'], $result['mail']);
if ($error !== null) deny($bdd, $request, $error);

$done = $bdd->prepare("UPDATE auth_request SET status = 'approved' WHERE request_hash = ? AND status = 'pending' AND expires_at >= ?");
$done->execute([$request['request_hash'], time()]);
if ($done->rowCount() !== 1) page('Link expired', 'The sign-in took too long. Connect again from your VPN client.');
page('Signed in', 'Your VPN is connecting. You can close this window.', true);
