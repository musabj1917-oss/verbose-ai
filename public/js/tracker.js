/**
 * Verbose AI - Consent-Based Client Telemetry & Analytics Tracker
 * Strictly adheres to GDPR/ePrivacy consent rules:
 * - No tracking occurs before explicit user 'Accept'.
 * - 'Decline' is fully respected; no VID or analytics events are sent.
 * - ZERO PII: Never stores user message text or email bodies (only text length, mode, book IDs).
 * - Batched transport using navigator.sendBeacon with fetch keepalive fallback.
 */

(function () {
  'use strict';

  function getCookie(name) {
    const nameEQ = name + '=';
    const ca = document.cookie.split(';');
    for (let i = 0; i < ca.length; i++) {
      let c = ca[i].trim();
      if (c.indexOf(nameEQ) === 0) return decodeURIComponent(c.substring(nameEQ.length));
    }
    return null;
  }

  function setCookie(name, value, days) {
    let expires = '';
    if (days) {
      const date = new Date();
      date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
      expires = '; expires=' + date.toUTCString();
    }
    const isSecure = location.protocol === 'https:';
    document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax' + (isSecure ? '; Secure' : '');
  }

  function generateUUID() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
      return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      const r = Math.random() * 16 | 0;
      const v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  let eventQueue = [];
  let flushTimer = null;

  const Tracker = {
    getConsent: function () {
      return getCookie('verbose_consent');
    },

    hasConsent: function () {
      return getCookie('verbose_consent') === 'accepted';
    },

    getVid: function () {
      if (!this.hasConsent()) return null;
      let vid = getCookie('verbose_vid');
      if (!vid) {
        vid = generateUUID();
        setCookie('verbose_vid', vid, 365);
      }
      return vid;
    },

    setConsent: function (choice) {
      if (choice === 'accepted') {
        setCookie('verbose_consent', 'accepted', 365);
        this.getVid(); // Ensure VID cookie is created
        this.track('session_start', { referrer: document.referrer ? 'external' : 'direct' });
        this.track('page_view', { path: window.location.pathname });
        this.flush();
      } else {
        setCookie('verbose_consent', 'declined', 365);
        // Clear VID if it existed
        document.cookie = 'verbose_vid=; path=/; max-age=0';
        eventQueue = [];
      }
      const banner = document.getElementById('verbose-consent-banner');
      if (banner) {
        banner.style.opacity = '0';
        banner.style.transform = 'translateY(20px)';
        setTimeout(() => banner.remove(), 300);
      }
    },

    track: function (eventType, rawData) {
      if (!this.hasConsent()) return;

      const vid = this.getVid();
      if (!vid) return;

      // Privacy scrubbing: never store text or queries
      const safeData = {};
      if (rawData && typeof rawData === 'object') {
        for (const [k, v] of Object.entries(rawData)) {
          if (k === 'text' || k === 'query' || k === 'prompt' || k === 'message' || k === 'body') {
            safeData['text_length'] = (typeof v === 'string') ? v.length : 0;
          } else if (typeof v === 'string' && v.length > 200) {
            safeData[k] = v.substring(0, 197) + '...';
          } else {
            safeData[k] = v;
          }
        }
      }

      eventQueue.push({
        event_type: eventType,
        event_data: safeData,
        ts: new Date().toISOString()
      });

      if (eventQueue.length >= 6) {
        this.flush();
      } else {
        if (flushTimer) clearTimeout(flushTimer);
        flushTimer = setTimeout(() => this.flush(), 2000);
      }
    },

    flush: function () {
      if (!this.hasConsent() || eventQueue.length === 0) return;

      const vid = this.getVid();
      const payload = JSON.stringify({
        vid: vid,
        events: eventQueue
      });
      eventQueue = [];

      if (navigator.sendBeacon) {
        const blob = new Blob([payload], { type: 'application/json' });
        const success = navigator.sendBeacon('/api/track', blob);
        if (success) return;
      }

      if (typeof fetch !== 'undefined') {
        fetch('/api/track', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: payload,
          keepalive: true
        }).catch(() => {});
      }
    },

    initBanner: function () {
      const consent = this.getConsent();
      if (consent) return; // Choice already recorded

      if (document.getElementById('verbose-consent-banner')) return;

      const banner = document.createElement('div');
      banner.id = 'verbose-consent-banner';
      banner.setAttribute('role', 'dialog');
      banner.setAttribute('aria-label', 'Cookie Consent');
      banner.innerHTML = `
        <div class="vcb-content">
          <div class="vcb-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm1 14h-2v-2h2zm0-4h-2V7h2z"/>
            </svg>
          </div>
          <div class="vcb-text">
            <strong>Privacy &amp; Analytics Consent</strong>
            <p>Verbose AI uses privacy-preserving first-party cookies to measure aggregate platform usage and maintain system reliability. We never track your query text, private documents, or Google account data. See our <a href="/privacy" target="_blank" rel="noopener">Privacy Policy</a>.</p>
          </div>
          <div class="vcb-actions">
            <button type="button" id="vcb-decline" class="vcb-btn vcb-btn-decline">Decline</button>
            <button type="button" id="vcb-accept" class="vcb-btn vcb-btn-accept">Accept</button>
          </div>
        </div>
      `;

      // Inline styles for zero external dependencies and immediate rendering
      const style = document.createElement('style');
      style.textContent = `
        #verbose-consent-banner {
          position: fixed;
          bottom: 16px;
          left: 50%;
          transform: translateX(-50%);
          width: calc(100% - 32px);
          max-width: 680px;
          background: #0d0d12;
          color: #e4e4e7;
          border: 1px solid #27272a;
          border-radius: 12px;
          box-shadow: 0 12px 32px rgba(0, 0, 0, 0.6);
          padding: 16px 20px;
          z-index: 99999;
          font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
          font-size: 13px;
          line-height: 1.5;
          transition: opacity 0.3s ease, transform 0.3s ease;
          box-sizing: border-box;
        }
        .vcb-content {
          display: flex;
          align-items: center;
          gap: 16px;
          flex-wrap: wrap;
        }
        .vcb-icon {
          color: #a1a1aa;
          display: flex;
          align-items: center;
          flex-shrink: 0;
        }
        .vcb-text {
          flex: 1 1 320px;
        }
        .vcb-text strong {
          display: block;
          font-size: 13px;
          font-weight: 600;
          color: #ffffff;
          margin-bottom: 2px;
        }
        .vcb-text p {
          margin: 0;
          color: #a1a1aa;
          font-size: 12px;
        }
        .vcb-text a {
          color: #38bdf8;
          text-decoration: underline;
        }
        .vcb-actions {
          display: flex;
          gap: 8px;
          flex-shrink: 0;
        }
        .vcb-btn {
          cursor: pointer;
          font-family: inherit;
          font-size: 12px;
          font-weight: 600;
          padding: 8px 16px;
          border-radius: 6px;
          border: 1px solid transparent;
          transition: all 0.15s ease;
        }
        .vcb-btn-decline {
          background: #18181b;
          color: #d4d4d8;
          border-color: #3f3f46;
        }
        .vcb-btn-decline:hover {
          background: #27272a;
          color: #ffffff;
        }
        .vcb-btn-accept {
          background: #ffffff;
          color: #000000;
        }
        .vcb-btn-accept:hover {
          background: #e4e4e7;
        }
        @media (max-width: 540px) {
          #verbose-consent-banner {
            bottom: 8px;
            width: calc(100% - 16px);
            padding: 14px 16px;
          }
          .vcb-actions {
            width: 100%;
            justify-content: flex-end;
          }
          .vcb-btn {
            flex: 1;
            text-align: center;
          }
        }
      `;
      document.head.appendChild(style);
      document.body.appendChild(banner);

      document.getElementById('vcb-accept').addEventListener('click', () => {
        Tracker.setConsent('accepted');
      });
      document.getElementById('vcb-decline').addEventListener('click', () => {
        Tracker.setConsent('declined');
      });
    }
  };

  // Expose globally
  window.VerboseTracker = Tracker;

  // Initialize on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      Tracker.initBanner();
      if (Tracker.hasConsent()) {
        if (!sessionStorage.getItem('verbose_sess_init')) {
          sessionStorage.setItem('verbose_sess_init', '1');
          Tracker.track('session_start', { path: window.location.pathname });
        }
        Tracker.track('page_view', { path: window.location.pathname });
      }
    });
  } else {
    Tracker.initBanner();
    if (Tracker.hasConsent()) {
      if (!sessionStorage.getItem('verbose_sess_init')) {
        sessionStorage.setItem('verbose_sess_init', '1');
        Tracker.track('session_start', { path: window.location.pathname });
      }
      Tracker.track('page_view', { path: window.location.pathname });
    }
  }

  // Flush events on page unload or backgrounding
  window.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      Tracker.flush();
    }
  });
  window.addEventListener('beforeunload', () => {
    Tracker.flush();
  });
})();
