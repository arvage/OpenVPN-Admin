<?php
// Directory authentication helpers shared by the OpenVPN login script
// (vpn-auth.php), the browser sign-in page (sso.php) and the admin panel.

const VPN_USERNAME_MAX = 64; // OpenVPN truncates longer usernames

function vpnUserIsActive(array $user): bool {
  $today = date('Y-m-d');
  return (int)$user['user_enable'] === 1
      && (empty($user['user_start_date']) || $user['user_start_date'] <= $today)
      && (empty($user['user_end_date'])   || $user['user_end_date']   >= $today);
}

function findVpnUser(PDO $bdd, string $username): ?array {
  $req = $bdd->prepare('SELECT * FROM user WHERE user_id = ?');
  $req->execute([$username]);
  return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Which directory handles this username. A stored user keeps its assigned source.
// Unknown users: email-style names go to Entra ID, short names go to AD.
function resolveAuthSource(?array $user, string $username, array $settings): ?string {
  if ($user) $source = $user['user_auth_source'] ?? 'local'; // column is missing until migration 14 runs
  else       $source = strpos($username, '@') !== false ? 'entra' : 'ad';

  if ($source === 'local') return $user ? 'local' : null;
  return !empty($settings[$source . '_enabled']) ? $source : null;
}

// Called only after the directory has accepted the sign-in.
// Creates the user on first login, and ties the entry to the directory's
// permanent object ID so a renamed or reused username cannot take it over.
// Returns null on success or a message explaining the refusal.
function admitDirectoryUser(PDO $bdd, string $username, string $source, string $directory_id, ?string $mail): ?string {
  $bdd->prepare(
    "INSERT IGNORE INTO user (user_id, user_pass, user_mail, user_online, user_enable, user_start_date, user_end_date, user_auth_source, user_directory_id)
     VALUES (?, '', ?, 0, 1, ?, NULL, ?, ?)"
  )->execute([strtolower($username), $mail !== null && strlen($mail) <= 64 ? $mail : null, date('Y-m-d'), $source, $directory_id]);

  $user = findVpnUser($bdd, $username);
  if (!$user || $user['user_auth_source'] !== $source) return 'This account uses a different sign-in method.';
  if (!vpnUserIsActive($user)) return 'This VPN account is disabled or outside its validity dates.';

  if (empty($user['user_directory_id'])) {
    $bdd->prepare('UPDATE user SET user_directory_id = ? WHERE user_id = ? AND user_directory_id IS NULL')
        ->execute([$directory_id, $username]);
    $user = findVpnUser($bdd, $username);
  }
  if (!hash_equals((string)$user['user_directory_id'], $directory_id)) {
    return 'This VPN account is linked to a different directory account. Contact your administrator.';
  }
  return null;
}

// ──────────────────── ACTIVE DIRECTORY ────────────────────

// Returns ['ok' => true, 'id' => objectGUID, 'mail' => ?string] or ['ok' => false, 'error' => string].
function adAuthenticate(array $s, string $username, string $password): array {
  $fail = function (string $msg) { return ['ok' => false, 'error' => $msg]; };

  if (!function_exists('ldap_connect')) return $fail('The PHP LDAP extension is not installed on the VPN server.');
  if (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) return $fail('Invalid username or password.');
  // An empty password is an anonymous bind, which LDAP servers report as success
  if ($password === '') return $fail('Invalid username or password.');

  $uris = [];
  foreach (preg_split('/[\s,]+/', trim($s['ad_hosts']), -1, PREG_SPLIT_NO_EMPTY) as $h) $uris[] = 'ldaps://' . $h;
  if (!$uris) return $fail('No domain controller is configured.');

  ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);
  $ldap = ldap_connect(implode(' ', $uris));
  if (!$ldap) return $fail('The domain controller address is not valid.');
  ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
  ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);
  ldap_set_option($ldap, LDAP_OPT_NETWORK_TIMEOUT, 5);
  ldap_set_option($ldap, LDAP_OPT_TIMELIMIT, 10);

  // DOMAIN\name always means the sAMAccountName looked up below. Binding as
  // name@domain could match another person's userPrincipalName instead.
  if (!@ldap_bind($ldap, $s['ad_domain'] . '\\' . $username, $password)) {
    if (ldap_errno($ldap) === 49) return $fail('Invalid username or password.');
    error_log('OpenVPN-Admin AD bind failed: ' . ldap_error($ldap));
    return $fail('Could not reach the domain controller securely (' . ldap_error($ldap) . ').');
  }

  // Matching rule 1.2.840.113556.1.4.1941 also follows nested groups
  $filter = '(&(objectCategory=person)(objectClass=user)(sAMAccountName=' . ldap_escape($username, '', LDAP_ESCAPE_FILTER) . ')'
          . '(memberOf:1.2.840.113556.1.4.1941:=' . ldap_escape($s['ad_group_dn'], '', LDAP_ESCAPE_FILTER) . '))';
  $res = @ldap_search($ldap, $s['ad_base_dn'], $filter, ['objectGUID', 'mail'], 0, 2);
  if (!$res) {
    error_log('OpenVPN-Admin AD search failed: ' . ldap_error($ldap));
    return $fail('Active Directory lookup failed (' . ldap_error($ldap) . '). Check the base DN.');
  }
  if (ldap_count_entries($ldap, $res) !== 1) return $fail('Your account is not a member of the VPN access group.');

  $entry = ldap_first_entry($ldap, $res);
  $guid  = @ldap_get_values_len($ldap, $entry, 'objectGUID');
  $mail  = @ldap_get_values($ldap, $entry, 'mail');
  if (!$guid) return $fail('Active Directory did not return an account ID.');
  return ['ok' => true, 'id' => bin2hex($guid[0]), 'mail' => $mail ? $mail[0] : null];
}

