<?php

class CustomerOidcLinkConflict extends RuntimeException
{
    public $email;

    public function __construct($email)
    {
        parent::__construct('External account is already linked to another customer');
        $this->email = $email;
    }
}

// Customer authentication only. Telephony credentials remain in cc_card.
class CustomerOidc
{
    const PROFILE_URL = 'A2B_entity_card?atmenu=password&form_action=ask-edit&stitle=Personal+Information';
    const PROVIDERS = array('google' => 'Google', 'apple' => 'Apple', 'microsoft' => 'Microsoft');

    // Tenant shared by all personal Microsoft accounts.
    // https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference#payload-claims
    const MICROSOFT_PERSONAL_TENANT_ID = '9188040d-6c67-4c5b-b112-36a304b66dad';

    private $config;
    private $http;

    public function __construct($config, $http = null)
    {
        $this->config = $config;
        $this->http = $http === null ? new \GuzzleHttp\Client(array(
            'timeout' => 15, 'connect_timeout' => 5, 'allow_redirects' => false
        )) : $http;
    }

    public static function enabled($config, $provider = null)
    {
        if (!isset($config['oidc']['enabled']) || $config['oidc']['enabled'] !== '1') return false;
        if ($provider === null) return true;
        return isset($config[$provider]) && (!isset($config[$provider]['enabled']) || $config[$provider]['enabled'] === '1');
    }

    public function providers()
    {
        $available = array();
        if (empty($this->config['oidc']['redirect_uri'])) return $available;
        foreach (self::PROVIDERS as $id => $label) {
            if (!self::enabled($this->config, $id)) continue;
            $required = $id === 'apple' ? array('client_id', 'team_id', 'key_id', 'key_file') : array('client_id', 'client_secret');
            foreach ($required as $field) {
                if (empty($this->config[$id][$field])) continue 2;
            }
            $available[$id] = $label;
        }
        return $available;
    }

    private function provider($name)
    {
        $available = $this->providers();
        if (!is_string($name) || !isset($available[$name])) throw new RuntimeException('Provider is not configured');
        $redirect = $this->config['oidc']['redirect_uri'];
        if (stripos($redirect, 'https://') !== 0) throw new RuntimeException('OIDC requires HTTPS');
        $endpoints = array(
            'google' => array('https://accounts.google.com/o/oauth2/v2/auth', 'https://oauth2.googleapis.com/token', 'https://www.googleapis.com/oauth2/v3/certs'),
            'apple' => array('https://appleid.apple.com/auth/authorize', 'https://appleid.apple.com/auth/token', 'https://appleid.apple.com/auth/keys'),
            'microsoft' => array('https://login.microsoftonline.com/common/oauth2/v2.0/authorize', 'https://login.microsoftonline.com/common/oauth2/v2.0/token', 'https://login.microsoftonline.com/common/discovery/v2.0/keys')
        );
        return $endpoints[$name];
    }

    public static function random()
    {
        $bytes = openssl_random_pseudo_bytes(32, $strong);
        if ($bytes === false || !$strong) throw new RuntimeException('Secure random generator failed');
        return bin2hex($bytes);
    }

    public static function csrf()
    {
        if (empty($_SESSION['oidc_csrf'])) $_SESSION['oidc_csrf'] = self::random();
        return $_SESSION['oidc_csrf'];
    }

    public static function checkCsrf($value)
    {
        if (!is_string($value) || !hash_equals(self::csrf(), $value)) {
            throw new RuntimeException('Invalid form token');
        }
    }

    private static function profileSessionProof()
    {
        // A password change in this same session also updates pr_password.
        $resetMarker = isset($_SESSION['oidc_reset_marker']) ? $_SESSION['oidc_reset_marker'] : '';
        return hash_hmac('sha256', $resetMarker, $_SESSION['pr_password']);
    }

