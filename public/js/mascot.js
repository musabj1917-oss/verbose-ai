/**
 * Verbose AI — Pure HTML5 2D Canvas Interactive Owl Mascot ("Verby")
 * Zero raster assets. Procedural obsidian owl with a golden monocle,
 * Verlet-simulated golden chain to the ear tuft, curved flight physics,
 * auth email-tracking & password eye-covering, and wing-writing reply choreography.
 */
(function (global) {
  'use strict';

  const TIER_COLORS = {
    light: '#00ffaa',
    medium: '#00f0ff',
    pro: '#ffd166'
  };

  const FUN_PHRASES = [
    'Every fact strictly grounded.',
    'Zero hallucinations here!',
    'My golden monocle spots every citation.',
    'Ready to read and write with you!',
    'Ask anything—I will fly straight to the answer.'
  ];

  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  function lerp(a, b, t) {
    return a + (b - a) * t;
  }

  function dist(x1, y1, x2, y2) {
    return Math.hypot(x2 - x1, y2 - y1);
  }

  /**
   * 8-node Verlet pendulum chain connecting the golden monocle lug to the right ear tuft.
   */
  class VerletChain {
    constructor(nodeCount = 8) {
      this.count = nodeCount;
      this.nodes = [];
      for (let i = 0; i < nodeCount; i++) {
        this.nodes.push({ x: 0, y: 0, oldX: 0, oldY: 0 });
      }
      this.initialized = false;
    }

    reset(ax, ay, bx, by) {
      for (let i = 0; i < this.count; i++) {
        const t = i / (this.count - 1);
        const x = lerp(ax, bx, t);
        const y = lerp(ay, by, t) + Math.sin(t * Math.PI) * 7;
        this.nodes[i].x = x;
        this.nodes[i].y = y;
        this.nodes[i].oldX = x;
        this.nodes[i].oldY = y;
      }
      this.initialized = true;
    }

    update(ax, ay, bx, by, windX, windY, dt) {
      if (!this.initialized) {
        this.reset(ax, ay, bx, by);
        return;
      }

      const gravity = 460 * dt * dt;
      const damping = 0.92;
      const span = dist(ax, ay, bx, by);
      const segLen = Math.max(2.2, (span * 1.32) / (this.count - 1));

      for (let i = 1; i < this.count - 1; i++) {
        const n = this.nodes[i];
        const vx = (n.x - n.oldX) * damping;
        const vy = (n.y - n.oldY) * damping;
        n.oldX = n.x;
        n.oldY = n.y;
        n.x += vx + windX * dt * dt;
        n.y += vy + gravity + windY * dt * dt;
      }

      // Pin endpoints and relax distance constraints
      for (let iter = 0; iter < 5; iter++) {
        this.nodes[0].x = ax;
        this.nodes[0].y = ay;
        this.nodes[this.count - 1].x = bx;
        this.nodes[this.count - 1].y = by;

        for (let i = 0; i < this.count - 1; i++) {
          const a = this.nodes[i];
          const b = this.nodes[i + 1];
          const dx = b.x - a.x;
          const dy = b.y - a.y;
          const d = Math.hypot(dx, dy) || 0.0001;
          const diff = (d - segLen) / d;
          if (i === 0) {
            b.x -= dx * diff;
            b.y -= dy * diff;
          } else if (i + 1 === this.count - 1) {
            a.x += dx * diff;
            a.y += dy * diff;
          } else {
            a.x += dx * diff * 0.5;
            a.y += dy * diff * 0.5;
            b.x -= dx * diff * 0.5;
            b.y -= dy * diff * 0.5;
          }
        }
      }
    }

    draw(ctx) {
      if (!this.initialized) return;
      ctx.save();
      // Subtle shadow behind chain
      ctx.beginPath();
      ctx.moveTo(this.nodes[0].x, this.nodes[0].y + 1);
      for (let i = 1; i < this.count; i++) {
        ctx.lineTo(this.nodes[i].x, this.nodes[i].y + 1);
      }
      ctx.strokeStyle = 'rgba(0, 0, 0, 0.55)';
      ctx.lineWidth = 2.2;
      ctx.lineCap = 'round';
      ctx.stroke();

      // Main golden chain curve
      ctx.beginPath();
      ctx.moveTo(this.nodes[0].x, this.nodes[0].y);
      for (let i = 1; i < this.count - 1; i++) {
        const xc = (this.nodes[i].x + this.nodes[i + 1].x) * 0.5;
        const yc = (this.nodes[i].y + this.nodes[i + 1].y) * 0.5;
        ctx.quadraticCurveTo(this.nodes[i].x, this.nodes[i].y, xc, yc);
      }
      ctx.lineTo(this.nodes[this.count - 1].x, this.nodes[this.count - 1].y);
      ctx.strokeStyle = '#e5b84b';
      ctx.lineWidth = 1.35;
      ctx.stroke();

      // Tiny gold link beads
      for (let i = 1; i < this.count - 1; i++) {
        const n = this.nodes[i];
        ctx.beginPath();
        ctx.arc(n.x, n.y, 1.35, 0, Math.PI * 2);
        ctx.fillStyle = i % 2 === 0 ? '#ffe799' : '#d49b27';
        ctx.fill();
      }
      ctx.restore();
    }
  }

  class VerboseOwlMascot {
    constructor() {
      this.canvas = null;
      this.ctx = null;
      this.hitBtn = null;
      this.pageType = 'generic';

      this.dpr = 1;
      this.width = 0;
      this.height = 0;
      this.rafId = null;
      this.lastTime = 0;
      this.elapsed = 0;

      // Motion & state
      this.state = 'idle'; // 'idle' | 'watching' | 'covering_eyes' | 'flying' | 'searching' | 'listening' | 'writing_reply' | 'celebrating'
      this.accent = TIER_COLORS.medium;
      this.reducedMotion = false;
      this.minimized = false;

      // Position & physics
      this.x = 200;
      this.y = 200;
      this.vx = 0;
      this.vy = 0;
      this.targetX = 200;
      this.targetY = 200;
      this.homeX = 200;
      this.homeY = 200;
      this.scale = 1;
      this.targetScale = 1;
      this.tilt = 0;
      this.isPerched = true;
      this.isAtReply = false;

      // Animation weights
      this.flapPhase = 0;
      this.flapEnergy = 0;
      this.coverAmount = 0; // 0 = open, 1 = wings covering eyes
      this.writeAmount = 0; // 0 = normal, 1 = wing-writing pose
      this.writePulse = 0;
      this.blinkProgress = 0; // 0 = open, 1 = closed
      this.nextBlinkAt = 2.6;
      this.tuftPerk = 0;
      this.hovering = false;

      // Gaze
      this.lookX = 0;
      this.lookY = 0;
      this.targetLookX = 0;
      this.targetLookY = 0;

      // Speech bubble (canvas-drawn)
      this.speechText = '';
      this.speechAlpha = 0;
      this.speechUntil = 0;

      // Particles & Chain
      this.particles = [];
      this.chain = new VerletChain(8);

      // Active DOM refs
      this.activeAiRow = null;
      this.activeAiBubble = null;
      this.returnTimer = null;
      this.flightBoostUntil = 0;

      if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', () => this.init());
        } else {
          this.init();
        }
      }
    }

    init() {
      if (this.canvas) return;
      this.reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      this.detectPageType();

      // Create full-viewport overlay canvas
      const canvas = document.createElement('canvas');
      canvas.id = 'verbose-mascot-canvas';
      canvas.className = 'verbose-mascot-canvas';
      canvas.setAttribute('aria-hidden', 'true');
      document.body.appendChild(canvas);
      this.canvas = canvas;
      this.ctx = canvas.getContext('2d');

      // Create tiny accessible hit-area button synced to owl bounds
      const hitBtn = document.createElement('button');
      hitBtn.id = 'verbose-mascot-hitarea';
      hitBtn.className = 'verbose-mascot-hitarea';
      hitBtn.type = 'button';
      hitBtn.setAttribute('aria-label', 'Verbose AI Owl Mascot — click to interact');
      hitBtn.title = 'Verby the Owl (Click to fly, double-click to tuck/restore)';
      document.body.appendChild(hitBtn);
      this.hitBtn = hitBtn;

      this.resize();
      this.computeHomePerch();
      this.x = this.homeX;
      this.y = this.homeY - 36;
      this.targetX = this.homeX;
      this.targetY = this.homeY;
      this.flapEnergy = 0.7;

      this.bindGlobalEvents();
      this.bindPageSpecificEvents();

      this.lastTime = performance.now();
      this.loop(this.lastTime);
    }

    detectPageType() {
      if (document.getElementById('prompt-input') && document.getElementById('messages-container')) {
        this.pageType = 'reader';
        const tier = document.body?.dataset?.selectedTier || 'medium';
        this.setThemeAccent(tier);
      } else if (document.getElementById('auth-email') && document.getElementById('auth-password')) {
        this.pageType = 'auth';
      } else if (document.getElementById('playground-form') || document.querySelector('.hero-wrap, .hero-art')) {
        this.pageType = 'landing';
      } else {
        this.pageType = 'generic';
      }
    }

    resize() {
      if (!this.canvas) return;
      this.dpr = Math.min(window.devicePixelRatio || 1, 2);
      this.width = window.innerWidth;
      this.height = window.innerHeight;
      this.canvas.width = Math.floor(this.width * this.dpr);
      this.canvas.height = Math.floor(this.height * this.dpr);
      this.targetScale = this.width < 520 ? 0.84 : 1;
      if (this.scale === 1 && this.targetScale !== 1) this.scale = this.targetScale;
    }

    clampPoint(x, y) {
      const padX = 42 * this.scale;
      const padTop = 44 * this.scale;
      const padBottom = 38 * this.scale;
      return {
        x: clamp(x, padX, Math.max(padX, this.width - padX)),
        y: clamp(y, padTop, Math.max(padTop, this.height - padBottom))
      };
    }

    computeHomePerch() {
      if (this.minimized) {
        this.homeX = this.width - 38;
        this.homeY = this.height - 46;
        return;
      }

      if (this.pageType === 'reader') {
        const capsule = document.querySelector('.input-capsule');
        if (capsule) {
          const r = capsule.getBoundingClientRect();
          const p = this.clampPoint(r.right - (this.width < 520 ? 42 : 56), r.top - 22);
          this.homeX = p.x;
          this.homeY = p.y;
          return;
        }
      } else if (this.pageType === 'auth') {
        const card = document.querySelector('.auth-card');
        if (card) {
          const r = card.getBoundingClientRect();
          const p = this.clampPoint(r.right - 46, r.top - 22);
          this.homeX = p.x;
          this.homeY = p.y;
          return;
        }
      } else if (this.pageType === 'landing') {
        const heroArt = document.querySelector('.hero-art');
        if (heroArt) {
          const r = heroArt.getBoundingClientRect();
          if (r.bottom > 0 && r.top < this.height) {
            const p = this.clampPoint(r.left + r.width * 0.52, r.top + r.height * 0.52);
            this.homeX = p.x;
            this.homeY = p.y;
            return;
          }
        }

        const badge = document.querySelector('.hero-badge');
        if (badge && window.scrollY < 260) {
          const r = badge.getBoundingClientRect();
          const p = this.clampPoint(r.right + 36, r.top + 8);
          this.homeX = p.x;
          this.homeY = p.y;
          return;
        }
        const p = this.clampPoint(this.width - 54, this.height - 84);
        this.homeX = p.x;
        this.homeY = p.y;
        return;
      }

      this.homeX = this.width - 54;
      this.homeY = this.height - 70;
    }

    bindGlobalEvents() {
      window.addEventListener('resize', () => {
        this.resize();
        this.computeHomePerch();
        if (!this.isAtReply && this.state === 'idle') {
          this.targetX = this.homeX;
          this.targetY = this.homeY;
        }
      });

      window.addEventListener('scroll', () => {
        if (this.pageType === 'landing' && !this.isAtReply) {
          this.computeHomePerch();
          if (this.state === 'idle') {
            this.targetX = this.homeX;
            this.targetY = this.homeY;
          }
        }
      }, { passive: true });

      window.addEventListener('mousemove', (e) => {
        if (this.state === 'covering_eyes' || this.state === 'writing_reply') return;
        this.lookAt(e.clientX, e.clientY);
      }, { passive: true });

      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
          this.lastTime = performance.now();
        }
      });

      if (this.hitBtn) {
        this.hitBtn.addEventListener('mouseenter', () => {
          this.hovering = true;
        });
        this.hitBtn.addEventListener('mouseleave', () => {
          this.hovering = false;
        });
        this.hitBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          this.onClickMascot();
        });
        this.hitBtn.addEventListener('dblclick', (e) => {
          e.stopPropagation();
          this.toggleMinimize();
        });
      }
    }

    bindPageSpecificEvents() {
      if (this.pageType === 'auth') {
        this.bindAuthEvents();
      } else if (this.pageType === 'landing') {
        this.bindLandingEvents();
      }
    }

    bindAuthEvents() {
      const emailEl = document.getElementById('auth-email');
      const passEl = document.getElementById('auth-password');
      const tabSignin = document.getElementById('tab-signin');
      const tabSignup = document.getElementById('tab-signup');
      const authForm = document.getElementById('auth-form');
      const googleBtn = document.getElementById('btn-google-oauth');
      const authError = document.getElementById('auth-error');

      if (emailEl) {
        emailEl.addEventListener('focus', () => this.onEmailFocus(emailEl));
        emailEl.addEventListener('input', () => this.onEmailInput(emailEl));
        emailEl.addEventListener('blur', () => this.onAuthInputBlur());
      }

      if (passEl) {
        passEl.addEventListener('focus', () => this.onPasswordFocus(passEl));
        passEl.addEventListener('input', () => {
          if (this.state !== 'covering_eyes') this.onPasswordFocus(passEl);
          this.tuftPerk = 0.25;
        });
        passEl.addEventListener('blur', () => this.onAuthInputBlur());
      }

      [tabSignin, tabSignup].forEach((btn) => {
        btn?.addEventListener('click', () => {
          this.triggerFlightHop(-16);
        });
      });

      googleBtn?.addEventListener('mouseenter', () => {
        if (this.state === 'covering_eyes') return;
        const r = googleBtn.getBoundingClientRect();
        this.lookAt(r.left + r.width * 0.5, r.top + r.height * 0.5);
        this.tuftPerk = 0.4;
      });

      authForm?.addEventListener('submit', () => {
        this.setState('flying');
        this.flightBoostUntil = this.elapsed + 1.2;
        this.speak('Verifying...', 1800);
      });

      if (authError && typeof MutationObserver !== 'undefined') {
        const obs = new MutationObserver(() => {
          if (authError.style.display === 'block' && authError.textContent.trim()) {
            this.setState('idle');
            this.triggerFlightHop(-18);
            this.speak('Oops, check details!', 2400);
          }
        });
        obs.observe(authError, { attributes: true, attributeFilter: ['style'] });
      }
    }

    bindLandingEvents() {
      const tierCards = document.querySelectorAll('.tier-card');
      tierCards.forEach((card, idx) => {
        card.addEventListener('mouseenter', () => {
          if (this.minimized || this.isAtReply) return;
          const colors = [TIER_COLORS.pro, TIER_COLORS.medium, TIER_COLORS.light];
          this.accent = colors[idx % 3] || TIER_COLORS.medium;
          this.flyToElement(card, { offsetX: -36, offsetY: -18, anchor: 'top-right' });
        });
        card.addEventListener('mouseleave', () => {
          if (!this.isAtReply && document.activeElement?.id !== 'playground-query') {
            this.flyHome();
          }
        });
      });

      const pgInput = document.getElementById('playground-query');
      const pgForm = document.getElementById('playground-form');
      const outputContent = document.getElementById('output-content');

      pgInput?.addEventListener('focus', () => {
        if (pgForm) {
          this.flyToElement(pgForm, { offsetX: -42, offsetY: -24, anchor: 'top-right' });
          this.setState('watching');
        }
      });

      pgInput?.addEventListener('input', () => {
        this.trackInputCaret(pgInput);
      });

      pgInput?.addEventListener('blur', () => {
        if (!this.isAtReply) this.flyHome();
      });

      pgForm?.addEventListener('submit', () => {
        const panel = document.getElementById('answer-panel');
        if (panel) {
          this.isAtReply = true;
          setTimeout(() => {
            this.flyToElement(outputContent || panel, { offsetX: -34, offsetY: 16, anchor: 'top-left' });
            this.setState('writing_reply');
            this.writePulse = 1;
          }, 120);
        }
      });

      if (outputContent && typeof MutationObserver !== 'undefined') {
        const obs = new MutationObserver(() => {
          if (this.isAtReply && outputContent.textContent && !outputContent.textContent.includes('Querying')) {
            this.setState('celebrating');
            this.spawnBurst(this.x, this.y, 12, this.accent);
            setTimeout(() => {
              this.isAtReply = false;
              this.flyHome();
            }, 2200);
          }
        });
        obs.observe(outputContent, { childList: true, characterData: true, subtree: true });
      }
    }

    // ─── Public API ───
    setThemeAccent(tier) {
      this.accent = TIER_COLORS[tier] || TIER_COLORS.medium;
    }

    setState(newState) {
      if (this.state === newState) return;
      this.state = newState;
      if (newState === 'flying' || newState === 'celebrating') {
        this.isPerched = false;
        this.flightBoostUntil = Math.max(this.flightBoostUntil, this.elapsed + 0.55);
      }
    }

    lookAt(clientX, clientY) {
      const dx = clientX - this.x;
      const dy = clientY - this.y;
      const d = Math.hypot(dx, dy) || 1;
      const mag = Math.min(1, d / 220);
      this.targetLookX = (dx / d) * mag;
      this.targetLookY = (dy / d) * mag;
    }

    trackInputCaret(inputEl) {
      if (!inputEl) return;
      const r = inputEl.getBoundingClientRect();
      const len = (inputEl.value || '').length;
      const ratio = clamp(len / 34, 0.08, 0.92);
      this.lookAt(r.left + r.width * ratio, r.top + r.height * 0.5);
    }

    flyToPoint(x, y, opts = {}) {
      if (this.minimized) return;
      const p = this.clampPoint(x, y);
      const d = dist(this.x, this.y, p.x, p.y);
      this.targetX = p.x;
      this.targetY = p.y;
      if (d > 14) {
        this.isPerched = false;
        this.flightBoostUntil = this.elapsed + clamp(d / 380, 0.35, 1.0);
        if (!this.reducedMotion) {
          this.vy -= Math.min(180, d * 0.45);
          this.spawnBurst(this.x, this.y + 10, opts.particles || 5, this.accent);
        }
      }
    }

    flyToElement(el, cfg = {}) {
      if (!el || this.minimized) return;
      const r = el.getBoundingClientRect();
      let tx = r.right + (cfg.offsetX ?? -48);
      let ty = r.top + (cfg.offsetY ?? -22);
      if (cfg.anchor === 'top-left') {
        tx = r.left + (cfg.offsetX ?? -26);
        ty = r.top + (cfg.offsetY ?? 10);
      } else if (cfg.anchor === 'center-top') {
        tx = r.left + r.width * 0.5 + (cfg.offsetX ?? 0);
        ty = r.top + (cfg.offsetY ?? -24);
      }
      this.flyToPoint(tx, ty, cfg);
    }

    flyHome() {
      this.computeHomePerch();
      this.isAtReply = false;
      this.activeAiRow = null;
      this.activeAiBubble = null;
      this.setState('idle');
      this.flyToPoint(this.homeX, this.homeY);
    }

    triggerFlightHop(vyBoost = -24) {
      if (this.reducedMotion) return;
      this.vy += vyBoost * 7;
      this.flightBoostUntil = Math.max(this.flightBoostUntil, this.elapsed + 0.45);
      this.spawnBurst(this.x, this.y + 8, 4, '#ffd166');
    }

    toggleMinimize() {
      this.minimized = !this.minimized;
      this.computeHomePerch();
      this.flyToPoint(this.homeX, this.homeY);
      if (this.minimized) {
        this.speak('Tucked in corner (double-click to wake)', 2000);
      } else {
        this.speak('Ready to help!', 1800);
      }
    }

    speak(text, durationMs = 2200) {
      this.speechText = text;
      this.speechUntil = performance.now() + durationMs;
    }

    // ─── Auth Hooks ───
    onEmailFocus(inputEl) {
      if (this.minimized) return;
      this.setState('watching');
      this.tuftPerk = 0.65;
      if (inputEl) {
        const r = inputEl.getBoundingClientRect();
        this.flyToPoint(r.right - 22, r.top - 18, { particles: 4 });
        this.trackInputCaret(inputEl);
      }
    }

    onEmailInput(inputEl) {
      if (this.state !== 'watching') this.setState('watching');
      this.tuftPerk = 0.7;
      this.trackInputCaret(inputEl);
    }

    onPasswordFocus(inputEl) {
      if (this.minimized) return;
      this.setState('covering_eyes');
      this.tuftPerk = -0.2;
      if (inputEl) {
        const r = inputEl.getBoundingClientRect();
        this.flyToPoint(r.right - 26, r.top - 16, { particles: 3 });
      } else {
        this.triggerFlightHop(-12);
      }
    }

    onAuthInputBlur() {
      setTimeout(() => {
        const active = document.activeElement;
        if (active && (active.id === 'auth-email' || active.id === 'auth-password')) return;
        this.tuftPerk = 0;
        this.flyHome();
      }, 60);
    }

    // ─── Reader Hooks ───
    onPromptFocus() {
      if (this.minimized || this.isAtReply) return;
      this.computeHomePerch();
      this.setState('watching');
      this.tuftPerk = 0.35;
      this.flyToPoint(this.homeX, this.homeY, { particles: 4 });
    }

    onPromptBlur() {
      if (this.isAtReply) return;
      this.tuftPerk = 0;
      this.setState('idle');
    }

    onTyping(text, inputEl) {
      if (this.minimized || this.isAtReply) return;
      const trimmed = (text || '').trim();
      const isQuestion = /[\?？]|^(what|how|why|who|when|where|which|define|explain|summarize|give|is|are|can|does|did|ስለ|ምን|ምንድን|እንዴት)/i.test(trimmed);
      if (isQuestion && trimmed.length >= 5) {
        this.setState('searching');
        this.tuftPerk = 0.85;
      } else {
        this.setState('watching');
        this.tuftPerk = 0.25;
      }
      if (inputEl) this.trackInputCaret(inputEl);
    }

    onBookSelected(bookTitle) {
      if (this.minimized || this.isAtReply) return;
      this.setState('searching');
      this.tuftPerk = 0.9;
      this.triggerFlightHop(-22);
      this.spawnBurst(this.x, this.y, 10, '#00f0ff');
      if (bookTitle) {
        this.speak(`Reading ${bookTitle.slice(0, 20)}...`, 2000);
      }
      setTimeout(() => {
        if (!this.isAtReply && this.state === 'searching') this.setState('idle');
      }, 1800);
    }

    onPhotoAttached() {
      if (this.minimized || this.isAtReply) return;
      this.triggerFlightHop(-16);
      this.spawnBurst(this.x + 10, this.y - 6, 8, '#ffd166');
      this.speak('Monocle ready to scan!', 2000);
    }

    onMicState(isListening) {
      if (this.minimized || this.isAtReply) return;
      if (isListening) {
        this.setState('listening');
        this.tuftPerk = 0.8;
        this.triggerFlightHop(-18);
        this.speak('Listening...', 2500);
      } else {
        this.tuftPerk = 0;
        this.setState('idle');
      }
    }

    onSend(aiRow, aiBubble) {
      clearTimeout(this.returnTimer);
      if (this.minimized || !aiRow) return;
      this.isAtReply = true;
      this.activeAiRow = aiRow;
      this.activeAiBubble = aiBubble;
      this.setState('flying');
      this.tuftPerk = 0.6;

      const r = aiRow.getBoundingClientRect();
      // Hover/perch cleanly near the top-left or right of the AI response row without covering text
      const preferLeft = r.left > 76;
      const tx = preferLeft ? r.left - 34 : Math.min(this.width - 48, r.right - 24);
      const ty = clamp(r.top + 14, 66, this.height - 120);
      this.flyToPoint(tx, ty, { particles: 10 });
    }

    onWritingToken(container) {
      if (this.minimized || !this.isAtReply) return;
      if (this.state !== 'writing_reply') {
        this.setState('writing_reply');
      }
      this.writePulse = 1;

      // Track the live streaming cursor position so the owl writes beside it with its wings
      const targetEl = container?.querySelector('.streaming-cursor') || container || this.activeAiBubble;
      if (targetEl) {
        const cr = targetEl.getBoundingClientRect();
        const br = (container || this.activeAiBubble)?.getBoundingClientRect();
        if (cr.width >= 0 && cr.top > 0) {
          // Place owl slightly to the right of the cursor if room, otherwise to the left edge
          const roomRight = this.width - cr.right > 64;
          const tx = roomRight
            ? cr.right + 32
            : (br && br.left > 64 ? br.left - 32 : this.width - 46);
          const ty = clamp(cr.top - 4, 66, this.height - 110);
          this.targetX = clamp(tx, 38, this.width - 38);
          this.targetY = ty;
          this.lookAt(cr.left, cr.top);

          if (!this.reducedMotion && Math.random() < 0.45) {
            this.particles.push({
              x: cr.left + (Math.random() - 0.5) * 6,
              y: cr.top + 4,
              vx: (Math.random() - 0.5) * 38,
              vy: -18 - Math.random() * 28,
              life: 0.55,
              maxLife: 0.55,
              r: 1.8 + Math.random() * 1.6,
              color: Math.random() < 0.45 ? '#ffd166' : this.accent
            });
          }
        }
      }
    }

    onComplete() {
      if (this.minimized || !this.isAtReply) return;
      this.setState('celebrating');
      this.spawnBurst(this.x, this.y, 14, '#ffd166');
      this.speak('Grounded & verified!', 2000);

      clearTimeout(this.returnTimer);
      this.returnTimer = setTimeout(() => {
        this.flyHome();
      }, 2200);
    }

    onErrorOrReset() {
      clearTimeout(this.returnTimer);
      this.flyHome();
    }

    onClickMascot() {
      global.SFX?.playBlip(880, 0.05);
      if (this.minimized) {
        this.toggleMinimize();
        return;
      }
      if (this.isAtReply) {
        this.triggerFlightHop(-16);
        this.speak('Writing your verified reply!', 1800);
        return;
      }
      this.triggerFlightHop(-32);
      this.spawnBurst(this.x, this.y, 12, '#ffd166');
      const phrase = FUN_PHRASES[Math.floor(Math.random() * FUN_PHRASES.length)];
      this.speak(phrase, 2400);
    }

    spawnBurst(x, y, count, color) {
      if (this.reducedMotion) return;
      for (let i = 0; i < count; i++) {
        if (this.particles.length >= 65) this.particles.shift();
        const a = (Math.PI * 2 * i) / count + Math.random() * 0.5;
        const spd = 28 + Math.random() * 68;
        this.particles.push({
          x,
          y,
          vx: Math.cos(a) * spd,
          vy: Math.sin(a) * spd - 16,
          life: 0.5 + Math.random() * 0.35,
          maxLife: 0.85,
          r: 1.4 + Math.random() * 1.8,
          color: color || this.accent
        });
      }
    }

    // ─── Main Animation Loop ───
    loop(now) {
      this.rafId = requestAnimationFrame((t) => this.loop(t));
      if (document.hidden) return;

      const rawDt = (now - this.lastTime) / 1000;
      this.lastTime = now;
      const dt = Math.min(rawDt, 0.05);
      this.elapsed += dt;

      this.update(dt, now);
      this.render();
    }

    update(dt, now) {
      // Smooth scale
      this.scale = lerp(this.scale, this.targetScale, 1 - Math.exp(-10 * dt));

      // Keep home perch updated on Reader when idle (e.g. input capsule grows vertically)
      if (this.pageType === 'reader' && !this.isAtReply && (this.state === 'idle' || this.state === 'watching')) {
        this.computeHomePerch();
        this.targetX = this.homeX;
        this.targetY = this.homeY;
      }

      // Spring-damper flight toward target
      const stiffness = this.state === 'writing_reply' ? 14 : 10;
      const damping = 7.5;
      const ax = (this.targetX - this.x) * stiffness * 16 - this.vx * damping;
      const ay = (this.targetY - this.y) * stiffness * 16 - this.vy * damping;
      this.vx += ax * dt;
      this.vy += ay * dt;
      this.x += this.vx * dt;
      this.y += this.vy * dt;

      const speed = Math.hypot(this.vx, this.vy);
      const isMoving = speed > 22 || dist(this.x, this.y, this.targetX, this.targetY) > 10;
      const activelyFlying = isMoving || this.elapsed < this.flightBoostUntil || this.state === 'flying' || this.state === 'celebrating' || this.state === 'listening';
      this.isPerched = !activelyFlying && this.state !== 'writing_reply';

      // Wing flap energy
      const targetFlap = activelyFlying ? 1 : (this.state === 'writing_reply' ? 0.55 : 0);
      this.flapEnergy = lerp(this.flapEnergy, targetFlap, 1 - Math.exp(-9 * dt));
      const flapSpeed = this.state === 'celebrating' ? 18 : (this.state === 'writing_reply' ? 14 : 15);
      this.flapPhase += dt * (3.2 + this.flapEnergy * flapSpeed);

      // Banking tilt proportional to horizontal velocity
      const targetTilt = clamp(this.vx * 0.0011, -0.34, 0.34);
      this.tilt = lerp(this.tilt, targetTilt, 1 - Math.exp(-10 * dt));

      // Privacy wing cover & writing wing sweep
      const targetCover = this.state === 'covering_eyes' ? 1 : 0;
      this.coverAmount = lerp(this.coverAmount, targetCover, 1 - Math.exp(-14 * dt));

      const targetWrite = this.state === 'writing_reply' ? 1 : 0;
      this.writeAmount = lerp(this.writeAmount, targetWrite, 1 - Math.exp(-12 * dt));
      this.writePulse = Math.max(0, this.writePulse - dt * 2.5);

      // Smooth gaze
      this.lookX = lerp(this.lookX, this.targetLookX, 1 - Math.exp(-12 * dt));
      this.lookY = lerp(this.lookY, this.targetLookY, 1 - Math.exp(-12 * dt));

      // Blinking
      if (this.elapsed >= this.nextBlinkAt) {
        this.blinkProgress += dt * 11;
        if (this.blinkProgress >= 2) {
          this.blinkProgress = 0;
          this.nextBlinkAt = this.elapsed + 2.5 + Math.random() * 3.5;
        }
      }

      // Speech fade
      const wantSpeech = now < this.speechUntil && this.speechText;
      this.speechAlpha = lerp(this.speechAlpha, wantSpeech ? 1 : 0, 1 - Math.exp(-10 * dt));

      // Update particles
      for (let i = this.particles.length - 1; i >= 0; i--) {
        const p = this.particles[i];
        p.x += p.vx * dt;
        p.y += p.vy * dt;
        p.vy += 26 * dt;
        p.life -= dt;
        if (p.life <= 0) this.particles.splice(i, 1);
      }

      // Update Verlet golden chain between monocle lug & right ear tuft (in world coords)
      const s = this.scale;
      const hoverBob = this.isPerched
        ? Math.sin(this.elapsed * 2.4) * 1.4
        : Math.sin(this.elapsed * 7.5) * 3.2;
      const cx = this.x;
      const cy = this.y + hoverBob;

      const cosT = Math.cos(this.tilt);
      const sinT = Math.sin(this.tilt);
      const toWorld = (lx, ly) => ({
        x: cx + (lx * cosT - ly * sinT) * s,
        y: cy + (lx * sinT + ly * cosT) * s
      });

      // Monocle outer-right lug & right ear tuft tip
      const lug = toWorld(18.5, -5.5);
      const ear = toWorld(15.5 + this.tuftPerk * 3, -23.5 - this.tuftPerk * 3);
      const windX = -this.vx * 1.4 + Math.sin(this.elapsed * 3.1) * 18;
      const windY = -this.vy * 0.6;
      this.chain.update(lug.x, lug.y, ear.x, ear.y, windX, windY, Math.max(dt, 0.008));

      // Sync accessible hit-area button
      if (this.hitBtn) {
        const box = 72 * s;
        this.hitBtn.style.width = `${box}px`;
        this.hitBtn.style.height = `${box}px`;
        this.hitBtn.style.transform = `translate3d(${Math.round(cx - box / 2)}px, ${Math.round(cy - box / 2)}px, 0)`;
      }
    }

    render() {
      const ctx = this.ctx;
      if (!ctx) return;

      ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
      ctx.clearRect(0, 0, this.width, this.height);

      // Draw particles behind/around owl
      for (let i = 0; i < this.particles.length; i++) {
        const p = this.particles[i];
        const a = clamp(p.life / p.maxLife, 0, 1);
        ctx.save();
        ctx.globalAlpha = a * 0.9;
        ctx.fillStyle = p.color;
        ctx.shadowColor = p.color;
        ctx.shadowBlur = 8;
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.r * a + 0.4, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      }

      const hoverBob = this.isPerched
        ? Math.sin(this.elapsed * 2.4) * 1.4
        : Math.sin(this.elapsed * 7.5) * 3.2;
      const cx = this.x;
      const cy = this.y + hoverBob;
      const s = this.scale * (this.minimized ? 0.68 : 1);

      ctx.save();
      ctx.translate(cx, cy);
      ctx.rotate(this.tilt);
      ctx.scale(s, s);

      this.drawOwlBody(ctx);

      ctx.restore();

      // Draw golden Verlet chain in world space so it flows naturally over the owl's right cheek
      if (!this.minimized) {
        this.chain.draw(ctx);
      }

      // Draw speech bubble if active
      if (this.speechAlpha > 0.03 && this.speechText) {
        this.drawSpeechBubble(ctx, cx, cy - 38 * s);
      }
    }

    drawOwlBody(ctx) {
      const flap = Math.sin(this.flapPhase) * this.flapEnergy;
      const breathe = this.isPerched ? Math.sin(this.elapsed * 2.4) * 0.025 : 0;

      // Ambient cluster aura
      ctx.save();
      const auraGrad = ctx.createRadialGradient(0, -2, 6, 0, -2, 42);
      auraGrad.addColorStop(0, this.accent + '24');
      auraGrad.addColorStop(1, 'rgba(0, 0, 0, 0)');
      ctx.fillStyle = auraGrad;
      ctx.beginPath();
      ctx.arc(0, -2, 42, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();

      // Tail feathers (behind body)
      ctx.save();
      ctx.fillStyle = '#0c0d14';
      ctx.strokeStyle = 'rgba(255,255,255,0.16)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(-7, 16);
      ctx.lineTo(-10, 26 + flap * 2);
      ctx.lineTo(0, 23 + flap * 2);
      ctx.lineTo(10, 26 + flap * 2);
      ctx.lineTo(7, 16);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();

      // Rear/Left & Right Wings when NOT covering eyes
      const openWingWeight = 1 - this.coverAmount;
      if (openWingWeight > 0.02) {
        this.drawWing(ctx, -1, flap, openWingWeight, 0);
        const writeSweep = this.writeAmount > 0.05
          ? Math.sin(this.elapsed * 20) * (0.45 + this.writePulse * 0.35) * this.writeAmount
          : 0;
        this.drawWing(ctx, 1, flap, openWingWeight, writeSweep);
      }

      // Main torso / head silhouette
      ctx.save();
      ctx.scale(1 + breathe, 1 - breathe);
      const bodyGrad = ctx.createLinearGradient(0, -26, 0, 22);
      bodyGrad.addColorStop(0, '#1e2130');
      bodyGrad.addColorStop(0.55, '#12141e');
      bodyGrad.addColorStop(1, '#090a10');

      ctx.fillStyle = bodyGrad;
      ctx.strokeStyle = this.hovering ? 'rgba(255,255,255,0.45)' : 'rgba(255,255,255,0.22)';
      ctx.lineWidth = 1.3;

      ctx.beginPath();
      ctx.moveTo(0, -22);
      ctx.bezierCurveTo(15, -22, 20, -10, 19, 4);
      ctx.bezierCurveTo(18, 16, 10, 21, 0, 21);
      ctx.bezierCurveTo(-10, 21, -18, 16, -19, 4);
      ctx.bezierCurveTo(-20, -10, -15, -22, 0, -22);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();

      // Ear tufts (plumicorns)
      const perk = this.tuftPerk * 3;
      this.drawEarTuft(ctx, -1, perk, flap);
      this.drawEarTuft(ctx, 1, perk, flap);

      // Soft belly plumage + chevrons
      ctx.fillStyle = 'rgba(220, 226, 242, 0.08)';
      ctx.beginPath();
      ctx.ellipse(0, 10, 11, 9, 0, 0, Math.PI * 2);
      ctx.fill();

      ctx.strokeStyle = 'rgba(230, 235, 248, 0.35)';
      ctx.lineWidth = 1.1;
      ctx.lineCap = 'round';
      for (let row = 0; row < 2; row++) {
        const yOff = 6 + row * 5;
        for (let col = -1; col <= 1; col++) {
          const xOff = col * 5.2;
          ctx.beginPath();
          ctx.moveTo(xOff - 2, yOff);
          ctx.lineTo(xOff, yOff + 2.2);
          ctx.lineTo(xOff + 2, yOff);
          ctx.stroke();
        }
      }

      // Facial discs
      ctx.fillStyle = 'rgba(240, 244, 255, 0.09)';
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.22)';
      ctx.lineWidth = 1;
      [-7.8, 7.8].forEach((ex) => {
        ctx.beginPath();
        ctx.arc(ex, -7, 8.2, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      });

      // Eyes
      const blinkClosed = this.blinkProgress <= 1 ? this.blinkProgress : 2 - this.blinkProgress;
      const eyeOpenScale = clamp(1 - blinkClosed * 0.92, 0.08, 1);
      this.drawEye(ctx, -7.8, -7, eyeOpenScale);
      this.drawEye(ctx, 7.8, -7, eyeOpenScale);

      // Golden Monocle on right eye (x = +7.8, y = -7)
      this.drawGoldenMonocle(ctx, 7.8, -7);

      // Golden-amber beak
      const beakGrad = ctx.createLinearGradient(0, -5, 0, 2);
      beakGrad.addColorStop(0, '#ffe394');
      beakGrad.addColorStop(1, '#c98a1e');
      ctx.fillStyle = beakGrad;
      ctx.beginPath();
      ctx.moveTo(-3.2, -4.5);
      ctx.lineTo(3.2, -4.5);
      ctx.lineTo(0, 1.8);
      ctx.closePath();
      ctx.fill();

      // Talons (gripping when perched, tucked in flight)
      const talonDrop = this.isPerched ? 0 : -3;
      ctx.strokeStyle = '#d4a13e';
      ctx.lineWidth = 1.6;
      ctx.lineCap = 'round';
      [-6.5, 6.5].forEach((tx) => {
        ctx.beginPath();
        ctx.moveTo(tx - 2.5, 20 + talonDrop);
        ctx.lineTo(tx - 3.2, 23 + talonDrop);
        ctx.moveTo(tx, 20 + talonDrop);
        ctx.lineTo(tx, 23.5 + talonDrop);
        ctx.moveTo(tx + 2.5, 20 + talonDrop);
        ctx.lineTo(tx + 3.2, 23 + talonDrop);
        ctx.stroke();
      });

      ctx.restore();

      // Privacy Shield: both wings sweep in FRONT of eyes when coverAmount > 0
      if (this.coverAmount > 0.02) {
        this.drawCoveringWings(ctx, this.coverAmount);
      }
    }

    drawEarTuft(ctx, dir, perk, flap) {
      ctx.save();
      ctx.fillStyle = '#181b28';
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.26)';
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.moveTo(dir * 7, -18);
      ctx.quadraticCurveTo(
        dir * (14 + perk * 0.5),
        -25 - perk + flap * 1.5,
        dir * (16 + perk),
        -24 - perk + flap * 2
      );
      ctx.quadraticCurveTo(dir * 16, -17, dir * 13, -14);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();
      ctx.restore();
    }

    drawEye(ctx, ex, ey, openScale) {
      ctx.save();
      ctx.translate(ex, ey);
      ctx.scale(1, openScale);

      // Dark socket
      ctx.fillStyle = '#05060a';
      ctx.beginPath();
      ctx.arc(0, 0, 5.8, 0, Math.PI * 2);
      ctx.fill();

      // Glowing iris
      const gx = this.lookX * 2.1;
      const gy = this.lookY * 1.8;
      ctx.fillStyle = this.hovering ? '#ffd166' : this.accent;
      ctx.beginPath();
      ctx.arc(gx, gy, 3.6, 0, Math.PI * 2);
      ctx.fill();

      // Pupil
      ctx.fillStyle = '#05060a';
      ctx.beginPath();
      ctx.arc(gx * 1.1, gy * 1.1, 1.9, 0, Math.PI * 2);
      ctx.fill();

      // Specular catchlight
      ctx.fillStyle = '#ffffff';
      ctx.beginPath();
      ctx.arc(gx - 1.1, gy - 1.2, 1.0, 0, Math.PI * 2);
      ctx.fill();

      ctx.restore();
    }

    drawGoldenMonocle(ctx, mx, my) {
      ctx.save();
      ctx.translate(mx, my);

      // Subtle glass lens sheen
      ctx.fillStyle = 'rgba(255, 232, 160, 0.08)';
      ctx.beginPath();
      ctx.arc(0, 0, 8.6, 0, Math.PI * 2);
      ctx.fill();

      // Diagonal lens glint
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.38)';
      ctx.lineWidth = 1.1;
      ctx.beginPath();
      ctx.moveTo(-4.5, -4.5);
      ctx.lineTo(-1.2, -1.2);
      ctx.stroke();

      // Brushed gold rim
      const goldGrad = ctx.createLinearGradient(-9, -9, 9, 9);
      goldGrad.addColorStop(0, '#fff3bf');
      goldGrad.addColorStop(0.45, '#ffd166');
      goldGrad.addColorStop(1, '#b88318');
      ctx.strokeStyle = goldGrad;
      ctx.lineWidth = 2.0;
      ctx.beginPath();
      ctx.arc(0, 0, 8.8, 0, Math.PI * 2);
      ctx.stroke();

      // Outer lug clasp where golden chain attaches
      ctx.fillStyle = '#ffd166';
      ctx.beginPath();
      ctx.arc(10.4, 1.5, 2.0, 0, Math.PI * 2);
      ctx.fill();

      ctx.restore();
    }

    drawWing(ctx, dir, flap, alpha, writeSweep) {
      ctx.save();
      ctx.globalAlpha = alpha;
      const shoulderX = dir * 16;
      const shoulderY = -4;
      ctx.translate(shoulderX, shoulderY);

      const baseAngle = dir * (0.18 + flap * 0.85) + writeSweep;
      ctx.rotate(baseAngle);

      const wingGrad = ctx.createLinearGradient(0, 0, dir * 18, 20);
      wingGrad.addColorStop(0, '#1e2232');
      wingGrad.addColorStop(1, '#0b0d14');
      ctx.fillStyle = wingGrad;
      ctx.strokeStyle = this.writeAmount > 0.2 && dir === 1 ? this.accent : 'rgba(255, 255, 255, 0.22)';
      ctx.lineWidth = 1.2;

      ctx.beginPath();
      ctx.moveTo(0, -4);
      ctx.quadraticCurveTo(dir * 16, 2, dir * 14, 17);
      ctx.quadraticCurveTo(dir * 6, 21, dir * 1, 14);
      ctx.closePath();
      ctx.fill();
      ctx.stroke();

      // Writing quill-spark on primary wingtip when writing reply
      if (this.writeAmount > 0.25 && dir === 1) {
        ctx.fillStyle = '#ffd166';
        ctx.shadowColor = this.accent;
        ctx.shadowBlur = 10;
        ctx.beginPath();
        ctx.arc(dir * 14, 17, 2.2, 0, Math.PI * 2);
        ctx.fill();
      }

      ctx.restore();
    }

    drawCoveringWings(ctx, amount) {
      [-1, 1].forEach((dir) => {
        ctx.save();
        // Interpolate from side shoulder up across the eyes
        const sx = lerp(dir * 17, dir * 11, amount);
        const sy = lerp(-2, -6.5, amount);
        ctx.translate(sx, sy);
        ctx.rotate(dir * lerp(0.15, -1.25, amount));

        const g = ctx.createLinearGradient(0, -6, 0, 14);
        g.addColorStop(0, '#232738');
        g.addColorStop(1, '#0d0f17');
        ctx.fillStyle = g;
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.28)';
        ctx.lineWidth = 1.25;

        ctx.beginPath();
        ctx.moveTo(0, -5);
        ctx.quadraticCurveTo(dir * 15, -2, dir * 13, 14);
        ctx.quadraticCurveTo(dir * 4, 18, -dir * 2, 10);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();

        // Subtle feather lines
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.14)';
        ctx.lineWidth = 0.9;
        ctx.beginPath();
        ctx.moveTo(dir * 3, 2);
        ctx.lineTo(dir * 10, 9);
        ctx.moveTo(dir * 2, 6);
        ctx.lineTo(dir * 8, 12);
        ctx.stroke();
        ctx.restore();
      });
    }

    drawSpeechBubble(ctx, bx, by) {
      ctx.save();
      ctx.globalAlpha = this.speechAlpha;
      ctx.font = '500 11px "JetBrains Mono", monospace';
      const textW = ctx.measureText(this.speechText).width;
      const padX = 10;
      const w = textW + padX * 2;
      const h = 24;
      const rx = clamp(bx - w / 2, 10, this.width - w - 10);
      const ry = clamp(by - h, 10, this.height - h - 10);

      // Glass pill
      ctx.fillStyle = 'rgba(12, 13, 20, 0.9)';
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.22)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      if (ctx.roundRect) {
        ctx.roundRect(rx, ry, w, h, 8);
      } else {
        ctx.rect(rx, ry, w, h);
      }
      ctx.fill();
      ctx.stroke();

      ctx.fillStyle = '#f5f5f7';
      ctx.textBaseline = 'middle';
      ctx.fillText(this.speechText, rx + padX, ry + h / 2 + 0.5);
      ctx.restore();
    }
  }

  global.VerboseMascot = new VerboseOwlMascot();
})(window);
