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
include ("lib/customer.module.access.php");
if (isset($admin_login_card) && !customer_external_login($admin_login_card)) CustomerForms::deny();
if (CustomerForms::$onForms) {
    if (!has_rights(ACX_ACCESS)) CustomerForms::deny();
    CustomerForms::finishLogin();
}
include_once ("lib/customer.smarty.php");
include ("lib/epayment/includes/configure.php");
include ("lib/epayment/includes/html_output.php");
include ("./lib/epayment/includes/general.php");

if (!has_rights(ACX_ACCESS)) {
	Header("HTTP/1.0 401 Unauthorized");
	Header("Location: PP_error?c=accessdenied");
	die();
}

$inst_table = new Table();

$QUERY = "SELECT username, credit, lastname, firstname, address, city, state, country, zipcode, phone, email, fax, lastuse, activated, status, freetimetocall, label, " .
"packagetype, billingtype, startday, id_cc_package_offer, cc_card.id, currency, cc_card.useralias, UNIX_TIMESTAMP(cc_card.creationdate) creationdate FROM cc_card " .
"LEFT JOIN cc_tariffgroup ON cc_tariffgroup.id=cc_card.tariff LEFT JOIN cc_package_offer ON cc_package_offer.id=cc_tariffgroup.id_cc_package_offer " .
"LEFT JOIN cc_card_group ON cc_card_group.id=cc_card.id_group WHERE username = '" . $_SESSION["pr_login"] .
"' AND uipass = '" . $_SESSION["pr_password"] . "'";

$DBHandle = DbConnect();

$customer_res = $inst_table -> SQLExec($DBHandle, $QUERY);

if (!$customer_res || !is_array($customer_res)) {
	echo gettext("Error loading your account information!");
	exit ();
}

$customer_info = $customer_res[0];
if ($customer_info[14] != "1" && $customer_info[14] != "8") {
	Header("HTTP/1.0 401 Unauthorized");
	Header("Location: PP_error?c=accessdenied");
	die();
}

//$customer = $_SESSION["pr_login"];

getpost_ifset(array('posted', 'Period', 'frommonth', 'fromstatsmonth', 'tomonth', 'tostatsmonth', 'fromday', 'fromstatsday_sday', 'fromstatsmonth_sday', 'today', 'tostatsday_sday', 'tostatsmonth_sday', 'dsttype', 'sourcetype', 'clidtype', 'channel', 'resulttype', 'stitle', 'atmenu', 'current_page', 'order', 'sens', 'dst', 'src', 'clid','subscribe'));

$currencies_list = get_currencies();

$two_currency = false;
if (!isset ($currencies_list[strtoupper($customer_info[22])][2]) || !is_numeric($currencies_list[strtoupper($customer_info[22])][2])) {
	$mycur = 1;
} else {
	$mycur = $currencies_list[strtoupper($customer_info[22])][2];
	$display_currency = strtoupper($customer_info[22]);
	if (strtoupper($customer_info[22]) != strtoupper(BASE_CURRENCY))
		$two_currency = true;
}

$credit_cur = $customer_info[1] / $mycur;
$credit_cur = round($credit_cur, 5);

$aiphone_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '');
$aiphone_utm_source = rawurlencode(trim((string) parse_url('http://' . $aiphone_host, PHP_URL_HOST), '[]'));
$aiphone_promo_url = "https://chromewebstore.google.com/detail/pofkcckikkdhiieipefhkaelgnbdkcib?utm_source=" . $aiphone_utm_source . "&utm_medium=referral&utm_campaign=a2billing_customer_userinfo";

$smarty->display('main.tpl');
?>
	
<div>
<?php if (!empty($_SESSION['oidc_signup_link_failed'])) {
    unset($_SESSION['oidc_signup_link_failed']);
    echo '<p role="status">' . gettext('The external account could not be linked. Link it in My Profile.') . '</p>';
}
if (!empty($_SESSION['oidc_signup_mail_failed'])) {
    unset($_SESSION['oidc_signup_mail_failed']);
    echo '<p role="status">' . gettext('The registration email could not be sent.') . '</p>';
} ?>


<table  class="tablebackgroundblue" align="center" >
<tr>
	<td><img src="<?php echo KICON_PATH ?>/personal.gif" align="left" class="kikipic"/></td>
	<td width="50%"><font class="fontstyle_002">
	<?php echo gettext("LAST NAME");?> :</font>  <font class="fontstyle_007"><?php echo $customer_info[2]; ?></font>
	<br/><font class="fontstyle_002"><?php echo gettext("FIRST NAME");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[3]; ?></font>
	<br/><font class="fontstyle_002"><?php echo gettext("EMAIL");?> :</font> <font class="fontstyle_007"><?php echo CustomerInput::html($customer_info[10]); ?></font>
	<br/><font class="fontstyle_002"><?php echo gettext("PHONE");?> :</font><font class="fontstyle_007"> <?php echo $customer_info[9]; ?></font> 
	<br/><font class="fontstyle_002"><?php echo gettext("FAX");?> :</font><font class="fontstyle_007"> <?php echo $customer_info[11]; ?></font> 
	</td>
	<td width="50%">
	<font class="fontstyle_002"><?php echo gettext("ADDRESS");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[4]; ?></font>
	<br/><font class="fontstyle_002"><?php echo gettext("ZIP CODE");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[8]; ?></font> 
	<br/><font class="fontstyle_002"><?php echo gettext("CITY");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[5]; ?></font> 
	<br/><font class="fontstyle_002"><?php echo gettext("STATE");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[6]; ?></font> 
	<br/><font class="fontstyle_002"><?php echo gettext("COUNTRY");?> :</font> <font class="fontstyle_007"><?php echo $customer_info[7]; ?></font> 
	</td>
