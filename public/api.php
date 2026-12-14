<?php
error_reporting(E_ALL & ~E_DEPRECATED);
header('Content-Type: application/json');

// --- Backend hardening: always return JSON, never a crash/HTML error page ---
function jsonApiError(string $message, int $httpCode = 500): void {
    if (!headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

set_exception_handler(function ($e) {
    jsonApiError('Server error: ' . $e->getMessage(), 500);
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        jsonApiError('Server error: ' . ($err['message'] ?? 'Unknown fatal error'), 500);
    }
});

require_once __DIR__ . '/../src/BookService.php';
require_once __DIR__ . '/../src/Embedder.php';
require_once __DIR__ . '/../src/AIService.php';
require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/MCPService.php';

// --- Missing environment variable check ---
$requiredEnv = ['DATABASE_URL', 'GROQ_API_KEY', 'OPENROUTER_API_KEY', 'GEMINI_API_KEY', 'NVIDIA_API_KEY'];
$missing = array_filter($requiredEnv, fn($k) => empty(Config::get($k)));
if (!empty($missing)) {
    jsonApiError('Server not configured: missing ' . implode(', ', $missing), 500);
}

$action = $_GET['action'] ?? '';
$bookService = new BookService();
$aiService = new AIService();
$mcpService = new MCPService();

if ($action === 'migrate') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database unreachable']);
        exit;
    }
    try { $pdo->exec("CREATE EXTENSION IF NOT EXISTS vector;"); } catch (Exception $e) {}
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id SERIAL PRIMARY KEY,
            email VARCHAR(255) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS books (
            id SERIAL PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            author VARCHAR(255) DEFAULT 'Unknown',
            description TEXT,
            chunks_count INT DEFAULT 0,
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS book_chunks (
            id SERIAL PRIMARY KEY,
            book_id INT REFERENCES books(id) ON DELETE CASCADE,
            chapter_title VARCHAR(255) DEFAULT 'Section 1',
            section_number INT DEFAULT 1,
            chunk_text TEXT NOT NULL,
            chunk_index INT DEFAULT 1,
            embedding vector(768),
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("ALTER TABLE book_chunks ADD COLUMN IF NOT EXISTS embedding vector(768);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_book_chunks_book_id ON book_chunks(book_id);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_book_chunks_embedding ON book_chunks USING hnsw (embedding vector_cosine_ops);");
        echo json_encode(['success' => true, 'message' => 'Database schema migrated successfully']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'ingest_book') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];

    $title = trim($_POST['title'] ?? ($input['title'] ?? ''));
    $author = trim($_POST['author'] ?? ($input['author'] ?? 'Unknown'));
    $description = trim($_POST['description'] ?? ($input['description'] ?? 'Curated library volume.'));
    $content = trim($_POST['content'] ?? ($input['content'] ?? ''));

    // Handle uploaded file if present
    if (empty($content) && !empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $fileText = file_get_contents($_FILES['file']['tmp_name']);
        if ($fileText !== false) {
            $content = $fileText;
            if (empty($title)) {
                $title = pathinfo($_FILES['file']['name'], PATHINFO_FILENAME);
            }
        }
    }

    if (empty($title) || empty($content)) {
        echo json_encode(['success' => false, 'error' => 'Title and book content are required.']);
        exit;
    }

    $paragraphs = preg_split('/\n\s*\n/', $content);
    $chunks = [];
    $currentChunk = "";
    foreach ($paragraphs as $p) {
        $p = trim($p);
        if (empty($p)) continue;
        if (strlen($currentChunk) + strlen($p) > 1500) {
            $chunks[] = $currentChunk;
            $currentChunk = $p;
        } else {
            $currentChunk .= ($currentChunk ? "\n\n" : "") . $p;
        }
    }
    if ($currentChunk) {
        $chunks[] = $currentChunk;
    }
    if (empty($chunks)) {
        $chunks[] = $content;
    }

    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database connection failed. Check DATABASE_URL.']);
        exit;
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS books (
            id SERIAL PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            author VARCHAR(255) DEFAULT 'Unknown',
            description TEXT,
            chunks_count INT DEFAULT 0,
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS book_chunks (
            id SERIAL PRIMARY KEY,
            book_id INT REFERENCES books(id) ON DELETE CASCADE,
            chapter_title VARCHAR(255) DEFAULT 'Section 1',
            section_number INT DEFAULT 1,
            chunk_text TEXT NOT NULL,
            chunk_index INT DEFAULT 1,
            embedding vector(768),
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("ALTER TABLE book_chunks ADD COLUMN IF NOT EXISTS embedding vector(768);");

        // Embed chunks for semantic search. Time-boxed so a large book can't hit the function timeout;
        // chunks left without a vector are filled later by bin/backfill_embeddings.php.
        $embeddings = [];
        $embedDeadline = microtime(true) + 7.0;
        foreach (array_chunk(array_keys($chunks), 32) as $keyBatch) {
            $vecs = null;
            if (microtime(true) < $embedDeadline) {
                $texts = [];
                foreach ($keyBatch as $k) {
                    $texts[] = $chunks[$k];
                }
                $vecs = Embedder::embedBatch($texts);
            }
            foreach ($keyBatch as $pos => $k) {
                $embeddings[$k] = $vecs ? Embedder::toLiteral($vecs[$pos]) : null;
            }
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO books (title, author, description, chunks_count, is_active) VALUES (?, ?, ?, ?, true) RETURNING id");
        $stmt->execute([$title, $author, $description, count($chunks)]);
        $bookId = $stmt->fetchColumn();

        $chunkStmt = $pdo->prepare("INSERT INTO book_chunks (book_id, chapter_title, section_number, chunk_text, chunk_index, embedding) VALUES (?, ?, ?, ?, ?, CAST(? AS vector))");
        foreach ($chunks as $idx => $chunkText) {
            $chapterTitle = "Section " . ($idx + 1);
            $chunkStmt->execute([$bookId, $chapterTitle, $idx + 1, $chunkText, $idx + 1, $embeddings[$idx] ?? null]);
        }
        $pdo->commit();

        echo json_encode([
            'success' => true,
            'book_id' => $bookId,
            'title' => $title,
            'author' => $author,
            'chunks_count' => count($chunks),
            'embedded_chunks' => count(array_filter($embeddings))
        ]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($action === 'get_books') { echo json_encode(['success' => true, 'books' => $bookService->getBooks()]); exit; }
if ($action === 'google_config') {
    echo json_encode([
        'success' => true,
        'configured' => AuthService::isGoogleConfigured(),
        'client_id' => AuthService::getGoogleClientId(),
        'redirect_uri' => AuthService::getGoogleRedirectUri()
    ]);
    exit;
}
if ($action === 'google_auth_url') {
    if (!AuthService::isGoogleConfigured()) {
        echo json_encode(['success' => false, 'error' => 'Google OAuth is not configured in .env']);
        exit;
    }
    echo json_encode(['success' => true, 'url' => AuthService::getGoogleAuthUrl()]);
    exit;
}
if ($action === 'google_verify_token') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $credential = $input['credential'] ?? '';
    if (empty($credential)) {
        echo json_encode(['success' => false, 'error' => 'Missing Google credential token.']);
        exit;
    }
    $result = AuthService::verifyAndLoginGoogleIdToken($credential);
    echo json_encode($result);
    exit;
}
if ($action === 'user_profile') {
    $profile = AuthService::getCurrentUserProfile();
    if (!$profile) {
        echo json_encode(['success' => false, 'error' => 'Not authenticated']);
        exit;
    }
    echo json_encode(['success' => true, 'user' => $profile]);
    exit;
}
if ($action === 'get_quota') {
    $email = AuthService::getCurrentUser();
    $quota = AuthService::getQuotaStatus($email);
    echo json_encode(array_merge(['success' => true], $quota));
    exit;
}
if ($action === 'set_tier') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $tier = AIService::normalizeTier($input['tier'] ?? 'medium');
    $email = AuthService::getCurrentUser();
    $saved = AuthService::setUserTier($email, $tier);
    echo json_encode(['success' => $saved, 'tier' => $tier]);
    exit;
}
if ($action === 'verify_telebirr') {
    try {
        $rawInput = file_get_contents('php://input');
        $input = json_decode($rawInput, true) ?: [];
        $txId = trim($input['transaction_id'] ?? $input['tx_id'] ?? '');
        $receiptImage = $input['receipt_image'] ?? $input['image'] ?? null;
        $claimedAmount = floatval($input['amount'] ?? 0.0);
        $email = AuthService::getCurrentUser();
        if (!$email) {
            echo json_encode(['success' => false, 'error' => 'Please sign in to upgrade to Premium.']);
            exit;
        }
        $res = AuthService::verifyAndActivateTelebirr($txId, $email, $receiptImage, $claimedAmount);
        echo json_encode($res);
    } catch (Throwable $t) {
        error_log("verify_telebirr error: " . $t->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'An unexpected server error occurred while verifying your payment. Please try again.'
        ]);
    }
    exit;
}
if ($action === 'analyze_photo') {
    // Guest daily usage limit check
    $tier = AIService::normalizeTier($_GET['tier'] ?? 'medium');
    $currentUser = AuthService::getCurrentUserProfile();
    $userEmail = $currentUser['email'] ?? AuthService::getCurrentUser();
    if (!$userEmail) {
        $ip = AuthService::getClientIp();
        $guestCheck = AuthService::checkGuestAllowed($ip, 'analyze_photo');
        if (!$guestCheck['allowed']) {
            echo json_encode([
                'success' => false,
                'quota_exceeded' => true,
                'guest_limit' => true,
                'error' => $guestCheck['error'],
                'credits_remaining' => 0,
                'tier' => $tier
            ]);
            exit;
        }
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $image = $input['image'] ?? null;
    $query = trim($input['query'] ?? $input['prompt'] ?? '');
    $tier = AIService::normalizeTier($input['tier'] ?? $tier);
    $bookId = $input['book_id'] ?? null;

    $currentUser = AuthService::getCurrentUserProfile();
    $userEmail = $currentUser['email'] ?? AuthService::getCurrentUser();
    $isUnlimited = !empty($currentUser['is_unlimited']);

    $activeBook = null;
    if (!empty($bookId)) {
        $books = $bookService->getBooks();
        foreach ($books as $b) {
            if ($b['id'] == $bookId) {
                $activeBook = $b;
                break;
            }
        }
    }
    $bookTitle = $activeBook ? $activeBook['title'] : null;
    $citations = $activeBook ? $bookService->getGroundedChunks($bookId, $query) : [];

    // Pre-flight check before running scan
    $turnCheck = AuthService::checkTurnAllowed($userEmail, $tier);
    if (!$turnCheck['allowed']) {
        echo json_encode([
            'success' => false,
            'quota_exceeded' => true,
            'error' => $turnCheck['error'],
            'credits_remaining' => $turnCheck['credits_remaining'] ?? 0,
            'tier' => $tier
        ]);
        exit;
    }

    $result = $aiService->analyzePhoto($image, $query, $tier, $isUnlimited, $bookTitle, $citations);
    $outputTokens = $result['tokens_out'] ?? (int)ceil(mb_strlen($result['answer'] ?? $result['transcription'] ?? '', 'UTF-8') / 4);
    $quotaDeduction = AuthService::deductOutputCredits($userEmail, $outputTokens, $result['answer'] ?? '', $tier);

    if (!$userEmail) {
        $ip = AuthService::getClientIp();
        AuthService::incrementGuestUsage($ip, 'analyze_photo');
    }

    $result['quota'] = [
        'is_unlimited' => $quotaDeduction['is_unlimited'] ?? false,
        'is_premium' => $quotaDeduction['is_premium'] ?? false,
        'cost' => $quotaDeduction['cost'] ?? 0,
        'credits_remaining' => $quotaDeduction['credits_remaining'] ?? 0,
        'tier' => $tier
    ];
    echo json_encode($result);
    exit;
}
if ($action === 'auth') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $mode = $input['mode'] ?? 'signin';
    $result = AuthService::handleAuth($email, $password, $mode);
    if (!empty($result['success']) && !empty($_COOKIE['verbose_vid'])) {
        require_once __DIR__ . '/../src/AnalyticsService.php';
        $uid = AuthService::getCurrentUserId();
        if ($uid) {
            AnalyticsService::linkUserVid($uid, $_COOKIE['verbose_vid']);
        }
    }
    echo json_encode($result);
    exit;
}
if ($action === 'delete_book') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    $bookId = $input['book_id'] ?? null;
    if (!$bookId) {
        echo json_encode(['success' => false, 'error' => 'Book ID required.']);
        exit;
    }
    $pdo = Database::getConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
            $stmt->execute([$bookId]);
            echo json_encode(['success' => true]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
    echo json_encode(['success' => false, 'error' => 'Database unreachable.']);
    exit;
}

if ($action === 'get_admin_stats') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database unreachable']);
        exit;
    }
    try {
        $bookCount = intval($pdo->query("SELECT COUNT(*) FROM books")->fetchColumn() ?: 0);
        $totalChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
        $embeddedChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NOT NULL")->fetchColumn() ?: 0);
        $unembeddedChunks = max(0, $totalChunks - $embeddedChunks);
        $pct = $totalChunks > 0 ? round(($embeddedChunks / $totalChunks) * 100, 1) : 100.0;

        echo json_encode([
            'success' => true,
            'total_books' => $bookCount,
            'total_chunks' => $totalChunks,
            'embedded_chunks' => $embeddedChunks,
            'unembedded_chunks' => $unembeddedChunks,
            'embedding_pct' => $pct,
            'services' => [
                'database' => 'CONNECTED',
                'pgvector' => true,
                'gemini' => !empty(Config::get('GEMINI_API_KEY')),
                'groq' => !empty(Config::get('GROQ_API_KEY')),
                'openrouter' => !empty(Config::get('OPENROUTER_API_KEY'))
            ]
        ]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($action === 'get_book_chunks') {
    $bookId = intval($_GET['book_id'] ?? 0);
    if (!$bookId) {
        echo json_encode(['success' => false, 'error' => 'Book ID required']);
        exit;
    }
    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database unreachable']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("SELECT id, chapter_title, section_number, chunk_index, 
            chunk_text, LENGTH(chunk_text) as char_length,
            (CASE WHEN embedding IS NOT NULL THEN true ELSE false END) as is_embedded
            FROM book_chunks WHERE book_id = :book_id ORDER BY id ASC LIMIT 200");
        $stmt->execute([':book_id' => $bookId]);
        $chunks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode(['success' => true, 'chunks' => $chunks]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($action === 'backfill_embeddings') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database unreachable']);
        exit;
    }
    try {
        $rows = $pdo->query("SELECT id, chunk_text FROM book_chunks WHERE embedding IS NULL ORDER BY id ASC LIMIT 32")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (empty($rows)) {
            $totalChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
            echo json_encode([
                'success' => true,
                'processed' => 0,
                'remaining' => 0,
                'total_chunks' => $totalChunks,
                'message' => 'All chunks are vectorized!'
            ]);
            exit;
        }

        $texts = [];
        foreach ($rows as $r) {
            $texts[] = $r['chunk_text'];
        }

        $vecs = Embedder::embedBatch($texts);
        if (!$vecs) {
            echo json_encode(['success' => false, 'error' => 'Embedding API call failed. Verify OPENROUTER_API_KEY or GEMINI_API_KEY.']);
            exit;
        }

        $updateStmt = $pdo->prepare("UPDATE book_chunks SET embedding = CAST(? AS vector) WHERE id = ?");
        $processed = 0;
        foreach ($rows as $pos => $r) {
            if (isset($vecs[$pos])) {
                $updateStmt->execute([Embedder::toLiteral($vecs[$pos]), $r['id']]);
                $processed++;
            }
        }

        $remaining = intval($pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NULL")->fetchColumn() ?: 0);
        $totalChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
        $embedded = $totalChunks - $remaining;
        $pct = $totalChunks > 0 ? round(($embedded / $totalChunks) * 100, 1) : 100.0;

        echo json_encode([
            'success' => true,
            'processed' => $processed,
            'remaining' => $remaining,
            'embedded_chunks' => $embedded,
            'total_chunks' => $totalChunks,
            'embedding_pct' => $pct,
            'message' => "Embedded {$processed} chunks. {$remaining} remaining."
        ]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($action === 'mcp_servers') {
    $servers = $mcpService->listServers();
    foreach ($servers as &$s) {
        unset($s['api_key']);
    }
    $totalTools = count($mcpService->getAllActiveTools());
    echo json_encode([
        'success' => true,
        'servers' => $servers,
        'total_tools' => $totalTools
    ]);
    exit;
}

if ($action === 'save_mcp_server') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $res = $mcpService->saveServer($input);
    echo json_encode($res);
    exit;
}

if ($action === 'delete_mcp_server') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $id = intval($input['id'] ?? ($_GET['id'] ?? 0));
    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'Server ID required']);
        exit;
    }
    $res = $mcpService->deleteServer($id);
    echo json_encode($res);
    exit;
}

if ($action === 'test_mcp_server') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $url = trim($input['url'] ?? '');
    $apiKey = $input['api_key'] ?? null;
    $transport = trim($input['transport'] ?? 'http');
    $authType = trim($input['auth_type'] ?? 'none');
    $oauthToken = $input['oauth_token'] ?? null;
    $oauthEmail = $input['oauth_email'] ?? null;
    if (empty($url)) {
        echo json_encode(['success' => false, 'error' => 'URL is required']);
        exit;
    }
    $res = $mcpService->testServerConnection($url, $apiKey, $transport, $authType, $oauthToken, $oauthEmail);
    echo json_encode($res);
    exit;
}

if ($action === 'disconnect_mcp_oauth') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $id = intval($input['id'] ?? ($_GET['id'] ?? 0));
    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'Server ID required']);
        exit;
    }
    $res = $mcpService->disconnectServerOAuth($id);
    echo json_encode($res);
    exit;
}

