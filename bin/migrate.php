<?php
/**
 * Verbose AI - Database Schema Migrations
 */

require_once __DIR__ . '/../src/Database.php';

echo "Running migrations on Neon Postgres...\n";

$pdo = Database::getConnection();
if (!$pdo) {
    echo "Error: Database unreachable. Check DATABASE_URL.\n";
    exit(1);
}

$queries = [
    "CREATE EXTENSION IF NOT EXISTS vector;",
    "CREATE TABLE IF NOT EXISTS users (
        id SERIAL PRIMARY KEY,
        email VARCHAR(255) UNIQUE NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE TABLE IF NOT EXISTS books (
        id SERIAL PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        author VARCHAR(255) DEFAULT 'Unknown',
        description TEXT,
        chunks_count INT DEFAULT 0,
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE TABLE IF NOT EXISTS book_chunks (
        id SERIAL PRIMARY KEY,
        book_id INT REFERENCES books(id) ON DELETE CASCADE,
        chapter_title VARCHAR(255) DEFAULT 'Section 1',
        section_number INT DEFAULT 1,
        chunk_text TEXT NOT NULL,
        chunk_index INT DEFAULT 1,
        embedding vector(768),
        created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE INDEX IF NOT EXISTS idx_book_chunks_book_id ON book_chunks(book_id);",
    "ALTER TABLE book_chunks ADD COLUMN IF NOT EXISTS embedding vector(768);",
    "CREATE INDEX IF NOT EXISTS idx_book_chunks_embedding ON book_chunks USING hnsw (embedding vector_cosine_ops);",
    "CREATE TABLE IF NOT EXISTS ai_usage_log (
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
    );",
    "CREATE INDEX IF NOT EXISTS idx_ai_usage_ts ON ai_usage_log(ts);",
    "CREATE INDEX IF NOT EXISTS idx_ai_usage_provider ON ai_usage_log(provider);",
    "CREATE INDEX IF NOT EXISTS idx_ai_usage_status ON ai_usage_log(status);",
    "CREATE INDEX IF NOT EXISTS idx_ai_usage_tier ON ai_usage_log(tier);",
    "CREATE INDEX IF NOT EXISTS idx_ai_usage_user ON ai_usage_log(user_id);",
    "CREATE TABLE IF NOT EXISTS issue_log (
        id SERIAL PRIMARY KEY,
        user_id INT,
        type VARCHAR(50) NOT NULL,
        short_error_code VARCHAR(100) NOT NULL,
        details TEXT,
        ts TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE INDEX IF NOT EXISTS idx_issue_log_ts ON issue_log(ts);",
    "CREATE INDEX IF NOT EXISTS idx_issue_log_type ON issue_log(type);",
    "CREATE INDEX IF NOT EXISTS idx_issue_log_user ON issue_log(user_id);",
    "CREATE TABLE IF NOT EXISTS ai_summary_cache (
        id SERIAL PRIMARY KEY,
        time_range VARCHAR(20) NOT NULL,
        summary TEXT NOT NULL,
        created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE INDEX IF NOT EXISTS idx_ai_summary_created_at ON ai_summary_cache(created_at);",
    "CREATE TABLE IF NOT EXISTS provider_quota_state (
        provider VARCHAR(50) PRIMARY KEY,
        limit_requests INT,
        remaining_requests INT,
        limit_tokens INT,
        remaining_tokens INT,
        reset_at TIMESTAMP WITH TIME ZONE,
        updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "CREATE TABLE IF NOT EXISTS analytics_events (
        id SERIAL PRIMARY KEY,
        ts TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
        vid VARCHAR(64) NOT NULL,
        user_id INT,
        event_type VARCHAR(50) NOT NULL,
        event_data JSONB
    );",
    "CREATE INDEX IF NOT EXISTS idx_analytics_ts ON analytics_events(ts);",
    "CREATE INDEX IF NOT EXISTS idx_analytics_vid ON analytics_events(vid);",
    "CREATE INDEX IF NOT EXISTS idx_analytics_user ON analytics_events(user_id);",
    "CREATE INDEX IF NOT EXISTS idx_analytics_type ON analytics_events(event_type);",
    "CREATE TABLE IF NOT EXISTS user_visitor_links (
        id SERIAL PRIMARY KEY,
        user_id INT NOT NULL,
        vid VARCHAR(64) NOT NULL,
        linked_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT uq_user_vid UNIQUE (user_id, vid)
    );",
    "CREATE INDEX IF NOT EXISTS idx_uv_links_vid ON user_visitor_links(vid);",
    "CREATE INDEX IF NOT EXISTS idx_uv_links_user ON user_visitor_links(user_id);",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS google_id VARCHAR(255);",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS name VARCHAR(255);",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar_url TEXT;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_provider VARCHAR(50) DEFAULT 'local';",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS is_unlimited BOOLEAN DEFAULT false;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS quota_credits_total INT DEFAULT 1000;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS quota_credits_used INT DEFAULT 0;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS selected_tier VARCHAR(20) DEFAULT 'medium';",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS is_premium BOOLEAN DEFAULT false;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS premium_expires_at TIMESTAMP WITH TIME ZONE;",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS phone VARCHAR(50);",
    "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_google_id ON users(google_id) WHERE google_id IS NOT NULL;",
    "CREATE TABLE IF NOT EXISTS telebirr_receipts (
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
        created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
    );",
    "ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS verified_via VARCHAR(50) DEFAULT 'portal';",
    "ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS receipt_image TEXT;",
    "ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS raw_details TEXT;",
    "ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS payment_date VARCHAR(100);",
    "ALTER TABLE telebirr_receipts ADD COLUMN IF NOT EXISTS status VARCHAR(50) DEFAULT 'claimed';",
    "CREATE INDEX IF NOT EXISTS idx_telebirr_tx ON telebirr_receipts(transaction_id);"
];

foreach ($queries as $idx => $sql) {
    try {
        $pdo->exec($sql);
        echo "Step " . ($idx + 1) . " executed successfully.\n";
    } catch (Exception $e) {
        echo "Step " . ($idx + 1) . " error: " . $e->getMessage() . "\n";
    }
}

echo "Database migrations completed successfully.\n";
