<?php
/**
 * Verbose AI - Neon Postgres PDO Wrapper with pgvector support
 */

require_once __DIR__ . '/Config.php';

class Database {
    private static $pdo = null;

    public static function getConnection() {
        if (self::$pdo !== null) {
            try {
                self::$pdo->query('SELECT 1');
                return self::$pdo;
            } catch (Exception $e) {
                self::$pdo = null;
            }
        }

        $databaseUrl = Config::get('DATABASE_URL');
        if (!$databaseUrl) {
            $host = Config::get('DB_HOST', 'localhost');
            $port = Config::get('DB_PORT', '5432');
            $dbname = Config::get('DB_NAME', 'verbose_db');
            $user = Config::get('DB_USER', 'postgres');
            $pass = Config::get('DB_PASS', '');
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode=require";
        } else {
            $dbparts = parse_url($databaseUrl);
            $host = $dbparts['host'] ?? 'localhost';
            $port = $dbparts['port'] ?? '5432';
            $dbname = ltrim($dbparts['path'] ?? 'verbose_db', '/');
            $user = $dbparts['user'] ?? '';
            $pass = $dbparts['pass'] ?? '';
            // If host has -pooler, verify DNS or fallback to direct endpoint
            if (strpos($host, '-pooler.') !== false) {
                if (gethostbyname($host) === $host) {
                    $host = str_replace('-pooler.', '.', $host);
                }
            }
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode=require";
        }

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                self::$pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 20
                ]);
                self::$pdo->exec("CREATE EXTENSION IF NOT EXISTS vector;");
                self::ensureMcpServersTable(self::$pdo);
                return self::$pdo;
            } catch (Exception $e) {
                if ($attempt === 3) {
                    error_log("Database connection error: " . $e->getMessage());
                    return null;
                }
                sleep(2);
            }
        }
        return null;
    }

    private static bool $mcpConnectorsEnsured = false;
    private static bool $mcpServersEnsured = false;

    public static function ensureMcpConnectorsTables($pdo) {
        if (self::$mcpConnectorsEnsured) return;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS mcp_connectors (
                    id SERIAL PRIMARY KEY,
                    user_id INT,
                    name VARCHAR(255) NOT NULL,
                    server_url TEXT NOT NULL,
                    auth_type VARCHAR(32) DEFAULT 'oauth',
                    oauth_mode VARCHAR(32) DEFAULT 'pre_registered',
                    client_id_enc TEXT,
                    client_secret_enc TEXT,
                    scopes TEXT,
                    status VARCHAR(32) DEFAULT 'disconnected',
                    cached_tools JSONB,
                    last_connected_at TIMESTAMP,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );

                CREATE TABLE IF NOT EXISTS mcp_oauth_tokens (
                    id SERIAL PRIMARY KEY,
                    connector_id INT REFERENCES mcp_connectors(id) ON DELETE CASCADE,
                    user_id INT,
                    access_token_enc TEXT,
                    refresh_token_enc TEXT,
                    token_type VARCHAR(32) DEFAULT 'Bearer',
                    scopes TEXT,
                    expires_at TIMESTAMP,
                    code_verifier TEXT,
                    state TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );

                CREATE INDEX IF NOT EXISTS idx_mcp_connectors_user ON mcp_connectors(user_id);
                CREATE INDEX IF NOT EXISTS idx_mcp_oauth_tokens_connector ON mcp_oauth_tokens(connector_id);
                CREATE INDEX IF NOT EXISTS idx_mcp_oauth_tokens_state ON mcp_oauth_tokens(state);
            ");
            self::$mcpConnectorsEnsured = true;
        } catch (Exception $e) {
            error_log("Failed to ensure mcp_connectors tables: " . $e->getMessage());
        }
    }

    public static function ensureMcpServersTable($pdo) {
        if (self::$mcpServersEnsured) return;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS mcp_servers (
                    id SERIAL PRIMARY KEY,
                    name VARCHAR(255) NOT NULL,
                    url TEXT NOT NULL,
                    transport VARCHAR(32) DEFAULT 'http',
                    api_key TEXT,
                    is_active BOOLEAN DEFAULT true,
                    cached_tools JSONB,
                    last_connected_at TIMESTAMP,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    auth_type VARCHAR(32) DEFAULT 'none',
                    oauth_client_id TEXT,
                    oauth_scopes TEXT,
                    oauth_authorize_url TEXT,
                    oauth_email VARCHAR(255),
                    oauth_access_token TEXT,
                    oauth_refresh_token TEXT,
                    oauth_token_expires_at TIMESTAMP
                );
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS auth_type VARCHAR(32) DEFAULT 'none';
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_client_id TEXT;
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_scopes TEXT;
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_authorize_url TEXT;
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_email VARCHAR(255);
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_access_token TEXT;
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_refresh_token TEXT;
                ALTER TABLE mcp_servers ADD COLUMN IF NOT EXISTS oauth_token_expires_at TIMESTAMP;
            ");
            self::$mcpServersEnsured = true;
        } catch (Exception $e) {
            error_log("Failed to ensure mcp_servers table: " . $e->getMessage());
        }
    }
}
