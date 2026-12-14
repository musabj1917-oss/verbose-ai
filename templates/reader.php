<?php
require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/MCPOAuthClient.php';
$mcpRedirectUri = MCPOAuthClient::getRedirectUri();
$auth = AuthService::getCurrentUser();
$userProfile = AuthService::getCurrentUserProfile() ?: [];
$isGuest = empty($auth);
$userEmail = $userProfile['email'] ?? (is_array($auth) ? ($auth['email'] ?? '') : (string)$auth);
$userName = !empty($userProfile['name']) ? $userProfile['name'] : (!empty($userEmail) ? explode('@', $userEmail)[0] : 'Guest');
$avatarUrl = $userProfile['avatar_url'] ?? null;
$isUnlimited = !empty($userProfile['is_unlimited']);
$isPremium = !empty($userProfile['is_premium']) || $isUnlimited;
$selectedTier = $userProfile['selected_tier'] ?? 'medium';
$creditsTotal = intval($userProfile['quota_credits_total'] ?? ($isPremium ? 50000 : 1000));
$creditsUsed = intval($userProfile['quota_credits_used'] ?? 0);
$creditsRemaining = $isUnlimited ? 999999 : max(0, $creditsTotal - $creditsUsed);
$currentUser = htmlspecialchars($userEmail ?: 'Guest');
$displayName = htmlspecialchars($userName ?: 'Guest');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="description" content="Verbose AI — Zero-hallucination literary intelligence grounded in verified book text.">
  <meta name="strix-verification" content="strix-verify-b73d3c8de782ddebd77ba3d0bc5d1f18">
  <meta name="google-site-verification" content="AbOBYNXisXp63l9nSAxLVfTJmx7gaJjawnQKn7TEd0E">
  <title>Verbose AI</title>
  <link rel="icon" type="image/svg+xml" href="/img/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;1,6..72,400&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/style.css">
  <link rel="stylesheet" href="/css/mascot.css">