</tr>

<tr>
	<td></td>
	<td align="right">
		&nbsp;	
	</td>
	<td align="right">
		<?php if (has_rights (ACX_PERSONALINFO)){ ?>
		<a href="A2B_entity_card?atmenu=password&form_action=ask-edit&stitle=Personal+Information"><span class="cssbutton"><font color="red"><?php echo gettext("EDIT PERSONAL INFORMATION");?></font></span></a>
		<?php } ?>
	</td>
</tr>
</table>

<br>
<table style="width:70%;margin:0 auto;"  align="center" >
<tr>
	<td align="center">
		<table width="80%" align="center" class="tablebackgroundcamel">
		<tr>
			<td></td>
			<td width="50%" nowrap="nowrap">
			<br><font class="fontstyle_002"><?php echo gettext("CARD NUMBER");?> :</font><font class="fontstyle_007"> <?php echo $customer_info[0]; ?></font>
			<br><br>
			</td>
			<td width="50%" nowrap="nowrap">
			<br><font class="fontstyle_002"><?php echo gettext("BALANCE REMAINING");?> :</font><font class="fontstyle_007"> <?php display_refill_money($credit_cur,gettext($customer_info[22])); ?> </font>
			<?php if ($A2B->config["epayment_method"]['enable'] && $ACXPAYMENT_HISTORY > 0) { ?>
			<form action="checkout_payment.php" method="post" style="display:inline-block;margin:0 0 0 18px;">
				<input type="submit" class="form_input_button" value="<?php echo gettext("BUY CREDIT"); ?>">
			</form>
			<?php } ?>
			<br><br>
			</td>
			<?php
				if ($customer_info[15] > 0) {
					$freetimetocall_used = $A2B->FT2C_used_seconds($DBHandle, $customer_info[21], $customer_info[20], $customer_info[18], $customer_info[19]);?>
			</tr><tr><td /><td width="50%">
			<font class="fontstyle_002"><?php echo gettext("CALLING PACKAGE");?> :</font><br><font class="fontstyle_007"> <?php echo $customer_info[16]; ?> </font>
			</td>
			<td width="50%">
				<font class="fontstyle_002">
					<?php
					if (($customer_info[17]==0) || ($customer_info[17]==1)) {
						echo gettext("PACKAGE MINUTES REMAINING");?> :</font><br><font class="fontstyle_007"> <?php printf ("%d:%02d of %d:%02d",intval(($customer_info[15]-$freetimetocall_used) / 60),($customer_info[15]-$freetimetocall_used) % 60,intval($customer_info[15]/60),$customer_info[15] % 60);
					} else {
						echo gettext("PACKAGE MINUTES USED");?> :</font><br><font class="fontstyle_007"> <?php printf ("%d:%02d",intval($freetimetocall_used / 60),$freetimetocall_used % 60);
					}
					?>
				</font>
			</tr><tr><td /><td width="50%" /><td width="50%" />
			<?php }?>
			<td valign="bottom" align="right"><img src="<?php echo KICON_PATH ?>/help_index.gif" class="kikipic"></td>
		</tr>
		</table>
	</td>
</tr>
</table>
<?php
if(!empty($subscribe)){
     if($subscribe=="true"){
	 ?>
<div class="msg_success" style="width:70%;margin:0 auto;" ><?php echo gettext("Your subscription for an automique refill success"); ?>	</div>

<?php }else{ ?>
	<div class="msg_error" style="width:70%;margin:0 auto;"><?php echo gettext("Your subscription for an automique refill faild"); ?>	</div>
    <?php
   }
}
?>

<style type="text/css">
.aiphone-promo {
    display: block;
    width: 400px;
    max-width: 100%;
    margin: 10px auto 0;
}
.aiphone-promo img {
    display: block;
    width: 100%;
    height: auto;
}
</style>
<a class="aiphone-promo" href="<?php echo htmlspecialchars($aiphone_promo_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
    <img src="images/aiphone-marquee-promo-1400x560-white-20261008-v4.png" width="400" height="160" alt="AiPhone — Your SIP, Your mobile. Click2Call + Conferencing">
</a>
</div>

<?php
$smarty->display('footer.tpl');



		
