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
require_once __DIR__ . '/lib/customer.oidc.php';

function sendForgot($error,$forgotString) {
    header("Content-type: text/xml");
    echo "<response><error>$error</error><forgotString><![CDATA[$forgotString]]></forgotString></response>";
    die();
}

function pendingSignupCard($db, $email, $card_id = null) {
    $sql = "SELECT c.id, c.username, c.uipass, c.loginkey FROM cc_card c WHERE c.email=BINARY ? AND c.status=3
        AND c.id_diller=0 AND c.loginkey<>'' AND c.loginkey NOT LIKE 'oidc.%'
        AND NOT EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=c.id)";
    $params = array($email);
    if ($card_id !== null) {
        $sql .= ' AND c.id=?';
        $params[] = $card_id;
    }
    $result = $db->Execute($sql . ' ORDER BY c.id LIMIT 1', $params);
    if (!$result) sendForgot(7, gettext('Registration could not be completed. Please check your details and try again.'));
    return $result->fetchRow();
}

// Dealer-created customers always use the original registration flow.
$dealer_signup = has_rights(ACX_DISTRIBUTION);
$ordinary_resend = isset($_POST['form_action']) && $_POST['form_action'] === 'resend_activation';
$expired_activation = gettext('This activation email request has already been processed or has expired. Please check your inbox.');
if ($ordinary_resend) {
    $registration = isset($_POST['registration']) && is_string($_POST['registration']) ? $_POST['registration'] : '';
    $pending = isset($_SESSION['signup_results'][$registration]) ? $_SESSION['signup_results'][$registration] : null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $dealer_signup || has_rights(ACX_ACCESS) || isset($_POST['external'])
        || !isset($pending['activation_form']) || empty($pending['retry'])) {
        sendForgot(7, $expired_activation);
    }
    if (isset($_SESSION['date_mail']) && time() - $_SESSION['date_mail'] < 20) {
        sendForgot(6, gettext('Please wait 1 minute before making any other request!'));
    }
}
if (!$dealer_signup) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['form_action']) || ($_POST['form_action'] !== 'add' && !$ordinary_resend)) {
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
        $registration = $_POST['external'];
        if (!isset($_SESSION['oidc_pending']) && isset($_SESSION['signup_results'][$registration]['provider'], $_POST['email'])
            && $_POST['email'] === $_SESSION['signup_results'][$registration]['email']) {
            header('Location: signup_confirmation.php?registration=' . $registration . '&resend=1', true, 307);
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
    $activation_token = 'oidc.' . CustomerOidc::random();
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

$signup_card = false;
if (!$dealer_signup) {
    try {
        CustomerOidc::validateLocation($HD_Form->DBHandle, $country, $id_timezone);
    } catch (Exception $error) {
        sendForgot(7, gettext('Choose a valid country and timezone.'));
    }
    if (!$external_signup) {
        $signup_form = compact('email', 'fullname', 'country', 'id_timezone');
        if (!$ordinary_resend && isset($_SESSION['signup_results'])) {
            foreach ($_SESSION['signup_results'] as $token => $previous) {
                if (isset($previous['activation_form']) && $previous['activation_form'] === $signup_form && $previous['language'] === $language) {
                    if (!empty($previous['retry']) && time() - $_SESSION['date_mail'] >= 20) {
                        unset($_SESSION['signup_results'][$token]['retry']);
                    }
                    header('Location: signup_confirmation.php?registration=' . $token, true, 303);
                    exit;
                }
            }
        }
    } else {
        try {
            CustomerOidc::checkCsrf(isset($_POST['csrf']) ? $_POST['csrf'] : null);
        } catch (Exception $error) {
            sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
        }
    }
    // MySQL 5.5 keeps one named lock per connection. One lock per database covers both
    // competing forms for a mailbox and concurrent signups for one subject with different addresses.
    $db = $HD_Form->DBHandle;
    if ((int)$db->GetOne("SELECT GET_LOCK(CONCAT('signup:', SHA1(DATABASE())), 5)") !== 1) {
        sendForgot(9, gettext('Wait for answer, please.'));
    }
    register_shutdown_function(function () use ($db) {
        $db->Execute("SELECT RELEASE_LOCK(CONCAT('signup:', SHA1(DATABASE())))");
    });
    if (!$external_signup) {
        $previous_email = $ordinary_resend ? $pending['email'] : $email;
        $card = pendingSignupCard($db, $previous_email, $ordinary_resend ? $pending['card_id'] : null);
        if ($ordinary_resend && (!$card || $card[1] !== $pending['cardnumber'] || $card[2] !== $pending['password'])) {
            unset($_SESSION['signup_results'][$registration]);
            sendForgot(7, $expired_activation);
        }
        if (!$card || $email !== $previous_email) {
            $claimed = $db->Execute("SELECT id FROM cc_card WHERE id_diller=0 AND loginkey<>'' AND LOWER(TRIM(email))=LOWER(?)
                AND (loginkey LIKE 'oidc.%' OR EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)) LIMIT 1", array($email));
            if (!$claimed) sendForgot(7, gettext('Registration could not be completed. Please check your details and try again.'));
            if ($claimed->fetchRow()) sendForgot(7, $expired_activation);
        }
        if ($card) {
            if (!$ordinary_resend) {
                // A registration resumed by mailbox must invalidate any password shown to the previous browser.
                $registration = CustomerOidc::random();
                $pending = array('card_id' => (int)$card[0], 'cardnumber' => $card[1], 'dealer_id' => 0, 'password' => MDP_STRING(10));
            }
            if (!$ordinary_resend || $signup_form !== $pending['activation_form'] || $language !== $pending['language']) {
                CustomerInput::form($HD_Form, true);
                $key = $email === $previous_email ? $card[3] : MDP_STRING(20);
                $updated = $db->Execute('UPDATE cc_card SET firstname=?, lastname=?, country=?, id_timezone=?, email=?, language=?, loginkey=?, uipass=?
                    WHERE id=? AND username=? AND status=3 AND id_diller=0 AND email=BINARY ? AND BINARY uipass=?',
                    array($firstname, $lastname, $country, $id_timezone, $email, $language, $key, $pending['password'],
                        $card[0], $card[1], $previous_email, $card[2]));
                if (!$updated) sendForgot(7, gettext('Registration could not be completed. Please check your details and try again.'));
                if ($db->Affected_Rows() !== 1) {
                    $current = pendingSignupCard($db, $email, $card[0]);
                    if (!$current || $current[2] !== $pending['password']) sendForgot(7, $expired_activation);
                }
            }
            $pending['activation_form'] = $signup_form;
            $pending['email'] = $email;
            $pending['language'] = $language;
            $_SESSION['signup_results'][$registration] = $pending;
            header('Location: signup_confirmation.php?registration=' . $registration, true, $ordinary_resend ? 307 : 303);
            exit;
        }
    }
}

if ($external_signup) {
    try {
        if (CustomerOidc::findCard($db, $external_identity)) throw new RuntimeException('Identity already registered');
        $signup_card = CustomerOidc::cardByEmail($db, $external_identity);
        if (isset($external_identity['signup_card_id']) && (!$signup_card || $signup_card['id'] != $external_identity['signup_card_id'])) {
            throw new RuntimeException('Pending registration has changed');
        }
        if ($signup_card) {
            if (!$signup_card['pending_signup']) throw new RuntimeException('Use the existing account to link this identity');
            CustomerInput::form($HD_Form, true);
            $saved = $db->Execute('UPDATE cc_card SET firstname=?, lastname=?, country=?, id_timezone=?, email=?, language=?, uipass=?, loginkey=?, oidc_signup=?
                WHERE id=? AND status=3 AND id_diller=0 AND TRIM(email)=BINARY ? AND loginkey=?
                AND NOT EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)',
                array($firstname, $lastname, $country, $id_timezone, $signup_email, $language, $pass, CustomerOidc::signupKey($activation_token),
                    CustomerOidc::signupData($external_identity, $signup_card['id'], $activation_token),
                    $signup_card['id'], $signup_card['mailbox'], $signup_card['loginkey']));
            if (!$saved || $db->Affected_Rows() != 1) throw new RuntimeException('Pending registration has changed');
            if ($external_identity['email_verified_for_link'] && !CustomerOidc::confirmSignup($db, $activation_token, $A2B->config)) {
                throw new RuntimeException('Cannot complete registration');
            }
        }
        $HD_Form->FG_ADDITION_BOUND_VALUES['email'] = $signup_email;
    } catch (Exception $error) {
        sendForgot(7, gettext('Registration could not continue. Choose a valid country and timezone. If you already have an account, sign in with your login and password and link the external account in settings.'));
    }
}

if ($dealer_signup && ($id != "" || !is_null($id))) {
	$HD_Form->FG_EDITION_CLAUSE = str_replace("%id", "$id", $HD_Form->FG_EDITION_CLAUSE);
}

// Registration still has to prepare its session and send the registration email.
$HD_Form->FG_ADDITION_POPUP_DEFERRED = true;
$list = $signup_card ? null : $HD_Form->perform_action($form_action);

if ($form_action == "add" && ($signup_card || $HD_Form->is_add_saved())) {
	$registration = $external_signup ? $external_identity['form_id'] : CustomerOidc::random();
	$signup = array(
		'card_id' => (int)($signup_card ? $signup_card['id'] : $HD_Form->RESULT_QUERY),
		'cardnumber' => $signup_card ? $signup_card['username'] : $maxi,
		'dealer_id' => $dealer_signup ? (int)$_SESSION['card_id'] : 0,
		'popup' => $dealer_signup && $HD_Form->is_popup_add_request(),
		'email' => $HD_Form->FG_ADDITION_BOUND_VALUES['email'], 'language' => $language
	);
	if ($external_signup) {
		$signup['provider'] = $external_identity['provider'];
		if (!$signup_card && $status !== 3) {
			try {
				CustomerOidc::link($db, $external_identity, $HD_Form->RESULT_QUERY);
			} catch (Exception $error) {
				// The local account exists: send its final registration mail and allow
				// the owner to retry linking from account settings without creating it again.
				$signup['link_failed'] = true;
				error_log('Cannot link newly registered customer external identity');
			}
		} else {
			if (!$signup_card) {
				// The INSERT reserved the OIDC key. Bind the verified claims to its new card ID.
				try {
					$saved = $db->Execute('UPDATE cc_card SET oidc_signup=? WHERE id=? AND status=3 AND email=BINARY ? AND loginkey=?',
						array(CustomerOidc::signupData($external_identity, $signup['card_id'], $activation_token), $signup['card_id'], $signup_email, $loginkey));
					if (!$saved || $db->Affected_Rows() != 1) throw new RuntimeException('Cannot save pending registration');
				} catch (Exception $error) {
					sendForgot(7, gettext('Registration could not be completed. Please check your details and try again.'));
				}
			}
			$signup['submitted'] = time();
			if (!$external_identity['email_verified_for_link']) $signup['activation_token'] = $activation_token;
		}
		unset($_SESSION['oidc_pending']);
	} else {
		$signup['login'] = $maxi2;
		$signup['password'] = $pass;
		if (!$dealer_signup && $status === 3) $signup['activation_form'] = $signup_form;
	}
	$_SESSION['signup_results'][$registration] = $signup;
	header('Location: signup_confirmation.php?registration=' . $registration, true, 303);
	exit;
}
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
