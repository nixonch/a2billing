<?php

/* vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4: */

/**
 * This file is part of A2Billing (http://www.a2billing.net/)
 *
 * A2Billing, Commercial Open Source Telecom Billing platform,   
 * powered by Star2billing S.L. <http://www.star2billing.com/>
 * 
 * @copyright   Copyright (C) 2004-2009 - Star2billing S.L. 
 * @author      Belaid Arezqui <areski@gmail.com>
 * @license     http://www.fsf.org/licensing/licenses/agpl-3.0.html
 * @package     A2Billing
 *
 * Software License Agreement (GNU Affero General Public License)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 * 
 * 
**/


include ("./lib/customer.defines.php");
include ("./lib/customer.module.access.php");
include ("./lib/Form/Class.FormHandler.inc.php");
require_once __DIR__ . '/../common/lib/customer.oidc.php';

function sendForgot($error,$forgotString) {
    header("Content-type: text/xml");
    echo "<response><error>$error</error><forgotString><![CDATA[$forgotString]]></forgotString></response>";
    die();
}

// Dealer-created customers always use the original registration flow.
$dealer_signup = has_rights(ACX_DISTRIBUTION);
if (!$dealer_signup) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['form_action']) || $_POST['form_action'] !== 'add') {
        header('Location: index', true, 303);
        exit;
    }
    $_POST = array_intersect_key($_POST, array_flip(array('form_action', 'fullname', 'email', 'country', 'id_timezone', 'external', 'csrf')));
    $_GET = array();
}
$external_signup = !has_rights(ACX_ACCESS) && isset($_POST['external']);
if ($external_signup) {
    header('Cache-Control: no-store');
    $external_identity = CustomerOidc::pending($A2B->config, $_POST['external']);
    if (!$external_identity) {
        if (!isset($_SESSION['oidc_pending']) && isset($_SESSION['id_signup'], $_SESSION['oidc_signup_email'], $_POST['email'])
            && $_POST['email'] === $_SESSION['oidc_signup_email']) {
            // A spent form can only request mail for the card already saved in this session.
            header('Location: signup_confirmation.php?resend=1', true, 307);
            exit;
        }
        sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
    }
    if (empty($external_identity['email_verified'])) {
        sendForgot(7, gettext('The service did not provide a verified email address. Use regular registration or another external account.'));
    }
    $signup_email = $external_identity['email'];
    if (!isset($_POST['email']) || $_POST['email'] !== $signup_email) {
        sendForgot(7, gettext('Use the email address confirmed by the service, or use regular registration with a different email address.'));
    }
    if (!a2b_valid_card_email($signup_email)) {
        sendForgot(7, gettext('Registration requires a single valid email address of up to 70 characters. Choose another external account or register with a different address.'));
    }
}

if (!isset ($form_action))
	$form_action = "ask-add";

if (!isset ($action))
	$action = $form_action;


include ("./form_data/FG_var_signup.inc");
include ("./lib/customer.smarty.php");

if (!($A2B->config["signup"]['enable_signup'] && $countryregion['country_name']!='China' && !$_SESSION['card_id']) && !has_rights(ACX_DISTRIBUTION)) {
	Header ("HTTP/1.0 401 Unauthorized");
	Header ("Location: PP_error.php?c=accessdenied");
	die();
}

$HD_Form->setDBHandler(DbConnect());
$HD_Form->init();

if (!$dealer_signup) {
    try {
        CustomerOidc::validateLocation($HD_Form->DBHandle, $country, $id_timezone);
    } catch (Exception $error) {
        sendForgot(7, gettext('Choose a valid country and timezone.'));
    }
    if (!$external_signup) {
        $signup_form = compact('email', 'fullname', 'country', 'id_timezone');
        if (isset($_SESSION['id_signup'], $_SESSION['signup_activation_form']) && $_SESSION['signup_activation_form'] === $signup_form) {
            header('Location: signup_confirmation.php', true, 303);
            exit;
        }
    }
}

