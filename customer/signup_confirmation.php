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
include ("./lib/customer.smarty.php");
require_once __DIR__ . '/lib/customer.oidc.php';

/**
 * Build the prompt for resending an ordinary signup's final email.
 *
 * @param string $registration Token identifying the signup result in the current session.
 * @param string|null $message HTML-safe status message. Null uses the localized delivery failure message.
 * @return string HTML containing the status message and the resend button.
 */
function welcomeMailRetryPrompt($registration, $message = null) {
    if ($message === null) $message = gettext('Your account has been created, but the registration email could not be sent.');
    return '<span role="status">' . $message . '</span><button type="button" class="btn-submit btn-resend-welcome" value="'
        . htmlspecialchars($registration, ENT_QUOTES, 'UTF-8') . '">' . gettext('Resend registration email') . '</button>';
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$dealer_signup = has_rights(ACX_DISTRIBUTION);
if (!$dealer_signup && !CustomerForms::$onForms) CustomerForms::deny();
if (!$A2B->config["signup"]['enable_signup'] && !$dealer_signup) {
	exit ();
}

$registration = isset($_GET['registration']) && is_string($_GET['registration']) ? $_GET['registration'] : '';
$signup = isset($_SESSION['signup_results'][$registration]) ? $_SESSION['signup_results'][$registration] : null;
$dealer_id = $dealer_signup ? (int)$_SESSION['card_id'] : 0;
$oidc_resend = isset($_GET['resend']);
$ordinary_activation = isset($signup['activation_form']);
$ordinary_resend = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'resend_activation';
$welcome_resend = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'resend_welcome';
$expired_welcome = gettext('This registration email request has already been processed or has expired. Please check your inbox.');
if ($welcome_resend && empty($signup['welcome_retry'])) {
    sendForgot(7, $expired_welcome);
}
if ($ordinary_resend && (!$ordinary_activation || empty($signup['retry']) || $dealer_signup || has_rights(ACX_ACCESS))) {
    sendExpiredActivation();
}
if (!$signup || $signup['dealer_id'] !== $dealer_id || (!$dealer_signup && has_rights(ACX_ACCESS))) {
    if ($dealer_signup) exit(gettext("Error : No User Created."));
    sendForgot(7, $oidc_resend ? gettext('External sign-in has expired. Please sign in with the service again.') : gettext("Error : No User Created."));
}

$external_signup = isset($signup['provider']);
$oidc_activation = isset($signup['activation_token']) || isset($signup['activation_proof']);
if ($oidc_resend) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$external_signup || !isset($_POST['external'], $_POST['email'])
        || $_POST['external'] !== $registration || $_POST['email'] !== $signup['email']) {
        sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
    }
    try {
        CustomerOidc::checkCsrf(isset($_POST['csrf']) ? $_POST['csrf'] : null);
    } catch (RuntimeException $e) {
        sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
    }
    // Give the original redirect time to send its activation email before a POST can retry.
    if (empty($signup['retry'])) {
        $can_resend = $oidc_activation ? time() - $signup['submitted'] >= 20 :
            DbConnect()->GetOne('SELECT id FROM cc_card WHERE id=? AND status=3
                AND creationdate <= NOW() - INTERVAL 20 SECOND', array($signup['card_id']));
        if (!$can_resend) sendForgot(9, gettext('Wait for answer, please.'));
    } elseif (isset($signup['submitted']) && !$oidc_activation) {
        // A deferred welcome still needs to finish sign-in.
        $oidc_resend = false;
    }
} elseif (!empty($signup['retry']) && !$ordinary_activation) {
    sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
}

$DBHandle = DbConnect();
$res = $DBHandle->Execute('SELECT firstname, lastname, status, uipass, email
    FROM cc_card WHERE id=? AND username=? AND id_diller=?',
    array($signup['card_id'], $signup['cardnumber'], $dealer_id));
