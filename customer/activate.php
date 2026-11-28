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


// get include
include ("./lib/customer.defines.php");
include ("./lib/customer.module.access.php");
include ("./lib/Form/Class.FormHandler.inc.php");
include ("./lib/customer.smarty.php");
require_once __DIR__ . '/lib/customer.oidc.php';

$key = a2b_getpost_scalar('key', $has_key, 4096);
$oidc_activation = isset($key) && strpos($key, 'oidc.') === 0;
if ($oidc_activation) {
	if (isset($_SESSION["date_activation"]) && time() <= $_SESSION["date_activation"]) {
		sleep(3);
		echo gettext("Sorry the activation has been sent already, please wait 1 minute before making any other try !");
		exit ();
	}
	$_SESSION["date_activation"] = time();
}

$HD_Form = new FormHandler("cc_card", "User");
$HD_Form->setDBHandler(DbConnect());
$HD_Form->init();

/**
 * Confirm an ordinary signup using the key from its activation link.
 *
 * The update applies only to the card read by this request, while it still has status 3
 * and the same key, email, login alias and password. A pending card can be retried with
 * its current key after a failed read or a concurrent edit.
 *
 * @param ADOConnection $db Customer database connection.
 * @param string $key Ordinary activation key, matched byte for byte against cc_card.loginkey.
 * @param int $confirmed_status Target status, 1 for active or 2 for pending administrator approval.
 * @param int|null $status Output by reference. A unique match sets the observed status. After a zero-row
 *                         update it is read again by card ID and key (0 if unavailable). A failed,
 *                         empty or ambiguous initial lookup preserves the caller's value.
 * @return array|false Row containing id, email, useralias, uipass and the original status (3) if this
 *                     request confirmed the card. Returns false for an unsuccessful or repeated confirmation.
 * @throws ADODB_Exception If a query fails with ADOdb exception handling enabled.
 */
function confirmOrdinarySignup($db, $key, $confirmed_status, &$status) {
	$rows = $db->GetAll('SELECT id, email, useralias, uipass, status FROM cc_card WHERE loginkey=BINARY ? LIMIT 2', array($key));
	if (!$rows || count($rows) !== 1) return false;
	$card = $rows[0];
	$status = (int)$card['status'];
	if ($status !== 3) return false;

	// A correction can change the credentials while retaining the same activation key.
	if (!$db->Execute('UPDATE cc_card SET status=? WHERE id=? AND status=3 AND loginkey=BINARY ?
		AND email=BINARY ? AND useralias=BINARY ? AND uipass=BINARY ?',
		array($confirmed_status, $card['id'], $key, $card['email'], $card['useralias'], $card['uipass']))) return false;
	if ($db->Affected_Rows() == 1) return $card;

	// Another request may already have confirmed this card.
	$status = (int)$db->GetOne('SELECT status FROM cc_card WHERE id=? AND loginkey=BINARY ?', array($card['id'], $key));
	return false;
}

$card = false;
$status = null;
if (!empty($key)) {
	$confirmed_status = $A2B->config["signup"]['activated'] ? 1 : 2;
	try {
		if ($oidc_activation) {
			$card = CustomerOidc::confirmSignup($HD_Form->DBHandle, $key, $A2B->config, true);
		} else {
			$card = confirmOrdinarySignup($HD_Form->DBHandle, $key, $confirmed_status, $status);
		}
	} catch (Exception $error) {
		error_log('Cannot confirm registration (' . get_class($error) . ')');
	}
}

if ($card) {
	$message = $confirmed_status === 1 ? gettext("Welcome! Your account has been successfully activated. Thank you!")
		: gettext('Your account is awaiting administrator approval.');

	try {
		$mail = new Mail(Mail :: $TYPE_SIGNUPCONFIRM, $card['id']);
		$mail->send($card['email']);

//		$mail->setTitle("NEW ACCOUNT CREATED : " . $mail->getTitle());
//		$mail->send(ADMIN_EMAIL);

	} catch (A2bMailException $e) {
		$message .= " Error : sent mail!";
	}
	$_SESSION['signup_confirmed'] = array(
		'message' => $message,
		'login' => $card['useralias'],
		'password' => $card['uipass']
	);
	header('Cache-Control: no-store');
	header('Location: index', true, 303);
	exit;
} else {
	$smarty->display('signup_header.tpl');
?>

<center>
<br/><br/><br/><br/>
<br/><br/><br/><br/>

<table width="400">
<tr><td colspan="2" bgcolor="#DDDDDD"></td></tr>
<tr><td colspan="2" bgcolor="#DDDDDD"></td></tr>
<tr>
<td bgcolor="#EEEEEE"><img src="<?php echo KICON_PATH;?>/khelpcenter.gif"/></td>
<td bgcolor="#EEEEEE">
<b>
<?php
if ($status === 1) {
	echo gettext("Your account is already activated.")." <br/>";
} elseif ($status === 2) {
	echo gettext('Your account is awaiting administrator approval.')." <br/>";
} else {
	echo gettext("Your account cannot be activated please contact <br/> the website administrator or retry later.")." <br/>";
}
?>
</b>
</td></tr>
<tr><td colspan="2" bgcolor="#DDDDDD"></td></tr>
<tr><td colspan="2" bgcolor="#DDDDDD"></td></tr>
</table>

<br/><br/><br/><br/>
<br/><br/><br/><br/>
</center>
   

<?php
}

// #### FOOTER SECTION
$smarty->display('signup_footer.tpl');

