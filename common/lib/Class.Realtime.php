<?php

/* vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4: */

/**
 * This file is part of A2Billing (http://www.a2billing.net/)
 *
 * A2Billing, Commercial Open Source Telecom Billing platform,   
 * powered by Star2billing S.L. <http://www.star2billing.com/>
 * 
 * @copyright   Copyright (C) 2004-2009 - Star2billing S.L. 
 * @author      Belaid Rachid <rachid.belaid@gmail.com>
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

class Realtime {

	private $DBHandler;
	
	private $instance_table;
	
	private $FG_TABLE_SIP_NAME = "cc_sip_buddies";
	private $FG_TABLE_IAX_NAME = "cc_iax_buddies";
	
	private $FG_QUERY_ADITION_SIP;
	
	private $FG_QUERY_ADITION_IAX;
	
    
    // Construct
	public function __construct() {
        
		$this -> DBHandler = DBConnect();
		$this -> instance_table = new Table();
		
		$this -> FG_QUERY_ADITION_SIP = 'name, accountcode, regexten, amaflags, callgroup, callerid, canreinvite, context, defaultip, dtmfmode, fromuser, fromdomain, host, insecure, language, ' .
				'mailbox, md5secret, encryption, ignorecryptolifetime, transport, directmedia, nat, deny, permit, mask, pickupgroup, port, qualify, restrictcid, rtptimeout, rtpholdtimeout, ' .
				'secret, type, username, disallow, allow, videosupport, t38pt_udptl, musiconhold, regseconds, ipaddr, cancallforward, ' .
				'fullcontact, setvar, lastms, regserver, defaultuser, auth, subscribemwi, vmexten, cid_number, callingpres, usereqphone, callcounter, `call-limit`, incominglimit, subscribecontext, ' .
				'musicclass, mohsuggest, allowtransfer, autoframing, maxcallbitrate, outboundproxy, rtpkeepalive, callbackextension';

		$this -> FG_QUERY_ADITION_IAX = 'name, accountcode, regexten, amaflags, callerid, context, defaultip, host, language, mask, port, qualify, secret, username, disallow, allow, regseconds, ' .
				'ipaddr, trunk, dbsecret, regcontext, sourceaddress, mohinterpret, mohsuggest, inkeys, outkey, cid_number, sendani, fullname, auth, maxauthreq, encryption, forceencryption, transfer, jitterbuffer, ' .
				'forcejitterbuffer, codecpriority, qualifysmoothing, qualifyfreqok, qualifyfreqnotok, timezone, adsi, setvar, type, deny, permit, requirecalltoken, maxcallnumbers, ' .
				'maxcallnumbers_nonvalidated';
		
	}
	
	// create_iax_config
	// $type - Value : sip, iax
	public function create_trunk_config_file ($type = 'sip') {
	    
	    if (USE_REALTIME) {
	        return false;
	    }
	    
	    if ($type == 'iax') {
	        $buddyfile = BUDDY_IAX_FILE;
	        $table_name = $this -> FG_TABLE_IAX_NAME;
	        
	        $this -> instance_table = new Table($table_name, 'id, ' . $this -> FG_QUERY_ADITION_IAX);
			$list_friend = $this -> instance_table -> Get_list($this->DBHandler, '', null, null, null, null);
			$list_names = explode(",",$this -> FG_QUERY_ADITION_IAX);
			
        } else {
            $buddyfile = BUDDY_SIP_FILE;
            $table_name = $this -> FG_TABLE_SIP_NAME;

            $this -> instance_table = new Table($table_name, 'id, ' . $this -> FG_QUERY_ADITION_SIP);
			$list_friend = $this -> instance_table -> Get_list($this->DBHandler, '', null, null, null, null);
			$list_names = explode(",",str_replace("`","",$this -> FG_QUERY_ADITION_SIP));
        }
		
		
		if (is_array($list_friend)) {
		    // The shared-file overwrite race is accepted until SIP and IAX use database-backed Realtime only.
		    $fd =@ fopen($buddyfile, "w");
			if (!$fd) {
				$error_msg = "</br><center><b><font color=red>" . gettext("Could not open buddy file") . $buddyfile . "</font></b></center>";
			} else {
			    foreach ($list_friend as $data) {
				    $line = "\n\n[" . $data[1] . "]\n";
					if (fwrite($fd, $line) === FALSE) {
						echo "Impossible to write to the file ($buddyfile)";
						break;
					} else {
						for ($i = 1; $i < count($data) - 1; $i++) {
							if (isset($data[$i +1]) && strlen($data[$i +1]) > 0) {
								if (trim($list_names[$i]) == 'allow') {
									$codecs = explode(",", $data[$i +1]);
									$line = "";
									foreach ($codecs as $value)
										$line .= trim($list_names[$i]) . '=' . $value . "\n";
								} else {
									$line = (trim($list_names[$i]) . '=' . $data[$i +1] . "\n");
								}
								if (fwrite($fd, $line) === FALSE) {
									echo gettext("Impossible to write to the file") . " ($buddyfile)";
									break;
								}
							}
						}
					}
				}
				fclose($fd);
			}
		} // end if is_array
	}
	
	public static function create_signup_accounts($db, $id)
	{
		try {
			$card = $db->GetRow('SELECT username, useralias, uipass, language,
				sip_buddy=1 AND NOT EXISTS (SELECT 1 FROM cc_sip_buddies WHERE name=cc_card.useralias AND id_cc_card=cc_card.id) AS create_sip,
				iax_buddy=1 AND NOT EXISTS (SELECT 1 FROM cc_iax_buddies WHERE name=cc_card.username AND id_cc_card=cc_card.id) AS create_iax
				FROM cc_card WHERE id=? AND id_diller=0', array($id));
			if ($card === false) throw new RuntimeException('Cannot read confirmed signup');
			if (!$card || (!$card['create_sip'] && !$card['create_iax'])) return;

			$realtime = new self();
			$sip = (int)$card['create_sip'];
			$iax = (int)$card['create_iax'];
			$saved = $realtime->insert_voip_config($sip, $iax, $id, $db->addQ($card['username']),
				$db->addQ($card['uipass']), $db->addQ($card['useralias']), $db->addQ($card['language']));
			if ($sip) $realtime->create_trunk_config_file('sip');
			if ($iax) $realtime->create_trunk_config_file('iax');
			if (RELOAD_ASTERISK_IF_SIPIAX_CREATED && !self::reload_asterisk()) {
				error_log('Cannot connect to Asterisk after signup confirmation');
			}
			if (!$saved) throw new RuntimeException('Cannot save signup VoIP accounts');
		} catch (Exception $error) {
			// Administrators recover partial signup VoIP provisioning after temporary database failures.
			error_log('Cannot create VoIP accounts for confirmed signup ' . (int)$id . ' (' . get_class($error) . ')');
		}
	}

	public static function reload_asterisk()
	{
		require_once __DIR__ . '/phpagi/phpagi-asmanager.php';
		$manager = new AGI_AsteriskManager();
		if (!@$manager->connect(MANAGER_HOST, MANAGER_USERNAME, MANAGER_SECRET)) return false;
		$manager->Command('sip reload');
		$manager->Command('iax2 reload');
		$manager->disconnect();
		return true;
	}

	// insert_voip_config
	// sip : 1 / 0
	// iax : 1 / 0
	function insert_voip_config ($sip, $iax, $id_card, $accountnumber, $passui_secret, $useralias, $language='en', $warning_threshold=-2, $say_dialednumber=0, $say_rateinitial=0, $say_timetotalk=0, $say_balance_after_call=0)
	{
	    $who_id = '';
	    if (!isset ($sip))
	        $sip = 0;
	    
	    if (!isset ($iax))
	        $iax = 0;
        
	    // SIP / IAX FRIENDS TABLE
	    $FG_TABLE_SIP_NAME = "cc_sip_buddies";
	    $FG_TABLE_IAX_NAME = "cc_iax_buddies";
	
	    if ((isset ($sip)) || (isset ($iax))) {
	    	
	    	$type = FRIEND_TYPE;
		    $allow = str_replace(' ', '', FRIEND_ALLOW);
		    $context = FRIEND_CONTEXT;
		    $nat = FRIEND_NAT === 'yes' ? 'force_rport,comedia' : FRIEND_NAT;
		    $amaflags = FRIEND_AMAFLAGS;
		    $qualify = FRIEND_QUALIFY;
		    $host = FRIEND_HOST;
		    $dtmfmode = strtolower(FRIEND_DTMFMODE);
		    
		    if (!USE_REALTIME) {
				if(($sip == 1) && ($iax == 1))
					$key = "sip_iax_changed";
				elseif ($sip == 1)
					$key = "sip_changed";
				elseif ($iax == 1)
					$key = "iax_changed";
				
				//check who
				if (isset($_SESSION["user_type"]) && $_SESSION["user_type"]=="ADMIN") {
				    $who = Notification::$ADMIN;
				    $who_id = $_SESSION['admin_id'];
				} else {
				    $who=Notification::$UNKNOWN;
				    $id=-1;
				}
				NotificationsDAO::AddNotification($key, Notification::$HIGH, $who, $who_id);
			}
	    }
	    
	    // Insert data for sip_buddy
		if ($sip) {
			
			$FG_QUERY_ADITION_SIP_FIELDS = "name, accountcode, regexten, amaflags, callerid, context, dtmfmode, host, type, defaultuser, allow, secret, id_cc_card, nat, qualify, language, mailbox, rtptimeout, rtpholdtimeout, rtpkeepalive, allowtransfer, warning_threshold, say_dialednumber, say_rateinitial, say_timetotalk, say_balance_after_call, " .
				"fromuser, fromdomain, insecure, mask, username, musiconhold, setvar";
		    $instance_sip_table = new Table($FG_TABLE_SIP_NAME, $FG_QUERY_ADITION_SIP_FIELDS);

			$FG_QUERY_ADITION_SIP_IAX_VALUE = "'$useralias', '$accountnumber', '701', '$amaflags', 'Internal-701', '$context', '$dtmfmode','$host', '$type', ".
			                                    "'$useralias', '$allow', '$passui_secret', '$id_card', '$nat', '$qualify', '$language', '701@$accountnumber', '60', '300', '30', 'yes', '$warning_threshold', '$say_dialednumber', '$say_rateinitial', '$say_timetotalk', '$say_balance_after_call', " .
			                                    "'', '', '', '', '', '', ''";
			$result_query1 = $instance_sip_table->Add_table($this->DBHandler, $FG_QUERY_ADITION_SIP_IAX_VALUE, null, null, null);

			$QUERY = "INSERT INTO cc_voicemail_users (customer_id, sip_buddy_id, context, mailbox, password, fullname, email, language)
					SELECT cc_card.id, cc_sip_buddies.id, cc_card.username, '701', '0000', concat(lastname,' ',firstname) fullname, email, cc_card.language FROM cc_card, cc_sip_buddies WHERE cc_card.id='$id_card' AND cc_sip_buddies.name='{$useralias}'";
			$result = $result_query1 && $instance_sip_table->SQLExec($this->DBHandler, $QUERY, 0);
			if (USE_REALTIME) {
				$_SESSION["is_sip_iax_change"] = 1;
				$_SESSION["is_sip_changed"] = 1;
			}
		}
		
		// Insert data for iax_buddy
		if ($iax) {
			
			$FG_QUERY_ADITION_IAX_FIELDS = "name, accountcode, regexten, amaflags, callerid, context, host, type, username, allow, secret, id_cc_card, qualify, deny, mask, disallow, forceencryption";
		    $instance_iax_table = new Table($FG_TABLE_IAX_NAME, $FG_QUERY_ADITION_IAX_FIELDS);
		    
			$FG_QUERY_ADITION_SIP_IAX_VALUE = "'$accountnumber', '$accountnumber', '$accountnumber', '$amaflags', '', '$context', '$host', '$type', ".
			                                   "'$accountnumber', '$allow', '$passui_secret', '$id_card', '$qualify', '', '', '', ''";
			$result_query2 = $instance_iax_table->Add_table($this->DBHandler, $FG_QUERY_ADITION_SIP_IAX_VALUE, null, null, null);
			if (USE_REALTIME) {
				$_SESSION["is_sip_iax_change"] = 1;
				$_SESSION["is_iax_changed"] = 1;
			}
		}
		return (!$sip || $result) && (!$iax || $result_query2);
	
	}

}

