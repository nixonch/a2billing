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
include ("lib/customer.smarty.php");


if (!has_rights (ACX_PASSWORD)) {
	Header ("HTTP/1.0 401 Unauthorized");
	Header ("Location: PP_error.php?c=accessdenied");
	die();
}

/***********************************************************************************/


$password_message = '';
$password_updated = false;
$db = DbConnect();
if ($form_action === 'ask-update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password_message = gettext('Your password could not be saved. Please try again.');
    if (isset($_POST['OldPassword'], $_POST['NewPassword'], $_POST['CNewPassword'])) {
        $old = a2b_getpost_scalar('OldPassword', $present, null, false);
        $new = a2b_getpost_scalar('NewPassword', $present, null, false);
        if ($new !== $_POST['CNewPassword']) {
            $password_message = gettext('Value mismatch, New Password should be equal to Confirm New Password');
        } elseif (is_string($old) && $old !== '' && is_string($new) && strlen($new) >= 5 && strlen($new) < 50) {
            if ($old === $new) {
                $result = $db->Execute('SELECT id FROM cc_card WHERE id=? AND BINARY uipass=?', array($_SESSION['card_id'], $old));
                $password_updated = $result && $result->fetchRow();
            } else {
                $result = $db->Execute('UPDATE cc_card SET uipass=?, fastsignin_token=NULL, fastsignin_expires=NULL,'
                    . ' password_reset_token=NULL, password_reset_expires=NULL WHERE id=? AND BINARY uipass=?',
                    array($new, $_SESSION['card_id'], $old));
                $password_updated = $result && (int)$db->Affected_Rows() === 1;
            }
            if ($password_updated) {
                $_SESSION['pr_password'] = $db->addQ($new);
                $password_message = gettext('Your password is updated successfully.');
            } elseif ($result) {
                $password_message = gettext('Your old password is wrong.');
            }
        }
    }
}
$password_username = $db->GetOne("SELECT COALESCE(NULLIF(email, ''), useralias) FROM cc_card WHERE id=?", array($_SESSION['card_id']));
// #### HEADER SECTION
$smarty->display( 'main.tpl');

// #### HELP SECTION
echo $CC_help_password_change."<br>";

?>
<script language="JavaScript">
function CheckPassword()
{
    if(document.frmPass.NewPassword.value =='')
    {
        alert('<?php echo gettext("No value in New Password entered")?>');
        document.frmPass.NewPassword.focus();
        return false;
    }
    if(document.frmPass.CNewPassword.value =='')
    {
        alert('<?php echo gettext("No Value in Confirm New Password entered")?>');
        document.frmPass.CNewPassword.focus();
        return false;
    }
    if(document.frmPass.NewPassword.value.length < 5)
    {
        alert('<?php echo gettext("Password length should be greater than or equal to 5")?>');
        document.frmPass.NewPassword.focus();
        return false;
    }
    if(document.frmPass.CNewPassword.value != document.frmPass.NewPassword.value)
    {
        alert('<?php echo gettext("Value mismatch, New Password should be equal to Confirm New Password")?>');
        document.frmPass.NewPassword.focus();
        return false;
    }

    return true;
}
</script>

<br>
<center>
<?php
if ($password_message !== '') {
	echo '<font color="'.($password_updated ? 'green' : 'red').'">'.$password_message.'</font><br>';
}
?>

<form method="post" action="<?php  echo $_SERVER["PHP_SELF"]."?form_action=ask-update"?>" name="frmPass">
<input type="text" name="password_username" value="<?php echo CustomerInput::html($password_username); ?>" autocomplete="username" hidden>
<table class="changepassword_maintable" align=center>
<tr class="bgcolor_009">
    <td align="center" colspan=2><b><font color="#ffffff">- <?php echo gettext("Change Password")?>&nbsp; -</b></td>
</tr>
<tr>
    <td align="center" colspan=2>&nbsp;<p class="liens"><?php echo gettext("Password length should be greater than or equal to 5");?></p></td>
</tr>
<tr>
    <td align=right><font class="fontstyle_002"><?php echo gettext("Old Password")?>&nbsp; :</font></td>
    <td align=left><input name="OldPassword" type="password" class="form_input_text" autocomplete="current-password" ></td>
</tr>
<tr>
    <td align=right><font class="fontstyle_002"><?php echo gettext("New Password")?>&nbsp; :</font></td>
    <td align=left><input name="NewPassword" type="password" maxlength="49" class="form_input_text" autocomplete="new-password" ></td>
</tr>
<tr>
    <td align=right><font class="fontstyle_002"><?php echo gettext("Confirm Password")?>&nbsp; :</font></td>
    <td align=left><input name="CNewPassword" type="password" maxlength="49" class="form_input_text" autocomplete="new-password" ></td>
</tr>
<tr>
    <td align=left colspan=2>&nbsp;</td>
</tr>
<tr>
    <td align=center colspan=2 ><input type="submit" name="submitPassword" value="&nbsp;<?php echo gettext("Save")?>&nbsp;" class="form_input_button" onclick="return CheckPassword();" >&nbsp;&nbsp;<input type="reset" name="resetPassword" value="&nbsp;<?php echo gettext("Reset")?>&nbsp;" class="form_input_button" > </td>
</tr>
<tr>
    <td align=left colspan=2>&nbsp;</td>
</tr>


</table>
</center>
<script language="JavaScript">

document.frmPass.NewPassword.focus();

</script>
</form>
<br><br><br>

<?php

// #### FOOTER SECTION
$smarty->display('footer.tpl');

