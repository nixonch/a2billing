<?php

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

if (getcwd() === __DIR__) chdir(dirname(__DIR__));
include './lib/customer.defines.php';
require_once __DIR__ . '/../lib/customer.email-login.php';
$reset = isset($_GET['reset']) && $_GET['reset'] === '1';
if ($reset && empty($A2B->config['signup']['enable_forgot_password'])) CustomerForms::deny();
$route = 'fastsignin' . ($reset ? '?reset=1' : '');
if (!CustomerForms::$onForms) {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') CustomerForms::deny();
    // Browsers retain the mail fragment across this HTTP redirect.
    header('Location: ' . CustomerForms::url($route), true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!isset($_GET['frame'])) {
        CustomerForms::resumeInFrame($route . ($reset ? '&' : '?') . 'frame=1', true);
        exit;
    }
    if (empty($_SESSION['email_login_csrf'])) $_SESSION['email_login_csrf'] = bin2hex(a2b_random_bytes(32));
    header('Content-Type: text/html; charset=UTF-8');
    // The email contains only an ordinary link. Submit its fragment from our own
    // page so that mail scanners fetching the link cannot consume its token.
    echo '<!doctype html><html><head><meta charset="utf-8"><title>' . gettext('Sign in') . '</title></head><body>';
    echo '<form method="post" action="fastsignin' . ($reset ? '?reset=1' : '') . '" id="email-login">';
    echo '<input type="hidden" name="token" id="token">';
    echo '<input type="hidden" name="csrf" value="' . $_SESSION['email_login_csrf'] . '"></form>';
    echo '<noscript><a href="index">' . gettext('Sign in') . '</a></noscript>';
    echo '<script>var token=location.hash.slice(1);history.replaceState(null,"","fastsignin' . ($reset ? '?reset=1' : '') . '");'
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
        $grant = CustomerEmailLogin::beginReset(DbConnect(), isset($_POST['token']) ? $_POST['token'] : null);
        if ($grant) {
            $indexInput = array('action' => 'password_reset_open', 'reset_grant' => $grant,
                'csrf' => $_SESSION['email_login_csrf']);
        }
    } else {
        $cardId = CustomerEmailLogin::consume(DbConnect(), isset($_POST['token']) ? $_POST['token'] : null);
        if ($cardId) {
            include './lib/customer.module.access.php';
            if (customer_external_login($cardId)) {
                header('Location: userinfo', true, 303);
                exit;
            }
        }
    }
} catch (Exception $error) {
    // Never log the token or a database exception containing its digest.
    error_log('Customer email sign-in failed (' . get_class($error) . ')');
}
// Render the result in this response; another tab must not inherit its state.
$_GET = array();
$_POST = $indexInput;
include './index.php';
