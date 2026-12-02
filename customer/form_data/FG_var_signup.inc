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

$quicksignup = !has_rights(ACX_DISTRIBUTION);
if ($quicksignup) {
    getpost_ifset(array('fullname', 'country', 'id_timezone'));
} else {
getpost_ifset(array('id', 'username', 'useralias', 'uipass', 'credit', 'tariff', 'activated', 'simultaccess', 'currency', 'typepaid', 'creditlimit', 'language', 'lastname',
	'firstname', 'email', 'address', 'city', 'state', 'id_timezone', 'country', 'zipcode', 'phone', 'fax', 'inuse', 'cid', 'runservice', 'firstusedate', 'expirationdate', 'enableexpire',
	'expiredays','company_name' , 'company_website' , 'vat_rn' , 'vat', 'traffic' , 'traffic_target','groupid', 'key', 'id_diller', 'margin', 'paypal', 'id_group'));
}

$callPlan_idlist = isset($A2B->config["signup"]['callplan_id_list']) ? $A2B->config["signup"]['callplan_id_list'] : NULL;
$group_idlist = isset($A2B->config["signup"]['group_id_list']) ? $A2B->config["signup"]['group_id_list'] : NULL;
if ($quicksignup) {
    $fullname = is_string($fullname) ? stripslashes($fullname) : '';
    if (!$external_signup) {
        $email = a2b_getpost_scalar('email', $has_email);
        $signup_form = compact('email', 'fullname', 'country', 'id_timezone');
        if ($form_action === 'add' && isset($_SESSION['signup_results'])) {
            foreach ($_SESSION['signup_results'] as $token => $previous) {
                if (!empty($previous['welcome_retry']) && $previous['email'] === $email && $previous['language'] === LANG
                    && (!isset($previous['welcome_form']) || $previous['welcome_form'] === $signup_form)) {
                    // A lost response can reopen the retry button. Only its POST sends mail.
                    header('Location: signup_confirmation.php?registration=' . $token, true, 303);
                    exit;
                }
            }
        }
    }
    if ($form_action !== 'resend_activation') {
	$signup_timer = $external_signup ? 'date_oidc_signup' : 'date_signup';
	if (isset($_SESSION[$signup_timer]) && time() - $_SESSION[$signup_timer] < 20) {
	    sendForgot(9,gettext("Please wait 1 minute before making any other request for the signup!"));
	}
	$_SESSION[$signup_timer] = time();
    }
    $full_name = explode(' ', $fullname);
    if (count($full_name) !== 2 || strlen($full_name[0]) < 2 || strlen($full_name[1]) < 2
        || a2b_text_length($full_name[0]) > 50 || a2b_text_length($full_name[1]) > 50) {
	sendForgot(7,gettext("Please provide your First and Last name"));
    }
    list($firstname,$lastname) = $full_name;
    $_POST["lastname"] = $lastname;
    $_POST["firstname"] = $firstname;
    if (!$external_signup) {
        if (!isset($_POST['email']) || !a2b_valid_card_email($email)) {
            sendForgot(7,gettext("Please provide your valid email address"));
        }
        $_POST['email'] = $email;
    }
    $_POST["language"] = $language = LANG;

    list($tariff) = explode(',',$callPlan_idlist);
    list($id_group) = explode(',',$group_idlist);
    $currency = BASE_CURRENCY;
}
//put parameter in session
$HD_Form = new FormHandler("cc_card", "User");
if ($quicksignup) $HD_Form->FG_ADDITION_BOUND_VALUES = array('firstname' => $firstname, 'lastname' => $lastname);
$HD_Form->FG_DEBUG = 0;

$HD_Form->FG_TABLE_DEFAULT_SENS = "ASC";
$HD_Form->FG_FILTER_SEARCH_SESSION_NAME = 'entity_card_selection';
$HD_Form->FG_ADDITION = true;

$HD_Form->setDBHandler(DbConnect());

if (!$quicksignup && !empty ($key)) {
	$_SESSION["key"] = $key;
}

if (empty($language)) $_POST["language"] = $language = LANG;

if (has_rights (ACX_DISTRIBUTION) && (isset($id_diller) && $id_diller > 0)) {
	if (!empty($_SESSION["dillertariffs"]))  {
		$callPlan_idlist = $_SESSION["dillertariffs"];
	}
	if (!empty($_SESSION["dillergroups"]))  {
		$group_idlist = $_SESSION["dillergroups"];
	}
}