if ($action === 'toggle_mcp_server') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $id = intval($input['id'] ?? 0);
    $isActive = !empty($input['is_active']);
    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'Server ID required']);
        exit;
    }
    $res = $mcpService->toggleServer($id, $isActive);
    echo json_encode($res);
    exit;
}

if ($action === 'mcp_internal_tools') {
    echo json_encode([
        'success' => true,
        'tools' => $mcpService->getToolDefinitions()
    ]);
    exit;
}

// Resume an agent run that is waiting on user confirmation (state_token).
if ($action === 'resume_agent') {
    $currentUser = AuthService::getCurrentUserProfile();
    if (!$currentUser) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Login required']);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $token = trim($input['state_token'] ?? '');
    if (empty($token)) {
        echo json_encode(['success' => false, 'error' => 'state_token is required']);
        exit;
    }
    $stateFile = sys_get_temp_dir() . '/verbose_agent_' . $token . '.json';
    if (!file_exists($stateFile)) {
        echo json_encode(['success' => false, 'error' => 'Invalid or expired confirmation token']);
        exit;
    }
    $state = json_decode(@file_get_contents($stateFile), true);
    if (!$state) {
        echo json_encode(['success' => false, 'error' => 'Unable to read confirmation state']);
        exit;
    }
    $userId = $currentUser['id'] ?? null;
    $result = $aiService->runAgentLoop(
        $state['messages'] ?? [],
        $state['tools'] ?? [],
        $state['provider'] ?? 'groq',
        $state['models'] ?? [],
        $state['temperature'] ?? 0.4,
        $state['maxTokens'] ?? 4096,
        $state['bookId'] ?? null,
        $state['tier'] ?? 'medium',
        $userId,
        $attempts = [],
        8,
        25000,
        $state['includeReasoning'] ?? false,
        $token
    );
    // Consumed token: remove state file so it cannot be reused.
    @unlink($stateFile);
    echo json_encode([
        'success' => !empty($result['success']) && empty($result['needs_confirmation']),
        'answer' => $result['answer'] ?? null,
        'tool_calls' => $result['tool_calls'] ?? [],
        'steps' => $result['steps'] ?? 0,
        'tokens_out' => $result['tokens_out'] ?? 0,
        'provider' => $result['provider'] ?? null,
        'model' => $result['model'] ?? null,
        'needs_confirmation' => !empty($result['needs_confirmation']),
        'state_token' => $result['state_token'] ?? null,
        'pending_tool' => $result['pending_tool'] ?? null,
        'error' => $result['error'] ?? null,
    ]);
    exit;
}

