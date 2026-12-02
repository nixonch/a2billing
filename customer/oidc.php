<?php

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

// Apple returns a cross-site POST. Commit a same-origin document before using
// the existing session cookie, which may have SameSite=Lax. Never weaken it.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['resume']) && isset($_POST['state'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: frame-ancestors 'none'; default-src 'none'; script-src 'unsafe-inline'; base-uri 'none'");
    echo '<!doctype html><html><meta charset="utf-8"><title>Sign in</title><body><form method="post" action="oidc?resume=1" id="callback">';
    foreach (array('code', 'state', 'error', 'user') as $field) {
        if (isset($_POST[$field]) && is_string($_POST[$field]) && strlen($_POST[$field]) <= 8192) {
            echo '<input type="hidden" name="' . $field . '" value="' . htmlspecialchars($_POST[$field], ENT_QUOTES, 'UTF-8') . '">';
        }
    }
    echo '<button type="submit">Continue</button></form><script>document.getElementById("callback").submit();</script></body></html>';
    exit;
}

$oidcInput = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
include 'lib/customer.defines.php';
include './lib/customer.module.access.php';
require_once __DIR__ . '/lib/customer.oidc.php';

class CustomerOidcLoginRequired extends RuntimeException {}

function customer_oidc_profile_action($db, $cardId, $write = null)
{
    // Hold the card and group stable through the identity write on MyISAM.
    if ($write && !$db->Execute('LOCK TABLES cc_card READ, cc_card_group READ, cc_card_identity WRITE')) {
        throw new RuntimeException('Cannot lock external account settings');
    }
    try {
        $result = $db->Execute('SELECT cc_card.uipass, cc_card.oidc_signup, cc_card_group.users_perms
            FROM cc_card LEFT JOIN cc_card_group ON cc_card_group.id=cc_card.id_group
            WHERE cc_card.id=? AND cc_card.username=? AND cc_card.status IN (1,8)', array($cardId, $_SESSION['pr_login']));
        if (!$result) throw new RuntimeException('Cannot read external account settings');
        $card = $result->fetchRow();
        if (!$card || !array_key_exists('oidc_reset_marker', $_SESSION) || $card['oidc_signup'] !== $_SESSION['oidc_reset_marker']
            || !hash_equals($_SESSION['pr_password'], $db->addQ($card['uipass']))) {
            throw new CustomerOidcLoginRequired('Sign in again to update external accounts');
        }
        if (!($card['users_perms'] & ACX_PERSONALINFO)) throw new RuntimeException('Profile editing is disabled');
        if ($write) $write($db, $cardId);
    } finally {
        if ($write) $db->Execute('UNLOCK TABLES');
    }
}

// If the callback cannot be identified, an authenticated customer can still return to their profile.
$profileProvider = has_rights(ACX_ACCESS) ? '' : null;
try {
    $oidc = new CustomerOidc($A2B->config);
    if (isset($oidcInput['provider'])) {
        $profileProvider = !empty($oidcInput['link']) || !empty($oidcInput['unlink']) ? $oidcInput['provider'] : null;
        if (!empty($oidcInput['unlink'])) {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !has_rights(ACX_ACCESS)) throw new RuntimeException('Sign in before unlinking');
            CustomerOidc::checkCsrf(isset($oidcInput['csrf']) ? $oidcInput['csrf'] : null);
            $providers = $oidc->providers();
            if (!is_string($oidcInput['provider']) || !isset($providers[$oidcInput['provider']])) throw new RuntimeException('Invalid provider');
            customer_oidc_profile_action(DbConnect(), $_SESSION['card_id'], function ($db, $cardId) use ($oidcInput) {
                if ($db->Execute('DELETE FROM cc_card_identity WHERE card_id=? AND provider=?',
                    array($cardId, $oidcInput['provider'])) === false) throw new RuntimeException('Cannot unlink identity');
            });
            header('Location: ' . CustomerOidc::PROFILE_URL, true, 303);
            exit;
        }
        $cardId = 0;
        if (!empty($oidcInput['link'])) {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !has_rights(ACX_ACCESS)) throw new RuntimeException('Sign in before linking');
            CustomerOidc::checkCsrf(isset($oidcInput['csrf']) ? $oidcInput['csrf'] : null);
            $cardId = $_SESSION['card_id'];
            customer_oidc_profile_action(DbConnect(), $cardId);
        }
        header('Location: ' . $oidc->start($oidcInput['provider'], $cardId), true, 303);
        exit;
    }
    $identity = $oidc->finish($oidcInput, $profileProvider);
    $db = DbConnect();
    if ($identity['card_id']) {
        if (!has_rights(ACX_ACCESS) || (int)$_SESSION['card_id'] !== $identity['card_id']) {
            throw new RuntimeException('The account session has changed');
        }
        customer_oidc_profile_action($db, $identity['card_id'], function ($db, $cardId) use ($identity) {
            CustomerOidc::link($db, $identity, $cardId);
        });
        header('Location: ' . CustomerOidc::PROFILE_URL, true, 303);
        exit;
    }
    $cardId = CustomerOidc::findCard($db, $identity);
    if (!$cardId && !has_rights(ACX_ACCESS)) {
        $cardId = CustomerOidc::linkVerifiedEmail($db, $identity, $pendingCardId);
        if ($pendingCardId) $identity['signup_card_id'] = $pendingCardId;
    }
    if ($cardId) {
        $refreshProfile = function () use ($db, $identity, $cardId) {
            CustomerOidc::updateProfile($db, $identity, $cardId);
        };
        if (!customer_external_login($cardId, $refreshProfile)) {
            if (!CustomerOidc::activateLinkedSignup($db, $cardId, $A2B->config)) {
                throw new RuntimeException('Account is inactive or blocked');
            }
            Realtime::create_signup_accounts($db, $cardId);
            if (!customer_external_login($cardId, $refreshProfile)) {
                throw new RuntimeException('Account is inactive or blocked');
            }
        }
        header('Location: userinfo', true, 303);
        exit;
    }
    if (has_rights(ACX_ACCESS) || !SIGNUPENABLE) throw new RuntimeException('Use account settings to link this identity');
    $validEmail = a2b_valid_card_email($identity['email']);
    unset($_SESSION['oidc_pending']);
    if (!$validEmail && $identity['fullname'] === '') {
        header('Location: ' . CustomerForms::$portal . 'index?signup=1', true, 303);
        exit;
    }
    CustomerForms::openForm();
    $profile = $identity['email_verified'] && $validEmail ? $identity
        : array('fullname' => $identity['fullname'], 'email' => $validEmail ? $identity['email'] : '');
    header('Location: ' . CustomerForms::indexViewUrl('signup_view', $profile, array('signup' => '1', 'ui_language' => LANGUAGE)), true, 303);
    exit;
} catch (Exception $error) {
    // HTTP exceptions can contain credentials and authorization codes.
    error_log('Customer external sign-in failed (' . get_class($error) . ')');
    if ($profileProvider === null || $error instanceof CustomerOidcLoginRequired) {
        $returnUrl = CustomerForms::$portal . 'index?oidc_error=1';
    } elseif (has_rights(ACX_ACCESS)) {
        $provider = is_string($profileProvider) && array_key_exists($profileProvider, CustomerOidc::PROVIDERS) ? $profileProvider : '1';
        $returnUrl = CustomerOidc::PROFILE_URL . '&oidc_error=' . $provider;
        if ($error instanceof CustomerOidcLinkConflict) {
            $noticeId = uniqid();
            $_SESSION['oidc_link_conflict'][$provider] = array('id' => $noticeId, 'card_id' => $_SESSION['card_id'], 'email' => $error->email);
            $returnUrl .= '&oidc_conflict=' . $noticeId;
        }
    } else {
        $returnUrl = 'index';
    }
    header('Location: ' . $returnUrl, true, 303);
    exit;
}