if (strlen($callPlan_idlist) == 0) {
	exit ("No Call Plan Defined.");
}
$call_table = new Table("cc_tariffgroup", "tariffgroupname,id");
$callPlan_list = $call_table->Get_list($HD_Form->DBHandle, "id in ($callPlan_idlist)", "FIELD(id,".$callPlan_idlist.")", "ASC");

if (!is_array($callPlan_list) || count($callPlan_list) <= 0) {
	exit (gettext("No Call Plan id are defined"));
}
$flag = true;
if ($tariff != "" || $tariff != null) {
	$callPlan_count = count($callPlan_list);
	for ($i = 0; $i < $callPlan_count; $i++) {
		if ($callPlan_list[$i][1] == trim($tariff, "\'")) {
			$flag = false;
		}
	}
	if ($flag) {
		exit ("Invalid Call Plan Id");
	}
}
if (strlen($group_idlist) == 0) {
	exit ("No Groups Defined.");
}
$call_table = new Table("cc_card_group", "name,id");
$group_list = $call_table->Get_list($HD_Form->DBHandle, "id in ($group_idlist)", "FIELD(id,".$group_idlist.")", "ASC");

if (!is_array($group_list) || count($group_list) <= 0) {
	exit (gettext("No Group id are defined"));
}
$flag = true;
if ($id_group != "" || $id_group != null) {
	$group_count = count($group_list);
	for ($i = 0; $i < $group_count; $i++) {
		if ($group_list[$i][1] == trim($id_group, "\'")) {
			$flag = false;
		}
	}
	if ($flag) {
		exit ("Invalid Group Id");
	}
}

$maxi = $maxi2 = $maxi3 = $pass = $loginkey = '';
//	-= Need to install GeoIP http://ua2.php.net/manual/en/geoip.setup.php =-
if (($form_action == 'ask-add' || $form_action == 'add' || $form_action == 'resend_activation') && (geoip_db_avail(GEOIP_REGION_EDITION_REV0) || geoip_db_avail(GEOIP_REGION_EDITION_REV1))) {
	$countryregion = geoip_record_by_name($_SERVER['REMOTE_ADDR']);
} elseif (!$quicksignup) {
	$country = $region = "";
}

$country_city_list = array (array('Jeru'  ,'Israel' ),
			    array('Berlin','Germany')
			    );
$town = "";
foreach ($country_city_list as $cur_value) {
	if ($cur_value[1]==$countryregion['country_name'])
	    $town = $cur_value[0];
}

if (!$quicksignup) {
$currency_list = array ();
$currency_list_r = array ();
$indcur = 0;

$currencies_list = get_currencies();
$yesno_list = array(array(gettext('yes').'&nbsp','1'),array(gettext('no').'&nbsp','0'));

foreach ($currencies_list as $key => $cur_value) {
	$currency_list[$key] = array (
		$cur_value[1] . ' (' . $cur_value[2] . ')',
		$key
	);
	$currency_list_r[$key] = array (
		$key,
		$cur_value[1]
	);
	$currency_list_key[$key][0] = $key;
}
}

$HD_Form->CV_DISPLAY_LINE_TITLE_ABOVE_TABLE = false;
$HD_Form->CV_TEXT_TITLE_ABOVE_TABLE = '';
$HD_Form->CV_DISPLAY_FILTER_ABOVE_TABLE = false;
$HD_Form->FG_LIMITE_DISPLAY = 10;
if (!($popup_select >= 1))
	$HD_Form->FG_EXPORT_CSV = true;
if (!($popup_select >= 1))
	$HD_Form->FG_EXPORT_XML = true;

if (($popup_select >= 1))
	$HD_Form->FG_LIMITE_DISPLAY = 7;

$HD_Form->CV_FOLLOWPARAMETERS = "&popup_select=" . $popup_select . "&popup_formname=" . $popup_formname . "&popup_fieldname=" . $popup_fieldname;

if (isset ($form_action) && $form_action == "add") {
	$array_card_generated = gen_card_with_alias();
	$maxi = $array_card_generated[0];
	$maxi2 = $array_card_generated[1];
	$pass = MDP_STRING(10);
	$loginkey = MDP_STRING(20);
}

$language_editFG = $currency_editFG = $lastname_editFG = $firstname_editFG = '';
$company_name_editFG = $address_editFG = $city_editFG = $state_editFG = $country_editFG = '';
$zipcode_editFG = $id_timezone_editFG = $phone_editFG = $fax_editFG = '';
$company_website_editFG = $VAT_RN_editFG = $VAT_editFG = '';
$traffic_editFG = $traffic_target_editFG = $subscriber_editFG = '';

