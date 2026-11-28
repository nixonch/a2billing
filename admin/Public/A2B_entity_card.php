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


include ("../lib/admin.defines.php");
include ("../lib/admin.module.access.php");
include ("../lib/Form/Class.FormHandler.inc.php");
include ("./form_data/FG_var_card.inc");
include ("../lib/admin.smarty.php");


if (! has_rights (ACX_CUSTOMER)) { 
	Header ("HTTP/1.0 401 Unauthorized");
	Header ("Location: PP_error.php?c=accessdenied");	   
	die();	   
}

$card_request = $HD_Form->getProcessed();
if (isset($card_request['deleteselected'])) {
    http_response_code(400);
    exit(gettext('Use the customer deletion confirmation to remove a customer and linked records.'));
}

$HD_Form -> setDBHandler (DbConnect());
$HD_Form -> init();

if (isset($form_action) && $form_action == 'auto-create-sip') {
	Header('Content-Type: application/json; charset=UTF-8');
	$result = array('success' => false, 'message' => gettext('Could not create SIP extension.'));
	$card_id = isset($_POST['card_id']) && is_scalar($_POST['card_id']) && ctype_digit((string) $_POST['card_id']) ? (int) $_POST['card_id'] : 0;
	if ($_SERVER['REQUEST_METHOD'] == 'POST' && $card_id > 0) {
		$DBHandle = $HD_Form->DBHandle;
		$defaults = get_sip_extension_defaults($card_id, $DBHandle);
		if ($defaults !== false) {
			if ($defaults['extquantity'] < 1 || $defaults['extstart'] < $defaults['extmin'] || $defaults['extstart'] > $defaults['extmax']) {
				$result['message'] = gettext('No SIP extensions available within the customer limit or range.');
			} else {
				$created = gen_friends($card_id, $defaults['extstart'], 1, $defaults['extmin'], $defaults['extmax'], $DBHandle, $A2B);
				if (count($created) == 1) {
					// The generator returns numbers even if an INSERT fails: verify the saved peer.
					$peer_result = $DBHandle->Execute("SELECT regexten, defaultuser, secret FROM cc_sip_buddies WHERE id_cc_card = $card_id AND external = 0 AND regexten = " . $DBHandle->qstr($created[0]));
					if ($peer_result && ($peer = $peer_result->fetchRow())) {
						$DBHandle->Execute("UPDATE cc_card SET sip_buddy = '1' WHERE id = $card_id");
						if (!USE_REALTIME) {
							NotificationsDAO::AddNotification('sip_changed', Notification::$HIGH, Notification::$ADMIN, $_SESSION['admin_id']);
						}
						$log = new Logger();
						$log->insertLog_Update($_SESSION['admin_id'], 1, 'SIP EXTENSION ADDED', $peer[0], 'cc_sip_buddies', $_SERVER['REMOTE_ADDR'], 'A2B_entity_card.php', '', 0);
						$result = array('success' => true, 'message' => htmlspecialchars(gettext('SIP extension created successfully.'), ENT_QUOTES, 'UTF-8') . '<br><br><strong>REGEXTEN:</strong> ' . htmlspecialchars($peer[0], ENT_QUOTES, 'UTF-8') . '<br><strong>DEFAULTUSER:</strong> ' . htmlspecialchars($peer[1], ENT_QUOTES, 'UTF-8') . '<br><strong>SECRET:</strong> ' . htmlspecialchars($peer[2], ENT_QUOTES, 'UTF-8'));
					}
				}
			}
		}
	}
	if (!$result['success']) $result['message'] = htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8');
	echo json_encode($result);
	exit;
}

$HD_Form -> FG_EDITION_LINK	       = $_SERVER['PHP_SELF']."?form_action=ask-edit&current_page=$current_page&filterprefix=$filterprefix&id=";
//$HD_Form -> FG_DELETION_LINK	= "url:".$_SERVER['PHP_SELF']."?form_action=ask-delete&current_page=$current_page&filterprefix=$filterprefix&popup_select=4&id=";

