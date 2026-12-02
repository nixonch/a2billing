<?php

$disable_load_conf = true;

$email_link_response = defined('CUSTOMER_INPUT');
if (!$email_link_response) include ("lib/customer.defines.php");

$view = CustomerForms::indexQuery($_GET);
$portal_index = CustomerForms::$portal . 'index' . ($view ? '?' . http_build_query($view) : '');
$private_view = array_intersect_key($view, CustomerForms::INDEX_VIEWS);
if (!CustomerForms::$onForms) {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') CustomerForms::deny();
    $show_result = $private_view || !empty($view['email_login_error']);
    if ($show_result) {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
    }
    if (CustomerForms::$here !== CustomerForms::$portalOrigin) {
        header('Location: ' . $portal_index, true, 303);
        exit;
    }
    include ("lib/customer.module.access.php");
    if (has_rights(ACX_ACCESS) && !$show_result && empty($view['oidc_error']) && empty($view['password_reset_success'])) {
        header('Location: userinfo', true, 303);
        exit;
    }
    include ("lib/customer.smarty.php");
    CustomerForms::browserBinding(true);
    $smarty->assign('forms_frame', CustomerForms::$portal . 'index?' . http_build_query(array('form' => 1) + $view));
    $smarty->assign('restore_index_url', (bool)$private_view);
    $smarty->assign('show_signup', !empty($view['signup']));
    $smarty->assign('email_login_error', !empty($view['email_login_error']));
    $smarty->assign('portal_origin', CustomerForms::$portalOrigin);
    $smarty->assign('CUSTOMER_INTERFACE_URL', CustomerForms::$portal);
    $smarty->assign('SHOW_SLIDEBAR', SHOW_SLIDEBAR);
    $smarty->assign('SECONDARY_TITLE', SIGNUPENABLE ? gettext('Sign in or Register') : gettext('Sign in'));
    $smarty->display('index.tpl');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $private_view) {
    $fields = array('form_session' => CustomerForms::$handle) + $private_view;
    if (isset($private_view['reset_view'])) {
        if (empty($A2B->config['signup']['enable_forgot_password'])) CustomerForms::deny();
        $_SESSION['email_login_csrf'] = bin2hex(a2b_random_bytes(32));
        $fields['csrf'] = $_SESSION['email_login_csrf'];
        CustomerForms::submit('fastsignin?reset=1', $fields, $portal_index);
    }
    CustomerForms::submit('index', $fields, $portal_index);
}
getpost_ifset(array ('error', 'password', 'username', 'action'));
if (empty($A2B->config['signup']['enable_forgot_password']) && isset($action)
    && in_array($action, array('email', 'password_reset_open', 'password_reset'), true)) CustomerForms::deny();

function sendRecoveryEmails($cards, $requested_email = null, $landline = false)
{
    $sent = false;
    $mailto = '';
    foreach ($cards as $card) {
        try {
            $mail = new Mail(Mail::$TYPE_FORGETPASSWORD, $card[0]);
            $recipient = $mail->getToEmail();
            if ($requested_email === null ? !a2b_valid_card_email(trim($recipient)) : $recipient !== $requested_email) continue;
            $mail->replaceInEmail(Mail::$CUSTOMER_INTERFACE, CUSTOMER_INTERFACE_URL);
            $mail->send();
            $sent = true;
            if ($requested_email === null) {
                $address = trim($recipient);
                $at = strrpos($address, '@');
                $local = substr($address, 0, $at);
                $domain_parts = explode('.', substr($address, $at + 1), 2);
                $mask_part = function ($part) {
                    $length = strlen($part);
                    if ($length <= 2) return str_repeat('*', $length);
                    return $part[0] . str_repeat('*', $length - 2) . $part[$length - 1];
                };
                $domain_parts[0] = $mask_part($domain_parts[0]);
                $masked_address = $mask_part($local) . '@' . implode('.', $domain_parts);
                $mailto .= '<br>' . htmlspecialchars($masked_address, ENT_QUOTES, 'UTF-8');
            }
        } catch (A2bMailException $e) {
            error_log('Customer recovery email failed (' . $e->getLogReason() . ')');
        }
    }
    if (!$sent) return false;

    $message = gettext('Check your email. If a password reset is available, the email will include a link. Otherwise, it will tell you what to do next.');
    if ($landline) $message = gettext("Your home phone can't receive SMS.") . '<br>' . $message;
    return $message . $mailto . '<br><br>' . gettext('You can now close this tab.');
}