if (LANGUAGE_ENABLE && !$quicksignup)  {
$language_list = Constants::getLanguagesList();
$HD_Form->AddEditElement(gettext("LANGUAGE")." *",
		"language",
		"$language",
		"SELECT",
		'autocomplete="off"', "",
		"", "list", "", "", "", $language_list, "%1", "", "");
$language_editFG = "language,";
}
if (CURRENCY_ENABLE && !$quicksignup)  {
$HD_Form->AddEditElement(gettext("CURRENCY")." *",
		"currency",
		"$currency",
		"SELECT",
		'autocomplete="off"', "",
		"", "list", "", "", "", $currency_list, "%1", "", "");
$currency_editFG = "currency,";
}
$comp_zero = $comp_date_plus = '';
if (isset ($form_action) && $form_action == "ask-add") {
	$begin_date = date("Y");
	$begin_date_plus = date("Y") + 10;
	$end_date = date("-m-d H:i:s");
	$comp_date = "value='" . $begin_date . $end_date . "'";
	$comp_date_plus = "value='" . $begin_date_plus . $end_date . "'";
	$paypal = isset($_SESSION["paypal"]) ? $_SESSION["paypal"] : 0;
}
if (LASTNAME_ENABLE || $quicksignup)  {
$HD_Form->AddEditElement(gettext("LASTNAME")." *",
		"lastname",
		'$value',
		"INPUT",
		"style=\"width:260px\" maxlength=50 autocomplete=\"off\"", "11",
		gettext("Insert your lastname"), "", "", "", "", "", "", "", "");
$lastname_editFG = "lastname,";
}
if (FIRSTNAME_ENABLE || $quicksignup)  {
$HD_Form->AddEditElement(gettext("FIRSTNAME")." *",
		"firstname",
		'$value',
		"INPUT",
		"style=\"width:260px\" maxlength=50 autocomplete=\"off\"", "11",
		gettext("Insert your firstname"), "", "", "", "", "", "", "", "");
$firstname_editFG = "firstname,";
}

if (COMP_ENABLE && !$quicksignup)  {
$HD_Form->AddEditElement(gettext("COMPANY NAME"),
		"company_name",
		'$value',
		"INPUT",
		"style=\"width:260px\" maxlength=50 autocomplete=\"off\"", "",
		gettext("Insert Company name of this customer"), "", "", "", "", "", "", "NO", "");
$company_name_editFG = "company_name,";
}
$group_editFG = "";
if (!$quicksignup && strpos($group_idlist, ',') !== false) {
	$HD_Form->AddEditElement(gettext("CUSTOMER GROUP"),
		"id_group",
		"$id_group",
		"SELECT",
		'autocomplete="off"', "",
		"", "list", "", "", "", $group_list, "%1", "", "");
$group_editFG = "id_group,";
}

if (!$quicksignup && strpos($callPlan_idlist, ',') !== false) {
	$HD_Form->AddEditElement(gettext("CALL PLAN"),
								"tariff",
								"$tariff",
								"SELECT",
								'autocomplete="off"', "",
								"", "list", "", "", "", $callPlan_list, "%1", "", "");
$group_editFG .= "tariff,";
}

if (!$quicksignup)  {
	$HD_Form -> AddEditElement (gettext("MARGIN").", %%",
								"margin",
								'$value',
								"INPUT",
								"style=\"width:260px\" maxlength=3 autocomplete=\"off\"",
								"27", "(0..100)%",
								"", "", "", "", "", "", "NO", "");
$group_editFG .= "margin,";

}

$HD_Form->AddEditElement(gettext("EMAIL")." *",
		"email",
		'$value',
		"INPUT",
		"style=\"width:260px\" maxlength=70 autocomplete=\"off\"", $external_signup ? "" : "1",
		gettext("Insert your email"), "", "", "", "", "", "", "", "");

if (ADDRESS_ENABLE && !$quicksignup)  {
$HD_Form->AddEditElement(gettext("ADDRESS")." *",
		"address",
		'$value',
		"INPUT",
		"style=\"width:260px\" maxlength=100 autocomplete=\"off\"", "0",
		gettext("Insert your address"), "", "", "", "", "", "", "", "");
$address_editFG = ",address";
}

if (CITY_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("CITY")." *",
								"city",
								'$value',
								"INPUT",
								"style=\"width:260px\" maxlength=40 autocomplete=\"off\"", "0",
								gettext("Insert your city"), "", "", "", "", "", "", "", "");
	$city_editFG = ",city";
}

