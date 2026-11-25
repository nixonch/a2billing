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

function sendForgot($error,$forgotString,$login=null,$pass=null) {
    header("Content-type: text/xml");
    echo "<response><error>$error</error><forgotString><![CDATA[$forgotString]]></forgotString>";
    if ($login) echo "<login>".$login,"</login><pass>".$pass."</pass>";
    echo "</response>";
    die();
}

include ("./lib/customer.defines.php");
include ("./lib/customer.module.access.php");
include ("./lib/customer.smarty.php");
require_once __DIR__ . '/../common/lib/customer.oidc.php';

if (!$A2B->config["signup"]['enable_signup'] && !has_rights(ACX_DISTRIBUTION)) {
	exit ();
}

$oidc_email = isset($_SESSION['oidc_signup_email']) ? $_SESSION['oidc_signup_email'] : null;
$signup_email = isset($_SESSION['signup_activation_form']) ? $_SESSION['signup_activation_form']['email'] : $oidc_email;
$signup_id = isset($_SESSION['id_signup']) ? (int)$_SESSION['id_signup'] : null;
$external_signup = !has_rights(ACX_ACCESS) && isset($_SESSION['oidc_signup_card'])
    && $_SESSION['oidc_signup_card'] === $signup_id;
$resend = isset($_GET['resend']);
if ($resend) {
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || has_rights(ACX_ACCESS) || $signup_id === null
        || !isset($_POST['email']) || $_POST['email'] !== $oidc_email) {
        sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
    }
    try {
        CustomerOidc::checkCsrf(isset($_POST['csrf']) ? $_POST['csrf'] : null);
    } catch (RuntimeException $e) {
        sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
    }
    // Give the original redirect a minute before a POST can take over its activation email.
    if ($external_signup && !DbConnect()->GetOne('SELECT id FROM cc_card WHERE id=? AND status=3
        AND creationdate <= NOW() - INTERVAL 60 SECOND', array($signup_id))) {
        sendForgot(9, gettext('Wait for answer, please.'));
    }
} elseif ($oidc_email !== null && !$external_signup) {
    sendForgot(7, gettext('External sign-in has expired. Please sign in with the service again.'));
}

$dealer_signup_popup = has_rights(ACX_DISTRIBUTION) && isset($_SESSION['dealer_signup_popup'])
    && $_SESSION['dealer_signup_popup']['customer_id'] > 0
    && $_SESSION['dealer_signup_popup']['customer_id'] === (int)$_SESSION['id_signup']
    && $_SESSION['dealer_signup_popup']['dealer_id'] === (int)$_SESSION['card_id'];

if (!isset ($_SESSION["date_mail"]) || (time() - $_SESSION["date_mail"]) >= 60) {
	$_SESSION["date_mail"] = time();
} else {
	if ($signup_email !== null) sendForgot($resend ? 6 : 9, gettext('Please wait 1 minute before making any other request!'));
	sleep(3);
	echo gettext("Sorry the confirmation email has been sent already, multi-signup are not authorized! Please wait 2 minutes before making any other signup!");
	exit ();
}

if (!isset ($_SESSION["cardnumber_signup"]) || strlen($_SESSION["cardnumber_signup"]) <= 1) {
	echo gettext("Error : No User Created.");
	exit ();
}

$FG_DEBUG = 0;
$DBHandle = DbConnect();

$lang_code = $_SESSION["language_code"];
//echo "id_signup       = ".$_SESSION["id_signup"]."<br>";
//echo "language_code   = ".$_SESSION["language_code"]."<br>";
//echo "language        = ".$language."<br>";
//echo "=========================<br>";

$QUERY = "SELECT username, lastname, firstname, email, uipass, credit, useralias, loginkey, status FROM cc_card WHERE id=" . $_SESSION["id_signup"];
if ($dealer_signup_popup) $QUERY .= " AND id_diller=" . (int)$_SESSION['card_id'];

$res = $DBHandle->Execute($QUERY);
$num = 0;
if ($res)
	$num = $res->RecordCount();

if (!$num) {
	echo "<br>" . gettext("Error : No such user found in database");
	exit ();
}

for ($i = 0; $i < $num; $i++) {
	$list[] = $res->fetchRow();
}

