<?php
/**
 * Verbose AI - Remote HTTP MCP Server Endpoint
 * Implements the Model Context Protocol (Streamable HTTP / JSON-RPC 2.0).
 * Accessible at /mcp or /api/mcp.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, x-api-key');

require_once __DIR__ . '/../src/Config.php';
require_once __DIR__ . '/../src/MCPService.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Require secret API key for all POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requiredKey = Config::get('MCP_SERVER_SECRET');
    if (empty($requiredKey)) {
        http_response_code(500);
        echo json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32603, 'message' => 'MCP_SERVER_SECRET not configured on server']
        ]);
        exit;
    }
    $providedKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
    if (!hash_equals($requiredKey, $providedKey)) {
        http_response_code(401);
        echo json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32603, 'message' => 'Invalid or missing API key']
        ]);
        exit;
    }
}

try {
    $mcpService = new MCPService();

    // Handle GET for server discovery / ping
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo json_encode([
            'name' => 'verbose-ai',
            'version' => '1.0.0',
            'protocol' => 'mcp/2024-11-05',
            'status' => 'online',
            'endpoint' => '/api/mcp',
            'tools_count' => count($mcpService->getToolDefinitions()),
            'documentation' => 'Send JSON-RPC 2.0 POST requests to this endpoint.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Read JSON-RPC payload from POST body
    $rawBody = file_get_contents('php://input');
    if (empty($rawBody)) {
        http_response_code(200);
        echo json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32700, 'message' => 'Parse error: Empty request body']
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $request = json_decode($rawBody, true);
    if (!is_array($request)) {
        http_response_code(200);
        echo json_encode([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32700, 'message' => 'Parse error: Invalid JSON']
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Execute through MCPService
    $response = $mcpService->handleRequest($request);
    http_response_code(200);
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $t) {
    error_log("MCP endpoint Throwable: " . $t->getMessage() . "\n" . $t->getTraceAsString());
    http_response_code(200);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $request['id'] ?? null,
        'error' => [
            'code' => -32603,
            'message' => 'Internal MCP server error: ' . $t->getMessage()
        ]
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