/********************************* BATCH UPDATE ***********************************/
getpost_ifset(array('popup_formname', 'popup_fieldname', 'upd_inuse', 'upd_status', 'upd_language', 'upd_tariff', 'upd_credit',
 	'upd_credittype', 'upd_simultaccess', 'upd_currency', 'upd_typepaid', 'upd_creditlimit', 'upd_enableexpire', 'upd_expirationdate', 
	'upd_expiredays', 'upd_runservice', 'upd_runservice', 'batchupdate', 'check', 'type', 'mode', 'addcredit', 'cardnumber','description',
	'upd_id_group','upd_discount','upd_refill_type','upd_description','upd_id_seria', 'upd_vat', 'upd_country'));



// CHECK IF REQUEST OF BATCH UPDATE
if ($batchupdate == 1 && is_array($check)) {
	$SQL_REFILL="";
	$HD_Form->prepare_list_subselection('list');
	
	if (isset($check['upd_credit'])||(strlen(trim($upd_credit))>0)) {//set to refil
		$SQL_REFILL_CREDIT="";
		$SQL_REFILL_WHERE="";
		if($type["upd_credit"] == 1) {//equal
			$SQL_REFILL_CREDIT="($upd_credit -credit) ";
			$SQL_REFILL_WHERE=" AND $upd_credit<>credit ";//never write 0 refill
		} elseif($type["upd_credit"] == 2) {//+-
			 $SQL_REFILL_CREDIT="($upd_credit) ";
		}else{ 
			 $SQL_REFILL_CREDIT="(-$upd_credit) ";
		}
		$SQL_REFILL="INSERT INTO cc_logrefill (credit,card_id,description,refill_type)
		SELECT $SQL_REFILL_CREDIT,a.id,'$upd_description','$upd_refill_type' from  ".$HD_Form->FG_TABLE_NAME."  as a ";
		if (strlen($HD_Form->FG_TABLE_CLAUSE)>1) {
			$SQL_REFILL .= ' WHERE '.$HD_Form->FG_TABLE_CLAUSE.$SQL_REFILL_WHERE;
		}elseif((strlen($SQL_REFILL_WHERE)>1)&&($type["upd_credit"] == 1)) {
			$SQL_REFILL .= " WHERE $upd_credit<>credit ";
		}
	}

	// Array ( [upd_simultaccess] => on [upd_currency] => on )	
	$loop_pass=0;
	$SQL_UPDATE = '';
	foreach ($check as $ind_field => $ind_val) {
		//echo "<br>::> $ind_field -";
		$myfield = substr($ind_field,4);
		if ($loop_pass!=0) $SQL_UPDATE.=',';
		
		// Standard update mode
		if (!isset($mode["$ind_field"]) || $mode["$ind_field"]==1) {		
			if (!isset($type["$ind_field"])) {		
				$SQL_UPDATE .= " $myfield='".$$ind_field."'";
			} else {
				$SQL_UPDATE .= " $myfield='".$type["$ind_field"]."'";
			}
		// Mode 2 - Equal - Add - Subtract
		} elseif($mode["$ind_field"]==2) {
			if (!isset($type["$ind_field"])) {		
				$SQL_UPDATE .= " $myfield='".$$ind_field."'";
			} else {
				if ($type["$ind_field"] == 1) {
					$SQL_UPDATE .= " $myfield='".$$ind_field."'";					
				} elseif ($type["$ind_field"] == 2) {
					$SQL_UPDATE .= " $myfield = $myfield +'".$$ind_field."'";
				} else {
					$SQL_UPDATE .= " $myfield = $myfield -'".$$ind_field."'";
				}				
			}
		}
		$loop_pass++;
	}
	
	$SQL_UPDATE = "UPDATE $HD_Form->FG_TABLE_NAME SET $SQL_UPDATE";
	if (strlen($HD_Form->FG_TABLE_CLAUSE)>1) {
		$SQL_UPDATE .= ' WHERE ';
		$SQL_UPDATE .= $HD_Form->FG_TABLE_CLAUSE;
	}
	$update_msg_error = '<center><font color="red"><b>'.gettext('Could not perform the batch update!').'</b></font></center>';
	
	if (!$HD_Form -> DBHandle -> Execute("begin")){
		$update_msg = $update_msg_error;
	} else {
		
		if (isset($check['upd_credit']) && (strlen(trim($upd_credit))>0) && ($upd_refill_type>=0)) {
			if (! $res = $HD_Form -> DBHandle -> Execute($SQL_REFILL)) {
				$update_msg.= '<br/><center><font color="red"><b>'.gettext('Could not perform refill log for the batch update!').'</b></font></center>';
			}
		}
		if(!$HD_Form -> DBHandle -> Execute($SQL_UPDATE)){
			$update_msg = $update_msg_error;
		}
		if (! $res = $HD_Form -> DBHandle -> Execute("commit")) {
			$update_msg = '<center><font color="green"><b>'.gettext('The batch update has been successfully perform!').'</b></font></center>';
		}
	
	};
}