// ──────────────────── ENTRA ID ────────────────────

function base64UrlEncode(string $bin): string {
  return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function ssoRedirectUri(array $s): string {
  return rtrim($s['public_url'], '/') . '/sso.php';
}

function entraAuthorizeUrl(array $s, string $username, string $state, string $nonce, string $verifier): string {
  return $s['entra_authority'] . '/' . $s['entra_tenant_id'] . '/oauth2/v2.0/authorize?' . http_build_query([
    'client_id'             => $s['entra_client_id'],
    'response_type'         => 'code',
    'response_mode'         => 'query',
    'redirect_uri'          => ssoRedirectUri($s),
    'scope'                 => 'openid profile email',
    'state'                 => $state,
    'nonce'                 => $nonce,
    'code_challenge'        => base64UrlEncode(hash('sha256', $verifier, true)),
    'code_challenge_method' => 'S256',
    'login_hint'            => $username,
  ]);
}

// Exchanges the code for an ID token and validates its claims. The token comes
// straight from Microsoft over verified TLS, which OpenID Connect Core 3.1.3.7
// accepts in place of checking the token signature.
function entraRedeemCode(array $s, string $code, string $verifier, string $nonce): array {
  $ctx = stream_context_create(['http' => [
    'method'          => 'POST',
    'header'          => "Content-Type: application/x-www-form-urlencoded\r\n",
    'content'         => http_build_query([
      'client_id'     => $s['entra_client_id'],
      'client_secret' => $s['entra_client_secret'],
      'grant_type'    => 'authorization_code',
      'code'          => $code,
      'redirect_uri'  => ssoRedirectUri($s),
      'code_verifier' => $verifier,
    ]),
    'timeout'         => 15,
    'ignore_errors'   => true,
    'follow_location' => 0,
  ]]);
  $raw  = @file_get_contents($s['entra_authority'] . '/' . $s['entra_tenant_id'] . '/oauth2/v2.0/token', false, $ctx);
  $body = json_decode((string)$raw, true);
  if (empty($body['id_token'])) {
    error_log('OpenVPN-Admin Entra token request failed: ' . ($body['error_description'] ?? 'no response'));
    return ['ok' => false, 'error' => 'Microsoft did not complete the sign-in. The administrator can find details in the web server error log.'];
  }

  $parts  = explode('.', $body['id_token']);
  $claims = count($parts) === 3 ? json_decode((string)base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
  $now    = time();
  $valid  = is_array($claims)
    && ($claims['iss'] ?? '') === $s['entra_authority'] . '/' . $s['entra_tenant_id'] . '/v2.0'
    && ($claims['aud'] ?? '') === $s['entra_client_id']
    && ($claims['tid'] ?? '') === $s['entra_tenant_id']
    && (int)($claims['exp'] ?? 0) > $now - 60
    && is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
    && !empty($claims['oid']) && !empty($claims['preferred_username']);
  if (!$valid) {
    error_log('OpenVPN-Admin Entra ID token failed validation');
    return ['ok' => false, 'error' => 'The sign-in response from Microsoft was not valid.'];
  }
  return ['ok' => true, 'id' => $claims['oid'], 'username' => $claims['preferred_username'], 'mail' => $claims['email'] ?? null];
}
