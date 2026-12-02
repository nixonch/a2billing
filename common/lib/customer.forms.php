<?php

class CustomerForms
{
    const INDEX_VIEWS = array('reset_view' => 'reset_grant', 'activation_view' => 'signup_activation', 'signup_view' => 'signup_profile');

    public static $portal;
    public static $portalOrigin;
    public static $here;
    public static $onForms = false;
    public static $handle;
    private static $browser;
    private static $documents;

    public static function configure($config)
    {
        $url = isset($config['signup']['urlcustomerinterface']) ? $config['signup']['urlcustomerinterface'] : '';
        self::$portal = self::$portalOrigin = null;
        if (preg_match('~\A(https?://[a-z0-9.-]+(?::[0-9]+)?)(/[^?#\\\\\s]*)?\z~i', $url, $match)) {
            $port = stripos($match[1], 'https://') === 0 ? '/:443$/' : '/:80$/';
            self::$portalOrigin = strtolower(preg_replace($port, '', $match[1]));
            self::$portal = self::$portalOrigin . (isset($match[2]) ? rtrim($match[2], '/') : '') . '/';
        }
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        self::$here = ($secure ? 'https://' : 'http://') . strtolower(preg_replace(
            $secure ? '/:443$/' : '/:80$/', '', $_SERVER['HTTP_HOST']));
    }

    public static function requirePortal()
    {
        if (!self::$portal) {
            http_response_code(503);
            exit('Configure a valid customer portal URL.');
        }
    }

    public static function deny()
    {
        header('Cache-Control: no-store');
        http_response_code(403);
        exit;
    }

    private static function validHandle($id)
    {
        return is_string($id) && preg_match('/\A[a-zA-Z0-9,-]{16,128}\z/', $id);
    }

    // An opaque document cannot rely on cookies. Its requests use a private PHP
    // session handle, supplied only in a request header or the body of a form.
    private static function detachedSession($id = '', $serverId = false)
    {
        session_write_close();
        ini_set('session.use_cookies', '0');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.use_strict_mode', $serverId ? '0' : '1');
        session_id($id);
        if (!session_start()) self::deny();
    }

    // Bind sign-in tickets to the browser that opened the form. This first-party
    // HttpOnly cookie is never the handle exposed to an individual document.
    public static function browserBinding($create)
    {
        $secure = strpos(self::$portalOrigin, 'https://') === 0;
        $name = $secure ? '__Host-A2BForms' : 'A2BForms';
        if (isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && preg_match('/\A[a-f0-9]{64}\z/', $_COOKIE[$name])) {
            return hash('sha256', $_COOKIE[$name]);
        }
        if (!$create) self::deny();
        $value = bin2hex(a2b_random_bytes(32));
        setcookie($name, $value, 0, '/', '', $secure, true);
        return hash('sha256', $value);
    }

