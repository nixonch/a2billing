<?php

include 'lib/customer.defines.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$portal = CustomerForms::$portalOrigin;
if (CustomerForms::$here !== $portal || $_SERVER['REQUEST_METHOD'] !== 'GET') CustomerForms::deny();
$https = strpos($portal, 'https://') === 0;
if ($https) {
    // Only a frame navigation may receive the source of the sandboxed document.
    if (!isset($_SERVER['HTTP_SEC_FETCH_DEST'], $_SERVER['HTTP_SEC_FETCH_MODE'])
        || $_SERVER['HTTP_SEC_FETCH_DEST'] !== 'iframe' || $_SERVER['HTTP_SEC_FETCH_MODE'] !== 'navigate') CustomerForms::deny();
}

$sandbox = $https ? 'sandbox allow-scripts allow-modals; ' : '';
header("Content-Security-Policy: " . $sandbox . "default-src 'none'; script-src 'unsafe-inline';"
    . " style-src " . $portal . "; img-src " . $portal . "; frame-ancestors 'self'; base-uri 'none'");
header('X-Frame-Options: SAMEORIGIN');
include 'lib/customer.module.access.php';
if (!has_rights(ACX_DISTRIBUTION)) CustomerForms::deny();
if (!isset($_GET['idcust']) || !ctype_digit($_GET['idcust'])) CustomerInput::fail('idcust');

$password_column = ($https || empty($A2B->config['webcustomerui']['google_ga4_id'])) ? 'uipass' : 'NULL';
$card = DbConnect()->GetRow("SELECT TRIM(CONCAT_WS(' ', firstname, lastname)) AS name,
    email, username AS cardnumber, useralias AS login, $password_column AS password,
    address, zipcode, city, state, COALESCE(cc_country.countryname, cc_card.country) AS country, phone
    FROM cc_card LEFT JOIN cc_country ON cc_country.countrycode=cc_card.country
    WHERE cc_card.id=? AND id_diller=?", array($_GET['idcust'], $_SESSION['card_id']));
if ($card === false) {
    http_response_code(500);
    exit(gettext('Error loading your account information!'));
}
if (!$card) {
    http_response_code(404);
    exit(gettext('No Such Customer exists.'));
}
$card['portal'] = CustomerForms::$portal;
include 'lib/customer.smarty.php';
$smarty->assign('print_customer_card', $card);
$smarty->assign('auto_print', !isset($_GET['preview']));
$smarty->display('customer_card_print.tpl');