if ($FG_DEBUG == 1)
	echo "</br><b>BELOW THE CARD PROPERTIES </b><hr></br>";

list ($username, $lastname, $firstname, $email, $uipass, $credit, $cardalias, $loginkey, $status) = $list[0];
if ($FG_DEBUG == 1)
	echo "<br># $username, $lastname, $firstname, $email, $uipass, $credit, $cardalias #</br>";

$needs_email_activation = (int)$status === 3;
if (($resend || isset($_SESSION['signup_activation_form'])) && !$needs_email_activation) {
    unset($_SESSION['id_signup'], $_SESSION['cardnumber_signup'], $_SESSION['signup_activation_form']);
    sendForgot(5, (int)$status === 2 ? gettext('Your account is awaiting administrator approval.')
        : gettext('Your account has been created. Please sign in to continue.'));
}
$mailtype = $needs_email_activation ? Mail::$TYPE_SIGNUP : Mail::$TYPE_SIGNUPCONFIRM;
$mail_error = null;
try {
	$mail = new Mail($mailtype, $_SESSION["id_signup"], $lang_code);
} catch (A2bMailConfigurationException $e) {
    $mail_error = $e->getMessage();
    if ($signup_email === null) sendForgot(7, $mail_error);
} catch (A2bMailException $e) {
	echo "<br>" . gettext("Error : No email Template Found");
	exit ();
}

if ($mail_error === null) {
    // Keep the registration recipient with id_signup, including repeat requests for this confirmation.
    if ((isset($_SESSION['oidc_signup_card']) || $signup_email !== null) && $mail->getToEmail() !== $signup_email) {
        sendForgot(7, gettext('Your account has been created. Please sign in to continue.'));
    }
    try {
        $mail->send();
//	if ($external_signup) {
//		$mail->setTitle("NEW ACCOUNT CREATED : " . $mail->getTitle());
//		$mail->send(ADMIN_EMAIL);
//	}
    } catch (A2bMailException $e) {
        $mail_error = gettext('Mail sender error.<br>Try again please.');
    }
}
unset($_SESSION['oidc_signup_card']);

$email_html = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
if (!has_rights(ACX_DISTRIBUTION)) {
    $external_warning = '';
    if (!empty($_SESSION['oidc_signup_link_failed'])) {
        $external_warning = '<br>' . gettext('The external account could not be linked. Use your login and password, then link it in account settings.');
        unset($_SESSION['oidc_signup_link_failed']);
    }
    if ($signup_email !== null) {
        $provider_enabled = $external_signup && isset($_SESSION['oidc_signup_provider'])
            && CustomerOidc::enabled($A2B->config, $_SESSION['oidc_signup_provider']);
        unset($_SESSION['oidc_signup_provider']);
        // Only a failed activation email leaves this registration open for a POST retry.
        if ($needs_email_activation && $mail_error !== null) {
            sendForgot(6, $mail_error . '<br>' . gettext('Please wait 1 minute before making any other request!') . $external_warning);
        }
        unset($_SESSION['id_signup'], $_SESSION['cardnumber_signup'], $_SESSION['signup_activation_form']);
    }
    if ($oidc_email !== null) {
        if ($needs_email_activation) {
            sendForgot(5, gettext('An activation email has been sent to') . ' <b>' . htmlspecialchars($signup_email, ENT_QUOTES, 'UTF-8') . '</b>' . $external_warning);
        }
        if ((int)$status === 2) {
            sendForgot(5, gettext('Your account is awaiting administrator approval.') . $external_warning);
        }
        if (!$provider_enabled || !customer_external_login($signup_id)) {
            sendForgot(7, gettext('Your account has been created. Please sign in to continue.'));
        }
        sendForgot(5, htmlspecialchars($list[0][2], ENT_QUOTES, 'UTF-8') . ', ' . gettext('Thank you for registering with us !') . $external_warning .
            '<a class="btn-submit btn-account" href="userinfo">' . gettext('Go to my account') . '</a>');
    }
    if ($needs_email_activation){
	sendForgot(5,$list[0][2].", ".gettext("thank you for registering with us!")."<br>".gettext("An activation email has been sent to")." <b>".$email_html."</b>".$external_warning."<br><br>".gettext("You can now close this tab."),$list[0][6],$list[0][4]);
    } else {
	sendForgot(5,$list[0][2].", ".gettext("Thank you for registering with us !")." ".gettext("An email confirming your information has been sent to")." <b>".$email_html."</b><br><br>".
	    gettext("Your cardnumber is ")."<b><font color=\"#00AA00\">".$list[0][0]."</font></b><br><br><u>".gettext("To login to your account :")."</u><br>".
	    gettext("Your card alias (login) is ")." <b><font color=\"#00AA00\">".$list[0][6]."</font></b><br>".gettext("Your password is ")."<b><font color=\"#00AA00\">".$list[0][4]."</font></b>".$external_warning."<br><br>".gettext("You can now close this tab."),$list[0][6],$list[0][4]);
    }
}
if ($dealer_signup_popup) {
    $smarty->assign('popupwindow', 1);
    $list[0] = array_map(function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }, $list[0]);
}
$smarty->display('signup_header.tpl');
if ($dealer_signup_popup) echo '<div class="msg_success" role="status" style="color:#444;border-color:#aaa;background:#f2f2f2;margin:0 10px 10px;padding:20px;">';
?>