    public static function openForm($handle = null)
    {
        if ($handle !== null && !self::validHandle($handle)) self::deny();
        self::detachedSession($handle === null ? '' : $handle);
        if ($handle === null) {
            $_SESSION['form_browser'] = self::browserBinding(true);
        } elseif (empty($_SESSION['form_browser'])) {
            self::deny();
        }
        self::$handle = session_id();
        self::$browser = $_SESSION['form_browser'];
        // The public handle identifies one document. The unexposed browser session
        // serializes submissions and keeps the existing cooldowns across tabs.
        self::detachedSession('forms-' . self::$browser, true);
        if ($handle === null) {
            $cutoff = time() - (int)ini_get('session.gc_maxlifetime');
            if (isset($_SESSION['documents'])) {
                foreach ($_SESSION['documents'] as $id => $document) {
                    if ($document['seen'] < $cutoff) unset($_SESSION['documents'][$id]);
                }
            }
        } elseif (!isset($_SESSION['documents'][$handle]['data'])) {
            self::deny();
        }
        $_SESSION['documents'][self::$handle]['seen'] = time();
        self::$documents =& $_SESSION['documents'];
        $data =& $_SESSION['documents'][self::$handle]['data'];
        $timers =& $_SESSION['timers'];
        // PHP persists the complete session under its lock. Application handlers
        // see only this document and the public forms' shared rate limits.
        $_SESSION =& $data;
        foreach (array('date_forgot', 'date_signup', 'date_oidc_signup', 'date_mail', 'date_oidc_mail', 'date_activation') as $timer) {
            $_SESSION[$timer] =& $timers[$timer];
        }
        self::$onForms = true;
        $portal = self::$portalOrigin;
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox allow-scripts allow-forms allow-top-navigation-by-user-activation;"
            . " default-src 'none'; script-src $portal 'unsafe-inline'; style-src $portal 'unsafe-inline';"
            . " img-src $portal data:; connect-src $portal; form-action $portal; frame-ancestors $portal; base-uri 'none'");
    }

    // Only display flags and a browser-bound selector may travel through the outer page.
    public static function indexQuery($input)
    {
        $query = array();
        foreach (array('signup', 'forgot', 'oidc_error', 'email_login_error', 'password_reset_success') as $flag) {
            if (isset($input[$flag]) && $input[$flag] === '1') $query[$flag] = '1';
        }
        foreach (self::INDEX_VIEWS as $name => $field) {
            if (isset($input[$name]) && is_string($input[$name]) && preg_match('/\A[a-f0-9]{64}\z/', $input[$name])) {
                $query[$name] = $input[$name];
                break;
            }
        }
        if (isset($input['error']) && is_numeric($input['error']) && $input['error'] >= 5) $query['forgot'] = '1';
        if (isset($input['ui_language'])) $query['ui_language'] = LANGUAGE;
        return $query;
    }

    public static function indexViewUrl($name, $value, $query = array())
    {
        self::$documents[self::$handle][self::INDEX_VIEWS[$name]] = $value;
        $query[$name] = hash('sha256', self::$handle);
        return self::$portal . 'index?' . http_build_query($query);
    }

    public static function takeIndexView($name, $view)
    {
        $field = self::INDEX_VIEWS[$name];
        foreach (self::$documents as $id => $document) {
            if (isset($document[$field]) && hash('sha256', $id) === $view) {
                unset(self::$documents[$id][$field]);
                return $document[$field];
            }
        }
        return false;
    }

    public static function checkRequest($script)
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $formApi = in_array($script, array('index.php', 'userinfo.php', 'signup.php', 'signup_confirmation.php'), true);
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
        $header = isset($_SERVER['HTTP_X_A2B_FORM']);
        $post = isset($_POST['form_session']);
        if ($formApi || in_array($script, array('activate.php', 'fastsignin.php', 'forgotpassword.php', 'oidc.php'), true)) {
            self::requirePortal();
            if (self::$here !== self::$portalOrigin) {
                if ($script === 'index.php' && !$header && !$post && in_array($method, array('GET', 'HEAD'), true)) return;
                self::deny();
            }
        }
        if ($formApi && $method === 'OPTIONS') {
            if ($origin !== 'null') self::deny();
            header('Access-Control-Allow-Origin: null');
            header('Access-Control-Allow-Headers: X-A2B-Form');
            header('Access-Control-Allow-Methods: GET, POST');
            http_response_code(204);
            exit;
        }
        $privateNavigation = $script === 'activate.php'
            || ($script === 'fastsignin.php' && isset($_GET['reset']) && $_GET['reset'] === '1')
            || ($script === 'index.php' && (array_intersect_key(self::INDEX_VIEWS, $_GET + $_POST)
                || isset($_POST['reset_grant'])));
        // Check before consuming a link or opening private results. Origin: null alone also occurs on fetches.
        if ($privateNavigation) {
            $mode = isset($_SERVER['HTTP_SEC_FETCH_MODE']) ? $_SERVER['HTTP_SEC_FETCH_MODE'] : null;
            $dest = isset($_SERVER['HTTP_SEC_FETCH_DEST']) ? $_SERVER['HTTP_SEC_FETCH_DEST'] : null;
            if ((strpos(self::$portalOrigin, 'https://') === 0 && ($mode === null || $dest === null))
                || ($mode !== null && $mode !== 'navigate')
                || ($dest !== null && !in_array($dest, array('document', 'iframe'), true))) self::deny();
        }
        if ($header || $post) {
            if ($origin !== 'null' || ($header && $post)
                || ($header && (!$formApi || !in_array($method, array('GET', 'POST'), true)))
                || ($post && ($method !== 'POST' || !in_array($script, array('index.php', 'fastsignin.php'), true)))) self::deny();
            self::openForm($header ? $_SERVER['HTTP_X_A2B_FORM'] : $_POST['form_session']);
            if ($header) {
                // Only the holder of this form's handle can read its replies.
                // Never grant CORS access to the cookie-authenticated portal.
                header('Access-Control-Allow-Origin: null');
                header('Access-Control-Expose-Headers: X-A2B-Login');
            }
        } elseif (($script === 'index.php' && isset($_GET['form']) && $_GET['form'] === '1')
            || $script === 'fastsignin.php' || $script === 'activate.php') {
            if (!in_array($method, array('GET', 'HEAD'), true)) self::deny();
            self::openForm();
        }
        if (self::$onForms && (isset($_GET['cssname']) || isset($_POST['cssname']) || isset($_GET['logout']))) self::deny();
    }

    private static function newTicket($data)
    {
        self::detachedSession();
        $_SESSION = $data;
        $_SESSION['expires'] = time() + 60;
        $ticket = session_id();
        session_write_close();
        return $ticket;
    }

    public static function submit($destination, $fields, $topLevelUrl = null)
    {
        header('Cache-Control: no-store');
        echo '<!doctype html><meta charset="utf-8"><form method="post" action="'
            . htmlspecialchars($destination, ENT_QUOTES, 'UTF-8') . '">';
        foreach ($fields as $name => $value) {
            echo '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
        }
        echo '</form><script>';
        if ($topLevelUrl !== null) echo 'if (self === parent) location.replace(' . json_encode($topLevelUrl, JSON_HEX_TAG) . '); else ';
        echo 'document.forms[0].submit();</script>';
        exit;
    }

    public static function postTicket($data, $destination)
    {
        header('Referrer-Policy: strict-origin');
        self::submit($destination, array('forms_ticket' => self::newTicket($data)));
    }

    public static function loginTicket()
    {
        $account = $_SESSION;
        $_SESSION = array();
        return self::newTicket(array('forms_account' => $account, 'ticket_browser' => self::$browser));
    }

    /**
     * Issue a one-time ticket bound to the browser that submitted the reset form.
     *
     * @param int|string $cardId ID of the card confirmed by the password update.
     * @return string Opaque ticket for the portal.
     */
    public static function passwordResetTicket($cardId)
    {
        return self::newTicket(array('reset_card_id' => $cardId, 'ticket_browser' => self::$browser));
    }

    public static function takeTicket($ticket, $field)
    {
        if (!self::validHandle($ticket) || !isset($_SERVER['HTTP_ORIGIN'])) self::deny();
        self::detachedSession($ticket);
        if (empty($_SESSION[$field]) || $_SESSION['expires'] < time()) self::deny();
        if ($field === 'admin_card_id') {
            if ($_SERVER['HTTP_ORIGIN'] !== $_SESSION['admin_origin']) self::deny();
        } elseif ($_SERVER['HTTP_ORIGIN'] !== self::$portalOrigin || !isset($_SESSION['ticket_browser'])
            || !hash_equals($_SESSION['ticket_browser'], self::browserBinding(false))) self::deny();
        $value = $_SESSION[$field];
        $_SESSION = array();
        session_write_close();
        session_id('');
        ini_set('session.use_cookies', '1');
        return $value;
    }

    public static function portalSession()
    {
        session_name('UICSESSION');
        session_set_cookie_params(0, '/', '', strpos(self::$portalOrigin, 'https://') === 0, true);
        ini_set('session.use_strict_mode', '1');
        if (!session_start()) self::deny();
    }

    /**
     * Redeem a form ticket on the portal. A reset ticket ends the session only for the updated card.
     *
     * @param string $name POST field containing the ticket, either forms_ticket or reset_ticket.
     * @return never Ends the request after sending a handoff, result or error response.
     */
    public static function acceptPortalTicket($name)
    {
        $ticket = $_POST[$name];
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !self::validHandle($ticket)) self::deny();
        header('Cache-Control: no-store');
        header("Content-Security-Policy: frame-ancestors 'self'; default-src 'none'; script-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");
        if (!isset($_GET['complete'])) {
            // Commit a portal document before redeeming the ticket. SameSite
            // cookies can be absent from the original POST by the opaque form.
            if (!isset($_SERVER['HTTP_ORIGIN']) || $_SERVER['HTTP_ORIGIN'] !== 'null') self::deny();
            header('Referrer-Policy: strict-origin');
            self::submit(self::$portal . 'index?complete=1', array($name => $ticket));
        }
        header('Referrer-Policy: no-referrer');
        if ($name === 'reset_ticket') {
            $cardId = self::takeTicket($ticket, 'reset_card_id');
            if (isset($_COOKIE['UICSESSION']) && self::validHandle($_COOKIE['UICSESSION'])) {
                // PHP does not reload the cookie after switching from the detached ticket.
                session_id($_COOKIE['UICSESSION']);
                self::portalSession();
                if (isset($_SESSION['card_id']) && (string)$_SESSION['card_id'] === (string)$cardId) {
                    if (!session_destroy()) self::deny();
                }
            }
            header('Location: index?form=1&password_reset_success=1', true, 303);
            exit;
        }
        $account = self::takeTicket($ticket, 'forms_account');
        self::portalSession();
        if (!session_regenerate_id(true)) self::deny();
        $_SESSION = $account;
        session_write_close();
        echo '<!doctype html><meta charset="utf-8"><script>if(parent===self){location.replace("userinfo");}'
            . 'else{parent.postMessage("customer-signed-in",' . json_encode(self::$portalOrigin) . ');}</script>';
        exit;
    }
}
