<?php
/**
 * Verbose AI — AI Model & Book Q&A Landing Page
 * Antigravity Spatial Design with 3D WebGPU Engine (Vercel Labs vgpu)
 * Strictly grounded in real architecture: Neon pgvector, 3-Tier Cascade, Thinking Orbs.
 */

require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/Database.php';

$currentUser = AuthService::getCurrentUser();
$pdo = Database::getConnection();
$books = [];
$totalChunks = 0;
$embeddedChunks = 0;

if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, title, author, chunks_count FROM books WHERE is_active = true ORDER BY id ASC");
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($books as $b) {
            $totalChunks += intval($b['chunks_count'] ?? 0);
        }
        $cStmt = $pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NOT NULL");
        $embeddedChunks = intval($cStmt->fetchColumn() ?: 0);
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="description" content="Ask a question about a book in the library and get an answer with the passages it came from. For students, professionals and curious readers.">
  <meta name="strix-verification" content="strix-verify-b73d3c8de782ddebd77ba3d0bc5d1f18">
  <title>Verbose AI: ask a book, get the page</title>
  <link rel="canonical" href="https://verboseai.vercel.app/">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://verboseai.vercel.app/">
  <meta property="og:title" content="Verbose AI: ask a book, get the page">
  <meta property="og:description" content="Ask a question about a book in the library and get an answer with the passages it came from. For students, professionals and curious readers.">
  <meta property="og:site_name" content="Verbose AI">
  <meta property="og:image" content="https://verboseai.vercel.app/img/share.png">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:site" content="@verboseai">
  <meta name="google-site-verification" content="AbOBYNXisXp63l9nSAxLVfTJmx7gaJjawnQKn7TEd0E">
  <link rel="icon" type="image/svg+xml" href="/img/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;1,6..72,400&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/style.css">
  <link rel="stylesheet" href="/css/mascot.css">
  <style>
    :root {
      --cyan-glow: #00f0ff;
      --violet-glow: #9d4edd;
      --emerald-truth: #00ffaa;
      --amber-accent: #ffd166;
    }

    html, body {
      overflow-x: hidden;
      overflow-y: auto;
      height: auto;
      min-height: 100vh;
      background-color: #030305;
      color: #f5f5f7;
      scroll-behavior: smooth;
    }

    /* Fixed 3D WebGPU Background Canvas */
    .vgpu-bg-canvas {
      position: fixed;
      top: 0;
      left: 0;
      width: 100vw;
      height: 100vh;
      z-index: 1;
      pointer-events: none;
      display: block;
    }

    .page-wrap {
      position: relative;
      width: 100%;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      z-index: 2;
    }

    /* Glass Navigation */
    .site-nav {
      position: sticky;
      top: 0;
      z-index: 50;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 16px 40px;
      background: rgba(6, 6, 10, 0.72);
      backdrop-filter: blur(24px) saturate(190%);
      -webkit-backdrop-filter: blur(24px) saturate(190%);
      border-bottom: 1px solid rgba(255, 255, 255, 0.09);
    }
    .brand-link {
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #fff;
    }
    .brand-logo {
      width: 32px;
      height: 32px;
      filter: drop-shadow(0 0 10px rgba(0, 240, 255, 0.5));
    }
    .brand-title {
      font-family: var(--font-serif);
      font-size: 1.35rem;
      font-weight: 500;
      letter-spacing: -0.02em;
    }
    .nav-tag {
      font-family: var(--font-mono);
      font-size: 0.62rem;
      background: rgba(0, 240, 255, 0.1);
      border: 1px solid rgba(0, 240, 255, 0.3);
      color: var(--cyan-glow);
      padding: 2px 8px;
      border-radius: 12px;
      letter-spacing: 0.05em;
    }
    .nav-menu {
      display: flex;
      align-items: center;
      gap: 28px;
    }
    .nav-item {
      color: #9898a4;
      text-decoration: none;
      font-size: 0.86rem;
      font-weight: 500;
      transition: color 0.15s ease;
    }
    .nav-item:hover { color: #fff; }
    .nav-actions {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .btn-nav-outline {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid rgba(255, 255, 255, 0.18);
      color: #fff;
      padding: 8px 16px;
      border-radius: var(--radius-sm);
      font-size: 0.82rem;
      font-weight: 500;
      text-decoration: none;
      transition: all 0.15s ease;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .btn-nav-outline:hover {
      background: rgba(255, 255, 255, 0.12);
      border-color: rgba(255, 255, 255, 0.35);
      transform: translateY(-1px);
    }
    .btn-nav-solid {
      background: #ffffff;
      color: #000;
      padding: 8px 18px;
      border-radius: var(--radius-sm);
      font-size: 0.82rem;
      font-weight: 600;
      text-decoration: none;
      transition: all 0.15s ease;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      box-shadow: 0 4px 16px rgba(255, 255, 255, 0.2);
    }
    .btn-nav-solid:hover {
      opacity: 0.92;
      transform: translateY(-1px);
      box-shadow: 0 6px 20px rgba(255, 255, 255, 0.3);
    }

    /* Hero Section */
    .hero-wrap {
      min-height: 88vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 90px 24px 60px;
      text-align: center;
      position: relative;
    }
    .hero-badge {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      background: rgba(14, 14, 22, 0.85);
      backdrop-filter: blur(16px);
      border: 1px solid rgba(255, 255, 255, 0.16);
      padding: 6px 18px;
      border-radius: 30px;
      font-family: var(--font-mono);
      font-size: 0.74rem;
      color: var(--cyan-glow);
      margin-bottom: 26px;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.7);
    }
    .badge-dot {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: var(--cyan-glow);
      box-shadow: 0 0 10px var(--cyan-glow);
      animation: pulseDot 2s infinite ease-in-out;
    }
    @keyframes pulseDot {
      0%, 100% { opacity: 0.5; transform: scale(0.9); }
      50% { opacity: 1; transform: scale(1.15); }
    }
    .hero-heading {
      font-family: var(--font-serif);
      font-size: clamp(3rem, 7vw, 5.6rem);
      line-height: 1.05;
      font-weight: 400;
      letter-spacing: -0.035em;
      max-width: 980px;
      color: #ffffff;
      margin-bottom: 24px;
      text-shadow: 0 4px 40px rgba(0, 0, 0, 0.9);
    }
    .hero-heading em {
      font-style: italic;
      color: var(--cyan-glow);
      background: linear-gradient(135deg, #00f0ff 0%, #c084fc 50%, #ffd166 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    .hero-desc {
      font-size: clamp(1.05rem, 2vw, 1.25rem);
      color: #a8a8b4;
      max-width: 720px;
      line-height: 1.65;
      margin-bottom: 40px;
      font-weight: 400;
    }
    .hero-actions {
      display: flex;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
      justify-content: center;
      margin-bottom: 50px;
    }
    .btn-hero-primary {
      background: #ffffff;
      color: #000;
      padding: 14px 30px;
      border-radius: var(--radius-sm);
      font-size: 0.96rem;
      font-weight: 600;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
      box-shadow: 0 8px 32px rgba(255, 255, 255, 0.25);
    }
    .btn-hero-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 12px 40px rgba(255, 255, 255, 0.35);
    }
    .btn-hero-google {
      background: rgba(16, 16, 22, 0.88);
      backdrop-filter: blur(16px);
      border: 1px solid rgba(255, 255, 255, 0.2);
      color: #fff;
      padding: 14px 24px;
      border-radius: var(--radius-sm);
      font-size: 0.96rem;
      font-weight: 500;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      transition: all 0.2s ease;
    }
    .btn-hero-google:hover {
      background: rgba(24, 24, 34, 0.95);
      border-color: rgba(255, 255, 255, 0.35);
      transform: translateY(-2px);
    }
    .btn-hero-link {
      color: #888894;
      font-family: var(--font-mono);
      font-size: 0.8rem;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: color 0.15s ease;
    }
    .btn-hero-link:hover { color: #fff; }

    /* Model Hardware Spec Ribbon */
    .specs-strip {
      display: flex;
      align-items: center;
      gap: 28px;
      flex-wrap: wrap;
      justify-content: center;
      padding: 12px 28px;
      background: rgba(10, 10, 16, 0.7);
      backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: 40px;
      font-family: var(--font-mono);
      font-size: 0.74rem;
      color: #888896;
    }
    .spec-item {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .spec-highlight {
      color: #fff;
      font-weight: 600;
    }

    /* Container for Content Sections */
    .content-box {
      max-width: 1200px;
      margin: 0 auto;
      padding: 80px 24px;
      position: relative;
    }
    .section-head {
      text-align: center;
      margin-bottom: 54px;
    }
    .section-kicker {
      font-family: var(--font-mono);
      font-size: 0.72rem;
      color: var(--cyan-glow);
      text-transform: uppercase;
      letter-spacing: 0.12em;
      margin-bottom: 12px;
    }
    .section-h2 {
      font-family: var(--font-serif);
      font-size: clamp(2.2rem, 4.5vw, 3.2rem);
      font-weight: 400;
      letter-spacing: -0.025em;
      color: #fff;
    }
    .section-lead {
      font-size: 1.02rem;
      color: #9494a2;
      max-width: 640px;
      margin: 14px auto 0;
      line-height: 1.6;
    }

    /* KPI Cards */
    .kpi-row {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
      gap: 20px;
      margin-bottom: 60px;
    }
    .kpi-card {
      background: rgba(14, 14, 20, 0.75);
      backdrop-filter: blur(24px);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: var(--radius-md);
      padding: 30px 26px;
      display: flex;
      flex-direction: column;
      gap: 12px;
      transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .kpi-card:hover {
      border-color: rgba(0, 240, 255, 0.35);
      transform: translateY(-4px);
      box-shadow: 0 16px 48px rgba(0, 0, 0, 0.8), 0 0 24px rgba(0, 240, 255, 0.08);
    }
    .kpi-number {
      font-family: var(--font-serif);
      font-size: 3rem;
      color: #fff;
      line-height: 1;
      font-weight: 400;
    }
    .kpi-title {
      font-family: var(--font-mono);
      font-size: 0.75rem;
      color: var(--cyan-glow);
      text-transform: uppercase;
      letter-spacing: 0.06em;
    }
    .kpi-desc {
      font-size: 0.84rem;
      color: #8c8c9a;
      line-height: 1.55;
    }

    /* Live Interactive Model Playground */
    .playground-box {
      background: rgba(12, 12, 18, 0.85);
      backdrop-filter: blur(32px) saturate(180%);
      border: 1px solid rgba(255, 255, 255, 0.14);
      border-radius: var(--radius-lg);
      padding: 36px;
      box-shadow: 0 32px 80px rgba(0, 0, 0, 0.95);
      display: flex;
      flex-direction: column;
      gap: 24px;
    }
    .playground-toolbar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 16px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      padding-bottom: 20px;
    }
    .book-dropdown {
      background: #000;
      border: 1px solid rgba(255, 255, 255, 0.2);
      color: #fff;
      font-family: var(--font-sans);
      font-size: 0.86rem;
      padding: 8px 14px;
      border-radius: var(--radius-sm);
      outline: none;
      min-width: 290px;
    }
    .chip-list {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .chip-item {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid rgba(255, 255, 255, 0.12);
      color: #afafba;
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 0.75rem;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .chip-item:hover {
      background: rgba(255, 255, 255, 0.12);
      color: #fff;
      border-color: rgba(255, 255, 255, 0.3);
    }
    .query-row {
      display: flex;
      gap: 12px;
    }
    .query-field {
      flex: 1;
      background: #000;
      border: 1px solid rgba(255, 255, 255, 0.2);
      color: #fff;
      padding: 14px 18px;
      border-radius: var(--radius-sm);
      font-size: 0.92rem;
      outline: none;
      transition: border-color 0.15s ease;
    }
    .query-field:focus { border-color: var(--cyan-glow); }
    .btn-query-run {
      background: #ffffff;
      color: #000;
      border: none;
      border-radius: var(--radius-sm);
      padding: 0 24px;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: opacity 0.15s ease;
    }
    .btn-query-run:hover { opacity: 0.88; }
    .btn-query-run:disabled { opacity: 0.5; cursor: not-allowed; }

    /* Playground Output */
    .answer-panel {
      display: none;
      flex-direction: column;
      gap: 16px;
      background: rgba(0, 0, 0, 0.65);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: var(--radius-md);
      padding: 24px;
      animation: fadeIn 0.3s ease;
    }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
    .answer-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      padding-bottom: 12px;
      font-family: var(--font-mono);
      font-size: 0.72rem;
    }
    .verified-badge {
      color: var(--emerald-truth);
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .answer-body {
      font-family: var(--font-sans);
      font-size: 0.96rem;
      line-height: 1.7;
      color: #e2e2ec;
    }
    .sources-list {
      margin-top: 10px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .source-chunk {
      background: rgba(255, 255, 255, 0.03);
      border-left: 2px solid var(--cyan-glow);
      padding: 10px 14px;
      font-size: 0.78rem;
      color: #9aa;
      font-family: var(--font-mono);
      line-height: 1.5;
    }

    /* 3-Tier Waterfall Grid */
    .tiers-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
      gap: 28px;
    }
    .tier-card {
      background: rgba(14, 14, 20, 0.75);
      backdrop-filter: blur(24px);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: var(--radius-md);
      padding: 32px;
      display: flex;
      flex-direction: column;
      gap: 16px;
      transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .tier-card:hover {
      border-color: rgba(255, 255, 255, 0.3);
      transform: translateY(-6px);
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.85);
    }
    .tier-icon {
      width: 44px;
      height: 44px;
      border-radius: var(--radius-sm);
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid rgba(255, 255, 255, 0.12);
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--cyan-glow);
    }
    .tier-title {
      font-family: var(--font-serif);
      font-size: 1.45rem;
      font-weight: 400;
      color: #fff;
    }
    .tier-desc {
      font-size: 0.88rem;
      color: #8c8c9a;
      line-height: 1.6;
    }
    .tier-list {
      list-style: none;
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin-top: 8px;
    }
    .tier-list li {
      font-family: var(--font-mono);
      font-size: 0.76rem;
      color: #b0b0c2;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .tier-list li::before {
      content: '▹';
      color: var(--cyan-glow);
    }

    /* Footer */
    .page-footer {
      border-top: 1px solid rgba(255, 255, 255, 0.08);
      background: #040407;
      padding: 48px 40px 36px;
      position: relative;
      z-index: 10;
      display: flex;
      flex-direction: column;
      gap: 32px;
    }
    .footer-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 20px;
    }
    .footer-links {
      display: flex;
      gap: 24px;
      flex-wrap: wrap;
    }
    .footer-sub {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 12px;
      border-top: 1px solid rgba(255, 255, 255, 0.05);
      padding-top: 24px;
      font-family: var(--font-mono);
      font-size: 0.7rem;
      color: #60606a;
    }
  </style>
  <script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "EducationalApplication",
  "name": "Verbose AI",
  "applicationCategory": "EducationApplication",
  "applicationSubCategory": "Reference/Education",
  "description": "Ask a question about a book in the library and get an answer with the passages it came from. For students, professionals and curious readers.",
  "url": "https://verboseai.vercel.app/",
  "image": "https://verboseai.vercel.app/img/logo.svg",
  "author": {
    "@type": "Organization",
    "name": "Verbose AI",
    "url": "https://verboseai.vercel.app/"
  },
  "learningResourceType": ["Textbook", "Study Guide", "Q&A"],
  "subjectArea": ["English", "Civics", "Biology", "Physics", "Chemistry", "Mathematics"],
  "offers": {
    "@type": "Offer",
    "price": "0",
    "priceCurrency": "USD",
    "availability": "https://schema.org/InStock"
  },
  "featureList": [
    "RAG with verified textbook citations",
    "pgvector 768-dimensional semantic search",
    "3 AI model clusters: Light, Medium, Pro",
    "OCR photo analysis of textbook pages",
    "Inline citation markers mapped to source passages"
  ],
  "operatingSystem": "Web",
  "applicationSuite": "Verbose AI Reader Studio"
}
</script>
<style>
:root{--bg-page:#101826;--text-main:#eef1f6;--cyan-glow:#ffe45c;--violet-glow:#ffe45c;--emerald-truth:#ffe45c;--amber-accent:#ffe45c}
body{background:#101826!important;color:#eef1f6}
.hero-book{display:grid;grid-template-columns:1.2fr .8fr;gap:48px;align-items:center;text-align:left;max-width:1040px;margin:0 auto;padding:72px 24px}
.hero-book .hero-heading,.hero-book .hero-desc{text-align:left;margin-left:0;background:none;-webkit-text-fill-color:currentColor;color:#eef1f6}
.hero-book .hero-actions{justify-content:flex-start}
.btn-hero-primary,.btn-query-run,.btn-nav-solid{background:#ffe45c!important;color:#101826!important;box-shadow:none!important}
.playground-box,.site-nav{background:#162133!important;border-color:#26334a!important}
.page-art{background:#eef1f6;border-radius:4px 14px 14px 4px;padding:40px 30px;display:grid;gap:18px;transform:rotate(2deg)}
.page-art i{height:9px;background:#b8c1d1}.page-art i:nth-child(3n){width:78%}
.page-art .hl{background:#101826;box-shadow:0 0 0 7px #ffe45c;margin:0 8px}
.steps{max-width:640px;margin:24px auto;line-height:1.7;display:grid;gap:14px}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:2px solid #ffe45c;outline-offset:3px}
.page-art .hl{animation:mark .7s ease-out .4s both}.page-art .hl+.hl{animation-delay:1s}@keyframes mark{from{box-shadow:0 0 0 0 transparent;background:#b8c1d1}}
@media(prefers-reduced-motion:reduce){.page-art .hl{animation:none}}
@media(max-width:760px){.hero-book{grid-template-columns:1fr;padding:40px 20px}.page-art{display:none}.nav-menu{display:none}.query-row{flex-direction:column}.query-field,.btn-query-run,.book-dropdown,.btn-hero-primary,.btn-nav-solid,.btn-nav-outline,.chip-item{min-height:44px;font-size:16px}}
</style>
</head>
<body>

  <!-- Fullscreen 3D WebGPU Background Canvas (Powered by Vercel vgpu) -->
  

  <div class="page-wrap">
    <!-- Top Sticky Navigation -->
    <header class="site-nav">
      <a href="/" class="brand-link">
        <img src="/img/logo.svg" alt="Verbose AI" class="brand-logo">
        <span class="brand-title">Verbose AI</span>
        
      </a>

      <nav class="nav-menu"><a href="#playground" class="nav-item">Ask a book</a><a href="#how" class="nav-item">How it works</a></nav>

      <div class="nav-actions">
        
        <?php if ($currentUser): ?>
          <a href="/app" class="btn-nav-solid">Open Reader Studio &rarr;</a>
        <?php else: ?>
          <a href="/login" class="btn-nav-outline">Sign In</a>
          <a href="/auth/google" class="btn-nav-solid">
            <svg viewBox="0 0 24 24" width="14" height="14">
              <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
              <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.1-6.72-4.93H1.25v3.15C3.26 21.36 7.34 24 12 24z"/>
              <path fill="#FBBC05" d="M5.28 14.27c-.25-.72-.38-1.49-.38-2.27s.13-1.55.38-2.27V6.58H1.25C.45 8.18 0 10.03 0 12s.45 3.82 1.25 5.42l4.03-3.15z"/>
              <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.34 0 3.26 2.64 1.25 6.58l4.03 3.15c.95-2.83 3.6-4.98 6.72-4.98z"/>
            </svg>
            <span>Sign In with Google</span>
          </a>
        <?php endif; ?>
      </div>
    </header>

    <!-- Hero Section -->
<section class="hero-wrap hero-book">
  <div>
    <h1 class="hero-heading">Ask a book. See where the answer came from.</h1>
    <p class="hero-desc">Pick a book, ask in your own words, and read the passages behind the answer so you can check it yourself.</p>
    <div class="hero-actions"><a href="#playground" class="btn-hero-primary">Ask a question</a></div>
  </div>
  <div class="page-art" aria-hidden="true"><i></i><i></i><i></i><i class="hl"></i><i class="hl"></i><i></i><i></i><i></i></div>
</section>

<!-- Interactive Model Playground -->
    <section id="playground" class="content-box">
      <div class="section-head">
        
        <h2 class="section-h2">Ask a book</h2>
      </div>

      <div class="playground-box">
        <div class="playground-toolbar">
          <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 8px;">
              <label style="font-family: var(--font-mono); font-size: 0.72rem; color: #888894; text-transform: uppercase;">Volume:</label>
              <select id="playground-book" class="book-dropdown">
                <?php if (!empty($books)): ?>
                  <?php foreach ($books as $b): ?>
                    <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['title']) ?> (<?= $b['chunks_count'] ?> Chunks)</option>
                  <?php endforeach; ?>
                <?php else: ?>
                  <option value="demo">Marcus Aurelius — Meditations</option>
                <?php endif; ?>
              </select>
            </div>

            <div style="display: flex; align-items: center; gap: 8px;">
              <label style="font-family: var(--font-mono); font-size: 0.72rem; color: #888894; text-transform: uppercase;">Cluster:</label>
              <select id="playground-tier" class="book-dropdown" style="min-width: 170px;">
                <option value="medium" selected>Verbose Medium (5 pt)</option>
                <option value="pro">Verbose Pro (25 pt)</option>
                <option value="light">Verbose Light (1 pt)</option>
              </select>
            </div>
          </div>

          <div class="chip-list">
            <span class="chip-item" onclick="applySamplePrompt(this.textContent)">What are the core principles explained in this book?</span>
            <span class="chip-item" onclick="applySamplePrompt(this.textContent)">How does this volume describe problem solving?</span>
            <span class="chip-item" onclick="applySamplePrompt(this.textContent)">Summarize key definitions with citations.</span>
          </div>
        </div>

        <form id="playground-form" class="query-row" onsubmit="event.preventDefault(); submitPlaygroundQuery();">
          <input type="text" id="playground-query" class="query-field" placeholder="Your question about this book" required autocomplete="off">
          <button type="submit" id="btn-query-run" class="btn-query-run">
            <span>Ask</span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
          </button>
        </form>

        <div id="answer-panel" class="answer-panel">
          <div class="answer-top">
            <span class="verified-badge">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span>Answer with sources</span>
            </span>
            <span id="output-provider-badge" style="color: #a0a0b2;">Verbose Neural Engine</span>
          </div>
          <div id="output-content" class="answer-body"></div>
          <div id="output-citations" class="sources-list"></div>
        </div>
      </div>
    </section>

    <section id="how" class="content-box">
  <h2 class="section-h2">How it works</h2>
  <ol class="steps">
    <li><b>Choose a book</b> from the library.</li>
    <li><b>Ask your question</b> the way you would ask a person.</li>
    <li><b>Check the passages</b> shown under the answer. AI can be wrong, so the source is there to read.</li>
  </ol>
</section>

<!-- Footer -->
    <footer class="page-footer">
      <div class="footer-row">
        <div style="display: flex; align-items: center; gap: 12px;">
          <img src="/img/logo.svg" width="28" height="28" alt="Verbose AI">
          <span style="font-family: var(--font-serif); font-size: 1.2rem; color: #fff;">Verbose AI</span>
        </div>
        <div class="footer-links">
          <a href="/login" class="nav-item">Sign In</a>
          <a href="/app" class="nav-item">Reader Canvas</a>
          
          <a href="/mcp" class="nav-item">MCP Protocol</a>
          
        </div>
      </div>
      <div class="footer-sub"><span>&copy; <?= date('Y') ?> Verbose AI</span></div>
    </footer>
  </div>

  <script src="/js/sfx.js"></script>
  
  <script>
    function applySamplePrompt(text) {
      window.SFX?.playBlip(680, 0.04);
      const input = document.getElementById('playground-query');
      if (input) {
        input.value = text;
        input.focus();
      }
    }

    function submitPlaygroundQuery() {
      const input = document.getElementById('playground-query');
      const bookSelect = document.getElementById('playground-book');
      const tierSelect = document.getElementById('playground-tier');
      const btn = document.getElementById('btn-query-run');
      const panel = document.getElementById('answer-panel');
      const content = document.getElementById('output-content');
      const citations = document.getElementById('output-citations');
      const providerBadge = document.getElementById('output-provider-badge');

      const query = input?.value?.trim();
      const bookId = bookSelect?.value;
      const tier = tierSelect?.value || 'medium';
      if (!query) return;

      window.SFX?.playSend();
      window.app3DBackground?.setState('searching');

      btn.disabled = true;
      btn.innerHTML = '<span>Searching the book...</span>';
      panel.style.display = 'flex';
      content.innerHTML = `<span style="color:#00f0ff; font-family:var(--font-mono); font-size:0.85rem;">[Querying ${escapeHtml(tier.toUpperCase())} Cluster &amp; verifying pgvector truth...]</span>`;
      citations.innerHTML = '';

      fetch('/api.php?action=query', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ query, book_id: bookId, mode: 'ask', tier })
      })
      .then(res => res.json())
      .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<span>Ask</span>';
        window.SFX?.playReplyChime();
        window.app3DBackground?.setState('grounding');

        if (data.success || data.answer) {
          content.textContent = data.answer || 'Query completed.';
          if (providerBadge) providerBadge.textContent = data.provider || 'Verbose AI (Tier 1)';

          if (data.citations && data.citations.length > 0) {
            citations.innerHTML = '<div style="font-family:var(--font-mono); font-size:0.72rem; color:#888894; margin-bottom:4px;">Sources</div>';
            data.citations.forEach(c => {
              const div = document.createElement('div');
              div.className = 'source-chunk';
              div.innerHTML = `<strong>${escapeHtml(c.chapter_title || 'Section')} (Chunk #${c.chunk_index || 1})</strong> &mdash; <em>"${escapeHtml(c.chunk_text ? c.chunk_text.slice(0, 160) + '...' : '')}"</em>`;
              citations.appendChild(div);
            });
          }
        } else {
          content.textContent = data.error || 'Failed to retrieve grounded answer.';
        }
      })
      .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<span>Ask</span>';
        content.textContent = "Could not get an answer. Check your connection and try again.";
        citations.innerHTML = '';
      })
      .finally(() => {
        setTimeout(() => window.app3DBackground?.setState('idle'), 2500);
      });
    }

    function escapeHtml(str) {
      return (str || '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
      })[m]);
    }
  </script>
  <script src="/js/tracker.js"></script>
  <script src="/js/mascot.js"></script>
<div style="position:fixed;right:14px;bottom:8px;z-index:50;font:12px/1.4 system-ui,sans-serif;opacity:.75"><a href="/privacy" style="color:#9ca3af;margin-right:10px">Privacy</a><a href="/terms" style="color:#9ca3af">Terms</a></div>
</body>
</html>
