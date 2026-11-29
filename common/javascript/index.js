var lasttimeout = null;
var warningIDup = null;
var warningIDin = null;
var warningIDot = null;

function formRequest(url) {
    var request = new XMLHttpRequest();
    request.open('POST', url, true);
    request.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    request.setRequestHeader('X-A2B-Form', document.querySelector('meta[name="a2b-form-session"]').content);
    request.timeout = 5000;
    return request;
}

function postToIndex(query, name, value) {
    var form = document.createElement('form');
    form.method = 'post';
    form.action = 'index' + query;
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}

$("#ui_language").change(function () {
    if (this.form) this.form.submit();
    else self.location.href = '?ui_language=' + encodeURIComponent(this.value);
});

$(".password-toggle").click(function () {
    var input = document.getElementById(this.getAttribute('aria-controls'));
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    this.setAttribute('aria-pressed', show);
});

function opback() {
	$(".frameback").toggleClass("lgrad lgrad2");
	$(".frame").toggleClass("opback");
	$(".ads_right").toggleClass("opback");
	$(".footer_icons").toggleClass("opback");
	$("main").toggleClass("opback");
	$("body").toggleClass("bodygradient");
}

$(function() {
    $(".btn_in").click(function() {
	$(".forms").removeClass("forms-right");
	$(".forms").removeClass("forms-left");
	$(".signin-active").removeClass("signin-inactive");
	$(".signup-inactive").removeClass("signup-active");
	$(".signup-inactive a").css('color','rgba(255,255,255,.3)');
	scrnum = 2;
    });
});

$(function() {
    $(".btn_up").click(function() {
	if(typeof r_email !== 'undefined' && isCardEmailCandidate(pr_login.value) && r_email.value=='')
	    $('#r_email').val(pr_login.value);
	$(".forms").removeClass("forms-right");
	$(".forms").addClass("forms-left");
	$(".signup-inactive a").removeAttr('style');
	$(".signup-inactive").addClass("signup-active");
	$(".signin-active").addClass("signin-inactive");
	scrnum = 3;
    });
});

$(function() {
    $(".forgot a").click(function() {
	if(typeof pr_email !== 'undefined' && isCardEmailCandidate(pr_login.value) && pr_email.value=='')
	    $('#pr_email').val(pr_login.value);
	$(".forms").addClass("forms-right");
	$(".signin-active").addClass("signin-inactive");
	$(".signup-inactive").removeClass("signup-active");
	if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|BB|PlayBook|IEMobile|Windows Phone|Kindle|Silk|Opera Mini/i.test(navigator.userAgent)){}else{$('#pr_email,#new_password').first().focus();}
	scrnum = 1;
    });
});

$('.select-styling').mouseenter(function () {
    $("input:focus,select:focus").blur();
});

$('.nav').mouseover(function () {
    $('.nav select:focus').blur();
});

$('body').on('click', '.countryselect', function () {
    $('#countrylist').css('display','none');
    $('#pr_country').val($(this).html());
    $('#pr_country').attr('dataval',$(this).attr('dataval'));
    $('.select-styling').mouseover();
    $('.select-styling').mouseleave();
    $("input").blur();
    setTimeout(function(){
	$('#countrylist').removeAttr('style');
    },350);
});
$('body').on('click', '.zoneselect', function () {
    $('#zonelist').css('display','none');
    $('#timezone').val($(this).html());
    $('#timezone').attr('dataval',$(this).attr('dataval'));
    $('.select-styling').mouseover();
    $('.select-styling').mouseleave();
    $("input").blur();
    setTimeout(function(){
	$('#zonelist').removeAttr('style');
    },350);
});

function validateEmail(email) {
  return /^([A-Za-z0-9_\-\.])+\@([A-Za-z0-9_\-\.])+\.([A-Za-z]{2,4})$/.test(email);
}

// PHP validates the mailbox syntax, including quoted local parts.
function isCardEmailCandidate(value) {
  return value.length <= 70 && value.indexOf('@') > 0 && value.indexOf(',') === -1;
}

