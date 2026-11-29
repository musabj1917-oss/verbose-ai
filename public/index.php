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

// API endpoints
if ($uri === '/api' || $uri === '/api.php') {
    require __DIR__ . '/api.php';
    exit;
}

require_once __DIR__ . '/../src/AuthService.php';

// =========================================================================
// MCP OAuth 2.1 & Custom Connector API Routes
// =========================================================================
if (strpos($uri, '/api/mcp/') === 0) {
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . '/../src/MCPConnectorService.php';
    $currentUser = AuthService::getCurrentUserProfile();
    $userId = $currentUser['id'] ?? null;
    $method = $_SERVER['REQUEST_METHOD'];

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
        $res = MCPConnectorService::disconnectConnector($connectorId);
        echo json_encode($res);
        exit;
    }

    // 5. Refresh Connector Tools (/api/mcp/connectors/:id/refresh or /api/mcp/connectors/refresh)
    if (preg_match('#^/api/mcp/connectors/(\d+)/refresh$#', $uri, $matches) && ($method === 'POST' || $method === 'GET')) {
        $connectorId = intval($matches[1]);
        $res = MCPConnectorService::refreshConnectorTools($connectorId);
        echo json_encode($res);
        exit;
    }

    if (($uri === '/api/mcp/connectors/refresh' || $uri === '/api/mcp/refresh') && ($method === 'POST' || $method === 'GET')) {
        $connectors = MCPConnectorService::listConnectors(null);
        $refreshed = [];
        foreach ($connectors as $c) {
            if ($c['status'] === 'connected' || ($c['auth_type'] ?? '') === 'none') {
                $refreshed[$c['id']] = MCPConnectorService::refreshConnectorTools(intval($c['id']));
            }
        }
        echo json_encode(['success' => true, 'refreshed' => $refreshed]);
        exit;
    }

    // 6. Delete Connector (/api/mcp/connectors/:id)
    if (preg_match('#^/api/mcp/connectors/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
        $connectorId = intval($matches[1]);
        $res = MCPConnectorService::deleteConnector($connectorId);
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

// Admin Panel - requires verified session
if ($uri === '/admin' || $uri === '/admin.php') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    require __DIR__ . '/../templates/admin.php';
    exit;
}

// App / Reader stage (Default entrypoint for all users - authenticated or guest)
// The native app and web root immediately open the Verbose AI discourse studio
require __DIR__ . '/../templates/reader.php';
exit;