$pr_email = a2b_getpost_scalar('pr_email', $has_pr_email);

if ($has_pr_email && isset ($action)) {
	if ($action == "email") {
		if (!isset ($_SESSION["date_forgot"]) || (time() - $_SESSION["date_forgot"]) > 10) {
			$_SESSION["date_forgot"] = time();
		} else {
			sendForgot(9,gettext("Please wait 1 minute before making any other request!"));
		}
		$DBHandle = DbConnect();
		if (!a2b_valid_card_email($pr_email)) {
		    $phone = $pr_email;
		    if (is_numeric($phone)) {
			$num = 0;
			if (strlen($phone)>=10) {
			    $phone = (int)$phone;
			    $QUERY = "SELECT id, username, lastname, firstname, email, uipass, useralias, phone, UNIX_TIMESTAMP(NOW())-UNIX_TIMESTAMP(IFNULL(last_sms,0)) FROM cc_card WHERE phone LIKE '%" . $phone . "' ";
			    $res = $DBHandle->Execute($QUERY);
			    if ($res)
				$num = $res->RecordCount();
			    if (!$num) {
				$QUERY = "SELECT 1 FROM cc_callerid WHERE cid LIKE '%".$phone."' AND blacklist = 0";
				$res = $DBHandle->Execute($QUERY);
				if ($res) $num = $res->RecordCount();
				if ($num) {
				    sendForgot(6,gettext("To receiving SMS enter main phonenumber, please!"));
				}
			    }
			}
			if (!$num) {
			    sendForgot(6,gettext("No such phonenumber exists"));
			}
			for ($i = 0; $i < $num; $i++) {
			    $list[] = $res->fetchRow();
			}
			foreach ($list as $recordset) {
			    list ($id_card, $username, $lastname, $firstname, $email, $uipass, $cardalias, $phone, $secsleft) = $recordset;
			}
			$notmobile = ((strpos($phone,'49')===0 && strpos($phone,'491')!==0) || strpos($phone,'38044')===0) ? true : false;
			if (!D7_API_TOKEN || $secsleft<3600 || $notmobile) {
			    $message = sendRecoveryEmails($list, null, $notmobile);
			    if ($message !== false) sendForgot(5, $message);
			    sendForgot(7, gettext("Mail sender error.<br>Try again please."));
			}
			switch(LANGUAGE) {
			    case 'german'	: $message = "Login: $cardalias\nPasswort: $uipass"; break;
			    case 'russian'	: $message = "Логин: $cardalias\nПароль: $uipass"; break;
			    case 'ukrainian'	: $message = "Логін: $cardalias\nПароль: $uipass"; break;
			    default		: $message = "Login: $cardalias\nPassword: $uipass";
			}
			$client = new GuzzleHttp\Client(['base_uri' => "https://api.d7networks.com",
							 'timeout' => 30,
							 'headers' => [	'User-Agent' => 'sipde.net/Guzzle php/'.phpversion(),
									'Content-Type' => 'application/json',
									'Accept' => 'application/json',
									'Authorization' => 'Bearer '.D7_API_TOKEN
								      ]
							]);
			$requestData =
			[ 'messages' =>
			  [
			    [
			    'originator' => "REMINDER",
			    'channel' => "sms",
			    'recipients' => [$phone],
			    'content' => $message,
			    'msg_type' => "text",
			    'data_coding' => "auto"
			    ]
			  ]
			];
			try {
			    $response = $client->post('https://api.d7networks.com/messages/v1/send', ['json' => $requestData]);
			} catch (Exception $e) {
			    $response = $client->get('https://api.d7networks.com/messages/v1/balance');
			    if ($response->getStatusCode() == 200) {
				$body = json_decode($response->getBody(),true);
				$balance = '$'.$body['balance'];
				$sms_count = (isset($body['sms_count'])) ? $body['sms_count'] : 'N/A';
			    } else {
				$balance = $sms_count = 'N/A';
			    }
			    try {
				$mail = new Mail(Mail::$TYPE_SMS_ERROR);
				$mail->replaceInEmail(Mail::$PHONE_NUMBER, $phone);
				$mail->replaceInEmail(Mail::$ERR_MESS, $e->getMessage().'<br>Balance: '.$balance.'<br>SMS count: '.$sms_count);
				$mail->send(ADMIN_EMAIL);
			    } catch (A2bMailException $e) {
				$error_msg = $e->getMessage();
			    }
			    $message = sendRecoveryEmails($list);
			    if ($message !== false) sendForgot(5, $message);
			    sendForgot(7,gettext("SMS sender error.<br>Try again please."));
			}
			$DBHandle->Execute("UPDATE cc_card SET last_sms=NOW() WHERE id='$id_card'");
			sendForgot(5,gettext("Login information SMS<br>has been sent to your phonenumber"));
		    }
		    sendForgot(7,gettext("Please provide your valid email address<br>to get your login information"));
		}
		$QUERY = "SELECT id FROM cc_card WHERE BINARY email=?";
		$res = $DBHandle->Execute($QUERY, array($pr_email));
		if (!$res || !$res->RecordCount()) {
			sendForgot(6,gettext("No such login exists"));
		}
		$message = sendRecoveryEmails($res->GetArray(), $pr_email);
		if ($message !== false) sendForgot(5, $message);
		sendForgot(7, gettext("Mail sender error.<br>Try again please."));
	} else {
		sendForgot(7,gettext("Invalid Action"));
	}
}

