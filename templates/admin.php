<?php
/**
 * Verbose AI - Administrative Console & Document Ingestion Studio
 * Clean Responsive Edition with Lakebase Postgres & Telemetry Suite
 */

require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Config.php';

$verifiedUser = AuthService::getCurrentUser();
if (!$verifiedUser) {
    header('Location: /login');
    exit;
}

if (!AuthService::isAdmin($verifiedUser)) {
    http_response_code(403);
    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>403 Forbidden - Verbose AI</title><style>body{background:#09090b;color:#e4e4e7;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;display:flex;align-items:center;justify-content:center;min-height:100dvh;margin:0;padding:20px;box-sizing:border-box;}div{text-align:center;max-width:480px;border:1px solid #27272a;padding:40px 24px;border-radius:8px;background:#121216;}h1{font-size:20px;font-weight:700;margin:0 0 12px 0;letter-spacing:-0.02em;color:#f87171;}p{color:#a1a1aa;font-size:14px;line-height:1.6;margin:0 0 24px 0;}a{display:inline-block;padding:10px 18px;background:#ffffff;color:#000000;text-decoration:none;font-size:13px;font-weight:600;border-radius:6px;}</style></head><body><div><h1>[403] ACCESS DENIED</h1><p>Account <strong>" . htmlspecialchars($verifiedUser) . "</strong> is not authorized to access the Verbose AI administrative panel. Only designated administrator emails (ADMIN_EMAILS) are permitted.</p><a href='/'>Return to Verbose AI</a></div></body></html>";
    exit;
}

$currentUser = htmlspecialchars($verifiedUser);

$pdo = Database::getConnection();
$books = [];
$totalChunks = 0;
$embeddedChunks = 0;
$dbConnected = false;

if ($pdo) {
    $dbConnected = true;
    try {
        $stmt = $pdo->query("SELECT id, title, author, description, chunks_count, created_at FROM books ORDER BY id DESC");
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($books as $b) {
            $totalChunks += intval($b['chunks_count'] ?? 0);
        }
        $cStmt = $pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NOT NULL");
        $embeddedChunks = intval($cStmt->fetchColumn() ?: 0);
    } catch (Exception $e) {
        error_log("Admin fetch books error: " . $e->getMessage());
    }
}

$vectorPct = $totalChunks > 0 ? round(($embeddedChunks / $totalChunks) * 100, 1) : 100.0;
$geminiConfigured = !empty(Config::get('GEMINI_API_KEY'));
$groqConfigured = !empty(Config::get('GROQ_API_KEY'));
$openrouterConfigured = !empty(Config::get('OPENROUTER_API_KEY'));
$nvidiaConfigured = !empty(Config::get('NVIDIA_API_KEY')) || !empty(Config::get('NIM_API_KEY'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Verbose AI &mdash; Administrative Console</title>
  <link rel="icon" type="image/svg+xml" href="/img/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    /* =========================================================================
       1. Design System & CSS Variables
       ========================================================================= */
    :root {
      /* Surface Colors (3 distinct levels) */
      --surface-bg: #09090b;        /* Page backdrop */
      --surface-card: #121216;      /* Cards, panels, modal boxes */
      --surface-elevated: #1a1a22;  /* Sub-cards, inputs, table headers, elevated rows */
      --surface-hover: #22222d;     /* Row/button hover states */

      /* Border Hierarchy */
      --border-subtle: #202028;     /* Inner dividers */
      --border-default: #2d2d3a;    /* Container & card borders */
      --border-strong: #424254;     /* Active borders, search, modal headers */

      /* Text Colors (strict 5-color palette, WCAG AA compliant) */
      --text-pure: #ffffff;         /* Headings, active values, high contrast */
      --text-main: #e4e4e7;         /* Primary body copy (11.5:1 ratio on bg) */
      --text-muted: #a1a1aa;        /* Secondary descriptions & labels (5.4:1 ratio) */
      --text-dim: #71717a;          /* Tertiary metadata, timestamps */

      /* Semantic Accents */
      --color-accent: #38bdf8;      /* Primary interactive accent */
      --color-accent-subtle: rgba(56, 189, 248, 0.12);
      --color-danger: #f87171;      /* Errors, deletes, 429 warnings */
      --color-danger-subtle: rgba(248, 113, 113, 0.12);
      --color-success: #34d399;     /* Online, verified, success */
      --color-success-subtle: rgba(52, 211, 153, 0.12);
      --color-warning: #fbbf24;     /* Warning, pending */

      /* Typography */
      --font-sans: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;

      /* Spacing Scale (4, 8, 12, 16, 24, 32px) */
      --space-1: 4px;
      --space-2: 8px;
      --space-3: 12px;
      --space-4: 16px;
      --space-5: 20px;
      --space-6: 24px;
      --space-8: 32px;

      /* Radii */
      --radius-sm: 6px;
      --radius-md: 10px;
      --radius-lg: 14px;
      --radius-full: 9999px;

      /* Focus Ring */
      --focus-ring: 0 0 0 2px var(--color-accent);
    }

    /* =========================================================================
       2. Global Resets & Scrolling Model (Single Container)
       ========================================================================= */
    *, *::before, *::after {
      box-sizing: border-box;
    }

    html {
      color-scheme: dark;
      background-color: var(--surface-bg);
      -webkit-text-size-adjust: 100%;
    }

    body.admin-body {
      background-color: var(--surface-bg);
      color: var(--text-main);
      font-family: var(--font-sans);
      font-size: 15px;
      line-height: 1.5;
      min-height: 100vh;
      min-height: 100dvh;
      margin: 0;
      padding: 0;
      /* Remove overflow-x:hidden to avoid trapping page scroll or clipping */
    }

    a {
      color: inherit;
      text-decoration: none;
    }

    button, input, textarea, select {
      font-family: inherit;
      font-size: inherit;
    }

    :focus-visible {
      outline: 2px solid var(--color-accent);
      outline-offset: 2px;
    }

    /* Primary Page Layout */
    .admin-layout {
      width: 100%;
      max-width: 1280px;
      margin: 0 auto;
      padding: var(--space-4);
      display: flex;
      flex-direction: column;
      gap: var(--space-6);
      /* No overflow:hidden to avoid content clipping */
    }

    @media (min-width: 768px) {
      .admin-layout {
        padding: var(--space-6) var(--space-6) 80px var(--space-6);
      }
    }

    /* =========================================================================
       3. Masthead Header
       ========================================================================= */
    .admin-masthead {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: var(--space-4) var(--space-5);
      background: var(--surface-card);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-md);
      gap: var(--space-4);
      flex-wrap: wrap;
    }

    .admin-brand-group {
      display: flex;
      align-items: center;
      gap: var(--space-3);
    }

    .admin-logo-mark {
      width: 32px;
      height: 32px;
      filter: invert(1);
      flex-shrink: 0;
    }

    .admin-brand-titles {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .admin-sys-title {
      font-family: var(--font-mono);
      font-size: 13px;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: var(--text-pure);
      font-weight: 600;
    }

    .admin-sys-subtitle {
      font-size: 13px;
      color: var(--text-muted);
    }

    .admin-masthead-controls {
      display: flex;
      align-items: center;
      gap: var(--space-2);
      flex-wrap: wrap;
    }

    .admin-status-indicator {
      display: inline-flex;
      align-items: center;
      gap: var(--space-2);
      padding: 6px 12px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-full);
      font-family: var(--font-mono);
      font-size: 12px;
      color: var(--text-muted);
    }

    .status-pulse-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: var(--color-success);
      box-shadow: 0 0 8px rgba(52, 211, 153, 0.7);
      animation: adminPulse 2s infinite ease-in-out;
    }

    @keyframes adminPulse {
      0%, 100% { opacity: 0.4; transform: scale(0.9); }
      50% { opacity: 1; transform: scale(1.15); }
    }

    /* Buttons */
    .btn,
    .btn-admin-action {
      min-height: 40px;
      padding: 8px 14px;
      border-radius: var(--radius-sm);
      font-family: var(--font-mono);
      font-size: 13px;
      font-weight: 500;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: var(--space-2);
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      color: var(--text-pure);
      cursor: pointer;
      text-decoration: none;
      transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
      white-space: nowrap;
      user-select: none;
    }

    .btn:hover,
    .btn-admin-action:hover {
      background: var(--surface-hover);
      border-color: var(--border-strong);
      color: var(--text-pure);
    }

    .btn-primary {
      background: var(--text-pure);
      color: #000000;
      border-color: var(--text-pure);
      font-weight: 600;
    }

    .btn-primary:hover {
      background: #f4f4f5;
      color: #000000;
      border-color: #ffffff;
    }

    .btn-danger,
    .btn-row-delete:hover {
      border-color: var(--color-danger);
      color: var(--color-danger);
    }

    .btn-danger:hover {
      background: var(--color-danger-subtle);
    }

    .btn-row-action {
      min-height: 34px;
      padding: 6px 10px;
      border-radius: var(--radius-sm);
      font-family: var(--font-mono);
      font-size: 12px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      color: var(--text-main);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.15s ease;
      white-space: nowrap;
    }

    .btn-row-action:hover {
      background: var(--surface-hover);
      border-color: var(--text-pure);
      color: var(--text-pure);
    }

    /* Badges */
    .badge,
    .badge-chunk-stat {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 8px;
      border-radius: var(--radius-sm);
      font-family: var(--font-mono);
      font-size: 12px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      color: var(--text-muted);
      white-space: nowrap;
    }

    .badge-accent,
    .badge-vector-active {
      background: var(--color-accent-subtle);
      border-color: rgba(56, 189, 248, 0.3);
      color: var(--color-accent);
    }

    .badge-success {
      background: var(--color-success-subtle);
      border-color: rgba(52, 211, 153, 0.3);
      color: var(--color-success);
    }

    .badge-danger {
      background: var(--color-danger-subtle);
      border-color: rgba(248, 113, 113, 0.3);
      color: var(--color-danger);
    }

    /* =========================================================================
       4. KPI Metrics Ribbon
       ========================================================================= */
    .admin-kpi-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: var(--space-4);
    }

    @media (max-width: 480px) {
      .admin-kpi-grid {
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: var(--space-3);
      }
    }

    .stat,
    .admin-kpi-card {
      background: var(--surface-card);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-md);
      padding: var(--space-4) var(--space-5);
      display: flex;
      flex-direction: column;
      gap: var(--space-2);
      transition: border-color 0.15s ease;
    }

    .stat:hover,
    .admin-kpi-card:hover {
      border-color: var(--border-strong);
    }

    .stat-label,
    .admin-kpi-label {
      font-family: var(--font-mono);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--text-muted);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .stat-value,
    .admin-kpi-value {
      font-family: var(--font-mono);
      font-size: 1.75rem;
      font-weight: 600;
      color: var(--text-pure);
      letter-spacing: -0.02em;
      line-height: 1.2;
    }

    .stat-sub,
    .admin-kpi-sub {
      font-size: 13px;
      color: var(--text-muted);
      line-height: 1.4;
    }

    .progress-track,
    .quota-track {
      width: 100%;
      height: 6px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-full);
      overflow: hidden;
      margin-top: 6px;
    }

    .progress-fill,
    .quota-bar {
      height: 100%;
      background: var(--color-accent);
      border-radius: var(--radius-full);
      transition: width 0.3s ease;
    }

    .quota-bar.warning { background: var(--color-warning); }
    .quota-bar.danger { background: var(--color-danger); }

    /* =========================================================================
       5. Horizontally Scrollable Tab Navigation Bar
       ========================================================================= */
    .admin-tabs-nav {
      display: flex;
      flex-wrap: nowrap;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scroll-snap-type: x mandatory;
      gap: var(--space-2);
      border-bottom: 1px solid var(--border-default);
      padding-bottom: 2px;
      scrollbar-width: none;
    }

    .admin-tabs-nav::-webkit-scrollbar {
      display: none;
    }

    .admin-tab-btn {
      scroll-snap-align: start;
      flex-shrink: 0;
      white-space: nowrap;
      min-height: 44px;
      background: transparent;
      border: none;
      border-bottom: 2px solid transparent;
      color: var(--text-muted);
      font-family: var(--font-mono);
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      padding: 10px 16px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: var(--space-2);
      transition: color 0.15s ease, border-color 0.15s ease;
    }

    .admin-tab-btn:hover {
      color: var(--text-pure);
    }

    .admin-tab-btn.active {
      color: var(--text-pure);
      border-bottom-color: var(--color-accent);
      font-weight: 600;
    }

    .admin-tab-badge {
      font-size: 11px;
      padding: 2px 6px;
      border-radius: var(--radius-full);
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      color: var(--text-pure);
    }

    /* Tab Panes */
    .admin-tab-pane {
      display: none;
      flex-direction: column;
      gap: var(--space-6);
      animation: fadeInTab 0.18s ease-out;
    }

    .admin-tab-pane.active {
      display: flex;
    }

    @keyframes fadeInTab {
      from { opacity: 0; transform: translateY(4px); }
      to { opacity: 1; transform: translateY(0); }
    }

    /* =========================================================================
       6. Consistent Card & Content Panels
       ========================================================================= */
    .card,
    .admin-panel-card {
      background: var(--surface-card);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-md);
      padding: var(--space-5);
      display: flex;
      flex-direction: column;
      gap: var(--space-5);
    }

    @media (min-width: 768px) {
      .card,
      .admin-panel-card {
        padding: var(--space-6);
      }
    }

    .admin-panel-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      border-bottom: 1px solid var(--border-subtle);
      padding-bottom: var(--space-4);
      gap: var(--space-4);
      flex-wrap: wrap;
    }

    .admin-panel-titles {
      display: flex;
      flex-direction: column;
      gap: var(--space-1);
      flex: 1 1 300px;
    }

    .section-title,
    .admin-panel-title {
      font-size: 1.25rem;
      font-weight: 600;
      color: var(--text-pure);
      margin: 0;
      letter-spacing: -0.01em;
    }

    .section-desc,
    .admin-panel-desc {
      font-size: 14px;
      color: var(--text-muted);
      margin: 0;
      line-height: 1.5;
      max-width: 720px;
    }

    /* Search Toolbar */
    .admin-search-toolbar {
      display: flex;
      align-items: center;
      gap: var(--space-3);
      width: 100%;
    }

    @media (min-width: 640px) {
      .admin-search-toolbar {
        width: auto;
      }
    }

    .admin-search-box {
      display: flex;
      align-items: center;
      gap: var(--space-2);
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: 8px 12px;
      width: 100%;
      min-height: 40px;
      transition: border-color 0.15s ease;
    }

    @media (min-width: 640px) {
      .admin-search-box {
        width: 300px;
      }
    }

    .admin-search-box:focus-within {
      border-color: var(--color-accent);
    }

    .admin-search-input {
      background: transparent;
      border: none;
      outline: none;
      color: var(--text-pure);
      font-family: var(--font-sans);
      font-size: 14px;
      width: 100%;
    }

    .admin-search-input::placeholder {
      color: var(--text-dim);
    }

    /* =========================================================================
       7. Tables & Responsive Horizontal Scroll
       ========================================================================= */
    .table-wrap,
    .admin-table-wrap {
      width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-sm);
      background: var(--surface-card);
    }

    .table,
    .admin-table {
      width: 100%;
      min-width: 600px;
      border-collapse: collapse;
      font-size: 13px;
      text-align: left;
    }

    .admin-table th {
      background: var(--surface-elevated);
      font-family: var(--font-mono);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--text-muted);
      padding: 12px 16px;
      border-bottom: 1px solid var(--border-default);
      white-space: nowrap;
    }

    .admin-table td {
      padding: 14px 16px;
      border-bottom: 1px solid var(--border-subtle);
      color: var(--text-main);
      vertical-align: middle;
      min-height: 44px;
    }

    .admin-table tr:hover td {
      background: var(--surface-hover);
    }

    @media (max-width: 640px) {
      .admin-table th:nth-child(3),
      .admin-table td:nth-child(3),
      .admin-table th:nth-child(4),
      .admin-table td:nth-child(4) {
        display: none; /* Hide secondary author and description columns on mobile */
      }
      .admin-table {
        min-width: 100%;
      }
      .btn,
      .btn-admin-action,
      .btn-row-action,
      .admin-tab-btn {
        min-height: 44px;
      }
    }

    .table-book-title {
      font-size: 14px;
      font-weight: 600;
      color: var(--text-pure);
      line-height: 1.3;
    }

    .table-book-meta {
      font-family: var(--font-mono);
      font-size: 12px;
      color: var(--text-dim);
      margin-top: 2px;
    }

    /* Sub-panels & Grids */
    .sub-panel {
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-sm);
      padding: var(--space-4);
      display: flex;
      flex-direction: column;
      gap: var(--space-3);
    }

    .grid-split {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
      gap: var(--space-4);
    }

    @media (max-width: 480px) {
      .grid-split {
        grid-template-columns: 1fr;
      }
    }

    .section-header-tag {
      font-family: var(--font-mono);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: var(--text-muted);
      margin-bottom: var(--space-2);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    /* =========================================================================
       8. Forms & Inputs
       ========================================================================= */
    .form-group {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .form-label {
      font-family: var(--font-mono);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: var(--text-muted);
    }

    .form-input {
      width: 100%;
      min-height: 42px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      color: var(--text-pure);
      padding: 10px 14px;
      font-size: 14px;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .form-input:focus {
      outline: none;
      border-color: var(--color-accent);
      box-shadow: 0 0 0 1px var(--color-accent);
    }

    .form-row-2col {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: var(--space-4);
    }

    @media (max-width: 640px) {
      .form-row-2col {
        grid-template-columns: 1fr;
      }
    }

    /* Ingestion Studio Drag & Drop */
    .ingest-dropzone {
      border: 2px dashed var(--border-strong);
      border-radius: var(--radius-md);
      padding: var(--space-6) var(--space-4);
      text-align: center;
      cursor: pointer;
      background: var(--surface-elevated);
      transition: all 0.2s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: var(--space-2);
    }

    .ingest-dropzone:hover, .ingest-dropzone.dragover {
      border-color: var(--color-accent);
      background: var(--surface-hover);
    }

    .dropzone-label {
      font-size: 14px;
      font-weight: 500;
      color: var(--text-pure);
    }

    .dropzone-hint {
      font-size: 13px;
      color: var(--text-muted);
      max-width: 500px;
    }

    .ingest-progress-box {
      width: 100%;
      max-width: 480px;
      background: var(--surface-card);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: 12px 16px;
      display: none;
      flex-direction: column;
      gap: var(--space-2);
      text-align: left;
      margin-top: var(--space-2);
    }

    .ingest-progress-status {
      font-family: var(--font-mono);
      font-size: 12px;
      color: var(--text-pure);
      display: flex;
      justify-content: space-between;
    }

    /* Step progress nodes */
    .ingest-steps-track {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
      gap: var(--space-2);
      margin-top: var(--space-2);
    }

    .ingest-step-node {
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: 8px 12px;
      background: var(--surface-elevated);
      font-family: var(--font-mono);
      font-size: 12px;
      color: var(--text-muted);
      display: flex;
      flex-direction: column;
      gap: 2px;
      transition: all 0.2s ease;
    }

    .ingest-step-node.active {
      border-color: var(--color-accent);
      color: var(--color-accent);
      background: var(--color-accent-subtle);
    }

    .ingest-step-node.done {
      border-color: var(--color-success);
      color: var(--color-success);
      background: var(--color-success-subtle);
    }

    /* =========================================================================
       9. Diagnostics Cards & Telemetry
       ========================================================================= */
    .diag-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: var(--space-4);
    }

    .diag-card {
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: var(--space-4) var(--space-5);
      display: flex;
      flex-direction: column;
      gap: var(--space-2);
    }

    .diag-card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-family: var(--font-mono);
      font-size: 12px;
      text-transform: uppercase;
      color: var(--text-muted);
    }

    .diag-card-title {
      font-size: 1.1rem;
      font-weight: 600;
      color: var(--text-pure);
    }

    .diag-card-desc {
      font-size: 13px;
      color: var(--text-muted);
      line-height: 1.5;
    }

    /* =========================================================================
       10. Waterfall Cascades & Funnels
       ========================================================================= */
    .waterfall-tier-card {
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: var(--space-4);
      margin-bottom: var(--space-3);
    }

    .waterfall-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: var(--space-3);
      flex-wrap: wrap;
      gap: var(--space-2);
    }

    .waterfall-chain-flow {
      display: flex;
      align-items: stretch;
      gap: var(--space-3);
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      padding-bottom: var(--space-2);
    }

    .waterfall-step-card {
      flex: 1 1 210px;
      min-width: 200px;
      background: var(--surface-card);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: 12px 14px;
      display: flex;
      flex-direction: column;
      gap: var(--space-2);
    }

    .waterfall-step-card.active-step {
      border-color: var(--color-accent);
      box-shadow: 0 0 12px var(--color-accent-subtle);
    }

    .waterfall-step-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-family: var(--font-mono);
      font-size: 12px;
    }

    .waterfall-arrow {
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--text-dim);
      font-size: 1.25rem;
      flex-shrink: 0;
      padding: 0 2px;
    }

    .funnel-container {
      display: flex;
      gap: var(--space-3);
      flex-wrap: wrap;
    }

    .funnel-step {
      flex: 1 1 200px;
      background: var(--surface-elevated);
      border: 1px solid var(--border-default);
      border-radius: var(--radius-sm);
      padding: var(--space-4);
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    /* AI Summary Box */
    .ai-summary-card {
      background: var(--surface-elevated);
      border: 1px solid var(--border-strong);
      border-radius: var(--radius-sm);
      padding: var(--space-5);
      margin-bottom: var(--space-4);
      font-size: 14px;
      line-height: 1.6;
    }

    /* =========================================================================
       11. Modals & Drawers (Internal Scroll & 90dvh Limit)
       ========================================================================= */
    .admin-modal-backdrop {
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.85);
      backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
      z-index: 9999;
      display: none;
      align-items: center;
      justify-content: center;
      padding: var(--space-4);
    }

    .admin-modal-backdrop.open {
      display: flex;
    }

    .admin-modal-box {
      background: var(--surface-card);
      border: 1px solid var(--border-strong);
      border-radius: var(--radius-md);
      max-width: 760px;
      width: 100%;
      max-height: 90vh;
      max-height: 90dvh;
      display: flex;
      flex-direction: column;
      box-shadow: 0 24px 48px rgba(0, 0, 0, 0.9);
      animation: modalScale 0.18s ease-out;
    }

    @keyframes modalScale {
      from { transform: scale(0.97); opacity: 0; }
      to { transform: scale(1); opacity: 1; }
    }

    .admin-modal-header {
      padding: var(--space-4) var(--space-5);
      border-bottom: 1px solid var(--border-subtle);
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: var(--surface-elevated);
      flex-shrink: 0;
    }

    .admin-modal-body {
      padding: var(--space-5);
      overflow-y: auto;
      overscroll-behavior: contain;
      -webkit-overflow-scrolling: touch;
      display: flex;
      flex-direction: column;
      gap: var(--space-3);
      flex: 1 1 auto;
    }

    .chunk-item-card {
      background: var(--surface-elevated);
      border: 1px solid var(--border-subtle);
      border-radius: var(--radius-sm);
      padding: 12px 14px;
      display: flex;
      flex-direction: column;
      gap: 8px;
      transition: border-color 0.15s ease;
    }

    .chunk-item-card:hover {
      border-color: var(--border-strong);
    }

    .chunk-item-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-family: var(--font-mono);
      font-size: 12px;
      color: var(--text-muted);
      flex-wrap: wrap;
      gap: 6px;
    }

    .chunk-item-text {
      font-family: var(--font-mono);
      font-size: 13px;
      color: var(--text-main);
      line-height: 1.55;
      white-space: pre-wrap;
      max-height: 120px;
      overflow-y: auto;
      border-left: 2px solid var(--border-strong);
      padding-left: 10px;
    }

    /* Empty & Loading states */
    .empty-state {
      text-align: center;
      color: var(--text-muted);
      padding: var(--space-6) var(--space-4);
      font-size: 14px;
    }

    .skeleton {
      background: linear-gradient(90deg, var(--surface-elevated) 25%, var(--surface-hover) 50%, var(--surface-elevated) 75%);
      background-size: 200% 100%;
      animation: skeletonPulse 1.5s infinite ease-in-out;
      border-radius: var(--radius-sm);
    }
    @keyframes skeletonPulse {
      0% { background-position: 200% 0; }
      100% { background-position: -200% 0; }
    }

    .spinner {
      width: 16px;
      height: 16px;
      border: 2px solid var(--border-subtle);
      border-top-color: var(--color-accent);
      border-radius: 50%;
      animation: spin 0.8s linear infinite;
      display: inline-block;
      vertical-align: middle;
    }
    @keyframes spin {
      to { transform: rotate(360deg); }
    }
  </style>
