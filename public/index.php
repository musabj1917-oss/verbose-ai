<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Static assets handling (SVG, CSS, JS, Images, Favicon)
if (preg_match('/\.(?:png|jpg|jpeg|gif|css|js|ico|svg)$/', $uri)) {
    $staticFile = __DIR__ . $uri;
    if (file_exists($staticFile) && !is_dir($staticFile)) {
        $mimes = [
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'ico' => 'image/x-icon'
        ];
        $ext = strtolower(pathinfo($staticFile, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: public, max-age=604800, immutable');
        readfile($staticFile);
        exit;
    }
    return false;
}

if ($uri === '/favicon.ico') {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=604800, immutable');
    readfile(__DIR__ . '/img/logo.svg');
    exit;
}

<<<<<<< HEAD
if ($uri === '/healthz') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'ok']);
=======
// AI Discovery & Crawlability: robots.txt
if ($uri === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    readfile(__DIR__ . '/robots.txt');
    exit;
}

// AI Discovery & Crawlability: llms.txt
if ($uri === '/llms.txt') {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    readfile(__DIR__ . '/llms.txt');
    exit;
}

// AI Discovery & Crawlability: sitemap.xml (dynamic)
if ($uri === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    require __DIR__ . '/sitemap.php';
    exit;
}

// AI Discovery & Crawlability: healthz
if ($uri === '/healthz') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'ok']);
>>>>>>> 74378ca (AI Searchability & Discovery: robots.txt, sitemap.xml, llms.txt, JSON-LD, public search API)
    exit;
}

// API endpoints
if ($uri === '/api' || $uri === '/api.php' || $uri === '/api/search') {
    $_GET['action'] = $_GET['action'] ?? ($uri === '/api/search' ? 'search' : '');
    require __DIR__ . '/api.php';
    exit;
}

// Client-side Analytics & Event Tracking (Consent-based, bot-filtered, rate-limited)
if ($uri === '/api/track' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . '/../src/AnalyticsService.php';
    require_once __DIR__ . '/../src/AuthService.php';

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?: [];
    $events = $input['events'] ?? ($input['event'] ? [$input['event']] : []);
    if (!is_array($events)) $events = [];

    $vid = $_COOKIE['verbose_vid'] ?? ($input['vid'] ?? null);
    $currentUser = AuthService::getCurrentUserProfile();
    $userId = $currentUser['id'] ?? null;

    $tracked = AnalyticsService::trackEvents($vid, $userId, $events);
    echo json_encode(['success' => true, 'tracked' => $tracked]);
    exit;
}

require_once __DIR__ . '/../src/AuthService.php';

// =========================================================================
// MCP OAuth 2.1 & Custom Connector API Routes
// =========================================================================
if (strpos($uri, '/api/mcp/') === 0) {
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . '/../src/AuthService.php';
    require_once __DIR__ . '/../src/MCPConnectorService.php';
    $currentUser = AuthService::getCurrentUserProfile();
    $userId = $currentUser['id'] ?? null;
    $method = $_SERVER['REQUEST_METHOD'];

    // OAuth callback is public - no login required
    $isOAuthCallback = ($uri === '/api/mcp/oauth/callback' && $method === 'GET');

    if (!$isOAuthCallback && !$currentUser) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Login required']);
        exit;
    }

    // 1. Probe Remote Server Endpoint
    if ($uri === '/api/mcp/connectors/probe' && $method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $url = trim($input['server_url'] ?? '');
        if (empty($url)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'server_url is required']);
            exit;
        }
        $probe = MCPOAuthClient::probeServer($url);
        echo json_encode($probe);
        exit;
    }

    // 2. List or Create Connectors
    if ($uri === '/api/mcp/connectors') {
        if ($method === 'GET') {
            $connectors = MCPConnectorService::listConnectors($userId);
            echo json_encode(['success' => true, 'connectors' => $connectors]);
            exit;
        }
        if ($method === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $res = MCPConnectorService::createConnector($input, $userId);
            if (!empty($res['success'])) {
                http_response_code(201);
            } else {
                http_response_code(400);
            }
            echo json_encode($res);
            exit;
        }
    }

    // 3. MCP OAuth 2.1 Callback
    if ($uri === '/api/mcp/oauth/callback' && $method === 'GET') {
        $code = $_GET['code'] ?? '';
        $state = $_GET['state'] ?? '';
        if (empty($code) || empty($state)) {
            header('Location: /?open=connectors&connector_auth=error&msg=' . urlencode('Missing authorization code or state'));
            exit;
        }
        $res = MCPConnectorService::handleOAuthCallback($code, $state);
        if ($res['success']) {
            header('Location: /?open=connectors&connector_auth=success&connector_id=' . $res['connector_id']);
            exit;
        } else {
            header('Location: /?open=connectors&connector_auth=error&msg=' . urlencode($res['error'] ?? 'OAuth authorization failed'));
            exit;
        }
    }

    // 4. Disconnect Connector (/api/mcp/connectors/:id/disconnect)
    if (preg_match('#^/api/mcp/connectors/(\d+)/disconnect$#', $uri, $matches) && $method === 'POST') {
        $connectorId = intval($matches[1]);
        $res = MCPConnectorService::disconnectConnector($connectorId, $userId);
        echo json_encode($res);
        exit;
    }

    // 5. Refresh Connector Tools (/api/mcp/connectors/:id/refresh or /api/mcp/connectors/refresh)
    if (preg_match('#^/api/mcp/connectors/(\d+)/refresh$#', $uri, $matches) && ($method === 'POST' || $method === 'GET')) {
        $connectorId = intval($matches[1]);
        $res = MCPConnectorService::refreshConnectorTools($connectorId, $userId);
        echo json_encode($res);
        exit;
    }

    if (($uri === '/api/mcp/connectors/refresh' || $uri === '/api/mcp/refresh') && ($method === 'POST' || $method === 'GET')) {
        $connectors = MCPConnectorService::listConnectors($userId);
        $refreshed = [];
        foreach ($connectors as $c) {
            if ($c['status'] === 'connected' || ($c['auth_type'] ?? '') === 'none') {
                $refreshed[$c['id']] = MCPConnectorService::refreshConnectorTools(intval($c['id']), $userId);
            }
        }
        echo json_encode(['success' => true, 'refreshed' => $refreshed]);
        exit;
    }

    // 6. Delete Connector (/api/mcp/connectors/:id)
    if (preg_match('#^/api/mcp/connectors/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
        $connectorId = intval($matches[1]);
        $res = MCPConnectorService::deleteConnector($connectorId, $userId);
        echo json_encode($res);
        exit;
    }

    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'MCP route not found']);
    exit;
}