$password_reset = false;
$password_reset_email = false;
$password_reset_error = '';
$email_login_error = (isset($_GET['email_login_error']) && $_GET['email_login_error'] === '1')
    || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($action) && $action === 'email_login_error');
$password_reset_success = isset($_GET['password_reset_success']) && $_GET['password_reset_success'] === '1';
$oidc_error = isset($_GET['oidc_error']) && $_GET['oidc_error'] === '1';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($action)
    && ($action === 'password_reset_open' || $action === 'password_reset')) {
    require_once __DIR__ . '/../common/lib/customer.email-login.php';
    try {
        $password_reset = isset($_POST['reset_grant'], $_POST['csrf'], $_SESSION['email_login_csrf'])
            && is_string($_POST['csrf']) && hash_equals($_SESSION['email_login_csrf'], $_POST['csrf'])
            && ($password_reset_email = CustomerEmailLogin::resetEmail(DbConnect(), $_POST['reset_grant'])) !== false;
        if (!$password_reset) {
            $email_login_error = true;
        } elseif ($action === 'password_reset') {
            if (!isset($_POST['new_password']) || !preg_match('/\A[a-zA-Z0-9]{8,49}\z/', $_POST['new_password'])
                || !preg_match('/[a-zA-Z]/', $_POST['new_password']) || !preg_match('/[0-9]/', $_POST['new_password'])) {
                $password_reset_error = gettext('Use 8 to 49 Latin letters and numbers, including at least one of each.');
            } elseif (!isset($_POST['confirm_password']) || $_POST['new_password'] !== $_POST['confirm_password']) {
                $password_reset_error = gettext('Value mismatch, New Password should be equal to Confirm New Password');
            } elseif (CustomerEmailLogin::savePassword(DbConnect(), $_POST['reset_grant'], $_POST['new_password'], $cardId)) {
                CustomerForms::submit('index', array('reset_ticket' => CustomerForms::passwordResetTicket($cardId)));
            } else {
                $password_reset = false;
                $email_login_error = true;
            }
        }
    } catch (Exception $error) {
        error_log('Customer password reset failed (' . get_class($error) . ')');
        $password_reset_error = gettext('Your password could not be saved. Please try again.');
    }
}

