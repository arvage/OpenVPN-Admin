<?php
function getHistory($cfg_file, $accordion_id, $open_first = false) {
  ob_start(); ?>
  <h6 class="mt-4 mb-2 text-muted">History</h6>
  <div class="accordion accordion-flush" id="accordion<?= $accordion_id ?>">
    <?php foreach (array_reverse(glob('client-conf/'.basename(pathinfo($cfg_file, PATHINFO_DIRNAME)).'/history/*') ?: []) as $i => $file): ?>
      <div class="accordion-item">
        <h2 class="accordion-header">
          <button class="accordion-button <?= $i===0&&$open_first?'':'collapsed' ?> py-2" type="button"
                  data-bs-toggle="collapse" data-bs-target="#collapse<?= $accordion_id ?>-<?= $i ?>">
            <?php
              $chunks = explode('_', basename($file), 2);
              printf('<time class="me-2" data-unix="%d"></time> %s', intval($chunks[0]), htmlspecialchars($chunks[1] ?? ''));
            ?>
          </button>
        </h2>
        <div id="collapse<?= $accordion_id ?>-<?= $i ?>" class="accordion-collapse collapse <?= $i===0&&$open_first?'show':'' ?>"
             data-bs-parent="#accordion<?= $accordion_id ?>">
          <div class="accordion-body p-2"><pre class="mb-0 small"><?= htmlspecialchars(file_get_contents($file)) ?></pre></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php
  $history = ob_get_contents();
  ob_end_clean();
  return $history;
}
?>

<!-- Stats Row -->
<div class="stats-row" id="stats-row">
  <div class="stat-card">
    <div class="stat-value" id="stat-total-users">–</div>
    <div class="stat-label">Total Users</div>
  </div>
  <div class="stat-card stat-online">
    <div class="stat-value" id="stat-online-now">–</div>
    <div class="stat-label">Online Now</div>
  </div>
  <div class="stat-card stat-disabled">
    <div class="stat-value" id="stat-disabled">–</div>
    <div class="stat-label">Disabled</div>
  </div>
  <div class="stat-card stat-logs">
    <div class="stat-value" id="stat-log-entries">–</div>
    <div class="stat-label">Log Entries</div>
  </div>
</div>