// MCP Server endpoints (Streamable HTTP / JSON-RPC 2.0)
if ($uri === '/mcp' || $uri === '/mcp.php' || $uri === '/api/mcp') {
    require __DIR__ . '/mcp.php';
    exit;
}

// Google OAuth initiate
if ($uri === '/auth/google' || $uri === '/login/google') {
    if (AuthService::getCurrentUser()) {
        header('Location: /');
        exit;
    }
    if (!AuthService::isGoogleConfigured()) {
        header('Location: /login?google_unconfigured=1');
        exit;
    }
    $authUrl = AuthService::getGoogleAuthUrl();
    if (!empty($authUrl)) {
        header('Location: ' . $authUrl);
        exit;
    }
    header('Location: /login?error=' . urlencode('Could not initialize Google OAuth session.'));
    exit;
}

// Google OAuth callback
if ($uri === '/auth/google/callback') {
    if (isset($_GET['error'])) {
        header('Location: /login?error=' . urlencode('Google Sign-In canceled or access denied: ' . $_GET['error']));
        exit;
    }
    $code = $_GET['code'] ?? '';
    $state = $_GET['state'] ?? '';
    if (empty($code) || empty($state)) {
        header('Location: /login?error=' . urlencode('Missing Google OAuth code or state parameter.'));
        exit;
    }
    $res = AuthService::handleGoogleCallback($code, $state);
    if ($res['success']) {
        if (!empty($_COOKIE['verbose_vid'])) {
            require_once __DIR__ . '/../src/AnalyticsService.php';
            $uid = AuthService::getCurrentUserId();
            if ($uid) {
                AnalyticsService::linkUserVid($uid, $_COOKIE['verbose_vid']);
            }
        }
        header('Location: /app');
        exit;
    } else {
        header('Location: /login?error=' . urlencode($res['error'] ?? 'Google authentication failed.'));
        exit;
    }
}

// Legal pages (public)
if ($uri === '/privacy' || $uri === '/privacy-policy') {
    require __DIR__ . '/../templates/privacy.php';
    exit;
}
if ($uri === '/terms' || $uri === '/terms-of-service') {
    require __DIR__ . '/../templates/terms.php';
    exit;
}

// Logout endpoint
if ($uri === '/logout') {
    AuthService::clearSession();
    header('Location: /login');
    exit;
}

// Landing page for AI Model & VGPU Showcase
if ($uri === '/landing' || $uri === '/model' || $uri === '/showcase' || $uri === '/vgpu') {
    require __DIR__ . '/../templates/landing.php';
    exit;
}

// Dedicated Auth pages
if ($uri === '/login' || $uri === '/signup' || $uri === '/auth') {
    if (AuthService::getCurrentUser()) {
        header('Location: /app');
        exit;
    }
    require __DIR__ . '/../templates/auth.php';
    exit;
}

$currentUser = AuthService::getCurrentUser();

// Admin Panel - requires verified session and admin authorization
if ($uri === '/admin' || $uri === '/admin.php') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    if (!AuthService::isAdmin($currentUser)) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>403 Forbidden - Verbose AI</title><style>body{background:#000;color:#fff;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;box-sizing:border-box;}div{text-align:center;max-width:480px;border:1px solid #333;padding:40px 24px;border-radius:6px;background:#0d0d0d;}h1{font-size:20px;font-weight:700;margin:0 0 12px 0;letter-spacing:-0.02em;color:#ff4444;}p{color:#888;font-size:13px;line-height:1.6;margin:0 0 24px 0;}a{display:inline-block;padding:8px 16px;background:#fff;color:#000;text-decoration:none;font-size:12px;font-weight:600;border-radius:4px;}</style></head><body><div><h1>[403] ACCESS DENIED</h1><p>Account <strong>" . htmlspecialchars($currentUser) . "</strong> is not authorized to access the Verbose AI administrative panel. Only designated administrator emails (ADMIN_EMAILS) are permitted.</p><a href='/'>Return to Verbose AI</a></div></body></html>";
        exit;
    }
    require __DIR__ . '/../templates/admin.php';
    exit;
}

// App / Reader stage (Default entrypoint for all users - authenticated or guest)
// The native app and web root immediately open the Verbose AI discourse studio
require __DIR__ . '/../templates/reader.php';
exit;