include_once ("lib/customer.module.access.php");
include ("lib/customer.smarty.php");
$smarty->assign('form_session', CustomerForms::$handle);
$smarty->assign('portal_index', $portal_index);
$smarty->assign('email_login_error', $email_login_error);
$smarty->assign('password_reset', $password_reset);
$smarty->assign('password_reset_error', $password_reset_error);
$smarty->assign('restore_index_url', $email_link_response || $password_reset_success || $oidc_error);
if ($password_reset || $password_reset_error !== '') {
    header('Cache-Control: no-store');
    $smarty->assign('password_reset_grant', $_POST['reset_grant']);
    $smarty->assign('password_reset_csrf', $_POST['csrf']);
    $smarty->assign('password_reset_email', $password_reset_email);
}
require_once __DIR__ . '/../common/lib/customer.oidc.php';

try {
    $oidc = new CustomerOidc($A2B->config);
    $smarty->assign('oidc_available_providers', $oidc->providers());
    $smarty->assign('oidc_providers', CustomerOidc::enabled($A2B->config) ? CustomerOidc::PROVIDERS : array());
} catch (Exception $error) {
    error_log('Customer OIDC configuration failed (' . get_class($error) . ')');
    $smarty->assign('oidc_providers', array());
}

// Only a native POST from the sandbox can display the one-time activation result.
$activation = isset($_POST['form_session'], $_POST['activation_view'])
    ? CustomerForms::takeIndexView('activation_view', $_POST['activation_view']) : false;
$signin_notice = '';
if ($email_login_error) {
    $signin_notice = gettext('This sign-in link is invalid or has expired. Please use your login and password.');
} elseif ($password_reset_success) {
    $signin_notice = gettext('Your password is updated successfully.');
} elseif ($oidc_error) {
    $signin_notice = gettext('External sign-in failed. The account may be inactive, blocked or already linked. Use your login and password or try again.');
} elseif ($activation && !isset($activation['login'])) {
    $signin_notice = $activation['message'];
}
if (has_rights(ACX_ACCESS) && !$password_reset && $signin_notice === '') {
    Header("Location: userinfo");
    exit();
}

$signup_confirmed = isset($_SESSION['signup_confirmed']) ? $_SESSION['signup_confirmed'] : null;
unset($_SESSION['signup_confirmed']);
if (isset($activation['login'])) $signup_confirmed = $activation;
$smarty->assign('signup_confirmed', $signup_confirmed);
$smarty->assign('signin_notice', $signin_notice);
if ($signup_confirmed || $signin_notice !== '') {
    header('Cache-Control: no-store');
}

$signup = a2b_getpost_scalar('signup', $has_signup);
if (SIGNUPENABLE && isset($_POST['form_session'], $_POST['signup_view'])) {
    $signup = '1';
    $profile = CustomerForms::takeIndexView('signup_view', $_POST['signup_view']);
    if (!empty($profile['email_verified'])) {
        $signup = $profile['open_id'] = CustomerOidc::random();
        $_SESSION['oidc_pending'] = $profile;
    } elseif ($profile) {
        $_SESSION['signup_prefill'] = $profile;
    }
}
$external_signup = SIGNUPENABLE ? CustomerOidc::pending($A2B->config, $signup, true) : null;
$signup_prefill = $external_signup;
if (SIGNUPENABLE && $signup === '1' && isset($_POST['form_session'], $_SESSION['signup_prefill'])) {
    $signup_prefill = $_SESSION['signup_prefill'];
    unset($_SESSION['signup_prefill']);
}
$smarty->assign('show_signup', SIGNUPENABLE && $signup !== '');
$smarty->assign('external_signup', $external_signup);
$smarty->assign('signup_prefill', $signup_prefill);
if ($external_signup) {
    header('Cache-Control: no-store');
    $smarty->assign('external_signup_csrf', CustomerOidc::csrf());
}

