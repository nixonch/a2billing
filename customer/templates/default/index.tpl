<!DOCTYPE html>
{if !empty($forms_frame)}{a2b_frame_options}{/if}
<html lang="{$smarty.const.LANG|escape:'html'}">
<head>
    <meta charset="UTF-8" name="viewport" content="width=device-width, initial-scale=1.0">
{if !empty($form_session)}
    <meta name="a2b-form-session" content="{$form_session|escape:'html'}">
{/if}
{if empty($forms_frame) || !empty($restore_index_url) || !empty($email_login_error)}
    <script>
    (function () {
{if empty($forms_frame)}
        if (self === parent) {
            location.replace('{$portal_index|escape:'javascript'}');
            return;
        }
{/if}
        var url = new URL({if !empty($signup_prefill) || (!empty($show_signup) && !empty($restore_index_url))}"index?signup=1"{elseif !empty($restore_index_url)}"index"{else}location.href{/if}, location.href);
{if !empty($email_login_error)}
        url.searchParams.delete("email_login_error");
{/if}
{if empty($forms_frame)}
        // A reload of the embedded form must stay in the form document.
        url.searchParams.set("form", "1");
{/if}
        if (url.href !== location.href) history.replaceState(null, "", url.href);
    })();
    </script>
{/if}
{if (!empty($A2Bconfig.global.customer_ui_url))}
    <link rel="canonical" href="{$A2Bconfig.global.customer_ui_url|escape:'html'}"/>
{/if}
    <link rel="shortcut icon" href="{$FAVICONPATH}"/>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <title>{$SECONDARY_TITLE} | {$CCMAINTITLE}</title>
{if !empty($forms_frame)}
    <link rel="stylesheet" href="templates/default/css/left-nav-style.css" type="text/css"/>
{/if}
    <link rel="stylesheet" href="templates/default/css/index.css" type="text/css"/>
    <script>
	var emptyemail = "{gettext("You have to enter a valid email address!")}";
	var emptylogin = "{gettext("AUTHENTICATION REFUSED :<br>please check your login/password!")}";
	var noservice = "{gettext("Service temporally not available.<br>Try again later.")}";
    </script>
</head>
<body class="{if !empty($forms_frame)}bodygradient{else}forms-document{/if}">
{if !empty($forms_frame)}
{if $SHOW_SLIDEBAR}
<input type="checkbox" id="navi-toggle" hidden>
<nav class="navi">
<label for="navi-toggle" class="navi-toggle" onclick=""></label>
<ul>
    <li><h4>{gettext('Main')|escape:'html'}</h4></li>
    <li><a href="{$CUSTOMER_INTERFACE_URL}">{gettext('Sign-in/up')|escape:'html'}</a></li>
    <li><a href="{$CUSTOMER_INTERFACE_URL}terms">{gettext('Terms & Conditions')|escape:'html'}</a></li>
{if (is_file("{$smarty.current_dir}/policy.tpl"))}
    <li><a href="{$CUSTOMER_INTERFACE_URL}policy">{gettext('Privacy Policy')|escape:'html'}</a></li>
{/if}
{if (is_file("{$smarty.current_dir}/review_webrtc.tpl"))}
    <li><a href="{$CUSTOMER_INTERFACE_URL}review_webrtc">{gettext('Write me')|escape:'html'}</a></li>
{/if}
    <li><h4>{gettext('Knowledge base')|escape:'html'}</h4></li>
    <li><a href="{$CUSTOMER_INTERFACE_URL}AsteriskWebRTC">{gettext('WebRTC setup in Asterisk')|escape:'html'}</a></li>
    <li><a href="{$CUSTOMER_INTERFACE_URL}APICheckers">{gettext('Own Checking Web Service')|escape:'html'}</a></li>
    <li><a href="{$CUSTOMER_INTERFACE_URL}how-to-CRM">{gettext('Integration with CRM')|escape:'html'}</a></li>