if ($id!="" || !is_null($id)) {	
	$HD_Form -> FG_EDITION_CLAUSE = str_replace("%id", "$id", $HD_Form -> FG_EDITION_CLAUSE);	
}


if (!isset($form_action))  $form_action="list"; //ask-add
if (!isset($action)) $action = $form_action;


$list = $HD_Form -> perform_action($form_action);


// #### HEADER SECTION
$smarty->display('main.tpl');

?>
<script type="text/javascript">
function autoCreateSipConfig(cardId, event) {
	var popupX = event.pageX - 15;
	var popupY = event.pageY + 15;
	var data = new FormData();
	data.append('form_action', 'auto-create-sip');
	data.append('card_id', cardId);
	var caption = <?php echo json_encode(gettext('Auto Create SIP Config')); ?>;
	var closeLabel = <?php echo json_encode(gettext('Close')); ?>;
	var errorText = <?php echo json_encode(htmlspecialchars(gettext('Could not confirm SIP extension creation. Check VoIP Settings before trying again.'), ENT_QUOTES, 'UTF-8')); ?>;
	fetch(<?php echo json_encode($_SERVER['PHP_SELF']); ?>, { method: 'POST', body: data, credentials: 'same-origin' })
		.then(function (response) {
			if (!response.ok || response.redirected) throw new Error(errorText);
			return response.json();
		})
		.then(function (result) {
			if (!result || typeof result.success !== 'boolean' || typeof result.message !== 'string') throw new Error(errorText);
			alertBase(result.message, caption, true, true, result.success ? 'success' : 'danger', popupX, popupY, 'UR', null, closeLabel);
		})
		.catch(function () {
			alertBase(errorText, caption, true, true, 'danger', popupX, popupY, 'UR', null, closeLabel);
		});
}
</script>
<?php