<div class="tab-content p-3">

  <!-- ═══════════════ DASHBOARD ═══════════════ -->
  <div id="page-dashboard" class="tab-pane-page <?= $page==='dashboard'?'active':'' ?>">
    <div class="traffic-card mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="mb-0 fw-semibold">Live VPN traffic, all users</h6>
        <div class="traffic-legend">
          <span><span class="traffic-key series-1"></span>Download <strong id="traffic-now-down">–</strong></span>
          <span><span class="traffic-key series-2"></span>Upload <strong id="traffic-now-up">–</strong></span>
        </div>
      </div>
      <div class="traffic-plot">
        <div id="traffic-chart" tabindex="0" role="img" aria-label="Download and upload speed over the last five minutes. Use the arrow keys to read values."></div>
        <div id="traffic-message"></div>
        <div id="traffic-tooltip" class="d-none">
          <div id="traffic-tip-time"></div>
          <div><span class="traffic-key series-1"></span><strong id="traffic-tip-down"></strong> Download</div>
          <div><span class="traffic-key series-2"></span><strong id="traffic-tip-up"></strong> Upload</div>
        </div>
      </div>
      <details class="small mt-2">
        <summary class="text-muted">Show as table</summary>
        <table class="table table-sm mt-2 mb-0">
          <thead><tr><th>Time</th><th>Download</th><th>Upload</th></tr></thead>
          <tbody id="traffic-table-body"></tbody>
        </table>
      </details>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="mb-0 fw-semibold"><i class="bi bi-activity me-2 text-success"></i>Live Connections</h6>
      <button id="btn-refresh-dashboard" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
      </button>
    </div>
    <div id="dashboard-no-status" class="alert alert-warning d-none small">
      <i class="bi bi-exclamation-triangle me-2"></i>
      OpenVPN status file not found. Ensure OpenVPN is running and the status log path is accessible to the web server.
    </div>
    <table id="table-dashboard" class="table table-sm table-hover">
      <thead class="table-dark">
        <tr>
          <th>User</th>
          <th>Real Address</th>
          <th>Download</th>
          <th>Upload</th>
          <th>Last 5 min</th>
          <th>Total down</th>
          <th>Total up</th>
          <th>Connected Since</th>
        </tr>
      </thead>
      <tbody id="dashboard-tbody">
        <tr><td colspan="8" class="text-center text-muted py-4">Loading…</td></tr>
      </tbody>
    </table>
    <p class="text-muted small">Times are shown in <span class="tz-name"></span>. Change this under Profile.</p>
  </div>

  <!-- ═══════════════ TRAFFIC HISTORY ═══════════════ -->
  <div id="page-history" class="tab-pane-page <?= $page==='history'?'active':'' ?>">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <div class="btn-group btn-group-sm" role="group" aria-label="Period">
        <button type="button" class="btn btn-outline-secondary history-range active" data-range="3600">1 hour</button>
        <button type="button" class="btn btn-outline-secondary history-range" data-range="21600">6 hours</button>
        <button type="button" class="btn btn-outline-secondary history-range" data-range="86400">24 hours</button>
        <button type="button" class="btn btn-outline-secondary history-range" data-range="604800">7 days</button>
        <button type="button" class="btn btn-outline-secondary history-range" data-range="2592000">30 days</button>
      </div>
      <div class="btn-group btn-group-sm" role="group" aria-label="Move in time">
        <button type="button" class="btn btn-outline-secondary" id="history-prev" title="Earlier" aria-label="Earlier"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="btn btn-outline-secondary" id="history-next" title="Later" aria-label="Later"><i class="bi bi-chevron-right"></i></button>
        <button type="button" class="btn btn-outline-secondary" id="history-now">Now</button>
      </div>
      <select id="history-user" class="form-select form-select-sm history-user" aria-label="User"><option value="">All users</option></select>
      <a id="history-csv" class="btn btn-sm btn-outline-secondary ms-auto" href="#"><i class="bi bi-download me-1"></i>CSV</a>
    </div>
    <div id="history-stalled" class="alert alert-warning small d-none">
      Traffic is not being recorded right now. Check that OpenVPN is running, then the recorder:
      <code>systemctl status openvpn-admin-traffic</code>
    </div>

    <div class="traffic-card mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="mb-0 fw-semibold" id="history-period">Loading…</h6>
        <div class="traffic-legend">
          <span><span class="traffic-key series-1"></span>Download</span>
          <span><span class="traffic-key series-2"></span>Upload</span>
        </div>
      </div>
      <div class="traffic-plot history-plot">
        <div id="history-chart" tabindex="0" role="img" aria-label="Download and upload speed over the chosen period. Use the arrow keys to read values and Enter to zoom in."></div>
        <div id="history-message" class="traffic-message d-none"></div>
        <div id="history-tooltip" class="traffic-tooltip d-none">
          <div id="history-tip-time"></div>
          <div><span class="traffic-key series-1"></span><strong id="history-tip-down"></strong> Download</div>
          <div><span class="traffic-key series-2"></span><strong id="history-tip-up"></strong> Upload</div>
        </div>
      </div>
      <div class="small text-muted mt-2"><span id="history-bucket"></span> Click a point to zoom in. Gaps mean nothing was connected or recorded.</div>
    </div>

    <h6 class="fw-semibold">Failed sign-ins</h6>
    <div class="table-responsive mb-4">
      <table class="table table-sm table-hover">
        <thead class="table-dark"><tr><th>Time</th><th>Username</th><th>From</th><th>Reason</th></tr></thead>
        <tbody id="history-failures"></tbody>
      </table>
    </div>

    <h6 class="fw-semibold">VPN sessions</h6>
    <div class="table-responsive">
      <table class="table table-sm table-hover">
        <thead class="table-dark"><tr><th>User</th><th>From</th><th>VPN address</th><th>Connected</th><th>Disconnected</th><th>Duration</th><th>Download</th><th>Upload</th></tr></thead>
        <tbody id="history-sessions"></tbody>
      </table>
    </div>
    <p class="text-muted small">Times are shown in <span class="tz-name"></span>. Change this under Profile.</p>
  </div>

  <!-- ═══════════════ USERS ═══════════════ -->
  <div id="page-users" class="tab-pane-page <?= $page==='users'?'active':'' ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="mb-0 fw-semibold"><i class="bi bi-people me-2"></i>OpenVPN Users</h6>
      <?php if($adminRole === 'super-admin'): ?>
      <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modal-user-add">
        <i class="bi bi-person-plus me-1"></i>Add User
      </button>
      <?php endif; ?>
    </div>
    <table id="table-users" class="table table-sm table-hover"></table>
  </div>

  <!-- ═══════════════ LOGS ═══════════════ -->
  <div id="page-logs" class="tab-pane-page <?= $page==='logs'?'active':'' ?>">
    <h6 class="mb-3 fw-semibold"><i class="bi bi-journal-text me-2"></i>OpenVPN Logs</h6>
    <p class="text-muted small">Times are shown in <span class="tz-name"></span>. Change this under Profile.</p>
    <table id="table-logs" class="table table-sm table-hover" data-filter-control="true"></table>
  </div>

  <!-- ═══════════════ ADMINS ═══════════════ -->
  <div id="page-admins" class="tab-pane-page <?= $page==='admins'?'active':'' ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="mb-0 fw-semibold"><i class="bi bi-person-gear me-2"></i>Web Admins</h6>
      <?php if($adminRole === 'super-admin'): ?>
      <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modal-admin-add">
        <i class="bi bi-person-plus me-1"></i>Add Admin
      </button>
      <?php endif; ?>
    </div>
    <table id="table-admins" class="table table-sm table-hover"></table>
  </div>

  <!-- ═══════════════ CONFIGS ═══════════════ -->
  <div id="page-configs" class="tab-pane-page <?= $page==='configs'?'active':'' ?>">
    <h6 class="mb-3 fw-semibold"><i class="bi bi-file-earmark-code me-2"></i>Client Configurations</h6>
    <ul class="nav nav-tabs mb-3" id="config-tabs">
      <li class="nav-item">
        <a class="nav-link active" data-bs-toggle="tab" href="#cfg-windows">
          <i class="bi bi-code-slash me-1"></i>Editor
        </a>
      </li>
      <?php if($adminRole === 'super-admin'): ?>
      <li class="nav-item ms-auto">
        <button id="save-config-btn" class="btn btn-sm btn-secondary d-none" id="save-config-btn">
          <i class="bi bi-cloud-upload me-1"></i>Save
        </button>
      </li>
      <?php endif; ?>
    </ul>
    <div class="tab-content" id="config-tab-content">
      <div class="tab-pane fade show active" id="cfg-windows">
        <textarea class="form-control font-monospace cfg-textarea" data-config-file="<?= $cfg_file='client-conf/windows/client.ovpn' ?>" rows="18" <?= $adminRole!=='super-admin'?'readonly':'' ?>><?= htmlspecialchars(file_get_contents($cfg_file)) ?></textarea>
        <?= getHistory($cfg_file, 2) ?>
      </div>
    </div>
  </div>

  <!-- ═══════════════ FILENAME ═══════════════ -->
  <div id="page-filename" class="tab-pane-page <?= $page==='filename'?'active':'' ?>">
    <h6 class="mb-3 fw-semibold"><i class="bi bi-file-earmark me-2"></i>Download File Name</h6>
    <p class="text-muted small">The filename users will receive when downloading their .ovpn config (without the .ovpn extension).</p>
    <ul class="nav nav-tabs mb-3">
      <li class="nav-item">
        <a class="nav-link active" data-bs-toggle="tab" href="#cfg-filename">
          <i class="bi bi-file-text me-1"></i>Filename
        </a>
      </li>
      <?php if($adminRole === 'super-admin'): ?>
      <li class="nav-item ms-auto">
        <button id="save-config-btn-fn" class="btn btn-sm btn-secondary d-none">
          <i class="bi bi-cloud-upload me-1"></i>Save
        </button>
      </li>
      <?php endif; ?>
    </ul>
    <div class="tab-content">
      <div class="tab-pane fade show active" id="cfg-filename">
        <textarea class="form-control font-monospace cfg-textarea" data-config-file="<?= $cfg_file='client-conf/windows/filename' ?>" rows="3" <?= $adminRole!=='super-admin'?'readonly':'' ?>><?= htmlspecialchars(file_get_contents($cfg_file)) ?></textarea>
        <?= getHistory($cfg_file, 4) ?>
      </div>
    </div>
  </div>

  <!-- ═══════════════ CERTIFICATES ═══════════════ -->
  <div id="page-certificates" class="tab-pane-page <?= $page==='certificates'?'active':'' ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="mb-0 fw-semibold"><i class="bi bi-patch-check me-2"></i>User Certificates</h6>
      <?php if($adminRole === 'super-admin'): ?>
      <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modal-cert-add">
        <i class="bi bi-plus-circle me-1"></i>Generate Cert
      </button>
      <?php endif; ?>
    </div>
    <div id="cert-no-easyrsa" class="alert alert-info d-none small">
      <i class="bi bi-info-circle me-2"></i>
      EasyRSA not found at <code>/etc/openvpn/easy-rsa</code>. Certificate management requires EasyRSA to be installed by the install script.
    </div>
    <div id="cert-sudo-note" class="alert alert-warning d-none small">
      <i class="bi bi-exclamation-triangle me-2"></i>
      Certificate generation requires <code>www-data</code> to have passwordless sudo access to <code>easyrsa</code>.
      Add to <code>/etc/sudoers.d/openvpn-admin</code>:<br>
      <code>www-data ALL=(ALL) NOPASSWD: /etc/openvpn/easy-rsa/easyrsa</code>
    </div>
    <table class="table table-sm table-hover" id="cert-table">
      <thead class="table-dark">
        <tr>
          <th>Common Name</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="cert-tbody">
        <tr><td colspan="3" class="text-center text-muted py-4">Loading…</td></tr>
      </tbody>
    </table>
  </div>

  <!-- ═══════════════ SETTINGS (SMTP + Notifications) ═══════════════ -->
  <div id="page-settings" class="tab-pane-page <?= $page==='settings'?'active':'' ?>">
    <h6 class="mb-3 fw-semibold"><i class="bi bi-sliders me-2"></i>Settings</h6>
    <?php if($adminRole !== 'super-admin'): ?>
    <div class="alert alert-warning small"><i class="bi bi-lock me-2"></i>Settings are read-only for your role.</div>
    <?php endif; ?>
    <ul class="nav nav-tabs mb-3" id="settings-tabs">
      <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab-smtp"><i class="bi bi-envelope me-1"></i>SMTP</a></li>
      <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-notifications"><i class="bi bi-bell me-1"></i>Notifications</a></li>
      <?php if($adminRole === 'super-admin'): ?>
      <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-directory"><i class="bi bi-building-lock me-1"></i>Directory sign-in</a></li>
      <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-retention"><i class="bi bi-clock-history me-1"></i>History</a></li>
      <?php endif; ?>
    </ul>
    <div class="tab-content" id="settings-tab-content">

      <?php if($adminRole === 'super-admin'): ?>
      <!-- Retention Tab -->
      <div class="tab-pane fade" id="tab-retention">
        <form id="retention-form" class="directory-form">
          <div class="mb-3">
            <label class="form-label" for="traffic_days">Keep traffic history and failed sign-ins for (days)</label>
            <input type="number" class="form-control retention-days" id="traffic_days" min="1" max="730" required/>
            <div class="form-text">10-second detail is kept for 2 days, then 5-minute averages. <span id="retention-info"></span></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="log_days">Keep the connection log for (days)</label>
            <input type="number" class="form-control retention-days" id="log_days" min="0" max="3650" required/>
            <div class="form-text">0 keeps it forever. This also affects the totals on the Logs page.</div>
          </div>
          <button type="submit" class="btn btn-primary" id="retention-save-btn"><i class="bi bi-floppy me-1"></i>Save</button>
        </form>
      </div>
      <?php endif; ?>

      <?php if($adminRole === 'super-admin'): ?>
      <!-- Directory Tab -->
      <div class="tab-pane fade" id="tab-directory">
        <form id="auth-form" class="directory-form">
          <p class="text-muted small">
            VPN users can sign in with a directory account. Users who are not listed yet are added at their first successful sign-in:
            short names such as <code>jdoe</code> use Active Directory, and email-style names use Entra ID.
            To block one person here, disable the user. A deleted user is added again at the next sign-in.
          </p>

          <div class="form-check form-switch mt-4 mb-2">
            <input class="form-check-input" type="checkbox" id="ad_enabled"/>
            <label class="form-check-label fw-semibold" for="ad_enabled">Active Directory</label>
          </div>
          <div id="ad-no-ldap" class="alert alert-warning small d-none">
            The PHP LDAP extension is missing. Run <code>sudo installation/enable-directory-auth.sh</code> on the server first.
          </div>
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label" for="ad_hosts">Domain controllers</label>
              <input type="text" class="form-control" id="ad_hosts" placeholder="dc1.corp.example.com dc2.corp.example.com"/>
              <div class="form-text">Always LDAPS, port 636. This server must trust the controllers' certificate authority.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="ad_domain">Short domain name</label>
              <input type="text" class="form-control" id="ad_domain" placeholder="CORP"/>
            </div>
            <div class="col-12">
              <label class="form-label" for="ad_base_dn">Base DN</label>
              <input type="text" class="form-control" id="ad_base_dn" placeholder="DC=corp,DC=example,DC=com"/>
            </div>
            <div class="col-12">
              <label class="form-label" for="ad_group_dn">VPN access group DN</label>
              <input type="text" class="form-control" id="ad_group_dn" placeholder="CN=VPN Users,OU=Groups,DC=corp,DC=example,DC=com"/>
              <div class="form-text">Only members can connect. Nested groups count. A user's primary group does not.</div>
            </div>
          </div>

          <div class="form-check form-switch mt-5 mb-2">
            <input class="form-check-input" type="checkbox" id="entra_enabled"/>
            <label class="form-check-label fw-semibold" for="entra_enabled">Entra ID (Azure AD)</label>
          </div>
          <div class="alert alert-warning small">
            In the Azure enterprise application, set <strong>Assignment required</strong> to <strong>Yes</strong> and assign your VPN users.
            If it is No, everyone in your tenant can connect.
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="entra_tenant_id">Directory (tenant) ID</label>
              <input type="text" class="form-control font-monospace" id="entra_tenant_id"/>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="entra_client_id">Application (client) ID</label>
              <input type="text" class="form-control font-monospace" id="entra_client_id"/>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="entra_client_secret">Client secret <span class="text-muted small" id="entra-secret-note"></span></label>
              <input type="password" class="form-control" id="entra_client_secret" autocomplete="new-password"/>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="public_url">Public address of this site</label>
              <input type="url" class="form-control" id="public_url" placeholder="https://vpn.example.com"/>
            </div>
            <div class="col-12 small">Redirect URI to register in Azure (platform: Web): <code id="entra-redirect"></code></div>
          </div>

          <button type="submit" class="btn btn-primary mt-4" id="auth-save-btn"><i class="bi bi-floppy me-1"></i>Save directory settings</button>
        </form>

        <form id="ad-test-form" class="directory-form mt-4 pt-3 border-top">
          <p class="small fw-semibold mb-2">Test an Active Directory sign-in with the saved settings</p>
          <div class="row g-2">
            <div class="col-md-4"><input type="text" class="form-control form-control-sm" id="ad-test-user" placeholder="Username" aria-label="Username" autocomplete="off"/></div>
            <div class="col-md-4"><input type="password" class="form-control form-control-sm" id="ad-test-pass" placeholder="Password" aria-label="Password" autocomplete="new-password"/></div>
            <div class="col-auto"><button type="submit" class="btn btn-sm btn-outline-secondary" id="ad-test-btn">Test sign-in</button></div>
          </div>
          <div class="small mt-2" id="ad-test-result" role="status"></div>
        </form>
      </div>
      <?php endif; ?>

      <!-- SMTP Tab -->
      <div class="tab-pane fade show active" id="tab-smtp">
        <form id="smtp-form" class="row g-3" style="max-width:640px">
          <div class="col-md-8">
            <label class="form-label">SMTP Host</label>
            <input type="text" class="form-control" name="smtp_host" id="smtp_host" placeholder="smtp.gmail.com" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <div class="col-md-4">
            <label class="form-label">Port</label>
            <input type="number" class="form-control" name="smtp_port" id="smtp_port" value="587" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <div class="col-md-6">
            <label class="form-label">Username</label>
            <input type="text" class="form-control" name="smtp_user" id="smtp_user" autocomplete="off" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <div class="col-md-6">
            <label class="form-label">Password <span class="text-muted small">(leave blank to keep)</span></label>
            <input type="password" class="form-control" name="smtp_pass" id="smtp_pass" autocomplete="new-password" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <div class="col-md-8">
            <label class="form-label">From Address</label>
            <input type="email" class="form-control" name="smtp_from" id="smtp_from" placeholder="noreply@example.com" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <div class="col-md-4">
            <label class="form-label">Security</label>
            <select class="form-select" name="smtp_secure" id="smtp_secure" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
              <option value="tls">STARTTLS</option>
              <option value="ssl">SSL/TLS</option>
              <option value="none">None</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">From Name</label>
            <input type="text" class="form-control" name="smtp_from_name" id="smtp_from_name" placeholder="OpenVPN Admin" <?= $adminRole!=='super-admin'?'readonly':'' ?>/>
          </div>
          <?php if($adminRole === 'super-admin'): ?>
          <div class="col-12 d-flex gap-2 flex-wrap align-items-center">
            <button type="submit" class="btn btn-primary" id="smtp-save-btn">
              <i class="bi bi-floppy me-1"></i>Save SMTP Settings
            </button>
            <div class="input-group" style="max-width:300px">
              <input type="email" class="form-control form-control-sm" id="smtp-test-email" placeholder="test@example.com"/>
              <button type="button" class="btn btn-sm btn-outline-secondary" id="smtp-test-btn">
                <i class="bi bi-send me-1"></i>Send Test
              </button>
            </div>
          </div>
          <?php endif; ?>
          <div class="col-12" id="smtp-status"></div>
        </form>
      </div>

      <!-- Notifications Tab -->
      <div class="tab-pane fade" id="tab-notifications">
        <p class="text-muted small mb-3">
          Email notifications are sent to the user's registered email address.
          Connect/disconnect notifications require the OpenVPN scripts to call
          <code>php /var/www/openvpn-admin/include/notify.php</code>.
        </p>
        <form id="notif-form" style="max-width:400px">
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_connect" name="notify_connect" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_connect">
              <strong>On Connect</strong><br>
              <span class="text-muted small">Email user when they connect to VPN</span>
            </label>
          </div>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_disconnect" name="notify_disconnect" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_disconnect">
              <strong>On Disconnect</strong><br>
              <span class="text-muted small">Email user when they disconnect from VPN</span>
            </label>
          </div>
          <div class="form-check form-switch mb-4">
            <input class="form-check-input" type="checkbox" id="notify_expiry" name="notify_expiry" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_expiry">
              <strong>Account Expiry</strong><br>
              <span class="text-muted small">Email user 7 days before their account expires</span>
            </label>
          </div>

          <hr/>
          <p class="small fw-semibold mb-1"><i class="bi bi-bell me-1"></i>Admin Notifications (in-app bell)</p>
          <p class="text-muted small mb-3">Control which user events create notifications for super-admins.</p>

          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_admin_user_add" name="notify_admin_user_add" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_admin_user_add">
              <strong>User Added</strong><br>
              <span class="text-muted small">Notify super-admins when a new user is created</span>
            </label>
          </div>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_admin_user_edit" name="notify_admin_user_edit" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_admin_user_edit">
              <strong>User Edited</strong><br>
              <span class="text-muted small">Notify super-admins when a user's details are changed</span>
            </label>
          </div>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_admin_user_delete" name="notify_admin_user_delete" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_admin_user_delete">
              <strong>User Deleted</strong><br>
              <span class="text-muted small">Notify super-admins when a user is removed</span>
            </label>
          </div>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notify_admin_ban" name="notify_admin_ban" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_admin_ban">
              <strong>IP Banned</strong><br>
              <span class="text-muted small">Notify super-admins when an IP is banned via Fail2Ban</span>
            </label>
          </div>
          <div class="form-check form-switch mb-4">
            <input class="form-check-input" type="checkbox" id="notify_admin_unban" name="notify_admin_unban" <?= $adminRole!=='super-admin'?'disabled':'' ?>>
            <label class="form-check-label" for="notify_admin_unban">
              <strong>IP Unbanned</strong><br>
              <span class="text-muted small">Notify super-admins when an IP is unbanned</span>
            </label>
          </div>

          <?php if($adminRole === 'super-admin'): ?>
          <button type="submit" class="btn btn-primary" id="notif-save-btn">
            <i class="bi bi-floppy me-1"></i>Save Notification Settings
          </button>
          <?php endif; ?>
          <div id="notif-status" class="mt-2"></div>
        </form>
      </div>
    </div>
  </div>

  <!-- ═══════════════ FAIL2BAN ═══════════════ -->
  <div id="page-fail2ban" class="tab-pane-page <?= $page==='fail2ban'?'active':'' ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="mb-0 fw-semibold"><i class="bi bi-shield-x me-2 text-danger"></i>Fail2Ban</h6>
      <div class="d-flex gap-2">
        <button class="btn btn-sm btn-outline-secondary" id="btn-refresh-fail2ban">
          <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
        <?php if($adminRole === 'super-admin'): ?>
        <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#modal-ban-ip">
          <i class="bi bi-shield-x me-1"></i>Ban IP
        </button>
        <?php endif; ?>
      </div>
    </div>

    <div id="fail2ban-sudo-note" class="alert alert-info d-none small">
      <i class="bi bi-info-circle me-2"></i>
      Grant the web server sudo access to fail2ban-client:
      <pre class="mb-0 mt-1 bg-dark text-light p-2 rounded small">echo "www-data ALL=(ALL) NOPASSWD: /usr/bin/fail2ban-client" | sudo tee /etc/sudoers.d/openvpn-admin-fail2ban
