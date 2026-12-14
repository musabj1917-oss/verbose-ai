<?php
/**
 * Verbose AI - MCP Connector Service
 * Manages remote MCP connectors, OAuth 2.1 state, token lifecycle,
 * symmetric encryption (AES-256-GCM), and tool discovery.
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/SecurityService.php';
require_once __DIR__ . '/MCPOAuthClient.php';

class MCPConnectorService {

    /**
     * List all MCP connectors (with token status and cached tool counts)
     */
    public static function listConnectors(?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return [];
        Database::ensureMcpConnectorsTables($pdo);

        try {
            // Build query with user filter
            $sql = "SELECT c.id, c.name, c.server_url, c.auth_type, c.oauth_mode, c.scopes, c.status, 
                           c.cached_tools, c.last_connected_at, c.created_at,
                           c.client_id_enc,
                           t.expires_at,
                           CASE WHEN t.access_token_enc IS NOT NULL THEN true ELSE false END as has_token,
                           CASE WHEN t.refresh_token_enc IS NOT NULL THEN true ELSE false END as has_refresh_token
                    FROM mcp_connectors c
                    LEFT JOIN mcp_oauth_tokens t ON t.connector_id = c.id";
            
            $params = [];
            if ($userId !== null) {
                $sql .= " WHERE c.user_id = ?";
                $params[] = $userId;
            }
            
            $sql .= " ORDER BY c.id ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($rows as &$r) {
                if (!empty($r['cached_tools']) && is_string($r['cached_tools'])) {
                    $r['cached_tools'] = json_decode($r['cached_tools'], true) ?: [];
                } else if (!is_array($r['cached_tools'])) {
                    $r['cached_tools'] = [];
                }
                $r['tools_count'] = count($r['cached_tools']);

                // Decrypt client_id for masking
                if (!empty($r['client_id_enc'])) {
                    $rawClientId = SecurityService::decrypt($r['client_id_enc']);
                    if (!empty($rawClientId)) {
                        $len = strlen($rawClientId);
                        $r['client_id_masked'] = $len > 10 ? substr($rawClientId, 0, 6) . '...' . substr($rawClientId, -4) : '••••••••';
                    }
                } else {
                    $r['client_id_masked'] = null;
                }
                unset($r['client_id_enc']);

                // Token validity status
                $r['is_token_expired'] = false;
                if (!empty($r['expires_at'])) {
                    $r['is_token_expired'] = (strtotime($r['expires_at']) <= time());
                }
            }

            return $rows;
        } catch (Exception $e) {
            error_log("Failed to list MCP connectors: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create or update an MCP connector, probe endpoint, register DCR if selected,
     * and generate authorization URL if OAuth 2.1 is required.
     */
    public static function createConnector(array $data, ?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];
        Database::ensureMcpConnectorsTables($pdo);

        $name = trim($data['name'] ?? '');
        $serverUrl = trim($data['server_url'] ?? '');
        $authType = trim($data['auth_type'] ?? 'oauth'); // 'oauth' or 'none'
        $oauthMode = trim($data['oauth_mode'] ?? 'pre_registered'); // 'pre_registered' or 'dcr'
        $userClientId = trim($data['client_id'] ?? '');
        $userClientSecret = trim($data['client_secret'] ?? '');
        $scopes = trim($data['scopes'] ?? '');

        if (empty($name)) {
            return ['success' => false, 'error' => 'Connector name is required'];
        }
        if (empty($serverUrl) || !preg_match('/^https?:\/\//i', $serverUrl)) {
            return ['success' => false, 'error' => 'Valid remote MCP server URL is required (http:// or https://)'];
        }

        // 1. Probe the server to detect OAuth requirements & discover metadata
        $probe = MCPOAuthClient::probeServer($serverUrl);
        $redirectUri = MCPOAuthClient::getRedirectUri();

        // If probe found Google service, enforce pre_registered and default scopes
        if (($probe['provider'] ?? '') === 'google') {
            $oauthMode = 'pre_registered';
            if (empty($scopes)) {
                $scopes = $probe['default_scopes'] ?? 'openid email profile https://www.googleapis.com/auth/gmail.send';
            }
        }

        // If probe found Composio service, enforce authentication
        if (($probe['provider'] ?? '') === 'composio' || stripos($serverUrl, 'composio') !== false) {
            $authType = 'oauth';
            $oauthMode = 'pre_registered';
            if (empty($userClientId) && !empty($userClientSecret)) {
                $userClientId = 'composio-client';
            }
        }

        // Register automatically when the server allows it and no client ID was typed in
        if ($authType === 'oauth' && $userClientId === '' && $userClientSecret === '' && !empty($probe['registration_endpoint'])) {
            $oauthMode = 'dcr';
            if ($scopes === '') {
                $scopes = $probe['default_scopes'] ?? '';
            }
        }

        // Strictly disallow saving protected/non-public servers as 'none'
        if ($authType === 'none' && !empty($probe['requires_auth'])) {
            return [
                'success' => false,
                'error' => "The server '{$name}' is not a public MCP server and requires authentication. Please select 'Sign in now (OAuth 2.1)'."
            ];
        }

        $clientId = $userClientId;
        $clientSecret = $userClientSecret;

        // 2. Handle Dynamic Client Registration (DCR) if requested and supported
        if ($authType === 'oauth' && $oauthMode === 'dcr') {
            $regEndpoint = $probe['registration_endpoint'] ?? null;
            if (empty($regEndpoint)) {
                return [
                    'success' => false,
                    'error' => 'Remote MCP server does not support Dynamic Client Registration (DCR). Please select "Use your own OAuth client".'
                ];
            }
            $dcrRes = MCPOAuthClient::registerClient($regEndpoint, $redirectUri, "Verbose AI - {$name}");
            if (!$dcrRes['success']) {
                return $dcrRes;
            }
            $clientId = $dcrRes['client_id'];
            $clientSecret = $dcrRes['client_secret'] ?? '';
        }

        // 3. For pre-registered OAuth (e.g. Google Gmail MCP), fallback to platform env vars if user omitted credentials
        if ($authType === 'oauth' && $oauthMode === 'pre_registered') {
            if (empty($clientId) && ($probe['provider'] ?? '') === 'google') {
                $clientId = Config::get('GOOGLE_CLIENT_ID', '');
                $clientSecret = Config::get('GOOGLE_CLIENT_SECRET', '');
            }
            if (empty($clientId) && ($probe['provider'] ?? '') !== 'composio') {
                return [
                    'success' => false,
                    'error' => 'OAuth Client ID is required for pre-registered OAuth. Please provide your Client ID or configure GOOGLE_CLIENT_ID in .env.'
                ];
            }
        }

        // Encrypt credentials
        $clientIdEnc = !empty($clientId) ? SecurityService::encrypt($clientId) : null;
        $clientSecretEnc = !empty($clientSecret) ? SecurityService::encrypt($clientSecret) : null;

        try {
            // Insert connector
            $stmt = $pdo->prepare("INSERT INTO mcp_connectors 
                (user_id, name, server_url, auth_type, oauth_mode, client_id_enc, client_secret_enc, scopes, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'disconnected') 
                RETURNING id");
            $stmt->execute([
                $userId,
                $name,
                $serverUrl,
                $authType,
                $oauthMode,
                $clientIdEnc,
                $clientSecretEnc,
                $scopes
            ]);
            $connectorId = intval($stmt->fetchColumn());

            // If No Sign-In mode, test connection immediately
            if ($authType === 'none') {
                $toolRes = MCPOAuthClient::fetchRemoteTools($serverUrl, null);
                $status = $toolRes['success'] ? 'connected' : 'disconnected';
                $cachedTools = $toolRes['success'] ? json_encode($toolRes['tools'], JSON_UNESCAPED_UNICODE) : null;
                $lastConnected = $toolRes['success'] ? date('Y-m-d H:i:s') : null;

                $upStmt = $pdo->prepare("UPDATE mcp_connectors SET status = ?, cached_tools = ?, last_connected_at = ? WHERE id = ?");
                $upStmt->execute([$status, $cachedTools, $lastConnected, $connectorId]);

                return [
                    'success' => true,
                    'connector_id' => $connectorId,
                    'requires_auth' => false,
                    'status' => $status,
                    'tools_count' => count($toolRes['tools'] ?? []),
                    'message' => 'Connected without sign-in successfully.'
                ];
            }

            // Direct API Key / Token credential connection (e.g. Composio API Key or Custom Bearer Token)
            $directToken = !empty($clientSecret) ? $clientSecret : (!empty($clientId) && ($probe['provider'] ?? '') === 'composio' ? $clientId : null);
            if (!empty($directToken) && (empty($probe['authorization_endpoint']) || ($probe['provider'] ?? '') === 'composio')) {
                $toolRes = MCPOAuthClient::fetchRemoteTools($serverUrl, $directToken);
                $status = $toolRes['success'] ? 'connected' : 'pending_auth';
                $cachedTools = $toolRes['success'] ? json_encode($toolRes['tools'], JSON_UNESCAPED_UNICODE) : null;
                $lastConnected = $toolRes['success'] ? date('Y-m-d H:i:s') : null;

                $tokEnc = SecurityService::encrypt($directToken);
                $pdo->prepare("INSERT INTO mcp_oauth_tokens (connector_id, user_id, access_token_enc, scopes) VALUES (?, ?, ?, ?)")
                    ->execute([$connectorId, $userId, $tokEnc, $scopes]);

                $pdo->prepare("UPDATE mcp_connectors SET status = ?, cached_tools = ?, last_connected_at = ? WHERE id = ?")
                    ->execute([$status, $cachedTools, $lastConnected, $connectorId]);

                return [
                    'success' => true,
                    'connector_id' => $connectorId,
                    'requires_auth' => false,
                    'status' => $status,
                    'tools_count' => count($toolRes['tools'] ?? []),
                    'message' => $toolRes['success'] ? 'Authenticated and connected successfully!' : 'Connector saved with credentials.'
                ];
            }

            // 4. Generate PKCE & Authorization URL for OAuth 2.1
            $codeVerifier = SecurityService::generateCodeVerifier();
            $codeChallenge = SecurityService::generateCodeChallenge($codeVerifier);
            $state = SecurityService::generateState();

            // Store state and verifier in mcp_oauth_tokens
            $tokStmt = $pdo->prepare("INSERT INTO mcp_oauth_tokens 
                (connector_id, user_id, code_verifier, state, scopes) 
                VALUES (?, ?, ?, ?, ?)");
            $tokStmt->execute([
                $connectorId,
                $userId,
                $codeVerifier,
                $state,
                $scopes
            ]);

            // Update connector status to pending_auth
            $pdo->prepare("UPDATE mcp_connectors SET status = 'pending_auth' WHERE id = ?")->execute([$connectorId]);

            // Build authorization URL
            $connectorData = [
                'authorization_endpoint' => $probe['authorization_endpoint'] ?? 'https://accounts.google.com/o/oauth2/v2/auth',
                'client_id' => $clientId,
                'scopes' => $scopes
            ];
            $authUrl = MCPOAuthClient::getAuthorizationUrl($connectorData, $redirectUri, $state, $codeChallenge);

            return [
                'success' => true,
                'connector_id' => $connectorId,
                'requires_auth' => true,
                'authorization_url' => $authUrl,
                'redirect_uri' => $redirectUri,
                'message' => 'Connector saved. Please sign in to authenticate.'
            ];

        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Failed to create connector: ' . $e->getMessage()];
        }
    }

    /**
     * Handle OAuth 2.1 callback redirect (code & state)
     */
    public static function handleOAuthCallback(string $code, string $state): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];

        // 1. Look up token row by state
        $stmt = $pdo->prepare("SELECT id, connector_id, user_id, code_verifier, scopes FROM mcp_oauth_tokens WHERE state = ? LIMIT 1");
        $stmt->execute([$state]);
        $tokenRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tokenRow || empty($tokenRow['code_verifier'])) {
            return ['success' => false, 'error' => 'Invalid, expired, or previously used OAuth state parameter.'];
        }

        $connectorId = intval($tokenRow['connector_id']);

        // 2. Load connector details
        $cStmt = $pdo->prepare("SELECT id, name, server_url, auth_type, oauth_mode, client_id_enc, client_secret_enc, scopes FROM mcp_connectors WHERE id = ?");
        $cStmt->execute([$connectorId]);
        $connector = $cStmt->fetch(PDO::FETCH_ASSOC);

        if (!$connector) {
            return ['success' => false, 'error' => 'Associated MCP connector no longer exists.'];
        }

        $clientId = SecurityService::decrypt($connector['client_id_enc'] ?? null) ?: '';
        $clientSecret = SecurityService::decrypt($connector['client_secret_enc'] ?? null) ?: '';

        // Determine token endpoint
        $probe = MCPOAuthClient::probeServer($connector['server_url']);
        $tokenEndpoint = $probe['token_endpoint'] ?? 'https://oauth2.googleapis.com/token';

        $connectorParam = [
            'token_endpoint' => $tokenEndpoint,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'scopes' => $connector['scopes']
        ];

        // 3. Exchange authorization code for tokens using PKCE verifier
        $redirectUri = MCPOAuthClient::getRedirectUri();
        $tokenRes = MCPOAuthClient::exchangeCode($connectorParam, $code, $tokenRow['code_verifier'], $redirectUri);

        if (!$tokenRes['success']) {
            return $tokenRes;
        }

        // 4. Encrypt tokens using AES-256-GCM
        $accessTokenEnc = SecurityService::encrypt($tokenRes['access_token']);
        $refreshTokenEnc = !empty($tokenRes['refresh_token']) ? SecurityService::encrypt($tokenRes['refresh_token']) : null;
        $expiresAt = date('Y-m-d H:i:s', time() + ($tokenRes['expires_in'] ?? 3600));

        // 5. Update token record: clear temporary PKCE state & verifier
        $uTokStmt = $pdo->prepare("UPDATE mcp_oauth_tokens SET 
            access_token_enc = ?,
            refresh_token_enc = COALESCE(?, refresh_token_enc),
            token_type = ?,
            scopes = ?,
            expires_at = ?,
            code_verifier = NULL,
            state = NULL,
            updated_at = CURRENT_TIMESTAMP
            WHERE id = ?");
        $uTokStmt->execute([
            $accessTokenEnc,
            $refreshTokenEnc,
            $tokenRes['token_type'] ?? 'Bearer',
            $tokenRes['scope'] ?? $connector['scopes'],
            $expiresAt,
            $tokenRow['id']
        ]);

        // 6. Fetch remote tools with active bearer token and update connector status
        $toolRes = MCPOAuthClient::fetchRemoteTools($connector['server_url'], $tokenRes['access_token']);
        $cachedTools = $toolRes['success'] ? json_encode($toolRes['tools'], JSON_UNESCAPED_UNICODE) : null;
        $lastConnected = $toolRes['success'] ? date('Y-m-d H:i:s') : null;

        $upCStmt = $pdo->prepare("UPDATE mcp_connectors SET 
            status = 'connected', 
            cached_tools = COALESCE(?, cached_tools), 
            last_connected_at = COALESCE(?, CURRENT_TIMESTAMP),
            updated_at = CURRENT_TIMESTAMP 
            WHERE id = ?");
        $upCStmt->execute([$cachedTools, $lastConnected, $connectorId]);

        return [
            'success' => true,
            'connector_id' => $connectorId,
            'connector_name' => $connector['name'],
            'tools_count' => count($toolRes['tools'] ?? []),
            'message' => 'OAuth authentication completed and remote MCP connector connected successfully!'
        ];
    }

    /**
     * Get a valid, active access token for a connector (auto-refreshes if near expiration)
     */
    public static function getValidAccessToken(int $connectorId): ?string {
        $pdo = Database::getConnection();
        if (!$pdo) return null;

        $stmt = $pdo->prepare("SELECT t.id, t.access_token_enc, t.refresh_token_enc, t.expires_at, 
                                      c.server_url, c.client_id_enc, c.client_secret_enc, c.scopes
                               FROM mcp_oauth_tokens t
                               JOIN mcp_connectors c ON c.id = t.connector_id
                               WHERE t.connector_id = ?
                               LIMIT 1");
        $stmt->execute([$connectorId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || empty($row['access_token_enc'])) {
            return null;
        }

        $expiresAt = !empty($row['expires_at']) ? strtotime($row['expires_at']) : 0;
        $now = time();

        // If token expires within 60 seconds and refresh token is available, refresh it
        if (($expiresAt - $now) < 60 && !empty($row['refresh_token_enc'])) {
            $refreshToken = SecurityService::decrypt($row['refresh_token_enc']);
            if (!empty($refreshToken)) {
                $clientId = SecurityService::decrypt($row['client_id_enc'] ?? null);
                $clientSecret = SecurityService::decrypt($row['client_secret_enc'] ?? null);

                if (empty($clientId) && stripos($row['server_url'], 'google') !== false) {
                    $clientId = Config::get('GOOGLE_CLIENT_ID', '');
                }
                if (empty($clientSecret) && stripos($row['server_url'], 'google') !== false) {
                    $clientSecret = Config::get('GOOGLE_CLIENT_SECRET', '');
                }

                $isGoogle = stripos($row['server_url'], 'google') !== false;
                $tokenEndpoint = 'https://oauth2.googleapis.com/token';
                if (!$isGoogle) {
                    $probe = MCPOAuthClient::probeServer($row['server_url']);
                    $tokenEndpoint = $probe['token_endpoint'] ?? 'https://oauth2.googleapis.com/token';
                }

                $connectorParam = [
                    'token_endpoint' => $tokenEndpoint,
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret
                ];

                $refRes = MCPOAuthClient::refreshToken($connectorParam, $refreshToken);
                if ($refRes['success'] && !empty($refRes['access_token'])) {
                    $newAccessEnc = SecurityService::encrypt($refRes['access_token']);
                    $newRefreshEnc = !empty($refRes['refresh_token']) ? SecurityService::encrypt($refRes['refresh_token']) : $row['refresh_token_enc'];
                    $newExpiresAt = date('Y-m-d H:i:s', time() + ($refRes['expires_in'] ?? 3600));

                    $upStmt = $pdo->prepare("UPDATE mcp_oauth_tokens SET access_token_enc = ?, refresh_token_enc = ?, expires_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $upStmt->execute([$newAccessEnc, $newRefreshEnc, $newExpiresAt, $row['id']]);

                    return $refRes['access_token'];
                }
            }
        }

        return SecurityService::decrypt($row['access_token_enc']);
    }

    /**
     * Explicitly refresh cached tools for an MCP connector (TTL ~10 min or manual refresh)
     */
    public static function refreshConnectorTools(int $connectorId, ?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];

        try {
            // Verify ownership
            $checkStmt = $pdo->prepare("SELECT id, name, server_url, auth_type, status FROM mcp_connectors WHERE id = ?" . ($userId !== null ? " AND user_id = ?" : ""));
            $params = [$connectorId];
            if ($userId !== null) {
                $params[] = $userId;
            }
            $checkStmt->execute($params);
            $conn = $checkStmt->fetch(PDO::FETCH_ASSOC);
            if (!$conn) {
                return ['success' => false, 'error' => 'Connector not found or access denied'];
            }

            $token = null;
            if ($conn['auth_type'] === 'oauth') {
                $token = self::getValidAccessToken($connectorId);
            }

            $toolRes = MCPOAuthClient::fetchRemoteTools($conn['server_url'], $token);
            $tools = is_array($toolRes['tools'] ?? null) ? $toolRes['tools'] : [];
            $status = (!empty($tools) || $toolRes['success']) ? 'connected' : $conn['status'];

            $cachedJson = json_encode($tools, JSON_UNESCAPED_UNICODE);
            $up = $pdo->prepare("UPDATE mcp_connectors SET cached_tools = ?, status = ?, last_connected_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $up->execute([$cachedJson, $status, $connectorId]);

            return [
                'success' => true,
                'connector_id' => $connectorId,
                'name' => $conn['name'],
                'tools_count' => count($tools),
                'tools' => $tools,
                'message' => 'Connector tool cache refreshed successfully.'
            ];
        } catch (Exception $e) {
            error_log("refreshConnectorTools error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Disconnect connector and revoke/delete tokens
     */
    public static function disconnectConnector(int $connectorId, ?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];

        try {
            // Verify ownership
            $checkStmt = $pdo->prepare("SELECT id FROM mcp_connectors WHERE id = ?" . ($userId !== null ? " AND user_id = ?" : ""));
            $params = [$connectorId];
            if ($userId !== null) {
                $params[] = $userId;
            }
            $checkStmt->execute($params);
            if (!$checkStmt->fetch()) {
                return ['success' => false, 'error' => 'Connector not found or access denied'];
            }

            $pdo->prepare("DELETE FROM mcp_oauth_tokens WHERE connector_id = ?")->execute([$connectorId]);
            $pdo->prepare("UPDATE mcp_connectors SET status = 'disconnected', cached_tools = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$connectorId]);
            return ['success' => true, 'id' => $connectorId, 'message' => 'Connector disconnected successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete connector and cascade delete tokens
     */
    public static function deleteConnector(int $connectorId, ?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];

        try {
            // Verify ownership
            $checkStmt = $pdo->prepare("SELECT id FROM mcp_connectors WHERE id = ?" . ($userId !== null ? " AND user_id = ?" : ""));
            $params = [$connectorId];
            if ($userId !== null) {
                $params[] = $userId;
            }
            $checkStmt->execute($params);
            if (!$checkStmt->fetch()) {
                return ['success' => false, 'error' => 'Connector not found or access denied'];
            }

            $pdo->prepare("DELETE FROM mcp_connectors WHERE id = ?")->execute([$connectorId]);
            return ['success' => true, 'id' => $connectorId, 'message' => 'Connector removed successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