$card = $res ? $res->fetchRow() : false;
if (!empty($signup['welcome_retry'])) {
    if (!$res) sendForgot($welcome_resend ? 6 : 5, welcomeMailRetryPrompt($registration));
    if (!$card || !in_array((int)$card[2], array(1, 2), true) || $card[4] !== $signup['email']
        || !isset($signup['password_hash']) || !password_verify($card[3], $signup['password_hash'])) {
        unset($_SESSION['signup_results'][$registration]);
        sendForgot(7, $expired_welcome);
    }
    if (!$welcome_resend) {
        sendForgot(5, welcomeMailRetryPrompt($registration));
    }
}
if ($ordinary_activation && $res && (!$card || (int)$card[2] !== 3 || $card[3] !== $signup['password'])) {
    unset($_SESSION['signup_results'][$registration]);
    sendExpiredActivation();
}
if (!empty($signup['transfer_pending']) || ($ordinary_activation && !empty($signup['retry']) && !$ordinary_resend)) {
    sendForgot(6, gettext('Resend activation email'));
}

$mail_timer = $external_signup ? 'date_oidc_mail' : 'date_mail';
$wait = isset($_SESSION[$mail_timer]) ? $_SESSION[$mail_timer] + 20 - time() : 0;
if ($wait <= 0) {
	$_SESSION[$mail_timer] = time();
} else {
    if ($welcome_resend) {
        $message = sprintf(ngettext('Request not completed: too many attempts in a short time. Try again in %d second.',
            'Request not completed: too many attempts in a short time. Try again in %d seconds.', $wait), $wait);
        sendForgot(6, welcomeMailRetryPrompt($registration, $message));
    }
	if ($ordinary_activation || isset($signup['submitted'])) $_SESSION['signup_results'][$registration]['retry'] = true;
	if ($external_signup || $ordinary_activation) sendForgot($oidc_resend || $ordinary_activation ? 6 : 9, gettext('Please wait 1 minute before making any other request!'));
	sleep(3);
	echo gettext("Sorry the confirmation email has been sent already, multi-signup are not authorized! Please wait 2 minutes before making any other signup!");
	exit ();
}