if ($form_action=='list' && !($popup_select>=1)) {
// #### HELP SECTION
	echo $CC_help_list_customer;
?>
<script language="JavaScript" src="javascript/card.js"></script>
<div class="toggle_hide2show">
<center><a href="#" target="_self" class="toggle_menu"><img class="toggle_hide2show" src="<?php echo KICON_PATH; ?>/toggle_hide2show.png" onmouseover="this.style.cursor='hand';" HEIGHT="16"> <font class="fontstyle_002"><?php echo gettext("SEARCH CUSTOMERS");?> </font></a><?php if(!empty($_SESSION['entity_card_selection'])){ ?>&nbsp;(<font style="color:#EE6564;" > <?php echo gettext("search activated"); ?> </font> ) <?php } ?> </center>
	<div class="tohide" style="display:none;">
<?php
// #### CREATE SEARCH FORM
if ($form_action == "list") {
	$HD_Form -> create_search_form();
}
?>

	</div>
</div>

<?php

/********************************* BATCH UPDATE ***********************************/
if ( $form_action == "list" && !($popup_select >= 1) ) {
		
	$instance_table_tariff = new Table("cc_tariffgroup", "id, tariffgroupname");
	$FG_TABLE_CLAUSE = "";
	$list_tariff = $instance_table_tariff -> Get_list ($HD_Form -> DBHandle, $FG_TABLE_CLAUSE, "tariffgroupname", "ASC", null, null, null, null);
	$nb_tariff = is_array($list_tariff) ? count($list_tariff) : 0;

	$instance_table_group=  new Table("cc_card_group"," id, name ");
	$list_group = $instance_table_group  -> Get_list ($HD_Form ->DBHandle, $FG_TABLE_CLAUSE, "name", "ASC", null, null, null, null);
	
	$instance_table_seria=  new Table("cc_card_seria"," id, name");
	$list_seria  = $instance_table_seria -> Get_list ($HD_Form ->DBHandle, $FG_TABLE_CLAUSE, "name", "ASC", null, null, null, null);

	$list_refill_type=Constants::getRefillType_List();
	$list_refill_type["-1"]=array("NO REFILL","-1");

    $instance_table_country = new Table("cc_country", " countrycode, countryname ");
    $list_country = $instance_table_country->Get_list($HD_Form->DBHandle, $FG_TABLE_CLAUSE, "countryname", "ASC", null, null, null, null);	
	
?>
<!-- ** ** ** ** ** Part for the Update ** ** ** ** ** -->
<div class="toggle_hide2show">
<center><a href="#" target="_self" class="toggle_menu"><img class="toggle_hide2show" src="<?php echo KICON_PATH; ?>/toggle_hide2show.png" onmouseover="this.style.cursor='hand';" HEIGHT="16"> <font class="fontstyle_002"><?php echo gettext("BATCH UPDATE");?> </font></a></center>
	<div class="tohide" style="display:none;">

<center>
<b>&nbsp;<?php echo $HD_Form -> FG_NB_RECORD ?> <?php echo gettext("cards selected!"); ?>&nbsp;<?php echo gettext("Use the options below to batch update the selected cards.");?></b>
	   <table align="center" border="0" width="65%"  cellspacing="1" cellpadding="2">
        <tbody>
		<form name="updateForm" action="<?php echo $_SERVER['PHP_SELF']?>" method="post">
		<INPUT type="hidden" name="batchupdate" value="1">
		<tr>
          <td align="left" class="bgcolor_001" >
		  		<input name="check[upd_inuse]" type="checkbox" <?php if ($check["upd_inuse"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				1)&nbsp;<?php echo gettext("In use"); ?>&nbsp;: 
				<input class="form_input_text"  name="upd_inuse" size="10" maxlength="6" value="<?php if (isset($upd_inuse)) echo $upd_inuse; else echo '0';?>">
				<br/>
		  </td>
		</tr>
		<tr>		
          <td align="left"  class="bgcolor_001">
		  	<input name="check[upd_status]" type="checkbox" <?php if ($check["upd_status"]=="on") echo "checked"?> >
		  </td>
		  <td align="left" class="bgcolor_001">
			  	2)&nbsp;<?php echo gettext("Status");?>&nbsp;:
				<select NAME="upd_status" size="1" class="form_input_select">
				<?php foreach ($cardstatus_list as $key => $cur_value) { ?>
					<option value='<?php echo $cur_value[1] ?>' <?php if ($upd_status==$cur_value[1]) echo 'selected="selected"'?>><?php echo $cur_value[0] ?></option>                        
				<?php } ?>
				</select><br/>
		  </td>
		</tr>

		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_language]" type="checkbox" <?php if ($check["upd_language"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				3)&nbsp;<?php echo gettext("Language");?>&nbsp;: 
				<select NAME="upd_language" size="1" class="form_input_select">
				<?php foreach($language_list as $key => $cur_value) { ?>
					<option value='<?php echo $cur_value[1] ?>' <?php if ($upd_language==$cur_value[1]) echo 'selected="selected"'?>><?php echo $cur_value[0] ?></option>
				<?php } ?>
		    </select>
		  </td>
		</tr>
		<tr>		
          <td align="left"  class="bgcolor_001">
		  	<input name="check[upd_tariff]" type="checkbox" <?php if ($check["upd_tariff"]=="on") echo "checked"?> >
		  </td>
		  <td align="left" class="bgcolor_001">
			  	4)&nbsp;<?php echo gettext("Tariff");?>&nbsp;:
				<select NAME="upd_tariff" size="1" class="form_input_select">
					<?php foreach ((is_array($list_tariff) ? $list_tariff : array()) as $recordset) { ?>
						<option class=input value='<?php echo $recordset[0]?>'  <?php if ($upd_tariff==$recordset[0]) echo 'selected="selected"'?>><?php echo $recordset[1]?></option>                        
					<?php } ?>
				</select><br/>
		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_credit]" type="checkbox" <?php if ($check["upd_credit"]=="on") echo "checked"?>>
				<input name="mode[upd_credit]" type="hidden" value="2">
		  </td>
		  <td align="left"  class="bgcolor_001">	
			  	5)&nbsp;<?php echo gettext("Credit");?>&nbsp;:
					<input class="form_input_text" name="upd_credit" size="10" maxlength="10"  value="<?php if (isset($upd_credit)) echo $upd_credit; else echo '0';?>">
				<font class="version">
				<input type="radio" NAME="type[upd_credit]" value="1" <?php if((!isset($type["upd_credit"]))|| ($type["upd_credit"]==1) ){?>checked<?php }?>><?php echo gettext("Equals");?>
				<input type="radio" NAME="type[upd_credit]" value="2" <?php if($type["upd_credit"]==2){?>checked<?php }?>> <?php echo gettext("Add");?>
				<input type="radio" NAME="type[upd_credit]" value="3" <?php if($type["upd_credit"]==3){?>checked<?php }?>> <?php echo gettext("Subtract");?>
				</font><br>&nbsp;&nbsp;&nbsp;Refill:
					<select NAME="upd_refill_type" size="1" class="form_input_select">
                    <?php foreach ($list_refill_type as $recordset){ ?>
                        <option class=input value='<?php echo $recordset[1]?>'  <?php if ($upd_refill_type==$recordset[1]) echo 'selected="selected"'?>><?php echo $recordset[0]?></option>
                    <?php } ?>
                </select> Description <input class="form_input_text" name="upd_description"  size="20" maxlength="20"  value="<?php if (isset($upd_description)) echo $upd_description;?>"><br/>

		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_simultaccess]" type="checkbox" <?php if ($check["upd_simultaccess"]=="on") echo "checked"?>>
		  </td>
		  <td align="left" class="bgcolor_001">	
				6)&nbsp;<?php echo gettext("Access");?>&nbsp;: 
				<select NAME="upd_simultaccess" size="1" class="form_input_select">
					<option value='0'  <?php if ($upd_simultaccess==0) echo 'selected="selected"'?>><?php echo gettext("INDIVIDUAL ACCESS");?></option>
					<option value='1'  <?php if ($upd_simultaccess==1) echo 'selected="selected"'?>><?php echo gettext("SIMULTANEOUS ACCESS");?></option>
		    </select>
		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_currency]" type="checkbox" <?php if ($check["upd_currency"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				7)&nbsp;<?php echo gettext("Currency");?>&nbsp;:
				<select NAME="upd_currency" size="1" class="form_input_select">
				<?php 
					foreach($currencies_list as $key => $cur_value) {											
				?>
					<option value='<?php echo $key ?>'  <?php if ($upd_currency==$key) echo 'selected="selected"'?>><?php echo $cur_value[1].' ('.$cur_value[2].')' ?></option>
				<?php } ?>			
		    </select>
		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_creditlimit]" type="checkbox" <?php if ($check["upd_creditlimit"]=="on") echo "checked"?>>
				<input name="mode[upd_creditlimit]" type="hidden" value="2">
		  </td>
		  <td align="left"  class="bgcolor_001">
				8)&nbsp;<?php echo gettext("Credit limit");?>&nbsp;:
				 	<input class="form_input_text" name="upd_creditlimit" size="10" maxlength="10"  value="<?php if (isset($upd_creditlimit)) echo $upd_creditlimit; else echo '0';?>" >
				<font class="version">
				<input type="radio" NAME="type[upd_creditlimit]" value="1" <?php if((!isset($type['upd_creditlimit']))|| ($type['upd_creditlimit']==1) ){?>checked<?php }?>> <?php echo gettext("Equals");?>
				<input type="radio" NAME="type[upd_creditlimit]" value="2" <?php if($type['upd_creditlimit']==2){?>checked<?php }?>><?php echo gettext("Add");?>
				<input type="radio" NAME="type[upd_creditlimit]" value="3" <?php if($type['upd_creditlimit']==3){?>checked<?php }?>> <?php echo gettext("Subtract");?>
				</font>
		  </td>
		</tr>
		<tr>
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_enableexpire]" type="checkbox" <?php if ($check["upd_enableexpire"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				9)&nbsp;<?php echo gettext("Enable expire");?>&nbsp;: 
				<select name="upd_enableexpire" class="form_input_select" >
					<option value="0"  <?php if ($upd_enableexpire==0) echo 'selected="selected"'?>> <?php echo gettext("NO EXPIRY");?></option>
					<option value="1"  <?php if ($upd_enableexpire==1) echo 'selected="selected"'?>> <?php echo gettext("EXPIRE DATE");?></option>
					<option value="2"  <?php if ($upd_enableexpire==2) echo 'selected="selected"'?>> <?php echo gettext("EXPIRE DAYS SINCE FIRST USE");?></option>
					<option value="3"  <?php if ($upd_enableexpire==3) echo 'selected="selected"'?>> <?php echo gettext("EXPIRE DAYS SINCE CREATION");?></option>
				</select>
		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_expirationdate]" type="checkbox" <?php if ($check["upd_expirationdate"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				<?php 
					$begin_date = date("Y");
					$begin_date_plus = date("Y")+10;	
					$end_date = date("-m-d H:i:s");
					$comp_date = "value='".$begin_date.$end_date."'";
					$comp_date_plus = "value='".$begin_date_plus.$end_date."'";
				?>
				10)&nbsp;<?php echo gettext("Expiry date");?>&nbsp;:
				 <input class="form_input_text"  name="upd_expirationdate" size="20" maxlength="30" <?php echo $comp_date_plus; ?>> <font class="version"><?php echo gettext("(Format YYYY-MM-DD HH:MM:SS)");?></font>
		  </td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  		<input name="check[upd_expiredays]" type="checkbox" <?php if ($check["upd_expiredays"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				11)&nbsp;<?php echo gettext("Expiration days");?>&nbsp;: 
				<input class="form_input_text"  name="upd_expiredays" size="10" maxlength="6" value="<?php if (isset($upd_expiredays)) echo $upd_expiredays; else echo '0';?>">
				<br/>
		</td>
		</tr>
		<tr>		
          <td align="left" class="bgcolor_001">
		  	<input name="check[upd_runservice]" type="checkbox" <?php if ($check["upd_runservice"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				 12)&nbsp;<?php echo gettext("Run service");?>&nbsp;: 	
				<font class="version">
				<input type="radio" NAME="type[upd_runservice]" value="1" <?php if((!isset($type['upd_runservice']))|| ($type['upd_runservice']=='1') ){?>checked<?php }?>>
				<?php echo gettext("Yes");?> <input type="radio" NAME="type[upd_runservice]" value="0" <?php if($type['upd_runservice']=='0'){?>checked<?php }?>><?php echo gettext("No");?>
				</font>
		  </td>
		</tr>

		<tr>
		 <td align="left"  class="bgcolor_001">
                <input name="check[upd_id_group]" type="checkbox" <?php if ($check["upd_id_group"]=="on") echo "checked"?> >
          </td>
          <td align="left" class="bgcolor_001">
                13)&nbsp;<?php echo gettext("Group this batch belongs to");?>&nbsp;:
                <select NAME="upd_id_group" size="1" class="form_input_select">
                        <?php
                         foreach ($list_group as $recordset){
                        ?>
                                <option class=input value='<?php echo $recordset[0]?>'  <?php if ($upd_id_group==$recordset[0]) echo 'selected="selected"'?>><?php echo $recordset[1]?></option>
                        <?php } ?>
                </select><br/>
          </td>
        </tr>
		
		<tr>
         <td align="left"  class="bgcolor_001">
                <input name="check[upd_discount]" type="checkbox" <?php if ($check["upd_discount"]=="on") echo "checked"?> >
          </td>
          <td align="left" class="bgcolor_001">
                14)&nbsp;<?php echo gettext("Set discount to");?>&nbsp;:
                <select NAME="upd_discount" size="1" class="form_input_select">
					<option class=input value="0" ><?php echo gettext("NO DISCOUNT");?></option> 
                    <?php for($i=1;$i<99;$i++){ ?>
              			<option class=input value='<?php echo $i;?>'  <?php if ($upd_discount==$i) echo 'selected="selected"';echo '>'. $i; ?>%</option>
                    <?php } ?>
                </select><br/>
          </td>
        </tr>
		<tr>
	         <td align="left"  class="bgcolor_001">
	                <input name="check[upd_id_seria]" type="checkbox" <?php if ($check["upd_id_seria"]=="on") echo "checked"?> >
	          </td>
	          <td align="left" class="bgcolor_001">
                    15)&nbsp;<?php echo gettext("Move to Seria");?>&nbsp;:
                    <select NAME="upd_id_seria" size="1" class="form_input_select">
                            <?php
                             foreach ((is_array($list_seria) ? $list_seria : array()) as $recordset){
                            ?>
                                    <option class=input value='<?php echo $recordset[0]?>'  <?php if ($upd_id_seria==$recordset[0]) echo 'selected="selected"'?>><?php echo $recordset[1]?></option>
                            <?php } ?>
                    </select><br/>
	          </td>
        </tr>
		<tr>
          <td align="left" class="bgcolor_001" >
		  		<input name="check[upd_vat]" type="checkbox" <?php if ($check["upd_vat"]=="on") echo "checked"?>>
		  </td>
		  <td align="left"  class="bgcolor_001">
				16)&nbsp;<?php echo gettext("VAT"); ?>&nbsp;: 
				<input class="form_input_text"  name="upd_vat" size="10" maxlength="6" value="<?php if (isset($upd_vat)) echo $upd_vat;?>">
				<br/>
		  </td>
		</tr>

		<tr>
		 <td align="left"  class="bgcolor_001">
                <input name="check[upd_country]" type="checkbox" <?php if ($check["upd_country"]=="on") echo "checked"?> >
          </td>
          <td align="left" class="bgcolor_001">
                17)&nbsp;<?php echo gettext("Country");?>&nbsp;:
                <select NAME="upd_country" size="1" class="form_input_select">
                        <?php
                         foreach ($list_country as $recordset){
                        ?>
                                <option class=input value='<?php echo $recordset[0]?>'  <?php if ($upd_country==$recordset[0]) echo 'selected="selected"'?>><?php echo $recordset[1]?></option>
                        <?php } ?>
                </select><br/>
          </td>
        </tr>
        
		<tr>		
			<td align="right" class="bgcolor_001"></td>
		 	<td align="right"  class="bgcolor_001">
				<input class="form_input_button"  value=" <?php echo gettext("BATCH UPDATE CARD");?>  " type="submit">
        	</td>
		</tr>
		</form>
		</table>