if (STATE_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("STATE/PROVINCE"),
								"state",
								'$value',
								"INPUT",
								"style=\"width:260px\" maxlength=40 autocomplete=\"off\"", "11",
								gettext("Insert your state"), "", "", "", "", "", "", "NO", "");
	$state_editFG = ",state";
}

if (COUNTRY_ENABLE || $quicksignup)  {
	if (isset($form_action) && $form_action == 'ask-add') {
		$country = $countryregion['country_code3'];
		if ($country=="") {
			$country = 'USA';
		}
	}
	$HD_Form->AddEditElement(gettext("COUNTRY")." *",
								"country",
								"$country",
								"SELECT", "style=\"max-width: 262px\" autocomplete=\"off\"", "", "",
								"sql",
								"cc_country", "countryname, countrycode", 
								"", "", "%1", "", "", "", '');
	$country_editFG = ",country";
}

if (ZIPCODE_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("ZIP/POSTAL CODE")." *",
								"zipcode",
								'$value',
								"INPUT",
								"style=\"width:260px\" maxlength=20 autocomplete=\"off\"","0",
								gettext("Insert your zipcode"), "", "", "", "", "", "", "", "");
	$zipcode_editFG = ",zipcode";
}

if (TIMEZONE_ENABLE || $quicksignup)  {
	if (isset($form_action)) {
//	-= Need to install GeoIP http://ua2.php.net/manual/en/geoip.setup.php =-
		$timezone_list = get_timezones();
		$one_select = false;
		if (!$quicksignup && function_exists('geoip_time_zone_by_country_and_region') && ($form_action == 'ask-add' || $form_action == 'add')) {
			if ($countryregion===false) {
				$country = $region = "";
			} else {
				$country = $countryregion['country_code'];
				$region = $countryregion['region'];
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
				$UserDateTimeZone	= new \DateTimeZone(geoip_time_zone_by_country_and_region($country,$region));
			} catch (\Exception $e) {
				$UserDateTimeZone	= new \DateTimeZone('UTC');
			}
			$zonename		= $UserDateTimeZone->getName();
//			$UserDateTime		= new DateTime(null, $UserDateTimeZone);
//			$servergmt		= $UserDateTimeZone->getOffset($UserDateTime);
			$UserDateTime		= new DateTime('2019-12-14', $UserDateTimeZone);
			$servergmt		= $UserDateTime->getOffset();
		} else $servergmt = SERVER_GMT;
		foreach ($timezone_list as $key => $cur_value) {
			$timezone_list[$key] = array (
				$cur_value[2],
				$key
			);
			if (!$quicksignup && ($form_action == 'ask-add' || $form_action == 'add')) {
				if (in_array($servergmt, $cur_value) && !$one_select) {
					$cur_id_timezone = $key.";".$zonename;
					if ($town=="" || strpos($cur_value[2], $town) !== false) {
						$timezone_list[$key][1] = $cur_id_timezone;
						if ($zonename != "") $timezone_list[$key][0] = substr_replace($cur_value[2],") ".$zonename,strpos($cur_value[2],')'));
						if (!isset($id_timezone) || $key == $id_timezone)
							$id_timezone = $cur_id_timezone;
						$one_select = true;
					}
				}
			}
		}
	}
	$HD_Form->AddEditElement(gettext("TIMEZONE")." *",
								"id_timezone",
								"$id_timezone",
								"SELECT",
								"style=\"max-width:262px\" autocomplete=\"off\"", "", "",
								"list", "", "", "",
								$timezone_list,
								"%1", "", "");
	$id_timezone_editFG = ",id_timezone";
}

if (PHONE_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("PHONE NUMBER")." *",
								"phone",
								'$value',
								"INPUT", "style=\"width:260px\" maxlength=20 autocomplete=\"off\"",
								"7", "", "", "", "", "", "", "", "", "");
	$phone_editFG = ",phone";
}

if (FAX_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("FAXNUMBER"), 
								"fax", 
								'$value', 
								"INPUT", "style=\"width:260px\" maxlength=20 autocomplete=\"off\"",
								"7", gettext("Insert your fax number"), "", "", "", "", "", "", "NO");
	$fax_editFG = ",fax";
}