if (!$card) {
	echo "<br>" . gettext("Error : No such user found in database");
	exit ();
}
list($firstname, $lastname, $status) = $card;
$needs_email_activation = (int)$status === 3;
if (($oidc_resend || $oidc_activation) && !$needs_email_activation) {
    unset($_SESSION['signup_results'][$registration]);
    sendForgot(5, (int)$status === 2 ? gettext('Your account is awaiting administrator approval.')
        : gettext('Your account has been created. Please sign in to continue.'));
}
if (isset($signup['activation_proof'])) {
    try {
        $token = CustomerOidc::upgradeSignupReceipt($DBHandle, $signup['activation_proof'], $signup['email']);
    } catch (Exception $error) {
        $_SESSION['signup_results'][$registration]['retry'] = true;
        sendForgot(6, gettext('Registration could not be completed. Please check your details and try again.'));
    }
    if (!$token) sendExpiredActivation();
    unset($signup['activation_proof']);
    $signup['activation_token'] = $token;
    $_SESSION['signup_results'][$registration] = $signup;
}
// Consume the credentials even if delivery has to be retried.
unset($_SESSION['signup_results'][$registration]);
if ($external_signup && (int)$status === 1) {
    // Save the consumed result under the old session ID before automatic sign-in rotates it.
    session_write_close();
    if (!session_start() || isset($_SESSION['signup_results'][$registration])) {
        sendForgot(7, gettext('Your account has been created. Please sign in to continue.'), null, null, 'closed');
    }
}
$mail_error = null;
try {
    $mailtype = $needs_email_activation ? Mail::$TYPE_SIGNUP : Mail::$TYPE_SIGNUPCONFIRM;
    $mail = new Mail($mailtype, $signup['card_id'], $signup['language']);
    // Mail reads the card again when it fills the template.
    if ($welcome_resend && !$mail->hasCardPassword($card[3])) sendForgot(7, $expired_welcome);
    if ($mail->getToEmail() !== $signup['email']) {
        if ($ordinary_activation) sendExpiredActivation();
        sendForgot(7, gettext('Your account has been created. Please sign in to continue.'), null, null, 'closed');
    }
    if ($oidc_activation) {
        $key = CustomerOidc::signupKey($signup['activation_token']);
        if (strpos($mail->getMessage(), $key) === false) {
            sendExpiredActivation();
        }
        $mail->replaceInEmail($key, $signup['activation_token']);
    }
    $mail->send();
//	if ($external_signup) {
//		$mail->setTitle("NEW ACCOUNT CREATED : " . $mail->getTitle());
//		$mail->send(ADMIN_EMAIL);
//	}
} catch (A2bMailException $e) {
    error_log('A2Billing registration email failed: ' . $e->getLogReason());
    $mail_error = gettext('The registration email could not be sent.');
}
$firstname = htmlspecialchars($firstname, ENT_QUOTES, 'UTF-8');
$lastname = htmlspecialchars($lastname, ENT_QUOTES, 'UTF-8');
$email_html = htmlspecialchars($signup['email'], ENT_QUOTES, 'UTF-8');
if (!$dealer_signup) {
    $external_warning = '';
    if (!empty($signup['link_failed'])) {
        $external_warning = '<br>' . gettext('The external account could not be linked. Use your login and password, then link it in account settings.');
    }
    if ($needs_email_activation && $mail_error !== null) {
        // Keep the same registration for POST retries. The original GET is spent.
        $signup['retry'] = true;
        $_SESSION['signup_results'][$registration] = $signup;
        sendForgot(6, $mail_error . '<br>' . gettext('Please wait 1 minute before making any other request!') . $external_warning);
    }
    if ($external_signup) {
        if ($needs_email_activation) {
            sendForgot(5, gettext('An activation email has been sent to') . ' <b>' . $email_html . '</b>' . $external_warning);
        }
        if ((int)$status === 2) {
            $message = gettext('Your account is awaiting administrator approval.');
            if ($mail_error !== null) $message .= '<br>' . $mail_error;
            sendForgot(5, $message . $external_warning);
        }
        if (!CustomerOidc::enabled($A2B->config, $signup['provider']) || !customer_external_login($signup['card_id'])) {
            sendForgot(7, gettext('Your account has been created. Please sign in to continue.'), null, null, 'closed');
        }
        if (!empty($signup['link_failed'])) $_SESSION['oidc_signup_link_failed'] = true;
        if ($mail_error !== null) $_SESSION['oidc_signup_mail_failed'] = true;
        sendForgot(5, gettext('Thank you for registering with us !'), null, null, 'account');
    }
    if ($needs_email_activation) {
        $message = $firstname . ', ' . gettext('thank you for registering with us!') . '<br>'
            . gettext('An activation email has been sent to') . ' <b>' . $email_html . '</b>';
        sendForgot(5, $message . '<br><br>' . gettext('You can now close this tab.'));
    }
    if ($mail_error !== null) {
        if (!$welcome_resend) {
            $signup['welcome_retry'] = true;
            $signup['password_hash'] = password_hash($signup['password'], PASSWORD_DEFAULT);
        }
        $_SESSION['signup_results'][$registration] = array_diff_key($signup, array('login' => true, 'password' => true));
        $delivery = welcomeMailRetryPrompt($registration);
    } else {
        $delivery = gettext('An email confirming your information has been sent to') . ' <b>' . $email_html . '</b>';
    }
    if ($welcome_resend) sendForgot($mail_error === null ? 5 : 6, $delivery);
    $notice = (int)$status === 2 ? gettext('Your account is awaiting administrator approval.')
        : $firstname . ', ' . gettext('Thank you for registering with us !');
    $message = '<span class="signup-notice">' . $notice . ' ' . $delivery . '</span><br><br>'
        . gettext('Your cardnumber is ') . '<b><font color="#00AA00">' . $signup['cardnumber'] . '</font></b><br><br><u>'
        . gettext('To login to your account :') . '</u><br>'
        . gettext('Your card alias (login) is ') . ' <b><font color="#00AA00">' . $signup['login'] . '</font></b><br>'
        . gettext('Your password is ') . '<b><font color="#00AA00">' . $signup['password'] . '</font></b>';
    if ($mail_error === null) $message .= '<br><br>' . gettext('You can now close this tab.');
    sendForgot(5, $message, $signup['login'], $signup['password'], (int)$status === 1 ? 'signin' : null);
}
$dealer_signup_popup = $signup['popup'];
if ($dealer_signup_popup) {
    $smarty->assign('popupwindow', 1);
}
$smarty->display('signup_header.tpl');
if ($dealer_signup_popup) echo '<div class="msg_success signup-confirmation" role="status">';
?>