if ($action === 'save_mcp_oauth_settings') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $selfEmail = trim($input['self_email'] ?? '');
    $passOAuthToken = !empty($input['pass_oauth_token']);
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $_SESSION['mcp_self_email'] = $selfEmail;
    $_SESSION['mcp_pass_oauth_token'] = $passOAuthToken;
    echo json_encode([
        'success' => true,
        'self_email' => $selfEmail,
        'pass_oauth_token' => $passOAuthToken
    ]);
    exit;
}

// =========================================================================
// Administrator Telemetry & Reliability Endpoints (Server-Guarded)
// =========================================================================
if ($action === 'admin_ai_overview') {
    $userEmail = AuthService::getCurrentUser();
    if (!AuthService::isAdmin($userEmail)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }
    echo json_encode(AIService::getAIOverviewData());
    exit;
}

if ($action === 'admin_ai_summary') {
    $userEmail = AuthService::getCurrentUser();
    if (!AuthService::isAdmin($userEmail)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $range = $input['range'] ?? ($_GET['range'] ?? '24h');
    echo json_encode(AIService::generateIssueSummary($range));
    exit;
}

if ($action === 'admin_usage') {
    $userEmail = AuthService::getCurrentUser();
    if (!AuthService::isAdmin($userEmail)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }
    require_once __DIR__ . '/../src/AnalyticsService.php';
    echo json_encode(AnalyticsService::getUsageData());
    exit;
}

if ($action === 'admin_purge_analytics') {
    $userEmail = AuthService::getCurrentUser();
    if (!AuthService::isAdmin($userEmail)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $days = intval($input['days'] ?? ($_GET['days'] ?? 180));
    require_once __DIR__ . '/../src/AnalyticsService.php';
    $purged = AnalyticsService::purgeOldEvents($days);
    echo json_encode(['success' => true, 'purged' => $purged]);
    exit;
}

if ($action === 'query' || $action === 'scan_image') {
    // Guest daily usage limit check
    $tier = AIService::normalizeTier($_GET['tier'] ?? 'medium');
    $currentUser = AuthService::getCurrentUserProfile();
    $userEmail = $currentUser['email'] ?? AuthService::getCurrentUser();
    if (!$userEmail) {
        $ip = AuthService::getClientIp();
        $guestCheck = AuthService::checkGuestAllowed($ip, $action);
        if (!$guestCheck['allowed']) {
            echo json_encode([
                'success' => false,
                'quota_exceeded' => true,
                'guest_limit' => true,
                'error' => $guestCheck['error'],
                'credits_remaining' => 0,
                'tier' => $tier
            ]);
            exit;
        }
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $bookId = $input['book_id'] ?? null;
    $query = trim($input['query'] ?? $input['prompt'] ?? '');
    $image = $input['image'] ?? null;
    $mode = $input['mode'] ?? 'ask';
    $stream = !empty($input['stream']) || isset($_GET['stream']);
    $history = is_array($input['history'] ?? null) ? $input['history'] : [];
    $tier = AIService::normalizeTier($input['tier'] ?? $tier);

    $currentUser = AuthService::getCurrentUserProfile();
    $userEmail = $currentUser['email'] ?? AuthService::getCurrentUser();
    $isUnlimited = !empty($currentUser['is_unlimited']);

    // Pre-flight check (usage limit is based strictly on actual output generated)
    $turnCheck = AuthService::checkTurnAllowed($userEmail, $tier);
    if (!$turnCheck['allowed']) {
        echo json_encode([
            'success' => false,
            'quota_exceeded' => true,
            'error' => $turnCheck['error'],
            'credits_remaining' => $turnCheck['credits_remaining'] ?? 0,
            'tier' => $tier
        ]);
        exit;
    }

    $activeBook = null;
    $bookTitle = null;
    $citations = [];

    // The book is an extra contextual reference, loaded when selected by the user
    if (!empty($bookId)) {
        $books = $bookService->getBooks();
        foreach ($books as $b) {
            if ($b['id'] == $bookId) {
                $activeBook = $b;
                $bookTitle = $activeBook['title'];
                $citations = $bookService->getGroundedChunks($bookId, $query, 8);
                break;
            }
        }
    }

    // Role 1: Photo Analyzer (strictly photo only, 720p cap for standard accounts)
    $scannedTranscription = null;
    $visionProvider = null;
    if (!empty($image)) {
        $visionResult = $aiService->analyzePhoto($image, $query, $tier, $isUnlimited, $bookTitle, $citations);
        $scannedTranscription = trim($visionResult['transcription'] ?? $visionResult['answer'] ?? '');
        $visionProvider = $visionResult['provider'] ?? AIService::getCustomModelName('', $tier, 'vision');

        if ($scannedTranscription === '') {
            $visionFailMsg = !empty($visionResult['error'])
                ? $visionResult['error']
                : "I couldn't read the photo clearly. Please verify the document is clearly illuminated and try again.";
            error_log('[chat] vision failed: ' . ($visionResult['error'] ?? 'unknown'));
            if ($stream) {
                header('Content-Type: text/event-stream; charset=utf-8');
                header('Cache-Control: no-cache, no-transform');
                while (ob_get_level() > 0) {
                    ob_end_flush();
                }
                echo "data: " . json_encode(['token' => $visionFailMsg]) . "\n\n";
                echo "data: " . json_encode(['done' => true, 'answer' => $visionFailMsg, 'provider' => 'Verbose Vision (unavailable)', 'vision_provider' => null, 'citations' => [], 'tool_calls' => [], 'has_image' => true, 'tier' => $tier]) . "\n\n";
                @ob_flush();
                flush();
                exit;
            }
            echo json_encode(['success' => false, 'error' => $visionFailMsg, 'answer' => $visionFailMsg, 'provider' => 'Verbose Vision (unavailable)', 'citations' => [], 'tool_calls' => [], 'has_image' => true, 'tier' => $tier]);
            exit;
        }

        // Prepend optical transcription to citations tray for UI inspection
        if (!empty($scannedTranscription)) {
            $cleanTranscription = trim(preg_replace('/<think>.*?<\/think>\s*/s', '', $scannedTranscription));
            $visionCitation = [
                'id' => 'vision',
                'chapter' => 'Photo Inspection (' . $visionProvider . ')',
                'section' => 0,
                'text' => $cleanTranscription,
                'similarity' => 1.0,
                'tier' => $tier,
                'resolution' => $visionResult['resolution'] ?? ($isUnlimited ? 'Full Fidelity (Unlimited)' : '720p Standard Resolution')
            ];
            array_unshift($citations, $visionCitation);
        }
    }

    // Role 2: Thinker - Real-Time Token Streaming Grounded Response
    if ($stream) {
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        $userId = $currentUser['id'] ?? null;
        $result = $aiService->streamGroundedAnswer($query, $bookTitle, $citations, $mode, function($token) {
            echo "data: " . json_encode(['token' => $token]) . "\n\n";
            @ob_flush();
            flush();
        }, $scannedTranscription, $history, $tier, null, $bookId, $userId);

        $finalProvider = $result['provider'] ?? AIService::getCustomModelName('', $tier, 'thinker');
        if (!empty($visionProvider)) {
            $finalProvider .= ' • ' . $visionProvider;
        }

        $answerText = $result['answer'] ?? '';
        $outputTokens = $result['tokens_out'] ?? (int)ceil(mb_strlen($answerText, 'UTF-8') / 4);
        $quotaDeduction = AuthService::deductOutputCredits($userEmail, $outputTokens, $answerText, $tier);

        if (!$userEmail) {
            $ip = AuthService::getClientIp();
            AuthService::incrementGuestUsage($ip, $action);
        }

        echo "data: " . json_encode([
            'done' => true,
            'answer' => $answerText,
            'provider' => $finalProvider,
            'vision_provider' => $visionProvider,
            'citations' => $citations,
            'tool_calls' => $result['tool_calls'] ?? [],
            'has_image' => !empty($image),
            'tier' => $tier,
            'quota' => [
                'is_unlimited' => $quotaDeduction['is_unlimited'] ?? false,
                'is_premium' => $quotaDeduction['is_premium'] ?? false,
                'cost' => $quotaDeduction['cost'] ?? 0,
                'credits_remaining' => $quotaDeduction['credits_remaining'] ?? 0,
                'tier' => $tier
            ]
        ]) . "

";
        @ob_flush();
        flush();
        exit;
    }

    // Role 2: Thinker - Standard Non-Streamed Grounded Discourse
    $userId = $currentUser['id'] ?? null;
    $result = $aiService->generateGroundedAnswer($query, $bookTitle, $citations, $mode, $scannedTranscription, $history, $tier, null, $bookId, $userId);

    $finalProvider = $result['provider'] ?? AIService::getCustomModelName('', $tier, 'thinker');
    if (!empty($visionProvider)) {
        $finalProvider .= ' • ' . $visionProvider;
    }

    $answerText = $result['answer'] ?? '';
    $outputTokens = $result['tokens_out'] ?? (int)ceil(mb_strlen($answerText, 'UTF-8') / 4);
    $quotaDeduction = AuthService::deductOutputCredits($userEmail, $outputTokens, $answerText, $tier);

    if (!$userEmail) {
        $ip = AuthService::getClientIp();
        AuthService::incrementGuestUsage($ip, $action);
    }

    echo json_encode([
        'success' => $result['success'] ?? true,
        'answer' => $answerText,
        'provider' => $finalProvider,
        'vision_provider' => $visionProvider,
        'citations' => $citations,
        'tool_calls' => $result['tool_calls'] ?? [],
        'has_image' => !empty($image),
        'tier' => $tier,
        'needs_confirmation' => !empty($result['needs_confirmation']),
        'state_token' => $result['state_token'] ?? null,
        'pending_tool' => $result['pending_tool'] ?? null,
        'quota' => [
            'is_unlimited' => $quotaDeduction['is_unlimited'] ?? false,
            'is_premium' => $quotaDeduction['is_premium'] ?? false,
            'cost' => $quotaDeduction['cost'] ?? 0,
            'credits_remaining' => $quotaDeduction['credits_remaining'] ?? 0,
            'tier' => $tier
        ]
    ]);
    exit;
}

if ($action === 'admin_get_pending_receipts') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $result = AuthService::getPendingReceipts();
    echo json_encode($result);
    exit;
}

if ($action === 'admin_approve_receipt') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $receiptId = intval($input['receipt_id'] ?? 0);
    $adminNote = $input['admin_note'] ?? null;
    $adminEmail = AuthService::getCurrentUser();
    if (!$receiptId) {
        echo json_encode(['success' => false, 'error' => 'Receipt ID required']);
        exit;
    }
    $result = AuthService::approveReceipt($receiptId, $adminEmail, $adminNote);
    echo json_encode($result);
    exit;
}

if ($action === 'admin_reject_receipt') {
    if (!AuthService::isAdmin()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $receiptId = intval($input['receipt_id'] ?? 0);
    $adminNote = $input['admin_note'] ?? null;
    $adminEmail = AuthService::getCurrentUser();
    if (!$receiptId) {
        echo json_encode(['success' => false, 'error' => 'Receipt ID required']);
        exit;
    }
    $result = AuthService::rejectReceipt($receiptId, $adminEmail, $adminNote);
    echo json_encode($result);
    exit;
}

// =========================================================================
// Public Read-Only Search Endpoint (Rate-Limited)
// Allows external AI agents and students to search public textbook content
// without authentication. Only returns public-visible books/chunks.
// =========================================================================
if ($action === 'search') {
    // Rate limiting: simple IP-based file cache
    $ip = AuthService::getClientIp();
    $rateFile = sys_get_temp_dir() . '/verbose_search_ratelimit_' . md5($ip) . '.json';
    $now = time();
    $window = 60; // 1 minute window
    $maxRequests = 20;

    $rateData = ['count' => 0, 'reset' => $now + $window];
    if (file_exists($rateFile)) {
        $existing = json_decode(@file_get_contents($rateFile), true);
        if (is_array($existing) && $now < ($existing['reset'] ?? 0)) {
            $rateData['count'] = intval($existing['count'] ?? 0) + 1;
        } else {
            $rateData = ['count' => 1, 'reset' => $now + $window];
        }
    }
    @file_put_contents($rateFile, json_encode($rateData));

    if ($rateData['count'] > $maxRequests) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Rate limit exceeded. Try again later.']);
        exit;
    }

    $query = trim($_GET['q'] ?? '');
    $subject = trim($_GET['subject'] ?? '');
    $grade = trim($_GET['grade'] ?? '');
    $limit = min(20, max(1, intval($_GET['limit'] ?? 8)));

    if (empty($query)) {
        echo json_encode(['success' => false, 'error' => 'Query parameter "q" is required.']);
        exit;
    }

    $bookService = new BookService();
    $pdo = Database::getConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'error' => 'Database unreachable.']);
        exit;
    }

    // Build book filter: public books only, optionally filtered by subject/grade
    $bookFilter = "WHERE b.is_active = true AND b.visibility = 'public'";
    $bookParams = [];
    if (!empty($subject)) {
        $bookFilter .= " AND b.subject = ?";
        $bookParams[] = $subject;
    }
    if (!empty($grade)) {
        $bookFilter .= " AND b.grade_level = ?";
        $bookParams[] = $grade;
    }

    $stmt = $pdo->prepare("SELECT id, title, author, subject, grade_level FROM books {$bookFilter} ORDER BY id ASC");
    foreach ($bookParams as $i => $p) {
        $stmt->bindValue($i + 1, $p);
    }
    $stmt->execute();
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $results = [];
    foreach ($books as $book) {
        $chunks = $bookService->getGroundedChunks(intval($book['id']), $query, $limit);
        foreach ($chunks as $chunk) {
            $results[] = [
                'book_id' => intval($book['id']),
                'book_title' => $book['title'],
                'book_author' => $book['author'] ?? 'Unknown',
                'subject' => $book['subject'] ?? null,
                'grade_level' => $book['grade_level'] ?? null,
                'chapter' => $chunk['chapter'] ?? 'Section',
                'section' => $chunk['section'] ?? 1,
                'text' => $chunk['text'] ?? '',
                'printed_page' => $chunk['printed_page'] ?? null,
                'pdf_page' => $chunk['pdf_page'] ?? null,
                'similarity' => $chunk['similarity'] ?? null,
                'unit' => $chunk['unit'] ?? null,
            ];
        }
    }

    // Sort by similarity descending
    usort($results, function($a, $b) {
        $sa = $a['similarity'] ?? 0;
        $sb = $b['similarity'] ?? 0;
        if ($sa === null && $sb === null) return 0;
        if ($sa === null) return 1;
        if ($sb === null) return -1;
        return $sb <=> $sa;
    });

    $results = array_slice($results, 0, $limit);

    echo json_encode([
        'success' => true,
        'query' => $query,
        'subject' => $subject,
        'grade' => $grade,
        'total' => count($results),
        'results' => $results
    ]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action.']);