function validatePhone(phone) {
  var numb = phone.replace(/[\+\-\. _]/g, '');
  return /^\d{10,}$/.test(numb);
}

$('#pr_email').keydown(function(e){
    if(e.keyCode == 13) {
            $('.btn-forgot').click();
            return false;
    }
    return true;
});

$('body').on('click', '.btn-forgot', function () {
	var warning = $("#warningforgot");
	var vemail = isCardEmailCandidate(pr_email.value);
	var vphone = validatePhone(pr_email.value);
	if(pr_email.value=="" || (!vemail && !vphone))
	{
	    clearTimeout(warningIDot);
	    warning.html(emptyemail);
	    warningIDot = setTimeout(function(){
		warning.html('');
	    },5000);
	    return false;
	}
	if (!vemail && vphone) pr_email.value = pr_email.value.replace(/[\+\-\. _]/g, '');
	if (lasttimeout) return false;
	clearTimeout(warningIDot);
	$(".btn-submit").css({'background-color':'#666666','color':'#999999'});
	$(".nav").addClass("nav-up");
	warning.html('');
	var url = 'index';
	var body = 'action=email&pr_email='+encodeURIComponent(pr_email.value);
	var xhttp = formRequest(url);
	xhttp.onreadystatechange = function() {
	    if (xhttp.readyState == 4)
	    if (xhttp.status == 200) {
		var error = xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('error')[0].childNodes[0].nodeValue;
		var answer = xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('forgotString')[0].childNodes[0].nodeValue;
		if (error==5) {
		    $('.form-forgot').html('<div class="login-title"></div><div class="login-title">'+answer+'</div>');
		    lasttimeout = setTimeout(function(){
			$(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
			$(".nav").removeClass("nav-up");
			lasttimeout = null;
		    },4000);
		} else {
		    warning.html(answer);
		    lasttimeout = setTimeout(function(){
			$(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
			$(".nav").removeClass("nav-up");
			lasttimeout = null;
			warningIDot = setTimeout(function(){
			    warning.html('');
			},4000);
		    },4000);
		}
	    } else {
		warning.html(noservice);
		lasttimeout = setTimeout(function(){
		    $(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
		    $(".nav").removeClass("nav-up");
		    lasttimeout = null;
		    warningIDot = setTimeout(function(){
			warning.html('');
		    },4000);
		},4000);
	    }
	};
	xhttp.send(body);
	return false;
});

$('body').on('click', '.btn-review', function () {
	var warning = $("#warningreview");
	if(email.value.length>0 && !validateEmail(email.value))
	{
	    clearTimeout(warningIDup);
	    warning.html(emptyemail);
	    warningIDup = setTimeout(function(){
		warning.html('');
	    },10000);
	    return false;
	}
	if(email.value=='' && review.value=='')
	{
	    clearTimeout(warningIDup);
	    warning.html(entersomething);
	    warningIDup = setTimeout(function(){
		warning.html('');
	    },10000);
	    return false;
	}
	if (lasttimeout) return false;
	if (document.cookie.match(/^(.*;)?\s*SIPSESSION\s*=\s*[^;]+(.*)?$/) == null) {
	    var expiryDate = new Date();
	    expiryDate.setMonth(expiryDate.getMonth() + 13);
	    document.cookie = "SIPSESSION="+self.crypto.randomUUID()+";expires="+expiryDate.toGMTString()+";path=/";
	}
	clearTimeout(warningIDup);
	$(".btn-submit").css({'background-color':'#666666','color':'#999999'});
	warning.html('');
	var url = location.origin+location.pathname;
	url = url.replace(".php","");
	url = url.replace("/index","");
	url = url.replace(/^\/+|\/+$/g, '');
	var answer = ($('#answeronly').is(":checked"))?'1':'0';
	var news = ($('#fornews').is(":checked"))?'1':'0';
	var body = 'action=review&answer='+answer+'&news='+news+'&email='+encodeURIComponent(email.value)+'&review='+encodeURIComponent(review.value);
	var xhttp = new XMLHttpRequest();
	xhttp.open("POST",url,true);
	xhttp.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
	xhttp.timeout = 5000;
	xhttp.onreadystatechange = function() {
	  if (xhttp.readyState == 4)
	    if (xhttp.status == 200) {
		var error = xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('error')[0].childNodes[0].nodeValue;
		var answer= xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('forgotString')[0].childNodes[0].nodeValue;
		if (error==5) {
		    $('.form_feedback div:last-child').html('');
		    warning.html(answer);
		} else {
		    warning.html(answer);
		    lasttimeout = setTimeout(function(){
			$(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
			lasttimeout = null;
			warningIDup = setTimeout(function(){
			    warning.html('');
			},4000);
		    },4000);
		}
	    } else {
		warning.html(noservice);
		lasttimeout = setTimeout(function(){
		    $(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
		    lasttimeout = null;
		    warning.html('');
		},4000);
	    }
	};
	xhttp.send(body);
	return false;
});

$(function() {
    var registration;
    $(".btn-signup").click(function() {
	var button = this;
	if (button.disabled || lasttimeout) return false;
	var warning = $("#warningsignup");
	var externalSignup = $('.form-signup input[name="external"]');
	if (!externalSignup.length && !isCardEmailCandidate(r_email.value))
	{
	    clearTimeout(warningIDup);
	    warning.html(emptyemail);
	    warningIDup = setTimeout(function(){
		warning.html('');
	    },5000);
	    return false;
	}
	button.disabled = true;
	clearTimeout(warningIDup);
	$(".btn-submit").css({'background-color':'#666666','color':'#999999'});
	$(".nav").addClass("nav-up");
	warning.html('');
	$('#country').val($('#pr_country').attr('dataval'));
	$('#id_timezone').val($('#timezone').attr('dataval'));
	var url = 'signup';
	var body = 'form_action='+encodeURIComponent(registration ? 'resend_activation' : button.value)+'&email='+encodeURIComponent(r_email.value)+'&fullname='+encodeURIComponent(fullname.value)+'&country='+encodeURIComponent(country.value)+'&id_timezone='+encodeURIComponent(id_timezone.value)+'&ui_language='+encodeURIComponent($('#ui_language').val());
	if (registration) body += '&registration='+encodeURIComponent(registration);
	if (externalSignup.length) {
	    body += '&external='+encodeURIComponent(externalSignup.val())+'&csrf='+encodeURIComponent($('.form-signup input[name="csrf"]').val());
	}
	var xhttp = formRequest(url);
	xhttp.onreadystatechange = function() {
	    if (xhttp.readyState !== 4) return;
	    var response = $(xhttp.status === 200 ? xhttp.responseXML : null);
	    var error = response.find('error').text();
	    var action = response.find('action').text();
	    var answer = response.find('forgotString').text();
	    if (error === '5' || action === 'closed') {
		registration = null;
		var result = $('<div class="login-title"></div>').html(answer);
		$('.form-signup').empty().append(result);
		$(".btn-submit").css({'background-color':'','color':''});
		$(".nav").removeClass("nav-up");
		if (action === 'account') {
		    postToIndex('', 'forms_ticket', xhttp.getResponseHeader('X-A2B-Login'));
		} else if (action === 'signin') {
		    clearTimeout(warningIDin);
		    $('#warningsignin').empty().append(result.find('.signup-notice'), '<div class="signin-error"></div>');
		    $('#pr_login').val(response.find('login').text());
		    $('#pr_password').val(response.find('pass').text());
		    $('.btn_in').click();
		} else {
		    $('.btn_up').click();
		}
		return;
	    }
	    if (error === '6') {
		button.textContent = button.dataset.resendLabel;
		if (!externalSignup.length) {
		    var nextRegistration = new URL(xhttp.responseURL).searchParams.get('registration');
		    if (nextRegistration) registration = nextRegistration;
		}
	    }
	    warning.html(error ? answer : noservice);
	    lasttimeout = setTimeout(function(){
		button.disabled = false;
		$(".btn-submit").css({'background-color':'','color':''});
		$(".nav").removeClass("nav-up");
		lasttimeout = null;
		warningIDup = setTimeout(function(){
		    warning.html('');
		},4000);
	    },4000);
	};
	xhttp.send(body);
	return false;
    });
});

$('body').on('click', '.btn-resend-welcome', function () {
    var button = $(this).prop('disabled', true);
    $.ajax({url: 'signup_confirmation?registration=' + encodeURIComponent(this.value), type: 'POST', crossDomain: true,
        headers: {'X-A2B-Form': document.querySelector('meta[name="a2b-form-session"]').content},
        data: {form_action: 'resend_welcome'}, dataType: 'xml'}).done(function (response) {
        button.prev().replaceWith($(response).find('forgotString').text());
        button.remove();
    }).fail(function () {
        button.prev().html(noservice);
        button.prop('disabled', false);
    });
});

$('#pr_login,#pr_password').keydown(function(e){
    if(e.keyCode == 13) {
            $('.btn-signin').click();
            return false;
    }
    return true;
});

$('body').on('click', '.btn-signin', function () {
	var warning = $("#warningsignin");
	var signinError = warning.children('.signin-error');
	if (signinError.length) warning = signinError;
	if(!pr_password.value.length || (pr_login.value.length<6 && !isCardEmailCandidate(pr_login.value)))
	{
	    clearTimeout(warningIDin);
	    warning.html(emptylogin);
	    warningIDin = setTimeout(function(){
		warning.html('');
	    },9000);
	    return false;
	}
	if (lasttimeout) return false;
	clearTimeout(warningIDin);
	$(".btn-submit").css({'background-color':'#666666','color':'#999999'});
	$(".nav").addClass("nav-up");
	warning.html('');
	var url = 'userinfo';
	var body = 'done=submit_sig&pr_login='+encodeURIComponent(pr_login.value)+'&pr_password='+encodeURIComponent(pr_password.value);
	var xhttp = formRequest(url);
	xhttp.onreadystatechange = function() {
	  if (xhttp.readyState == 4)
	    if (xhttp.status == 200) {
		var errorForgot = xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('error')[0].childNodes[0].nodeValue;
		var answerForgot = xhttp.responseXML.getElementsByTagName('response')[0].getElementsByTagName('signinString')[0].childNodes[0].nodeValue;
		if (errorForgot==0) {
		    // Submitting the original form lets the browser remember the login. Only the ticket is posted.
		    var form = document.forms.formsignin;
		    form.elements.pr_password.value = '';
		    form.elements.forms_ticket.value = xhttp.getResponseHeader('X-A2B-Login');
		    form.submit();
		    return false;
		} else {
		    warning.html(answerForgot);
		    lasttimeout = setTimeout(function(){
			$(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
			$(".nav").removeClass("nav-up");
			lasttimeout = null;
			warningIDin = setTimeout(function(){
			    warning.html('');
			},4000);
		    },4000);
		}
	    } else {
		warning.html(noservice);
		lasttimeout = setTimeout(function(){
		    warning.html('');
		    $(".btn-submit").css({'background-color':'#1059FF','color':'#FFFFFF'});
		    $(".nav").removeClass("nav-up");
		    lasttimeout = null;
		},5000);
	    }
	};
	xhttp.send(body);
	return false;
});

var touch_position; // Координата нажатия
var scrnum = 2;

function turn_start(event) {
    // При начальном нажатии получить координаты
    touch_position = event.touches[0].pageX;
}
function turn_page(event) {
    // При движении нажатия отслеживать направление движения
    if (touch_position==null) { return false; }
    var tmp_move = touch_position-event.touches[0].pageX;
    touch_position = null;
    // Сдвиг достаточный?
    if (Math.abs(tmp_move)<10) { return false; }
    var next = scrnum + (tmp_move < 0 ? -1 : 1);
    if (next === 1) $(".forgot a").click();
    else if (next === 2) $(".btn_in").click();
    else if (next === 3) $(".btn_up").click();
    return false;
}