</center>
	</div>
</div>
<!-- ** ** ** ** ** Part for the Update ** ** ** ** ** -->
<?php
} // END if ($form_action == "list")
?>


<?php  if ( !USE_REALTIME && isset($_SESSION["is_sip_iax_change"]) && $_SESSION["is_sip_iax_change"]){ ?>
	  <table width="<?php echo $HD_Form -> FG_HTML_TABLE_WIDTH?>" border="0" align="center" cellpadding="0" cellspacing="0" >	  
		<TR><TD style="border-bottom: medium dotted #ED2525" align="center"> <?php echo gettext("Changes detected on SIP/IAX Friends");?></TD></TR>
		<TR><FORM NAME="sipfriend">
            <td height="31" class="bgcolor_013" style="padding-left: 5px; padding-right: 3px;" align="center">			
			<font color=white><b>
			<?php  if ( isset($_SESSION["is_sip_changed"]) && $_SESSION["is_sip_changed"] ){ ?>
			SIP : <input class="form_input_button"  TYPE="button" VALUE="<?php echo gettext("GENERATE ADDITIONAL_A2BILLING_SIP.CONF");?>"
			onClick="self.location.href='./CC_generate_friend_file.php?atmenu=sipfriend';">
			<?php }
			if ( isset($_SESSION["is_iax_changed"]) && $_SESSION["is_iax_changed"] ){ ?>
			IAX : <input class="form_input_button"  TYPE="button" VALUE="<?php echo gettext("GENERATE ADDITIONAL_A2BILLING_IAX.CONF");?>"
			onClick="self.location.href='./CC_generate_friend_file.php?atmenu=iaxfriend';">
			<?php } ?>	
			</b></font></td></FORM>
        </TR>
</table>
<?php  } // endif is_sip_iax_change

}elseif (!($popup_select>=1)) echo $CC_help_create_customer;


