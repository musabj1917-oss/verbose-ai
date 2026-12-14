/**
 * Verbose AI - Application Logic (Clean Monochromatic Edition)
 * Zero emojis, dedicated settings modal with volume slider,
 * real Neon Postgres books only (no placeholder books),
 * and inline Thinking Orb contemplation.
 */

document.addEventListener('DOMContentLoaded', () => {
  // Navigation & Shell
  const sidebar = document.getElementById('app-sidebar');
  const btnToggleSidebar = document.getElementById('btn-toggle-sidebar');
  const btnNewChat = document.getElementById('btn-new-chat');
  const chatHistoryList = document.getElementById('chat-history-list');
  const currentChatTitle = document.getElementById('current-chat-title');
  const emptyGreeting = document.getElementById('empty-greeting');
  const greetingHeading = document.getElementById('greeting-heading');
  const messagesContainer = document.getElementById('messages-container');
  const chatCanvas = document.getElementById('chat-canvas');

  // Input & Book Attachment
  const promptInput = document.getElementById('prompt-input');
  const btnSend = document.getElementById('btn-send-prompt');
  const btnBookPlus = document.getElementById('btn-book-plus');
  const bookPopover = document.getElementById('book-popover');
  const popoverBooksList = document.getElementById('popover-books-list');
  const popoverBookSearch = document.getElementById('popover-book-search');
  const popoverBookCount = document.getElementById('popover-book-count');
  const attachedBookPill = document.getElementById('attached-book-pill');
  const attachedBookLabel = document.getElementById('attached-book-label');
  const btnRemoveBook = document.getElementById('btn-remove-book');

  // Image Scanning Elements
  const btnScanImage = document.getElementById('btn-scan-image');
  const imageScanInput = document.getElementById('image-scan-input');
  const attachedImagePill = document.getElementById('attached-image-pill');
  const attachedImageThumb = document.getElementById('attached-image-thumb');
  const attachedImageLabel = document.getElementById('attached-image-label');
  const btnRemoveImage = document.getElementById('btn-remove-image');

  // STT / TTS
  const btnMic = document.getElementById('btn-mic');
  const btnTts = null; // TTS buttons are created per-message

  // Dedicated Settings Modal
  const settingsModal = document.getElementById('settings-modal');
  const btnOpenSettings = document.getElementById('btn-open-settings');
  const btnCloseSettings = document.getElementById('btn-close-settings');
  const settingSfxToggle = document.getElementById('setting-sfx-toggle');
  const settingVolumeSlider = document.getElementById('setting-volume-slider');
  const settingVolumePercent = document.getElementById('setting-volume-percent');
  const btnTestSound = document.getElementById('btn-test-sound');

  // State
  const isUnlimitedBody = document.body.dataset.isUnlimited === '1';
  const isPremiumBody = document.body.dataset.isPremium === '1' || isUnlimitedBody;
  const selectedTierBody = document.body.dataset.selectedTier || 'medium';

  const state = {
    books: [],
    selectedBook: null,
    sessions: JSON.parse(localStorage.getItem('verbose_sessions') || '[]'),
    activeSessionId: null,
    isGenerating: false,
    scannedImage: null,
    selectedTier: selectedTierBody,
    isUnlimited: isUnlimitedBody,
    isPremium: isPremiumBody,
    quota: {
      is_unlimited: isUnlimitedBody,
      is_premium: isPremiumBody,
      credits_total: isUnlimitedBody ? 999999 : (isPremiumBody ? 50000 : 1000),
      credits_used: 0,
      credits_remaining: isUnlimitedBody ? 999999 : (isPremiumBody ? 50000 : 1000)
    }
  };

  // 1. Studio Greeting & Starter Prompt Cards
  function initStudioGreeting() {
    // Attach click listeners to starter prompt cards
    document.querySelectorAll('.starter-prompt-card').forEach(card => {
      card.addEventListener('click', () => {
        const prompt = card.getAttribute('data-prompt');
        if (prompt && promptInput) {
          promptInput.value = prompt;
          autoResizeTextarea();
          updateSendButtonState();
          promptInput.focus();
          window.SFX?.playKeyboardTick();
          if (typeof navigator !== 'undefined' && navigator.vibrate) {
            navigator.vibrate(15);
          }
        }
      });
    });
  }
  initStudioGreeting();
  // 2. Dedicated Settings Management & Connectors Tab
  function initSettings() {
    const btnSidebarProfile = document.getElementById('btn-sidebar-profile');
    const settingsNavBtns = document.querySelectorAll('.settings-nav-btn');
    const settingsPanes = {
      preferences: document.getElementById('settings-pane-preferences'),
      connectors: document.getElementById('settings-pane-connectors'),
      account: document.getElementById('settings-pane-account')
    };

    if (window.SFX) {
      const vol = window.SFX.getVolume();
      const pct = Math.round(vol * 100);
      if (settingVolumeSlider) settingVolumeSlider.value = pct;
      if (settingVolumePercent) settingVolumePercent.textContent = `${pct}%`;
      if (settingSfxToggle) settingSfxToggle.checked = window.SFX.enabled;
    }

    function switchSettingsTab(tabName) {
      settingsNavBtns.forEach(b => {
        b.classList.toggle('active', b.dataset.tab === tabName);
      });
      Object.keys(settingsPanes).forEach(k => {
        if (settingsPanes[k]) {
          settingsPanes[k].style.display = k === tabName ? 'flex' : 'none';
        }
      });
      if (tabName === 'connectors') {
        window.refreshMcpData?.();
      }
    }

    function openSettings(initialTab = 'preferences') {
      switchSettingsTab(initialTab);
      settingsModal?.classList.add('open');
    }

    // Clicking profile card in chat sidebar opens Connectors page
    btnSidebarProfile?.addEventListener('click', (e) => {
      if (e.target.closest('a')) return; // Allow Sign In / Sign Out links
      window.SFX?.playBlip(780, 0.04);
      openSettings('connectors');
    });

    btnOpenSettings?.addEventListener('click', () => {
      window.SFX?.playBlip(720, 0.03);
      openSettings('preferences');
    });

    settingsNavBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        const tab = btn.dataset.tab;
        window.SFX?.playBlip(680, 0.03);
        switchSettingsTab(tab);
      });
    });

    btnCloseSettings?.addEventListener('click', () => {
      window.SFX?.playBlip(480, 0.03);
      settingsModal?.classList.remove('open');
      window.closeMcpDrawer?.();
    });

    settingsModal?.addEventListener('click', (e) => {
      if (e.target === settingsModal) {
        settingsModal.classList.remove('open');
        window.closeMcpDrawer?.();
      }
    });

    settingSfxToggle?.addEventListener('change', () => {
      window.SFX?.setEnabled(settingSfxToggle.checked);
    });

    settingVolumeSlider?.addEventListener('input', () => {
      const val = parseFloat(settingVolumeSlider.value) / 100;
      window.SFX?.setVolume(val);
      if (settingVolumePercent) {
        settingVolumePercent.textContent = `${Math.round(val * 100)}%`;
      }
    });

    btnTestSound?.addEventListener('click', () => {
      window.SFX?.playBlip(880, 0.06);
    });

    // Expose open helper
    window.openSettingsModal = openSettings;
  }
  initSettings();

  // 2b. Three-Tier Cluster Selector & Quota Sync
  function initClusters() {
    const clusterButtons = document.querySelectorAll('.cluster-btn');
    clusterButtons.forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        const tier = btn.dataset.tier;
        if (!tier || tier === state.selectedTier) return;
        state.selectedTier = tier;
        clusterButtons.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        window.VerboseMascot?.setThemeAccent(tier);

        if (tier === 'pro') window.SFX?.playBlip(880, 0.05);
        else if (tier === 'medium') window.SFX?.playBlip(660, 0.04);
        else window.SFX?.playBlip(520, 0.03);

        if (typeof navigator !== 'undefined' && navigator.vibrate) {
          navigator.vibrate(18);
        }

        try {
          await fetch('/api.php?action=set_tier', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier: tier })
          });
        } catch (err) {}
      });
    });
  }
  initClusters();

  // 2c. Dedicated Model Context Protocol (MCP) Server Management & Connectors
  function initMcpManagement() {
    const mcpTabServersCount = document.getElementById('mcp-tab-servers-count');
    const mcpTabToolsCount = document.getElementById('mcp-tab-tools-count');
    const settingsConnectorsBadge = document.getElementById('settings-connectors-badge');
    const btnAddMcpConnector = document.getElementById('btn-add-mcp-connector') || document.getElementById('btn-add-mcp-server');
    const mcpConnectorFormDrawer = document.getElementById('mcp-connector-form-drawer') || document.getElementById('mcp-form-drawer');
    const mcpConnectorFormTitle = document.getElementById('mcp-connector-form-title') || document.getElementById('mcp-form-title');
    const mcpConnectorId = document.getElementById('mcp-connector-id') || document.getElementById('mcp-form-id');
    const mcpConnName = document.getElementById('mcp-conn-name') || document.getElementById('mcp-server-name');
    const mcpConnUrl = document.getElementById('mcp-conn-url') || document.getElementById('mcp-server-url');
    const mcpUrlProbeBadge = document.getElementById('mcp-url-probe-badge');
    const mcpClientId = document.getElementById('mcp-client-id');
    const mcpClientSecret = document.getElementById('mcp-client-secret');
    const mcpScopes = document.getElementById('mcp-scopes');
    const mcpCustomClientFields = document.getElementById('mcp-custom-client-fields');
    const mcpOauthDetailsSection = document.getElementById('mcp-oauth-details-section');
    const btnCancelConnectorForm = document.getElementById('btn-cancel-connector-form') || document.getElementById('btn-cancel-mcp-form');
    const btnProbeConnector = document.getElementById('btn-probe-connector') || document.getElementById('btn-test-mcp-connection');
    const btnSaveConnector = document.getElementById('btn-save-connector') || document.getElementById('btn-save-mcp-server');
    const btnSaveConnectorText = document.getElementById('btn-save-connector-text');
    const mcpConnectorFeedback = document.getElementById('mcp-connector-feedback') || document.getElementById('mcp-test-feedback');
    const mcpConnectorsList = document.getElementById('mcp-connectors-list') || document.getElementById('mcp-servers-list');
    const mcpInternalToolsList = document.getElementById('mcp-internal-tools-list');
    const mcpTabBtns = document.querySelectorAll('.mcp-tab-btn');
    const mcpTabServers = document.getElementById('mcp-tab-servers');
    const mcpTabInternal = document.getElementById('mcp-tab-internal');

    // Copy Redirect URI Button
    const btnCopyRedirectUri = document.getElementById('btn-copy-redirect-uri');
    const mcpRedirectUriText = document.getElementById('mcp-redirect-uri-text');
    const btnCopyRedirectLabel = document.getElementById('btn-copy-redirect-label');

    btnCopyRedirectUri?.addEventListener('click', async () => {
      if (!mcpRedirectUriText) return;
      const text = mcpRedirectUriText.textContent.trim();
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(text);
        } else {
          const ta = document.createElement('textarea');
          ta.value = text;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          document.body.removeChild(ta);
        }
        if (btnCopyRedirectLabel) btnCopyRedirectLabel.textContent = 'Copied!';
        window.SFX?.playBlip(920, 0.05);
        setTimeout(() => {
          if (btnCopyRedirectLabel) btnCopyRedirectLabel.textContent = 'Copy URI';
        }, 2500);
      } catch (err) {
        console.error('Copy failed:', err);
      }
    });

    // Auth Mode Selection (Sign in now vs No sign-in)
    const authTypeRadios = document.querySelectorAll('input[name="mcp_auth_type"]');
    const modeCardOAuth = document.getElementById('mode-card-oauth');
    const modeCardNone = document.getElementById('mode-card-none');

    function syncAuthModeUI() {
      const selected = document.querySelector('input[name="mcp_auth_type"]:checked')?.value || 'oauth';
      if (selected === 'oauth') {
        if (mcpOauthDetailsSection) mcpOauthDetailsSection.style.display = 'block';
        modeCardOAuth?.classList.add('active');
        modeCardNone?.classList.remove('active');
        if (btnSaveConnectorText) btnSaveConnectorText.textContent = 'Connect Server (OAuth 2.1)';
      } else {
        if (mcpOauthDetailsSection) mcpOauthDetailsSection.style.display = 'none';
        modeCardOAuth?.classList.remove('active');
        modeCardNone?.classList.add('active');
        if (btnSaveConnectorText) btnSaveConnectorText.textContent = 'Connect Server';
      }
    }
    authTypeRadios.forEach(radio => radio.addEventListener('change', syncAuthModeUI));

    // OAuth Client Mode Selection (DCR vs Pre-registered)
    const oauthModeRadios = document.querySelectorAll('input[name="mcp_oauth_mode"]');
    const submodeDcr = document.getElementById('submode-dcr');
    const submodePrereg = document.getElementById('submode-prereg');

    function syncOAuthModeUI() {
      const selected = document.querySelector('input[name="mcp_oauth_mode"]:checked')?.value || 'dcr';
      if (selected === 'dcr') {
        if (mcpCustomClientFields) mcpCustomClientFields.style.display = 'none';
        submodeDcr?.classList.add('active');
        submodePrereg?.classList.remove('active');
      } else {
        if (mcpCustomClientFields) mcpCustomClientFields.style.display = 'block';
        submodeDcr?.classList.remove('active');
        submodePrereg?.classList.add('active');
      }
    }
    oauthModeRadios.forEach(radio => radio.addEventListener('change', syncOAuthModeUI));

    // Server Probing
    let probeTimeout = null;
    mcpConnUrl?.addEventListener('input', () => {
      clearTimeout(probeTimeout);
      probeTimeout = setTimeout(probeServerEndpoint, 800);
    });
    mcpConnUrl?.addEventListener('blur', probeServerEndpoint);
    btnProbeConnector?.addEventListener('click', probeServerEndpoint);

    async function probeServerEndpoint() {
      const url = mcpConnUrl?.value.trim();
      if (!url || !url.startsWith('http')) return;

      if (mcpUrlProbeBadge) {
        mcpUrlProbeBadge.style.display = 'inline-block';
        mcpUrlProbeBadge.className = 'mcp-probe-status probing';
        mcpUrlProbeBadge.textContent = 'PROBING...';
      }

      try {
        const res = await fetch('/api/mcp/connectors/probe', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ server_url: url })
        });
        const probe = await res.json();

        if (probe.is_google || (probe.provider === 'google')) {
          if (mcpUrlProbeBadge) {
            mcpUrlProbeBadge.className = 'mcp-probe-status oauth';
            mcpUrlProbeBadge.textContent = 'GOOGLE GMAIL MCP';
          }
          const oauthRadio = document.querySelector('input[name="mcp_auth_type"][value="oauth"]');
          if (oauthRadio) { oauthRadio.checked = true; syncAuthModeUI(); }
          const preregRadio = document.querySelector('input[name="mcp_oauth_mode"][value="pre_registered"]');
          if (preregRadio) { preregRadio.checked = true; syncOAuthModeUI(); }
          if (mcpScopes && !mcpScopes.value.trim()) {
            mcpScopes.value = 'openid email profile https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly';
          }
          showConnectorFeedback('✓ Detected Google Gmail MCP Server. Pre-registered OAuth configured with Gmail scopes.', true);
        } else if (probe.provider === 'composio' || probe.is_composio || url.toLowerCase().includes('composio')) {
          if (mcpUrlProbeBadge) {
            mcpUrlProbeBadge.className = 'mcp-probe-status oauth';
            mcpUrlProbeBadge.textContent = 'COMPOSIO (AUTH REQUIRED)';
          }
          const oauthRadio = document.querySelector('input[name="mcp_auth_type"][value="oauth"]');
          if (oauthRadio) { oauthRadio.checked = true; syncAuthModeUI(); }
          const preregRadio = document.querySelector('input[name="mcp_oauth_mode"][value="pre_registered"]');
          if (preregRadio) { preregRadio.checked = true; syncOAuthModeUI(); }
          showConnectorFeedback('✓ Composio MCP Server detected. Composio is not public and requires authentication (OAuth / API Key).', true);
        } else if (probe.requires_auth || probe.auth_required) {
          const oauthRadio = document.querySelector('input[name="mcp_auth_type"][value="oauth"]');
          if (oauthRadio) { oauthRadio.checked = true; syncAuthModeUI(); }

          if (probe.supports_dcr) {
            const dcrRadio = document.querySelector('input[name="mcp_oauth_mode"][value="dcr"]');
            if (dcrRadio) { dcrRadio.checked = true; syncOAuthModeUI(); }
            if (mcpUrlProbeBadge) {
              mcpUrlProbeBadge.className = 'mcp-probe-status oauth';
              mcpUrlProbeBadge.textContent = 'OAUTH 2.1 (DCR)';
            }
            showConnectorFeedback('✓ Protected MCP Server detected. Dynamic Client Registration (RFC 7591) supported.', true);
          } else {
            const preregRadio = document.querySelector('input[name="mcp_oauth_mode"][value="pre_registered"]');
            if (preregRadio) { preregRadio.checked = true; syncOAuthModeUI(); }
            if (mcpUrlProbeBadge) {
              mcpUrlProbeBadge.className = 'mcp-probe-status oauth';
              mcpUrlProbeBadge.textContent = 'AUTH REQUIRED';
            }
            showConnectorFeedback('✓ Protected MCP Server detected. Authentication required.', true);
          }
        } else if (probe.is_public) {
          const noneRadio = document.querySelector('input[name="mcp_auth_type"][value="none"]');
          if (noneRadio) { noneRadio.checked = true; syncAuthModeUI(); }
          if (mcpUrlProbeBadge) {
            mcpUrlProbeBadge.className = 'mcp-probe-status public';
            mcpUrlProbeBadge.textContent = 'PUBLIC (VERIFIED)';
          }
          showConnectorFeedback('✓ Verified Public MCP Server (No authentication required).', true);
        } else {
          // Default to requiring auth for security
          const oauthRadio = document.querySelector('input[name="mcp_auth_type"][value="oauth"]');
          if (oauthRadio) { oauthRadio.checked = true; syncAuthModeUI(); }
          if (mcpUrlProbeBadge) {
            mcpUrlProbeBadge.className = 'mcp-probe-status oauth';
            mcpUrlProbeBadge.textContent = 'AUTH REQUIRED';
          }
          showConnectorFeedback('✓ Authentication required for this MCP server.', true);
        }
      } catch (err) {
        if (mcpUrlProbeBadge) {
          mcpUrlProbeBadge.className = 'mcp-probe-status';
          mcpUrlProbeBadge.textContent = 'STANDBY';
        }
      }
    }

    // Google OAuth for MCP Server Login Preference Controls
    const mcpSelfEmail = document.getElementById('mcp-self-email');
    const btnSaveMcpOAuthPref = document.getElementById('btn-save-mcp-oauth-pref');
    const mcpOAuthPassthroughToggle = document.getElementById('mcp-oauth-passthrough-toggle');
    const mcpOAuthSaveFeedback = document.getElementById('mcp-oauth-save-feedback');

    const savedSelfEmail = localStorage.getItem('mcp_self_email');
    if (savedSelfEmail && mcpSelfEmail) mcpSelfEmail.value = savedSelfEmail;
    const savedPassthrough = localStorage.getItem('mcp_oauth_passthrough');
    if (savedPassthrough !== null && mcpOAuthPassthroughToggle) {
      mcpOAuthPassthroughToggle.checked = savedPassthrough === 'true';
    }

    btnSaveMcpOAuthPref?.addEventListener('click', async () => {
      const email = mcpSelfEmail?.value.trim() || 'musabj1917@gmail.com';
      const passthrough = mcpOAuthPassthroughToggle ? mcpOAuthPassthroughToggle.checked : true;
      localStorage.setItem('mcp_self_email', email);
      localStorage.setItem('mcp_oauth_passthrough', passthrough);
      try {
        await fetch('/api.php?action=save_mcp_oauth_settings', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ self_email: email, pass_oauth_token: passthrough })
        });
      } catch (e) {}

      window.SFX?.playReplyChime();
      if (mcpOAuthSaveFeedback) {
        mcpOAuthSaveFeedback.style.display = 'block';
        mcpOAuthSaveFeedback.textContent = `✓ Saved! "Myself" emails will target ${email}.`;
        setTimeout(() => { mcpOAuthSaveFeedback.style.display = 'none'; }, 3500);
      }
    });

    // Sub-Tab Switching (Connectors vs Core Tools)
    mcpTabBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        const tab = btn.dataset.tab;
        mcpTabBtns.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        window.SFX?.playBlip(680, 0.03);

        if (tab === 'servers') {
          if (mcpTabServers) mcpTabServers.style.display = 'block';
          if (mcpTabInternal) mcpTabInternal.style.display = 'none';
        } else {
          if (mcpTabServers) mcpTabServers.style.display = 'none';
          if (mcpTabInternal) mcpTabInternal.style.display = 'block';
          loadInternalTools();
        }
      });
    });

    // Toggle Form Drawer
    btnAddMcpConnector?.addEventListener('click', () => {
      window.SFX?.playBlip(820, 0.04);
      resetConnectorForm();
      if (mcpConnectorFormTitle) mcpConnectorFormTitle.textContent = 'Add Custom Connector';
      if (mcpConnectorFormDrawer) {
        mcpConnectorFormDrawer.style.display = mcpConnectorFormDrawer.style.display === 'none' ? 'flex' : 'none';
        if (mcpConnectorFormDrawer.style.display === 'flex') {
          setTimeout(() => mcpConnName?.focus(), 50);
        }
      }
    });

    btnCancelConnectorForm?.addEventListener('click', closeConnectorDrawer);

    function closeConnectorDrawer() {
      if (mcpConnectorFormDrawer) mcpConnectorFormDrawer.style.display = 'none';
      resetConnectorForm();
    }

    function resetConnectorForm() {
      if (mcpConnectorId) mcpConnectorId.value = '';
      if (mcpConnName) mcpConnName.value = '';
      if (mcpConnUrl) mcpConnUrl.value = '';
      if (mcpClientId) mcpClientId.value = '';
      if (mcpClientSecret) mcpClientSecret.value = '';
      if (mcpScopes) mcpScopes.value = 'openid email profile https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly';
      if (mcpUrlProbeBadge) {
        mcpUrlProbeBadge.style.display = 'none';
        mcpUrlProbeBadge.className = 'mcp-probe-status';
        mcpUrlProbeBadge.textContent = '';
      }
      const defaultAuthRadio = document.querySelector('input[name="mcp_auth_type"][value="oauth"]');
      if (defaultAuthRadio) defaultAuthRadio.checked = true;
      syncAuthModeUI();
      const defaultOAuthRadio = document.querySelector('input[name="mcp_oauth_mode"][value="dcr"]');
      if (defaultOAuthRadio) defaultOAuthRadio.checked = true;
      syncOAuthModeUI();
      if (mcpConnectorFeedback) {
        mcpConnectorFeedback.style.display = 'none';
        mcpConnectorFeedback.textContent = '';
        mcpConnectorFeedback.className = 'mcp-test-feedback';
      }
    }

    function showConnectorFeedback(msg, isSuccess) {
      if (!mcpConnectorFeedback) return;
      mcpConnectorFeedback.style.display = 'block';
      mcpConnectorFeedback.className = `mcp-test-feedback ${isSuccess ? 'success' : 'error'}`;
      mcpConnectorFeedback.innerHTML = msg;
    }

    // Save Connector Button
    btnSaveConnector?.addEventListener('click', async () => {
      const name = mcpConnName?.value.trim();
      const serverUrl = mcpConnUrl?.value.trim();
      const authType = document.querySelector('input[name="mcp_auth_type"]:checked')?.value || 'oauth';
      const oauthMode = document.querySelector('input[name="mcp_oauth_mode"]:checked')?.value || 'pre_registered';
      const clientId = mcpClientId?.value.trim() || '';
      const clientSecret = mcpClientSecret?.value.trim() || '';
      const scopes = mcpScopes?.value.trim() || '';

      if (!name) {
        showConnectorFeedback('Connector name is required.', false);
        return;
      }
      if (!serverUrl || !serverUrl.startsWith('http')) {
        showConnectorFeedback('Valid remote server URL (http:// or https://) is required.', false);
        return;
      }

      btnSaveConnector.disabled = true;
      const originalText = btnSaveConnectorText ? btnSaveConnectorText.textContent : 'Connect Server';
      if (btnSaveConnectorText) btnSaveConnectorText.textContent = 'Connecting...';

      try {
        const payload = {
          name,
          server_url: serverUrl,
          auth_type: authType,
          oauth_mode: oauthMode,
          client_id: clientId,
          client_secret: clientSecret,
          scopes: scopes
        };

        const res = await fetch('/api/mcp/connectors', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.authorization_url) {
          showConnectorFeedback('✓ Probed successfully. Redirecting to OAuth authorization...', true);
          window.SFX?.playReplyChime();
          setTimeout(() => {
            window.location.href = data.authorization_url;
          }, 400);
          return;
        }

        if (data.success) {
          window.SFX?.playReplyChime();
          showConnectorFeedback(`✓ Connected successfully! Discovered ${data.tools_count || 0} tools.`, true);
          await loadConnectors();
          setTimeout(() => {
            closeConnectorDrawer();
          }, 1000);
        } else {
          showConnectorFeedback(`✕ ${data.error || 'Failed to connect'}.`, false);
        }
      } catch (err) {
        showConnectorFeedback('✕ Network or server error while connecting.', false);
      } finally {
        btnSaveConnector.disabled = false;
        if (btnSaveConnectorText) btnSaveConnectorText.textContent = originalText;
      }
    });

    // Load Connectors List
    async function loadConnectors() {
      try {
        const res = await fetch('/api/mcp/connectors');
        const data = await res.json();
        if (data.success) {
          renderConnectors(data.connectors || []);
          updateMcpBadge((data.connectors || []).length);
        }
      } catch (err) {}
    }

    function updateMcpBadge(count) {
      if (settingsConnectorsBadge) settingsConnectorsBadge.textContent = count;
      if (mcpTabServersCount) mcpTabServersCount.textContent = count;
    }

    function renderConnectors(connectors) {
      if (!mcpConnectorsList) return;
      mcpConnectorsList.innerHTML = '';

      if (!connectors || connectors.length === 0) {
        mcpConnectorsList.innerHTML = `
          <div class="mcp-empty-state">
            <div class="mcp-empty-icon">🔌</div>
            <div class="mcp-empty-title">No Custom Connectors Yet</div>
            <div class="mcp-empty-desc">
              Connect remote MCP servers (like Google Gmail MCP, GitHub MCP, or custom servers) using OAuth 2.1 or direct connections.
            </div>
          </div>
        `;
        return;
      }

      connectors.forEach(c => {
        const card = document.createElement('div');
        card.className = 'mcp-connector-card';

        const isConnected = c.status === 'connected' || c.auth_type === 'none';
        const isPending = c.status === 'pending';
        const tools = Array.isArray(c.cached_tools) ? c.cached_tools : [];
        const toolsCount = tools.length;

        let authBadge = '';
        if (c.auth_type === 'oauth') {
          if (c.status === 'connected') {
            authBadge = `<span class="mcp-tag mcp-tag-oauth">OAuth 2.1 Connected</span>`;
          } else {
            authBadge = `<span class="mcp-tag" style="background: rgba(251, 188, 5, 0.15); color: #fbbc05; border: 1px solid rgba(251, 188, 5, 0.3);">OAuth Pending</span>`;
          }
        } else if (c.auth_type === 'none' && c.status === 'connected') {
          authBadge = `<span class="mcp-tag" style="background: rgba(0, 255, 136, 0.15); color: #00ff88; border: 1px solid rgba(0, 255, 136, 0.3);">Public (Verified)</span>`;
        } else {
          authBadge = `<span class="mcp-tag" style="background: rgba(251, 188, 5, 0.15); color: #fbbc05; border: 1px solid rgba(251, 188, 5, 0.3);">Auth Required</span>`;
        }

        let oauthActionBtn = '';
        if (c.auth_type === 'oauth') {
          if (c.has_token) {
            oauthActionBtn = `<button type="button" class="mcp-btn-secondary btn-disconnect-connector" data-id="${c.id}" style="font-size: 0.65rem; padding: 4px 8px; color: #ff6b6b;">Disconnect</button>`;
          } else {
            oauthActionBtn = `<button type="button" class="mcp-btn-primary btn-reauth-connector" data-id="${c.id}" style="font-size: 0.65rem; padding: 4px 8px;">Sign In</button>`;
          }
        }

        card.innerHTML = `
          <div class="mcp-card-top">
            <div style="display: flex; flex-direction: column; gap: 4px;">
              <div class="mcp-card-title-group">
                <span class="mcp-status-dot ${isConnected ? 'online' : (isPending ? 'offline' : 'error')}" title="${c.status}"></span>
                <span class="mcp-server-name">${escapeHtml(c.name)}</span>
                <span class="mcp-transport-tag">Streamable HTTP</span>
                ${authBadge}
                ${c.client_id_masked ? `<span class="mcp-transport-tag" title="Client ID">${escapeHtml(c.client_id_masked)}</span>` : ''}
              </div>
              <div class="mcp-server-url">${escapeHtml(c.server_url)}</div>
            </div>
            <div class="mcp-card-actions">
              ${oauthActionBtn}
              <button class="mcp-icon-action-btn danger btn-delete-connector" data-id="${c.id}" title="Delete Connector">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <polyline points="3 6 5 6 21 6"></polyline>
                  <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
              </button>
            </div>
          </div>
          <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255, 255, 255, 0.06); padding-top: 8px;">
            <button type="button" class="mcp-tools-toggle-btn btn-toggle-connector-tools">
              <span>${toolsCount} Tool${toolsCount === 1 ? '' : 's'} Available</span>
              <span>&#9662;</span>
            </button>
            <span style="font-family: var(--font-mono); font-size: 0.65rem; color: var(--text-dim);">
              ${c.last_connected_at ? `Connected: ${c.last_connected_at}` : 'Awaiting sync'}
            </span>
          </div>
          <div class="mcp-tools-drawer" style="display: none;">
            ${toolsCount > 0 
              ? tools.map(t => `
                  <div class="mcp-tool-item">
                    <div class="mcp-tool-name">${escapeHtml(t.name || 'tool')}</div>
                    <div class="mcp-tool-desc">${escapeHtml(t.description || 'No description provided')}</div>
                  </div>
                `).join('')
              : '<div style="font-family: var(--font-mono); font-size: 0.68rem; color: var(--text-dim); padding: 4px;">No tools discovered yet. Connect or sign in to refresh.</div>'
            }
          </div>
        `;

        // Tools drawer toggle
        const drawerBtn = card.querySelector('.btn-toggle-connector-tools');
        const drawer = card.querySelector('.mcp-tools-drawer');
        drawerBtn?.addEventListener('click', () => {
          drawer.style.display = drawer.style.display === 'none' ? 'flex' : 'none';
        });

        // Disconnect OAuth
        const disconnectBtn = card.querySelector('.btn-disconnect-connector');
        disconnectBtn?.addEventListener('click', async () => {
          if (!confirm(`Disconnect OAuth tokens from "${c.name}"?`)) return;
          try {
            await fetch(`/api/mcp/connectors/${c.id}/disconnect`, { method: 'POST' });
            window.SFX?.playBlip(320, 0.05);
            loadConnectors();
          } catch (e) {}
        });

        // Re-auth / Sign In
        const reauthBtn = card.querySelector('.btn-reauth-connector');
        reauthBtn?.addEventListener('click', async () => {
          try {
            const res = await fetch('/api/mcp/connectors', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({
                name: c.name,
                server_url: c.server_url,
                auth_type: c.auth_type,
                oauth_mode: c.oauth_mode,
                scopes: c.scopes
              })
            });
            const data = await res.json();
            if (data.authorization_url) {
              window.location.href = data.authorization_url;
            }
          } catch (e) {}
        });

        // Delete Connector
        const deleteBtn = card.querySelector('.btn-delete-connector');
        deleteBtn?.addEventListener('click', async () => {
          if (!confirm(`Delete connector "${c.name}"?`)) return;
          try {
            await fetch(`/api/mcp/connectors/${c.id}`, { method: 'DELETE' });
            window.SFX?.playBlip(320, 0.05);
            loadConnectors();
          } catch (e) {}
        });

        mcpConnectorsList.appendChild(card);
      });
    }

    // Load Core Internal Tools list
    async function loadInternalTools() {
      if (!mcpInternalToolsList) return;
      try {
        const res = await fetch('/api.php?action=mcp_internal_tools');
        const data = await res.json();
        if (data.success && data.tools) {
          if (mcpTabToolsCount) mcpTabToolsCount.textContent = data.tools.length;
          mcpInternalToolsList.innerHTML = data.tools.map(t => {
            const isAutonomous = t.name === 'web_search' || t.name === 'write_email' || t.name === 'send_email';
            const badgeLabel = isAutonomous ? 'Autonomous Tool' : 'Core Tool';
            const badgeStyle = isAutonomous ? 'background: rgba(0, 240, 255, 0.15); border-color: rgba(0, 240, 255, 0.35); color: #00f0ff;' : '';
            return `
              <div class="mcp-internal-tool-card">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                  <span class="mcp-tool-name">${escapeHtml(t.name)}</span>
                  <span class="mcp-internal-tool-badge" style="${badgeStyle}">${badgeLabel}</span>
                </div>
                <div class="mcp-tool-desc">${escapeHtml(t.description)}</div>
              </div>
            `;
          }).join('');
        }
      } catch (e) {}
    }

    // Check for open=connectors or connector_auth in URL params
    const mcpUrlParams = new URLSearchParams(window.location.search);
    if (mcpUrlParams.get('open') === 'connectors' || mcpUrlParams.get('connector_auth')) {
      const settingsModal = document.getElementById('settings-modal');
      if (settingsModal) {
        settingsModal.style.display = 'flex';
        const connBtn = document.querySelector('.settings-nav-btn[data-pane="connectors"]');
        connBtn?.click();

        const authStatus = mcpUrlParams.get('connector_auth');
        if (authStatus === 'success') {
          window.SFX?.playReplyChime();
          setTimeout(() => {
            alert('✓ MCP Connector authenticated successfully! Remote tools are now available for autonomous execution.');
          }, 350);
        } else if (authStatus === 'error') {
          const msg = mcpUrlParams.get('msg') || 'OAuth authorization failed';
          window.SFX?.playBlip(320, 0.08);
          setTimeout(() => {
            alert(`✕ Connector Authentication Error: ${decodeURIComponent(msg)}`);
          }, 350);
        }
      }
      window.history.replaceState({}, document.title, window.location.pathname);
    }

    // Expose refresh helper
    window.refreshMcpData = () => {
      loadConnectors();
      loadInternalTools();
    };

    // Boot count checks
    loadConnectors();
    loadInternalTools();
  }
  initMcpManagement();

  async function updateQuotaDisplay() {
    try {
      const res = await fetch('/api.php?action=get_quota');
      const data = await res.json();
      if (data.success) {
        state.isUnlimited = !!data.is_unlimited;
        state.quota = data;
        const badge = document.getElementById('user-quota-badge');
        if (badge) {
          if (data.is_unlimited) {
            badge.className = 'badge-unlimited';
            badge.title = 'Developer Unlimited Account (Zero Usage Depletion)';
            badge.innerHTML = '<span class="pulse-dot"></span><span>&infin; Unlimited</span>';
          } else if (data.is_premium) {
            badge.className = 'badge-premium';
            badge.title = 'Verbose Premium Plan (Output-Metered Token Limit)';
            const total = data.credits_total || 50000;
            const remaining = data.credits_remaining !== undefined ? data.credits_remaining : (total - (data.credits_used || 0));
            const pct = Math.round((remaining / Math.max(1, total)) * 100);
            badge.innerHTML = `
              <span class="star-icon">★</span>
              <div class="quota-bar-fill">
                <div id="quota-bar-inner" class="quota-bar-inner" style="width: ${pct}%; background: #ffd166;"></div>
              </div>
              <span id="quota-credits-text">${remaining} / ${total}</span>
            `;
          } else {
            badge.className = 'quota-pill';
            badge.title = 'Remaining Output Tokens (Output-Metered)';
            const total = data.credits_total || 1000;
            const remaining = data.credits_remaining !== undefined ? data.credits_remaining : (total - (data.credits_used || 0));
            const pct = Math.round((remaining / Math.max(1, total)) * 100);
            badge.innerHTML = `
              <div class="quota-bar-fill">
                <div id="quota-bar-inner" class="quota-bar-inner" style="width: ${pct}%;"></div>
              </div>
              <span id="quota-credits-text">${remaining} / ${total}</span>
            `;
          }
        }
      }
    } catch (e) {}
  }

  // 3. Mechanical Key-tick SFX on typing & Send Button State
  function updateSendButtonState() {
    if (!promptInput || !btnSend) return;
    const hasText = promptInput.value.trim().length > 0;
    const hasImage = !!state.scannedImage;
    btnSend.disabled = (!hasText && !hasImage) || state.isGenerating;
  }

  // Image Scanning Listener & OCR Image Resizing (Strictly photo only, 720p cap for standard users)
  btnScanImage?.addEventListener('click', (e) => {
    e.stopPropagation();
    imageScanInput?.click();
  });

  imageScanInput?.addEventListener('change', (e) => {
    const file = e.target.files && e.target.files[0];
    if (!file) return;

    // Strict photo check: reject video
    if (file.type && !file.type.startsWith('image/')) {
      alert('Only photo files (JPG, PNG, WEBP) are supported. Video upload is not supported.');
      imageScanInput.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = function(evt) {
      const img = new Image();
      img.onload = function() {
        // Enforce 1600p maximum dimension for standard users; full resolution (up to 2048) for unlimited users
        const maxDim = state.isUnlimited ? 2048 : 1600;
        let width = img.width;
        let height = img.height;
        if (width > maxDim || height > maxDim) {
          if (width > height) {
            height = Math.round((height * maxDim) / width);
            width = maxDim;
          } else {
            width = Math.round((width * maxDim) / height);
            height = maxDim;
          }
        }
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, width, height);
        const resizedDataUrl = canvas.toDataURL('image/jpeg', 0.88);

        state.scannedImage = resizedDataUrl;
        if (attachedImageThumb) attachedImageThumb.src = resizedDataUrl;
        if (attachedImageLabel) {
          attachedImageLabel.textContent = file.name.length > 18 ? file.name.slice(0, 15) + '...' : file.name;
        }
        const resBadge = document.getElementById('attached-image-res-badge');
        if (resBadge) {
          resBadge.textContent = state.isUnlimited ? 'Full-Res' : '1600p HD';
        }
        if (attachedImagePill) attachedImagePill.style.display = 'inline-flex';
        window.SFX?.playBlip(880, 0.05);
        window.VerboseMascot?.onPhotoAttached();
        updateSendButtonState();
        promptInput?.focus();
      };
      img.src = evt.target.result;
    };
    reader.readAsDataURL(file);
    imageScanInput.value = '';
  });

  btnRemoveImage?.addEventListener('click', (e) => {
    e.stopPropagation();
    state.scannedImage = null;
    if (attachedImagePill) attachedImagePill.style.display = 'none';
    if (attachedImageThumb) attachedImageThumb.src = '';
    window.SFX?.playBlip(400, 0.04);
    updateSendButtonState();
  });

  ['input', 'keyup', 'change', 'paste', 'compositionend'].forEach(evt => {
    promptInput?.addEventListener(evt, () => {
      if (evt === 'input') window.SFX?.playKeyTick();
      updateSendButtonState();
      promptInput.style.height = 'auto';
      promptInput.style.height = Math.min(promptInput.scrollHeight, 140) + 'px';
      window.VerboseMascot?.onTyping(promptInput.value, promptInput);
    });
  });

  promptInput?.addEventListener('focus', () => {
    window.VerboseMascot?.onPromptFocus();
  });

  promptInput?.addEventListener('blur', () => {
    window.VerboseMascot?.onPromptBlur();
  });

  promptInput?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSend();
    }
  });

  // Explicit click and touch listeners for send button
  btnSend?.addEventListener('click', (e) => {
    e.preventDefault();
    handleSend();
  });
  btnSend?.addEventListener('touchend', (e) => {
    e.preventDefault();
    handleSend();
  });

  // 4. Sidebar Toggle
  btnToggleSidebar?.addEventListener('click', () => {
    window.SFX?.playBlip(700, 0.03);
    sidebar.classList.toggle('closed');
  });

  // 5. Load Real Books from Neon Postgres (No Mock/Placeholder Books)
  async function loadBooks() {
    try {
      const res = await fetch('/api.php?action=get_books');
      const data = await res.json();
      state.books = (data.success && Array.isArray(data.books)) ? data.books : [];
    } catch (e) {
      state.books = [];
    }
    renderPopoverBooks();
    // Do NOT auto-attach the first book. User selects a book only when desired.
  }

  // 6. '+' Book Popover Management (Compact Scrollable Window with Search)
  function renderPopoverBooks(filterText = '') {
    if (!popoverBooksList) return;
    popoverBooksList.innerHTML = '';

    const query = filterText.toLowerCase().trim();
    const filtered = state.books.filter(b => {
      if (!query) return true;
      const title = (b.title || '').toLowerCase();
      const author = (b.author || '').toLowerCase();
      return title.includes(query) || author.includes(query);
    });

    if (popoverBookCount) {
      popoverBookCount.textContent = filtered.length;
    }

    if (state.books.length === 0) {
      const emptyItem = document.createElement('div');
      emptyItem.style.cssText = 'padding: 16px 12px; font-size: 0.74rem; color: var(--text-muted); line-height: 1.6; font-family: var(--font-mono); text-align: center;';
      emptyItem.textContent = 'No books in library. Contact your administrator to add books.';
      popoverBooksList.appendChild(emptyItem);
      return;
    }

    if (filtered.length === 0) {
      const emptyItem = document.createElement('div');
      emptyItem.style.cssText = 'padding: 16px 12px; font-size: 0.74rem; color: var(--text-muted); line-height: 1.6; font-family: var(--font-mono); text-align: center;';
      emptyItem.textContent = 'No matching books found.';
      popoverBooksList.appendChild(emptyItem);
      return;
    }

    filtered.forEach((b) => {
      const item = document.createElement('div');
      item.className = 'popover-book-option';
      if (state.selectedBook && state.selectedBook.id === b.id) {
        item.classList.add('selected');
      }
      item.innerHTML = `
        <div class="popover-book-title">${escapeHtml(b.title)}</div>
        <div class="popover-book-meta">by ${escapeHtml(b.author || 'Unknown')} &bull; ${b.chunks_count || 0} passages</div>
      `;
      item.addEventListener('click', () => {
        attachBook(b);
        closePopover();
      });
      popoverBooksList.appendChild(item);
    });
  }

  function attachBook(book) {
    state.selectedBook = book;
    attachedBookLabel.textContent = `Book: ${book.title}`;
    attachedBookPill.style.display = 'inline-flex';
    window.SFX?.playBlip(840, 0.05);
    window.VerboseMascot?.onBookSelected(book.title);
    if (window.VerboseTracker && book) {
      window.VerboseTracker.track('book_open', {
        book_id: book.id,
        title_length: (book.title || '').length
      });
    }
  }

  btnRemoveBook?.addEventListener('click', (e) => {
    e.stopPropagation();
    state.selectedBook = null;
    attachedBookPill.style.display = 'none';
    window.SFX?.playBlip(400, 0.04);
  });

  function togglePopover() {
    const isOpen = bookPopover.classList.contains('open');
    if (isOpen) {
      closePopover();
    } else {
      bookPopover.classList.add('open');
      window.SFX?.playBlip(620, 0.03);
      if (popoverBookSearch) {
        popoverBookSearch.value = '';
        renderPopoverBooks('');
        setTimeout(() => popoverBookSearch.focus(), 50);
      }
    }
  }

  function closePopover() {
    bookPopover.classList.remove('open');
    if (popoverBookSearch) {
      popoverBookSearch.value = '';
    }
  }

  popoverBookSearch?.addEventListener('input', (e) => {
    renderPopoverBooks(e.target.value);
  });

  btnBookPlus?.addEventListener('click', (e) => {
    e.stopPropagation();
    togglePopover();
  });

  document.addEventListener('click', (e) => {
    if (!bookPopover.contains(e.target) && e.target !== btnBookPlus) {
      closePopover();
    }
    if (e.target.closest('.thought-summary')) {
      window.SFX?.playBlip(720, 0.03);
    }
  });

  // 7. Chat Sessions & History Management (with Chat Deletion)
  function createNewChat() {
    window.SFX?.playBlip(900, 0.04);
    const newSession = {
      id: 'session_' + Date.now(),
      title: 'New Conversation',
      messages: [],
      timestamp: Date.now()
    };
    state.sessions.unshift(newSession);
    saveSessions();
    switchSession(newSession.id);
  }

  btnNewChat?.addEventListener('click', createNewChat);

  function deleteSession(sessionId) {
    window.SFX?.playBlip(350, 0.05);
    const idx = state.sessions.findIndex(s => s.id === sessionId);
    if (idx === -1) return;

    const wasActive = state.activeSessionId === sessionId;
    state.sessions.splice(idx, 1);
    saveSessions();

    if (state.sessions.length === 0) {
      createNewChat();
    } else if (wasActive) {
      const nextSession = state.sessions[idx] || state.sessions[idx - 1] || state.sessions[0];
      switchSession(nextSession.id);
    } else {
      renderSessionList();
    }
  }

  function switchSession(sessionId) {
    state.activeSessionId = sessionId;
    const session = state.sessions.find(s => s.id === sessionId);
    if (!session) return;

    currentChatTitle.textContent = session.title || 'Conversation';
    renderSessionList();
    renderSessionMessages(session);
  }

  function saveSessions() {
    localStorage.setItem('verbose_sessions', JSON.stringify(state.sessions));
  }

  function renderSessionList() {
    chatHistoryList.innerHTML = '';
    state.sessions.forEach((s) => {
      const item = document.createElement('div');
      item.className = `history-item ${state.activeSessionId === s.id ? 'active' : ''}`;

      const titleSpan = document.createElement('span');
      titleSpan.className = 'history-item-title';
      titleSpan.textContent = s.title || 'Untitled';

      const delBtn = document.createElement('button');
      delBtn.className = 'btn-delete-session';
      delBtn.title = 'Delete conversation';
      delBtn.setAttribute('aria-label', 'Delete conversation');
      delBtn.innerHTML = `
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <polyline points="3 6 5 6 21 6"></polyline>
          <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
        </svg>
      `;
      delBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        deleteSession(s.id);
      });

      item.appendChild(titleSpan);
      item.appendChild(delBtn);

      item.addEventListener('click', () => {
        window.SFX?.playBlip(550, 0.03);
        switchSession(s.id);
      });
      chatHistoryList.appendChild(item);
    });
  }

  function renderSessionMessages(session) {
    messagesContainer.innerHTML = '';
    if (!session.messages || session.messages.length === 0) {
      emptyGreeting.style.display = 'flex';
    } else {
      emptyGreeting.style.display = 'none';
      session.messages.forEach(m => {
        renderMessageItem(m.role, m.content, m.citations, m.bookTitle, m.image, m.provider, m.tool_calls);
      });
      scrollCanvasToBottom();
    }
  }

  // 8. Send Query & Stream Response
  async function handleSend() {
    const text = promptInput.value.trim();
    const image = state.scannedImage;
    if ((!text && !image) || state.isGenerating) return;

    state.isGenerating = true;
    promptInput.value = '';
    promptInput.style.height = 'auto';
    btnSend.disabled = true;

    // Reset attached image for subsequent messages
    state.scannedImage = null;
    if (attachedImagePill) attachedImagePill.style.display = 'none';
    if (attachedImageThumb) attachedImageThumb.src = '';

    window.SFX?.playSend();
    if (typeof navigator !== 'undefined' && navigator.vibrate) {
      navigator.vibrate(25);
    }

    const displayTitle = text || 'Scanned Document';
    let session = state.sessions.find(s => s.id === state.activeSessionId);
    if (!session) {
      session = {
        id: 'session_' + Date.now(),
        title: displayTitle.slice(0, 32),
        messages: [],
        timestamp: Date.now()
      };
      state.sessions.unshift(session);
      state.activeSessionId = session.id;
      saveSessions();
      renderSessionList();
    }

    if (session.messages.length === 0) {
      session.title = displayTitle.slice(0, 32);
      currentChatTitle.textContent = session.title;
      saveSessions();
      renderSessionList();
    }

    emptyGreeting.style.display = 'none';

    const bookTitle = state.selectedBook ? state.selectedBook.title : null;
    const userMessageText = text || (image ? 'Analyze this scanned page.' : '');

    // Render User Message with image preview if scanned
    renderMessageItem('user', userMessageText, null, bookTitle, image);
    session.messages.push({ role: 'user', content: userMessageText, bookTitle, image });
    saveSessions();
    scrollCanvasToBottom();

    if (window.VerboseTracker) {
      window.VerboseTracker.track('question_asked', {
        mode: 'ask',
        book_id: state.selectedBook ? state.selectedBook.id : null,
        text_length: userMessageText.length
      });
    }

    // Render Inline Thinking Orb Contemplation Row
    const aiRow = document.createElement('div');
    aiRow.className = 'msg-row ai';

    const contemplationBadge = document.createElement('div');
    contemplationBadge.className = 'contemplation-badge';

    const orbCanvas = document.createElement('canvas');
    orbCanvas.width = 22;
    orbCanvas.height = 22;
    orbCanvas.className = 'contemplation-canvas';

    const contemplationWord = document.createElement('span');
    contemplationWord.className = 'contemplation-word';
    contemplationWord.textContent = image 
      ? 'Scanning image & reasoning...' 
      : (state.selectedBook ? `Contemplating ${state.selectedBook.title}...` : 'Contemplating inquiry...');

    contemplationBadge.appendChild(orbCanvas);
    contemplationBadge.appendChild(contemplationWord);
    aiRow.appendChild(contemplationBadge);

    const aiBubble = document.createElement('div');
    aiBubble.className = 'msg-bubble-ai';
    aiRow.appendChild(aiBubble);

    messagesContainer.appendChild(aiRow);
    scrollCanvasToBottom();
    window.VerboseMascot?.onSend(aiRow, aiBubble);

    let inlineOrb = null;
    if (window.ThinkingOrb) {
      inlineOrb = window.ThinkingOrb.create(orbCanvas, {
        state: 'searching',
        size: 22,
        theme: 'dark'
      });
    }

    window.app3DBackground?.setState('searching');

    let fullAnswer = null;
    let finalProvider = 'Verbose AI';
    let finalCitations = [];
    let toolCalls = [];
    let usedSse = false;

    try {
      // Gather previous conversation context (up to last 10 turns, excluding current prompt)
      const pastMessages = session.messages.slice(0, -1);
      const history = pastMessages.slice(-10).map(m => {
        let content = m.content || '';
        content = content.replace(/```[\s\S]*?<\/think>/gi, '').trim();
        return {
          role: m.role === 'ai' ? 'assistant' : m.role,
          content: content
        };
      }).filter(m => m.content && (m.role === 'user' || m.role === 'assistant'));

      const payload = {
        book_id: state.selectedBook ? state.selectedBook.id : null,
        query: userMessageText,
        image: image || null,
        mode: 'ask',
        history: history,
        tier: state.selectedTier || 'medium',
        stream: true
      };

      const res = await fetch('/api.php?action=query', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      // --- Diagnostics: validate the HTTP response before parsing JSON ---
      const contentType = res.headers.get('content-type') || '';
      const isSse = contentType.includes('text/event-stream');
      const isJson = contentType.includes('application/json');

      if (!res.ok) {
        let bodyText = '';
        try { bodyText = await res.text(); } catch (e) {}
        let parsed = null;
        try { parsed = JSON.parse(bodyText); } catch (e) {}

        if (res.status === 504 || res.status === 502 || res.status === 503) {
          aiBubble.textContent = 'The request timed out. Please try again with a shorter query.';
        } else if (res.status >= 500) {
          aiBubble.textContent = 'Verbose AI server error. Please try again.';
        } else {
          aiBubble.textContent = (parsed && parsed.error) || 'Request failed.';
        }
        console.error('[chat] HTTP error', res.status, bodyText);
        inlineOrb?.destroy();
        contemplationBadge.style.display = 'none';
        window.VerboseMascot?.onErrorOrReset();
        return;
      }

      let data;
      const dismissContemplation = () => {
        inlineOrb?.destroy();
        inlineOrb = null;
        contemplationBadge.style.display = 'none';
      };
      if (isSse) {
        usedSse = true;
        data = await readSseStream(res, aiBubble, dismissContemplation);
      } else if (isJson) {
        data = await res.json();
      } else {
        const bodyText = await res.text();
        console.error('[chat] Invalid response (non-JSON):', bodyText);
        aiBubble.textContent = 'Invalid response from server.';
        inlineOrb?.destroy();
        contemplationBadge.style.display = 'none';
        window.VerboseMascot?.onErrorOrReset();
        return;
      }

      if (data?.quota_exceeded) {
        inlineOrb?.destroy();
        contemplationBadge.style.display = 'none';
        aiBubble.innerHTML = `
          <div style="padding: 14px 16px; border: 1px solid rgba(255, 120, 120, 0.35); border-radius: 10px; background: rgba(255, 60, 60, 0.08); color: #ff9b9b; font-size: 0.82rem; line-height: 1.6;">
            <div style="font-weight: 600; margin-bottom: 4px; display: flex; align-items: center; gap: 6px;">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
              <span>Cluster Usage Limit Reached</span>
            </div>
            <div>${escapeHtml(data.error || 'Your usage limit for this model cluster has been depleted.')}</div>
            <div style="margin-top: 8px; font-size: 0.74rem; color: #ccc;">
              Tip: Limits are calculated strictly on actual output tokens generated. Upgrade to <strong>Verbose Premium</strong> for 50,000 output tokens.
            </div>
          </div>
        `;
        window.SFX?.playBlip(320, 0.08);
        updateQuotaDisplay();
        window.VerboseMascot?.onErrorOrReset();
        return;
      }

      fullAnswer = data.answer || 'No answer generated.';
      finalProvider = data.provider || 'Verbose AI';
      finalCitations = data.citations || [];
      toolCalls = data.tool_calls || [];

      // Update quota status in UI if returned
      if (data.quota) {
        state.quota = data.quota;
        updateQuotaDisplay();
      }

      // Update 3D background to grounding state if citations exist, then weaving
      window.app3DBackground?.setState(finalCitations.length > 0 ? 'grounding' : 'weaving');

      // --- Rendering (separate try/catch so a rendering bug never shows a connection error) ---
      if (fullAnswer !== null) {
        try {
          dismissContemplation();

          // Render autonomous tool execution accordions if any tools were called
          if (toolCalls && toolCalls.length > 0) {
            const tcContainer = createToolCallsContainer(toolCalls);
            if (tcContainer) aiRow.insertBefore(tcContainer, aiBubble);

            if (window.VerboseTracker) {
              toolCalls.forEach(tc => {
                window.VerboseTracker.track('tool_used', {
                  tool: tc.tool || 'unknown',
                  success: !tc.error
                });
                if (tc.tool === 'create_flashcards') {
                  window.VerboseTracker.track('flashcards_created', {
                    book_id: state.selectedBook ? state.selectedBook.id : null,
                    count: Array.isArray(tc.result?.flashcards) ? tc.result.flashcards.length : 0
                  });
                } else if (tc.tool === 'create_test') {
                  window.VerboseTracker.track('quiz_created', {
                    book_id: state.selectedBook ? state.selectedBook.id : null,
                    count: Array.isArray(tc.result?.questions) ? tc.result.questions.length : 0
                  });
                }
              });
            }
          }

          // Write out the complete response line-by-line like ChatGPT and Claude
          window.app3DBackground?.setState('weaving');
          if (usedSse) {
            // Tokens were already streamed into the bubble; just format the final answer
            aiBubble.innerHTML = formatMarkdown(fullAnswer);
          } else {
            await streamLineByLine(aiBubble, fullAnswer);
            aiBubble.innerHTML = formatMarkdown(fullAnswer);
          }
          window.SFX?.playReplyChime();
          window.VerboseMascot?.onComplete(aiBubble);

          // Render interactive study artifacts (flashcards, tests) directly in the message flow
          if (toolCalls && toolCalls.length > 0) {
            toolCalls.forEach(tc => {
              if (tc.success !== false) {
                let res = tc.result;
                if (typeof res === 'string') {
                  try { res = JSON.parse(res); } catch (e) {}
                }
                if (tc.tool === 'create_flashcards' && res && (res.flashcards || res.type === 'flashcards' || Array.isArray(res))) {
                  if (!aiRow.querySelector('.flashcard-deck-artifact')) {
                    const deckWrapper = document.createElement('div');
                    deckWrapper.className = 'interactive-tool-artifact';
                    deckWrapper.style.marginTop = '12px';
                    deckWrapper.innerHTML = renderFlashcardDeck(res);
                    aiRow.appendChild(deckWrapper);
                  }
                } else if (tc.tool === 'create_test' && res && (res.questions || Array.isArray(res))) {
                  if (!aiRow.querySelector('.test-sheet-artifact')) {
                    const testWrapper = document.createElement('div');
                    testWrapper.className = 'interactive-tool-artifact';
                    testWrapper.style.marginTop = '12px';
                    testWrapper.innerHTML = renderTestSheet(res);
                    aiRow.appendChild(testWrapper);
                  }
                }
              }
            });
          }

          // Action bar: Copy | Like | Dislike (replaces provider model badge header)
          {
            const bar = buildActionBar(fullAnswer, finalProvider);
            aiRow.appendChild(bar);
          }

          if (finalCitations && finalCitations.length > 0) {
            const tray = createSourcesTray(finalCitations);
            if (tray) aiRow.appendChild(tray);
          }

          session.messages.push({
            role: 'ai',
            content: fullAnswer,
            citations: finalCitations,
            provider: finalProvider,
            tool_calls: toolCalls
          });
          saveSessions();
        } catch (renderErr) {
          console.error('[chat] render failed:', renderErr);
          if (fullAnswer) {
            aiBubble.textContent = fullAnswer;
          }
          window.VerboseMascot?.onComplete(aiBubble);
        }
      }
    } catch (err) {
      // Network / fetch / JSON parse errors
      console.error('[chat] query failed:', err);
      inlineOrb?.destroy();
      contemplationBadge.style.display = 'none';
      const msg = String(err.message || err);
      const isNetworkFailure = /failed to fetch|network|connection/i.test(msg);
      if (isNetworkFailure) {
        aiBubble.textContent = 'Error contacting Verbose AI server. Please verify your connection.';
      } else if (/timeout|504/i.test(msg)) {
        aiBubble.textContent = 'The request timed out. Please try again with a shorter query.';
      } else if (/504|502|503|server error/i.test(msg)) {
        aiBubble.textContent = 'Verbose AI server error. Please try again.';
      } else {
        aiBubble.textContent = 'Unexpected error: ' + (err.message || 'Unknown error');
      }
      window.VerboseMascot?.onErrorOrReset();
      return;
    } finally {
      window.app3DBackground?.setState('idle');
      state.isGenerating = false;
      updateSendButtonState();
      scrollCanvasToBottom();
    }

  }

  // 9. UI Rendering Helpers
  function renderMessageItem(role, content, citations, bookTitle, image, provider, toolCalls) {
    const row = document.createElement('div');
    row.className = `msg-row ${role}`;

    if (role === 'user') {
      const bubble = document.createElement('div');
      bubble.className = 'msg-bubble-user';
      if (image) {
        const imgEl = document.createElement('img');
        imgEl.src = image;
        imgEl.className = 'msg-image-attachment';
        imgEl.alt = 'Uploaded scan';
        bubble.appendChild(imgEl);
      }
      if (bookTitle) {
        const tag = document.createElement('span');
        tag.className = 'user-book-tag';
        tag.textContent = `Book: ${bookTitle}`;
        bubble.appendChild(tag);
      }
      if (content) {
        const textNode = document.createElement('div');
        textNode.textContent = content;
        bubble.appendChild(textNode);
      }
      row.appendChild(bubble);
    } else {
      // If autonomous MCP tool calls occurred, display the interactive badges above bubble
      if (toolCalls && toolCalls.length > 0) {
        const tcContainer = createToolCallsContainer(toolCalls);
        if (tcContainer) row.appendChild(tcContainer);
      }

      const bubble = document.createElement('div');
      bubble.className = 'msg-bubble-ai';
      bubble.innerHTML = formatMarkdown(content);
      row.appendChild(bubble);

      // Render interactive study artifacts (flashcards, tests) directly in the message flow
      if (toolCalls && toolCalls.length > 0) {
        toolCalls.forEach(tc => {
          if (tc.success !== false) {
            let res = tc.result;
            if (typeof res === 'string') {
              try { res = JSON.parse(res); } catch (e) {}
            }
            if (tc.tool === 'create_flashcards' && res && (res.flashcards || res.type === 'flashcards' || Array.isArray(res))) {
              if (!row.querySelector('.flashcard-deck-artifact')) {
                const deckWrapper = document.createElement('div');
                deckWrapper.className = 'interactive-tool-artifact';
                deckWrapper.style.marginTop = '12px';
                deckWrapper.innerHTML = renderFlashcardDeck(res);
                row.appendChild(deckWrapper);
              }
            } else if (tc.tool === 'create_test' && res && (res.questions || Array.isArray(res))) {
              if (!row.querySelector('.test-sheet-artifact')) {
                const testWrapper = document.createElement('div');
                testWrapper.className = 'interactive-tool-artifact';
                testWrapper.style.marginTop = '12px';
                testWrapper.innerHTML = renderTestSheet(res);
                row.appendChild(testWrapper);
              }
            }
          }
        });
      }

      {
        const bar = buildActionBar(content, provider);
        row.appendChild(bar);
      }

      if (citations && citations.length > 0) {
        const tray = createSourcesTray(citations);
        if (tray) row.appendChild(tray);
      }
    }

    messagesContainer.appendChild(row);
  }

  function createToolCallsContainer(toolCalls) {
    if (!Array.isArray(toolCalls) || toolCalls.length === 0) return null;
    const container = document.createElement('div');
    container.className = 'tool-calls-container';

    toolCalls.forEach(tc => {
      const accordion = document.createElement('div');
      accordion.className = 'tool-call-accordion';

      const toolName = tc.tool || 'unknown_tool';
      const serverName = tc.server || (tc.source === 'internal' ? 'Verbose AI Core' : 'External MCP');
      const duration = tc.execution_ms ? `${tc.execution_ms}ms` : '';
      const isSuccess = tc.success !== false;

      const header = document.createElement('div');
      header.className = 'tool-call-header';
      header.innerHTML = `
        <div class="tool-call-title-left">
          <span class="tool-call-icon">⚙️</span>
          <span style="font-weight: 600;">${escapeHtml(toolName)}</span>
          <span class="tool-call-server-tag">&bull; ${escapeHtml(serverName)}</span>
        </div>
        <div class="tool-call-meta-right">
          ${duration ? `<span class="tool-call-duration">${duration}</span>` : ''}
          <span class="tool-call-arrow">&#9662;</span>
        </div>
      `;

      const body = document.createElement('div');
      body.className = 'tool-call-body';

      let argsPretty = '{}';
      try {
        argsPretty = JSON.stringify(tc.args || {}, null, 2);
      } catch (e) {
        argsPretty = String(tc.args);
      }

      let resPretty = '';
      try {
        resPretty = typeof tc.result === 'string' ? tc.result : JSON.stringify(tc.result || {}, null, 2);
      } catch (e) {
        resPretty = String(tc.result);
      }

      body.innerHTML = `
        <div class="tool-detail-section-title">Arguments</div>
        <pre class="tool-code-block">${escapeHtml(argsPretty)}</pre>
        <div class="tool-detail-section-title">${isSuccess ? 'Result' : 'Error'}</div>
        <pre class="tool-code-block" style="${!isSuccess ? 'color: #ff8888;' : ''}">${escapeHtml(resPretty)}</pre>
      `;

      if (isSuccess && toolName === 'create_flashcards') {
        let deckData = tc.result;
        if (typeof deckData === 'string') {
          try { deckData = JSON.parse(deckData); } catch (e) {}
        }
        if (deckData && (deckData.flashcards || deckData.type === 'flashcards' || Array.isArray(deckData))) {
          const deckWrapper = document.createElement('div');
          deckWrapper.style.marginTop = '12px';
          deckWrapper.innerHTML = renderFlashcardDeck(deckData);
          body.appendChild(deckWrapper);
        }
      } else if (isSuccess && toolName === 'create_test') {
        let testData = tc.result;
        if (typeof testData === 'string') {
          try { testData = JSON.parse(testData); } catch (e) {}
        }
        if (testData && (testData.questions || Array.isArray(testData))) {
          const testWrapper = document.createElement('div');
          testWrapper.style.marginTop = '12px';
          testWrapper.innerHTML = renderTestSheet(testData);
          body.appendChild(testWrapper);
        }
      }

      header.addEventListener('click', () => {
        window.SFX?.playBlip(780, 0.03);
        accordion.classList.toggle('open');
      });

      // Auto-open study tool accordions so the deck is immediately visible
      if (toolName === 'create_flashcards' || toolName === 'create_test') {
        accordion.classList.add('open');
      }

      accordion.appendChild(header);
      accordion.appendChild(body);
      container.appendChild(accordion);
    });

    return container;
  }

  function createSourcesTray(citations) {
    const validCitations = Array.isArray(citations) ? citations : [];
    if (validCitations.length === 0) return null;

    const tray = document.createElement('div');
    tray.className = 'sources-tray';

    const header = document.createElement('div');
    header.className = 'sources-tray-header';
    const countLabel = `${validCitations.length} Passage${validCitations.length > 1 ? 's' : ''}`;

    header.innerHTML = `
      <div style="display: flex; align-items: center; gap: 8px;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
          <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
        </svg>
        <span>Verified Book Sources (${countLabel})</span>
      </div>
      <span class="sources-arrow">&#9662;</span>
    `;

    const body = document.createElement('div');
    body.className = 'sources-tray-body';

    validCitations.forEach((c, idx) => {
      const card = document.createElement('div');
      card.className = 'source-excerpt-card';
      const hasSim = typeof c.similarity === 'number';
      const sim = hasSim ? Math.round(Math.max(0, c.similarity) * 100) : 0;
      card.innerHTML = `
        <div class="source-excerpt-header">
          <span>Passage ${idx + 1} &mdash; ${escapeHtml(c.chapter || 'Excerpt')}</span>
          <span class="source-similarity">${hasSim ? sim + '% Match' : 'Excerpt'}</span>
        </div>
        <div class="source-excerpt-quote">"${escapeHtml(c.text)}"</div>
      `;
      body.appendChild(card);
    });

    header.addEventListener('click', () => {
      window.SFX?.playBlip(750, 0.03);
      tray.classList.toggle('open');
    });

    tray.appendChild(header);
    tray.appendChild(body);
    return tray;
  }

  function scrollCanvasToBottom() {
    chatCanvas.scrollTop = chatCanvas.scrollHeight;
  }

  // Read a text/event-stream response, appending tokens to the bubble as they arrive.
  // Returns the final "done" event payload (or {answer} if none was sent).
  async function readSseStream(res, bubble, onFirstToken) {
    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let fullAnswer = '';
    let doneData = null;
    let notifiedFirstToken = false;
    const notifyFirstToken = () => {
      if (notifiedFirstToken) return;
      notifiedFirstToken = true;
      try { onFirstToken?.(); } catch (e) {}
    };

    bubble.textContent = '';

    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      buffer += decoder.decode(value, { stream: true });

      // Process complete SSE events (separated by blank lines)
      const parts = buffer.split('\n\n');
      buffer = parts.pop(); // keep trailing incomplete data in buffer

      for (const part of parts) {
        const lines = part.split('\n');
        let eventData = null;
        for (const line of lines) {
          if (line.startsWith('data: ')) {
            eventData = line.slice(6);
          }
        }
        if (eventData === null) continue;
        let parsed;
        try { parsed = JSON.parse(eventData); } catch (e) { continue; }
        if (parsed && parsed.token) {
          notifyFirstToken();
          fullAnswer += parsed.token;
          bubble.textContent = fullAnswer;
          scrollCanvasToBottom();
        }
        if (parsed && parsed.done === true) {
          doneData = parsed;
        }
      }
    }

    // Flush any remaining buffered event
    if (buffer.trim()) {
      const lines = buffer.split('\n');
      let eventData = null;
      for (const line of lines) {
        if (line.startsWith('data: ')) {
          eventData = line.slice(6);
        }
      }
      if (eventData) {
        try {
          const parsed = JSON.parse(eventData);
          if (parsed && parsed.token) {
            notifyFirstToken();
            fullAnswer += parsed.token;
            bubble.textContent = fullAnswer;
          }
          if (parsed && parsed.done === true) doneData = parsed;
        } catch (e) {}
      }
    }

    return doneData || { answer: fullAnswer };
  }

  // Progressive line-by-line typewriter streaming like ChatGPT & Claude
  async function streamLineByLine(container, text) {
    if (!text) return;
    const lines = text.split('\n');
    let displayedText = '';
    let tickCounter = 0;

    for (let li = 0; li < lines.length; li++) {
      const line = lines[li];
      if (line.trim().length === 0) {
        displayedText += '\n';
        container.innerHTML = formatMarkdown(displayedText) + '<span class="streaming-cursor"></span>';
        scrollCanvasToBottom();
        await new Promise(r => setTimeout(r, 20));
        continue;
      }

      // Word / token bursts within each line
      const tokens = line.match(/\S+|\s+/g) || [line];
      const step = 2; // Words per pulse
      for (let wi = 0; wi < tokens.length; wi += step) {
        const chunk = tokens.slice(wi, wi + step).join('');
        displayedText += chunk;
        container.innerHTML = formatMarkdown(displayedText) + '<span class="streaming-cursor"></span>';
        scrollCanvasToBottom();
        window.VerboseMascot?.onWritingToken(container);

        // Optional mechanical sound tick on burst
        tickCounter++;
        if (tickCounter % 3 === 0) {
          window.SFX?.playKeyTick();
        }

        // Natural typing cadence (faster for regular words, subtle pause on punctuation)
        let delay = 14;
        if (chunk.includes('.') || chunk.includes('!') || chunk.includes('?')) {
          delay = 32;
        } else if (chunk.includes(',') || chunk.includes(';') || chunk.includes(':')) {
          delay = 22;
        }
        await new Promise(r => setTimeout(r, delay));
      }

      displayedText += '\n';
      container.innerHTML = formatMarkdown(displayedText) + '<span class="streaming-cursor"></span>';
      scrollCanvasToBottom();
      await new Promise(r => setTimeout(r, 28)); // Line break pause like Claude/ChatGPT
    }
  }

  function renderThoughtAccordion(thoughtText, isOpen) {
    if (!thoughtText) return '';
    const cleanThought = escapeHtml(thoughtText).replace(/\n/g, '<br>');
    return `<details class="thought-dropdown"${isOpen ? ' open' : ''}><summary class="thought-summary"><div class="thought-summary-left"><svg class="thought-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg><span class="thought-label">Thought Process</span></div><span class="thought-arrow">&#9662;</span></summary><div class="thought-content">${cleanThought}</div></details>`;
  }

  let artifactCounter = 0;

  function getArtifactTitle(lang) {
    const map = {
      'email': 'Email Draft',
      'prompt': 'System Prompt',
      'python': 'Python Script',
      'py': 'Python Script',
      'javascript': 'JavaScript',
      'js': 'JavaScript',
      'typescript': 'TypeScript',
      'ts': 'TypeScript',
      'html': 'HTML Document',
      'css': 'CSS Stylesheet',
      'sql': 'SQL Query',
      'json': 'JSON Object',
      'bash': 'Shell Script',
      'sh': 'Shell Script',
      'markdown': 'Markdown',
      'md': 'Markdown',
      'text': 'Plain Text',
      'code': 'Code Block'
    };
    return map[lang] || (lang ? `${lang.toUpperCase()} Snippet` : 'Artifact');
  }

  function getArtifactIcon(lang) {
    if (lang === 'email') {
      return `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>`;
    }
    if (lang === 'prompt') {
      return `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>`;
    }
    if (lang === 'sql') {
      return `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"></ellipse><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path></svg>`;
    }
    return `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>`;
  }

  function renderArtifactCard(lang, code) {
    const id = 'art_' + (++artifactCounter);
    const displayLang = (lang || 'code').toLowerCase().trim();
    const title = getArtifactTitle(displayLang);
    const icon = getArtifactIcon(displayLang);
    const escapedCode = escapeHtml(code.trim());

    return `<div class="artifact-card" id="${id}" data-lang="${escapeHtml(displayLang)}">
      <div class="artifact-header">
        <div class="artifact-title-box">
          <span class="artifact-icon">${icon}</span>
          <span class="artifact-title">${escapeHtml(title)}</span>
          <span class="artifact-badge">${escapeHtml(displayLang)}</span>
        </div>
        <button type="button" class="artifact-copy-btn" data-target="${id}">
          <svg class="copy-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
          <span class="copy-text">Copy</span>
        </button>
      </div>
      <div class="artifact-body">
        <pre class="artifact-code-pane"><code class="artifact-code-content">${escapedCode}</code></pre>
      </div>
    </div>`;
  }

  // ── buildActionBar ─────────────────────────────────────────
  function buildActionBar(text, provider) {
    const bar = document.createElement('div');
    bar.className = 'msg-action-bar';

    // Copy button
    const copyBtn = document.createElement('button');
    copyBtn.className = 'msg-action-btn copy-btn';
    copyBtn.title = 'Copy reply';
    copyBtn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span>Copy</span>`;
    copyBtn.addEventListener('click', () => {
      const plain = text.replace(/<[^>]+>/g, '').replace(/\*+|`+|#+/g, '').trim();
      navigator.clipboard.writeText(plain).then(() => {
        copyBtn.querySelector('span').textContent = 'Copied!';
        copyBtn.classList.add('active');
        setTimeout(() => { copyBtn.querySelector('span').textContent = 'Copy'; copyBtn.classList.remove('active'); }, 1800);
      }).catch(() => {});
    });

    // Like button
    const likeBtn = document.createElement('button');
    likeBtn.className = 'msg-action-btn like-btn';
    likeBtn.title = 'Good response';
    likeBtn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3H14z"/><path d="M7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>`;
    likeBtn.addEventListener('click', () => {
      likeBtn.classList.toggle('active');
      if (likeBtn.classList.contains('active')) { dislikeBtn.classList.remove('active'); window.SFX?.playBlip(660, 0.04); }
    });

    // Dislike button
    const dislikeBtn = document.createElement('button');
    dislikeBtn.className = 'msg-action-btn dislike-btn';
    dislikeBtn.title = 'Bad response';
    dislikeBtn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3H10z"/><path d="M17 2h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"/></svg>`;
    dislikeBtn.addEventListener('click', () => {
      dislikeBtn.classList.toggle('active');
      if (dislikeBtn.classList.contains('active')) { likeBtn.classList.remove('active'); window.SFX?.playBlip(300, 0.04); }
    });

    // TTS button
    const ttsBtn = document.createElement('button');
    ttsBtn.className = 'msg-action-btn tts-btn';
    ttsBtn.title = 'Read aloud';
    ttsBtn.innerHTML = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>`;
    let ttsSpeaking = false;
    ttsBtn.addEventListener('click', () => {
      if (!window.speechSynthesis) return;
      if (ttsSpeaking) {
        window.speechSynthesis.cancel();
        ttsSpeaking = false;
        ttsBtn.classList.remove('active');
        return;
      }
      const plain = text.replace(/<[^>]+>/g, '').replace(/\*+|`+|#+/g, '').trim();
      const utt = new SpeechSynthesisUtterance(plain);
      utt.rate = 0.95;
      utt.onend = () => { ttsSpeaking = false; ttsBtn.classList.remove('active'); };
      window.speechSynthesis.speak(utt);
      ttsSpeaking = true;
      ttsBtn.classList.add('active');
    });

    // Provider label (small, subdued — not a header)
    if (provider) {
      const provSpan = document.createElement('span');
      provSpan.className = 'msg-action-provider';
      provSpan.textContent = provider;
      bar.appendChild(provSpan);
    }

    bar.appendChild(copyBtn);
    bar.appendChild(likeBtn);
    bar.appendChild(dislikeBtn);
    bar.appendChild(ttsBtn);
    return bar;
  }

  // ── STT (Speech-to-Text) ────────────────────────────────
  (function initSTT() {
    const micBtn = document.getElementById('btn-mic');
    if (!micBtn) return;
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) { micBtn.style.display = 'none'; return; }
    const recog = new SpeechRecognition();
    recog.continuous = false;
    recog.interimResults = true;
    recog.lang = 'auto';
    let listening = false;
    micBtn.addEventListener('click', () => {
      if (listening) { recog.stop(); return; }
      recog.start();
    });
    recog.onstart = () => {
      listening = true;
      micBtn.classList.add('listening');
      micBtn.title = 'Listening… (tap to stop)';
      window.VerboseMascot?.onMicState(true);
    };
    recog.onresult = (e) => {
      let interim = '', final = '';
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const t = e.results[i][0].transcript;
        if (e.results[i].isFinal) final += t; else interim += t;
      }
      if (promptInput) promptInput.value = final || interim;
      if (promptInput) { promptInput.dispatchEvent(new Event('input')); }
    };
    recog.onend = () => {
      listening = false;
      micBtn.classList.remove('listening');
      micBtn.title = 'Voice input';
      window.VerboseMascot?.onMicState(false);
    };
    recog.onerror = (e) => {
      listening = false;
      micBtn.classList.remove('listening');
      window.VerboseMascot?.onMicState(false);
      error_log && console.warn('STT error:', e.error);
    };
  })();

  function renderFlashcardDeck(data) {
    const rawCards = data.flashcards || data.cards || (Array.isArray(data) ? data : []);
    if (!rawCards || rawCards.length === 0) return '';
    const cards = rawCards.map(c => ({
      front: c.front || c.question || c.prompt || '',
      back: c.back || c.answer || c.definition || '',
      source: c.source || c.citation || (data.book_title || '')
    })).filter(c => c.front && c.back);
    if (cards.length === 0) return '';
    const deckId = 'deck_' + (++artifactCounter);
    const topic = data.topic || data.book_title || 'Study Flashcards';
    const bookTitle = data.book_title || '';
    const jsonStr = escapeHtml(JSON.stringify(cards));

    return `<div class="flashcard-deck-artifact" id="${deckId}" data-deck="${jsonStr}" data-index="0" data-known="[]" data-review="[]">
      <div class="deck-header">
        <div class="deck-header-left">
          <span class="deck-badge">🎴 Flashcard Deck</span>
          <span class="deck-topic-title">${escapeHtml(topic)}</span>
          ${bookTitle ? `<span class="deck-book-tag">&bull; ${escapeHtml(bookTitle)}</span>` : ''}
        </div>
        <div class="deck-header-right">
          <button type="button" class="deck-action-btn fc-shuffle-btn" data-target="${deckId}" title="Shuffle Deck">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 3 21 3 21 8"></polyline><line x1="4" y1="20" x2="21" y2="3"></line><polyline points="21 16 21 21 16 21"></polyline><line x1="15" y1="15" x2="21" y2="21"></line><line x1="4" y1="4" x2="9" y2="9"></line></svg>
            <span>Shuffle</span>
          </button>
        </div>
      </div>
      <div class="deck-progress-bar-wrap">
        <div class="deck-progress-bar" style="width: ${(1 / cards.length) * 100}%"></div>
      </div>
      <div class="deck-card-viewport">
        <div class="flashcard-card" data-target="${deckId}">
          <div class="flashcard-face flashcard-front">
            <div class="fc-card-top">
              <span class="fc-counter">Card <span class="fc-cur-num">1</span> of ${cards.length}</span>
              <span class="fc-flip-hint">Click card to flip ↻</span>
            </div>
            <div class="fc-card-body fc-front-text">${escapeHtml(cards[0].front || '')}</div>
            <div class="fc-card-bottom">
              <span class="fc-card-tip">Tap or click to reveal verified answer</span>
            </div>
          </div>
          <div class="flashcard-face flashcard-back">
            <div class="fc-card-top">
              <span class="fc-answer-badge">Verified Grounded Answer</span>
              <span class="fc-flip-hint">Click to flip back ↻</span>
            </div>
            <div class="fc-card-body fc-back-text">${escapeHtml(cards[0].back || '')}</div>
            <div class="fc-card-bottom">
              ${cards[0].source ? `<span class="fc-source-pill">📖 ${escapeHtml(cards[0].source)}</span>` : ''}
            </div>
          </div>
        </div>
      </div>
      <div class="deck-controls">
        <div class="deck-nav-buttons">
          <button type="button" class="deck-btn fc-prev-btn" data-target="${deckId}">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
            <span>Prev</span>
          </button>
          <button type="button" class="deck-btn fc-next-btn" data-target="${deckId}">
            <span>Next</span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
          </button>
        </div>
        <div class="deck-mastery-buttons">
          <button type="button" class="deck-btn fc-review-btn" data-target="${deckId}" title="Mark for review">
            <span>Review (<span class="fc-review-count">0</span>)</span>
          </button>
          <button type="button" class="deck-btn fc-known-btn" data-target="${deckId}" title="Mark as known">
            <span>Known (<span class="fc-known-count">0</span>)</span>
          </button>
        </div>
      </div>
    </div>`;
  }

  function renderTestSheet(data) {
    const rawQuestions = data.questions || (Array.isArray(data) ? data : []);
    if (!rawQuestions || rawQuestions.length === 0) return '';
    const questions = rawQuestions.map(q => ({
      question: q.question || q.prompt || '',
      type: q.type || (Array.isArray(q.options) && q.options.length > 0 ? 'mcq' : 'short'),
      options: Array.isArray(q.options) ? q.options : [],
      answer: q.answer || q.correct_answer || '',
      explanation: q.explanation || '',
      citation: q.citation || (data.book_title || '')
    })).filter(q => q.question);
    if (questions.length === 0) return '';
    const testId = 'test_' + (++artifactCounter);
    const title = data.title || data.topic || 'Comprehension Test';
    const bookTitle = data.book_title || '';
    const difficulty = (data.difficulty || 'medium').toUpperCase();
    const jsonStr = escapeHtml(JSON.stringify({ questions, title, book_title: bookTitle, difficulty }));

    let qHtml = '';
    questions.forEach((q, idx) => {
      const qNum = idx + 1;
      const type = q.type || 'mcq';
      let answerArea = '';

      if (type === 'mcq' && Array.isArray(q.options)) {
        answerArea = `<div class="test-options-group">` +
          q.options.map((opt, oIdx) => {
            const letter = String.fromCharCode(65 + oIdx);
            return `<label class="test-option-label">
              <input type="radio" name="q_${testId}_${qNum}" value="${escapeHtml(opt)}" data-qindex="${idx}">
              <span class="test-option-letter">${letter}</span>
              <span class="test-option-text">${escapeHtml(opt)}</span>
            </label>`;
          }).join('') +
        `</div>`;
      } else if (type === 'true_false') {
        answerArea = `<div class="test-tf-group">
          <label class="test-tf-label">
            <input type="radio" name="q_${testId}_${qNum}" value="True" data-qindex="${idx}">
            <span class="test-tf-box">True</span>
          </label>
          <label class="test-tf-label">
            <input type="radio" name="q_${testId}_${qNum}" value="False" data-qindex="${idx}">
            <span class="test-tf-box">False</span>
          </label>
        </div>`;
      } else { // short answer
        answerArea = `<div class="test-short-group">
          <input type="text" class="test-input-field" placeholder="Type your answer here..." data-qindex="${idx}">
        </div>`;
      }

      qHtml += `<div class="test-question-item" data-qindex="${idx}">
        <div class="test-q-header">
          <span class="test-q-badge">Question ${qNum}</span>
          <span class="test-q-type">${escapeHtml(type.replace('_', ' '))}</span>
        </div>
        <div class="test-q-prompt">${escapeHtml(q.question || '')}</div>
        ${answerArea}
        <div class="test-q-feedback" style="display:none;">
          <div class="test-q-answer-reveal"></div>
          <div class="test-q-explanation">${escapeHtml(q.explanation || '')}</div>
          ${q.citation ? `<div class="test-q-citation">📖 ${escapeHtml(q.citation)}</div>` : ''}
        </div>
      </div>`;
    });

    return `<div class="test-sheet-artifact" id="${testId}" data-test="${jsonStr}">
      <div class="test-header">
        <div class="test-header-left">
          <span class="test-badge">📝 Test Sheet</span>
          <span class="test-title">${escapeHtml(title)}</span>
          ${bookTitle ? `<span class="test-book-tag">&bull; ${escapeHtml(bookTitle)}</span>` : ''}
          <span class="test-difficulty-pill difficulty-${difficulty.toLowerCase()}">${difficulty}</span>
        </div>
        <div class="test-header-right">
          <button type="button" class="test-action-btn test-print-btn" data-target="${testId}" title="Print or Export Test Sheet">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
            <span>Print / Export</span>
          </button>
        </div>
      </div>
      <div class="test-score-banner" style="display:none;"></div>
      <div class="test-questions-list">
        ${qHtml}
      </div>
      <div class="test-footer-actions">
        <button type="button" class="test-submit-btn test-check-btn" data-target="${testId}">Check Answers</button>
        <button type="button" class="test-secondary-btn test-retake-btn" data-target="${testId}" style="display:none;">Retake Test</button>
      </div>
    </div>`;
  }

  function formatMarkdown(text) {
    if (!text) return '';

    let thoughtHtml = '';
    let mainText = text;

    // Check for thinking tokens: <think> ... </think> or unclosed <think> ...
    const thinkClosedRegex = /<think>([\s\S]*?)<\/think>/i;
    const closedMatch = mainText.match(thinkClosedRegex);
    if (closedMatch) {
      thoughtHtml = renderThoughtAccordion(closedMatch[1].trim(), false);
      mainText = mainText.replace(thinkClosedRegex, '').trim();
    } else {
      const thinkOpenRegex = /<think>([\s\S]*)$/i;
      const openMatch = mainText.match(thinkOpenRegex);
      if (openMatch) {
        thoughtHtml = renderThoughtAccordion(openMatch[1].trim(), true);
        mainText = mainText.replace(thinkOpenRegex, '').trim();
      }
    }

    // Check if the whole text is raw JSON for flashcards or tests
    const trimmed = mainText.trim();
    if (trimmed.startsWith('{') && trimmed.endsWith('}')) {
      try {
        const parsed = JSON.parse(trimmed);
        if (parsed.type === 'flashcards' || Array.isArray(parsed.flashcards) || Array.isArray(parsed.cards)) {
          return thoughtHtml + renderFlashcardDeck(parsed);
        }
        if (parsed.type === 'test' || Array.isArray(parsed.questions)) {
          return thoughtHtml + renderTestSheet(parsed);
        }
      } catch (e) {}
    } else if (trimmed.startsWith('[') && trimmed.endsWith(']')) {
      try {
        const parsed = JSON.parse(trimmed);
        if (Array.isArray(parsed) && parsed.length > 0) {
          if (parsed[0].front) return thoughtHtml + renderFlashcardDeck({ flashcards: parsed });
          if (parsed[0].question) return thoughtHtml + renderTestSheet({ questions: parsed });
        }
      } catch (e) {}
    }

    // Extract fenced code blocks with placeholders
    const codeBlocks = [];
    mainText = mainText.replace(/```([a-zA-Z0-9_\-]+)?\n([\s\S]*?)(?:```|$)/g, (match, lang, code) => {
      const blockId = `___CODE_BLOCK_${codeBlocks.length}___`;
      const cleanLang = (lang || '').toLowerCase().trim();
      const cleanCode = code ? code.replace(/\n$/, '') : '';

      let renderedBlock = null;
      if (cleanLang === 'flashcards' || cleanLang === 'flashcard') {
        try {
          const parsed = JSON.parse(cleanCode);
          renderedBlock = renderFlashcardDeck(Array.isArray(parsed) ? { flashcards: parsed } : parsed);
        } catch (e) {}
      } else if (cleanLang === 'test' || cleanLang === 'quiz' || cleanLang === 'exam') {
        try {
          const parsed = JSON.parse(cleanCode);
          renderedBlock = renderTestSheet(parsed);
        } catch (e) {}
      } else if (cleanLang === 'json') {
        try {
          const parsed = JSON.parse(cleanCode);
          if (parsed.type === 'flashcards' || Array.isArray(parsed.flashcards)) {
            renderedBlock = renderFlashcardDeck(parsed);
          } else if (parsed.type === 'test' || Array.isArray(parsed.questions)) {
            renderedBlock = renderTestSheet(parsed);
          }
        } catch (e) {}
      }

      if (!renderedBlock) {
        renderedBlock = renderArtifactCard(cleanLang || 'code', cleanCode);
      }

      codeBlocks.push(renderedBlock);
      return `\n\n${blockId}\n\n`;
    });

    let formattedBody = escapeHtml(mainText)
      .replace(/^### (.*$)/gim, '<h3>$1</h3>')
      .replace(/^## (.*$)/gim, '<h2>$1</h2>')
      .replace(/^# (.*$)/gim, '<h1>$1</h1>')
      .replace(/^> (.*$)/gim, '<blockquote>$1</blockquote>')
      .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
      .replace(/\*(.*?)\*/g, '<em>$1</em>')
      .replace(/`([^`\n]+)`/g, '<code class="inline-code">$1</code>')
      .replace(/\[(.*?)\]\((https?:\/\/[^\s\)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="chat-external-link">$1 <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block;vertical-align:middle;margin-left:2px;"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg></a>')
      .replace(/\n\n+/g, '</p><p>')
      .replace(/\n/g, '<br>');

    // Reinsert code blocks
    codeBlocks.forEach((blockHtml, i) => {
      const placeholder = `___CODE_BLOCK_${i}___`;
      formattedBody = formattedBody.replace(new RegExp(`(<p>)?${placeholder}(</p>)?`, 'g'), blockHtml);
    });

    return thoughtHtml + (formattedBody ? `<p>${formattedBody}</p>` : '');
  }

  function navigateFlashcards(deckEl, delta) {
    const rawDeck = deckEl.getAttribute('data-deck');
    if (!rawDeck) return;
    let cards;
    try {
      cards = JSON.parse(rawDeck);
    } catch (e) {
      return;
    }
    if (!Array.isArray(cards) || cards.length === 0) return;

    let curIdx = parseInt(deckEl.getAttribute('data-index') || '0', 10);
    let nextIdx = (curIdx + delta + cards.length) % cards.length;
    deckEl.setAttribute('data-index', nextIdx);

    const card = deckEl.querySelector('.flashcard-card');
    if (card) card.classList.remove('flipped');

    const curNumEl = deckEl.querySelector('.fc-cur-num');
    if (curNumEl) curNumEl.textContent = (nextIdx + 1);

    const barEl = deckEl.querySelector('.deck-progress-bar');
    if (barEl) barEl.style.width = `${((nextIdx + 1) / cards.length) * 100}%`;

    const frontEl = deckEl.querySelector('.fc-front-text');
    if (frontEl) frontEl.textContent = cards[nextIdx].front || '';

    const backEl = deckEl.querySelector('.fc-back-text');
    if (backEl) backEl.textContent = cards[nextIdx].back || '';

    const sourcePill = deckEl.querySelector('.fc-source-pill');
    if (sourcePill) {
      if (cards[nextIdx].source) {
        sourcePill.style.display = 'inline-block';
        sourcePill.textContent = '📖 ' + cards[nextIdx].source;
      } else {
        sourcePill.style.display = 'none';
      }
    }

    window.SFX?.playBlip?.(720, 0.02);
  }

  function markFlashcardMastery(deckEl, type) {
    let curIdx = parseInt(deckEl.getAttribute('data-index') || '0', 10);
    const attr = type === 'known' ? 'data-known' : 'data-review';
    let setArr = [];
    try {
      setArr = JSON.parse(deckEl.getAttribute(attr) || '[]');
    } catch (e) {}

    if (!setArr.includes(curIdx)) {
      setArr.push(curIdx);
      deckEl.setAttribute(attr, JSON.stringify(setArr));
    }

    const countEl = deckEl.querySelector(type === 'known' ? '.fc-known-count' : '.fc-review-count');
    if (countEl) countEl.textContent = setArr.length;

    window.SFX?.playBlip?.(type === 'known' ? 880 : 540, 0.03);
    navigateFlashcards(deckEl, 1);
  }

  function shuffleFlashcards(deckEl) {
    const rawDeck = deckEl.getAttribute('data-deck');
    if (!rawDeck) return;
    let cards;
    try {
      cards = JSON.parse(rawDeck);
    } catch (e) {
      return;
    }
    if (!Array.isArray(cards) || cards.length <= 1) return;

    for (let i = cards.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [cards[i], cards[j]] = [cards[j], cards[i]];
    }

    deckEl.setAttribute('data-deck', JSON.stringify(cards));
    deckEl.setAttribute('data-index', 0);
    navigateFlashcards(deckEl, 0);
    window.SFX?.playChime?.();
  }

  function gradeTest(testEl) {
    const rawTest = testEl.getAttribute('data-test');
    if (!rawTest) return;
    let data;
    try {
      data = JSON.parse(rawTest);
    } catch (e) {
      return;
    }

    const questions = data.questions || [];
    let correctCount = 0;
    const testId = testEl.id;

    const qItems = testEl.querySelectorAll('.test-question-item');
    qItems.forEach((qItem, idx) => {
      const q = questions[idx];
      if (!q) return;

      const qNum = idx + 1;
      const type = q.type || 'mcq';
      let isCorrect = false;
      let userAnswer = null;

      if (type === 'mcq' || type === 'true_false') {
        const checked = qItem.querySelector(`input[name="q_${testId}_${qNum}"]:checked`);
        userAnswer = checked ? checked.value : null;

        const options = qItem.querySelectorAll('.test-option-label, .test-tf-label');
        options.forEach(optLabel => {
          const input = optLabel.querySelector('input');
          if (!input) return;
          optLabel.classList.remove('opt-correct', 'opt-incorrect');

          if (input.value === q.correct_answer) {
            optLabel.classList.add('opt-correct');
          } else if (input.checked && input.value !== q.correct_answer) {
            optLabel.classList.add('opt-incorrect');
          }
        });

        isCorrect = userAnswer !== null && userAnswer.trim().toLowerCase() === String(q.correct_answer).trim().toLowerCase();
      } else { // short answer
        const input = qItem.querySelector('.test-input-field');
        userAnswer = input ? input.value.trim() : '';
        const normUser = userAnswer.toLowerCase();
        const normCorrect = String(q.correct_answer || '').toLowerCase();
        isCorrect = normUser.length > 2 && (normCorrect.includes(normUser) || normUser.includes(normCorrect.slice(0, 15)));
      }

      if (isCorrect) correctCount++;

      const fb = qItem.querySelector('.test-q-feedback');
      if (fb) {
        fb.style.display = 'block';
        fb.className = 'test-q-feedback ' + (isCorrect ? 'feedback-correct' : 'feedback-incorrect');
        const revealEl = fb.querySelector('.test-q-answer-reveal');
        if (revealEl) {
          revealEl.innerHTML = isCorrect
            ? `<span style="color:#00ff88;">&#10003; Correct!</span>`
            : `<span style="color:#ef4444;">&#10007; Incorrect.</span> Correct Answer: <b>${escapeHtml(q.correct_answer || '')}</b>`;
        }
      }
    });

    const banner = testEl.querySelector('.test-score-banner');
    if (banner) {
      const pct = Math.round((correctCount / questions.length) * 100);
      let gradeMsg = 'Review explanations below.';
      if (pct >= 80) gradeMsg = 'Outstanding mastery!';
      else if (pct >= 60) gradeMsg = 'Good effort! Review verified sources below.';

      banner.style.display = 'block';
      banner.innerHTML = `Score: <span style="color:${pct >= 70 ? '#00ff88' : '#f59e0b'}; font-size:16px;">${correctCount} / ${questions.length} (${pct}%)</span> &bull; ${gradeMsg}`;
    }

    const checkBtn = testEl.querySelector('.test-check-btn');
    const retakeBtn = testEl.querySelector('.test-retake-btn');
    if (checkBtn) checkBtn.style.display = 'none';
    if (retakeBtn) retakeBtn.style.display = 'inline-block';

    window.SFX?.playChime?.();
  }

  function resetTest(testEl) {
    const radios = testEl.querySelectorAll('input[type="radio"]');
    radios.forEach(r => r.checked = false);
    const inputs = testEl.querySelectorAll('.test-input-field');
    inputs.forEach(i => i.value = '');

    const optLabels = testEl.querySelectorAll('.test-option-label, .test-tf-label');
    optLabels.forEach(l => l.classList.remove('opt-correct', 'opt-incorrect'));

    const feedbacks = testEl.querySelectorAll('.test-q-feedback');
    feedbacks.forEach(fb => fb.style.display = 'none');

    const banner = testEl.querySelector('.test-score-banner');
    if (banner) banner.style.display = 'none';

    const checkBtn = testEl.querySelector('.test-check-btn');
    const retakeBtn = testEl.querySelector('.test-retake-btn');
    if (checkBtn) checkBtn.style.display = 'inline-block';
    if (retakeBtn) retakeBtn.style.display = 'none';
  }

  function printTestSheet(testEl) {
    const rawTest = testEl.getAttribute('data-test');
    if (!rawTest) return window.print();
    let data;
    try {
      data = JSON.parse(rawTest);
    } catch (e) {
      return window.print();
    }

    const title = data.title || data.topic || 'Comprehension Test';
    const bookTitle = data.book_title || '';
    const difficulty = (data.difficulty || 'medium').toUpperCase();
    const questions = data.questions || [];

    const printWin = window.open('', '_blank');
    if (!printWin) {
      alert('Please allow popups to export the printable test sheet.');
      return;
    }

    let qHtml = '';
    let keyHtml = '';

    questions.forEach((q, idx) => {
      const qNum = idx + 1;
      const type = q.type || 'mcq';
      qHtml += `<div style="margin-bottom: 22px; page-break-inside: avoid;">
        <div style="font-weight: bold; margin-bottom: 6px; font-size: 14px;">Question ${qNum} <span style="font-size: 11px; font-weight: normal; text-transform: uppercase; color: #555;">(${type.replace('_', ' ')})</span></div>
        <div style="margin-bottom: 10px; font-size: 13.5px; line-height: 1.5;">${escapeHtml(q.question || '')}</div>`;

      if (type === 'mcq' && Array.isArray(q.options)) {
        qHtml += `<div style="margin-left: 15px;">`;
        q.options.forEach((opt, oIdx) => {
          const letter = String.fromCharCode(65 + oIdx);
          qHtml += `<div style="margin-bottom: 6px; font-size: 13px;">[ &nbsp; ] <b>${letter}.</b> ${escapeHtml(opt)}</div>`;
        });
        qHtml += `</div>`;
      } else if (type === 'true_false') {
        qHtml += `<div style="margin-left: 15px; font-size: 13px;">[ &nbsp; ] <b>True</b> &nbsp;&nbsp;&nbsp;&nbsp; [ &nbsp; ] <b>False</b></div>`;
      } else {
        qHtml += `<div style="border-bottom: 1px dotted #888; height: 35px; margin-top: 10px;"></div>`;
      }
      qHtml += `</div>`;

      keyHtml += `<div style="margin-bottom: 14px; page-break-inside: avoid; font-size: 12.5px;">
        <b>Q${qNum}:</b> <span style="color: #006622; font-weight: bold;">${escapeHtml(q.correct_answer || '')}</span><br>
        <span style="color: #444;"><em>Explanation:</em> ${escapeHtml(q.explanation || '')}</span><br>
        ${q.citation ? `<span style="color: #666; font-size: 11.5px;"><em>Citation:</em> ${escapeHtml(q.citation)}</span>` : ''}
      </div>`;
    });

    const docContent = `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>${escapeHtml(title)} - Test Sheet</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; padding: 30px; color: #111; line-height: 1.5; }
    h1 { margin-bottom: 4px; font-size: 22px; }
    .meta { font-size: 12px; color: #666; margin-bottom: 24px; padding-bottom: 12px; border-bottom: 2px solid #222; }
    .page-break { page-break-before: always; margin-top: 40px; padding-top: 20px; border-top: 2px dashed #888; }
    @media print {
      body { padding: 15px; }
      .page-break { page-break-before: always; }
    }
  </style>
</head>
<body>
  <h1>${escapeHtml(title)}</h1>
  <div class="meta">
    ${bookTitle ? `<b>Book:</b> ${escapeHtml(bookTitle)} | ` : ''}
    <b>Difficulty:</b> ${escapeHtml(difficulty)} | 
    <b>Total Questions:</b> ${questions.length} | 
    <b>Name:</b> ___________________________ | 
    <b>Date:</b> ____________
  </div>

  ${qHtml}

  <div class="page-break">
    <h2 style="font-size: 18px; margin-bottom: 15px;">Answer Key & Verified Grounding Citations</h2>
    ${keyHtml}
  </div>

  <script>
    window.onload = function() { window.print(); };
  <\/script>
</body>
</html>`;

    printWin.document.open();
    printWin.document.write(docContent);
    printWin.document.close();
  }

  // Interactive Event Delegation for Artifacts & Study Tools
  if (messagesContainer) {
    messagesContainer.addEventListener('click', (e) => {
      // 1. Copy button on artifact code / email / prompt
      const copyBtn = e.target.closest('.artifact-copy-btn');
      if (copyBtn) {
        const card = copyBtn.closest('.artifact-card');
        if (card) {
          const codeEl = card.querySelector('.artifact-code-content');
          if (codeEl) {
            const textToCopy = codeEl.textContent || '';
            navigator.clipboard.writeText(textToCopy).then(() => {
              copyBtn.classList.add('copied');
              const copyText = copyBtn.querySelector('.copy-text');
              if (copyText) copyText.textContent = 'Copied!';
              setTimeout(() => {
                copyBtn.classList.remove('copied');
                if (copyText) copyText.textContent = 'Copy';
              }, 2000);
            }).catch(err => {
              console.error('Copy failed:', err);
            });
          }
        }
        return;
      }

      // 2. Flashcard Flip on Click
      const fcCard = e.target.closest('.flashcard-card');
      if (fcCard && !e.target.closest('button')) {
        fcCard.classList.toggle('flipped');
        window.SFX?.playBlip?.(600, 0.02);
        return;
      }

      // 3. Flashcard Next & Prev
      const fcNext = e.target.closest('.fc-next-btn');
      const fcPrev = e.target.closest('.fc-prev-btn');
      if (fcNext || fcPrev) {
        const deckEl = (fcNext || fcPrev).closest('.flashcard-deck-artifact');
        if (deckEl) navigateFlashcards(deckEl, fcNext ? 1 : -1);
        return;
      }

      // 4. Flashcard Known / Review / Shuffle
      const fcKnown = e.target.closest('.fc-known-btn');
      if (fcKnown) {
        const deckEl = fcKnown.closest('.flashcard-deck-artifact');
        if (deckEl) markFlashcardMastery(deckEl, 'known');
        return;
      }
      const fcReview = e.target.closest('.fc-review-btn');
      if (fcReview) {
        const deckEl = fcReview.closest('.flashcard-deck-artifact');
        if (deckEl) markFlashcardMastery(deckEl, 'review');
        return;
      }
      const fcShuffle = e.target.closest('.fc-shuffle-btn');
      if (fcShuffle) {
        const deckEl = fcShuffle.closest('.flashcard-deck-artifact');
        if (deckEl) shuffleFlashcards(deckEl);
        return;
      }

      // 5. Test Check Answers
      const testCheck = e.target.closest('.test-check-btn');
      if (testCheck) {
        const testEl = testCheck.closest('.test-sheet-artifact');
        if (testEl) gradeTest(testEl);
        return;
      }

      // 6. Test Retake
      const testRetake = e.target.closest('.test-retake-btn');
      if (testRetake) {
        const testEl = testRetake.closest('.test-sheet-artifact');
        if (testEl) resetTest(testEl);
        return;
      }

      // 7. Test Print / Export
      const testPrint = e.target.closest('.test-print-btn');
      if (testPrint) {
        const testEl = testPrint.closest('.test-sheet-artifact');
        if (testEl) printTestSheet(testEl);
        return;
      }
    });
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

  // Initial Load
  loadBooks();
  if (state.sessions.length > 0) {
    switchSession(state.sessions[0].id);
  } else {
    createNewChat();
  }

  // Helper to resize receipt images client-side before sending to server (max 1600px long side, 0.85 JPEG)
  function resizeReceiptImage(file, maxDimension = 1600, quality = 0.85) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Failed to read image file'));
      reader.onload = (e) => {
        const img = new Image();
        img.onerror = () => reject(new Error('Failed to load image'));
        img.onload = () => {
          let width = img.width;
          let height = img.height;
          if (width > maxDimension || height > maxDimension) {
            if (width > height) {
              height = Math.round((height * maxDimension) / width);
              width = maxDimension;
            } else {
              width = Math.round((width * maxDimension) / height);
              height = maxDimension;
            }
          }
          const canvas = document.createElement('canvas');
          canvas.width = width;
          canvas.height = height;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, width, height);
          const dataUrl = canvas.toDataURL('image/jpeg', quality);
          resolve(dataUrl);
        };
        img.src = e.target.result;
      };
      reader.readAsDataURL(file);
    });
  }

  // Telebirr Premium & Credit Verification Handler (Target Checkout Flow)
  const telebirrForm = document.getElementById('telebirr-verify-form');
  const telebirrInput = document.getElementById('telebirr-tx-input');
  const telebirrExpectedInput = document.getElementById('telebirr-expected-amount');
  const telebirrAmountDisplay = document.getElementById('telebirr-amount-display');
  const telebirrPhoneText = document.getElementById('telebirr-phone-text');
  const btnCopyTelebirrPhone = document.getElementById('btn-copy-telebirr-phone');
  const telebirrFileInput = document.getElementById('telebirr-receipt-file');
  const telebirrFileLabel = document.getElementById('telebirr-file-label');
  const telebirrBtn = document.getElementById('btn-verify-telebirr');
  const telebirrStatus = document.getElementById('telebirr-status-msg');

  // Package selector radio change handler
  const pkgRadios = document.querySelectorAll('input[name="telebirr-pkg"]');
  pkgRadios.forEach((radio) => {
    radio.addEventListener('change', () => {
      const val = radio.value;
      if (telebirrExpectedInput) telebirrExpectedInput.value = val;
      if (telebirrAmountDisplay) telebirrAmountDisplay.textContent = `${val} ETB`;
      document.querySelectorAll('.telebirr-plan-opt').forEach((opt) => {
        const r = opt.querySelector('input[type="radio"]');
        if (r && r.checked) {
          opt.style.borderColor = '#ffd166';
          opt.style.background = 'rgba(255,209,102,0.08)';
        } else {
          opt.style.borderColor = 'var(--border-medium)';
          opt.style.background = 'var(--bg-surface)';
        }
      });
    });
  });

  // Copy recipient phone
  btnCopyTelebirrPhone?.addEventListener('click', () => {
    const phone = telebirrPhoneText?.textContent.trim();
    if (phone) {
      navigator.clipboard.writeText(phone).then(() => {
        btnCopyTelebirrPhone.textContent = 'Copied!';
        btnCopyTelebirrPhone.style.color = '#7be87b';
        setTimeout(() => {
          btnCopyTelebirrPhone.textContent = 'Copy';
          btnCopyTelebirrPhone.style.color = 'var(--text-dim)';
        }, 2000);
      });
    }
  });

  let attachedReceiptBase64 = null;

  telebirrFileInput?.addEventListener('change', async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (telebirrFileLabel) {
      telebirrFileLabel.textContent = `Optimizing image...`;
      telebirrFileLabel.style.color = '#ffd166';
    }
    try {
      attachedReceiptBase64 = await resizeReceiptImage(file, 1600, 0.85);
      if (telebirrFileLabel) {
        telebirrFileLabel.textContent = `✓ Receipt attached (${file.name})`;
        telebirrFileLabel.style.color = '#ffd166';
      }
    } catch (err) {
      attachedReceiptBase64 = null;
      if (telebirrFileLabel) {
        telebirrFileLabel.textContent = `Failed to process image`;
        telebirrFileLabel.style.color = '#ff7b7b';
      }
    }
  });

  telebirrForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const txId = telebirrInput?.value.trim().toUpperCase() || '';
    const expectedAmt = parseFloat(telebirrExpectedInput?.value || '100');

    if (!txId && !attachedReceiptBase64) {
      if (telebirrStatus) {
        telebirrStatus.style.display = 'block';
        telebirrStatus.style.color = '#ff7b7b';
        telebirrStatus.textContent = 'Please enter a transaction ID or attach a receipt screenshot.';
      }
      return;
    }

    if (telebirrBtn) {
      telebirrBtn.disabled = true;
      telebirrBtn.textContent = 'Verifying...';
    }
    if (telebirrStatus) {
      telebirrStatus.style.display = 'block';
      telebirrStatus.style.color = '#ffd166';
      telebirrStatus.textContent = 'Verifying Telebirr reference ' + (txId || '') + ' (' + expectedAmt + ' ETB)...';
    }

    try {
      const res = await fetch('/api.php?action=verify_telebirr', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          transaction_id: txId,
          expected_amount: expectedAmt,
          receipt_image: attachedReceiptBase64
        })
      });

      if (res.status === 413) {
        if (telebirrStatus) {
          telebirrStatus.style.color = '#ff7b7b';
          telebirrStatus.textContent = 'Image too large, please try a smaller screenshot.';
        }
        window.SFX?.playBlip?.(300, 0.08);
        return;
      }

      let data;
      try {
        data = await res.json();
      } catch (jsonErr) {
        if (telebirrStatus) {
          telebirrStatus.style.color = '#ff7b7b';
          telebirrStatus.textContent = (res.status === 413 || res.status === 504)
            ? 'Image too large, please try a smaller screenshot.'
            : 'Server returned an invalid response. Please try again.';
        }
        window.SFX?.playBlip?.(300, 0.08);
        return;
      }

      if (data && data.success) {
        if (data.pending) {
          if (telebirrStatus) {
            telebirrStatus.style.color = '#ffd166';
            telebirrStatus.textContent = data.message || 'Payment reference queued for manual admin review.';
          }
          window.SFX?.playReplyChime?.();
          setTimeout(() => { window.location.reload(); }, 3500);
        } else {
          if (telebirrStatus) {
            telebirrStatus.style.color = '#7be87b';
            telebirrStatus.textContent = data.message || 'Payment verified successfully!';
          }
          window.SFX?.playReplyChime?.();
          setTimeout(() => { window.location.reload(); }, 1800);
        }
      } else {
        if (telebirrStatus) {
          telebirrStatus.style.color = '#ff7b7b';
          telebirrStatus.textContent = data?.error || 'Verification failed. Please check details and try again.';
        }
        window.SFX?.playBlip?.(300, 0.08);
      }
    } catch (err) {
      if (telebirrStatus) {
        telebirrStatus.style.color = '#ff7b7b';
        telebirrStatus.textContent = 'Verification request failed. Please check connection.';
      }
    } finally {
      if (telebirrBtn) {
        telebirrBtn.disabled = false;
        telebirrBtn.textContent = 'Submit Claim';
      }
    }
  });

});
