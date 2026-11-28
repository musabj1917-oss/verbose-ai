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
    quota: {
      is_unlimited: isUnlimitedBody,
      credits_total: isUnlimitedBody ? 999999 : 1000,
      credits_used: 0,
      credits_remaining: isUnlimitedBody ? 999999 : 1000
    }
  };

  // 1. Studio Greeting & Starter Prompt Cards
  function initStudioGreeting() {
    // If running in native Android app, add class to body and enable native features
    if (window.AndroidBridge && typeof window.AndroidBridge.isNativeApp === 'function' && window.AndroidBridge.isNativeApp()) {
      document.body.classList.add('is-native-android');
    }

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
          if (window.AndroidBridge && window.AndroidBridge.vibrate) {
            window.AndroidBridge.vibrate(15);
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

        if (tier === 'pro') window.SFX?.playBlip(880, 0.05);
        else if (tier === 'medium') window.SFX?.playBlip(660, 0.04);
        else window.SFX?.playBlip(520, 0.03);

        if (window.AndroidBridge && window.AndroidBridge.vibrate) {
          window.AndroidBridge.vibrate(18);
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

          if (probe.dcr_supported) {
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
          } else {
            badge.className = 'quota-pill';
            badge.title = 'Remaining AI Turn Credits';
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
        // Enforce 720p maximum dimension for standard users; full resolution (up to 2048) for unlimited users
        const maxDim = state.isUnlimited ? 2048 : 720;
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
          resBadge.textContent = state.isUnlimited ? 'Full-Res' : '720p Max';
        }
        if (attachedImagePill) attachedImagePill.style.display = 'inline-flex';
        window.SFX?.playBlip(880, 0.05);
        if (window.AndroidBridge && window.AndroidBridge.showToast) {
          window.AndroidBridge.showToast('Book photo attached for analysis');
        }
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
    });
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
    if (window.AndroidBridge && window.AndroidBridge.vibrate) {
      window.AndroidBridge.vibrate(25);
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

    let inlineOrb = null;
    if (window.ThinkingOrb) {
      inlineOrb = window.ThinkingOrb.create(orbCanvas, {
        state: 'searching',
        size: 22,
        theme: 'dark'
      });
    }

    window.app3DBackground?.setState('searching');

    try {
      // Gather previous conversation context (up to last 10 turns, excluding current prompt)
      const pastMessages = session.messages.slice(0, -1);
      const history = pastMessages.slice(-10).map(m => {
        let content = m.content || '';
        content = content.replace(/<think>[\s\S]*?<\/think>/gi, '').trim();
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
        tier: state.selectedTier || 'medium'
      };

      const res = await fetch('/api.php?action=query', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      const data = await res.json();

      if (data.quota_exceeded) {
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
              Tip: Switch to <strong>Verbose Light</strong> (1 pt) in the top bar to continue reading with minimal credit consumption.
            </div>
          </div>
        `;
        window.SFX?.playBlip(320, 0.08);
        updateQuotaDisplay();
        return;
      }

      const fullAnswer = data.answer || 'No answer generated.';
      const finalProvider = data.provider || 'Verbose AI';
      const finalCitations = data.citations || [];
      const toolCalls = data.tool_calls || [];

      // Update quota status in UI if returned
      if (data.quota) {
        state.quota = data.quota;
        updateQuotaDisplay();
      }

      // Update 3D background to grounding state if citations exist, then weaving
      window.app3DBackground?.setState(finalCitations.length > 0 ? 'grounding' : 'weaving');

      // Transition thinking orb to breathing & hide contemplation badge
      inlineOrb?.setState('breathing');
      contemplationBadge.style.display = 'none';

      // Render autonomous tool execution accordions if any tools were called
      if (toolCalls && toolCalls.length > 0) {
        const tcContainer = createToolCallsContainer(toolCalls);
        if (tcContainer) aiRow.insertBefore(tcContainer, aiBubble);
      }

      // Write out the complete response line-by-line like ChatGPT and Claude
      window.app3DBackground?.setState('weaving');
      await streamLineByLine(aiBubble, fullAnswer);

      // Finalize message display without cursor
      aiBubble.innerHTML = formatMarkdown(fullAnswer);
      window.SFX?.playReplyChime();

      if (finalProvider) {
        const provBadge = document.createElement('div');
        provBadge.className = 'provider-model-badge';
        provBadge.textContent = finalProvider;
        aiRow.appendChild(provBadge);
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

    } catch (err) {
      inlineOrb?.destroy();
      contemplationBadge.style.display = 'none';
      aiBubble.textContent = 'Error contacting Verbose AI server. Please verify your connection.';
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

      if (provider) {
        const provBadge = document.createElement('div');
        provBadge.className = 'provider-model-badge';
        provBadge.textContent = provider;
        row.appendChild(provBadge);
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

      header.addEventListener('click', () => {
        window.SFX?.playBlip(780, 0.03);
        accordion.classList.toggle('open');
      });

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

    const formattedBody = escapeHtml(mainText)
      .replace(/^### (.*$)/gim, '<h3>$1</h3>')
      .replace(/^## (.*$)/gim, '<h2>$1</h2>')
      .replace(/^# (.*$)/gim, '<h1>$1</h1>')
      .replace(/^> (.*$)/gim, '<blockquote>$1</blockquote>')
      .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
      .replace(/\*(.*?)\*/g, '<em>$1</em>')
      .replace(/\[(.*?)\]\((https?:\/\/[^\s\)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="chat-external-link">$1 <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block;vertical-align:middle;margin-left:2px;"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg></a>')
      .replace(/\n\n/g, '</p><p>')
      .replace(/\n/g, '<br>');

    return thoughtHtml + (formattedBody ? `<p>${formattedBody}</p>` : '');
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
});