</head>
<body class="admin-body">

  <div class="admin-layout">

    <!-- Masthead -->
    <header class="admin-masthead">
      <div class="admin-brand-group">
        <img src="/img/logo.svg" alt="Verbose AI" class="admin-logo-mark">
        <div class="admin-brand-titles">
          <span class="admin-sys-title">Verbose AI &bull; Admin Console</span>
          <span class="admin-sys-subtitle">Lakebase Postgres Ingestion &amp; Vector Synthesis Engine</span>
        </div>
      </div>
      <div class="admin-masthead-controls">
        <div class="admin-status-indicator">
          <span class="status-pulse-dot"></span>
          <span><?= $dbConnected ? 'Neon Postgres (AWS Oregon)' : 'Database Offline' ?></span>
        </div>
        <a href="/app" class="btn-admin-action" id="nav-btn-reader">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="15 18 9 12 15 6"></polyline>
          </svg>
          <span>Reader Canvas</span>
        </a>
        <a href="/logout" class="btn-admin-action" style="color: var(--text-muted);">Sign Out</a>
      </div>
    </header>

    <!-- Executive KPI Metrics Ribbon -->
    <section class="admin-kpi-grid">
      <div class="admin-kpi-card">
        <div class="admin-kpi-label">
          <span>Curated Volumes</span>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
          </svg>
        </div>
        <div class="admin-kpi-value" id="kpi-books-count"><?= count($books) ?></div>
        <div class="admin-kpi-sub">Active volumes grounded in Neon Postgres</div>
      </div>

      <div class="admin-kpi-card">
        <div class="admin-kpi-label">
          <span>Semantic Chunks</span>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="8" y1="6" x2="21" y2="6"></line>
            <line x1="8" y1="12" x2="21" y2="12"></line>
            <line x1="8" y1="18" x2="21" y2="18"></line>
            <line x1="3" y1="6" x2="3.01" y2="6"></line>
            <line x1="3" y1="12" x2="3.01" y2="12"></line>
            <line x1="3" y1="18" x2="3.01" y2="18"></line>
          </svg>
        </div>
        <div class="admin-kpi-value" id="kpi-chunks-count"><?= $totalChunks ?></div>
        <div class="admin-kpi-sub">Indexed paragraphs with page marker tracking</div>
      </div>

      <div class="admin-kpi-card">
        <div class="admin-kpi-label">
          <span>pgvector 768-dim Coverage</span>
          <span id="kpi-vector-pct-badge" class="badge badge-accent"><?= $vectorPct ?>%</span>
        </div>
        <div class="admin-kpi-value" id="kpi-vector-count"><?= $embeddedChunks ?> <span style="font-size: 1rem; color: var(--text-dim); font-weight: normal;">/ <?= $totalChunks ?></span></div>
        <div class="progress-track">
          <div class="progress-fill" id="kpi-vector-progress" style="width: <?= $vectorPct ?>%;"></div>
        </div>
        <div class="admin-kpi-sub" style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
          <span>Gemini gemini-embedding-2</span>
          <?php if ($embeddedChunks < $totalChunks): ?>
            <button onclick="triggerQuickBackfill()" class="btn-row-action" style="padding: 2px 8px; font-size: 11px;">Backfill Missing</button>
          <?php endif; ?>
        </div>
      </div>

      <div class="admin-kpi-card">
        <div class="admin-kpi-label">
          <span>AI Pipeline Cascade</span>
          <span class="badge" style="font-size: 11px;">MULTI-ENGINE</span>
        </div>
        <div style="display: flex; flex-direction: column; gap: 4px; margin-top: 4px;">
          <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-pure); display: flex; justify-content: space-between;">
            <span>Groq LPU Synthesis</span>
            <span style="color: var(--text-dim);"><?= $groqConfigured ? 'ONLINE' : 'UNSET' ?></span>
          </div>
          <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-pure); display: flex; justify-content: space-between;">
            <span>NVIDIA NIM Engine</span>
            <span style="color: var(--text-dim);"><?= $nvidiaConfigured ? 'ONLINE' : 'UNSET' ?></span>
          </div>
          <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-pure); display: flex; justify-content: space-between;">
            <span>OpenRouter Cluster</span>
            <span style="color: var(--text-dim);"><?= $openrouterConfigured ? 'ONLINE' : 'UNSET' ?></span>
          </div>
          <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-pure); display: flex; justify-content: space-between;">
            <span>Gemini Embeddings</span>
            <span style="color: var(--text-dim);"><?= $geminiConfigured ? 'ONLINE' : 'UNSET' ?></span>
          </div>
        </div>
        <div class="admin-kpi-sub">Auto-failover with zero hallucination</div>
      </div>
    </section>

    <!-- Administrative Tab Switcher -->
    <nav class="admin-tabs-nav" aria-label="Admin Navigation Tabs">
      <button class="admin-tab-btn active" data-tab="tab-library" onclick="switchAdminTab('tab-library')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
          <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
        </svg>
        <span>[01] Library &amp; Chunks</span>
        <span class="admin-tab-badge" id="tab-books-count-badge"><?= count($books) ?></span>
      </button>

      <button class="admin-tab-btn" data-tab="tab-ingest" onclick="switchAdminTab('tab-ingest')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
          <polyline points="17 8 12 3 7 8"></polyline>
          <line x1="12" y1="3" x2="12" y2="15"></line>
        </svg>
        <span>[02] Document Ingestion</span>
      </button>

      <button class="admin-tab-btn" data-tab="tab-diagnostics" onclick="switchAdminTab('tab-diagnostics')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
        </svg>
        <span>[03] Diagnostics</span>
      </button>

      <button class="admin-tab-btn" data-tab="tab-ai-overview" onclick="switchAdminTab('tab-ai-overview')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <circle cx="12" cy="12" r="3"></circle>
          <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
        </svg>
        <span>[04] AI Overview &amp; Cascade</span>
      </button>

      <button class="admin-tab-btn" data-tab="tab-usage" onclick="switchAdminTab('tab-usage')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M18 20V10"></path>
          <path d="M12 20V4"></path>
          <path d="M6 20v-6"></path>
        </svg>
        <span>[05] Usage &amp; Telemetry</span>
      </button>

      <button class="admin-tab-btn" data-tab="tab-payment-review" onclick="switchAdminTab('payment-review')">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <polyline points="20 6 9 17 4 12"></polyline>
        </svg>
        <span>[06] Payment Review</span>
        <span class="admin-tab-badge" id="tab-payment-count-badge">0</span>
      </button>
    </nav>

    <!-- TAB 1: Library & Chunks Inventory -->
    <div id="tab-library" class="admin-tab-pane active">
      <div class="admin-panel-card">
        <div class="admin-panel-header">
          <div class="admin-panel-titles">
            <h2 class="admin-panel-title">Curated Library Inventory</h2>
            <p class="admin-panel-desc">All ingested book volumes currently active in Neon Lakebase Postgres. Inspect semantic chunks, page mappings, or delete volumes.</p>
          </div>
          <div class="admin-search-toolbar">
            <div class="admin-search-box">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--text-dim); flex-shrink: 0;">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
              </svg>
              <input type="text" id="library-search-input" class="admin-search-input" placeholder="Search volumes by title..." oninput="filterLibraryTable()">
            </div>
          </div>
        </div>

        <div class="admin-table-wrap">
          <table class="admin-table" id="books-inventory-table">
            <thead>
              <tr>
                <th style="width: 60px;">ID</th>
                <th>Volume Details</th>
                <th>Author</th>
                <th>Description</th>
                <th style="text-align: center;">Chunks</th>
                <th style="text-align: right;">Actions</th>
              </tr>
            </thead>
            <tbody id="books-table-body">
              <?php if (empty($books)): ?>
                <tr id="empty-books-row">
                  <td colspan="6" class="empty-state">
                    No books in library. Switch to the <strong>Document Ingestion</strong> tab to drop your first volume.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($books as $b): ?>
                  <tr class="book-table-row" id="book-row-<?= $b['id'] ?>" data-title="<?= strtolower(htmlspecialchars($b['title'])) ?>" data-author="<?= strtolower(htmlspecialchars($b['author'] ?? '')) ?>">
                    <td style="font-family: var(--font-mono); color: var(--text-dim);"><?= $b['id'] ?></td>
                    <td>
                      <div class="table-book-title"><?= htmlspecialchars($b['title']) ?></div>
                      <div class="table-book-meta">Added <?= substr($b['created_at'] ?? '', 0, 10) ?> &bull; Lakebase Postgres</div>
                    </td>
                    <td style="color: var(--text-muted);"><?= htmlspecialchars($b['author'] ?? 'Unknown') ?></td>
                    <td style="color: var(--text-dim); max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                      <?= htmlspecialchars($b['description'] ?? 'Curated book volume') ?>
                    </td>
                    <td style="text-align: center;">
                      <span class="badge badge-accent">
                        <?= $b['chunks_count'] ?? 0 ?> chunks
                      </span>
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                      <button class="btn-row-action" onclick="openChunkInspector(<?= $b['id'] ?>, '<?= htmlspecialchars(addslashes($b['title'])) ?>')">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <circle cx="11" cy="11" r="8"></circle>
                          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <span>Inspect Chunks</span>
                      </button>
                      <button class="btn-row-action btn-row-delete" onclick="confirmDeleteBook(<?= $b['id'] ?>, '<?= htmlspecialchars(addslashes($b['title'])) ?>')">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <polyline points="3 6 5 6 21 6"></polyline>
                          <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                        </svg>
                        <span>Delete</span>
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 2: Document Ingestion Studio -->
    <div id="tab-ingest" class="admin-tab-pane">
      <div class="admin-panel-card">
        <div class="admin-panel-header">
          <div class="admin-panel-titles">
            <h2 class="admin-panel-title">Document &amp; PDF Ingestion Studio</h2>
            <p class="admin-panel-desc">Ingest multi-page PDFs, books, manuscripts, or markdown volumes. Client-side PDF parsing extracts pages and coordinates 768-dimensional Gemini vectorization.</p>
          </div>
        </div>

        <!-- Drag & Drop Zone -->
        <div id="admin-drop-zone" class="ingest-dropzone">
          <input type="file" id="admin-file-input" accept=".pdf,.txt,.md" style="display: none;">
          <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="color: var(--text-muted);">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
            <polyline points="14 2 14 8 20 8"></polyline>
            <line x1="12" y1="18" x2="12" y2="12"></line>
            <line x1="9" y1="15" x2="15" y2="15"></line>
          </svg>
          <div class="dropzone-label">Drop PDF, TXT, or Markdown volume here, or <span style="text-decoration: underline; color: var(--text-pure);">click to browse</span></div>
          <div class="dropzone-hint">Optimized for multi-page textbooks, manuals, and literary texts. Page markers <code>[Page X]</code> preserved.</div>

          <div id="ingest-progress-box" class="ingest-progress-box">
            <div class="ingest-progress-status">
              <span id="ingest-progress-label">Parsing document...</span>
              <span id="ingest-progress-percent">0%</span>
            </div>
            <div class="progress-track">
              <div id="ingest-progress-fill" class="progress-fill" style="width: 0%;"></div>
            </div>
          </div>
        </div>

        <!-- Ingestion Form -->
        <form id="admin-ingest-form" onsubmit="event.preventDefault(); submitAdminIngest();" style="display: flex; flex-direction: column; gap: var(--space-4);">
          <div class="form-row-2col">
            <div class="form-group">
              <label class="form-label" for="admin-title">Volume Title</label>
              <input type="text" id="admin-title" class="form-input" placeholder="e.g. English for Ethiopia Grade 8" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="admin-author">Author / Publisher</label>
              <input type="text" id="admin-author" class="form-input" placeholder="e.g. Ministry of Education">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="admin-desc">Description / Overview</label>
            <input type="text" id="admin-desc" class="form-input" placeholder="e.g. Official Grade 8 curriculum textbook covering economic activities, calendars, traffic rules, etc.">
          </div>

          <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center;">
              <label class="form-label" for="admin-content">Extracted Content &amp; Pages</label>
              <span id="content-word-counter" style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim);">0 words &bull; ~0 chunks</span>
            </div>
            <textarea id="admin-content" class="form-input" rows="8" placeholder="Extracted PDF text or pasted volume passages will appear here with [Page X] tags..." required style="resize: vertical; font-family: var(--font-mono); font-size: 13px; line-height: 1.55;"></textarea>
          </div>

          <!-- Step Progress Track -->
          <div class="ingest-steps-track" id="ingest-steps-tracker" style="display: none;">
            <div class="ingest-step-node" id="step-node-1">
              <strong>Step 1</strong>
              <span>PDF Extraction</span>
            </div>
            <div class="ingest-step-node" id="step-node-2">
              <strong>Step 2</strong>
              <span>Paragraph Chunking</span>
            </div>
            <div class="ingest-step-node" id="step-node-3">
              <strong>Step 3</strong>
              <span>768-dim Vectors</span>
            </div>
            <div class="ingest-step-node" id="step-node-4">
              <strong>Step 4</strong>
              <span>Postgres Commit</span>
            </div>
          </div>

          <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-subtle); padding-top: var(--space-4); flex-wrap: wrap; gap: var(--space-3);">
            <div style="display: flex; align-items: center; gap: var(--space-2);">
              <input type="checkbox" id="chk-auto-embed" checked style="accent-color: var(--color-accent); cursor: pointer; width: 16px; height: 16px;">
              <label for="chk-auto-embed" style="font-family: var(--font-mono); font-size: 13px; color: var(--text-muted); cursor: pointer;">
                Embed chunks using Gemini 768-dim vectors during ingestion
              </label>
            </div>
            <div style="display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap;">
              <span id="admin-form-msg" style="font-family: var(--font-mono); font-size: 13px; color: var(--text-dim);"></span>
              <button type="submit" id="btn-admin-submit" class="btn btn-primary">
                Ingest Volume into Neon Postgres
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- TAB 3: Diagnostics & Vectors -->
    <div id="tab-diagnostics" class="admin-tab-pane">
      <div class="admin-panel-card">
        <div class="admin-panel-header">
          <div class="admin-panel-titles">
            <h2 class="admin-panel-title">pgvector &amp; AI Neural Architecture</h2>
            <p class="admin-panel-desc">Real-time telemetry on Lakebase Postgres, vector embeddings coverage, and multi-model AI routing.</p>
          </div>
          <div style="display: flex; gap: var(--space-2); flex-wrap: wrap;">
            <button class="btn-admin-action" onclick="runSchemaMigrate()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"></path>
              </svg>
              <span>Verify DB Schema</span>
            </button>
            <button class="btn-admin-action" id="btn-backfill-full" onclick="triggerQuickBackfill()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="23 4 23 10 17 10"></polyline>
                <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
              </svg>
              <span>Backfill Missing Embeddings</span>
            </button>
          </div>
        </div>

        <div class="diag-grid">
          <!-- Neon Lakebase Postgres -->
          <div class="diag-card">
            <div class="diag-card-header">
              <span>Primary Storage</span>
              <span class="badge badge-success">CONNECTED</span>
            </div>
            <div class="diag-card-title">Neon Lakebase Postgres</div>
            <div class="diag-card-desc">Serverless PostgreSQL 16 on AWS us-west-2 (Oregon). Scaled pooling, instant branching, and transactional isolation.</div>
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim); margin-top: auto; border-top: 1px solid var(--border-subtle); padding-top: 8px;">
              HNSW Cosine Index &bull; vector(768)
            </div>
          </div>

          <!-- Gemini Embeddings -->
          <div class="diag-card">
            <div class="diag-card-header">
              <span>Embedding Engine</span>
              <span class="badge <?= $geminiConfigured ? 'badge-success' : 'badge-danger' ?>"><?= $geminiConfigured ? 'READY' : 'UNCONFIGURED' ?></span>
            </div>
            <div class="diag-card-title">Gemini gemini-embedding-2</div>
            <div class="diag-card-desc">768-dimensional normalized unit vectors for semantic document retrieval with sub-50ms cosine similarity searches.</div>
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim); margin-top: auto; border-top: 1px solid var(--border-subtle); padding-top: 8px;">
              Batch Limit: 32 chunks &bull; Dim: 768
            </div>
          </div>

          <!-- Groq LPUs -->
          <div class="diag-card">
            <div class="diag-card-header">
              <span>Inference Engine</span>
              <span class="badge <?= $groqConfigured ? 'badge-success' : 'badge-danger' ?>"><?= $groqConfigured ? 'READY' : 'UNCONFIGURED' ?></span>
            </div>
            <div class="diag-card-title">Groq LPUs &bull; Qwen 3.8 27B</div>
            <div class="diag-card-desc">Ultra-fast hardware token inference. Synthesizes grounded answers strictly based on verified book citations.</div>
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim); margin-top: auto; border-top: 1px solid var(--border-subtle); padding-top: 8px;">
              Cadence: ~300 tokens/sec &bull; Temp 0.2
            </div>
          </div>

          <!-- NVIDIA NIM Engine -->
          <div class="diag-card">
            <div class="diag-card-header">
              <span>NVIDIA NIM Engine</span>
              <span class="badge <?= $nvidiaConfigured ? 'badge-success' : 'badge-danger' ?>"><?= $nvidiaConfigured ? 'READY' : 'UNCONFIGURED' ?></span>
            </div>
            <div class="diag-card-title">NVIDIA NIM &bull; Nemotron 70B / Llama 70B</div>
            <div class="diag-card-desc">High-throughput GPU inference microservices. Enterprise-grade execution of Llama-3.1-Nemotron, Llama-3.3-70B, and DeepSeek R1 models.</div>
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim); margin-top: auto; border-top: 1px solid var(--border-subtle); padding-top: 8px;">
              Cadence: Enterprise NIM &bull; integrate.api.nvidia.com
            </div>
          </div>

          <!-- OpenRouter Cluster -->
          <div class="diag-card">
            <div class="diag-card-header">
              <span>Frontier Cluster</span>
              <span class="badge <?= $openrouterConfigured ? 'badge-success' : 'badge-danger' ?>"><?= $openrouterConfigured ? 'READY' : 'UNCONFIGURED' ?></span>
            </div>
            <div class="diag-card-title">OpenRouter &bull; DeepSeek R1 / Llama 70B</div>
            <div class="diag-card-desc">Deep reasoning and reasoning-focused synthesis models for high-complexity queries and structured study material generation.</div>
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim); margin-top: auto; border-top: 1px solid var(--border-subtle); padding-top: 8px;">
              Frontier Reasoning &bull; Cascaded Fallback
            </div>
          </div>
        </div>

        <!-- Telemetry Log Window -->
        <div class="form-group" style="margin-top: var(--space-2);">
          <span class="section-header-tag">Live Telemetry Log</span>
          <div id="diag-console-log" style="background: var(--surface-card); border: 1px solid var(--border-default); border-radius: var(--radius-sm); padding: 14px 16px; font-family: var(--font-mono); font-size: 13px; color: var(--text-muted); min-height: 100px; max-height: 240px; overflow-y: auto; line-height: 1.6;">
            [Ready] Verbose AI Admin Console initialized.<br>
            [Database] Connected to Neon Lakebase Postgres (AWS Oregon).<br>
            [Vector] <?= $embeddedChunks ?> of <?= $totalChunks ?> chunks vectorized (<?= $vectorPct ?>%).
          </div>
        </div>
      </div>
    </div>

    <!-- TAB 4: AI Overview & Waterfall Cascade -->
    <div id="tab-ai-overview" class="admin-tab-pane">
      <div class="admin-panel-card">
        <div class="admin-panel-header">
          <div class="admin-panel-titles">
            <h2 class="admin-panel-title">AI Provider Telemetry, Quotas &amp; Waterfall</h2>
            <p class="admin-panel-desc">Real-time model cluster metrics across Groq, OpenRouter, and Gemini. Live rate limits, fallthrough cascaded steps, and system reliability logs.</p>
          </div>
          <div style="display: flex; gap: var(--space-2); align-items: center; flex-wrap: wrap;">
            <button class="btn-admin-action" onclick="loadAIOverview(true)">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 4v6h-6"></path><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
              <span>Refresh Metrics</span>
            </button>
          </div>
        </div>

        <!-- Section A: Provider Usage & Quota Limits -->
        <div>
          <div class="section-header-tag">
            <span>[A] Provider Usage &amp; Rate Limits (Today / 7d / 30d)</span>
          </div>
          <div class="admin-kpi-grid" id="ai-overview-provider-grid">
            <div class="admin-kpi-card" style="text-align: center; color: var(--text-muted); font-family: var(--font-mono); font-size: 13px; padding: 24px;">
              Loading AI provider telemetry...
            </div>
          </div>
        </div>

        <!-- Section B: Waterfall Fallback Chain -->
        <div>
          <div class="section-header-tag">
            <span>[B] Unified Waterfall Fallback Cascade</span>
          </div>
          <div id="ai-overview-waterfall-container">
            <!-- Rendered dynamically -->
          </div>
        </div>

        <!-- Section C: Issues Log & AI Diagnostic Summary -->
        <div>
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--space-3); flex-wrap: wrap; gap: var(--space-2);">
            <div class="section-header-tag" style="margin-bottom: 0;">
              <span>[C] User Reliability &amp; System Issues</span>
            </div>
            <div style="display: flex; gap: var(--space-2); align-items: center; flex-wrap: wrap;">
              <select id="ai-summary-time-range" class="form-input" style="min-height: 38px; width: auto; padding: 6px 12px; font-size: 13px;">
                <option value="24h">Last 24 Hours</option>
                <option value="7d">Last 7 Days</option>
              </select>
              <button class="btn btn-primary" onclick="triggerAISummary()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>
                <span>AI Diagnostic Summary</span>
              </button>
            </div>
          </div>

          <!-- AI Diagnostic Summary Output Box -->
          <div id="ai-summary-box" class="ai-summary-card" style="display: none;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--space-3); border-bottom: 1px solid var(--border-subtle); padding-bottom: 8px;">
              <span style="font-family: var(--font-mono); font-size: 12px; color: var(--color-accent); text-transform: uppercase; font-weight: 600;">Executive Diagnostic Report</span>
              <span id="ai-summary-timestamp" style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim);"></span>
            </div>
            <div id="ai-summary-content" style="color: var(--text-main);"></div>
          </div>

          <!-- Grouped Issues & Problem Users Split -->
          <div class="grid-split">
            <!-- Grouped Issues Table -->
            <div class="sub-panel">
              <div style="display: flex; justify-content: space-between; align-items: center; font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
                <span>Grouped Incidents by Cause</span>
                <span id="issues-count-badge" class="badge badge-danger">0 incidents</span>
              </div>
              <div class="admin-table-wrap" style="max-height: 280px; overflow-y: auto;">
                <table class="admin-table">
                  <thead>
                    <tr>
                      <th>Cause / Code</th>
                      <th>Count</th>
                      <th>Users</th>
                      <th>Last Seen</th>
                    </tr>
                  </thead>
                  <tbody id="issues-grouped-tbody">
                    <tr><td colspan="4" class="empty-state">No recent incidents logged.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Affected Users Table -->
            <div class="sub-panel">
              <div style="font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
                Affected User Accounts
              </div>
              <div class="admin-table-wrap" style="max-height: 280px; overflow-y: auto;">
                <table class="admin-table">
                  <thead>
                    <tr>
                      <th>User ID</th>
                      <th>Failures</th>
                      <th>Last Error</th>
                      <th>Last Seen</th>
                    </tr>
                  </thead>
                  <tbody id="issues-users-tbody">
                    <tr><td colspan="4" class="empty-state">No affected users found.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- TAB 5: Usage & Telemetry -->
    <div id="tab-usage" class="admin-tab-pane">
      <div class="admin-panel-card">
        <div class="admin-panel-header">
          <div class="admin-panel-titles">
            <h2 class="admin-panel-title">Audience Telemetry, Conversion Funnel &amp; Engagement</h2>
            <p class="admin-panel-desc">Consent-based usage metrics collected via first-party pseudonymous VID. Strict privacy guarantee: zero message text or private book content stored.</p>
          </div>
          <div style="display: flex; gap: var(--space-2); align-items: center; flex-wrap: wrap;">
            <button class="btn-admin-action" onclick="loadUsageAnalytics(true)">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 4v6h-6"></path><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
              <span>Refresh Analytics</span>
            </button>
            <button class="btn-admin-action btn-danger" onclick="executePurgeAnalytics()">
              <span>Purge &gt; 180 Days</span>
            </button>
          </div>
        </div>

        <!-- Audience KPIs (DAU / WAU / MAU / Sessions) -->
        <div class="admin-kpi-grid" id="usage-kpi-grid">
          <!-- Rendered dynamically -->
        </div>

        <!-- Conversion Funnel -->
        <div>
          <div class="section-header-tag">
            <span>Conversion Funnel (Visit &rarr; Sign In &rarr; First Inquiry)</span>
          </div>
          <div class="funnel-container" id="usage-funnel-container">
            <!-- Rendered dynamically -->
          </div>
        </div>

        <!-- Features & Top Books Split -->
        <div class="grid-split">
          <!-- Top Features -->
          <div class="sub-panel">
            <div style="font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
              Top Features &amp; Actions (Last 30 Days)
            </div>
            <div id="usage-features-list" style="display: flex; flex-direction: column; gap: var(--space-2);">
              <!-- Rendered dynamically -->
            </div>
          </div>

          <!-- Top Books -->
          <div class="sub-panel">
            <div style="font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
              Most Consulted Book Volumes
            </div>
            <div class="admin-table-wrap" style="max-height: 260px; overflow-y: auto;">
              <table class="admin-table">
                <thead>
                  <tr>
                    <th>Volume Title</th>
                    <th>Inquiries</th>
                    <th>Opens</th>
                  </tr>
                </thead>
                <tbody id="usage-top-books-tbody">
                  <tr><td colspan="3" class="empty-state">No book consultations recorded.</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- Retention & Timeline -->
        <div class="grid-split">
          <!-- Retention Rates -->
          <div class="sub-panel">
            <div style="font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
              Returning Visitor Retention Cohorts
            </div>
            <div id="usage-retention-container" style="display: flex; flex-direction: column; gap: var(--space-3);">
              <!-- Rendered dynamically -->
            </div>
          </div>

          <!-- Recent Activity Timeline -->
          <div class="sub-panel">
            <div style="font-family: var(--font-mono); font-size: 13px; color: var(--text-pure);">
              Live Pseudonymous Event Feed
            </div>
            <div class="admin-table-wrap" style="max-height: 260px; overflow-y: auto;">
              <table class="admin-table">
                <thead>
                  <tr>
                    <th>Event</th>
                    <th>VID / User</th>
                    <th>Time</th>
                  </tr>
                </thead>
                <tbody id="usage-timeline-tbody">
                  <tr><td colspan="3" class="empty-state">Loading event stream...</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

      </div>
    </div>

  </div>

  <!-- TAB 6: Payment Review -->
  <div id="tab-payment-review" class="admin-tab-pane">
    <div class="admin-panel-card">
      <div class="admin-panel-header">
        <div class="admin-panel-titles">
          <h2 class="admin-panel-title">Telebirr Payment Review</h2>
          <p class="admin-panel-desc">Review receipts submitted via image OCR that require manual administrator approval before credits are granted.</p>
        </div>
        <div style="display: flex; gap: var(--space-2); align-items: center; flex-wrap: wrap;">
          <button class="btn-admin-action" onclick="loadPendingReceipts()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 4v6h-6"></path><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
            <span>Refresh Receipts</span>
          </button>
        </div>
      </div>

      <div class="admin-table-wrap">
        <table class="admin-table" id="pending-receipts-table">
          <thead>
            <tr>
              <th style="width: 60px;">ID</th>
              <th>Transaction ID</th>
              <th>Amount (Birr)</th>
              <th>Payer Phone</th>
              <th>Receiver Phone</th>
              <th>Payment Date</th>
              <th>Verified Via</th>
              <th>User Email</th>
              <th style="text-align: center;">Created</th>
              <th style="text-align: right;">Actions</th>
            </tr>
          </thead>
          <tbody id="pending-receipts-body">
            <tr>
              <td colspan="10" class="empty-state">No pending receipts. Click "Refresh Receipts" to load.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modal 1: Chunk Inspector Drawer -->
  <div id="chunk-modal" class="admin-modal-backdrop">
    <div class="admin-modal-box">
      <div class="admin-modal-header">
        <div>
          <h3 id="modal-chunk-title" style="font-size: 1.15rem; font-weight: 600; color: var(--text-pure); margin: 0;">Volume Chunks</h3>
          <span id="modal-chunk-sub" style="font-family: var(--font-mono); font-size: 12px; color: var(--text-muted);">Inspecting digested pages</span>
        </div>
        <button class="btn-row-action" onclick="closeChunkInspector()">&times; Close</button>
      </div>
      <div class="admin-modal-body" id="modal-chunks-list">
        <div class="empty-state">
          Loading volume chunks from database...
        </div>
      </div>
    </div>
  </div>

  <!-- Modal 2: Delete Confirmation Modal -->
  <div id="delete-modal" class="admin-modal-backdrop">
    <div class="admin-modal-box" style="max-width: 460px;">
      <div class="admin-modal-header">
        <h3 style="font-size: 1.15rem; font-weight: 600; color: var(--color-danger); margin: 0;">Delete Book Volume</h3>
        <button class="btn-row-action" onclick="closeDeleteModal()">&times;</button>
      </div>
      <div class="admin-modal-body">
        <p style="font-size: 14px; color: var(--text-main); margin: 0; line-height: 1.5;">
          Are you sure you want to permanently delete <strong id="delete-book-name" style="color: var(--text-pure);"></strong> from Neon Postgres?
        </p>
        <p style="font-size: 13px; color: var(--text-muted); margin: 0; line-height: 1.4;">
          All associated book chunks, page index markers, and 768-dim embeddings will be permanently removed.
        </p>
        <div style="display: flex; justify-content: flex-end; gap: var(--space-2); margin-top: var(--space-2);">
          <button class="btn-row-action" onclick="closeDeleteModal()">Cancel</button>
          <button class="btn-row-action btn-row-delete" id="btn-confirm-delete" onclick="executeDeleteBook()">Confirm Delete</button>
        </div>
      </div>
    </div>
  </div>

  <script src="/js/sfx.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
  <script>
    if (window.pdfjsLib) {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    let pendingDeleteBookId = null;

    // Tab Management
    function switchAdminTab(tabId) {
      window.SFX?.playBlip(750, 0.03);
      document.querySelectorAll('.admin-tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.getAttribute('data-tab') === tabId);
      });
      document.querySelectorAll('.admin-tab-pane').forEach(pane => {
        pane.classList.toggle('active', pane.id === tabId);
      });
      if (tabId === 'tab-ai-overview') {
        loadAIOverview();
      } else if (tabId === 'tab-usage') {
        loadUsageAnalytics();
      } else if (tabId === 'tab-payment-review') {
        loadPendingReceipts();
      }
    }

    // Load pending receipts for admin review
    async function loadPendingReceipts() {
      const tbody = document.getElementById('pending-receipts-body');
      const badge = document.getElementById('tab-payment-count-badge');
      tbody.innerHTML = '<tr><td colspan="10" class="empty-state">Loading pending receipts...</td></tr>';

      try {
        const res = await fetch('/api.php?action=admin_get_pending_receipts');
        const data = await res.json();
        if (data.success && Array.isArray(data.receipts)) {
          badge.textContent = data.receipts.length;
          if (data.receipts.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="empty-state">No pending receipts awaiting review.</td></tr>';
            return;
          }
          tbody.innerHTML = data.receipts.map(r => `
            <tr>
              <td style="font-family: var(--font-mono); color: var(--text-dim);">${r.id}</td>
              <td style="font-family: var(--font-mono);">${escapeHtml(r.transaction_id)}</td>
              <td>${parseFloat(r.amount).toFixed(2)}</td>
              <td>${escapeHtml(r.payer_phone || '-')}</td>
              <td>${escapeHtml(r.receiver_phone || '-')}</td>
              <td>${escapeHtml(r.payment_date || '-')}</td>
              <td><span class="badge" style="font-size: 11px;">${escapeHtml(r.verified_via)}</span></td>
              <td>${escapeHtml(r.user_email)}</td>
              <td style="font-family: var(--font-mono); font-size: 12px; color: var(--text-dim);">${(r.created_at || '').slice(0, 16)}</td>
              <td style="text-align: right; white-space: nowrap;">
                <button class="btn-row-action" onclick="approveReceipt(${r.id})" style="color: var(--color-success);">Approve</button>
                <button class="btn-row-action btn-row-delete" onclick="rejectReceipt(${r.id})" style="color: var(--color-danger);">Reject</button>
              </td>
            </tr>
          `).join('');
        } else {
          tbody.innerHTML = '<tr><td colspan="10" class="empty-state" style="color: var(--color-danger);">Failed to load receipts.</td></tr>';
        }
      } catch (e) {
        tbody.innerHTML = '<tr><td colspan="10" class="empty-state" style="color: var(--color-danger);">Network error loading receipts.</td></tr>';
      }
    }

    // Approve a pending receipt
    async function approveReceipt(receiptId) {
      const note = prompt('Optional approval note:');
      if (note === null) return;

      try {
        const res = await fetch('/api.php?action=admin_approve_receipt', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ receipt_id: receiptId, admin_note: note })
        });
        const data = await res.json();
        if (data.success) {
          alert('Receipt approved. Credits granted.');
          loadPendingReceipts();
        } else {
          alert(data.error || 'Approval failed.');
        }
      } catch (e) {
        alert('Network error approving receipt.');
      }
    }

    // Reject a pending receipt
    async function rejectReceipt(receiptId) {
      const note = prompt('Rejection reason:');
      if (note === null) return;

      try {
        const res = await fetch('/api.php?action=admin_reject_receipt', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ receipt_id: receiptId, admin_note: note })
        });
        const data = await res.json();
        if (data.success) {
          alert('Receipt rejected.');
          loadPendingReceipts();
        } else {
          alert(data.error || 'Rejection failed.');
        }
      } catch (e) {
        alert('Network error rejecting receipt.');
      }
    }

    // Filter Table
    function filterLibraryTable() {
      const q = document.getElementById('library-search-input').value.toLowerCase().trim();
      const rows = document.querySelectorAll('.book-table-row');
      rows.forEach(row => {
        const title = row.getAttribute('data-title') || '';
        const author = row.getAttribute('data-author') || '';
        const match = title.includes(q) || author.includes(q);
        row.style.display = match ? '' : 'none';
      });
    }

    // Word counter for content input
    const contentInput = document.getElementById('admin-content');
    const wordCounter = document.getElementById('content-word-counter');
    contentInput?.addEventListener('input', () => {
      const text = contentInput.value.trim();
      const words = text ? text.split(/\s+/).length : 0;
      const estChunks = Math.max(1, Math.ceil(text.length / 1400));
      wordCounter.textContent = `${words} words \u2022 ~${estChunks} semantic chunks`;
    });

    // Ingestion File Drop & PDF Extraction
    const dropZone = document.getElementById('admin-drop-zone');
    const fileInput = document.getElementById('admin-file-input');
    const progressBox = document.getElementById('ingest-progress-box');
    const progressLabel = document.getElementById('ingest-progress-label');
    const progressPercent = document.getElementById('ingest-progress-percent');
    const progressFill = document.getElementById('ingest-progress-fill');
    const titleInput = document.getElementById('admin-title');
    const authorInput = document.getElementById('admin-author');
    const descInput = document.getElementById('admin-desc');
    const btnSubmit = document.getElementById('btn-admin-submit');
    const formMsg = document.getElementById('admin-form-msg');
    const stepsTracker = document.getElementById('ingest-steps-tracker');

    dropZone?.addEventListener('click', () => {
      window.SFX?.playBlip(650, 0.03);
      fileInput.click();
    });

    ['dragenter', 'dragover'].forEach(name => {
      dropZone?.addEventListener(name, (e) => {
        e.preventDefault();
        dropZone.classList.add('dragover');
      });
    });

    ['dragleave', 'drop'].forEach(name => {
      dropZone?.addEventListener(name, (e) => {
        e.preventDefault();
        dropZone.classList.remove('dragover');
      });
    });

    dropZone?.addEventListener('drop', (e) => {
      const files = e.dataTransfer?.files;
      if (files && files.length > 0) processIncomingFile(files[0]);
    });

    fileInput?.addEventListener('change', (e) => {
      const files = e.target.files;
      if (files && files.length > 0) processIncomingFile(files[0]);
    });

    async function processIncomingFile(file) {
      if (!file) return;
      window.SFX?.playBlip(820, 0.04);
      const cleanName = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]/g, ' ');
      if (!titleInput.value) {
        titleInput.value = cleanName.charAt(0).toUpperCase() + cleanName.slice(1);
      }

      progressBox.style.display = 'flex';
      setIngestProgress(5, 'Reading file binary...');

      if (file.name.toLowerCase().endsWith('.pdf')) {
        try {
          const buffer = await file.arrayBuffer();
          const pdf = await window.pdfjsLib.getDocument({ data: buffer }).promise;
          let fullText = '';
          const totalPages = pdf.numPages;

          for (let p = 1; p <= totalPages; p++) {
            const pct = Math.round((p / totalPages) * 100);
            setIngestProgress(pct, `Extracting PDF: Page ${p} of ${totalPages}...`);
            const page = await pdf.getPage(p);
            const textContent = await page.getTextContent();
            fullText += `\n\n[Page ${p}]\n` + textContent.items.map(i => i.str).join(' ');
          }

          contentInput.value = fullText.trim();
          contentInput.dispatchEvent(new Event('input'));
          setIngestProgress(100, `Successfully parsed ${totalPages} pages from ${file.name}`);
          window.SFX?.playReplyChime();
        } catch (err) {
          setIngestProgress(0, 'Error parsing PDF: ' + err.message);
        }
      } else {
        const reader = new FileReader();
        reader.onload = () => {
          contentInput.value = reader.result;
          contentInput.dispatchEvent(new Event('input'));
          setIngestProgress(100, `Loaded text: ${file.name} (${Math.round(file.size / 1024)} KB)`);
          window.SFX?.playReplyChime();
        };
        reader.readAsText(file);
      }
    }

    function setIngestProgress(pct, msg) {
      if (progressFill) progressFill.style.width = pct + '%';
      if (progressPercent) progressPercent.textContent = pct + '%';
      if (progressLabel) progressLabel.textContent = msg;
    }

    // Submit Ingestion
    async function submitAdminIngest() {
      const title = titleInput.value.trim();
      const author = authorInput.value.trim() || 'Unknown';
      const description = descInput.value.trim() || 'Curated library volume.';
      const content = contentInput.value.trim();

      if (!title || !content) return;

      btnSubmit.disabled = true;
      btnSubmit.textContent = 'Ingesting & Vectorizing...';
      formMsg.textContent = 'Processing volume chunks...';
      stepsTracker.style.display = 'grid';

      updateStepNode(1, 'done');
      updateStepNode(2, 'active');

      try {
        updateStepNode(2, 'done');
        updateStepNode(3, 'active');

        const res = await fetch('/api.php?action=ingest_book', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ title, author, description, content })
        });

        const data = await res.json();
        if (data.success) {
          updateStepNode(3, 'done');
          updateStepNode(4, 'done');
          window.SFX?.playReplyChime();
          formMsg.textContent = `Ingested "${title}" (${data.chunks_count} chunks, ${data.embedded_chunks} embedded)!`;
          setTimeout(() => window.location.reload(), 1400);
        } else {
          alert(data.error || 'Ingestion failed.');
          formMsg.textContent = 'Ingestion error.';
        }
      } catch (err) {
        alert('Network failure while committing book.');
        formMsg.textContent = 'Network error.';
      } finally {
        btnSubmit.disabled = false;
        btnSubmit.textContent = 'Ingest Volume into Neon Postgres';
      }
    }

    function updateStepNode(num, status) {
      const node = document.getElementById('step-node-' + num);
      if (!node) return;
      node.classList.remove('active', 'done');
      if (status) node.classList.add(status);
    }

    // Chunk Inspector
    async function openChunkInspector(bookId, bookTitle) {
      window.SFX?.playBlip(720, 0.03);
      const modal = document.getElementById('chunk-modal');
      const titleEl = document.getElementById('modal-chunk-title');
      const subEl = document.getElementById('modal-chunk-sub');
      const listEl = document.getElementById('modal-chunks-list');

      titleEl.textContent = bookTitle;
      subEl.textContent = `Book ID: ${bookId} \u2022 Loading chunks...`;
      listEl.innerHTML = '<div class="empty-state">Querying chunks from Neon Postgres...</div>';
      modal.classList.add('open');

      try {
        const res = await fetch(`/api.php?action=get_book_chunks&book_id=${bookId}`);
        const data = await res.json();
        if (data.success && Array.isArray(data.chunks)) {
          subEl.textContent = `Book ID: ${bookId} \u2022 ${data.chunks.length} chunks indexed`;
          listEl.innerHTML = '';

          data.chunks.forEach((c, idx) => {
            const card = document.createElement('div');
            card.className = 'chunk-item-card';
            const isVec = c.is_embedded;
            card.innerHTML = `
              <div class="chunk-item-header">
                <span>#${c.chunk_index || (idx + 1)} &bull; ${escapeHtml(c.chapter_title || 'Section')} &bull; ${c.char_length || 0} chars</span>
                <span class="badge ${isVec ? 'badge-accent' : 'badge-muted'}">${isVec ? '768-DIM VECTORIZED' : 'PENDING'}</span>
              </div>
              <div class="chunk-item-text">${escapeHtml(c.chunk_text)}</div>
            `;
            listEl.appendChild(card);
          });
        } else {
          listEl.innerHTML = '<div class="empty-state" style="color: var(--color-danger);">Failed to load chunks.</div>';
        }
      } catch (e) {
        listEl.innerHTML = '<div class="empty-state" style="color: var(--color-danger);">Network error loading chunks.</div>';
      }
    }

    function closeChunkInspector() {
      window.SFX?.playBlip(500, 0.03);
      document.getElementById('chunk-modal').classList.remove('open');
    }

    // Delete Volume
    function confirmDeleteBook(bookId, bookTitle) {
      window.SFX?.playBlip(440, 0.04);
      pendingDeleteBookId = bookId;
      document.getElementById('delete-book-name').textContent = `"${bookTitle}" (ID: ${bookId})`;
      document.getElementById('delete-modal').classList.add('open');
    }

    function closeDeleteModal() {
      window.SFX?.playBlip(500, 0.03);
      pendingDeleteBookId = null;
      document.getElementById('delete-modal').classList.remove('open');
    }

    async function executeDeleteBook() {
      if (!pendingDeleteBookId) return;
      const btn = document.getElementById('btn-confirm-delete');
      btn.disabled = true;
      btn.textContent = 'Deleting...';

      try {
        const res = await fetch('/api.php?action=delete_book', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ book_id: pendingDeleteBookId })
        });
        const data = await res.json();
        if (data.success) {
          const row = document.getElementById('book-row-' + pendingDeleteBookId);
          if (row) row.remove();
          closeDeleteModal();
          window.location.reload();
        } else {
          alert(data.error || 'Delete failed.');
        }
      } catch (err) {
        alert('Network error deleting book.');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Confirm Delete';
      }
    }

    // Backfill Trigger
    async function triggerQuickBackfill() {
      window.SFX?.playBlip(800, 0.04);
      logDiag('[Vector Backfill] Initiating batch embedding call...');
      const btn = document.getElementById('btn-backfill-full');
      if (btn) btn.disabled = true;

      try {
        const res = await fetch('/api.php?action=backfill_embeddings');
        const data = await res.json();
        if (data.success) {
          logDiag(`[Vector Backfill] ${data.message}`);
          if (data.embedding_pct !== undefined) {
            document.getElementById('kpi-vector-pct-badge').textContent = `${data.embedding_pct}%`;
            document.getElementById('kpi-vector-progress').style.width = `${data.embedding_pct}%`;
            document.getElementById('kpi-vector-count').innerHTML = `${data.embedded_chunks} <span style="font-size: 1rem; color: var(--text-dim); font-weight: normal;">/ ${data.total_chunks}</span>`;
          }
          if (data.remaining > 0) {
            logDiag(`[Vector Backfill] Triggering next batch (${data.remaining} remaining)...`);
            setTimeout(triggerQuickBackfill, 1500);
          } else {
            window.SFX?.playReplyChime();
            logDiag('[Vector Backfill] All chunks successfully vectorized in pgvector!');
          }
        } else {
          logDiag(`[Vector Backfill Error] ${data.error || 'Backfill failed.'}`);
        }
      } catch (e) {
        logDiag(`[Vector Backfill Error] Network connection error.`);
      } finally {
        if (btn) btn.disabled = false;
      }
    }

    // Schema Migrate
    async function runSchemaMigrate() {
      window.SFX?.playBlip(700, 0.03);
      logDiag('[Schema] Running database migration and vector extension verify...');
      try {
        const res = await fetch('/api.php?action=migrate');
        const data = await res.json();
        if (data.success) {
          logDiag('[Schema Success] Database schema and HNSW indexes verified.');
          window.SFX?.playReplyChime();
        } else {
          logDiag(`[Schema Error] ${data.error}`);
        }
      } catch (e) {
        logDiag('[Schema Error] Network error running migration.');
      }
    }

    function logDiag(msg) {
      const consoleEl = document.getElementById('diag-console-log');
      if (!consoleEl) return;
      const time = new Date().toLocaleTimeString();
      consoleEl.innerHTML += `<br>[${time}] ${escapeHtml(msg)}`;
      consoleEl.scrollTop = consoleEl.scrollHeight;
    }

    function escapeHtml(str) {
      if (!str) return '';
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    function formatMarkdown(str) {
      if (!str) return '';
      let html = escapeHtml(str);
      html = html.replace(/### (.*?)\n/g, '<h4 style="color:var(--text-pure); margin:14px 0 6px 0; font-size:15px; font-weight:600;">$1</h4>');
      html = html.replace(/#### (.*?)\n/g, '<h5 style="color:var(--color-accent); margin:10px 0 4px 0; font-size:13px; font-weight:600;">$1</h5>');
      html = html.replace(/\*\*(.*?)\*\*/g, '<strong style="color:var(--text-pure); font-weight:600;">$1</strong>');
      html = html.replace(/\*(.*?)\*/g, '<em>$1</em>');
      html = html.replace(/`([^`]+)`/g, '<code style="background:var(--surface-card); padding:2px 6px; border-radius:4px; font-family:var(--font-mono); font-size:12px; border:1px solid var(--border-subtle);">$1</code>');
      html = html.replace(/• (.*?)\n/g, '<div style="margin-left:14px; margin-bottom:4px;">&bull; $1</div>');
      html = html.replace(/\n\n/g, '<br><br>');
      return html;
    }

    // =========================================================================
    // AI Overview & Reliability Telemetry
    // =========================================================================
    let aiOverviewLoaded = false;
    let usageAnalyticsLoaded = false;

    async function loadAIOverview(force = false) {
      if (aiOverviewLoaded && !force) return;
      const grid = document.getElementById('ai-overview-provider-grid');
      const wfContainer = document.getElementById('ai-overview-waterfall-container');

      try {
        const res = await fetch('/api.php?action=admin_ai_overview');
        const data = await res.json();
        if (!data.success) {
          grid.innerHTML = `<div class="admin-kpi-card" style="color: var(--color-danger);">Failed to load AI overview: ${escapeHtml(data.error || 'Server error')}</div>`;
          return;
        }

        aiOverviewLoaded = true;
        const u = data.usage || {};
        const q = data.quotas || {};

        // 1. Render Provider Grid (Groq, NVIDIA NIM, OpenRouter, Gemini, Combined)
        const groqQuota = q.groq || {};
        const nvQuota = q.nvidia || {};
        const orQuota = q.openrouter || {};
        const gemQuota = q.gemini || {};

        const groqRemReq = groqQuota.remaining_requests !== null && groqQuota.remaining_requests !== undefined ? Number(groqQuota.remaining_requests).toLocaleString() : 'Active (LPUs)';
        const groqLimitReq = groqQuota.limit_requests ? Number(groqQuota.limit_requests).toLocaleString() : 'Active';
        const groqPct = (groqQuota.limit_requests && groqQuota.remaining_requests) 
          ? Math.max(0, Math.min(100, Math.round((1 - (groqQuota.remaining_requests / groqQuota.limit_requests)) * 100))) 
          : 5;

        const nvLimit = nvQuota.limit_requests || 1000;
        const nvUsed = nvQuota.used_requests || 0;
        const nvRem = nvQuota.remaining_requests !== undefined ? nvQuota.remaining_requests : Math.max(0, nvLimit - nvUsed);
        const nvPct = Math.max(0, Math.min(100, Math.round((nvUsed / nvLimit) * 100)));

        const orUsage = orQuota.usage ? '$' + Number(orQuota.usage).toFixed(2) : '$0.00';
        const orLimit = orQuota.limit ? '$' + Number(orQuota.limit).toFixed(2) : 'Active';
        const orPct = (orQuota.limit && orQuota.usage) 
          ? Math.max(0, Math.min(100, Math.round((orQuota.usage / orQuota.limit) * 100))) 
          : 10;

        const gemLimit = gemQuota.limit_requests || 1500;
        const gemUsed = gemQuota.used_requests || 0;
        const gemRem = gemQuota.remaining_requests !== undefined ? gemQuota.remaining_requests : Math.max(0, gemLimit - gemUsed);
        const gemPct = Math.max(0, Math.min(100, Math.round((gemUsed / gemLimit) * 100)));

        grid.innerHTML = `
          <!-- Groq -->
          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>Groq LPUs (Fast)</span>
              <span class="badge badge-success">Ultra-Fast</span>
            </div>
            <div class="admin-kpi-value">${(u.groq?.requests_today || 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">req today</span></div>
            <div class="admin-kpi-sub" style="display: flex; flex-direction: column; gap: 4px;">
              <div>Tokens: ${(u.groq?.tokens_today || 0).toLocaleString()} today &bull; ${(u.groq?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Requests 7d: ${(u.groq?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.groq?.requests_30d || 0).toLocaleString()}</div>
              <div>429 Limits: <strong style="color: ${u.groq?.status_429_7d > 0 ? 'var(--color-danger)' : 'var(--text-pure)'};">${u.groq?.status_429_7d || 0}</strong> &bull; Latency: ${u.groq?.avg_latency_ms || 0}ms</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono);">
                  <span>Rem: ${groqRemReq}</span>
                  <span>Limit: ${groqLimitReq}</span>
                </div>
                <div class="quota-track"><div class="quota-bar ${groqPct > 80 ? 'danger' : ''}" style="width: ${groqPct}%;"></div></div>
              </div>
            </div>
          </div>

          <!-- NVIDIA NIM -->
          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>NVIDIA NIM</span>
              <span class="badge badge-success">Enterprise</span>
            </div>
            <div class="admin-kpi-value">${(u.nvidia?.requests_today || 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">req today</span></div>
            <div class="admin-kpi-sub" style="display: flex; flex-direction: column; gap: 4px;">
              <div>Tokens: ${(u.nvidia?.tokens_today || 0).toLocaleString()} today &bull; ${(u.nvidia?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Requests 7d: ${(u.nvidia?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.nvidia?.requests_30d || 0).toLocaleString()}</div>
              <div>429 Limits: <strong style="color: ${u.nvidia?.status_429_7d > 0 ? 'var(--color-danger)' : 'var(--text-pure)'};">${u.nvidia?.status_429_7d || 0}</strong> &bull; Latency: ${u.nvidia?.avg_latency_ms || 0}ms</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono);">
                  <span>Daily Quota: ${nvRem} left</span>
                  <span>Cap: ${nvLimit} / day</span>
                </div>
                <div class="quota-track"><div class="quota-bar ${nvPct > 80 ? 'danger' : ''}" style="width: ${nvPct}%;"></div></div>
              </div>
            </div>
          </div>
              <div>Tokens: ${(u.groq?.tokens_today || 0).toLocaleString()} today &bull; ${(u.groq?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Requests 7d: ${(u.groq?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.groq?.requests_30d || 0).toLocaleString()}</div>
              <div>429 Limits: <strong style="color: ${u.groq?.status_429_7d > 0 ? 'var(--color-danger)' : 'var(--text-pure)'};">${u.groq?.status_429_7d || 0}</strong> &bull; Latency: ${u.groq?.avg_latency_ms || 0}ms</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono);">
                  <span>Rem: ${groqRemReq}</span>
                  <span>Limit: ${groqLimitReq}</span>
                </div>
                <div class="quota-track"><div class="quota-bar ${groqPct > 80 ? 'danger' : ''}" style="width: ${groqPct}%;"></div></div>
              </div>
            </div>
          </div>

          <!-- OpenRouter -->
          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>OpenRouter (Frontier)</span>
              <span class="badge badge-accent">Reasoning</span>
            </div>
            <div class="admin-kpi-value">${(u.openrouter?.requests_today || 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">req today</span></div>
            <div class="admin-kpi-sub" style="display: flex; flex-direction: column; gap: 4px;">
              <div>Tokens: ${(u.openrouter?.tokens_today || 0).toLocaleString()} today &bull; ${(u.openrouter?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Requests 7d: ${(u.openrouter?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.openrouter?.requests_30d || 0).toLocaleString()}</div>
              <div>429 Limits: <strong style="color: ${u.openrouter?.status_429_7d > 0 ? 'var(--color-danger)' : 'var(--text-pure)'};">${u.openrouter?.status_429_7d || 0}</strong> &bull; Latency: ${u.openrouter?.avg_latency_ms || 0}ms</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono);">
                  <span>Usage: ${orUsage}</span>
                  <span>Limit: ${orLimit}</span>
                </div>
                <div class="quota-track"><div class="quota-bar ${orPct > 80 ? 'danger' : ''}" style="width: ${orPct}%;"></div></div>
              </div>
            </div>
          </div>

          <!-- Gemini -->
          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>Google Gemini</span>
              <span class="badge badge-success">Flash &amp; Lite</span>
            </div>
            <div class="admin-kpi-value">${(u.gemini?.requests_today || 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">req today</span></div>
            <div class="admin-kpi-sub" style="display: flex; flex-direction: column; gap: 4px;">
              <div>Tokens: ${(u.gemini?.tokens_today || 0).toLocaleString()} today &bull; ${(u.gemini?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Requests 7d: ${(u.gemini?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.gemini?.requests_30d || 0).toLocaleString()}</div>
              <div>429 Limits: <strong style="color: ${u.gemini?.status_429_7d > 0 ? 'var(--color-danger)' : 'var(--text-pure)'};">${u.gemini?.status_429_7d || 0}</strong> &bull; Latency: ${u.gemini?.avg_latency_ms || 0}ms</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono);">
                  <span>Daily Quota: ${gemRem} left</span>
                  <span>Cap: ${gemLimit} / day</span>
                </div>
                <div class="quota-track"><div class="quota-bar ${gemPct > 80 ? 'danger' : ''}" style="width: ${gemPct}%;"></div></div>
              </div>
            </div>
          </div>

          <!-- Combined Total -->
          <div class="admin-kpi-card" style="border-color: var(--color-accent);">
            <div class="admin-kpi-label">
              <span style="color: var(--color-accent);">All-Provider Total</span>
              <span class="badge badge-accent">Combined</span>
            </div>
            <div class="admin-kpi-value">${(u.combined?.requests_today || 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">req today</span></div>
            <div class="admin-kpi-sub" style="display: flex; flex-direction: column; gap: 4px;">
              <div>Tokens: <strong>${(u.combined?.tokens_today || 0).toLocaleString()}</strong> today &bull; ${(u.combined?.tokens_7d || 0).toLocaleString()} (7d)</div>
              <div>Total Requests 7d: ${(u.combined?.requests_7d || 0).toLocaleString()} &bull; 30d: ${(u.combined?.requests_30d || 0).toLocaleString()}</div>
              <div>Errors 7d: ${(u.combined?.errors_7d || 0).toLocaleString()} &bull; 429 Count: ${(u.combined?.status_429_7d || 0).toLocaleString()}</div>
              <div style="margin-top: 6px;">
                <div style="display: flex; justify-content: space-between; font-size: 12px; font-family: var(--font-mono); color: var(--text-muted);">
                  <span>Overall Health</span>
                  <span>${u.combined?.errors_7d > 0 ? 'Degraded Fallbacks' : '100% Cascade Operational'}</span>
                </div>
                <div class="quota-track"><div class="quota-bar" style="width: 100%; background: var(--color-accent);"></div></div>
              </div>
            </div>
          </div>
        `;

        // 2. Render Waterfall Cascades (Pro, Med, Light)
        const wf = data.waterfall || {};
        let wfHtml = '';
        const tierLabels = {
          'pro': { name: 'Verbose Pro Cluster', burn: '25 credits/turn', desc: 'Highest intelligence contemplative reasoning' },
          'medium': { name: 'Verbose Medium Cluster', burn: '5 credits/turn', desc: 'Balanced intelligence & fast throughput' },
          'light': { name: 'Verbose Light Cluster', burn: '1 credit/turn', desc: 'Instant inference & low latency' }
        };

        for (const [tierKey, steps] of Object.entries(wf)) {
          const tInfo = tierLabels[tierKey] || { name: tierKey, burn: '', desc: '' };
          let stepsHtml = '';
          (steps || []).forEach((step, idx) => {
            const modelsList = (step.models || []).map(m => `<span class="badge" style="font-size: 11px; margin: 2px 2px 2px 0;">${escapeHtml(m)}</span>`).join('');
            stepsHtml += `
              <div class="waterfall-step-card ${idx === 0 ? 'active-step' : ''}">
                <div class="waterfall-step-header">
                  <span style="color: ${idx === 0 ? 'var(--color-accent)' : 'var(--text-pure)'}; font-weight: 600;">Step ${step.step}: ${step.provider.toUpperCase()}</span>
                  <span style="color: var(--text-dim);">${step.avg_latency_ms}ms</span>
                </div>
                <div style="margin: 4px 0; display: flex; flex-wrap: wrap;">${modelsList}</div>
                <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-muted); display: flex; flex-direction: column; gap: 2px;">
                  <div>Attempts (7d): <strong style="color: var(--text-pure);">${step.attempts}</strong> &bull; Success: <strong style="color: var(--color-success);">${step.success}</strong></div>
                  <div>Fails: <strong style="color: ${step.fails > 0 ? 'var(--color-danger)' : 'var(--text-muted)'};">${step.fails}</strong> &bull; 429s: <strong style="color: ${step.c429 > 0 ? 'var(--color-danger)' : 'var(--text-muted)'};">${step.c429}</strong></div>
                  ${step.last_error ? `<div style="color: var(--color-danger); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Last: ${escapeHtml(step.last_error)}</div>` : ''}
                </div>
              </div>
            `;
            if (idx < steps.length - 1) {
              stepsHtml += `<div class="waterfall-arrow" title="Fallthrough on failure">&rarr;</div>`;
            }
          });

          // Append local grounding terminal step
          stepsHtml += `
            <div class="waterfall-arrow">&rarr;</div>
            <div class="waterfall-step-card" style="border-style: dashed;">
              <div class="waterfall-step-header">
                <span style="color: var(--text-pure); font-weight: 600;">Fallback: Local Engine</span>
                <span style="color: var(--color-success);">0ms</span>
              </div>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px; line-height: 1.4;">
                Zero-hallucination semantic excerpt extraction directly from verified textbook chunks.
              </div>
            </div>
          `;

          wfHtml += `
            <div class="waterfall-tier-card">
              <div class="waterfall-header">
                <div>
                  <strong style="color: var(--text-pure); font-size: 14px;">${tInfo.name}</strong>
                  <span style="color: var(--text-muted); font-size: 13px; margin-left: 8px;">${tInfo.desc}</span>
                </div>
                <span class="badge badge-accent">${tInfo.burn}</span>
              </div>
              <div class="waterfall-chain-flow">${stepsHtml}</div>
            </div>
          `;
        }

        wfContainer.innerHTML = wfHtml;

        // 3. Render Issues & Problem Users
        const iss = data.issues || {};
        document.getElementById('issues-count-badge').textContent = `${iss.today_count || 0} today / ${iss.seven_days_count || 0} (7d)`;

        const groupedTbody = document.getElementById('issues-grouped-tbody');
        if (iss.grouped && iss.grouped.length > 0) {
          groupedTbody.innerHTML = iss.grouped.map(g => `
            <tr>
              <td>
                <div style="font-weight: 600; color: var(--text-pure);">${escapeHtml(g.type)}</div>
                <div style="font-family: var(--font-mono); font-size: 11px; color: var(--text-dim);">${escapeHtml(g.short_error_code)}</div>
              </td>
              <td><strong style="color: var(--color-danger);">${g.count}</strong></td>
              <td>${g.affected_users_count || 0} user(s)</td>
              <td style="color: var(--text-dim);">${(g.last_seen || '').slice(0, 16)}</td>
            </tr>
          `).join('');
        } else {
          groupedTbody.innerHTML = `<tr><td colspan="4" class="empty-state">All systems nominal &bull; 0 logged incidents in last 7 days</td></tr>`;
        }

        const usersTbody = document.getElementById('issues-users-tbody');
        if (iss.problem_users && iss.problem_users.length > 0) {
          usersTbody.innerHTML = iss.problem_users.map(u => `
            <tr>
              <td><span style="font-family: var(--font-mono); color: var(--color-accent);">User #${u.user_id}</span></td>
              <td><strong style="color: var(--color-danger);">${u.issue_count}</strong></td>
              <td><span class="badge" style="font-size: 11px;">${escapeHtml(u.last_type || 'error')}</span></td>
              <td style="color: var(--text-dim);">${(u.last_seen || '').slice(0, 16)}</td>
            </tr>
          `).join('');
        } else {
          usersTbody.innerHTML = `<tr><td colspan="4" class="empty-state">Zero user accounts experiencing repeated errors.</td></tr>`;
        }

      } catch (err) {
        grid.innerHTML = `<div class="admin-kpi-card" style="color: var(--color-danger);">Network error loading AI overview.</div>`;
      }
    }

    async function triggerAISummary() {
      const range = document.getElementById('ai-summary-time-range').value;
      const box = document.getElementById('ai-summary-box');
      const content = document.getElementById('ai-summary-content');
      const tsLabel = document.getElementById('ai-summary-timestamp');

      box.style.display = 'block';
      content.innerHTML = '<div style="color: var(--text-muted); font-family: var(--font-mono); font-size: 13px;">Generating AI diagnostic reliability summary from telemetry logs (zero PII)...</div>';

      try {
        const res = await fetch(`/api.php?action=admin_ai_summary&range=${encodeURIComponent(range)}`);
        const data = await res.json();
        if (data.success && data.summary) {
          tsLabel.textContent = (data.is_cached ? '[Cached] ' : '[Live] ') + (data.created_at || '');
          content.innerHTML = formatMarkdown(data.summary);
        } else {
          content.innerHTML = `<span style="color: var(--color-danger);">Failed to generate summary: ${escapeHtml(data.error || 'Server error')}</span>`;
        }
      } catch (err) {
        content.innerHTML = `<span style="color: var(--color-danger);">Network error generating diagnostic report.</span>`;
      }
    }

    // =========================================================================
    // Usage Analytics & Audience Telemetry
    // =========================================================================
    async function loadUsageAnalytics(force = false) {
      if (usageAnalyticsLoaded && !force) return;
      const kpiGrid = document.getElementById('usage-kpi-grid');
      const funnelContainer = document.getElementById('usage-funnel-container');

      try {
        const res = await fetch('/api.php?action=admin_usage');
        const data = await res.json();
        if (!data.success) {
          kpiGrid.innerHTML = `<div class="admin-kpi-card" style="color: var(--color-danger);">Failed to load usage data: ${escapeHtml(data.error || 'Server error')}</div>`;
          return;
        }

        usageAnalyticsLoaded = true;
        const dau = data.dau || 0;
        const wau = data.wau || 0;
        const mau = data.mau || 0;
        const sess = data.sessions || {};

        // 1. KPI Grid
        kpiGrid.innerHTML = `
          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>DAU (Daily Active)</span>
              <span class="badge badge-success">Last 24h</span>
            </div>
            <div class="admin-kpi-value">${dau.toLocaleString()}</div>
            <div class="admin-kpi-sub">Unique pseudonymous visitors &amp; users active today</div>
          </div>

          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>WAU (Weekly Active)</span>
              <span class="badge badge-success">Last 7d</span>
            </div>
            <div class="admin-kpi-value">${wau.toLocaleString()}</div>
            <div class="admin-kpi-sub">Distinct active users across the past 7 days</div>
          </div>

          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>MAU (Monthly Active)</span>
              <span class="badge badge-success">Last 30d</span>
            </div>
            <div class="admin-kpi-value">${mau.toLocaleString()}</div>
            <div class="admin-kpi-sub">Monthly active user footprint</div>
          </div>

          <div class="admin-kpi-card">
            <div class="admin-kpi-label">
              <span>User Sessions</span>
              <span class="badge">Activity</span>
            </div>
            <div class="admin-kpi-value">${(data.sessions_today ?? sess.today ?? 0).toLocaleString()} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">today</span></div>
            <div class="admin-kpi-sub">${(data.sessions_30d ?? sess.thirty_days ?? 0).toLocaleString()} sessions (30d)</div>
          </div>
        `;

        // 2. Conversion Funnel
        const f = data.funnel || {};
        const vCount = f.visitors || f.visits || 0;
        const lCount = f.logins || 0;
        const qCount = f.inquiries || f.questions || 0;
        const lPct = vCount > 0 ? Math.round((lCount / vCount) * 100) : 0;
        const qPct = vCount > 0 ? Math.round((qCount / vCount) * 100) : 0;

        funnelContainer.innerHTML = `
          <div class="funnel-step">
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-muted);">Stage 1: Visitor Arrival</div>
            <div style="font-family: var(--font-mono); font-size: 1.5rem; font-weight: 600; color: var(--text-pure);">${vCount.toLocaleString()}</div>
            <div style="font-size: 13px; color: var(--text-muted);">100% of landing audience</div>
            <div class="quota-track"><div class="quota-bar" style="width: 100%;"></div></div>
          </div>

          <div class="funnel-step">
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-muted);">Stage 2: Sign-In / Account Link</div>
            <div style="font-family: var(--font-mono); font-size: 1.5rem; font-weight: 600; color: var(--text-pure);">${lCount.toLocaleString()}</div>
            <div style="font-size: 13px; color: var(--color-accent);">${lPct}% conversion from visitor</div>
            <div class="quota-track"><div class="quota-bar" style="width: ${lPct}%; background: var(--color-accent);"></div></div>
          </div>

          <div class="funnel-step">
            <div style="font-family: var(--font-mono); font-size: 12px; color: var(--text-muted);">Stage 3: First Inquiry Engaged</div>
            <div style="font-family: var(--font-mono); font-size: 1.5rem; font-weight: 600; color: var(--text-pure);">${qCount.toLocaleString()}</div>
            <div style="font-size: 13px; color: var(--color-success);">${qPct}% of audience asking questions</div>
            <div class="quota-track"><div class="quota-bar" style="width: ${qPct}%; background: var(--color-success);"></div></div>
          </div>
        `;

        // 3. Top Features
        const featList = document.getElementById('usage-features-list');
        const feats = data.top_features || data.features || [];
        if (feats.length > 0) {
          const maxFeat = Math.max(1, feats[0].usage_count ?? feats[0].count ?? 1);
          featList.innerHTML = feats.map(feat => {
            const fName = feat.feature_name || feat.event_type || 'Unknown';
            const fCount = feat.usage_count ?? feat.count ?? 0;
            const pct = Math.round((fCount / maxFeat) * 100);
            return `
              <div>
                <div style="display: flex; justify-content: space-between; font-family: var(--font-mono); font-size: 12px; margin-bottom: 4px;">
                  <span style="color: var(--text-pure);">${escapeHtml(fName)}</span>
                  <span style="color: var(--text-muted);">${fCount.toLocaleString()}</span>
                </div>
                <div class="quota-track"><div class="quota-bar" style="width: ${pct}%; background: var(--color-accent);"></div></div>
              </div>
            `;
          }).join('');
        } else {
          featList.innerHTML = `<div class="empty-state">No feature usage events recorded yet.</div>`;
        }

        // 4. Top Books
        const tbTbody = document.getElementById('usage-top-books-tbody');
        const topBooks = data.top_books || [];
        if (topBooks.length > 0) {
          tbTbody.innerHTML = topBooks.map(b => `
            <tr>
              <td><strong style="color: var(--text-pure);">${escapeHtml(b.title)}</strong></td>
              <td><span style="font-family: var(--font-mono); color: var(--color-accent);">${b.count ?? b.inquiries_count ?? 0}</span></td>
              <td><span style="font-family: var(--font-mono); color: var(--text-dim);">${b.opens_count ?? '-'}</span></td>
            </tr>
          `).join('');
        } else {
          tbTbody.innerHTML = `<tr><td colspan="3" class="empty-state">No book activity tracked yet.</td></tr>`;
        }

        // 5. Retention
        const retContainer = document.getElementById('usage-retention-container');
        const ret = data.retention || {};
        const d1 = ret.d1_pct !== undefined ? `${ret.d1_pct}%` : (ret.day_1 ?? '0%');
        const w1 = ret.w1_pct !== undefined ? `${ret.w1_pct}%` : (ret.day_7 ?? '0%');
        const m1 = ret.m1_pct !== undefined ? `${ret.m1_pct}%` : (ret.day_30 ?? '0%');
        retContainer.innerHTML = `
          <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-subtle); padding-bottom: 8px;">
            <span style="font-size: 13px; color: var(--text-main);">1-Day Retention (D1)</span>
            <strong style="font-family: var(--font-mono); color: var(--text-pure);">${d1}</strong>
          </div>
          <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-subtle); padding-bottom: 8px;">
            <span style="font-size: 13px; color: var(--text-main);">7-Day Retention (W1)</span>
            <strong style="font-family: var(--font-mono); color: var(--color-accent);">${w1}</strong>
          </div>
          <div style="display: flex; justify-content: space-between; align-items: center;">
            <span style="font-size: 13px; color: var(--text-main);">30-Day Retention (M1)</span>
            <strong style="font-family: var(--font-mono); color: var(--color-success);">${m1}</strong>
          </div>
        `;

        // 6. Timeline
        const tlTbody = document.getElementById('usage-timeline-tbody');
        const timeline = data.timeline || [];
        if (timeline.length > 0) {
          tlTbody.innerHTML = timeline.map(ev => {
            const vidShort = ev.vid ? ev.vid.slice(0, 8) + '...' : 'anonymous';
            const userLabel = ev.user_id ? `<span style="color: var(--color-accent);">User #${ev.user_id}</span>` : `<span style="color: var(--text-dim);">Guest (${vidShort})</span>`;
            return `
              <tr>
                <td><span class="badge" style="font-size: 11px;">${escapeHtml(ev.event_type)}</span></td>
                <td>${userLabel}</td>
                <td style="color: var(--text-dim);">${(ev.ts || '').slice(11, 19)}</td>
              </tr>
            `;
          }).join('');
        } else {
          tlTbody.innerHTML = `<tr><td colspan="3" class="empty-state">No recent events recorded.</td></tr>`;
        }

      } catch (err) {
        kpiGrid.innerHTML = `<div class="admin-kpi-card" style="color: var(--color-danger);">Network error loading usage analytics.</div>`;
      }
    }

    async function executePurgeAnalytics() {
      if (!confirm("Are you sure you want to permanently purge analytics telemetry older than 180 days?")) return;
      try {
        const res = await fetch('/api.php?action=admin_purge_analytics', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ days: 180 })
        });
        const data = await res.json();
        if (data.success) {
          alert(`Purge complete. Removed ${data.purged} historical telemetry event(s).`);
          loadUsageAnalytics(true);
        } else {
          alert(`Purge failed: ${data.error || 'Server error'}`);
        }
      } catch (err) {
        alert("Network error executing telemetry purge.");
      }
    }

    // Close modals on ESC or backdrop click
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeChunkInspector();
        closeDeleteModal();
      }
    });

    ['chunk-modal', 'delete-modal'].forEach(id => {
      document.getElementById(id)?.addEventListener('click', (e) => {
        if (e.target.id === id) {
          closeChunkInspector();
          closeDeleteModal();
        }
      });
    });
  </script>
</body>
</html>