if (isset($update_msg) && strlen($update_msg)>0) echo $update_msg; 



// #### TOP SECTION PAGE
$HD_Form -> create_toppage ($form_action);
if (!$popup_select && $form_action == "ask-add"){
?>
<center>
<table width="70%" align="center" cellpadding="2" cellspacing="0">
	<script language="javascript">
	function submitform()
	{
		document.cardform.submit();
	}
	</script>
	<form action="A2B_entity_card.php?form_action=ask-add&section=1" method="post" name="cardform">
	<tr>
		<td class="viewhandler_filter_td1">
		<span>		
			
			<font class="viewhandler_filter_on"><?php echo gettext("Change the Account Number Length")?> :</font>
			<select name="cardnumberlenght_list" size="1" class="form_input_select" onChange="submitform()">
			<?php foreach ($A2B -> cardnumber_range as $value){ ?>
				<option value='<?php echo $value ?>' 
				<?php if ($value == $cardnumberlenght_list) echo "selected";
				?>> <?php echo $value." ".gettext("Digits");?> </option>
			<?php } ?>						
			</select>
		</span>
		</td>	
	</tr>
	</form>
</table>
</center>
<?php
}

if ($form_action=='ask-edit') {
	echo Display_Login_Button($HD_Form->DBHandle, $id);
}

