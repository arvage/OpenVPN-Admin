<?php
session_start();
require dirname(__FILE__) . '/../include/connect.php';
require dirname(__FILE__) . '/../include/functions.php';

header('Content-Type: text/javascript; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$valid_pages = ['dashboard','users','logs','admins','configs','filename','certificates','settings','fail2ban','history'];
$page        = (isset($_GET['page']) && in_array($_GET['page'], $valid_pages, true))
                ? $_GET['page'] : 'dashboard';
$adminRole   = !empty($_SESSION['admin_id']) ? getCurrentAdminRole($bdd) : null;
$time        = $adminRole ? getCurrentAdminTimeSettings($bdd) : ['timezone' => null, 'clock' => '24'];
?>
window.ADMIN_ROLE   = <?= json_encode($adminRole) ?>;
window.CURRENT_PAGE = <?= json_encode($page) ?>;
window.ADMIN_TIMEZONE = <?= json_encode($time['timezone']) ?>;
window.ADMIN_CLOCK    = <?= json_encode($time['clock']) ?>;
window.CSRF_TOKEN   = <?= json_encode(generateCsrfToken()) ?>;