    public function start($name, $cardId = 0)
    {
        $endpoints = $this->provider($name);
        $transaction = array('provider' => $name, 'state' => self::random(), 'nonce' => self::random(),
            'verifier' => self::random(), 'created' => time(), 'card_id' => (int)$cardId);
        if ($cardId) $transaction['profile_session'] = self::profileSessionProof();
        $_SESSION['oidc_transaction'] = $transaction;
        unset($_SESSION['oidc_pending']);
        $query = array('client_id' => $this->config[$name]['client_id'],
            'redirect_uri' => $this->config['oidc']['redirect_uri'], 'response_type' => 'code',
            'scope' => $name === 'apple' ? 'name email' : 'openid email profile',
            'state' => $transaction['state'], 'nonce' => $transaction['nonce']);
        if ($name === 'apple') {
            $query['response_mode'] = 'form_post';
        } else {
            $query['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256', $transaction['verifier'], true)), '+/', '-_'), '=');
            $query['code_challenge_method'] = 'S256';
        }
        return $endpoints[0] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function finish($input, &$profileProvider = null)
    {
        $transaction = isset($_SESSION['oidc_transaction']) ? $_SESSION['oidc_transaction'] : null;
        if (!$transaction || !isset($input['state']) || !is_string($input['state']) ||
            !hash_equals($transaction['state'], $input['state'])) {
            throw new RuntimeException('Invalid or expired OIDC callback');
        }
        unset($_SESSION['oidc_transaction']); // Consume the matching attempt before exchanging its code.
        // A cancellation or expiry should return to the page that started this request.
        $profileProvider = $transaction['card_id'] ? $transaction['provider'] : null;
        if ($transaction['card_id'] && (!isset($transaction['profile_session'], $_SESSION['pr_password']) ||
            !hash_equals($transaction['profile_session'], self::profileSessionProof()))) {
            throw new RuntimeException('The account session has changed');
        }
        if (time() - $transaction['created'] > 600 || !isset($input['code']) ||
            !is_string($input['code']) || $input['code'] === '' || isset($input['error'])) {
            throw new RuntimeException('Invalid or expired OIDC callback');
        }
        $name = $transaction['provider'];
        $endpoints = $this->provider($name);
        $fields = array('grant_type' => 'authorization_code', 'code' => $input['code'],
            'client_id' => $this->config[$name]['client_id'],
            'redirect_uri' => $this->config['oidc']['redirect_uri']);
        if ($name === 'apple') {
            $apple = $this->config['apple'];
            $key = file_get_contents($apple['key_file']);
            if ($key === false) throw new RuntimeException('Cannot read Apple signing key');
            $fields['client_secret'] = \Firebase\JWT\JWT::encode(array('iss' => $apple['team_id'],
                'iat' => time(), 'exp' => time() + 300, 'aud' => 'https://appleid.apple.com',
                'sub' => $apple['client_id']), $key, 'ES256', $apple['key_id']);
        } else {
            $fields['client_secret'] = $this->config[$name]['client_secret'];
            $fields['code_verifier'] = $transaction['verifier'];
        }
        $response = $this->http->post($endpoints[1], array('form_params' => $fields));
        $tokens = json_decode((string)$response->getBody(), true);
        if (!isset($tokens['id_token']) || !is_string($tokens['id_token'])) throw new RuntimeException('Missing ID token');
        $response = $this->http->get($endpoints[2]);
        $jwks = json_decode((string)$response->getBody(), true);
        $identity = $this->verify($name, $tokens['id_token'], $jwks, $transaction['nonce']);
        // Apple sends the name separately, and only on the first authorization.
        if ($name === 'apple' && isset($input['user']) && is_string($input['user'])) {
            $user = json_decode($input['user'], true);
            if (isset($user['name']['firstName']) && is_string($user['name']['firstName'])) $identity['firstname'] = $user['name']['firstName'];
            if (isset($user['name']['lastName']) && is_string($user['name']['lastName'])) $identity['lastname'] = $user['name']['lastName'];
            $fullname = trim($identity['firstname'] . ' ' . $identity['lastname']);
            if ($fullname !== '') $identity['fullname'] = $fullname;
        }
        $identity['card_id'] = $transaction['card_id'];
        $identity['created'] = time();
        return $identity;
    }

    public function verify($name, $token, $jwks, $nonce)
    {
        $this->provider($name);
        $keys = array('keys' => array());
        if (!is_array($jwks) || !isset($jwks['keys']) || !is_array($jwks['keys'])) throw new RuntimeException('Invalid signing keys');
        foreach ($jwks['keys'] as $key) {
            if (isset($key['kty']) && $key['kty'] === 'RSA' &&
                (!isset($key['use']) || $key['use'] === 'sig') && (!isset($key['alg']) || $key['alg'] === 'RS256')) {
                $key['alg'] = 'RS256';
                $keys['keys'][] = $key;
            }
        }
        $signingKeys = \Firebase\JWT\JWK::parseKeySet($keys);
        // php-jwt 5.5.1 returns OpenSSL keys without algorithm metadata.
        $firstKey = reset($signingKeys);
        $claims = (array)($firstKey instanceof \Firebase\JWT\Key ?
            \Firebase\JWT\JWT::decode($token, $signingKeys) :
            \Firebase\JWT\JWT::decode($token, $signingKeys, array('RS256')));
        foreach (array('iss', 'sub', 'aud', 'exp', 'iat', 'nonce') as $required) {
            if (!isset($claims[$required])) throw new RuntimeException('Missing ID token claim');
        }
        $clientId = $this->config[$name]['client_id'];
        $audience = is_array($claims['aud']) ? $claims['aud'] : array($claims['aud']);
        if (!in_array($clientId, $audience, true) ||
            (count($audience) > 1 && (!isset($claims['azp']) || $claims['azp'] !== $clientId)) ||
            (isset($claims['azp']) && $claims['azp'] !== $clientId) ||
            !is_string($claims['nonce']) || !hash_equals($nonce, $claims['nonce']) ||
            !is_string($claims['sub']) || $claims['sub'] === '' || strlen($claims['sub']) > 255 ||
            !is_numeric($claims['exp']) || !is_numeric($claims['iat']) || $claims['iat'] > time()) {
            throw new RuntimeException('Invalid ID token claims');
        }
        $issuer = $name === 'apple' ? 'https://appleid.apple.com' : 'https://accounts.google.com';
        if ($name === 'google' && $claims['iss'] === 'accounts.google.com') $claims['iss'] = $issuer;
        if ($name === 'microsoft') {
            if (!isset($claims['tid']) || !is_string($claims['tid']) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD', $claims['tid'])) {
                throw new RuntimeException('Invalid Microsoft tenant');
            }
            $issuer = 'https://login.microsoftonline.com/' . $claims['tid'] . '/v2.0';
            // Microsoft common keys carry their own tenant/issuer restriction.
            $header = json_decode(\Firebase\JWT\JWT::urlsafeB64Decode(explode('.', $token)[0]), true);
            foreach ($keys['keys'] as $key) {
                if (isset($key['kid'], $header['kid']) && $key['kid'] === $header['kid']) {
                    if (!isset($key['issuer']) || !is_string($key['issuer']) ||
                        str_replace('{tenantid}', $claims['tid'], $key['issuer']) !== $issuer) {
                        throw new RuntimeException('Microsoft key issuer mismatch');
                    }
                }
            }
        }
        if ($claims['iss'] !== $issuer) throw new RuntimeException('Invalid ID token issuer');
        if (isset($claims['email']) && is_string($claims['email']) && strlen($claims['email']) > 254) {
            throw new RuntimeException('ID token email is too long');
        }
        $firstname = isset($claims['given_name']) && is_string($claims['given_name']) ? $claims['given_name'] : '';
        $lastname = isset($claims['family_name']) && is_string($claims['family_name']) ? $claims['family_name'] : '';
        $fullname = isset($claims['name']) && is_string($claims['name']) ? trim($claims['name']) : '';
        $emailVerifiedClaim = $name === 'microsoft' ? 'xms_edov' : 'email_verified';
        $email = isset($claims['email']) && is_string($claims['email']) ? $claims['email'] : '';
        $emailVerified = isset($claims[$emailVerifiedClaim]) && in_array($claims[$emailVerifiedClaim], array(true, 'true', 1, '1'), true);
        $domain = strrchr(strtolower($email), '@');
        if ($name === 'google') {
            // Google can retain email_verified for an address hosted by someone else.
            $authoritative = $domain === '@gmail.com' || (isset($claims['hd']) && is_string($claims['hd']) && $claims['hd'] !== '');
        } elseif ($name === 'microsoft') {
            // xms_edov verifies a domain. Only the consumer issuer controls these mailboxes.
            $authoritative = strcasecmp($claims['tid'], self::MICROSOFT_PERSONAL_TENANT_ID) === 0
                && in_array($domain, array('@outlook.com', '@hotmail.com', '@live.com', '@msn.com'), true);
            if ($authoritative && !array_key_exists($emailVerifiedClaim, $claims) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emailVerified = true;
            }
        } else {
            $authoritative = $name === 'apple';
        }
        return array('provider' => $name, 'issuer' => $issuer, 'subject' => $claims['sub'],
            'email' => $email, 'email_verified' => $emailVerified, 'email_verified_for_link' => $emailVerified && $authoritative,
            'firstname' => $firstname, 'lastname' => $lastname,
            'fullname' => $fullname !== '' ? $fullname : trim($firstname . ' ' . $lastname));
    }

    public static function pending($config, $marker, $openForm = false)
    {
        if (empty($_SESSION['oidc_pending']) || time() - $_SESSION['oidc_pending']['created'] > 1200 ||
            !self::enabled($config, $_SESSION['oidc_pending']['provider'])) {
            unset($_SESSION['oidc_pending']);
            return null;
        }
        $key = $openForm ? 'open_id' : 'form_id';
        if (!is_string($marker) || !isset($_SESSION['oidc_pending'][$key]) ||
            !hash_equals($_SESSION['oidc_pending'][$key], $marker)) {
            return null;
        }
        if ($openForm) {
            // Exchange the one-time return URL for a marker sent only in the form.
            $_SESSION['oidc_pending']['form_id'] = self::random();
            unset($_SESSION['oidc_pending']['open_id']);
        }
        return $_SESSION['oidc_pending'];
    }

    public static function findCard($db, $identity)
    {
        $result = $db->Execute('SELECT card_id FROM cc_card_identity WHERE provider=? AND issuer=? AND subject=?',
            array($identity['provider'], $identity['issuer'], $identity['subject']));
        if ($result === false) throw new RuntimeException('Cannot read external identity');
        $row = $result->fetchRow();
        return $row ? (int)$row[0] : 0;
    }

    private static function storedName($identity)
    {
        // Activation links issued before provider names were stored have no fullname.
        return isset($identity['fullname']) ? a2b_truncate_text(trim($identity['fullname']), 255) : '';
    }

    public static function link($db, $identity, $cardId)
    {
        // Bind the UTF-8 bytes directly to the utf8mb4 column on the portal's utf8 connection.
        $result = $db->Execute('INSERT INTO cc_card_identity (provider, issuer, subject, email, fullname, card_id) VALUES (?, ?, ?, ?, BINARY ?, ?)',
            array($identity['provider'], $identity['issuer'], $identity['subject'], $identity['email'], self::storedName($identity), $cardId));
        if ($result !== false) return;
        if ((int)$db->ErrorNo() === 1062) {
            $owner = $db->Execute('SELECT email FROM cc_card_identity WHERE provider=? AND issuer=? AND subject=? AND card_id<>?',
                array($identity['provider'], $identity['issuer'], $identity['subject'], $cardId));
            if ($owner !== false && ($row = $owner->fetchRow())) {
                throw new CustomerOidcLinkConflict($identity['email'] !== '' ? $identity['email'] : $row[0]);
            }
        }
        throw new RuntimeException('Cannot link external identity');
    }

    public static function cardByEmail($db, $identity)
    {
        $email = $identity['email'];
        $matches = $db->Execute("SELECT id, TRIM(email) AS mailbox, username, loginkey, status, id_diller,
            EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id) AS linked
            FROM cc_card WHERE LOWER(TRIM(email))=LOWER(?) LIMIT 2", array($email));
        if ($matches === false) throw new RuntimeException('Cannot look up customer email');
        $card = $matches->fetchRow();
        if (!$card) return false;
        // An externally hosted mailbox can have a case-sensitive local part.
        if ($matches->fetchRow() || strcasecmp($card['mailbox'], $email) !== 0 ||
            (($identity['provider'] === 'apple' || !$identity['email_verified_for_link'])
                && strncmp($card['mailbox'], $email, strrpos($email, '@')) !== 0)) {
            throw new RuntimeException('Cannot identify a unique customer by email');
        }
        $card['pending_signup'] = (int)$card['status'] === 3 && !$card['id_diller'] && $card['loginkey'] !== '' && !$card['linked'];
        return $card;
    }

    public static function linkVerifiedEmail($db, $identity, &$pendingCardId = null)
    {
        $email = $identity['email'];
        if ((!$identity['email_verified_for_link'] && empty($identity['email_verified'])) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 0;
        $card = self::cardByEmail($db, $identity);
        if (!$card) return 0;
        if ($card['pending_signup']) {
            $pendingCardId = (int)$card['id'];
            return 0;
        }
        if (!$identity['email_verified_for_link']) return 0;
        $cardId = (int)$card['id'];
        // Count all matches again at insertion, including inactive cards.
        $result = $db->Execute('INSERT INTO cc_card_identity (provider, issuer, subject, email, fullname, card_id)'
            . ' SELECT ?, ?, ?, ?, BINARY ?, MIN(id) FROM cc_card WHERE LOWER(TRIM(email))=LOWER(?)'
            . ' HAVING COUNT(*)=1 AND MIN(id)=? AND BINARY TRIM(MIN(email))=BINARY ? AND MIN(status) IN (1,8)',
            array($identity['provider'], $identity['issuer'], $identity['subject'], $email, self::storedName($identity), $email, $cardId, $card['mailbox']));
        if ($result === false) {
            // Concurrent sign-ins may have just created this same link.
            if ((int)$db->ErrorNo() !== 1062 || self::findCard($db, $identity) !== $cardId) {
                throw new RuntimeException('Cannot link external identity');
            }
        } elseif ((int)$db->Affected_Rows() !== 1) {
            throw new RuntimeException('Customer is inactive or the email match has changed');
        }
        return $cardId;
    }

    public static function signupData($identity, $cardId, $token)
    {
        $claims = array_intersect_key($identity, array_flip(array('provider', 'issuer', 'subject')));
        $claims['fullname'] = self::storedName($identity);
        $claims['binding'] = self::signupBinding($token, $cardId, $identity['email']);
        return json_encode($claims);
    }

    private static function signupBinding($token, $cardId, $email)
    {
        return hash_hmac('sha256', $cardId . "\0" . $email, $token);
    }

    public static function signupKey($token)
    {
        // loginkey is 40 characters. Keep the bearer token only in the receipt and email.
        return 'oidc.' . substr(hash('sha256', $token), 0, 35);
    }

    private static function legacySignupKey($proof, $email)
    {
        return 'oidc.' . substr(hash('sha256', $proof . "\0" . $email), 0, 35);
    }

    public static function upgradeSignupReceipt($db, $proof, $email)
    {
        // A signup submitted before deployment may still be waiting to send its email.
        list(, $id, $payload) = explode('.', $proof);
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $token = 'oidc.' . $claims['nonce'];
        $claims['email'] = $email;
        $key = self::signupKey($token);
        if (!$db->Execute('UPDATE cc_card SET loginkey=?, oidc_signup=? WHERE id=? AND status=3 AND email=BINARY ? AND loginkey=?',
            array($key, self::signupData($claims, $id, $token), $id, $email, self::legacySignupKey($proof, $email)))) {
            throw new RuntimeException('Cannot save pending registration');
        }
        if (!$db->Affected_Rows() && !$db->GetOne('SELECT id FROM cc_card WHERE id=? AND status=3 AND email=BINARY ? AND loginkey=?',
            array($id, $email, $key))) return false;
        return $token;
    }

    /**
     * Confirm a pending OIDC signup for the card and mailbox bound to its activation proof.
     *
     * Rechecks the card under write locks and reads any requested credentials before linking the
     * identity and changing status. A retry can reuse a matching link left by an interrupted
     * MyISAM write. Successful confirmation rotates the key and clears the pending signup data.
     *
     * @param ADOConnection $db Customer database connection.
     * @param string $proof Opaque OIDC activation token or a legacy proof containing the card ID and encoded claims.
     * @param array $config OIDC and provider settings plus signup.activated, which selects status 1
     *                      (active) when enabled or status 2 (pending administrator approval) when disabled.
     * @param bool $withCredentials Whether to return the card's login details on success.
     * @return int|array|false Card ID by default, or a row with id, email, useralias and uipass when
     *                         credentials are requested. Returns false if the proof, provider or card fails
     *                         validation, the requested credentials are unavailable, or the update matches no row.
     * @throws CustomerOidcLinkConflict If creating the link finds that another card owns the provider identity.
     * @throws RuntimeException If the mailbox match is ambiguous or the registration cannot be looked up,
     *                          locked, linked or updated.
     * @throws ADODB_Exception If a query fails with ADOdb exception handling enabled.
     */
    public static function confirmSignup($db, $proof, $config, $withCredentials = false)
    {
        if (preg_match('/\Aoidc\.[a-f0-9]{64}\z/', $proof)) {
            $result = $db->Execute('SELECT id, email, loginkey, oidc_signup FROM cc_card WHERE status=3 AND loginkey=? LIMIT 2',
                array(self::signupKey($proof)));
            if (!$result) throw new RuntimeException('Cannot look up pending registration');
            if (!($pending = $result->fetchRow()) || $result->fetchRow() || $pending['oidc_signup'] === null) return false;
            $id = (int)$pending['id'];
            $identity = json_decode($pending['oidc_signup'], true);
            if (!isset($identity['binding']) || !hash_equals($identity['binding'], self::signupBinding($proof, $id, $pending['email']))) return false;
        } elseif (preg_match('/\Aoidc\.([1-9][0-9]*)\.([A-Za-z0-9_-]+)\z/', $proof, $parts)) {
            // Verify the digest of a previously emailed proof before reading its claims.
            $id = (int)$parts[1];
            $result = $db->Execute('SELECT email, loginkey FROM cc_card WHERE id=? AND status=3', array($id));
            if (!$result) throw new RuntimeException('Cannot look up pending registration');
            $pending = $result->fetchRow();
            if (!$pending || !hash_equals($pending['loginkey'], self::legacySignupKey($proof, $pending['email']))) return false;
            $identity = json_decode(base64_decode(strtr($parts[2], '-_', '+/')), true);
        } else {
            return false;
        }
        if (!self::enabled($config, $identity['provider'])) return false;
        $identity['email'] = $pending['email'];
        $identity['email_verified_for_link'] = false;
        if (!$db->Execute('LOCK TABLES cc_card WRITE, cc_card_identity WRITE')) throw new RuntimeException('Cannot lock registration');
        try {
            $card = self::cardByEmail($db, $identity);
            if (!$card || (int)$card['id'] !== $id || (int)$card['status'] !== 3 || $card['id_diller']
                || $card['loginkey'] !== $pending['loginkey'] || $card['mailbox'] !== $identity['email']) return false;
            $confirmed = $id;
            if ($withCredentials) {
                $confirmed = $db->GetRow('SELECT id, email, useralias, uipass FROM cc_card WHERE id=?', array($id));
                if (!$confirmed) return false;
            }
            if (!$card['linked']) {
                self::link($db, $identity, $id);
            } elseif (self::findCard($db, $identity) !== $id) {
                return false;
            }
            return self::activateLinkedSignup($db, $id, $config) ? $confirmed : false;
        } finally {
            $db->Execute('UNLOCK TABLES');
        }
    }

    public static function activateLinkedSignup($db, $id, $config)
    {
        // Also finishes an interrupted MyISAM write when the same linked account signs in again.
        if (!$db->Execute("UPDATE cc_card SET status=?, loginkey=?, oidc_signup=NULL WHERE id=? AND status=3 AND id_diller=0
            AND loginkey LIKE 'oidc.%' AND EXISTS (SELECT 1 FROM cc_card_identity WHERE card_id=cc_card.id)",
            array($config['signup']['activated'] ? 1 : 2, MDP_STRING(20), $id))) throw new RuntimeException('Cannot activate registration');
        return $db->Affected_Rows() == 1;
    }

    public static function updateProfile($db, $identity, $cardId)
    {
        // Providers can omit either claim on later authorizations.
        $fullname = self::storedName($identity);
        if ($identity['email'] === '' && $fullname === '') return;
        $result = $db->Execute("UPDATE cc_card_identity SET email=COALESCE(NULLIF(?, ''), email),
            fullname=COALESCE(NULLIF(BINARY ?, ''), fullname) WHERE provider=? AND issuer=? AND subject=? AND card_id=?",
            array($identity['email'], $fullname, $identity['provider'], $identity['issuer'], $identity['subject'], $cardId));
        if ($result === false) throw new RuntimeException('Cannot update external identity');
    }

    public static function validateLocation($db, $country, $timezone)
    {
        if (!is_string($country) || !preg_match('/^[A-Z]{3}$/D', $country) || !is_string($timezone)) {
            throw new RuntimeException('Choose your country and timezone');
        }
        $result = $db->Execute('SELECT countrycode FROM cc_country WHERE countrycode=?', array($country));
        if (!$result || !$result->fetchRow()) throw new RuntimeException('Choose your country');
        $parts = explode(';', $timezone);
        if (count($parts) > 2 || !ctype_digit($parts[0])) throw new RuntimeException('Choose your timezone');
        $result = $db->Execute('SELECT id FROM cc_timezone WHERE id=?', array($parts[0]));
        if (!$result || !$result->fetchRow()) throw new RuntimeException('Choose your timezone');
        if (isset($parts[1]) && $parts[1] !== '' && !in_array($parts[1], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new RuntimeException('Choose your timezone');
        }
    }
}
