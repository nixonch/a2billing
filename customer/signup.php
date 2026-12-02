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


include ("lib/customer.defines.php");
include ("./lib/customer.module.access.php");
include ("./lib/Form/Class.FormHandler.inc.php");
require_once __DIR__ . '/lib/customer.oidc.php';

/**
 * Find the highest-ID ordinary signup card awaiting email confirmation for the given address.
 * Eligible cards have no dealer, a nonempty ordinary activation key and no linked external identity.
 *
 * @param ADOConnection $db Database connection.
 * @param string $email Email address to match byte for byte.
 * @param int|string|null $card_id Optional card ID to restrict the lookup to a specific card.
 * @return array|false Row containing id, username, uipass and loginkey in that order, or false if no card matches.
 * @throws RuntimeException If the lookup fails.
 */
function pendingSignupCard($db, $email, $card_id = null) {
    $sql = "SELECT id, username, uipass, loginkey FROM cc_card WHERE email=BINARY ? AND status=3
        AND id_diller=0 AND loginkey<>'' AND loginkey NOT LIKE 'oidc.%'
        AND NOT EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)";
    $params = array($email);
    if ($card_id !== null) {
        $sql .= ' AND id=?';
        $params[] = $card_id;
    }
    $result = $db->Execute($sql . ' ORDER BY id DESC LIMIT 1', $params);
    if (!$result) throw new RuntimeException('Cannot read pending registration');
    return $result->fetchRow();
}

/**
 * Update the profile and password of a card awaiting ordinary email confirmation.
 * The update checks the original username, email, password and activation key.
 * Changing the email address also rotates the activation key.
 *
 * @param ADOConnection $db Database connection.
 * @param array $card Row previously returned by pendingSignupCard().
 * @param string $previous_email Email address used to read the card.
 * @param array $profile Submitted firstname, lastname, country, id_timezone, email and language.
 * @param string $password Password to store on the card.
 * @return bool True if a row was updated or the same pending card already has the requested email
 *              and password. Otherwise false.
 * @throws RuntimeException If the update or the follow-up lookup fails.
 */
function updatePendingSignupCard($db, $card, $previous_email, $profile, $password) {
    $email = $profile['email'];
    $key = $email === $previous_email ? $card[3] : MDP_STRING(20);
    $updated = $db->Execute('UPDATE cc_card SET firstname=?, lastname=?, country=?, id_timezone=?, email=?, language=?, loginkey=?, uipass=?
        WHERE id=? AND username=? AND status=3 AND id_diller=0 AND email=BINARY ? AND BINARY uipass=? AND loginkey=BINARY ?
        AND NOT EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)',
        array($profile['firstname'], $profile['lastname'], $profile['country'], $profile['id_timezone'], $email, $profile['language'],
            $key, $password, $card[0], $card[1], $previous_email, $card[2], $card[3]));
    if (!$updated) throw new RuntimeException('Cannot update pending registration');
    if ($db->Affected_Rows() === 1) return true;
    $current = pendingSignupCard($db, $email, $card[0]);
    return $current && $current[2] === $password;
}

/**
 * Transfer an ordinary signup to the newest pending card for the corrected email.
 *
 * Under table locks, clean up the source card's linked records and delete the source
 * before updating the target. On MyISAM, completed cleanup steps survive a later failure.
 *
 * @param ADOConnection $db Connection holding the signup lock for this database.
 * @param array $source Source row from pendingSignupCard() with id, username, uipass and loginkey.
 * @param string $previous_email Source email address recorded in the receipt.
 * @param array $profile Submitted firstname, lastname, country, id_timezone, email and language.
 * @param string $password New password for the target card.
 * @param array $receipt Session receipt updated by reference after source deletion so a failed target update can be retried.
 * @return array|false Target row as read before the update, or false if the source no longer matches the supplied row.
 * @throws RuntimeException If the target is unavailable or a required database operation fails.
 */