if (COMP_WEB_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("COMPANY WEBSITE"), 
								"company_website",
								'$value',
								"INPUT", "style=\"width:260px\" maxlength=60 autocomplete=\"off\"",
								"8", gettext("Insert the company website of this customer"), "", "", "", "", "", "", "NO", "");
	$company_website_editFG = ",company_website";
}

if (VAT_RN_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("VAT REGISTRATION NUMBER "), 
								"vat_rn", 
								'$value', 
								"INPUT", "style=\"width:260px\" maxlength=40 autocomplete=\"off\"",
								"", gettext("Insert the VAT registration number of this customer"), "", "", "", "", "", "", "NO", "");
	$VAT_RN_editFG = ",vat_rn";

	$HD_Form -> AddEditElement (gettext("VAT").", %%",
								"vat",
								'$value',
								"INPUT",
								"style=\"width:260px\" maxlength=6 autocomplete=\"off\"",
								"12", "%%",
								"", "", "", "", "", "", "NO", "");
	$VAT_editFG = ",vat";
}

if (TRAFFIC_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("TRAFFIC PER MONTH"), 
								"traffic", 
								'$value', 
								"INPUT", "style=\"width:260px\" maxlength=20 autocomplete=\"off\"",
								"4", gettext("Insert the traffic per month for this customer"), "", "", "", "", "", "", "NO", "");
	$traffic_editFG = ",traffic";
}

if (TRAFFIC_TARGET_ENABLE && !$quicksignup)  {
	$HD_Form->AddEditElement(gettext("TARGET TRAFFIC"),
								"traffic_target",
								'',
								"TEXTAREA", "cols=45 rows=4 autocomplete=\"off\"",
								"", gettext("Insert the target traffic description"), "", "", "", "", "", "", "", "");
	$traffic_target_editFG = ",traffic_target";
}

if (!$quicksignup)  {
	$HD_Form -> AddEditElement (gettext("SUBSCRIBER"),
								"id_diller",
								'$value',
								"INPUT",
								'style=\"width:260px\" maxlength=20 readonly style="color: gray;" autocomplete="off"',
								"6",
								"", "", "", "", "", "", "", "", "");
	$subscriber_editFG = ",id_diller";
    if (!empty($_SESSION["paypal"])) {
	$HD_Form -> AddEditElement (gettext("PAYPAL PAYMENT"),
								"paypal",
								$paypal,
								"SELECT",
								'autocomplete="off"',
								"",
								"",
								"list", "", "", "", $yesno_list, "%1", "", gettext("Apply PayPal payment to this customer"));
	$subscriber_editFG .= ",paypal";
    }
} else {
    $HD_Form->FG_QUERY_ADITION_HIDDEN_FIELDS = "id_diller, language, currency, tariff, id_group, ";
    $HD_Form->FG_QUERY_ADITION_HIDDEN_VALUE = "0, $language, $currency, $tariff, $id_group, ";
}

$HD_Form->FieldEditElement( $language_editFG . $currency_editFG . $lastname_editFG . $firstname_editFG . $company_name_editFG . $group_editFG . 'email' . $address_editFG .
			    $city_editFG . $state_editFG . $country_editFG . $zipcode_editFG . $id_timezone_editFG . $phone_editFG . $fax_editFG .
			    $company_website_editFG . $VAT_RN_editFG . $VAT_editFG . $traffic_editFG . $traffic_target_editFG . $subscriber_editFG );

if (!isset ($myusername))
	$myusername = '';

//Code here for Getting Data from configuration files

if (!$A2B->config["signup"]['expirationdate']) {
	$comp_date_plus = '';
	$begin_date = date("Y");
	$begin_date_plus = date("Y") + 10;
	$end_date = date("-m-d H:i:s");
	$comp_date_plus = $begin_date_plus . $end_date;
} else {
	$comp_date_plus = $A2B->config["signup"]['expirationdate'];
}

$mytariff = '';
$mycredit = '';

$iax_account		= $A2B->config["signup"]['iax_account'] ? 1 : 0;
$sip_account		= $A2B->config["signup"]['sip_account'] ? 1 : 0;
$myexpiredays		= $A2B->config["signup"]['expiredays'];
$myexpirationdate	= $comp_date_plus;
$mytypepaid		= $A2B->config["signup"]['typepaid'];
$myenableexpire 	= $A2B->config["signup"]['enableexpire'];
$myrunservice		= $A2B->config["signup"]['runservice'];
$mysimultaccess 	= $A2B->config["signup"]['simultaccess'];
$mycredit		= $A2B->config["signup"]['credit'];

