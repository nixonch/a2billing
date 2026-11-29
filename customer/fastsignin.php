<?php

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

include './lib/customer.defines.php';
require_once __DIR__ . '/lib/customer.email-login.php';
$reset = isset($_GET['reset']) && $_GET['reset'] === '1';
if ($reset && empty($A2B->config['signup']['enable_forgot_password'])) CustomerForms::deny();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['email_login_csrf'])) $_SESSION['email_login_csrf'] = bin2hex(a2b_random_bytes(32));
    if ($reset && isset($_GET['reset_view']) && is_string($_GET['reset_view'])) {
        // Redeem the view only by a native POST from this sandbox, under its own form session.
        CustomerForms::submit('fastsignin?reset=1', array('reset_view' => $_GET['reset_view'],
            'form_session' => CustomerForms::$handle, 'csrf' => $_SESSION['email_login_csrf']));
    }
    header('Content-Type: text/html; charset=UTF-8');
    // The email contains only an ordinary link. Submit its fragment from our own
    // page so that mail scanners fetching the link cannot consume its token.
    echo '<!doctype html><html><head><meta charset="utf-8"><title>' . gettext('Sign in') . '</title></head><body>';
    echo '<form method="post" action="fastsignin' . ($reset ? '?reset=1' : '') . '" id="email-login">';
    echo '<input type="hidden" name="token" id="token">';
    echo '<input type="hidden" name="form_session" value="' . htmlspecialchars(CustomerForms::$handle, ENT_QUOTES, 'UTF-8') . '">';
    echo '<input type="hidden" name="csrf" value="' . $_SESSION['email_login_csrf'] . '"></form>';
    echo '<noscript><a href="index">' . gettext('Sign in') . '</a></noscript>';
    echo '<script>var token=location.hash.slice(1);history.replaceState(null,"",location.href.split("#")[0]);'
        . 'if(/^[1-9][0-9]*\.[a-f0-9]{64}$/.test(token)){'
        . 'document.getElementById("token").value=token;document.getElementById("email-login").submit();'
        . '}else{location.replace("index");}</script></body></html>';
    exit;
}

$indexInput = array('action' => 'email_login_error');
try {
    if (!isset($_SESSION['email_login_csrf'], $_POST['csrf']) || !is_string($_POST['csrf'])
        || !hash_equals($_SESSION['email_login_csrf'], $_POST['csrf'])) {
        throw new RuntimeException('Invalid form token');
    }
    if ($reset) {
        $grant = isset($_POST['reset_view']) ? CustomerForms::takeEmailResult('reset_grant', $_POST['reset_view'])
            : CustomerEmailLogin::beginReset(DbConnect(), isset($_POST['token']) ? $_POST['token'] : null);
        if ($grant) {
            $indexInput = array('action' => 'password_reset_open', 'reset_grant' => $grant,
                'csrf' => $_SESSION['email_login_csrf']);
        }
    } else {
        $cardId = CustomerEmailLogin::consume(DbConnect(), isset($_POST['token']) ? $_POST['token'] : null);
        if ($cardId) {
            include './lib/customer.module.access.php';
            if (customer_external_login($cardId)) {
                CustomerForms::submit('index', array('forms_ticket' => CustomerForms::loginTicket()));
            }
        }
    }
} catch (Exception $error) {
    // Never log the token or a database exception containing its digest.
    error_log('Customer email sign-in failed (' . get_class($error) . ')');
}
if (!$reset) {
    header('Location: ' . CustomerForms::$portal . 'index?email_login_error=1', true, 303);
    exit;
}
if (!isset($_POST['reset_view'])) {
    $view = CustomerForms::holdEmailResult('reset_grant', isset($indexInput['reset_grant']) ? $indexInput['reset_grant'] : false);
    header('Location: ' . CustomerForms::$portal . 'index?reset_view=' . $view, true, 303);
    exit;
}
// Render the result in this response; another tab must not inherit its state.
$_GET = array();
$_POST = $indexInput;
include './index.php';