function transferPendingSignup($db, $source, $previous_email, $profile, $password, &$receipt) {
    $tables = array_keys(Table::CARD_DELETE_RELATIONS);
    if (!$db->Execute('LOCK TABLES cc_card WRITE, ' . implode(' WRITE, ', $tables) . ' WRITE')) {
        throw new RuntimeException('Cannot lock pending registration');
    }
    try {
        // Activation and admin edits can change either card outside the signup lock.
        if (pendingSignupCard($db, $previous_email, $source[0]) !== $source) return false;
        $target = pendingSignupCard($db, $profile['email']);
        if (!$target) throw new RuntimeException('Destination registration has changed');
        $table = new Table('cc_card', null, $tables, array_values(Table::CARD_DELETE_RELATIONS), $source[0], DELETE_FK_CARD);
        if (!$table->Delete_table($db, 'id=' . $source[0])) throw new RuntimeException('Cannot delete superseded registration');

        // MyISAM has already removed the source. A failed target update must be retried on this exact card.
        $receipt['card_id'] = (int)$target[0];
        $receipt['cardnumber'] = $target[1];
        $receipt['password'] = $target[2];
        $receipt['email'] = $profile['email'];
        $receipt['transfer_pending'] = true;
        if (!updatePendingSignupCard($db, $target, $profile['email'], $profile, $password)) {
            throw new RuntimeException('Destination registration has changed');
        }
        return $target;
    } finally {
        $db->Execute('UNLOCK TABLES');
    }
}

