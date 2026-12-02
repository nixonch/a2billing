<?php

require_once __DIR__ . '/customer.permissions.php';

class CustomerEmailLogin
{
    const RESET_GROUP_CONDITION = ' AND id_group IN (SELECT id FROM cc_card_group WHERE (users_perms & ' . ACX_PASSWORD . ') <> 0)';

    public static function portalUrl($baseUrl)
    {
        $url = parse_url($baseUrl);
        if (!$url || !isset($url['scheme'], $url['host'])
            || !in_array(strtolower($url['scheme']), array('http', 'https'), true)
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
            return false;
        }
        return rtrim($baseUrl, '/');
    }

    public static function issue($db, $card, $baseUrl, $reset = false)
    {
        $baseUrl = self::portalUrl($baseUrl);
        if ($baseUrl === false) throw new RuntimeException('Invalid customer interface URL');
        $baseUrl .= '/';
        if (!$card || !in_array($card['status'], array(1, 8))) return $reset ? false : $baseUrl;

        $token = bin2hex(a2b_random_bytes(32));
        $hash = self::digest($token, $card['uipass'], $card['email']);
        $prefix = $reset ? 'password_reset' : 'fastsignin';
        if ($db->Execute('UPDATE cc_card SET ' . $prefix . '_token=?, ' . $prefix . '_expires=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)'
            . ' WHERE id=? AND status IN (1,8) AND BINARY uipass=? AND BINARY email=?' . ($reset ? self::RESET_GROUP_CONDITION : ''),
            array($hash, $card['id'], $card['uipass'], $card['email'])) === false) {
            throw new RuntimeException('Cannot store a sign-in token');
        }
        if ((int)$db->Affected_Rows() !== 1) {
            if ($reset) return false;
            throw new RuntimeException('The account has changed');
        }
        // Fragments are not sent in HTTP requests, access logs or Referer headers.
        return $baseUrl . 'fastsignin' . ($reset ? '?reset=1' : '') . '#' . $card['id'] . '.' . $token;
    }

    public static function consume($db, $value)
    {
        $card = self::read($db, $value, false);
        if (!$card) return false;

        // Only one concurrent request may consume the token, including on MyISAM.
        if ($db->Execute('UPDATE cc_card SET fastsignin_token=NULL, fastsignin_expires=NULL'
            . ' WHERE id=? AND fastsignin_token=? AND fastsignin_expires>UTC_TIMESTAMP() AND status IN (1,8)'
            . ' AND BINARY uipass=? AND BINARY email=?', array($card[3], $card[2], $card[0], $card[1])) === false) {
            throw new RuntimeException('Cannot consume a sign-in token');
        }
        return (int)$db->Affected_Rows() === 1 ? (int)$card[3] : false;
    }

    public static function beginReset($db, $value)
    {
        $card = self::read($db, $value, true);
        if (!$card) return false;
        // Consume the emailed token by exchanging it for a form-only grant.
        $grant = bin2hex(a2b_random_bytes(32));
        if ($db->Execute('UPDATE cc_card SET password_reset_token=? WHERE id=? AND password_reset_token=?'
            . ' AND password_reset_expires>UTC_TIMESTAMP() AND status IN (1,8) AND BINARY uipass=? AND BINARY email=?' . self::RESET_GROUP_CONDITION,
            array(self::digest($grant, $card[0], $card[1]), $card[3], $card[2], $card[0], $card[1])) === false) {
            throw new RuntimeException('Cannot consume a password reset token');
        }
        return (int)$db->Affected_Rows() === 1 ? $card[3] . '.' . $grant : false;
    }

    public static function resetEmail($db, $grant)
    {
        $card = self::read($db, $grant, true);
        return $card ? $card[1] : false;
    }

    /**
     * Save the new password and consume the reset grant in the same update.
     *
     * @param ADOConnection $db Customer database connection.
     * @param string $grant Reset grant submitted by the form.
     * @param string $password New password validated by the form.
     * @param int|string|null $cardId Receives the updated card ID on success.
     * @return bool Whether the grant was accepted and the password saved.
     * @throws RuntimeException If the grant cannot be read or the password cannot be saved.
     * @throws ADODB_Exception If a query fails with ADOdb exception handling enabled.
     */
    public static function savePassword($db, $grant, $password, &$cardId = null)
    {
        $card = self::read($db, $grant, true);
        if (!$card) return false;
        // Active cards no longer need pending OIDC signup data. Keep the consumed grant's
        // digest as a marker for manual OIDC changes, even when the password is reused.
        if ($db->Execute('UPDATE cc_card SET uipass=?, oidc_signup=?, password_reset_token=NULL, password_reset_expires=NULL,'
            . ' fastsignin_token=NULL, fastsignin_expires=NULL WHERE id=? AND password_reset_token=?'
            . ' AND password_reset_expires>UTC_TIMESTAMP() AND status IN (1,8) AND BINARY uipass=? AND BINARY email=?' . self::RESET_GROUP_CONDITION,
            array($password, 'reset.' . $card[2], $card[3], $card[2], $card[0], $card[1])) === false) {
            throw new RuntimeException('Cannot save the new password');
        }
        if ((int)$db->Affected_Rows() !== 1) return false;
        $cardId = $card[3];
        return true;
    }

    private static function read($db, $value, $reset)
    {
        if (!is_string($value) || !preg_match('/\A([1-9][0-9]*)\.([a-f0-9]{64})\z/', $value, $parts)) return false;
        $prefix = $reset ? 'password_reset' : 'fastsignin';
        $res = $db->Execute('SELECT uipass, email, ' . $prefix . '_token, id FROM cc_card'
            . ' WHERE id=? AND status IN (1,8) AND ' . $prefix . '_expires>UTC_TIMESTAMP()'
            . ($reset ? self::RESET_GROUP_CONDITION : ''), array($parts[1]));
        if ($res === false) throw new RuntimeException('Cannot read an email token');
        $card = $res->fetchRow();
        return $card && $card[2] && hash_equals($card[2], self::digest($parts[2], $card[0], $card[1])) ? $card : false;
    }

    private static function digest($token, $password, $email)
    {
        return hash_hmac('sha256', $token, $password . "\0" . $email);
    }
}
