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
                    PDO::ATTR_TIMEOUT => 20,
                    PDO::ATTR_EMULATE_PREPARES => true
                ]);
                self::$pdo->exec("CREATE EXTENSION IF NOT EXISTS vector;");
                self::ensureMcpServersTable(self::$pdo);
                self::ensureAIOverviewTables(self::$pdo);
                self::ensureAnalyticsTables(self::$pdo);
                self::ensureSearchSchema(self::$pdo);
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

    private static bool $aiOverviewEnsured = false;
    private static bool $analyticsEnsured = false;

    public static function ensureAIOverviewTables($pdo) {
        if (self::$aiOverviewEnsured || !$pdo) return;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS ai_usage_log (
                    id SERIAL PRIMARY KEY,
                    ts TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                    provider VARCHAR(50) NOT NULL,
                    model VARCHAR(100) NOT NULL,
                    tier VARCHAR(20) DEFAULT 'medium',
                    user_id INT,
                    status VARCHAR(20) NOT NULL,
                    http_code INT DEFAULT 200,
                    latency_ms INT DEFAULT 0,
                    tokens_in INT DEFAULT 0,
                    tokens_out INT DEFAULT 0,
                    error_type VARCHAR(100)
                );
                CREATE INDEX IF NOT EXISTS idx_ai_usage_ts ON ai_usage_log(ts);
                CREATE INDEX IF NOT EXISTS idx_ai_usage_provider ON ai_usage_log(provider);
                CREATE INDEX IF NOT EXISTS idx_ai_usage_status ON ai_usage_log(status);
                CREATE INDEX IF NOT EXISTS idx_ai_usage_tier ON ai_usage_log(tier);
                CREATE INDEX IF NOT EXISTS idx_ai_usage_user ON ai_usage_log(user_id);

                CREATE TABLE IF NOT EXISTS issue_log (
                    id SERIAL PRIMARY KEY,
                    user_id INT,
                    type VARCHAR(50) NOT NULL,
                    short_error_code VARCHAR(100) NOT NULL,
                    details TEXT,
                    ts TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_issue_log_ts ON issue_log(ts);
                CREATE INDEX IF NOT EXISTS idx_issue_log_type ON issue_log(type);
                CREATE INDEX IF NOT EXISTS idx_issue_log_user ON issue_log(user_id);

                CREATE TABLE IF NOT EXISTS ai_summary_cache (
                    id SERIAL PRIMARY KEY,
                    time_range VARCHAR(20) NOT NULL,
                    summary TEXT NOT NULL,
                    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_ai_summary_created_at ON ai_summary_cache(created_at);

                CREATE TABLE IF NOT EXISTS provider_quota_state (
                    provider VARCHAR(50) PRIMARY KEY,
                    limit_requests INT,
                    remaining_requests INT,
                    limit_tokens INT,
                    remaining_tokens INT,
                    reset_at TIMESTAMP WITH TIME ZONE,
                    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                );
            ");
            self::$aiOverviewEnsured = true;
        } catch (Exception $e) {
            error_log("Failed to ensure ai_overview tables: " . $e->getMessage());
        }
    }

    public static function ensureAnalyticsTables($pdo) {
        if (self::$analyticsEnsured || !$pdo) return;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS analytics_events (
                    id SERIAL PRIMARY KEY,
                    ts TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                    vid VARCHAR(64) NOT NULL,
                    user_id INT,
                    event_type VARCHAR(50) NOT NULL,
                    event_data JSONB
                );
                CREATE INDEX IF NOT EXISTS idx_analytics_ts ON analytics_events(ts);
                CREATE INDEX IF NOT EXISTS idx_analytics_vid ON analytics_events(vid);
                CREATE INDEX IF NOT EXISTS idx_analytics_user ON analytics_events(user_id);
                CREATE INDEX IF NOT EXISTS idx_analytics_type ON analytics_events(event_type);

                CREATE TABLE IF NOT EXISTS user_visitor_links (
                    id SERIAL PRIMARY KEY,
                    user_id INT NOT NULL,
                    vid VARCHAR(64) NOT NULL,
                    linked_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT uq_user_vid UNIQUE (user_id, vid)
                );
                CREATE INDEX IF NOT EXISTS idx_uv_links_vid ON user_visitor_links(vid);
                CREATE INDEX IF NOT EXISTS idx_uv_links_user ON user_visitor_links(user_id);
            ");
            self::$analyticsEnsured = true;
        } catch (Exception $e) {
            error_log("Failed to ensure analytics tables: " . $e->getMessage());
        }
    }

    public static function ensureSearchSchema($pdo) {
        if (!$pdo) return;
        try {
            // Add search/discovery columns to books table
            $pdo->exec("ALTER TABLE books ADD COLUMN IF NOT EXISTS subject VARCHAR(100)");
            $pdo->exec("ALTER TABLE books ADD COLUMN IF NOT EXISTS grade_level VARCHAR(50)");
            $pdo->exec("ALTER TABLE books ADD COLUMN IF NOT EXISTS slug VARCHAR(255)");
            $pdo->exec("ALTER TABLE books ADD COLUMN IF NOT EXISTS visibility VARCHAR(32) DEFAULT 'public'");
            $pdo->exec("ALTER TABLE books ADD COLUMN IF NOT EXISTS owner_id INT");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_books_visibility ON books(visibility)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_books_subject_grade ON books(subject, grade_level)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_books_slug ON books(slug)");

            // Add permission columns to book_chunks table
            $pdo->exec("ALTER TABLE book_chunks ADD COLUMN IF NOT EXISTS visibility VARCHAR(32) DEFAULT 'public'");
            $pdo->exec("ALTER TABLE book_chunks ADD COLUMN IF NOT EXISTS owner_id INT");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_book_chunks_visibility ON book_chunks(visibility)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_book_chunks_owner ON book_chunks(owner_id)");

            // Unique index for guest_usage ON CONFLICT clause
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_guest_usage_unique ON guest_usage(ip_address, action_type, usage_date)");

            // Telebirr receipt admin review columns
            $pdo->exec("ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS admin_approved_by VARCHAR(255)");
            $pdo->exec("ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS admin_approved_at TIMESTAMP WITH TIME ZONE");
            $pdo->exec("ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS admin_note TEXT");
        } catch (Exception $e) {
            error_log("Failed to ensure search schema: " . $e->getMessage());
        }
    }
}