<blockquote>
    <div align="center"><br><br>
	<font color="#FF0000"><b><?php echo gettext("SIGNUP CONFIRMATION"); ?></b></font><br>
	<br/><br/>
	<?php if ($needs_email_activation){
			echo $list[0][2]; ?> <?php echo $list[0][1]; ?>, <?php echo gettext("thank you for registering with us!");?><br>
		  <?php echo gettext("An activation email has been sent to"); ?> <b><?php echo $email_html; ?></b><br><br>
	<?php }elseif (has_rights(ACX_DISTRIBUTION)){
			echo gettext("Your new customer was registered successfully");?><br>
		  <?php echo gettext("An email confirming registration information has been sent to customer to"); ?>&nbsp;<b><?php echo $email_html; ?></b><br><br>
			<h3>
			  <?php echo gettext("Cardnumber of ").$list[0][2]; ?> <?php echo $list[0][1] . gettext(" is "); ?> <b><font color="#00AA00"><?php echo $list[0][0]; ?></font></b><br><br><br><u>
			  <?php echo gettext("To login to account :"); ?></u><br>
			  <?php echo gettext("Card alias (login) is "); ?> <b><font color="#00AA00"><?php echo $list[0][6]; ?></font></b><br>
			  <?php echo gettext("Password is "); ?> <b><font color="#00AA00"><?php echo $list[0][4]; ?></font></b><br>
			</h3>
			<?php if (!$dealer_signup_popup) { ?><script type="text/javascript">window.opener.location.reload();</script><?php } ?>
	<?php }else {
			echo $list[0][2]; ?> <?php echo $list[0][1]; ?>, <?php echo gettext("Thank you for registering with us !");?><br>
		  <?php echo gettext("An email confirming your information has been sent to"); ?> <b><?php echo $email_html; ?></b><br><br>
			<h3>
			  <?php echo gettext("Your cardnumber is "); ?> <b><font color="#00AA00"><?php echo $list[0][0]; ?></font></b><br><br><br><u>
			  <?php echo gettext("To login to your account :"); ?></u><br>
			  <?php echo gettext("Your card alias (login) is "); ?> <b><font color="#00AA00"><?php echo $list[0][6]; ?></font></b><br>
			  <?php echo gettext("Your password is "); ?> <b><font color="#00AA00"><?php echo $list[0][4]; ?></font></b><br>
			</h3>
	<?php } ?>
		
</div>
</blockquote>      

<?php if ($dealer_signup_popup) {
    unset($_SESSION['dealer_signup_popup']);
?>
</div>
<div align="center">
    <input id="signup-result-close" class="form_input_button" type="button" value="<?php echo htmlspecialchars(gettext("Close Window"), ENT_QUOTES, 'UTF-8'); ?>">
</div>
<script type="text/javascript">
(function () {
    var button = document.getElementById('signup-result-close');
    button.onclick = function () { window.parent.postMessage({action:'closeAlert'}, '*'); };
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