</ul>
</nav>
<aside class="ads_right">
{if (!empty($A2Bconfig.webcustomerui.google_cse_id))}
    <script async src="https://cse.google.com/cse.js?cx={$A2Bconfig.webcustomerui.google_cse_id|escape:'url'}"></script><div class="gcse-search"></div>
    <div style="padding:.3em"></div>
{/if}
{if (!empty($A2Bconfig.webcustomerui.google_adsense_client_id) && !empty($A2Bconfig.webcustomerui.google_adsense_login_slot))}
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={$A2Bconfig.webcustomerui.google_adsense_client_id|escape:'url'}" crossorigin="anonymous"></script>
    <!-- Vertical_Signin_Page -->
    <ins class="adsbygoogle" style="display:block" data-ad-client="{$A2Bconfig.webcustomerui.google_adsense_client_id|escape:'html'}" data-ad-slot="{$A2Bconfig.webcustomerui.google_adsense_login_slot|escape:'html'}" data-ad-format="auto" data-full-width-responsive="true"></ins>
    <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
{/if}
</aside>
{/if}
<iframe class="frame laud customer-forms" id="customer-forms" title="{gettext('Sign in')|escape:'html'}" src="{$forms_frame|escape:'html'}"></iframe>
<script>
window.addEventListener('message', function (event) {
    if (event.origin === '{$portal_origin|escape:'javascript'}' && event.source === document.getElementById('customer-forms').contentWindow
        && event.data === 'customer-signed-in') location.replace('userinfo');
});
</script>
{else}
{assign var=forgot_password_enabled value=!empty($A2Bconfig.signup.enable_forgot_password)}
<div class="container">
  <div class="frame laud">
    <div class="nav">
      <form action="index" method="get" target="_top" style="align-self:flex-end">
{if !empty($email_login_error)}
        <input type="hidden" name="email_login_error" value="1">
{/if}
        <select name="ui_language" id="ui_language">
                        <option value="english" {if $smarty.const.LANGUAGE=="english"}selected{/if} >English</option>
                        <option value="ukrainian" {if $smarty.const.LANGUAGE=="ukrainian"}selected{/if} >Українська</option>
                        <option value="russian" {if $smarty.const.LANGUAGE=="russian"}selected{/if} >Русский</option>
                        <option value="german" {if $smarty.const.LANGUAGE=="german"}selected{/if} >Deutsch</option>
        </select>
      </form>
      <div class="links">
        <div class="signin-active"><a class="btn_in">{gettext("Sign in")}</a></div>
{if $smarty.const.SIGNUPENABLE}
        <div class="signup-inactive"><a class="btn_up" style="color: rgba(255,255,255,.3)">{gettext("Sign up")}</a></div>
{/if}
      </div>
    </div>
    <div ontouchstart="turn_start(event);" ontouchmove="turn_page(event);">

      <div class="forms">
{if $forgot_password_enabled}
	<form class="form-forgot" method="post" name="formforgot"{if !empty($password_reset)} action="index"{/if}>
{if !empty($password_reset)}
          <input type="hidden" name="action" value="password_reset">
          <input type="hidden" name="form_session" value="{$form_session|escape:'html'}">
          <input type="hidden" name="reset_grant" value="{$password_reset_grant|escape:'html'}">
          <input type="hidden" name="csrf" value="{$password_reset_csrf|escape:'html'}">
          <input type="text" name="reset_username" value="{$password_reset_email|escape:'html'}" autocomplete="username" hidden>
          <div style="min-height:55px;display:flex;justify-content:center;align-items:center"><div class="login-title" id="warningforgot">{if !empty($password_reset_error)}{$password_reset_error|escape:'html'}{else}{gettext("Change Password")}{/if}</div></div>
          <label for="new_password">{gettext("New Password")}</label>
          <div class="password-field">
            <input class="form-styling" type="password" name="new_password" id="new_password" minlength="8" maxlength="49" pattern="(?=.*[a-zA-Z])(?=.*[0-9])[a-zA-Z0-9]+"
                   autocomplete="new-password" spellcheck="false" autocapitalize="none" autocorrect="off" required/>
            <button type="button" class="password-toggle" aria-controls="new_password" aria-pressed="false" aria-label="{gettext('Show password')|escape:'html'}"></button>
          </div>
          <label for="confirm_password">{gettext("Confirm Password")}</label>
          <div class="password-field">
            <input class="form-styling" type="password" name="confirm_password" id="confirm_password" minlength="8" maxlength="49"
                   autocomplete="new-password" spellcheck="false" autocapitalize="none" autocorrect="off" required/>
            <button type="button" class="password-toggle" aria-controls="confirm_password" aria-pressed="false" aria-label="{gettext('Show password')|escape:'html'}"></button>
          </div>
          <div class="textinframe">{gettext("Use 8 to 49 Latin letters and numbers, including at least one of each.")}</div>
          <button type="submit" class="btn-submit">{gettext("Save")}</button>
{else}
          <div style="min-height:55px;display:flex;justify-content:center;align-items:center"><div class="login-title" id="warningforgot"></div></div>
          <label for="pr_email">{gettext("E-Mail / Phone number")}</label>
          <input class="form-styling" type="email" name="pr_email" id="pr_email"/>
          <a class="btn-submit btn-forgot">{gettext("Get password")}</a>
{/if}
	</form>
{/if}
{assign var=login_header_height value=(($A2Bconfig.oidc.enabled|default:'0' == '1') ? 88 : 55)}
	<form class="form-signin" action="index" method="post" name="formsignin">
          <input type="hidden" name="forms_ticket">
          <div style="min-height:{$login_header_height}px;display:flex;justify-content:center;align-items:center">
            <div class="login-title" id="warningsignin">{if !empty($signin_notice)}{$signin_notice|escape:'html'}{elseif !empty($signup_confirmed)}{$signup_confirmed.message|escape:'html'}{/if}</div>
{include file="login_providers.tpl" providers_title=gettext("Log in with")}
          </div>
          <div class="signin-label"><label for="pr_login">{gettext("Username")}</label><span id="signin-email"> / {gettext("E-Mail")}</span></div>
          <input autofocus class="form-styling" type="text" id="pr_login" aria-describedby="signin-email"{if !empty($signup_confirmed)} value="{$signup_confirmed.login|escape:'html'}"{/if}/>
          <label for="pr_password">{gettext("Password")}</label>
          <div class="password-field">
            <input class="form-styling" type="password" id="pr_password"{if !empty($signup_confirmed)} value="{$signup_confirmed.password|escape:'html'}"{/if}
                   autocomplete="current-password" spellcheck="false" autocapitalize="none" autocorrect="off"/>
            <button type="button" class="password-toggle" aria-controls="pr_password" aria-pressed="false" aria-label="{gettext('Show password')|escape:'html'}"></button>
          </div>
          <input type="checkbox" id="checkbox" class="checkbox"/>
          <label for="checkbox"><span class="ui"></span>{gettext("Keep me signed in")}</label>
          <a class="btn-submit btn-signin">{gettext("Login")}</a>
{if $forgot_password_enabled}
          <div class="forgot">
            <a>{gettext("Forgot your password?")}</a>
          </div>
{/if}
	</form>
{if $smarty.const.SIGNUPENABLE}
	<form class="form-signup" action="" method="post" name="formsignup">
          <input type="hidden" name="country" id="country">
          <input type="hidden" name="id_timezone" id="id_timezone">
{if !empty($external_signup)}
          <input type="hidden" name="external" value="{$external_signup.form_id|escape:'html'}">
          <input type="hidden" name="csrf" value="{$external_signup_csrf|escape:'html'}">
{/if}
          <div style="min-height:{$login_header_height}px;display:flex;justify-content:center;align-items:center">
            <div class="login-title" id="warningsignup"></div>
{include file="login_providers.tpl" providers_title=gettext("Sign up with")}
          </div>
          <label for="fullname">{gettext("Full name")}</label>
          <input class="form-styling" type="text" name="fullname" id="fullname" autocomplete="section-signup name"{if !empty($signup_prefill)} value="{$signup_prefill.fullname|default:''|escape:'html'}"{/if}/>
          <label for="r_email">{gettext("E-Mail")}</label>
          <input class="form-styling" type="email" name="r_email" id="r_email" autocomplete="section-signup email"{if !empty($signup_prefill)} value="{$signup_prefill.email|default:''|escape:'html'}"{/if}{if !empty($external_signup)} readonly{/if}/>
          <label for="pr_country">{gettext("COUNTRY")}</label>
          <div class="select-styling">
{a2b_countries}
	    <input class="form-styling" type="text" value="{$a2b_country}" dataval = "{$a2b_countrycode}" name="pr_country" id="pr_country" onfocus="this.blur()" onclick="this.blur()" autocomplete="beseder"/>
	    <ul id="countrylist">
{foreach $a2b_countrylist as $value}<li><a href="#" class="countryselect" dataval="{$value[0]}">{$value[1]}{if $value[2] != "0"} +{$value[2]}{/if}</a></li>
{/foreach}
	    </ul>
          </div>
          <label for="timezone">{gettext("TIMEZONE")}</label>
          <div class="select-styling">
	    <input class="form-styling" type="text" value="{$curzonename}" dataval = "{$curzonecode}" name="timezone" id="timezone" onfocus="this.blur()" onclick="this.blur()"/>
	    <ul id="zonelist">
{foreach $a2b_timezone_list as $value}<li><a href="#" class="zoneselect" dataval="{$value[1]}">{$value[0]}</a></li>
{/foreach}
	    </ul>
          </div>
{assign var=portal_link value='<a target="_top" href="'|cat:($portal_url|escape:'html')}
	  <div class="textinframe">{gettext('By creating this account, you agree to our <a href="terms">Terms</a> and <a href="policy">Privacy Policy</a>')|replace:'<a href="':$portal_link}</div>
	  <button type="button" class="btn-submit btn-signup" value="add" data-resend-label="{gettext('Resend activation email')|escape:'html'}">{gettext("Agree and Create Account")}</button>
	</form>
{/if}
      </div>
    </div>
  </div>
  <div class="frameback laud lgrad"></div>
