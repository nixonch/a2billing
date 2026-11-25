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

// check if the script has been already called in the previous minute, no multiple signup
if (!isset ($_SESSION["date_activation"]) || (time() - $_SESSION["date_activation"]) > 0) {
	$_SESSION["date_activation"] = time();
} else {
	sleep(3);
	echo gettext("Sorry the activation has been sent already, please wait 1 minute before making any other try !");
	exit ();
}

getpost_ifset(array ( 'key' ));

$HD_Form = new FormHandler("cc_card", "User");
$HD_Form->setDBHandler(DbConnect());
$HD_Form->init();

if (empty ($key))
	$key = null;

$result = null;
$instance_sub_table = new Table('cc_card', "username, lastname, firstname, email, uipass, credit, useralias, loginkey, status, id");
$QUERY = "loginkey = ?";
$list = $instance_sub_table->Get_list($HD_Form->DBHandle, $QUERY,
	null, null, null, null, null, null, null, 0, array($key));

if (isset ($key) && !empty($list) && in_array($list[0][8], array(2, 3))) {
	if ($A2B->config["signup"]['activated']) {
		// Status : 1 - Active
		$QUERY = "UPDATE cc_card SET status = 1 WHERE ( status = 2 OR status = 3 ) AND loginkey = ?";
	} else {
		// Status : 2 - New
		$QUERY = "UPDATE cc_card SET status = 2 WHERE ( status = 2 OR status = 3 ) AND loginkey = ?";
	}
	$result = $instance_sub_table->SQLExec($HD_Form->DBHandle, $QUERY, 0, 0, array($key));
}

if ($result) {

	list ($username, $lastname, $firstname, $email, $uipass, $credit, $cardalias, $loginkey, $status, $idcard) = $list[0];
	$message = gettext("Welcome! Your account has been successfully activated. Thank you!");

	try {
		$mail = new Mail(Mail :: $TYPE_SIGNUPCONFIRM, $idcard);
		$mail->send($email);

//		$mail->setTitle("NEW ACCOUNT CREATED : " . $mail->getTitle());
//		$mail->send(ADMIN_EMAIL);

	} catch (A2bMailException $e) {
		$message .= " Error : sent mail!";
	}
	$_SESSION['signup_confirmed'] = array(
		'message' => $message,
		'login' => $cardalias,
		'password' => $uipass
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
if (!empty($list) && $list[0][8] == "1") {
	echo gettext("Your account is already activated.")." <br/>";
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

