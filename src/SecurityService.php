<?php
/**
 * Verbose AI - MCP Security & Cryptography Service
 * Provides AES-256-GCM symmetric encryption for OAuth secrets/tokens
 * and RFC 7636 PKCE (Proof Key for Code Exchange) utilities.
 */

require_once __DIR__ . '/Config.php';

class SecurityService {
    private const CIPHER = 'aes-256-gcm';
    private const IV_LENGTH = 12; // 96-bit IV recommended for GCM
    private const TAG_LENGTH = 16; // 128-bit authentication tag

    /**
     * Get 256-bit binary encryption key from Config
     */
    private static function getKey(): string {
        $rawHex = Config::get('MCP_ENCRYPTION_KEY', '');
        if (!empty($rawHex) && ctype_xdigit($rawHex) && strlen($rawHex) === 64) {
            return hex2bin($rawHex);
        }
        // Fallback: derive 256-bit key from available secret or hash
        $secret = Config::get('MCP_ENCRYPTION_KEY', Config::get('GOOGLE_CLIENT_SECRET', 'verbose-ai-mcp-default-key-2026'));
        return hash('sha256', $secret, true);
    }

    /**
     * Encrypt sensitive data using AES-256-GCM
     * Output format: base64(IV + TAG + CIPHERTEXT)
     */
    public static function encrypt(?string $plaintext): ?string {
        if ($plaintext === null || $plaintext === '') {
            return null;
        }

        $key = self::getKey();
        $iv = openssl_random_pseudo_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {
            throw new Exception("Encryption failed: " . openssl_error_string());
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Decrypt data encrypted with AES-256-GCM
     */
    public static function decrypt(?string $payload): ?string {
        if ($payload === null || $payload === '') {
            return null;
        }

        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < (self::IV_LENGTH + self::TAG_LENGTH)) {
            return null;
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $candidateKeys = [self::getKey()];
        $googleSecret = Config::get('GOOGLE_CLIENT_SECRET', '');
        if (!empty($googleSecret)) {
            $candidateKeys[] = hash('sha256', $googleSecret, true);
        }
        $rawHex = Config::get('MCP_ENCRYPTION_KEY', '');
        if (!empty($rawHex) && ctype_xdigit($rawHex) && strlen($rawHex) === 64) {
            $candidateKeys[] = hex2bin($rawHex);
        }
        $candidateKeys[] = hash('sha256', 'verbose-ai-mcp-default-key-2026', true);

        foreach ($candidateKeys as $key) {
            $plaintext = openssl_decrypt(
                $ciphertext,
                self::CIPHER,
                $key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );
            if ($plaintext !== false) {
                return $plaintext;
            }
        }

        return null;
    }

    /**
     * Generate high-entropy cryptographic PKCE code_verifier (RFC 7636)
     */
    public static function generateCodeVerifier(int $length = 64): string {
        $random = openssl_random_pseudo_bytes($length);
        return self::base64UrlEncode($random);
    }

    /**
     * Compute S256 PKCE code_challenge from code_verifier
     */
    public static function generateCodeChallenge(string $verifier): string {
        $hash = hash('sha256', $verifier, true);
        return self::base64UrlEncode($hash);
    }

    /**
     * Generate secure state parameter for CSRF mitigation
     */
    public static function generateState(): string {
        return self::base64UrlEncode(openssl_random_pseudo_bytes(32));
    }

    /**
     * URL-safe Base64 encoding without padding (RFC 7636 / RFC 7515)
     */
    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * URL-safe Base64 decoding
     */
    public static function base64UrlDecode(string $data): string {
        $padded = strtr($data, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        return base64_decode($padded);
    }
}