</div>
{/if}
{if !empty($forms_frame)}
<footer class="login-legal">
  <div>{gettext('A2Billing is software licensed under the %s.')|escape:'html'|replace:'%s':'<a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener noreferrer">AGPL 3</a>'}</div>
  <div>{gettext('Copyright')|escape:'html'} (C) 2004-2011 - <a href="http://www.star2billing.com/" target="_blank" rel="noopener noreferrer">Star2billing S.L.</a></div>
  <div>{gettext('Version')|escape:'html'} <strong>{$smarty.const.A2BILLING_VERSION|escape:'html'}</strong> &middot; <a href="https://github.com/nixonch/a2billing" target="_blank" rel="noopener noreferrer">GitHub</a></div>
  <div>{gettext('No warranty. Redistribution permitted under the license.')|escape:'html'}</div>
</footer>
<div class="footer_icons">
{if (false)}<div style="color: #BD2A15; font-size: 11px; text-align:center;">{$COPYRIGHT}</div>{/if}
{a2b_payment_logos}
</div>
<div>
  <a id="refresh" value="Refresh" onClick="opback()">
    <svg class="refreshicon" version="1.1" id="Capa_1"  xmlns="https://www.w3.org/2000/svg"  xmlns:xlink="https://www.w3.org/1999/xlink" x="0px" y="0px"
         width="25px" height="25px" viewBox="0 0 322.447 322.447" style="enable-background:new 0 0 322.447 322.447;"
         xml:space="preserve">
         <path  d="M321.832,230.327c-2.133-6.565-9.184-10.154-15.75-8.025l-16.254,5.281C299.785,206.991,305,184.347,305,161.224
                c0-84.089-68.41-152.5-152.5-152.5C68.411,8.724,0,77.135,0,161.224s68.411,152.5,152.5,152.5c6.903,0,12.5-5.597,12.5-12.5
                c0-6.902-5.597-12.5-12.5-12.5c-70.304,0-127.5-57.195-127.5-127.5c0-70.304,57.196-127.5,127.5-127.5
                c70.305,0,127.5,57.196,127.5,127.5c0,19.372-4.371,38.337-12.723,55.568l-5.553-17.096c-2.133-6.564-9.186-10.156-15.75-8.025
                c-6.566,2.134-10.16,9.186-8.027,15.751l14.74,45.368c1.715,5.283,6.615,8.642,11.885,8.642c1.279,0,2.582-0.198,3.865-0.614
                l45.369-14.738C320.371,243.946,323.965,236.895,321.832,230.327z"/>
    </svg>
  </a>
