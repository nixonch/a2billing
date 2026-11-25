<?php if (!$paypal_subscription_list) { ?>
<table style="width:80%;margin:0 auto;" cellspacing="0"  align="center" >
<?php } ?>
	<?php
	if($A2B->config['epayment_method']['paypal_subscription_enabled']==1){
	    $vat= $_SESSION['vat'];
	     $amount_subscribe = $A2B->config['epayment_method']['paypal_subscription_amount'];
	    ?>
<?php if ($paypal_subscription_list) { ?>
	<tr height="50px">
		<td width="150px" align="center"><?php echo $SPOT['paypal']; ?></td>
		<td class="main" align="left" nowrap>
			<font class="fontstyle_002"><?php echo gettext("Automated refill"); ?></font> :
<?php } else { ?>
	<tr background="<?php echo Images_Path; ?>/background_cells.gif" >
		<TD  valign="top" align="center" class="tableBodyRight"   >
			<font size="2"><?php echo gettext("Click below to subscribe an automated refill : ");?> </font>
<?php } ?>
		    <?php
		    $head_desc= $amount_subscribe." ".strtoupper(BASE_CURRENCY);
		     if($vat>0)$head_desc .= " + ".(($vat/100)*$amount_subscribe)." ".strtoupper(BASE_CURRENCY).gettext(" of ").gettext("VAT")."";
		     echo $head_desc;
		     echo " (".gettext("for each")." ".$A2B->config['epayment_method']['paypal_subscription_period_number']." ";
		     switch (strtoupper($A2B->config['epayment_method']['paypal_subscription_time_period'])) {
			 case "D": echo gettext("Days");
			     ;
			     break;
			 case "M": echo gettext("Months");
			     break;
			 case "Y": echo gettext("Years");
			     break;
			 default:
			     break;
		     }
		     echo ")";
		   ?>
		</td>
<?php if ($paypal_subscription_list) { ?>
		<td style="padding-right:18px;" align="left" nowrap>
<?php } else { ?>
	</tr>
	<tr>
		<td align="center" colspan="2" class="tableBodyRight" >
		    <img src="<?php echo KICON_PATH ?>/payments_paypal.gif" />
		</td>
	</tr>
<?php } ?>

	<?php
	    $desc = gettext("Automated refill")." ".$A2B->config['epayment_method']['paypal_subscription_amount']." ".strtoupper(BASE_CURRENCY);
	    if($vat>0)$desc .= " + ".(($vat/100)*$amount_subscribe)." ".strtoupper(BASE_CURRENCY).gettext(" of ").gettext("VAT");
	    $amount_subscribe = $amount_subscribe +(($vat/100)*$amount_subscribe);
	    $key = securitykey(EPAYMENT_TRANSACTION_KEY, $customer_info['username']."^".$_SESSION["card_id"]."^".$customer_info['useralias']."^".$customer_info['creationdate']);
	    $link= tep_href_link("A2B_recurring_payment?id=".$_SESSION["card_id"]."&key=".$key, '', 'SSL');
	    $link_return= tep_href_link("userinfo?subscribe=true", '', 'SSL');
	    $link_cancel= tep_href_link("userinfo?subscribe=false", '', 'SSL');
	?>
	
<?php if (!$paypal_subscription_list) { ?>
	<tr>
		<td align="center" colspan="2" class="tableBodyRight" >
<?php } ?>
		    <form name="_xclick" action="<?php echo PAYPAL_PAYMENT_URL?>" method="post">
		    <input type="hidden" name="cmd" value="_xclick-subscriptions">
		    <input type="hidden" name="business" value="<?php echo $A2B->config['epayment_method']['paypal_subscription_account']?>">
		    <input type="hidden" name="currency_code" value="<?php echo strtoupper(BASE_CURRENCY);?>">
		    <input type="hidden" name="charset" value="UTF-8">
		    <input type="hidden" name="lc" value="<?php echo LANG?>">
		    <input type="hidden" name="email" value="<?php echo htmlspecialchars($customer_info['email'], ENT_QUOTES, 'UTF-8'); ?>">
		    <input type="hidden" name="no_shipping" value="1">
		    <input type="hidden" name="no_note" value="1">
		    <input type="hidden" name="notify_url" value="<?php echo $link?>">
		    <input type="hidden" name="return" value="<?php echo $link_return?>">
		    <?php echo tep_draw_hidden_field('cbt', gettext('Return to ').STORE_NAME); ?>
		    <input type="hidden" name="cancel_return" value="<?php echo $link_cancel?>">
		    <input type="hidden" name="item_name" value="<?php echo $desc?>">
		    <input type="hidden" name="a3" value="<?php echo $amount_subscribe?>">
		    <input type="hidden" name="p3" value="<?php echo $A2B->config['epayment_method']['paypal_subscription_period_number']?>">
		    <input type="hidden" name="t3" value="<?php echo $A2B->config['epayment_method']['paypal_subscription_time_period']?>">
		    <input type="hidden" name="src" value="1">
		    <input type="hidden" name="sra" value="1">
		    <input type="submit" class="form_input_button" value="<?php echo gettext("SUBSCRIPTION");?>">
		    </form>
		</td>
<?php if ($paypal_subscription_list) { ?>
		<td width="100%"></td>
<?php } ?>
	</tr>
	<?php } ?>
<?php if (!$paypal_subscription_list) { ?>
</table>
<?php } ?>