sudo chmod 440 /etc/sudoers.d/openvpn-admin-fail2ban</pre>
    </div>

    <!-- Summary stats -->
    <div class="row g-3 mb-3" id="fail2ban-summary" style="display:none!important">
      <div class="col-auto">
        <div class="stat-card">
          <div class="stat-value text-danger" id="f2b-total-banned">–</div>
          <div class="stat-label">Currently Banned</div>
        </div>
      </div>
      <div class="col-auto">
        <div class="stat-card">
          <div class="stat-value" id="f2b-jail-count">–</div>
          <div class="stat-label">Active Jails</div>
        </div>
      </div>
      <div class="col-auto">
        <div class="stat-card stat-disabled">
          <div class="stat-value" id="f2b-total-failed">–</div>
          <div class="stat-label">Currently Failing</div>
        </div>
      </div>
    </div>

    <div id="fail2ban-status">
      <div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>
    </div>
  </div>

</div><!-- /.tab-content -->


<!-- ═══════════ MODALS ═══════════ -->

<!-- Add User Modal -->
<div id="modal-user-add" class="modal fade" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Add User</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" id="modal-user-add-username" class="form-control" autofocus/>
        </div>
        <div class="mb-3">
          <label class="form-label" for="modal-user-add-source">Sign-in method</label>
          <select id="modal-user-add-source" class="form-select">
            <option value="local">Local password</option>
            <option value="ad">Active Directory</option>
            <option value="entra">Entra ID (Microsoft)</option>
          </select>
          <div class="form-text d-none" id="modal-user-add-source-note"></div>
        </div>
        <div class="mb-3" id="modal-user-add-password-row">
          <label class="form-label">Password</label>
          <input type="password" name="password" id="modal-user-add-password" class="form-control"/>
        </div>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" name="mail" id="modal-user-add-mail" class="form-control" placeholder="Optional"/>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="modal-user-add-save">
          <i class="bi bi-person-plus me-1"></i>Add User
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Edit User Modal -->
<div id="modal-user-edit" class="modal fade" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit User</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="edit-user-pk"/>
        <div class="mb-3">
          <label class="form-label" for="edit-user-source">Sign-in method</label>
          <select id="edit-user-source" class="form-select">
            <option value="local">Local password</option>
            <option value="ad">Active Directory</option>
            <option value="entra">Entra ID (Microsoft)</option>
          </select>
          <div class="form-text">Changing this removes the old password or directory link. After switching to a local password, use Reset to set one.</div>
        </div>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" id="edit-user-mail" class="form-control"/>
        </div>
        <div class="mb-3">
          <label class="form-label">Phone</label>
          <input type="text" id="edit-user-phone" class="form-control"/>
        </div>
        <div class="mb-3">
          <label class="form-label">Start Date</label>
          <input type="date" id="edit-user-start" class="form-control"/>
        </div>
        <div class="mb-3">
          <label class="form-label">End Date</label>
          <input type="date" id="edit-user-end" class="form-control"/>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="modal-user-edit-save">
          <i class="bi bi-floppy me-1"></i>Save
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Reset Password Modal -->
<div id="modal-reset-pass" class="modal fade" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-key me-2"></i>Reset Password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">New Password</label>
          <input type="password" id="modal-reset-pass-input" class="form-control" autofocus/>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-warning" id="modal-reset-pass-save">
          <i class="bi bi-key me-1"></i>Reset
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Edit Admin Email Modal -->
<div id="modal-admin-edit" class="modal fade" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Admin Email</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="edit-admin-pk"/>
        <div class="mb-3">
          <label class="form-label">Email Address</label>
          <input type="email" id="edit-admin-mail" class="form-control" placeholder="admin@example.com" autofocus/>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="modal-admin-edit-save">
          <i class="bi bi-floppy me-1"></i>Save
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Add Admin Modal -->
<div id="modal-admin-add" class="modal fade" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-gear me-2"></i>Add Admin</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" id="modal-admin-add-username" class="form-control" autofocus/>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" id="modal-admin-add-password" class="form-control"/>
        </div>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" id="modal-admin-add-mail" class="form-control" placeholder="Optional"/>
        </div>
        <div class="mb-3">
          <label class="form-label">Role</label>
          <select id="modal-admin-add-role" class="form-select">
            <option value="super-admin">Super Admin</option>
            <option value="read-only">Read Only</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="modal-admin-add-save">
          <i class="bi bi-person-plus me-1"></i>Add Admin
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Confirm Delete Modal -->
<div id="modal-confirm-delete" class="modal fade" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-trash text-danger me-2"></i>Confirm Delete</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        Delete <strong id="modal-confirm-delete-name"></strong>? This cannot be undone.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="modal-confirm-delete-ok">
          <i class="bi bi-trash me-1"></i>Delete
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Generate Certificate Modal -->
<div id="modal-cert-add" class="modal fade" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-patch-plus me-2"></i>Generate Certificate</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Common Name (username)</label>
          <input type="text" id="modal-cert-cn" class="form-control" placeholder="e.g. john.doe" autofocus
                 pattern="[a-zA-Z0-9._-]+" title="Letters, numbers, dots, hyphens, underscores only"/>
          <div class="form-text">Must match the VPN username. Alphanumeric, dots, hyphens, underscores only.</div>
        </div>
        <div id="cert-gen-output" class="d-none">
          <label class="form-label text-muted small">Output</label>
          <pre id="cert-gen-pre" class="bg-dark text-light p-2 rounded small" style="max-height:200px;overflow:auto"></pre>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="modal-cert-gen-btn">
          <i class="bi bi-cpu me-1"></i>Generate
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Ban IP Modal (Fail2Ban) -->
<div id="modal-ban-ip" class="modal fade" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-shield-x me-2 text-danger"></i>Ban IP Address</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">IP Address</label>
          <input type="text" id="ban-ip-address" class="form-control font-monospace" placeholder="e.g. 1.2.3.4 or 2001:db8::1" autofocus/>
        </div>
        <div class="mb-3">
          <label class="form-label">Jail</label>
          <select id="ban-ip-jail" class="form-select">
            <option value="">— select jail —</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="fail2ban-ban-save">
          <i class="bi bi-shield-x me-1"></i>Ban
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Profile Edit Modal -->
<div id="modal-profile-edit" class="modal fade" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-circle me-2"></i>Edit Profile</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Email Address</label>
          <input type="email" id="profile-mail" class="form-control" placeholder="your@email.com"/>
        </div>
        <div class="mb-3">
          <label class="form-label" for="profile-timezone">Timezone</label>
          <select id="profile-timezone" class="form-select">
            <option value="">Automatic (from browser)</option>
            <?php
              $zones = [];
              foreach (timezone_identifiers_list() as $z) $zones[strstr($z, '/', true) ?: 'Other'][] = $z;
              foreach ($zones as $region => $list) {
                echo '<optgroup label="' . $region . '">';
                foreach ($list as $z) echo '<option value="' . $z . '">' . str_replace('_', ' ', $z) . '</option>';
                echo '</optgroup>';
              }
            ?>
          </select>
          <div class="form-text">Used for all times you see here. This browser is set to <span id="profile-browser-zone"></span>.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="profile-clock">Time format</label>
          <select id="profile-clock" class="form-select">
            <option value="24">24-hour (21:42:52)</option>
            <option value="12">12-hour (9:42:52 PM)</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="profile-save">
          <i class="bi bi-floppy me-1"></i>Save
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Send Config Email Modal -->
<div id="modal-send-config" class="modal fade" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-envelope me-2"></i>Email Config</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="send-config-cn"/>
        <div class="mb-2">
          <label class="form-label">Recipient Email</label>
          <input type="email" id="send-config-email" class="form-control" placeholder="user@example.com"/>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="send-config-btn">
          <i class="bi bi-send me-1"></i>Send
        </button>
      </div>
    </div>
  </div>
</div>