</div>
{if !isset($smarty.cookies.cookiescript) && empty($smarty.session.card_id)}
<div id="cookiescript_container">
    <div id="cookiescript_wrapper">
	<span id="cookiescript_header">{gettext("This website uses cookies")}</span>
{if $smarty.const.LANGUAGE=="russian"}
	&nbsp;&nbsp;&nbsp;Информируем, что на этом сайте используются cookie-файлы. Cookie-файлы используются для выполнения идентификации пользователя и накапливания данных о посещении сайта. Продолжая пользоваться этим веб-сайтом, Вы соглашаетесь на сбор и использование данных cookie-файлов на Вашем устройстве. Свое согласие Вы в любой момент можете отозвать, удалив сохраненные cookie-файлы.
{elseif $smarty.const.LANGUAGE=="ukrainian"}
	&nbsp;&nbsp;&nbsp;Інформуємо, що на цьому сайті використовуються cookie-файли. Cookie-файли використовуються для виконання ідентифікації користувача і накопичення даних про відвідування сайту. Продовжуючи користуватися цим веб-сайтом, Ви погоджуєтесь на збір і використання даних cookie-файлів на Вашому пристрої. Свою згоду Ви в будь-який момент можете відкликати, видаливши збережені cookie-файли.
{elseif $smarty.const.LANGUAGE=="german"}
	&nbsp;&nbsp;&nbsp;Auf dieser Webseite werden Cookies und ähnliche Technologien verwendet. Mit dem Klick auf "Zustimmen" akzeptierst Du die Verarbeitung und Weitergabe Deiner Daten an Drittanbieter. Diese werden auf unserer Seite sowie auf Seiten von Drittanbietern zur Analyse, Retargeting und zur Ausspielung von personalisierten Inhalten und Werbung genutzt. In unseren <a href="policy">Datenschutzhinweisen</a> findest Du weitere Informationen zur Datenverarbeitung durch Drittanbieter. Die Verwendung von Cookies kannst Du jederzeit über die Einstellungen anpassen.
{else}
	&nbsp;&nbsp;&nbsp;We use cookies to ensure you have the best browsing experience on our website. By using our site, you acknowledge that you have read and understood our <a href="policy">Privacy Policy</a>.
{/if}<br>
	<div id="cookiescript_buttons">
	    <div id="cookiescript_accept" onClick="closeCookieScript();">{gettext("Got it!")}</div>
	</div>
    </div>