// Dealer-created customers always use the original registration flow.
$dealer_signup = has_rights(ACX_DISTRIBUTION);
if (!$dealer_signup && !CustomerForms::$onForms) CustomerForms::deny();
$ordinary_resend = isset($_POST['form_action']) && $_POST['form_action'] === 'resend_activation';
if ($ordinary_resend) {
    $registration = isset($_POST['registration']) && is_string($_POST['registration']) ? $_POST['registration'] : '';
    $pending = isset($_SESSION['signup_results'][$registration]) ? $_SESSION['signup_results'][$registration] : null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $dealer_signup || has_rights(ACX_ACCESS) || isset($_POST['external'])
        || !isset($pending['activation_form']) || empty($pending['retry'])) {
        sendExpiredActivation();
    }
}
if (!$dealer_signup) {
    if (isset($_POST['registration']) && !$ordinary_resend && !isset($_POST['external'])) sendExpiredActivation();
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
            header('Location: signup_confirmation?registration=' . $registration . '&resend=1', true, 307);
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
    $processed =& $HD_Form->getProcessed();
    $processed['sip_buddy'] = $sip_account;
    $processed['iax_buddy'] = $iax_account;

    try {
        CustomerOidc::validateLocation($HD_Form->DBHandle, $country, $id_timezone);
    } catch (Exception $error) {
        sendForgot(7, gettext('Choose a valid country and timezone.'));
    }
    if ($external_signup) {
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
        $signup_error = gettext('Registration could not be completed. Please check your details and try again.');
        $finish_transfer = $ordinary_resend && !empty($pending['transfer_pending']);
        if ($finish_transfer && $email !== $previous_email) sendForgot(7, $signup_error);
        try {
            $card = pendingSignupCard($db, $previous_email, $ordinary_resend ? $pending['card_id'] : null);
            if ($ordinary_resend && (!$card || $card[1] !== $pending['cardnumber'] || $card[2] !== $pending['password'])) {
                unset($_SESSION['signup_results'][$registration]);
                sendExpiredActivation();
            }
            if ($ordinary_resend && isset($_SESSION['date_mail']) && time() - $_SESSION['date_mail'] < 20) {
                sendForgot(6, gettext('Please wait 1 minute before making any other request!'));
            }
            if (!$ordinary_resend && isset($_SESSION['signup_results'])) {
                foreach ($_SESSION['signup_results'] as $token => $previous) {
                    if ($previous['email'] !== $email || $previous['language'] !== $language) continue;
                    if (isset($previous['activation_form'])) {
                        if (!empty($previous['transfer_pending']) || $previous['activation_form'] !== $signup_form
                            || ($card && ($previous['card_id'] != $card[0] || $previous['password'] !== $card[2]))) continue;
                        if (!empty($previous['retry']) && time() - $_SESSION['date_mail'] >= 20) {
                            unset($_SESSION['signup_results'][$token]['retry']);
                        }
                    } else {
                        if ($card || $previous['dealer_id'] !== 0 || !isset($previous['login'])) continue;
                        $sql = 'SELECT id FROM cc_card WHERE id=? AND id_diller=0 AND status IN (1,2)
                            AND username=? AND useralias=? AND uipass=BINARY ? AND email=BINARY ?
                            AND NOT EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)';
                        $params = array($previous['card_id'], $previous['cardnumber'], $previous['login'], $previous['password'], $email);
                        if (isset($previous['welcome_form'])) {
                            if ($previous['welcome_form'] !== $signup_form) continue;
                        } else {
                            // Older results have no form snapshot. Compare names in the card's MySQL utf8 encoding.
                            $sql .= ' AND firstname=CONVERT(BINARY ? USING utf8) AND lastname=CONVERT(BINARY ? USING utf8)
                                AND country=? AND id_timezone=?';
                            $params = array_merge($params, array(trim($firstname), trim($lastname), $country, $id_timezone));
                        }
                        if (!$db->GetOne($sql, $params)) continue;
                    }
                    header('Location: signup_confirmation?registration=' . $token, true, 303);
                    exit;
                }
            }
            $transfer = $email !== $previous_email && pendingSignupCard($db, $email);
            if (!$transfer && (!$card || $email !== $previous_email)) {
                $sql = 'SELECT id FROM cc_card WHERE LOWER(TRIM(email))=LOWER(?)';
                $params = array($email);
                if ($card) {
                    $sql .= ' AND id<>?';
                    $params[] = $card[0];
                }
                $claimed = $db->Execute($sql . ' LIMIT 1', $params);
                if (!$claimed || $claimed->fetchRow()) sendForgot(7, $signup_error);
            }
            if ($card) {
                $new_receipt = !$ordinary_resend || $transfer || $finish_transfer;
                if ($new_receipt || $signup_form !== $pending['activation_form'] || $language !== $pending['language']) {
                    CustomerInput::form($HD_Form, true);
                    $profile = compact('firstname', 'lastname', 'country', 'id_timezone', 'email', 'language');
                    // Resuming by mailbox invalidates any password shown to the previous browser.
                    $password = $new_receipt ? MDP_STRING(10) : $pending['password'];
                    if ($transfer) {
                        $card = transferPendingSignup($db, $card, $previous_email, $profile, $password, $_SESSION['signup_results'][$registration]);
                        if (!$card) {
                            unset($_SESSION['signup_results'][$registration]);
                            sendExpiredActivation();
                        }
                    } elseif (!updatePendingSignupCard($db, $card, $previous_email, $profile, $password)) {
                        if ($ordinary_resend) unset($_SESSION['signup_results'][$registration]);
                        sendExpiredActivation();
                    }
                    if ($new_receipt) {
                        $pending = array('card_id' => (int)$card[0], 'cardnumber' => $card[1], 'dealer_id' => 0, 'password' => $password);
                        if ($ordinary_resend) {
                            $pending['retry'] = true;
                        } else {
                            $registration = CustomerOidc::random();
                        }
                    }
                }
                $pending['activation_form'] = $signup_form;
                $pending['email'] = $email;
                $pending['language'] = $language;
                $_SESSION['signup_results'][$registration] = $pending;
                header('Location: signup_confirmation?registration=' . $registration, true, $ordinary_resend ? 307 : 303);
                exit;
            }
        } catch (Exception $error) {
            sendForgot(7, $signup_error);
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
            if ($external_identity['email_verified_for_link']) {
                if (!CustomerOidc::confirmSignup($db, $activation_token, $A2B->config)) {
                    throw new RuntimeException('Cannot complete registration');
                }
                Realtime::create_signup_accounts($db, $signup_card['id']);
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
		if (!$dealer_signup) $signup[$status === 3 ? 'activation_form' : 'welcome_form'] = $signup_form;
	}
	$_SESSION['signup_results'][$registration] = $signup;
	header('Location: signup_confirmation?registration=' . $registration, true, 303);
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