$HD_Form -> create_form ($form_action, $list, $id=null) ;

if (in_array($form_action, array('ask-edit', 'add-content', 'del-content'), true)
    && $list && $list[0]['status'] != 3 && $list[0]['credit'] != 0) {
?>
<script type="text/javascript">
document.forms.myForm.addEventListener('submit', function (event) {
    if (this.elements.status.value === '3' && !window.confirm(<?php echo json_encode(sprintf(
        gettext('This card has a nonzero balance (%s). If an email correction replaces this card, you will need to transfer the balance manually. Continue?'),
        $list[0]['credit'] . ' ' . strtoupper(BASE_CURRENCY))); ?>)) {
        event.preventDefault();
        loading.detach();
        background.detach();
    }
});
</script>
<?php
}

// Code for the Export Functionality
$_SESSION[$HD_Form->FG_EXPORT_SESSION_VAR]= "SELECT ".$HD_Form -> FG_EXPORT_FIELD_LIST." FROM $HD_Form->FG_TABLE_NAME";

if (strlen($HD_Form->FG_TABLE_CLAUSE)>1) 
	$_SESSION[$HD_Form->FG_EXPORT_SESSION_VAR] .= " WHERE $HD_Form->FG_TABLE_CLAUSE ";

if (!is_null ($HD_Form->FG_ORDER) && ($HD_Form->FG_ORDER!='') && !is_null ($HD_Form->FG_SENS) && ($HD_Form->FG_SENS!='')) 
	$_SESSION[$HD_Form->FG_EXPORT_SESSION_VAR].= " ORDER BY $HD_Form->FG_ORDER $HD_Form->FG_SENS";



if (!($popup_select>=1))
	$smarty->display('footer.tpl');

