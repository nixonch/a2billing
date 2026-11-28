<?php

class CustomerForms
{
    public static $portal;
    public static $portalOrigin;
    public static $origin;
    public static $here;
    public static $onForms;
    public static $localLogin;

    public static function configure($config)
    {
        $portal = isset($config['signup']['urlcustomerinterface']) ? $config['signup']['urlcustomerinterface'] : '';
        $forms = isset($config['signup']['forms_origin']) ? $config['signup']['forms_origin'] : '';
        $local = $forms === ''
            && empty($config['signup']['enable_signup']) && empty($config['oidc']['enabled'])
            && empty($config['webcustomerui']['google_ga4_id']) && empty($config['webcustomerui']['google_cse_id'])
            && empty($config['webcustomerui']['google_adsense_client_id']);
        $scheme = $local ? 'https?' : 'https';
        if (preg_match('~\A(' . $scheme . '://[a-z0-9.-]+(?::[0-9]+)?)(/[^?#\\\\\s]*)?\z~i', $portal, $match)) {
            $defaultPort = stripos($match[1], 'https://') === 0 ? '/:443$/' : '/:80$/';
            self::$portalOrigin = strtolower(preg_replace($defaultPort, '', $match[1]));
            self::$portal = self::$portalOrigin . (isset($match[2]) ? rtrim($match[2], '/') : '') . '/';
        }
        self::$localLogin = $local && self::$portal;
        if (preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]+)?/?\z~i', $forms)) {
            self::$origin = strtolower(preg_replace('/:443$/', '', rtrim($forms, '/')));
        }
        self::$here = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            ? 'https://' . strtolower(preg_replace('/:443$/', '', $_SERVER['HTTP_HOST']))
            : (self::$localLogin ? 'http://' . strtolower(preg_replace('/:80$/', '', $_SERVER['HTTP_HOST'])) : '');
        self::$onForms = self::$origin && self::$here === self::$origin;
    }

    public static function requireOrigins()
    {
        if (!self::$origin || !self::$portal || self::$origin === self::$portalOrigin) {
            http_response_code(503);
            exit('Configure separate HTTPS addresses for the customer portal and its forms.');
        }
    }

    public static function url($route)
    {
        if (self::$localLogin) return self::$portal . $route;
        return self::$origin . substr(self::$portal, strlen(self::$portalOrigin)) . $route;
    }

    public static function deny()
    {
        header('Cache-Control: no-store');
        http_response_code(403);
        exit;
    }

    public static function headers()
    {
        $parent = self::$localLogin ? "'self'" : self::$portalOrigin;
        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';"
            . " img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'"
            . (self::$localLogin ? '' : ' ' . self::$portalOrigin) . "; frame-ancestors " . $parent);
        header('X-Content-Type-Options: nosniff');
    }

    // A mail fragment or pending OIDC registration follows its tab into the forms iframe.
    // Only the fixed continuation flag reaches the portal and its analytics.
    public static function resumeInFrame($route, $fragment = false)
    {
        echo '<script>sessionStorage.setItem("a2b-forms-next",' . json_encode($route)
            . ($fragment ? '+location.hash' : '') . ');location.replace(' . json_encode(self::$portal . 'index?continue=1') . ');</script>';
    }

    // Move the authenticated session through a single-use, server-side PHP session.
    // The browser posts its random handle directly to the portal. Neither host shares a cookie.
    public static function finishLogin()
    {
        $account = $_SESSION;
        $_SESSION = array();
        self::postTicket(array('forms_account' => $account), self::$portal . 'index');
    }

    public static function postTicket($data, $destination)
    {
        session_write_close();
        ini_set('session.use_cookies', '0');
        session_id('');
        if (!session_start()) self::deny();
        $_SESSION = $data;
        $_SESSION['expires'] = time() + 60;
        $ticket = session_id();
        session_write_close();
        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin');
        echo '<!doctype html><meta charset="utf-8"><form method="post" action="'
            . htmlspecialchars($destination, ENT_QUOTES, 'UTF-8') . '"><input type="hidden" name="forms_ticket" value="'
            . htmlspecialchars($ticket, ENT_QUOTES, 'UTF-8') . '"></form><script>document.forms[0].submit();</script>';
        exit;
    }

    // Consume under the PHP session lock, before opening a session on the receiving host.
    public static function takeTicket($ticket, $field)
    {
        if (!isset($_SERVER['HTTP_ORIGIN']) || ($field === 'forms_account' && $_SERVER['HTTP_ORIGIN'] !== self::$origin) || !is_string($ticket)
            || !preg_match('/\A[a-zA-Z0-9,-]{16,128}\z/', $ticket)) self::deny();
        ini_set('session.use_cookies', '0');
        session_id($ticket);
        if (!session_start() || empty($_SESSION[$field]) || $_SESSION['expires'] < time()) self::deny();
        if ($field === 'admin_card_id' && $_SERVER['HTTP_ORIGIN'] !== $_SESSION['admin_origin']) self::deny();
        $value = $_SESSION[$field];
        $_SESSION = array();
        session_write_close();
        session_id('');
        ini_set('session.use_cookies', '1');
        return $value;
    }

    public static function acceptLogin($ticket)
    {
        if (self::$here !== self::$portalOrigin) self::deny();
        $account = self::takeTicket($ticket, 'forms_account');
        session_name('UICSESSION');
        session_set_cookie_params(0, '/', '', true, true);
        if (!session_start() || !session_regenerate_id(true)) self::deny();
        $_SESSION = $account;
        session_write_close();
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: frame-ancestors 'self'; default-src 'none'; script-src 'unsafe-inline'");
        echo '<!doctype html><meta charset="utf-8"><script>if(parent===self){location.replace("userinfo");}'
            . 'else{parent.postMessage("customer-signed-in",' . json_encode(self::$portalOrigin) . ');}</script>';
        exit;
    }
}