</div>
<script>
function closeCookieScript() {
    $("#cookiescript_container").remove();
{if empty($smarty.session.card_id) && empty($smarty.session.oidc_pending) && empty($password_reset) && empty($smarty.session.email_login_csrf)}
    document.cookie = "PHPSESSID=;max-age=-1;path=/";
    if (self.crypto && self.crypto.randomUUID) document.cookie = "UICSESSION="+self.crypto.randomUUID()+";path=/";
{/if}
    var expiryDate = new Date();
    expiryDate.setMonth(expiryDate.getMonth() + 12);
    document.cookie = "cookiescript=set;expires="+expiryDate.toGMTString()+";path=/";
}
</script>
{/if}
{if (!empty($A2Bconfig.webcustomerui.google_ga4_id))}
<!-- Global site tag (gtag.js) - Google Analytics -->
<script async src="https://www.googletagmanager.com/gtag/js?id={$A2Bconfig.webcustomerui.google_ga4_id|escape:'url'}"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){ dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '{$A2Bconfig.webcustomerui.google_ga4_id|escape:'javascript'}');
</script>
<!-- /Google Analytics -->
{/if}
{/if}
<script src="./javascript/jquery/jquery-1.7.2.min.js"></script>
{if empty($forms_frame)}
<script src="./javascript/index.js?v=5"></script>
{if !empty($signin_notice)}
<script>
$(document).ready(function() {
warningIDin = setTimeout(function() {
$("#warningsignin").html('');
},15000);
});
</script>
{/if}
{if !empty($password_reset)}
<script>
$(document).ready(function() {
$(".forgot a").click();
});
</script>
{elseif !empty($signup_confirmed) || !empty($signin_notice)}
<script>
$(document).ready(function() {
$(".btn_in").click();
});
</script>
{elseif !empty($show_signup)}
<script>
$(document).ready(function() {
$(".btn_up").click();
});
</script>
{elseif $forgot_password_enabled && (($error >= 5) || isset($smarty.get.forgot))}
<script language="JavaScript">
$(document).ready(function() {
$(".forgot a").click();
});
</script>
{/if}
{else}
<script>
function opback() {
    $(".customer-forms,.ads_right,.footer_icons").toggleClass("opback");
    $("body").toggleClass("bodygradient");
}
</script>
{/if}
</body>
</html>