$myactivated		= $A2B->config["signup"]['activated'] ? 't' : 'f';
$mycreditlimit		= $A2B->config["signup"]['creditlimit'];

if (!$quicksignup) {
	$status = 1;
} elseif ($A2B->config["signup"]['activatedbyuser'] || ($external_signup && $external_identity['email_verified_for_link'])) {
	$status = $A2B->config["signup"]['activated'] ? 1 : 2;
} else {
	$status = 3; // Waiting for email confirmation.
	if ($external_signup) $loginkey = CustomerOidc::signupKey($activation_token);
}

$HD_Form->FG_QUERY_ADITION_HIDDEN_FIELDS .= "iax_buddy, sip_buddy, expiredays, expirationdate, typepaid, enableexpire, runservice, simultaccess, credit, username, useralias, uipass, loginkey, status";
$HD_Form->FG_QUERY_ADITION_HIDDEN_VALUE .= "$iax_account, $sip_account, $myexpiredays, $myexpirationdate, $mytypepaid, $myenableexpire, $myrunservice, $mysimultaccess, $mycredit, $maxi, $maxi2, $pass, $loginkey, $status";

$HD_Form->FG_QUERY_EXTRA_HIDDED = array (
	$maxi,
	$maxi2,
	$pass,
	$loginkey
);

if (!$quicksignup) {
	if (strpos($callPlan_idlist, ',') === false) {
		$HD_Form->FG_QUERY_ADITION_HIDDEN_FIELDS .= ", tariff";
		$HD_Form->FG_QUERY_ADITION_HIDDEN_VALUE .= ", $callPlan_idlist";
	}
	if (strpos($group_idlist, ',') === false) {
		$HD_Form->FG_QUERY_ADITION_HIDDEN_FIELDS .= ", id_group";
		$HD_Form->FG_QUERY_ADITION_HIDDEN_VALUE .= ", $group_idlist";
	}
}

$HD_Form->FG_QUERY_ADITION_HIDDEN_FIELDS .= ", dillertariffs, dillergroups";
$HD_Form->FG_QUERY_ADITION_HIDDEN_VALUE .= ", $callPlan_idlist, $group_idlist";

$HD_Form->FG_FILTER_APPLY = false;
$HD_Form->FG_FILTERFIELD = 'cardnumber';
$HD_Form->FG_FILTERFIELDNAME = 'cardnumber';
$HD_Form->FG_FILTER_FORM_ACTION = 'list';

$HD_Form->FG_INTRO_TEXT_EDITION = gettext("You can modify, through the following form, the different properties of your " . $HD_Form->FG_INSTANCE_NAME);
$HD_Form->FG_INTRO_TEXT_ASK_DELETION = gettext("If you really want to remove this " . $HD_Form->FG_INSTANCE_NAME . ", click on the delete button.");
$HD_Form->FG_INTRO_TEXT_ADD = gettext("you can add easily a new " . $HD_Form->FG_INSTANCE_NAME . ".<br>Fill the following fields and confirm by clicking on the button add.");

$HD_Form->FG_INTRO_TEXT_ADITION = '';
$HD_Form->FG_TEXT_ADITION_CONFIRMATION = "<font>" . gettext("Thanks for registering with us.<br>A email with information about your account has been sent to ") . (isset($_POST["email"]) ? CustomerInput::html($_POST["email"]) : '') . "<br><br><b>" . gettext("Your card number is ") . $maxi . "</b><br><b>" . gettext("Your login is ") . $maxi2 . "</b><br><b>" . gettext("Your password is ") . $pass . "</b></font>";

$HD_Form->FG_BUTTON_EDITION_SRC = $HD_Form->FG_BUTTON_ADITION_SRC = Images_Path . "/cormfirmboton.gif";
$HD_Form->FG_ADD_PAGE_CONFIRM_BUTTON = gettext("SIGNUP");

$HD_Form->FG_ADDITIONAL_FUNCTION_BEFORE_ADD = $quicksignup ? '' : 'convert_username_to_id';
$HD_Form->FG_ADDITIONAL_FUNCTION_AFTER_ADD = $status === 3 ? 'create_notification_signup' : 'processing_card_signup';

$HD_Form->FG_GO_LINK_AFTER_ACTION_EDIT = $_SERVER['PHP_SELF'] . "?atmenu=document&stitle=Document&wh=AC&id=";
$HD_Form->FG_GO_LINK_AFTER_ACTION_DELETE = $_SERVER['PHP_SELF'] . "?atmenu=document&stitle=Document&wh=AC&id=";