<blockquote>
    <div align="center">
	<font color="#FF0000"><b><?php echo gettext("SIGNUP CONFIRMATION"); ?></b></font><br>
	<br/><br/>
	<?php if ($needs_email_activation) {
		echo $firstname . ' ' . $lastname . ', ' . gettext("thank you for registering with us!");
	} else {
		echo gettext("Your new customer was registered successfully");
	} ?><br>
	<?php if ($mail_error === null) {
		echo ($needs_email_activation ? gettext("An activation email has been sent to")
			: gettext("An email confirming registration information has been sent to customer to")) . ' <b>' . $email_html . '</b>';
	} else {
		echo $mail_error;
	} ?><br><br>
	<?php if (!$needs_email_activation) { ?>
            <script>
            (function () {
                var popup = window.frameElement;
                var origin = location.protocol === 'https:' ? 'null' : location.origin;
                function fitSignupConfirmation() {
                    if (!popup || popup.id !== 'alert-iframe') return;
                    var box = popup.closest('#inline-alert');
                    var heading = box.querySelector('#inline-alert-headerbar');
                    var viewportHeight = window.parent.document.documentElement.clientHeight;
                    var headerAndBorders = heading.offsetHeight + box.offsetHeight - box.clientHeight;
                    var height = Math.ceil(document.body.getBoundingClientRect().height);
                    popup.style.height = 'min(' + height + 'px, calc(100vh - ' + headerAndBorders + 'px))';
                    var bounds = box.getBoundingClientRect();
                    if (bounds.bottom > viewportHeight && bounds.top > 0) {
                        var top = Math.max(0, viewportHeight - bounds.height);
                        box.style.top = top + 'px';
                        // Keep the popup's drag and scroll anchor at its new position.
                        window.parent.alertAnchorPageTop = top + window.parent.pageYOffset;
                    }
                }
                window.addEventListener('message', function (event) {
                    var card = document.querySelector('.customer-card-frame');
                    if (!card || event.source !== card.contentWindow || event.origin !== origin) return;
                    if (event.data?.action === 'closeAlert') {
                        document.getElementById('signup-result-close')?.click();
                    } else if (event.data?.action === 'customerCardHeight' && Number.isSafeInteger(event.data.height) && event.data.height > 0) {
                        card.height = event.data.height;
                        fitSignupConfirmation();
                    }
                });
                window.addEventListener('resize', fitSignupConfirmation);
            }());
            </script>
            <iframe class="customer-card-frame" title="<?php echo CustomerInput::html(gettext('Customer card')); ?>"
                src="customer_card?idcust=<?php echo CustomerInput::html($signup['card_id']); ?>&amp;preview=1"></iframe>
			<?php if (!$dealer_signup_popup) { ?><script type="text/javascript">window.opener.location.reload();</script><?php } ?>
	<?php } ?>
		
</div>
</blockquote>      

<?php if ($dealer_signup_popup) { ?>
</div>
<div align="center">
    <input id="signup-result-close" class="form_input_button" type="button" value="<?php echo htmlspecialchars(gettext("Close Window"), ENT_QUOTES, 'UTF-8'); ?>">
</div>
<script type="text/javascript">
(function () {
    var button = document.getElementById('signup-result-close');
    button.onclick = function () { window.parent.postMessage({action:'closeAlert'}, location.origin); };
    button.focus();
    window.parent.postMessage({action:'popupResult',payload:{type:'refreshInside'}}, '*');
}());
</script>
</div></body></html>
<?php exit; } ?>

<br><br><br>
<br><br><br>


<?php

$smarty->display('signup_footer.tpl');
