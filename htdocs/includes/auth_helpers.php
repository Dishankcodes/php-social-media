<?php
/**
 * inc_auth_helpers.php — helpers shared by the auth pages
 * (auth/login.php, auth/register.php, auth/forgot-password.php, auth/complete-profile.php, auth/google-*.php).
 *
 * Brute-force throttling is stored in the `login_attempts` table so it survives
 * cookie clearing. If that table does not exist yet, it falls back to the
 * per-session rate_limit() from app.php so the pages keep working.
 *
 *   CREATE TABLE login_attempts (
 *     id INT AUTO_INCREMENT PRIMARY KEY,
 *     scope VARCHAR(20) NOT NULL,
 *     identifier VARCHAR(190) NOT NULL DEFAULT '',
 *     ip_address VARCHAR(45) NOT NULL,
 *     success TINYINT(1) NOT NULL DEFAULT 0,
 *     created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 *     INDEX idx_scope_ident (scope, identifier, created_at),
 *     INDEX idx_scope_ip (scope, ip_address, created_at)
 *   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 */
require_once __DIR__ . '/app.php';

if (!function_exists('auth_client_ip')) {
    function auth_client_ip(): string
    {
        // Only REMOTE_ADDR is trustworthy; forwarded headers can be spoofed by the client.
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return substr($ip, 0, 45);
    }
}

if (!function_exists('auth_norm_identifier')) {
    function auth_norm_identifier(string $identifier): string
    {
        return mb_substr(mb_strtolower(trim($identifier)), 0, 190);
    }
}

if (!function_exists('auth_too_many_attempts')) {
    /**
     * True when $scope has seen too many recorded attempts for this identifier
     * (e.g. an email) or from this IP within $window seconds.
     */
    function auth_too_many_attempts(string $scope, string $identifier, int $maxPerIdentifier, int $maxPerIp, int $window): bool
    {
        $identifier = auth_norm_identifier($identifier);
        try {
            if (mt_rand(1, 50) === 1) {
                db_query('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
            }
            if ($identifier !== '') {
                $r = db_one(
                    'SELECT COUNT(*) AS c FROM login_attempts WHERE scope = ? AND identifier = ? AND created_at > (NOW() - INTERVAL ? SECOND)',
                    [$scope, $identifier, $window]
                );
                if ($r && (int)$r['c'] >= $maxPerIdentifier) return true;
            }
            $r = db_one(
                'SELECT COUNT(*) AS c FROM login_attempts WHERE scope = ? AND ip_address = ? AND created_at > (NOW() - INTERVAL ? SECOND)',
                [$scope, auth_client_ip(), $window]
            );
            return $r && (int)$r['c'] >= $maxPerIp;
        } catch (mysqli_sql_exception $e) {
            // Table missing: session-based fallback (weaker, but better than nothing).
            $bucket = $_SESSION['rl']['auth_' . $scope] ?? [];
            $now = time();
            $bucket = array_filter($bucket, fn($t) => $t > $now - $window);
            return count($bucket) >= min($maxPerIdentifier, $maxPerIp);
        }
    }
}

if (!function_exists('auth_record_attempt')) {
    function auth_record_attempt(string $scope, string $identifier = ''): void
    {
        try {
            db_query(
                'INSERT INTO login_attempts (scope, identifier, ip_address, created_at) VALUES (?, ?, ?, NOW())',
                [$scope, auth_norm_identifier($identifier), auth_client_ip()]
            );
        } catch (mysqli_sql_exception $e) {
            $_SESSION['rl']['auth_' . $scope][] = time();
        }
    }
}

if (!function_exists('auth_clear_attempts')) {
    function auth_clear_attempts(string $scope, string $identifier): void
    {
        try {
            db_query('DELETE FROM login_attempts WHERE scope = ? AND identifier = ?', [$scope, auth_norm_identifier($identifier)]);
        } catch (mysqli_sql_exception $e) {
            // ignore
        }
        unset($_SESSION['rl']['auth_' . $scope]);
    }
}

if (!function_exists('auth_status_block_message')) {
    /** Returns an error message if the account status forbids logging in, otherwise null. */
    function auth_status_block_message($status): ?string
    {
        $s = strtolower(trim((string)$status));
        if ($s === 'suspended') return 'Your account is suspended, so you cannot log in right now. Use the contact page to ask the site team about it.';
        if (in_array($s, ['blocked', 'banned', 'deleted'], true)) return 'Your account has been blocked, so you cannot log in. Use the contact page to ask the site team about it.';
        return null;
    }
}

if (!function_exists('auth_country_codes')) {
    function auth_country_codes(): array
    {
        return [
            '+91' => '🇮🇳 +91', '+1' => '🇺🇸 +1', '+44' => '🇬🇧 +44', '+971' => '🇦🇪 +971',
            '+61' => '🇦🇺 +61', '+81' => '🇯🇵 +81', '+49' => '🇩🇪 +49', '+33' => '🇫🇷 +33',
        ];
    }
}

if (!function_exists('auth_digits')) {
    function auth_digits(string $s): string
    {
        return preg_replace('/\D+/', '', $s) ?? '';
    }
}

if (!function_exists('auth_take_message')) {
    /** Read + clear a one-time message from either the legacy $_SESSION key or flash(). */
    function auth_take_message(string $key): ?string
    {
        $m = $_SESSION[$key] ?? null;
        unset($_SESSION[$key]);
        $f = flash($key);
        $m = is_string($m) && $m !== '' ? $m : $f;
        return is_string($m) && $m !== '' ? $m : null;
    }
}

if (!function_exists('google_login_enabled')) {
    function google_login_enabled(): bool
    {
        return defined('GOOGLE_CLIENT_ID') && defined('GOOGLE_CLIENT_SECRET')
            && GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
    }
}
