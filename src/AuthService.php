<?php
/**
 * Verbose AI - Secure Authentication, Session & Google OAuth Service
 * Features:
 * - Google OAuth 2.0 (Authorization Code Flow & Google Identity Services Token Verification)
 * - Cryptographically signed HMAC-SHA256 session tokens (tamper-proof)
 * - Strict cookie security flags (HttpOnly, Secure, SameSite=Lax)
 * - Brute-force rate limiting by IP (max 5 failed attempts per 10 minutes)
 * - Strong password hashing (BCRYPT with standard cost)
 * - Input validation & strict error handling (zero bypasses)
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Config.php';

class AuthService {
    const COOKIE_NAME = 'verbose_session';
    const OAUTH_STATE_COOKIE = 'verbose_oauth_state';
    const SESSION_LIFETIME = 2592000; // 30 days
    const MAX_FAILED_ATTEMPTS = 5;
    const LOCKOUT_WINDOW = 600; // 10 minutes

    /**
     * Ensure database schema includes all necessary fields for local and OAuth auth
     */
    public static function ensureSchema(): void {
        static $ensured = false;
        if ($ensured) return;
        $pdo = Database::getConnection();
        if (!$pdo) return;

        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id SERIAL PRIMARY KEY,
                    email VARCHAR(255) UNIQUE NOT NULL,
                    password_hash VARCHAR(255),
                    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                    google_id VARCHAR(255),
                    name VARCHAR(255),
                    avatar_url TEXT,
                    auth_provider VARCHAR(50) DEFAULT 'local',
                    is_unlimited BOOLEAN DEFAULT false,
                    quota_credits_total INT DEFAULT 1000,
                    quota_credits_used INT DEFAULT 0,
                    selected_tier VARCHAR(20) DEFAULT 'medium'
                );
                ALTER TABLE users ALTER COLUMN password_hash DROP NOT NULL;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS google_id VARCHAR(255);
                ALTER TABLE users ADD COLUMN IF NOT EXISTS name VARCHAR(255);
                ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar_url TEXT;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_provider VARCHAR(50) DEFAULT 'local';
                ALTER TABLE users ADD COLUMN IF NOT EXISTS is_unlimited BOOLEAN DEFAULT false;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS quota_credits_total INT DEFAULT 1000;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS quota_credits_used INT DEFAULT 0;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS selected_tier VARCHAR(20) DEFAULT 'medium';
                ALTER TABLE users ADD COLUMN IF NOT EXISTS is_premium BOOLEAN DEFAULT false;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS premium_expires_at TIMESTAMP WITH TIME ZONE;
                ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(50);
                CREATE UNIQUE INDEX IF NOT EXISTS idx_users_google_id ON users(google_id) WHERE google_id IS NOT NULL;

                CREATE TABLE IF NOT EXISTS telebirr_receipts (
                    id SERIAL PRIMARY KEY,
                    transaction_id VARCHAR(100) UNIQUE NOT NULL,
                    amount NUMERIC(10,2) NOT NULL,
                    payer_phone VARCHAR(50),
                    receiver_phone VARCHAR(50),
                    payment_date VARCHAR(100),
                    verified_via VARCHAR(50) DEFAULT 'portal',
                    receipt_image TEXT,
                    raw_details TEXT,
                    user_id INT REFERENCES users(id),
                    user_email VARCHAR(255),
                    status VARCHAR(50) DEFAULT 'claimed',
                    admin_approved_by VARCHAR(255),
                    admin_approved_at TIMESTAMP WITH TIME ZONE,
                    admin_note TEXT,
                    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_telebirr_status ON telebirr_receipts(status);
                CREATE INDEX IF NOT EXISTS idx_telebirr_user_email ON telebirr_receipts(user_email);

                CREATE TABLE IF NOT EXISTS guest_usage (
                    id SERIAL PRIMARY KEY,
                    ip_address VARCHAR(64) NOT NULL,
                    action_type VARCHAR(32) NOT NULL,
                    usage_date DATE NOT NULL DEFAULT CURRENT_DATE,
                    turn_count INT DEFAULT 0,
                    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_guest_usage_ip_date ON guest_usage(ip_address, usage_date);
                CREATE INDEX IF NOT EXISTS idx_guest_usage_action ON guest_usage(action_type);
                ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS verified_via VARCHAR(50) DEFAULT 'portal';
                ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS receipt_image TEXT;
                ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS raw_details TEXT;
                ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS payment_date VARCHAR(100);
                ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS status VARCHAR(50) DEFAULT 'claimed';
                CREATE INDEX IF NOT EXISTS idx_telebirr_tx ON telebirr_receipts(transaction_id);
            ");

            $adminEmails = self::getAdminEmails();
            if (!empty($adminEmails)) {
                $placeholders = implode(',', array_fill(0, count($adminEmails), '?'));
                $stmt = $pdo->prepare("UPDATE users SET is_unlimited = true WHERE LOWER(email) IN ($placeholders)");
                $stmt->execute(array_map('strtolower', $adminEmails));
            }

            $ensured = true;
        } catch (Exception $e) {
            error_log("Schema ensure error: " . $e->getMessage());
        }
    }

    /**
     * Get secret key for HMAC session signing
     */
    private static function getSecret(): string {
        $secret = Config::get('SESSION_SECRET');
        if (!empty($secret)) {
            return $secret;
        }
        $dbUrl = Config::get('DATABASE_URL') ?? 'verbose_fallback_secret_key';
        return hash('sha256', 'verbose_hmac_secret_' . $dbUrl);
    }

    /**
     * Check if Google OAuth is configured
     */
    public static function isGoogleConfigured(): bool {
        $clientId = Config::get('GOOGLE_CLIENT_ID');
        return !empty($clientId);
    }

    /**
     * Get Google Client ID
     */
    public static function getGoogleClientId(): ?string {
        return Config::get('GOOGLE_CLIENT_ID');
    }

    /**
     * Build standard Google OAuth redirect URI
     */
    public static function getGoogleRedirectUri(?string $customUri = null): string {
        if (!empty($customUri)) {
            return $customUri;
        }
        $configured = Config::get('GOOGLE_REDIRECT_URI');
        if (!empty($configured)) {
            return $configured;
        }
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080';
        return "{$scheme}://{$host}/auth/google/callback";
    }

    /**
     * Generate and store CSRF state token for OAuth
     */
    public static function createOAuthState(): string {
        $state = bin2hex(random_bytes(16));
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        if (!headers_sent()) {
            setcookie(self::OAUTH_STATE_COOKIE, $state, [
                'expires' => time() + 900, // 15 minutes
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        $_COOKIE[self::OAUTH_STATE_COOKIE] = $state;
        return $state;
    }

    /**
     * Verify OAuth CSRF state token
     */
    public static function verifyOAuthState(?string $state): bool {
        $saved = $_COOKIE[self::OAUTH_STATE_COOKIE] ?? null;
        if (empty($state) || empty($saved)) {
            return false;
        }
        return hash_equals($saved, $state);
    }

    /**
     * Clear OAuth CSRF state cookie
     */
    public static function clearOAuthState(): void {
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        if (!headers_sent()) {
            setcookie(self::OAUTH_STATE_COOKIE, '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        unset($_COOKIE[self::OAUTH_STATE_COOKIE]);
    }

    /**
     * Generate Google OAuth 2.0 authorization URL
     */
    public static function getGoogleAuthUrl(?string $customRedirectUri = null): string {
        $clientId = Config::get('GOOGLE_CLIENT_ID');
        if (empty($clientId)) {
            return '';
        }
        $redirectUri = self::getGoogleRedirectUri($customRedirectUri);
        $state = self::createOAuthState();

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'state' => $state,
            'prompt' => 'select_account'
        ];

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Handle Google OAuth authorization code callback
     */
    public static function handleGoogleCallback(string $code, string $state, ?string $customRedirectUri = null): array {
        if (!self::verifyOAuthState($state)) {
            self::clearOAuthState();
            return ['success' => false, 'error' => 'Invalid or expired OAuth security token. Please try again.'];
        }
        self::clearOAuthState();

        $clientId = Config::get('GOOGLE_CLIENT_ID');
        $clientSecret = Config::get('GOOGLE_CLIENT_SECRET');
        $redirectUri = self::getGoogleRedirectUri($customRedirectUri);

        if (empty($clientId) || empty($clientSecret)) {
            return ['success' => false, 'error' => 'Google OAuth client is not fully configured (missing Client ID or Client Secret).'];
        }

        // Exchange code for token
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code'
            ])
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        @curl_close($ch);

        if ($curlError || $httpCode !== 200 || empty($response)) {
            error_log("Google OAuth token exchange failed. Code: {$httpCode}, Error: {$curlError}, Resp: {$response}");
            return ['success' => false, 'error' => 'Failed to exchange authorization code with Google.'];
        }

        $tokenData = json_decode($response, true);
        if (empty($tokenData['access_token'])) {
            return ['success' => false, 'error' => 'Google token response missing access token.'];
        }

        // Fetch user profile using access token
        $uch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
        curl_setopt_array($uch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $tokenData['access_token'],
                'Accept: application/json'
            ]
        ]);
        $uResponse = curl_exec($uch);
        $uHttpCode = curl_getinfo($uch, CURLINFO_HTTP_CODE);
        @curl_close($uch);

        if ($uHttpCode !== 200 || empty($uResponse)) {
            return ['success' => false, 'error' => 'Failed to retrieve user profile from Google.'];
        }

        $profile = json_decode($uResponse, true);
        if (empty($profile['email'])) {
            return ['success' => false, 'error' => 'Unable to read email from Google profile.'];
        }

        return self::findOrCreateGoogleUser($profile);
    }

    /**
     * Verify Google ID token from Google Identity Services (One Tap / GIS frontend button)
     */
    public static function verifyAndLoginGoogleIdToken(string $credential): array {
        if (empty($credential)) {
            return ['success' => false, 'error' => 'Missing Google credential token.'];
        }

        $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        if ($httpCode !== 200 || empty($response)) {
            return ['success' => false, 'error' => 'Invalid or expired Google credential token.'];
        }

        $tokenInfo = json_decode($response, true);
        if (!$tokenInfo || empty($tokenInfo['email'])) {
            return ['success' => false, 'error' => 'Could not verify Google credential.'];
        }

        // Validate Google client ID if configured
        $configuredClientId = Config::get('GOOGLE_CLIENT_ID');
        if (!empty($configuredClientId) && isset($tokenInfo['aud']) && $tokenInfo['aud'] !== $configuredClientId) {
            return ['success' => false, 'error' => 'Google token audience mismatch.'];
        }

        // Validate issuer
        $iss = $tokenInfo['iss'] ?? '';
        if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
            return ['success' => false, 'error' => 'Untrusted Google token issuer.'];
        }

        return self::findOrCreateGoogleUser($tokenInfo);
    }

    /**
     * Find or create user from Google profile and establish authenticated session
     */
    private static function findOrCreateGoogleUser(array $profile): array {
        self::ensureSchema();

        $email = strtolower(trim($profile['email']));
        $googleId = $profile['sub'] ?? null;
        $name = trim($profile['name'] ?? ($profile['given_name'] ?? ''));
        $avatarUrl = $profile['picture'] ?? null;

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Google profile returned an invalid email.'];
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database service currently unavailable. Please try again.'];
        }

        try {
            // Find existing user by google_id OR email
            $stmt = $pdo->prepare("SELECT id, email, name, avatar_url, google_id, auth_provider FROM users WHERE google_id = ? OR email = ? LIMIT 1");
            $stmt->execute([$googleId, $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                // Update profile info
                $updateStmt = $pdo->prepare("UPDATE users SET 
                    google_id = COALESCE(google_id, ?),
                    name = CASE WHEN (name IS NULL OR name = '') THEN ? ELSE name END,
                    avatar_url = CASE WHEN avatar_url IS NULL THEN ? ELSE avatar_url END,
                    auth_provider = CASE WHEN auth_provider = 'local' AND google_id IS NULL THEN 'both' ELSE COALESCE(auth_provider, 'google') END
                    WHERE id = ? RETURNING id, email, name, avatar_url, auth_provider");
                $updateStmt->execute([$googleId, $name, $avatarUrl, $user['id']]);
                $updatedUser = $updateStmt->fetch(PDO::FETCH_ASSOC);
                if ($updatedUser) {
                    $user = $updatedUser;
                }
            } else {
                // Insert new Google user
                $insertStmt = $pdo->prepare("INSERT INTO users (email, google_id, name, avatar_url, auth_provider) VALUES (?, ?, ?, ?, 'google') RETURNING id, email, name, avatar_url, auth_provider");
                $insertStmt->execute([$email, $googleId, $name, $avatarUrl]);
                $user = $insertStmt->fetch(PDO::FETCH_ASSOC);
            }

            self::clearFailedAttempts();
            self::setSession($email);

            return [
                'success' => true,
                'user' => [
                    'id' => $user['id'] ?? null,
                    'email' => $email,
                    'name' => $user['name'] ?? ($name ?: explode('@', $email)[0]),
                    'avatar_url' => $user['avatar_url'] ?? $avatarUrl,
                    'auth_provider' => $user['auth_provider'] ?? 'google'
                ]
            ];
        } catch (Exception $e) {
            error_log("findOrCreateGoogleUser error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to save user account: ' . $e->getMessage()];
        }
    }

    /**
     * Sign and issue a secure session cookie
     */
    public static function setSession(string $email): string {
        $secret = self::getSecret();
        $payload = [
            'email' => strtolower(trim($email)),
            'iat' => time(),
            'exp' => time() + self::SESSION_LIFETIME,
            'nonce' => bin2hex(random_bytes(16))
        ];
        $payloadEncoded = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $payloadEncoded, $secret);
        $token = $payloadEncoded . '.' . $signature;

        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, $token, [
                'expires' => time() + self::SESSION_LIFETIME,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }

        $_COOKIE[self::COOKIE_NAME] = $token;
        return $token;
    }

    /**
     * Verify and parse signed session token from cookie
     * Returns verified user email or null if invalid / expired / forged
     */
    public static function getCurrentUser(): ?string {
        $cookie = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (empty($cookie) || !is_string($cookie)) {
            return null;
        }

        $parts = explode('.', $cookie);
        if (count($parts) !== 2) {
            return null;
        }

        list($payloadEncoded, $signature) = $parts;
        $secret = self::getSecret();
        $expectedSignature = hash_hmac('sha256', $payloadEncoded, $secret);

        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $json = base64_decode(strtr($payloadEncoded, '-_', '+/'));
        if (!$json) {
            return null;
        }

        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['email']) || empty($data['exp'])) {
            return null;
        }

        if (time() > $data['exp']) {
            self::clearSession();
            return null;
        }

        return $data['email'];
    }

    /**
     * Get list of authorized admin emails from ADMIN_EMAILS environment variable
     */
    public static function getAdminEmails(): array {
        $raw = Config::get('ADMIN_EMAILS');
        if (empty($raw)) {
            return [];
        }
        $emails = array_map('trim', explode(',', strtolower($raw)));
        return array_values(array_filter($emails, function($e) {
            return !empty($e) && filter_var($e, FILTER_VALIDATE_EMAIL);
        }));
    }

    /**
     * Verify if a user email (or current authenticated session) is an authorized admin
     */
    public static function isAdmin(?string $email = null): bool {
        if ($email === null) {
            $email = self::getCurrentUser();
        }
        if (empty($email)) {
            return false;
        }
        $adminEmails = self::getAdminEmails();
        return in_array(strtolower(trim($email)), $adminEmails, true);
    }

    /**
     * Get verified user ID for current authenticated session
     */
    public static function getCurrentUserId(): ?int {
        $profile = self::getCurrentUserProfile();
        return isset($profile['id']) ? (int)$profile['id'] : null;
    }

    /**
     * Get full user profile for current authenticated session
     */
    public static function getCurrentUserProfile(): ?array {
        $email = self::getCurrentUser();
        if (!$email) {
            return null;
        }

        $email = strtolower(trim($email));
        $isAdmin = self::isAdmin($email);

        $pdo = Database::getConnection();
        if (!$pdo) {
            return [
                'email' => $email,
                'name' => explode('@', $email)[0],
                'avatar_url' => null,
                'auth_provider' => 'local',
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'quota_credits_total' => $isAdmin ? 999999 : 1000,
                'quota_credits_used' => 0,
                'credits_remaining' => $isAdmin ? 999999 : 1000,
                'selected_tier' => 'medium'
            ];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, email, name, avatar_url, auth_provider, is_unlimited, is_premium, premium_expires_at, quota_credits_total, quota_credits_used, selected_tier, created_at FROM users WHERE LOWER(email) = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                if (empty($user['name'])) {
                    $user['name'] = explode('@', $email)[0];
                }
                $isUnlimited = $isAdmin || (!empty($user['is_unlimited']));
                $isPremium = $isAdmin || (!empty($user['is_premium']));
                if (!$isAdmin && $isPremium && !empty($user['premium_expires_at'])) {
                    if (strtotime($user['premium_expires_at']) < time()) {
                        $isPremium = false;
                        $pdo->prepare("UPDATE users SET is_premium = false WHERE id = ?")->execute([$user['id']]);
                    }
                }
                $total = intval($user['quota_credits_total'] ?? ($isPremium ? 50000 : 1000));
                $used = intval($user['quota_credits_used'] ?? 0);
                $user['is_unlimited'] = $isUnlimited;
                $user['is_premium'] = $isPremium;
                $user['quota_credits_total'] = $isUnlimited ? 999999 : $total;
                $user['quota_credits_used'] = $isUnlimited ? 0 : $used;
                $user['credits_remaining'] = $isUnlimited ? 999999 : max(0, $total - $used);
                $user['selected_tier'] = (!empty($user['selected_tier']) && in_array($user['selected_tier'], ['pro', 'medium', 'light'])) ? $user['selected_tier'] : 'medium';
                return $user;
            }
        } catch (Exception $e) {
            error_log("getCurrentUserProfile error: " . $e->getMessage());
        }

        return [
            'email' => $email,
            'name' => explode('@', $email)[0],
            'avatar_url' => null,
            'auth_provider' => 'local',
            'is_unlimited' => $isAdmin,
            'is_premium' => $isAdmin,
            'quota_credits_total' => $isAdmin ? 999999 : 1000,
            'quota_credits_used' => 0,
            'credits_remaining' => $isAdmin ? 999999 : 1000,
            'selected_tier' => 'medium'
        ];
    }

    /**
     * Get usage quota status for current session or specified user
     */
    public static function getQuotaStatus(?string $email = null): array {
        self::ensureSchema();
        if ($email === null) {
            $email = self::getCurrentUser();
        }
        $tierCosts = ['pro' => 25, 'medium' => 5, 'light' => 1];
        if (!$email) {
            return [
                'authenticated' => false,
                'email' => null,
                'is_unlimited' => false,
                'is_premium' => false,
                'credits_total' => 1000,
                'credits_used' => 0,
                'credits_remaining' => 1000,
                'selected_tier' => 'medium',
                'tier_costs' => $tierCosts
            ];
        }

        $email = strtolower(trim($email));
        $isAdmin = self::isAdmin($email);

        $pdo = Database::getConnection();
        if (!$pdo) {
            return [
                'authenticated' => true,
                'email' => $email,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'credits_total' => $isAdmin ? 999999 : 1000,
                'credits_used' => 0,
                'credits_remaining' => $isAdmin ? 999999 : 1000,
                'selected_tier' => 'medium',
                'tier_costs' => $tierCosts
            ];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, email, is_unlimited, is_premium, premium_expires_at, quota_credits_total, quota_credits_used, selected_tier FROM users WHERE LOWER(email) = ?");
            $stmt->execute([$email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $isUnlimited = $isAdmin || (!empty($row['is_unlimited']));
            $isPremium = $isAdmin || (!empty($row['is_premium']));
            if (!$isAdmin && $isPremium && !empty($row['premium_expires_at'])) {
                if (strtotime($row['premium_expires_at']) < time()) {
                    $isPremium = false;
                    $pdo->prepare("UPDATE users SET is_premium = false WHERE id = ?")->execute([$row['id']]);
                }
            }
            $total = intval($row['quota_credits_total'] ?? ($isPremium ? 50000 : 1000));
            $used = intval($row['quota_credits_used'] ?? 0);
            $selectedTier = $row['selected_tier'] ?? 'medium';
            if (!in_array($selectedTier, ['pro', 'medium', 'light'])) {
                $selectedTier = 'medium';
            }

            return [
                'authenticated' => true,
                'email' => $email,
                'is_unlimited' => $isUnlimited,
                'is_premium' => $isPremium,
                'credits_total' => $isUnlimited ? 999999 : $total,
                'credits_used' => $isUnlimited ? 0 : $used,
                'credits_remaining' => $isUnlimited ? 999999 : max(0, $total - $used),
                'selected_tier' => $selectedTier,
                'tier_costs' => $tierCosts
            ];
        } catch (Exception $e) {
            return [
                'authenticated' => true,
                'email' => $email,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'credits_total' => $isAdmin ? 999999 : 1000,
                'credits_used' => 0,
                'credits_remaining' => $isAdmin ? 999999 : 1000,
                'selected_tier' => 'medium',
                'tier_costs' => $tierCosts
            ];
        }
    }

    /**
     * Deduct usage credits for an AI turn across a specific tier cluster
     */
    /**
     * Check if user is eligible to start a turn (pre-flight check).
     * Does NOT deduct credits upfront since usage is strictly output-metered!
     */
    public static function checkTurnAllowed(?string $email, string $tier): array {
        self::ensureSchema();
        if ($email === null) {
            $email = self::getCurrentUser();
        }
        $tier = strtolower(trim($tier));

        if (!$email) {
            return [
                'allowed' => true,
                'is_unlimited' => false,
                'is_premium' => false,
                'tier' => $tier,
                'credits_remaining' => 1000
            ];
        }

        $email = strtolower(trim($email));
        $isAdmin = self::isAdmin($email);

        $pdo = Database::getConnection();
        if (!$pdo) {
            return [
                'allowed' => true,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'tier' => $tier,
                'credits_remaining' => 999999
            ];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, is_unlimited, is_premium, quota_credits_total, quota_credits_used FROM users WHERE LOWER(email) = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $isUnlimited = $isAdmin || (!empty($user['is_unlimited']));
            $isPremium = $isAdmin || (!empty($user['is_premium']));

            if ($isUnlimited) {
                return [
                    'allowed' => true,
                    'is_unlimited' => true,
                    'is_premium' => true,
                    'tier' => $tier,
                    'credits_remaining' => 999999,
                    'message' => '∞ Unlimited Developer Access'
                ];
            }

            $total = intval($user['quota_credits_total'] ?? ($isPremium ? 50000 : 1000));
            $used = intval($user['quota_credits_used'] ?? 0);
            $remaining = max(0, $total - $used);

            if ($remaining <= 0) {
                return [
                    'allowed' => false,
                    'is_unlimited' => false,
                    'is_premium' => $isPremium,
                    'tier' => $tier,
                    'credits_remaining' => 0,
                    'error' => "Output limit reached ({$total} output credits depleted). Upgrade to Verbose Premium or contact support for higher limits."
                ];
            }

            return [
                'allowed' => true,
                'is_unlimited' => false,
                'is_premium' => $isPremium,
                'tier' => $tier,
                'credits_remaining' => $remaining
            ];
        } catch (Exception $e) {
            return [
                'allowed' => true,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'tier' => $tier,
                'credits_remaining' => 999
            ];
        }
    }

    /**
     * Daily guest usage limit by IP address
     */
    const GUEST_DAILY_LIMIT = 10;

    /**
     * Check if guest IP is within daily usage limit for a given action type.
     * Covers: query, scan_image, analyze_photo
     */
    public static function checkGuestAllowed(string $ip, string $actionType): array {
        $allowedActions = ['query', 'scan_image', 'analyze_photo'];
        if (!in_array($actionType, $allowedActions, true)) {
            return ['allowed' => true, 'remaining' => self::GUEST_DAILY_LIMIT];
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['allowed' => true, 'remaining' => self::GUEST_DAILY_LIMIT];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT turn_count FROM guest_usage
                WHERE ip_address = ? AND action_type = ? AND usage_date = CURRENT_DATE
                LIMIT 1
            ");
            $stmt->execute([$ip, $actionType]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $used = intval($row['turn_count'] ?? 0);
            $remaining = max(0, self::GUEST_DAILY_LIMIT - $used);

            $limit = self::GUEST_DAILY_LIMIT;
            if ($used >= $limit) {
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'error' => 'Daily guest limit (' . $used . '/' . $limit . ') reached for ' . $actionType . '. Please sign in to continue.'
                ];
            }

            return ['allowed' => true, 'remaining' => $remaining];
        } catch (Exception $e) {
            error_log("checkGuestAllowed error: " . $e->getMessage());
            return ['allowed' => true, 'remaining' => self::GUEST_DAILY_LIMIT];
        }
    }

    /**
     * Increment guest usage counter for IP + action + date
     */
    public static function incrementGuestUsage(string $ip, string $actionType): void {
        $allowedActions = ['query', 'scan_image', 'analyze_photo'];
        if (!in_array($actionType, $allowedActions, true)) {
            return;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO guest_usage (ip_address, action_type, usage_date, turn_count)
                VALUES (?, ?, CURRENT_DATE, 1)
                ON CONFLICT (ip_address, action_type, usage_date)
                DO UPDATE SET turn_count = guest_usage.turn_count + 1, updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([$ip, $actionType]);

            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("incrementGuestUsage error: " . $e->getMessage());
        }
    }

    /**
     * Backward-compatible alias for pre-flight check
     */
    public static function deductCredits(?string $email, string $tier): array {
        return self::checkTurnAllowed($email, $tier);
    }

    /**
     * Deduct usage credits strictly based on actual generated output (output tokens / answer length)
     */
    public static function deductOutputCredits(?string $email, int $tokensOut, string $answer = '', string $tier = 'medium'): array {
        self::ensureSchema();
        if ($email === null) {
            $email = self::getCurrentUser();
        }

        // Calculate credit cost strictly based on output
        // If tokens_out provided, use it; otherwise compute from character length (~4 chars/token)
        $outputTokens = $tokensOut > 0 ? $tokensOut : (int)ceil(mb_strlen($answer, 'UTF-8') / 4);
        $cost = max(1, $outputTokens);

        if (!$email) {
            return [
                'allowed' => true,
                'is_unlimited' => false,
                'is_premium' => false,
                'cost' => $cost,
                'tokens_out' => $outputTokens,
                'credits_remaining' => max(0, 1000 - $cost)
            ];
        }

        $email = strtolower(trim($email));
        $isAdmin = self::isAdmin($email);

        $pdo = Database::getConnection();
        if (!$pdo) {
            return [
                'allowed' => true,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'cost' => $cost,
                'tokens_out' => $outputTokens,
                'credits_remaining' => 999999
            ];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, is_unlimited, is_premium, quota_credits_total, quota_credits_used FROM users WHERE LOWER(email) = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $isUnlimited = $isAdmin || (!empty($user['is_unlimited']));
            $isPremium = $isAdmin || (!empty($user['is_premium']));

            if ($isUnlimited) {
                return [
                    'allowed' => true,
                    'is_unlimited' => true,
                    'is_premium' => true,
                    'cost' => 0,
                    'tokens_out' => $outputTokens,
                    'credits_remaining' => 999999
                ];
            }

            $total = intval($user['quota_credits_total'] ?? ($isPremium ? 50000 : 1000));
            $used = intval($user['quota_credits_used'] ?? 0);
            $newUsed = $used + $cost;

            $upStmt = $pdo->prepare("UPDATE users SET quota_credits_used = ? WHERE id = ?");
            $upStmt->execute([$newUsed, $user['id']]);

            return [
                'allowed' => true,
                'is_unlimited' => false,
                'is_premium' => $isPremium,
                'cost' => $cost,
                'tokens_out' => $outputTokens,
                'credits_remaining' => max(0, $total - $newUsed)
            ];
        } catch (Exception $e) {
            return [
                'allowed' => true,
                'is_unlimited' => $isAdmin,
                'is_premium' => $isAdmin,
                'cost' => $cost,
                'tokens_out' => $outputTokens,
                'credits_remaining' => 999
            ];
        }
    }

    /**
     * Persist user's selected model tier cluster (pro, medium, light)
     */
    public static function setUserTier(?string $email, string $tier): bool {
        self::ensureSchema();
        if ($email === null) {
            $email = self::getCurrentUser();
        }
        if (!$email) return false;
        $tier = strtolower(trim($tier));
        if (!in_array($tier, ['pro', 'medium', 'light'])) return false;

        $pdo = Database::getConnection();
        if (!$pdo) return false;

        try {
            $stmt = $pdo->prepare("UPDATE users SET selected_tier = ? WHERE LOWER(email) = ?");
            return $stmt->execute([$tier, strtolower(trim($email))]);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Invalidate session and expire cookie
     */
    public static function clearSession(): void {
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, '', [
                'expires' => time() - 86400,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    /**
     * Client IP address extraction
     */
    public static function getClientIp(): string {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Check if client IP is currently rate-limited
     */
    public static function isRateLimited(): bool {
        $ip = self::getClientIp();
        $cacheFile = sys_get_temp_dir() . '/verbose_ratelimit_' . md5($ip) . '.json';
        if (!file_exists($cacheFile)) {
            return false;
        }
        $data = json_decode(@file_get_contents($cacheFile), true);
        if (!$data || !is_array($data)) {
            return false;
        }
        if (time() - ($data['last_attempt'] ?? 0) > self::LOCKOUT_WINDOW) {
            @unlink($cacheFile);
            return false;
        }
        return ($data['failures'] ?? 0) >= self::MAX_FAILED_ATTEMPTS;
    }

    /**
     * Record a failed authentication attempt
     */
    public static function recordFailedAttempt(): void {
        $ip = self::getClientIp();
        $cacheFile = sys_get_temp_dir() . '/verbose_ratelimit_' . md5($ip) . '.json';
        $data = ['failures' => 0, 'last_attempt' => time()];
        if (file_exists($cacheFile)) {
            $existing = json_decode(@file_get_contents($cacheFile), true);
            if (is_array($existing) && (time() - ($existing['last_attempt'] ?? 0)) < self::LOCKOUT_WINDOW) {
                $data['failures'] = ($existing['failures'] ?? 0);
            }
        }
        $data['failures']++;
        $data['last_attempt'] = time();
        @file_put_contents($cacheFile, json_encode($data));
    }

    /**
     * Clear failed attempts on successful login
     */
    public static function clearFailedAttempts(): void {
        $ip = self::getClientIp();
        $cacheFile = sys_get_temp_dir() . '/verbose_ratelimit_' . md5($ip) . '.json';
        if (file_exists($cacheFile)) {
            @unlink($cacheFile);
        }
    }

    /**
     * Authenticate or register a user safely with email/password
     */
    public static function handleAuth(string $email, string $password, string $mode = 'signin'): array {
        self::ensureSchema();

        $email = strtolower(trim($email));
        $password = (string)$password;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Please enter a valid email address.'];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'error' => 'Password must be at least 8 characters long.'];
        }

        if (self::isRateLimited()) {
            return ['success' => false, 'error' => 'Too many failed login attempts. Please wait 10 minutes.'];
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database service currently unavailable. Please try again.'];
        }

        try {
            if ($mode === 'signup') {
                // Check if user already exists
                $checkStmt = $pdo->prepare("SELECT id, auth_provider FROM users WHERE email = ?");
                $checkStmt->execute([$email]);
                $existing = $checkStmt->fetch();
                if ($existing) {
                    if (($existing['auth_provider'] ?? '') === 'google') {
                        return ['success' => false, 'error' => 'An account exists using Google Sign-In. Please sign in with Google.'];
                    }
                    return ['success' => false, 'error' => 'An account with this email already exists. Please sign in.'];
                }

                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $name = explode('@', $email)[0];
                $stmt = $pdo->prepare("INSERT INTO users (email, password_hash, name, auth_provider) VALUES (?, ?, ?, 'local') RETURNING id, email, name");
                $stmt->execute([$email, $hash, $name]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                self::clearFailedAttempts();
                self::setSession($email);
                return ['success' => true, 'user' => $user];
            } else {
                // Sign in
                $stmt = $pdo->prepare("SELECT id, email, password_hash, name, avatar_url, auth_provider FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    self::recordFailedAttempt();
                    return ['success' => false, 'error' => 'Invalid email or password.'];
                }

                if (empty($user['password_hash'])) {
                    return ['success' => false, 'error' => 'This account was created with Google Sign-In. Please continue with Google.'];
                }

                if (password_verify($password, $user['password_hash'])) {
                    self::clearFailedAttempts();
                    self::setSession($email);
                    unset($user['password_hash']);
                    return ['success' => true, 'user' => $user];
                } else {
                    self::recordFailedAttempt();
                    return ['success' => false, 'error' => 'Invalid email or password.'];
                }
            }
        } catch (Exception $e) {
            error_log("Auth exception: " . $e->getMessage());
            return ['success' => false, 'error' => 'Authentication failed due to a system error.'];
        }
    }

    /**
     * Verify whether extracted receiver matches configured app receiver.
     * Fails closed: if extracted is empty, returns false.
     * Supports Ethiopian prefixes (0XXXXXXXXX, 251XXXXXXXXX, +251XXXXXXXXX) normalized to national digits.
     * Supports masked numbers (e.g. 2519****1234 or 09****1234) requiring at least the last 3-4 visible digits to match.
     */
    public static function verifyReceiverPhone(string $extracted, string $configured): bool {
        $extracted = str_replace(' ', '', trim($extracted));
        $configured = str_replace(' ', '', trim($configured));
        if (empty($extracted) || empty($configured)) {
            return false;
        }

        // Clean configured digits
        $confDigits = preg_replace('/\D/', '', $configured);
        if (strlen($confDigits) < 8) {
            return false;
        }
        // Normalize configured: if starts with 251, strip 251; if starts with 0, strip 0
        $confNorm = $confDigits;
        if (strpos($confNorm, '251') === 0 && strlen($confNorm) >= 11) {
            $confNorm = substr($confNorm, 3);
        } elseif (strpos($confNorm, '0') === 0 && strlen($confNorm) >= 9) {
            $confNorm = substr($confNorm, 1);
        }

        // Check if extracted phone has masking characters (*, x, X)
        if (preg_match('/[*xX]/', $extracted)) {
            if (preg_match('/^([0-9+]*)[*xX]+([0-9]+)/', $extracted, $m)) {
                $rawPrefix = preg_replace('/\D/', '', $m[1]);
                $suffix = $m[2];

                // Requirement: require at least the last 3-4 visible digits to match
                if (strlen($suffix) < 3) {
                    return false;
                }

                // Check suffix match against normalized configured or full configured digits
                if (substr($confNorm, -strlen($suffix)) !== $suffix && substr($confDigits, -strlen($suffix)) !== $suffix) {
                    return false;
                }

                // If prefix digits are present, normalize and verify
                if (!empty($rawPrefix)) {
                    $prefixNorm = $rawPrefix;
                    if (strpos($prefixNorm, '251') === 0 && strlen($prefixNorm) > 3) {
                        $prefixNorm = substr($prefixNorm, 3);
                    } elseif (strpos($prefixNorm, '0') === 0 && strlen($prefixNorm) > 1) {
                        $prefixNorm = substr($prefixNorm, 1);
                    }
                    if (!empty($prefixNorm) && strpos($confNorm, $prefixNorm) !== 0) {
                        return false;
                    }
                }
                return true;
            }
            return false;
        }

        // Extracted is unmasked
        $extDigits = preg_replace('/\D/', '', $extracted);
        if (strlen($extDigits) < 8) {
            return false;
        }

        // Normalize extracted
        $extNorm = $extDigits;
        if (strpos($extNorm, '251') === 0 && strlen($extNorm) >= 11) {
            $extNorm = substr($extNorm, 3);
        } elseif (strpos($extNorm, '0') === 0 && strlen($extNorm) >= 9) {
            $extNorm = substr($extNorm, 1);
        }

        // Compare normalized national subscriber numbers
        if ($extNorm === $confNorm) {
            return true;
        }

        // Fallback check: last 9 digits match
        if (substr($extDigits, -9) === substr($confDigits, -9)) {
            return true;
        }

        return false;
    }

    /**
     * Compare two phone numbers for user verification match
     */
    public static function verifyPhoneMatch(string $phone1, string $phone2): bool {
        return self::verifyReceiverPhone($phone1, $phone2);
    }

    /**
     * Parse receipt from screenshot image using dedicated structured vision OCR
     */
    public static function parseReceiptFromImage(string $imageDataUrl): array {
        require_once __DIR__ . '/AIService.php';
        $ai = new AIService();

        $systemPrompt = "You are an expert Ethiopian Telebirr electronic receipt analyzer and OCR engine.
Analyze the provided Telebirr receipt screenshot, SMS confirmation, or payment slip.
Output ONLY a raw, valid JSON object with the following schema:
{
  \"transaction_id\": \"the unique alphanumeric transaction code e.g. DET12345678 or AK987VW9B8\",
  \"amount\": 100.00,
  \"payer_phone\": \"payer/debited phone number or account (e.g. 0911223344, +251911223344, or masked like 2519****1234)\",
  \"receiver_phone\": \"receiver/credited party phone number (e.g. 0911223344, +251911223344, or masked like 2519****1234)\",
  \"status\": \"completed\",
  \"payment_date\": \"YYYY-MM-DD HH:MM:SS or date string as visible on receipt\"
}
Rules:
1. \"amount\" must be a positive number representing the transferred/settled Birr. Exclude currency text and fees/VAT.
2. \"status\" must be lowercase: \"completed\", \"successful\", \"pending\", or \"failed\".
3. If receiver is not visible, leave receiver_phone empty.
4. Output valid JSON only, without markdown code fences.";

        $userPrompt = "Extract the Telebirr payment transaction details from this image into the required JSON schema.";

        try {
            $res = $ai->extractStructuredFromImage($imageDataUrl, $systemPrompt, $userPrompt);
            if (!$res['success']) {
                return [
                    'success' => false,
                    'error' => $res['error'] ?? 'Receipt image OCR failed to process the image.'
                ];
            }

            $parsed = $res['data'] ?? [];
            if (!is_array($parsed)) {
                return [
                    'success' => false,
                    'error' => 'Receipt image OCR did not return structured data.'
                ];
            }

            $txId = strtoupper(trim((string)($parsed['transaction_id'] ?? '')));
            if (empty($txId) || strlen($txId) < 4) {
                return [
                    'success' => false,
                    'error' => 'Could not detect a valid transaction ID on the receipt image.'
                ];
            }

            $status = strtolower(trim((string)($parsed['status'] ?? '')));
            $validStatuses = ['completed', 'success', 'successful', 'ok', 'settled', 'paid'];
            if (!in_array($status, $validStatuses, true)) {
                $statusDisplay = !empty($status) ? $status : 'unknown';
                return [
                    'success' => false,
                    'error' => "Receipt transaction status is '{$statusDisplay}', which is not completed or successful."
                ];
            }

            $rawAmount = $parsed['amount'] ?? 0;
            if (is_string($rawAmount)) {
                $rawAmount = str_replace([',', ' '], '', $rawAmount);
            }
            $amount = floatval($rawAmount);
            if ($amount <= 0.0) {
                return [
                    'success' => false,
                    'error' => 'Could not detect a valid positive payment amount on the receipt image.'
                ];
            }

            $paymentDate = trim((string)($parsed['payment_date'] ?? ''));
            if (!empty($paymentDate)) {
                $ts = strtotime($paymentDate);
                if ($ts !== false && $ts > 0) {
                    if ((time() - $ts) > (7 * 86400)) {
                        return [
                            'success' => false,
                            'error' => 'This receipt has expired: payments older than 7 days cannot be claimed.'
                        ];
                    }
                }
            }

            $payerPhone = trim((string)($parsed['payer_phone'] ?? ''));
            $receiverPhone = trim((string)($parsed['receiver_phone'] ?? ''));

            return [
                'success' => true,
                'transaction_id' => $txId,
                'amount' => $amount,
                'payer_phone' => $payerPhone,
                'receiver_phone' => $receiverPhone,
                'status' => $status,
                'payment_date' => $paymentDate,
                'raw_details' => json_encode($parsed)
            ];
        } catch (Throwable $e) {
            error_log("parseReceiptFromImage exception: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'OCR parsing error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Query Ethio Telecom's official transaction portal for a receipt
     */
    public static function fetchOfficialReceipt(string $txId): array {
        $cleanTx = strtoupper(trim($txId));
        if (empty($cleanTx) || strlen($cleanTx) < 5 || strlen($cleanTx) > 35) {
            return ['success' => false, 'reason' => 'invalid_input', 'error' => 'Invalid transaction reference format.'];
        }

        $urls = [
            "https://transactioninfo.ethiotelecom.et/receipt/" . urlencode($cleanTx),
            "https://transactioninfo.ethiotelecom.et/receipt/view?transactionno=" . urlencode($cleanTx)
        ];

        $lastError = 'Official Telebirr receipt lookup timed out or unindexed.';
        $lastReason = 'timeout';

        foreach ($urls as $url) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
            $html = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            $curlErrno = curl_errno($ch);
            @curl_close($ch);

            if ($curlErr) {
                $isTimeout = ($curlErrno === CURLE_OPERATION_TIMEDOUT || $curlErrno === 28);
                $lastReason = $isTimeout ? 'timeout' : 'network_error';
                $lastError = $isTimeout ? 'Connection to Telebirr verification portal timed out (10s).' : "Portal connection error: {$curlErr}";
                error_log("fetchOfficialReceipt failed for tx {$cleanTx}: HTTP {$httpCode}, curl_errno: {$curlErrno}, reason: {$lastReason}");
                continue;
            }

            if ($httpCode === 403 || $httpCode === 401 || $httpCode === 503) {
                $lastReason = 'blocked';
                $lastError = 'Access to Telebirr verification portal was blocked or restricted.';
                error_log("fetchOfficialReceipt blocked for tx {$cleanTx}: HTTP {$httpCode}");
                continue;
            }

            if ($httpCode === 404) {
                $lastReason = 'not_found';
                $lastError = 'Transaction not found on official Telebirr portal.';
                error_log("fetchOfficialReceipt not found for tx {$cleanTx}: HTTP 404");
                continue;
            }

            if ($httpCode === 200 && !empty($html)) {
                // Negative check: reject pages containing "not found", "invalid", "not correct", "no record", etc.
                $negativePatterns = [
                    '/not\s*found/i',
                    '/no\s*record/i',
                    '/invalid\s*transaction/i',
                    '/does\s*not\s*exist/i',
                    '/transaction\s*not\s*found/i',
                    '/record\s*not\s*found/i',
                    '/not\s*correct/i',
                    '/no\s*data/i'
                ];
                foreach ($negativePatterns as $pattern) {
                    if (preg_match($pattern, $html)) {
                        return [
                            'success' => false,
                            'reason' => 'not_found',
                            'error' => 'Transaction was not found on Telebirr official records.'
                        ];
                    }
                }

                // Positive evidence: Must have success/completed status label
                $hasCompletedStatus = preg_match('/(?:Transaction\s*Status|Payment\s*Status|Status)[^\w<]*<\w+[^>]*>[^\w<]*(?:Completed|Successful|Success)/i', $html)
                    || preg_match('/(?:Transaction\s*Status|Payment\s*Status|Status)[^\w]*(?:Completed|Successful|Success)/i', $html)
                    || preg_match('/\b(?:Completed|Successful)\b/i', $html);

                if (!$hasCompletedStatus) {
                    return [
                        'success' => false,
                        'reason' => 'unverified_status',
                        'error' => 'Transaction on Telebirr portal does not have a completed/successful status.'
                    ];
                }

                // Parse amount robustly (strip commas, prefer settled/total amount, ignore fee/VAT)
                $amount = 0.0;
                if (preg_match('/(?:Settled\s*Amount|Total\s*(?:Amount\s*Paid|Amount))[^\d]*([\d,]+(?:\.\d{1,2})?)/i', $html, $amtMatch)) {
                    $amount = floatval(str_replace(',', '', $amtMatch[1]));
                } elseif (preg_match('/(?:Paid\s*Amount|Transfer\s*Amount|Amount)[^\d]*([\d,]+(?:\.\d{1,2})?)/i', $html, $amtMatch)) {
                    $amount = floatval(str_replace(',', '', $amtMatch[1]));
                }

                if ($amount <= 0.0) {
                    return [
                        'success' => false,
                        'reason' => 'unparseable_amount',
                        'error' => 'Could not parse a valid payment amount from official Telebirr receipt.'
                    ];
                }

                // Parse receiver phone / account
                $receiverPhone = '';
                if (preg_match('/(?:Credited\s*Party|Receiver|Credit\s*Party|Payee|To)[^\d+]*(\+?[0-9*xX]{9,15})/i', $html, $rMatch)) {
                    $receiverPhone = trim($rMatch[1]);
                }

                if (empty($receiverPhone)) {
                    return [
                        'success' => false,
                        'reason' => 'missing_receiver',
                        'error' => 'Could not verify receiver phone number from Telebirr portal.'
                    ];
                }

                // Parse payer phone / account
                $payerPhone = '';
                if (preg_match('/(?:Payer\s*(?:Account|Phone|Number)?|Debit\s*Party|Debited\s*Party|From)[^\d+]*(\+?[0-9*xX]{9,15})/i', $html, $pMatch)) {
                    $payerPhone = trim($pMatch[1]);
                }

                // Parse payment date and check expiration
                $paymentDate = null;
                if (preg_match('/(?:Payment\s*Date|Transaction\s*Date|Date\s*and\s*Time|Time)[^\d]*(\d{4}[-\/]\d{1,2}[-\/]\d{1,2}(?:\s+\d{1,2}:\d{2}(?::\d{2})?)?|\d{1,2}[-\/]\d{1,2}[-\/]\d{4}(?:\s+\d{1,2}:\d{2}(?::\d{2})?)?)/i', $html, $dMatch)) {
                    $paymentDate = trim($dMatch[1]);
                    $ts = strtotime($paymentDate);
                    if ($ts !== false && $ts > 0 && (time() - $ts) > (7 * 86400)) {
                        return [
                            'success' => false,
                            'reason' => 'expired',
                            'error' => 'This receipt has expired: payments older than 7 days cannot be claimed.'
                        ];
                    }
                }

                return [
                    'success' => true,
                    'transaction_id' => $cleanTx,
                    'amount' => $amount,
                    'payer_phone' => $payerPhone,
                    'receiver_phone' => $receiverPhone,
                    'payment_date' => $paymentDate,
                    'html_verified' => true,
                    'raw_html' => substr($html, 0, 1000)
                ];
            }
        }

        return ['success' => false, 'reason' => $lastReason, 'error' => $lastError];
    }

    /**
     * Verify and activate Telebirr Payment:
     * - Fail closed: Never grant unless verified by portal or OCR with amount > 0 and receiver match.
     * - Rate: 1 Birr = 100 Output Credits
     * - Premium duration: Exactly 1 Week per 100 Birr (e.g. 100 Birr = 1 wk, 400 Birr = 4 wks)
     * - Any remainder Birr carried as credits only and noted in message
     * - Atomic PDO transaction with unique constraint on transaction_id
     * - Checks user phone binding if payer phone is visible
     */
    public static function verifyAndActivateTelebirr(string $txId, ?string $email = null, ?string $receiptImage = null, float $claimedAmount = 0.0): array {
        self::ensureSchema();
        if ($email === null) {
            $email = self::getCurrentUser();
        }
        if (!$email) {
            return ['success' => false, 'error' => 'Please sign in to verify payments.'];
        }

        $email = strtolower(trim($email));
        $cleanTx = strtoupper(trim($txId));

        // 1. Confirm TELEBIRR_RECEIVER_PHONE is configured in environment (fail closed)
        $configuredReceiver = Config::get('TELEBIRR_RECEIVER_PHONE') ?: Config::get('TELEBIRR_PHONE');
        if (empty($configuredReceiver)) {
            return [
                'success' => false,
                'error' => 'Telebirr payments are temporarily unavailable: receiver phone is not configured on the server.'
            ];
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable.'];
        }

        // 2. If an image receipt is attached, run OCR vision analysis first
        $imageDetails = null;
        if (!empty($receiptImage)) {
            $imageDetails = self::parseReceiptFromImage($receiptImage);
            if ($imageDetails['success']) {
                if (empty($cleanTx)) {
                    $cleanTx = $imageDetails['transaction_id'];
                }
            }
        }

        if (empty($cleanTx)) {
            return ['success' => false, 'error' => 'Transaction ID is required.'];
        }

        // 3. Fast pre-check: is transaction already claimed?
        $stmt = $pdo->prepare("SELECT id, user_email, amount, created_at FROM telebirr_receipts WHERE transaction_id = ?");
        $stmt->execute([$cleanTx]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return [
                'success' => false,
                'error' => "This transaction ID ({$cleanTx}) has already been claimed on " . date('M j, Y', strtotime($existing['created_at'])) . "."
            ];
        }

        // 4. Look up user
        $uStmt = $pdo->prepare("SELECT id, email, phone, is_premium, premium_expires_at, quota_credits_total, quota_credits_used FROM users WHERE LOWER(email) = ?");
        $uStmt->execute([$email]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return ['success' => false, 'error' => 'User account not found.'];
        }

        // 5. Verification cascade:
        // Priority 1: Portal lookup
        $verifiedVia = null;
        $verifiedAmount = 0.0;
        $payerPhone = '';
        $receiverPhone = '';
        $paymentDate = null;
        $rawDetails = null;

        $portalRes = self::fetchOfficialReceipt($cleanTx);
        if ($portalRes['success']) {
            $verifiedVia = 'portal';
            $verifiedAmount = floatval($portalRes['amount'] ?? 0.0);
            $payerPhone = $portalRes['payer_phone'] ?? '';
            $receiverPhone = $portalRes['receiver_phone'] ?? '';
            $paymentDate = $portalRes['payment_date'] ?? null;
            $rawDetails = $portalRes['raw_html'] ?? null;
        }

        // Priority 2: Fall back to image OCR if portal failed or unindexed
        if (empty($verifiedVia) && $imageDetails && $imageDetails['success']) {
            $verifiedVia = 'image_ocr';
            $verifiedAmount = floatval($imageDetails['amount'] ?? 0.0);
            $payerPhone = $imageDetails['payer_phone'] ?? '';
            $receiverPhone = $imageDetails['receiver_phone'] ?? '';
            $paymentDate = $imageDetails['payment_date'] ?? null;
            $rawDetails = $imageDetails['raw_details'] ?? null;
        }

        // Fail-closed rule 1: If neither portal nor OCR produced a verified amount > 0, reject!
        if (empty($verifiedVia) || $verifiedAmount <= 0.0) {
            if (!empty($imageDetails) && !$imageDetails['success']) {
                $msg = $imageDetails['error'];
            } else {
                $msg = "We couldn't verify this payment automatically. Check the transaction ID or upload the receipt screenshot.";
                if (!empty($portalRes['reason']) && in_array($portalRes['reason'], ['timeout', 'blocked']) && empty($receiptImage)) {
                    $msg .= " (Portal {$portalRes['reason']}: please attach your receipt screenshot).";
                }
            }
            return [
                'success' => false,
                'error' => $msg
            ];
        }

        // Fail-closed rule 2: Receiver check must fail closed.
        if (empty($receiverPhone) || !self::verifyReceiverPhone($receiverPhone, $configuredReceiver)) {
            $recStr = !empty($receiverPhone) ? $receiverPhone : 'none detected';
            return [
                'success' => false,
                'error' => "This transaction was not sent to the app's Telebirr account. Receiver detected: {$recStr}."
            ];
        }

        // Requirement 7: User phone binding check
        $claimStatus = ($verifiedVia === 'image_ocr') ? 'pending' : 'claimed';
        $userPhone = trim($user['phone'] ?? '');
        if (!empty($payerPhone) && !empty($userPhone)) {
            if (!self::verifyPhoneMatch($payerPhone, $userPhone)) {
                return [
                    'success' => false,
                    'error' => "The payer phone on this receipt ({$payerPhone}) does not match your registered phone ({$userPhone})."
                ];
            }
        }

        // Requirement 8: Grant math
        // 1 Birr = 100 Output Credits
        $earnedCredits = (int)round($verifiedAmount * 100);
        $weeksEarned = (int)floor($verifiedAmount / 100.0);
        $remainderBirr = $verifiedAmount - ($weeksEarned * 100.0);
        $hasPremiumDuration = ($weeksEarned >= 1);

        $now = time();
        $expiresAt = null;

        // Requirement 6: Atomic PDO Transaction
        try {
            $pdo->beginTransaction();

            // Step 1: INSERT into telebirr_receipts FIRST (transaction_id is UNIQUE)
            $insReceipt = $pdo->prepare("
                INSERT INTO telebirr_receipts (
                    transaction_id, amount, payer_phone, receiver_phone,
                    payment_date, verified_via, receipt_image, raw_details,
                    user_id, user_email, status, created_at
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, CURRENT_TIMESTAMP
                )
            ");
            $insReceipt->execute([
                $cleanTx,
                $verifiedAmount,
                $payerPhone,
                $receiverPhone,
                $paymentDate,
                $verifiedVia,
                $receiptImage,
                $rawDetails,
                $user['id'],
                $email,
                $claimStatus
            ]);

            // Step 2: Lock and update user record inside transaction
            $uLock = $pdo->prepare("SELECT id, is_premium, premium_expires_at, quota_credits_total, quota_credits_used FROM users WHERE id = ? FOR UPDATE");
            $uLock->execute([$user['id']]);
            $lockedUser = $uLock->fetch(PDO::FETCH_ASSOC);

            if ($claimStatus === 'pending') {
                // OCR-only receipts are saved as pending for admin review - no credits granted yet
                $expiresAt = $lockedUser['premium_expires_at'] ?? null;
            } elseif ($hasPremiumDuration) {
                $curExp = (!empty($lockedUser['is_premium']) && !empty($lockedUser['premium_expires_at']))
                    ? strtotime($lockedUser['premium_expires_at'])
                    : 0;
                $baseTime = ($curExp > $now) ? $curExp : $now;
                $addedSeconds = $weeksEarned * 7 * 86400;
                $expiresAt = date('Y-m-d H:i:s', $baseTime + $addedSeconds);

                // 50k base + earned credits
                $currentTotal = intval($lockedUser['quota_credits_total'] ?? 1000);
                $newTotal = max(50000, $currentTotal + $earnedCredits);

                $upUser = $pdo->prepare("UPDATE users SET is_premium = true, premium_expires_at = ?, quota_credits_total = ? WHERE id = ?");
                $upUser->execute([$expiresAt, $newTotal, $user['id']]);
            } else {
                $currentTotal = intval($lockedUser['quota_credits_total'] ?? 1000);
                $newTotal = $currentTotal + $earnedCredits;
                $expiresAt = $lockedUser['premium_expires_at'] ?? null;

                $upUser = $pdo->prepare("UPDATE users SET quota_credits_total = ? WHERE id = ?");
                $upUser->execute([$newTotal, $user['id']]);
            }

            $pdo->commit();
        } catch (PDOException $pe) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($pe->getCode() == 23505 || strpos($pe->getMessage(), 'unique') !== false || strpos($pe->getMessage(), 'duplicate') !== false) {
                return [
                    'success' => false,
                    'error' => "This transaction ID ({$cleanTx}) has already been claimed."
                ];
            }
            error_log("Telebirr claim PDOException: " . $pe->getMessage());
            return [
                'success' => false,
                'error' => 'Database error during claim processing.'
            ];
        } catch (Throwable $t) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Telebirr claim Throwable: " . $t->getMessage());
            return [
                'success' => false,
                'error' => 'An unexpected error occurred while activating your plan.'
            ];
        }

        // Build clear success message
        if ($claimStatus === 'pending') {
            $msg = "Receipt received via image OCR and saved as pending review. An administrator will verify and approve your payment. No credits granted until approved.";
            return [
                'success' => true,
                'transaction_id' => $cleanTx,
                'amount' => $verifiedAmount,
                'weeks_granted' => 0,
                'earned_credits' => 0,
                'is_premium' => !empty($user['is_premium']),
                'premium_expires_at' => $expiresAt,
                'output_credits' => intval($lockedUser['quota_credits_total'] ?? 1000),
                'message' => $msg,
                'status' => 'pending'
            ];
        }

        $weekLabel = $weeksEarned === 1 ? '1 week' : "{$weeksEarned} weeks";
        if ($hasPremiumDuration) {
            if ($remainderBirr > 0) {
                $msg = "Payment verified! Your Verbose Premium subscription is active for {$weekLabel} (" . ($weeksEarned * 100) . " Birr) plus {$remainderBirr} Birr remainder (+{$earnedCredits} total credits added).";
            } else {
                $msg = "Payment verified! Your Verbose Premium subscription is active for {$weekLabel} ({$verifiedAmount} Birr) and +{$earnedCredits} credits were added.";
            }
        } else {
            $msg = "Payment verified! +{$earnedCredits} credits added to your account ({$verifiedAmount} Birr @ 1 Birr = 100 credits).";
        }

        return [
            'success' => true,
            'transaction_id' => $cleanTx,
            'amount' => $verifiedAmount,
            'weeks_granted' => $weeksEarned,
            'earned_credits' => $earnedCredits,
            'is_premium' => $hasPremiumDuration || !empty($user['is_premium']),
            'premium_expires_at' => $expiresAt,
            'output_credits' => $newTotal,
            'message' => $msg,
            'status' => 'claimed'
        ];
    }

    /**
     * Get all pending Telebirr receipts for admin review
     */
    public static function getPendingReceipts(): array {
        self::ensureSchema();
        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable', 'receipts' => []];
        }

        try {
            $stmt = $pdo->query("
                SELECT id, transaction_id, amount, payer_phone, receiver_phone, payment_date,
                       verified_via, receipt_image, user_email, status, created_at
                FROM telebirr_receipts
                WHERE status = 'pending'
                ORDER BY created_at DESC
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return ['success' => true, 'receipts' => $rows];
        } catch (Exception $e) {
            error_log("getPendingReceipts error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage(), 'receipts' => []];
        }
    }

    /**
     * Approve a pending Telebirr receipt and grant credits
     */
    public static function approveReceipt(int $receiptId, string $adminEmail, ?string $adminNote = null): array {
        self::ensureSchema();
        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable'];
        }

        try {
            $pdo->beginTransaction();

            // Lock the receipt row
            $stmt = $pdo->prepare("
                SELECT id, transaction_id, amount, user_email, user_id, status, verified_via
                FROM telebirr_receipts
                WHERE id = ? AND status = 'pending'
                FOR UPDATE
            ");
            $stmt->execute([$receiptId]);
            $receipt = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$receipt) {
                $pdo->rollBack();
                return ['success' => false, 'error' => 'Receipt not found or already processed'];
            }

            $amount = floatval($receipt['amount']);
            $earnedCredits = (int)round($amount * 100);
            $weeksEarned = (int)floor($amount / 100.0);
            $hasPremiumDuration = ($weeksEarned >= 1);

            // Update receipt status to claimed
            $upReceipt = $pdo->prepare("
                UPDATE telebirr_receipts
                SET status = 'claimed', admin_approved_by = ?, admin_approved_at = CURRENT_TIMESTAMP, admin_note = ?
                WHERE id = ?
            ");
            $upReceipt->execute([$adminEmail, $adminNote, $receiptId]);

            // Find user and grant credits
            $uStmt = $pdo->prepare("SELECT id, is_premium, premium_expires_at, quota_credits_total, quota_credits_used FROM users WHERE LOWER(email) = ? FOR UPDATE");
            $uStmt->execute([strtolower($receipt['user_email'])]);
            $user = $uStmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $now = time();
                $expiresAt = null;

                if ($hasPremiumDuration) {
                    $curExp = (!empty($user['is_premium']) && !empty($user['premium_expires_at']))
                        ? strtotime($user['premium_expires_at'])
                        : 0;
                    $baseTime = ($curExp > $now) ? $curExp : $now;
                    $addedSeconds = $weeksEarned * 7 * 86400;
                    $expiresAt = date('Y-m-d H:i:s', $baseTime + $addedSeconds);

                    $currentTotal = intval($user['quota_credits_total'] ?? 1000);
                    $newTotal = max(50000, $currentTotal + $earnedCredits);

                    $upUser = $pdo->prepare("UPDATE users SET is_premium = true, premium_expires_at = ?, quota_credits_total = ? WHERE id = ?");
                    $upUser->execute([$expiresAt, $newTotal, $user['id']]);
                } else {
                    $currentTotal = intval($user['quota_credits_total'] ?? 1000);
                    $newTotal = $currentTotal + $earnedCredits;
                    $expiresAt = $user['premium_expires_at'] ?? null;

                    $upUser = $pdo->prepare("UPDATE users SET quota_credits_total = ? WHERE id = ?");
                    $upUser->execute([$newTotal, $user['id']]);
                }
            }

            $pdo->commit();

            return [
                'success' => true,
                'receipt_id' => $receiptId,
                'transaction_id' => $receipt['transaction_id'],
                'weeks_granted' => $weeksEarned,
                'earned_credits' => $earnedCredits,
                'message' => 'Receipt approved and credits granted.'
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("approveReceipt error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Reject a pending Telebirr receipt
     */
    public static function rejectReceipt(int $receiptId, string $adminEmail, ?string $adminNote = null): array {
        self::ensureSchema();
        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable'];
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE telebirr_receipts
                SET status = 'rejected', admin_approved_by = ?, admin_approved_at = CURRENT_TIMESTAMP, admin_note = ?
                WHERE id = ? AND status = 'pending'
            ");
            $stmt->execute([$adminEmail, $adminNote, $receiptId]);

            if ($stmt->rowCount() === 0) {
                return ['success' => false, 'error' => 'Receipt not found or already processed'];
            }

            return [
                'success' => true,
                'receipt_id' => $receiptId,
                'message' => 'Receipt rejected.'
            ];
        } catch (Exception $e) {
            error_log("rejectReceipt error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