$zippostcode = '';
//      -= Need to install GeoIP http://ua2.php.net/manual/en/geoip.setup.php =-
if (function_exists('geoip_db_avail') && (geoip_db_avail(GEOIP_REGION_EDITION_REV0) || geoip_db_avail(GEOIP_REGION_EDITION_REV1))) {
        $countryregion = geoip_record_by_name($_SERVER['REMOTE_ADDR']);
        $zippostcode = "value='".(isset($countryregion['postal_code']) ? $countryregion['postal_code'] : '')."'"; // ZIP/POSTAL CODE
} else {
        $countrycode = $region = "";
	$countryregion = array();
}

$country_city_list = array (array('Jeru'  ,'Israel' ),
                            array('Berlin','Germany')
                            );
$town = "";
foreach ($country_city_list as $cur_value) {
        if (isset($countryregion['country_name']) && $cur_value[1]==$countryregion['country_name'])
            $town = $cur_value[0];
}

$countrycode = isset($countryregion['country_code3']) ? $countryregion['country_code3'] : '';
if ($countrycode=="") {
    $countrycode = 'USA';
}

$curzonename = "";
$timezone_list = get_timezones();
                $one_select = false;
                if (function_exists('geoip_time_zone_by_country_and_region')) {
                        if ($countryregion===false) {
                                $country = $region = "";
                        } else {
                                $country = isset($countryregion['country_code']) ? $countryregion['country_code'] : '';
                                $region = isset($countryregion['region']) ? $countryregion['region'] : '';
                        }
                        if ($region == "") {
                                if ($country == "") $country = geoip_country_code_by_name($_SERVER['REMOTE_ADDR']);
                                $region = '01';
                        }
                        if ($country == "") {
                                $country = 'US';
                                $region = 'CA';
                        }
                        try {
                                $UserDateTimeZone       = new \DateTimeZone(geoip_time_zone_by_country_and_region($country,$region));
                        } catch (\Exception $e) {
                                $UserDateTimeZone       = new \DateTimeZone('UTC');
                        }
                        $zonename               = $UserDateTimeZone->getName();
//                      $UserDateTime           = new DateTime(null, $UserDateTimeZone);
//                      $servergmt              = $UserDateTimeZone->getOffset($UserDateTime);
                        $UserDateTime           = new DateTime('2017-12-14', $UserDateTimeZone);
                        $servergmt              = $UserDateTime->getOffset();
                } else $servergmt = SERVER_GMT;

                foreach ($timezone_list as $key => $cur_value) {
                        $timezone_list[$key] = array (
                                $cur_value[2],
                                $key
                        );
                                if (in_array($servergmt, $cur_value) && !$one_select) {
                                        $cur_id_timezone = $key.";".$zonename;
                                        if ($town=="" || strpos($cur_value[2], $town) !== false) {
                                                $timezone_list[$key][1] = $cur_id_timezone;
                                                if ($zonename != "") $curzonename = $timezone_list[$key][0] = substr_replace($cur_value[2],") ".$zonename,strpos($cur_value[2],')'));
                                                if (!isset($id_timezone) || $key == $id_timezone)
                                                        $id_timezone = $cur_id_timezone;
                                                $one_select = true;
                                        }
                                }
                }

$smarty -> assign("curzonename", $curzonename);
$smarty -> assign("curzonecode", $cur_id_timezone);
$smarty -> assign("error", $error);
$smarty -> assign("portal_url", CustomerForms::$portal);

$smarty -> assign("username", $username);
$smarty -> assign("password", $password);

$smarty -> assign("SHOW_SLIDEBAR", SHOW_SLIDEBAR);
$smarty -> assign("SECONDARY_TITLE", SIGNUPENABLE ? gettext('Sign in or Register') : gettext('Sign in'));

$smarty -> display('index.tpl');
