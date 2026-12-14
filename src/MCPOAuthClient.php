<?php
/**
 * Verbose AI - MCP OAuth 2.1 Client Provider
 * Implements the Model Context Protocol (MCP) OAuth 2.1 specification:
 * - RFC 8414 OAuth 2.0 Authorization Server Metadata Discovery
 * - RFC 9470 OAuth 2.0 Protected Resource Metadata
 * - RFC 7591 Dynamic Client Registration (DCR)
 * - RFC 7636 PKCE (Proof Key for Code Exchange with S256)
 * - Pre-registered / Custom OAuth Clients (e.g. Google Gmail MCP)
 * - Automatic token rotation and Streamable HTTP JSON-RPC transport
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/SecurityService.php';
require_once __DIR__ . '/Database.php';

class MCPOAuthClient {

    /**
     * Get the application base URL
     */
    public static function getAppUrl(): string {
        $envUrl = Config::get('APP_URL');
        if (!empty($envUrl)) {
            return rtrim($envUrl, '/');
        }

        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
        return "{$scheme}://{$host}";
    }

    /**
     * Standard MCP OAuth 2.1 Redirect URI
     */
    public static function getRedirectUri(): string {
        return self::getAppUrl() . '/api/mcp/oauth/callback';
    }

    /**
     * Probe a remote MCP server URL to auto-detect if it requires OAuth
     * and discover its authorization metadata.
     */
    public static function probeServer(string $serverUrl): array {
        $parsed = parse_url($serverUrl);
        $host = strtolower($parsed['host'] ?? '');
        $urlLower = strtolower($serverUrl);

        $isGoogle = (stripos($host, 'googleapis.com') !== false || stripos($host, 'google.com') !== false);
        $isComposio = (stripos($host, 'composio') !== false || stripos($urlLower, 'composio') !== false);
        $isGithub = (stripos($host, 'github.com') !== false || stripos($urlLower, 'github') !== false);

        // A server that supports automatic client registration never needs the name-based presets below
        $found = self::discoverMetadata($serverUrl);
        if (!empty($found['registration_endpoint'])) {
            $isGoogle = $isComposio = $isGithub = false;
        }

        // Special handling for Google Gmail / Google Workspace MCP servers
        if ($isGoogle) {
            return [
                'success' => true,
                'requires_auth' => true,
                'is_public' => false,
                'auth_type' => 'oauth',
                'provider' => 'google',
                'server_name' => 'Google Gmail MCP Server',
                'authorization_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_endpoint' => 'https://oauth2.googleapis.com/token',
                'registration_endpoint' => null,
                'supports_dcr' => false,
                'recommended_mode' => 'pre_registered',
                'scopes_supported' => [
                    'openid',
                    'email',
                    'profile',
                    'https://www.googleapis.com/auth/gmail.send',
                    'https://www.googleapis.com/auth/gmail.readonly',
                    'https://www.googleapis.com/auth/gmail.modify'
                ],
                'default_scopes' => 'openid email profile https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly',
                'redirect_uri' => self::getRedirectUri()
            ];
        }

        // Special handling for Composio MCP server - strictly requires authentication / login
        if ($isComposio) {
            return [
                'success' => true,
                'requires_auth' => true,
                'is_public' => false,
                'auth_type' => 'oauth',
                'provider' => 'composio',
                'server_name' => 'Composio MCP Server',
                'authorization_endpoint' => 'https://app.composio.dev/login',
                'token_endpoint' => null,
                'registration_endpoint' => null,
                'supports_dcr' => false,
                'recommended_mode' => 'pre_registered',
                'scopes_supported' => ['tools:read', 'tools:execute'],
                'default_scopes' => 'tools:read tools:execute',
                'redirect_uri' => self::getRedirectUri(),
                'note' => 'Composio is an authenticated integration platform requiring an API Key or user login.'
            ];
        }

        // Special handling for GitHub MCP server
        if ($isGithub) {
            return [
                'success' => true,
                'requires_auth' => true,
                'is_public' => false,
                'auth_type' => 'oauth',
                'provider' => 'github',
                'server_name' => 'GitHub MCP Server',
                'authorization_endpoint' => 'https://github.com/login/oauth/authorize',
                'token_endpoint' => 'https://github.com/login/oauth/access_token',
                'registration_endpoint' => null,
                'supports_dcr' => false,
                'recommended_mode' => 'pre_registered',
                'scopes_supported' => ['repo', 'read:user', 'user:email'],
                'default_scopes' => 'repo read:user user:email',
                'redirect_uri' => self::getRedirectUri()
            ];
        }

        // Send probe request
        $ch = curl_init($serverUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            // MCP servers challenge on POST; many answer GET with 405 and no auth header
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"verbose-ai","version":"1.0.0"}}}',
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json, text/event-stream',
                'User-Agent: Verbose-AI-MCP-Client/1.0'
            ]
        ]);

        $rawResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $curlError = curl_error($ch);
        @curl_close($ch);

        $headersText = substr($rawResponse ?: '', 0, $headerSize);
        $bodyText = substr($rawResponse ?: '', $headerSize);

        // Check for WWW-Authenticate header
        $wwwAuth = '';
        if (preg_match('/WWW-Authenticate:\s*([^\r\n]+)/i', $headersText, $match)) {
            $wwwAuth = trim($match[1]);
        }

        // 1. Check HTTP codes that signify authentication barrier or error
        $authBlocked = in_array($httpCode, [401, 403, 407, 410, 429]);

        // 2. Check WWW-Authenticate header
        $hasWwwAuth = !empty($wwwAuth);

        // 3. Check response body for auth requirement indicators
        $bodyLower = strtolower($bodyText);
        $hasAuthKeywords = false;
        $authKeywords = [
            'unauthorized', 'unauthenticated', 'forbidden', 'api key', 'apikey',
            'bearer', 'token required', 'authorization', 'login', 'credential',
            'access denied', 'authentication failed', 'sign in', 'please upgrade',
            'missing key', 'invalid key'
        ];
        foreach ($authKeywords as $kw) {
            if (strpos($bodyLower, $kw) !== false) {
                $hasAuthKeywords = true;
                break;
            }
        }

        // 4. Check redirect to login/auth portal
        $isRedirectToAuth = false;
        if (in_array($httpCode, [301, 302, 303, 307, 308])) {
            if (preg_match('/Location:\s*([^\r\n]+)/i', $headersText, $locMatch)) {
                $loc = strtolower(trim($locMatch[1]));
                if (preg_match('/(login|auth|oauth|signin|sso)/', $loc)) {
                    $isRedirectToAuth = true;
                }
            }
        }

        // 5. Attempt RFC 8414 Discovery
        $metadata = self::discoverMetadata($serverUrl, $wwwAuth);
        $hasOauthMetadata = !empty($metadata['authorization_endpoint']);

        // 6. Strict Public Verification: An MCP server is ONLY verified public if it
        // returns HTTP 200 AND successfully returns tools anonymously without credentials!
        $isVerifiedPublic = false;
        if (!$authBlocked && !$hasWwwAuth && !$hasAuthKeywords && !$isRedirectToAuth && !$hasOauthMetadata && $httpCode === 200) {
            $toolsCheck = self::fetchRemoteTools($serverUrl, null);
            if ($toolsCheck['success'] && is_array($toolsCheck['tools']) && count($toolsCheck['tools']) > 0) {
                $isVerifiedPublic = true;
            }
        }

        // Default to requiring authentication if not explicitly verified public
        $requiresAuth = !$isVerifiedPublic;

        return [
            'success' => true,
            'http_code' => $httpCode,
            'requires_auth' => $requiresAuth,
            'is_public' => $isVerifiedPublic,
            'auth_type' => $requiresAuth ? 'oauth' : 'none',
            'provider' => $metadata['provider'] ?? 'custom',
            'authorization_endpoint' => $metadata['authorization_endpoint'] ?? null,
            'token_endpoint' => $metadata['token_endpoint'] ?? null,
            'registration_endpoint' => $metadata['registration_endpoint'] ?? null,
            'supports_dcr' => !empty($metadata['registration_endpoint']),
            'recommended_mode' => !empty($metadata['registration_endpoint']) ? 'dcr' : 'pre_registered',
            'scopes_supported' => $metadata['scopes_supported'] ?? [],
            'default_scopes' => !empty($metadata['scopes_supported']) ? implode(' ', array_slice($metadata['scopes_supported'], 0, 5)) : '',
            'redirect_uri' => self::getRedirectUri()
        ];
    }

    /**
     * Discover authorization metadata via RFC 8414 / RFC 9470 endpoints
     */
    public static function discoverMetadata(string $serverUrl, string $wwwAuth = ''): array {
        $parsed = parse_url($serverUrl);
        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? (':' . $parsed['port']) : '';
        $origin = "{$scheme}://{$host}{$port}";

        // 1. Check if resource_metadata or authorization_uri was signaled in WWW-Authenticate
        if (!empty($wwwAuth)) {
            if (preg_match('/resource_metadata="([^"]+)"/i', $wwwAuth, $m)) {
                $meta = self::fetchJsonUrl($m[1]);
                if (!empty($meta['authorization_servers'][0])) {
                    $authServerMeta = self::fetchJsonUrl(rtrim($meta['authorization_servers'][0], '/') . '/.well-known/oauth-authorization-server');
                    if (!empty($authServerMeta['authorization_endpoint'])) {
                        return $authServerMeta;
                    }
                }
            }
        }

        // Protected resource metadata (RFC 9728), for servers that send no header
        $path = rtrim($parsed['path'] ?? '', '/');
        foreach (array_unique([$path, '']) as $suffix) {
            $res = self::fetchJsonUrl($origin . '/.well-known/oauth-protected-resource' . $suffix);
            if (!empty($res['authorization_servers'][0])) {
                $as = self::fetchJsonUrl(rtrim($res['authorization_servers'][0], '/') . '/.well-known/oauth-authorization-server');
                if (!empty($as['authorization_endpoint'])) {
                    return $as;
                }
            }
        }

        // 2. Try standard RFC 8414 discovery paths
        $discoveryPaths = [
            $origin . '/.well-known/oauth-authorization-server',
            $origin . '/.well-known/openid-configuration',
            $origin . '/.well-known/oauth-protected-resource'
        ];

        foreach ($discoveryPaths as $path) {
            $data = self::fetchJsonUrl($path);
            if (!empty($data['authorization_endpoint']) && !empty($data['token_endpoint'])) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Perform Dynamic Client Registration (RFC 7591)
     */
    public static function registerClient(string $registrationEndpoint, string $redirectUri, string $clientName = 'Verbose AI'): array {
        $payload = [
            'client_name' => $clientName,
            'redirect_uris' => [$redirectUri],
            'response_types' => ['code'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            // Public client with PKCE; many MCP servers accept nothing else
            'token_endpoint_auth_method' => 'none'
        ];

        $ch = curl_init($registrationEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        $json = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300 && !empty($json['client_id'])) {
            return [
                'success' => true,
                'client_id' => $json['client_id'],
                'client_secret' => $json['client_secret'] ?? null
            ];
        }

        return [
            'success' => false,
            'error' => 'Dynamic Client Registration failed: ' . ($json['error_description'] ?? ($json['error'] ?? 'HTTP ' . $httpCode))
        ];
    }

    /**
     * Generate the OAuth 2.1 authorization URL with PKCE (S256)
     */
    public static function getAuthorizationUrl(array $connector, string $redirectUri, string $state, string $codeChallenge): string {
        $authEndpoint = $connector['authorization_endpoint'] ?? 'https://accounts.google.com/o/oauth2/v2/auth';
        $clientId = $connector['client_id'] ?? '';
        $scopes = !empty($connector['scopes']) ? $connector['scopes'] : 'openid email profile';

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scopes,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'access_type' => 'offline',
            'prompt' => 'consent'
        ];

        return $authEndpoint . (strpos($authEndpoint, '?') === false ? '?' : '&') . http_build_query($params);
    }

    /**
     * Exchange authorization code for OAuth tokens using PKCE verifier
     */
    public static function exchangeCode(array $connector, string $code, string $codeVerifier, string $redirectUri): array {
        $tokenEndpoint = $connector['token_endpoint'] ?? 'https://oauth2.googleapis.com/token';
        $clientId = $connector['client_id'] ?? '';
        $clientSecret = $connector['client_secret'] ?? '';

        $postData = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'code_verifier' => $codeVerifier
        ];

        if (!empty($clientSecret)) {
            $postData['client_secret'] = $clientSecret;
        }

        $ch = curl_init($tokenEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => http_build_query($postData),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json'
            ],
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        @curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => "Token exchange network error: {$curlErr}"];
        }

        $json = json_decode($response, true);
        if ($httpCode !== 200 || empty($json['access_token'])) {
            $msg = $json['error_description'] ?? ($json['error'] ?? "HTTP {$httpCode}: {$response}");
            return ['success' => false, 'error' => "Token exchange failed: {$msg}"];
        }

        return [
            'success' => true,
            'access_token' => $json['access_token'],
            'refresh_token' => $json['refresh_token'] ?? null,
            'expires_in' => intval($json['expires_in'] ?? 3600),
            'token_type' => $json['token_type'] ?? 'Bearer',
            'scope' => $json['scope'] ?? ($connector['scopes'] ?? '')
        ];
    }

    /**
     * Refresh an expired OAuth access token
     */
    public static function refreshToken(array $connector, string $refreshToken): array {
        $tokenEndpoint = $connector['token_endpoint'] ?? 'https://oauth2.googleapis.com/token';
        $clientId = $connector['client_id'] ?? '';
        $clientSecret = $connector['client_secret'] ?? '';

        $postData = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $clientId
        ];

        if (!empty($clientSecret)) {
            $postData['client_secret'] = $clientSecret;
        }

        $ch = curl_init($tokenEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => http_build_query($postData),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json'
            ],
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        $json = json_decode($response, true);
        if ($httpCode === 200 && !empty($json['access_token'])) {
            return [
                'success' => true,
                'access_token' => $json['access_token'],
                'refresh_token' => $json['refresh_token'] ?? $refreshToken, // Preserve existing refresh token if not rotated
                'expires_in' => intval($json['expires_in'] ?? 3600)
            ];
        }

        return [
            'success' => false,
            'error' => 'Token refresh failed: ' . ($json['error_description'] ?? ($json['error'] ?? "HTTP {$httpCode}"))
        ];
    }

    /**
     * Fetch tools/list from remote MCP server using active Bearer token
     */
    public static function fetchRemoteTools(string $serverUrl, ?string $accessToken = null): array {
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json, text/event-stream'
        ];
        if (!empty($accessToken)) {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }

        // 1. Send JSON-RPC initialize
        $initPayload = [
            'jsonrpc' => '2.0',
            'id' => 'init_' . time(),
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2024-11-05',
                'capabilities' => new stdClass(),
                'clientInfo' => ['name' => 'verbose-ai-mcp', 'version' => '1.0.0']
            ]
        ];

        $ch = curl_init($serverUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($initPayload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        curl_exec($ch);

        // 2. Fetch tools/list
        $toolsPayload = [
            'jsonrpc' => '2.0',
            'id' => 'tools_' . time(),
            'method' => 'tools/list',
            'params' => new stdClass()
        ];
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($toolsPayload));
        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        @curl_close($ch);

        $json = self::decodeRpc($raw ?: '');
        $tools = $json['result']['tools'] ?? [];
        if (!empty($tools) && is_array($tools)) {
            return ['success' => true, 'tools' => $tools];
        }

        if ($err || $httpCode >= 400) {
            return ['success' => false, 'error' => $err ?: "HTTP {$httpCode}", 'tools' => []];
        }

        return ['success' => true, 'tools' => []];
    }

    /**
     * Decode a JSON-RPC reply sent as plain JSON or as a server-sent event
     */
    public static function decodeRpc(string $raw): ?array {
        $json = json_decode($raw, true);
        if (is_array($json)) return $json;
        if (preg_match_all('/^data:\s*(\{.*\})\s*$/m', $raw, $m)) {
            foreach ($m[1] as $line) {
                $d = json_decode($line, true);
                if (isset($d['result']) || isset($d['error'])) return $d;
            }
        }
        return null;
    }

    /**
     * Helper to fetch JSON from URL
     */
    private static function fetchJsonUrl(string $url): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => ['Accept: application/json']
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        if ($code === 200 && !empty($res)) {
            return json_decode($res, true) ?: [];
        }
        return [];
    }
}