</head>
<body data-is-unlimited="<?= $isUnlimited ? '1' : '0' ?>" data-is-premium="<?= $isPremium ? '1' : '0' ?>" data-selected-tier="<?= htmlspecialchars($selectedTier) ?>">

  <!-- Collapsible Sidebar -->
  <aside id="app-sidebar" class="sidebar">
    <div class="sidebar-brand">
      <img src="/img/logo.svg" class="sidebar-logo" alt="Verbose AI">
      <span class="sidebar-brand-name">Verbose AI</span>
    </div>

    <div class="sidebar-top">
      <button id="btn-new-chat" class="btn-new-chat">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="12" y1="5" x2="12" y2="19"></line>
          <line x1="5" y1="12" x2="19" y2="12"></line>
        </svg>
        <span>New Conversation</span>
      </button>
    </div>

    <div id="chat-history-list" class="chat-history-list"></div>

    <div class="sidebar-bottom">
      <?php if ($isGuest): ?>
        <div id="btn-sidebar-profile" class="sidebar-profile-card" role="button" tabindex="0" title="Connectors & Settings">
          <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
            <div style="display: flex; align-items: center; gap: 8px; overflow: hidden;">
              <div class="user-avatar" style="background: rgba(255,255,255,0.06); color: var(--text-muted); font-size: 0.75rem;">G</div>
              <div style="display: flex; flex-direction: column; overflow: hidden;">
                <span style="font-family: var(--font-mono); font-size: 0.72rem; color: var(--text-muted);">Guest Reader</span>
                <span class="profile-connectors-hint">Connectors &bull; Settings</span>
              </div>
            </div>
            <a href="/login" class="btn-guest-login" style="color: #60a5fa; font-size: 0.72rem; text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; gap: 4px; padding: 4px 8px; background: rgba(96,165,250,0.1); border-radius: 4px; border: 1px solid rgba(96,165,250,0.25);" onclick="event.stopPropagation();">
              <span>Sign In</span> &rarr;
            </a>
          </div>
        </div>
      <?php else: ?>
        <div id="btn-sidebar-profile" class="sidebar-profile-card" role="button" tabindex="0" title="Connectors & Settings">
          <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
            <div style="display: flex; align-items: center; gap: 8px; overflow: hidden;">
              <?php if (!empty($avatarUrl)): ?>
                <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Avatar" class="user-avatar" style="object-fit: cover; border-radius: 50%; width: 24px; height: 24px; border: 1px solid var(--border-medium); flex-shrink: 0;">
              <?php else: ?>
                <div class="user-avatar"><?= strtoupper(substr($displayName, 0, 1)) ?></div>
              <?php endif; ?>
              <div style="display: flex; flex-direction: column; overflow: hidden;">
                <span style="font-family: var(--font-mono); font-size: 0.72rem; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= $displayName ?></span>
                <span class="profile-connectors-hint">Connectors &bull; Settings</span>
              </div>
            </div>
            <a href="/logout" style="color: var(--text-dim); font-size: 0.72rem; text-decoration: none; transition: color 0.15s ease; flex-shrink: 0;" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='var(--text-dim)'" onclick="event.stopPropagation();">Sign Out</a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </aside>

  <!-- Full-Screen Main Stage -->
  <main class="main-stage">
    <canvas id="starfield-canvas" class="starfield-canvas"></canvas>

    <!-- Top Bar -->
    <header class="top-bar liquid-glass">
      <div class="top-bar-left">
        <button id="btn-toggle-sidebar" class="btn-icon" title="Toggle Sidebar">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
          </svg>
        </button>
        <span id="current-chat-title" class="current-chat-title">New Conversation</span>
      </div>

      <div class="top-bar-right">
        <!-- 3-Tier AI Cluster Switcher -->
        <div class="cluster-selector" id="cluster-selector" title="Select AI Model Cluster">
          <button type="button" class="cluster-btn light <?= $selectedTier === 'light' ? 'active' : '' ?>" data-tier="light" title="Verbose Light: Rapid high-volume inference (1 credit)">
            <span>Light</span>
            <span class="cluster-cost-tag">1 pt</span>
          </button>
          <button type="button" class="cluster-btn medium <?= $selectedTier === 'medium' ? 'active' : '' ?>" data-tier="medium" title="Verbose Medium: Smart cost-efficient Gemini 3.8 Flash (5 credits)">
            <span>Medium</span>
            <span class="cluster-cost-tag">5 pt</span>
          </button>
          <button type="button" class="cluster-btn pro <?= $selectedTier === 'pro' ? 'active' : '' ?>" data-tier="pro" title="Verbose Pro: Deep contemplation frontier models (25 credits)">
            <span>Pro</span>
            <span class="cluster-cost-tag">25 pt</span>
          </button>
        </div>

        <!-- Account Quota / Unlimited / Premium Badge -->
        <?php if ($isUnlimited): ?>
          <div class="badge-unlimited" id="user-quota-badge" title="Developer Unlimited Account (Zero Usage Depletion)">
            <span class="pulse-dot"></span>
            <span>&infin; Unlimited</span>
          </div>
        <?php elseif ($isPremium): ?>
          <div class="badge-premium" id="user-quota-badge" title="Verbose Premium (50k Output Token Limit)">
            <span class="star-icon">★</span>
            <div class="quota-bar-fill">
              <div id="quota-bar-inner" class="quota-bar-inner" style="width: <?= round(($creditsRemaining / max(1, $creditsTotal)) * 100) ?>%; background: #ffd166;"></div>
            </div>
            <span id="quota-credits-text"><?= $creditsRemaining ?> / <?= $creditsTotal ?></span>
          </div>
        <?php else: ?>
          <div class="quota-pill" id="user-quota-badge" title="Remaining Output Tokens (Output Metered)">
            <div class="quota-bar-fill">
              <div id="quota-bar-inner" class="quota-bar-inner" style="width: <?= round(($creditsRemaining / max(1, $creditsTotal)) * 100) ?>%;"></div>
            </div>
            <span id="quota-credits-text"><?= $creditsRemaining ?> / <?= $creditsTotal ?></span>
          </div>
        <?php endif; ?>

        <button id="btn-open-settings" class="btn-settings-nav" title="Settings & Connectors">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="3"></circle>
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
          </svg>
          <span>Settings</span>
        </button>
      </div>
    </header>

    <!-- Scrollable Chat Stream -->
    <div id="chat-canvas" class="chat-canvas">
      <div id="chat-inner" class="chat-inner">
        <div id="empty-greeting" class="empty-greeting-container">
          <div class="greeting-logo-wrap">
            <img src="/img/logo.svg" class="greeting-logo" alt="Verbose AI">
          </div>
          <h1 id="greeting-heading" class="greeting-time-title"><?= $isGuest ? 'Verbose AI Studio' : 'Welcome back, ' . htmlspecialchars($displayName) ?></h1>
          <p class="greeting-subtitle">High-velocity AI intelligence across 3 model clusters.<br>Grounded in books, empowered with live web search &amp; MCP connectors.</p>

          <div class="starter-prompts-grid">
            <button type="button" class="starter-prompt-card" data-prompt="Analyze the core thesis and central themes across the literature.">
              <span class="starter-prompt-icon">📜</span>
              <span class="starter-prompt-title">Analyze Core Themes</span>
              <span class="starter-prompt-sub">Synthesize central arguments with book depth</span>
            </button>
            <button type="button" class="starter-prompt-card" data-prompt="Search the web for the latest updates on James Webb Space Telescope discoveries and summarize the key findings.">
              <span class="starter-prompt-icon">🌐</span>
              <span class="starter-prompt-title">Web Search & News</span>
              <span class="starter-prompt-sub">Live search across current web sources</span>
            </button>
            <button type="button" class="starter-prompt-card" data-prompt="Draft a professional email to our research team summarizing this week's progress and next milestones.">
              <span class="starter-prompt-icon">✉️</span>
              <span class="starter-prompt-title">Draft Formatted Email</span>
              <span class="starter-prompt-sub">Structured email generation with MCP tools</span>
            </button>
            <button type="button" class="starter-prompt-card" data-prompt="Scan this page photo for key quotes, OCR transcription, and contextual critique.">
              <span class="starter-prompt-icon">📸</span>
              <span class="starter-prompt-title">Analyze Book Photo</span>
              <span class="starter-prompt-sub">OCR text recognition & passage analysis</span>
            </button>
          </div>

          <div class="book-attach-hint">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
            </svg>
            <span>Ask anything, attach a book for context, search the web, or use MCP tools</span>
          </div>
        </div>
        <div id="messages-container" style="display: flex; flex-direction: column; gap: 28px; width: 100%;"></div>
      </div>
    </div>

    <!-- Floating Input Dock -->
    <div class="bottom-dock">
      <div class="input-capsule liquid-glass">
        <div id="book-popover" class="book-popover liquid-glass">
          <div class="popover-header">
            <span>Select Book for Context</span>
            <span id="popover-book-count" class="popover-badge">0</span>
          </div>
          <div class="popover-search-box">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input type="text" id="popover-book-search" class="popover-search-input" placeholder="Search books..." autocomplete="off">
          </div>
          <div id="popover-books-list" class="popover-books-list"></div>
        </div>

        <div class="attached-pills-row">
          <div id="attached-book-pill" class="attached-book-pill" style="display: none;">
            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
            </svg>
            <span id="attached-book-label">Book Context</span>
            <button id="btn-remove-book" class="attached-book-remove" title="Remove book">&times;</button>
          </div>
          <div id="attached-image-pill" class="attached-image-pill" style="display: none;">
            <img id="attached-image-thumb" class="attached-image-thumb" src="" alt="Scan">
            <span id="attached-image-label">Photo</span>
            <span id="attached-image-res-badge" class="photo-res-badge"><?= $isUnlimited ? 'Full-Res' : '720p Max' ?></span>
            <button id="btn-remove-image" class="attached-image-remove" title="Remove photo">&times;</button>
          </div>
        </div>

        <div class="input-main-row">
          <button id="btn-book-plus" class="btn-book-plus" title="Attach book context">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
            </svg>
          </button>
          <input type="file" id="image-scan-input" accept="image/png,image/jpeg,image/webp,image/gif" style="display: none;">
          <button id="btn-scan-image" class="btn-scan-image" title="Upload Photo (720p standard / Full-res unlimited)">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
              <circle cx="12" cy="13" r="4"></circle>
            </svg>
          </button>
          <textarea id="prompt-input" class="input-textarea" rows="1" placeholder="Ask a question or attach a photo..."></textarea>
          <button id="btn-mic" class="btn-mic" title="Voice input" type="button">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
              <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
              <line x1="12" y1="19" x2="12" y2="23"/>
              <line x1="8" y1="23" x2="16" y2="23"/>
            </svg>
          </button>
          <button id="btn-send-prompt" class="btn-action-send" title="Send" disabled>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
              <line x1="12" y1="19" x2="12" y2="5"></line>
              <polyline points="5 12 12 5 19 12"></polyline>
            </svg>
          </button>
        </div>
      </div>
    </div>
  </main>

  <!-- Unified Settings & Connectors Modal -->
  <div id="settings-modal" class="modal-backdrop">
    <div class="modal-dialog modal-dialog-lg liquid-glass">
      <div class="modal-dialog-header">
        <div style="display: flex; align-items: center; gap: 10px;">
          <img src="/img/logo.svg" style="width: 22px; height: 22px;" alt="">
          <div>
            <h2 class="modal-title" id="settings-modal-title">Settings</h2>
          </div>
        </div>
        <button id="btn-close-settings" class="modal-close-btn">&times;</button>
      </div>

      <!-- Settings Navigation Tabs -->
      <div class="settings-tabs-nav">
        <button type="button" class="settings-nav-btn active" data-tab="preferences" id="btn-tab-preferences">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="3"></circle>
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
          </svg>
          <span>Preferences</span>
        </button>
        <button type="button" class="settings-nav-btn" data-tab="connectors" id="btn-tab-connectors">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
            <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
            <line x1="6" y1="6" x2="6.01" y2="6"></line>
            <line x1="6" y1="18" x2="6.01" y2="18"></line>
          </svg>
          <span>Connectors</span>
          <span id="settings-connectors-badge" class="mcp-nav-count-badge">0</span>
        </button>
        <button type="button" class="settings-nav-btn" data-tab="account" id="btn-tab-account">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
            <circle cx="12" cy="7" r="4"></circle>
          </svg>
          <span>Account</span>
        </button>
      </div>

      <!-- Settings Pane 1: Preferences -->
      <div id="settings-pane-preferences" class="settings-pane active">
        <div class="setting-row">
          <div class="setting-label-row">
            <span>Sound Effects</span>
            <label class="toggle-switch">
              <input type="checkbox" id="setting-sfx-toggle" checked>
              <span class="toggle-slider"></span>
            </label>
          </div>
          <p class="setting-desc">Retro terminal keyboard ticks, blips, and reply chimes.</p>
        </div>
        <div class="setting-row">
          <div class="setting-label-row">
            <span>Audio Volume</span>
            <span id="setting-volume-percent" style="font-family: var(--font-mono); font-size: 0.75rem; color: var(--text-muted);">60%</span>
          </div>
          <input type="range" id="setting-volume-slider" class="range-slider" min="0" max="100" value="60">
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-subtle); padding-top: 12px;">
          <button id="btn-test-sound" class="btn-test-sound">Test Sound</button>
          <span style="font-family: var(--font-mono); font-size: 0.65rem; color: var(--text-dim);">Web Audio API</span>
        </div>
        <div style="border-top: 1px solid var(--border-subtle); padding-top: 12px;">
          <p style="font-family: var(--font-mono); font-size: 0.68rem; color: var(--text-dim); line-height: 1.6;">
            Verbose AI v2.0 &bull; Multi-Model AI Hub &bull; Model Context Protocol<br>
            Autonomous tools, live web search, email generation &amp; custom MCP servers.
          </p>
        </div>
      </div>

      <!-- Settings Pane 2: Connectors (MCP Servers & Tools) -->
      <div id="settings-pane-connectors" class="settings-pane" style="display: none;">
        <div class="connectors-intro">
          <h3 class="connectors-intro-title">Connectors &bull; Model Context Protocol (MCP)</h3>
          <p class="connectors-intro-desc">Connect external HTTP / SSE MCP servers or use built-in autonomous tools including live web search and email drafting.</p>
        </div>

        <!-- Google OAuth for MCP Server Login Section -->
        <div class="mcp-oauth-card">
          <div class="mcp-oauth-header">
            <div style="display: flex; align-items: center; gap: 10px;">
              <div class="mcp-oauth-icon-wrap">
                <svg width="20" height="20" viewBox="0 0 24 24">
                  <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                  <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                  <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                  <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                </svg>
              </div>
              <div>
                <h4 class="mcp-oauth-title">Use Google OAuth for MCP server login</h4>
                <p class="mcp-oauth-sub">Authenticate MCP tools and email services with your verified Google account to write and send emails to yourself.</p>
              </div>
            </div>
            <span class="mcp-oauth-status-badge active" id="mcp-oauth-status-badge">
              <span class="pulse-dot green"></span>
              <span>Google OAuth Active</span>
            </span>
          </div>

          <div class="mcp-oauth-body">
            <div class="mcp-oauth-row">
              <div class="mcp-oauth-user-info">
                <span class="mcp-oauth-label">Authenticated Google Account:</span>
                <span class="mcp-oauth-value" id="mcp-oauth-email"><?= htmlspecialchars($userEmail ?: 'musabj1917@gmail.com') ?> (<?= htmlspecialchars($displayName ?: 'Musab Jemal') ?>)</span>
              </div>
              <a href="/auth/google?prompt=select_account" class="mcp-btn-secondary" style="font-size: 0.7rem; padding: 5px 10px; text-decoration: none;">
                <span>Switch / Re-login Google</span>
              </a>
            </div>

            <div class="mcp-oauth-config-grid">
              <div class="mcp-oauth-field">
                <label for="mcp-self-email">Default "Myself" Email Destination</label>
                <div style="display: flex; gap: 8px;">
                  <input type="email" id="mcp-self-email" class="mcp-input" value="<?= htmlspecialchars($userEmail ?: 'musabj1917@gmail.com') ?>" placeholder="your.email@gmail.com">
                  <button type="button" id="btn-save-mcp-oauth-pref" class="mcp-btn-primary" style="padding: 6px 12px; white-space: nowrap;">Save</button>
                </div>
                <span class="mcp-field-hint">When you ask Verbose AI to "write an email to myself", it automatically targets this address.</span>
              </div>
              <div class="mcp-oauth-field">
                <label>OAuth Token MCP Headers</label>
                <div class="setting-label-row" style="background: rgba(0,0,0,0.25); padding: 8px 12px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.08);">
                  <span style="font-size: 0.72rem; color: var(--text-main);">Pass Google Bearer Identity to MCP Servers</span>
                  <label class="toggle-switch">
                    <input type="checkbox" id="mcp-oauth-passthrough-toggle" checked>
                    <span class="toggle-slider"></span>
                  </label>
                </div>
                <span class="mcp-field-hint">Injects your authenticated OAuth identity into tool calls so MCP services recognize you.</span>
              </div>
            </div>
            <div id="mcp-oauth-save-feedback" class="mcp-test-feedback success" style="display: none;"></div>
          </div>
        </div>

        <!-- Claude-style MCP OAuth 2.1 Redirect URI Banner -->
        <div class="mcp-redirect-banner">
          <div class="mcp-redirect-info">
            <div class="mcp-redirect-title-row">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
              </svg>
              <strong>OAuth 2.1 Redirect URI</strong>
            </div>
            <p class="mcp-redirect-desc">For remote MCP servers requiring OAuth (such as Google's Gmail MCP server), add this redirect URI to your Authorized Redirect URIs in your Google Cloud Console.</p>
          </div>
          <div class="mcp-copy-box">
            <code id="mcp-redirect-uri-text"><?= htmlspecialchars($mcpRedirectUri) ?></code>
            <button type="button" id="btn-copy-redirect-uri" class="btn-copy-uri" title="Copy Redirect URI">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
              </svg>
              <span id="btn-copy-redirect-label">Copy URI</span>
            </button>
          </div>
        </div>

        <div class="mcp-modal-actions-bar">
          <button id="btn-add-mcp-connector" class="mcp-btn-primary">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="12" y1="5" x2="12" y2="19"></line>
              <line x1="5" y1="12" x2="19" y2="12"></line>
            </svg>
            <span>Add Custom Connector</span>
          </button>
          <div class="mcp-tabs">
            <button type="button" class="mcp-tab-btn active" data-tab="servers">Connected Connectors (<span id="mcp-tab-servers-count">0</span>)</button>
            <button type="button" class="mcp-tab-btn" data-tab="internal">Core Tools (<span id="mcp-tab-tools-count">12</span>)</button>
          </div>
        </div>

        <!-- Add Custom Connector Modal / Drawer -->
        <div id="mcp-connector-form-drawer" class="mcp-form-drawer" style="display: none;">
          <h3 id="mcp-connector-form-title" class="mcp-form-heading">Add Custom Connector</h3>
          <input type="hidden" id="mcp-connector-id" value="">
          <div class="mcp-form-grid">
            <div class="mcp-form-group full-width">
              <label for="mcp-conn-name">Connector Name <span class="mcp-required">*</span></label>
              <input type="text" id="mcp-conn-name" placeholder="e.g. Google Gmail MCP, GitHub MCP, Weather Service" class="mcp-input">
            </div>

            <div class="mcp-form-group full-width">
              <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                <label for="mcp-conn-url" style="margin-bottom:0;">Remote MCP Server URL <span class="mcp-required">*</span></label>
                <span id="mcp-url-probe-badge" class="mcp-probe-status" style="display:none;"></span>
              </div>
              <input type="url" id="mcp-conn-url" placeholder="https://gmailmcp.googleapis.com/mcp/v1 or https://my-server.com/mcp" class="mcp-input">
              <span class="mcp-field-hint">Enter the base MCP endpoint. We'll automatically detect auth requirements.</span>
            </div>

            <!-- Authentication Mode (Sign in now vs No sign-in) -->
            <div class="mcp-form-group full-width">
              <label>Authentication Mode</label>
              <div class="mcp-mode-selector">
                <label class="mcp-mode-card active" id="mode-card-oauth">
                  <input type="radio" name="mcp_auth_type" value="oauth" checked>
                  <div class="mode-card-content">
                    <div class="mode-title">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm-3 8V7a3 3 0 0 1 6 0v3H9z"/></svg>
                      <span>Sign in now (OAuth 2.1)</span>
                    </div>
                    <p class="mode-desc">User authenticates via OAuth 2.1 with PKCE (S256). Ideal for Google, GitHub, or secure servers.</p>
                  </div>
                </label>
                <label class="mcp-mode-card" id="mode-card-none">
                  <input type="radio" name="mcp_auth_type" value="none">
                  <div class="mode-card-content">
                    <div class="mode-title">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line></svg>
                      <span>No sign-in</span>
                    </div>
                    <p class="mode-desc">Direct connection without authentication for open/public MCP servers.</p>
                  </div>
                </label>
              </div>
            </div>

            <!-- OAuth Configuration Details -->
            <div id="mcp-oauth-details-section" class="mcp-form-group full-width">
              <div class="mcp-oauth-subcard">
                <label style="font-weight: 600; color: #fff; margin-bottom: 8px; display: block; font-family: var(--font-mono); font-size: 0.72rem;">OAuth Client Mode</label>
                <div class="mcp-oauth-mode-selector">
                  <label class="mcp-submode-btn active" id="submode-dcr">
                    <input type="radio" name="mcp_oauth_mode" value="dcr" checked>
                    <span>Register automatically (DCR)</span>
                  </label>
                  <label class="mcp-submode-btn" id="submode-prereg">
                    <input type="radio" name="mcp_oauth_mode" value="pre_registered">
                    <span>Use your own OAuth client</span>
                  </label>
                </div>

                <div id="mcp-custom-client-fields" style="display: none; margin-top: 12px;">
                  <div class="mcp-form-grid" style="grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="mcp-form-group">
                      <label for="mcp-client-id">OAuth Client ID <span class="mcp-optional">(optional for API keys)</span></label>
                      <input type="text" id="mcp-client-id" placeholder="e.g. Client ID or leave blank" class="mcp-input">
                      <span class="mcp-field-hint">Leave blank if using an API Key or platform defaults.</span>
                    </div>
                    <div class="mcp-form-group">
                      <label for="mcp-client-secret">OAuth Client Secret / API Key</label>
                      <input type="password" id="mcp-client-secret" placeholder="Client secret or API key (e.g. comp_... for Composio)" class="mcp-input" autocomplete="new-password">
                      <span class="mcp-field-hint">Symmetrically encrypted with AES-256-GCM.</span>
                    </div>
                  </div>
                </div>

                <div class="mcp-form-group" style="margin-top: 12px;">
                  <label for="mcp-scopes">Requested OAuth Scopes</label>
                  <input type="text" id="mcp-scopes" class="mcp-input" placeholder="openid email profile https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly">
                  <span class="mcp-field-hint">Space-delimited OAuth scopes required by this MCP server.</span>
                </div>
              </div>
            </div>
          </div>

          <div class="mcp-form-buttons">
            <button type="button" id="btn-cancel-connector-form" class="mcp-btn-secondary">Cancel</button>
            <button type="button" id="btn-probe-connector" class="mcp-btn-secondary">Probe Server</button>
            <button type="button" id="btn-save-connector" class="mcp-btn-primary">
              <span id="btn-save-connector-text">Connect Server</span>
            </button>
          </div>
          <div id="mcp-connector-feedback" class="mcp-test-feedback" style="display: none;"></div>
        </div>

        <!-- Sub-tab 1: External Connectors View -->
        <div id="mcp-tab-servers" class="mcp-tab-content active">
          <div id="mcp-connectors-list" class="mcp-servers-list">
            <!-- Rendered via JS -->
          </div>
        </div>

        <!-- Sub-tab 2: Core Internal Tools View -->
        <div id="mcp-tab-internal" class="mcp-tab-content" style="display: none;">
          <div class="mcp-internal-tools-list" id="mcp-internal-tools-list">
            <!-- Rendered via JS -->
          </div>
        </div>
      </div>

      <!-- Settings Pane 3: Account -->
      <div id="settings-pane-account" class="settings-pane" style="display: none;">
        <div class="account-card">
          <div style="display: flex; align-items: center; gap: 14px;">
            <?php if (!empty($avatarUrl)): ?>
              <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Avatar" class="user-avatar" style="width: 44px; height: 44px; border-radius: 50%; border: 1px solid var(--border-medium);">
            <?php else: ?>
              <div class="user-avatar" style="width: 44px; height: 44px; font-size: 1.1rem; border-radius: 50%;"><?= strtoupper(substr($displayName, 0, 1)) ?></div>
            <?php endif; ?>
            <div>
              <div style="font-size: 1rem; font-weight: 600; color: var(--text-main);"><?= htmlspecialchars($displayName) ?></div>
              <div style="font-family: var(--font-mono); font-size: 0.72rem; color: var(--text-muted);"><?= htmlspecialchars($userEmail) ?></div>
            </div>
          </div>
          <div style="display: flex; gap: 8px; margin-top: 14px; flex-wrap: wrap;">
            <?php if ($isUnlimited): ?>
              <span class="account-badge unlim">&infin; Unlimited Developer Plan</span>
            <?php elseif ($isPremium): ?>
              <span class="account-badge prem">★ Verbose Premium Plan</span>
              <span class="account-badge quota"><?= $creditsRemaining ?> / <?= $creditsTotal ?> Output Tokens</span>
            <?php else: ?>
              <span class="account-badge starter">Standard Plan</span>
              <span class="account-badge quota"><?= $creditsRemaining ?> / <?= $creditsTotal ?> Output Tokens</span>
            <?php endif; ?>
            <span class="account-badge tier">Active Model: <?= ucfirst($selectedTier) ?> Cluster</span>
          </div>
        </div>

        <!-- Telebirr Premium & Credit Top-up Card (Target Checkout Flow) -->
        <?php $telebirrPhone = htmlspecialchars(Config::get('TELEBIRR_RECEIVER_PHONE') ?: Config::get('TELEBIRR_PHONE') ?: '092452450'); ?>
        <div class="telebirr-upgrade-card" style="margin-top: 16px; padding: 16px; border-radius: 12px; background: rgba(255, 209, 102, 0.05); border: 1px solid rgba(255, 209, 102, 0.25);">
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
            <div style="display: flex; align-items: center; gap: 8px;">
              <span style="font-size: 1.2rem; color: #ffd166;">★</span>
              <div>
                <div style="font-weight: 600; font-size: 0.92rem; color: #ffd166;">Telebirr Premium & Deposit Checkout</div>
                <div style="font-size: 0.74rem; color: var(--text-dim);">Instant verification via Ethio Telecom or manual review queue</div>
              </div>
            </div>
            <span style="font-family: var(--font-mono); font-weight: 700; font-size: 0.8rem; color: #ffd166; padding: 3px 8px; border-radius: 4px; background: rgba(255,209,102,0.12);">1 ETB = 100 pt</span>
          </div>

          <!-- Step 1: Select Deposit Package -->
          <div style="font-size: 0.74rem; font-weight: 600; text-transform: uppercase; color: var(--text-dim); margin-bottom: 6px; letter-spacing: 0.03em;">Step 1: Select Deposit Amount</div>
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px;">
            <label class="telebirr-plan-opt" style="cursor: pointer; padding: 10px; border-radius: 8px; border: 1.5px solid #ffd166; background: rgba(255,209,102,0.08); display: flex; flex-direction: column; gap: 2px;">
              <div style="display: flex; align-items: center; justify-content: space-between;">
                <span style="font-weight: 700; font-size: 0.88rem; color: #ffd166;">100 ETB</span>
                <input type="radio" name="telebirr-pkg" value="100" checked style="accent-color: #ffd166;">
              </div>
              <span style="font-size: 0.72rem; color: var(--text-main);">1-Week Premium</span>
              <span style="font-size: 0.68rem; color: var(--text-dim);">+10,000 Output Credits</span>
            </label>
            <label class="telebirr-plan-opt" style="cursor: pointer; padding: 10px; border-radius: 8px; border: 1px solid var(--border-medium); background: var(--bg-surface); display: flex; flex-direction: column; gap: 2px;">
              <div style="display: flex; align-items: center; justify-content: space-between;">
                <span style="font-weight: 700; font-size: 0.88rem; color: #ffd166;">400 ETB</span>
                <input type="radio" name="telebirr-pkg" value="400" style="accent-color: #ffd166;">
              </div>
              <span style="font-size: 0.72rem; color: var(--text-main);">4-Week Premium</span>
              <span style="font-size: 0.68rem; color: var(--text-dim);">+40,000 Output Credits</span>
            </label>
          </div>

          <!-- Step 2: Payment Instructions & Recipient Display -->
          <div style="background: rgba(0,0,0,0.25); border: 1px solid var(--border-medium); border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; font-size: 0.78rem;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
              <span style="color: var(--text-muted);">Send exactly:</span>
              <strong id="telebirr-amount-display" style="color: #ffd166; font-size: 0.95rem; font-family: var(--font-mono);">100 ETB</strong>
            </div>
            <div style="display: flex; align-items: center; justify-content: space-between;">
              <span style="color: var(--text-muted);">Telebirr Recipient:</span>
              <div style="display: flex; align-items: center; gap: 6px;">
                <strong id="telebirr-phone-text" style="color: var(--text-main); font-family: var(--font-mono);"><?= $telebirrPhone ?></strong>
                <button type="button" id="btn-copy-telebirr-phone" style="padding: 2px 7px; font-size: 0.68rem; border-radius: 4px; border: 1px solid var(--border-medium); background: var(--bg-surface); color: var(--text-dim); cursor: pointer;" title="Copy Phone Number">Copy</button>
              </div>
            </div>
          </div>

          <!-- Step 3: Transaction ID and Receipt Form -->
          <div style="font-size: 0.74rem; font-weight: 600; text-transform: uppercase; color: var(--text-dim); margin-bottom: 6px; letter-spacing: 0.03em;">Step 2: Enter Transaction ID</div>
          <form id="telebirr-verify-form" style="display: flex; flex-direction: column; gap: 8px;">
            <input type="hidden" id="telebirr-expected-amount" value="100">
            <div style="display: flex; gap: 8px;">
              <input type="text" id="telebirr-tx-input" placeholder="Telebirr Reference (e.g. DET12345678)" required pattern="[A-Za-z0-9]{5,35}" style="flex: 1; padding: 8px 12px; border-radius: 6px; border: 1px solid var(--border-medium); background: var(--bg-surface); color: var(--text-main); font-family: var(--font-mono); font-size: 0.82rem; text-transform: uppercase;">
              <button type="submit" id="btn-verify-telebirr" class="mcp-btn-primary" style="padding: 8px 16px; white-space: nowrap; font-size: 0.8rem; background: #ffd166; color: #000; border-color: #ffd166; font-weight: 600;">Submit Claim</button>
            </div>
            <div style="display: flex; align-items: center; justify-content: space-between; font-size: 0.72rem; color: var(--text-dim);">
              <label style="cursor: pointer; display: flex; align-items: center; gap: 5px;">
                <input type="file" id="telebirr-receipt-file" accept="image/*" style="display: none;">
                <span id="telebirr-file-label" style="text-decoration: underline;">📷 Attach receipt screenshot (for instant OCR or manual review)</span>
              </label>
              <span>Replay Protected</span>
            </div>
          </form>
          <div id="telebirr-status-msg" style="margin-top: 8px; font-size: 0.76rem; display: none;"></div>
        </div>

        <div style="border-top: 1px solid var(--border-subtle); padding-top: 16px; display: flex; justify-content: flex-end;">
          <?php if ($isGuest): ?>
            <a href="/login" class="mcp-btn-primary" style="text-decoration: none;">Sign In to Save Chats</a>
          <?php else: ?>
            <a href="/logout" class="mcp-btn-secondary" style="text-decoration: none; color: #ff6b6b;">Sign Out</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <script src="/js/thinking-orbs.js"></script>
  <script src="/js/sfx.js"></script>
  <script src="/js/vgpu-background.js"></script>
  <script src="/js/starfield.js"></script>
  <script src="/js/tracker.js?v=2"></script>
  <script src="/js/mascot.js"></script>
  <script src="/js/app.js"></script>
<div style="position:fixed;right:14px;bottom:8px;z-index:50;font:12px/1.4 system-ui,sans-serif;opacity:.75"><a href="/privacy" style="color:#9ca3af;margin-right:10px">Privacy</a><a href="/terms" style="color:#9ca3af">Terms</a></div>
</body>
</html>