$external_lock = null;
if ($external_signup) {
    try {
        CustomerOidc::checkCsrf(isset($_POST['csrf']) ? $_POST['csrf'] : null);
        $external_lock = 'oidc:' . substr(hash('sha256', $external_identity['issuer'] . "\0" . $external_identity['subject']), 0, 59);
        $lock = $HD_Form->DBHandle->Execute('SELECT GET_LOCK(?, 0)', array($external_lock));
        if (!$lock || !($locked = $lock->fetchRow()) || (int)$locked[0] !== 1) throw new RuntimeException('Registration in progress');
        if (CustomerOidc::findCard($HD_Form->DBHandle, $external_identity)) throw new RuntimeException('Identity already registered');
        $existing = $HD_Form->DBHandle->Execute('SELECT id FROM cc_card WHERE email=?', array($signup_email));
        if (!$existing || $existing->fetchRow()) throw new RuntimeException('Use the existing account to link this identity');
        $HD_Form->FG_ADDITION_BOUND_VALUES['email'] = $signup_email;
    } catch (Exception $error) {
        if ($external_lock !== null) $HD_Form->DBHandle->Execute('SELECT RELEASE_LOCK(?)', array($external_lock));
        sendForgot(7, gettext('Registration could not continue. Choose a valid country and timezone. If you already have an account, sign in with your login and password and link the external account in settings.'));
    }
}

if ($dealer_signup && ($id != "" || !is_null($id))) {
	$HD_Form->FG_EDITION_CLAUSE = str_replace("%id", "$id", $HD_Form->FG_EDITION_CLAUSE);
}

// Registration still has to prepare its session and send the registration email.
$HD_Form->FG_ADDITION_POPUP_DEFERRED = true;
$list = $HD_Form->perform_action($form_action);

if ($form_action == "add" && $HD_Form->is_add_saved()) {
	unset ($_SESSION["cardnumber_signup"]);
	$_SESSION["language_code"] = $language;
	$_SESSION["cardnumber_signup"] = $maxi;
	$_SESSION["id_signup"] = $HD_Form->RESULT_QUERY;
	unset($_SESSION['signup_activation_form'], $_SESSION['oidc_signup_card'], $_SESSION['oidc_signup_provider'], $_SESSION['oidc_signup_email']);
	if ($external_signup) {
		$_SESSION['oidc_signup_card'] = (int)$HD_Form->RESULT_QUERY;
		$_SESSION['oidc_signup_provider'] = $external_identity['provider'];
		$_SESSION['oidc_signup_email'] = $signup_email;
		unset($_SESSION['oidc_signup_link_failed']);
		try {
			CustomerOidc::link($HD_Form->DBHandle, $external_identity, $HD_Form->RESULT_QUERY);
		} catch (Exception $error) {
			// The local account exists: send its final registration mail and allow
			// the owner to retry linking from account settings without creating it again.
			$_SESSION['oidc_signup_link_failed'] = true;
			error_log('Cannot link newly registered customer external identity');
		}
		unset($_SESSION['oidc_pending']);
	} elseif (!$dealer_signup && $status === 3) {
		$_SESSION['signup_activation_form'] = $signup_form;
	}
	unset($_SESSION['dealer_signup_popup']);
	if ($HD_Form->is_popup_add_request() && has_rights(ACX_DISTRIBUTION)) {
		$_SESSION['dealer_signup_popup'] = array('customer_id' => (int)$HD_Form->RESULT_QUERY, 'dealer_id' => (int)$_SESSION['card_id']);
	}
	if ($external_lock !== null) $HD_Form->DBHandle->Execute('SELECT RELEASE_LOCK(?)', array($external_lock));
	Header("Location: signup_confirmation.php");
	exit;
}
if ($external_lock !== null) $HD_Form->DBHandle->Execute('SELECT RELEASE_LOCK(?)', array($external_lock));
if (!$dealer_signup) {
    sendForgot(7, gettext('Registration could not be completed. Please check your details and try again.'));
}

// #### HEADER SECTION
$smarty->display('signup_header.tpl');

// #### TOP SECTION PAGE
$HD_Form->create_toppage($form_action);

$HD_Form->create_form($form_action, $list, $id = null);

?>
<script type="text/javascript">
(function () {
    var form = document.getElementById('myForm');
    var fields = form.querySelectorAll('input.form_input_text:not([readonly]), textarea');
    form.autocomplete = 'off';
    for (var i = 0; i < fields.length; i++) {
        // Chrome ignores "off" for addresses. An unrecognized token blocks
        // address autofill; unnamed controls also avoid saved input history.
        fields[i].setAttribute('data-signup-field', fields[i].name);
        fields[i].removeAttribute('name');
        fields[i].autocomplete = 'new-customer';
    }
    form.addEventListener('formdata', function (event) {
        for (var i = 0; i < fields.length; i++) {
            event.formData.append(fields[i].getAttribute('data-signup-field'), fields[i].value);
        }
    });
})();
</script>
<?php

// #### FOOTER SECTION
$smarty->display('signup_footer.tpl');
