<?php
require_once __DIR__ . '/../src/AuthService.php';
$currentUser = AuthService::getCurrentUser();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="Ask your Ethiopian Grade 8 textbooks anything. Get clear answers with the page and passage they came from.">
  <meta name="theme-color" content="#090909">
  <title>Verbose AI — Your textbook, understood</title>
  <link rel="icon" type="image/svg+xml" href="/img/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/style.css">
  <style>
    :root{--ink:#090909;--paper:#f5f4f0;--muted:#aaa9a4;--line:rgba(255,255,255,.14);--yellow:#f2cc52;--orange:#e88842;--font-sans:'DM Sans',Arial,sans-serif;--font-display:'Manrope','DM Sans',sans-serif}
    html{background:var(--ink);scroll-behavior:smooth;scroll-padding-top:84px}
    body{display:block;width:100%;height:auto;min-height:100vh;overflow-x:hidden;overflow-y:auto;background:var(--ink);color:var(--paper);font-family:var(--font-sans);-webkit-font-smoothing:antialiased}
    *,*::before,*::after{box-sizing:border-box}
    a{color:inherit}
    .study-page{position:relative;isolation:isolate;overflow:hidden;background:radial-gradient(ellipse at 50% 0%,rgba(232,136,66,.13),transparent 34rem),var(--ink)}
    .study-page:before{position:absolute;z-index:-1;inset:0 0 auto;height:100vh;content:"";pointer-events:none;background:linear-gradient(115deg,transparent 46%,rgba(242,204,82,.035) 80%,rgba(232,136,66,.065));}
    .site-nav{position:sticky;z-index:20;top:0;display:flex;align-items:center;justify-content:space-between;max-width:1240px;margin:0 auto;padding:18px 28px;background:rgba(9,9,9,.76);backdrop-filter:blur(18px);border:0;border-bottom:1px solid rgba(255,255,255,.09)}
    .brand-link{display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:var(--paper)}.brand-logo{width:32px;height:32px;filter:grayscale(1)}.brand-title{font:700 1rem var(--font-display);letter-spacing:-.04em}.nav-actions{display:flex;align-items:center;gap:16px}.nav-item{font-size:.9rem;color:#deddd8;text-decoration:none;transition:color .2s}.nav-item:hover{color:var(--yellow)}
    .btn-nav-solid,.btn-primary{display:inline-flex;align-items:center;justify-content:center;gap:10px;border:1px solid var(--yellow);border-radius:999px;padding:11px 18px;background:var(--yellow);color:#111;text-decoration:none;font-size:.9rem;font-weight:700;transition:transform .2s,background .2s}.btn-nav-solid:hover,.btn-primary:hover{transform:translateY(-2px);background:#ffdc68}
    .hero{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(300px,.8fr);align-items:center;gap:clamp(40px,8vw,110px);max-width:1180px;min-height:700px;margin:0 auto;padding:92px 28px 100px}.hero-copy{position:relative;z-index:2}.eyebrow{display:inline-flex;align-items:center;gap:9px;margin:0 0 24px;color:var(--yellow);font-size:.76rem;font-weight:700;letter-spacing:.11em;text-transform:uppercase}.eyebrow:before{width:20px;height:1px;background:var(--yellow);content:""}.hero h1{max-width:720px;margin:0 0 0 -15px;padding:14px 15px;border:1px solid rgba(255,255,255,.13);border-radius:20px;background:linear-gradient(135deg,rgba(255,255,255,.1),rgba(255,255,255,.025));box-shadow:inset 0 1px rgba(255,255,255,.16);backdrop-filter:blur(14px);font:700 clamp(3.1rem,7vw,6.8rem)/.99 var(--font-display);letter-spacing:-.075em;text-wrap:balance}.hero h1 .highlight{color:var(--yellow);white-space:nowrap}.hero-lead{max-width:520px;margin:25px 0 30px;color:#c4c2bc;font-size:1.07rem;line-height:1.7}.hero-glass{max-width:590px;padding:8px;border:1px solid rgba(255,255,255,.2);border-radius:20px;background:linear-gradient(135deg,rgba(255,255,255,.13),rgba(255,255,255,.035));box-shadow:0 24px 60px rgba(0,0,0,.38),inset 0 1px rgba(255,255,255,.2);backdrop-filter:blur(16px) saturate(120%)}.question-entry{display:flex;align-items:center;gap:12px;min-height:66px;padding:7px 8px 7px 16px;border-radius:14px;background:rgba(9,9,9,.74);backdrop-filter:blur(20px)}.question-entry input{flex:1;min-width:0;border:0;outline:0;background:transparent;color:var(--paper);font:500 .95rem var(--font-sans)}.question-entry input::placeholder{color:#8d8b86}.camera-button{display:grid;flex:none;width:44px;height:44px;place-items:center;border:1px solid rgba(255,255,255,.18);border-radius:12px;background:rgba(255,255,255,.09);color:var(--paper);cursor:pointer;transition:background .2s}.camera-button:hover{background:rgba(255,255,255,.17)}.camera-button svg{width:19px;height:19px}.hero-actions{display:flex;align-items:center;gap:18px;margin-top:19px}.hero-note{color:#aaa9a4;font-size:.84rem}.hero-note strong{color:var(--paper);font-weight:600}
    .hero-art{position:relative;display:grid;place-items:center;min-height:440px}.verby-placeholder{position:relative;display:grid;width:min(100%,370px);aspect-ratio:1/1.12;place-items:center;border:1px dashed rgba(242,204,82,.54);border-radius:48% 48% 42% 42%;background:linear-gradient(155deg,rgba(255,255,255,.09),rgba(255,255,255,.015));box-shadow:inset 0 0 70px rgba(255,255,255,.035),0 30px 110px rgba(232,136,66,.07);backdrop-filter:blur(5px)}.verby-placeholder:before,.verby-placeholder:after{position:absolute;top:27%;width:74px;height:74px;border:1px solid rgba(242,204,82,.25);border-radius:50%;content:""}.verby-placeholder:before{left:18%}.verby-placeholder:after{right:18%}.placeholder-label{position:relative;z-index:1;max-width:160px;text-align:center;color:#d1cfc8;font-size:.82rem;line-height:1.6}.placeholder-label strong{display:block;margin-bottom:8px;color:var(--yellow);font:700 1rem var(--font-display)}.hero-art-caption{position:absolute;right:0;bottom:5%;left:0;text-align:center;color:#85837e;font-size:.78rem;letter-spacing:.03em}.float-note{position:absolute;right:-12px;top:22%;padding:12px 15px;border:1px solid rgba(255,255,255,.15);border-radius:12px;background:rgba(24,24,23,.7);box-shadow:0 12px 40px rgba(0,0,0,.26);backdrop-filter:blur(14px);color:#deddd8;font-size:.78rem}.float-note span{color:var(--yellow)}
    .section{max-width:1120px;margin:0 auto;padding:100px 28px}.section-heading{max-width:680px;margin-bottom:40px}.section-kicker{margin:0 0 14px;color:var(--yellow);font-size:.76rem;font-weight:700;letter-spacing:.13em;text-transform:uppercase}.section h2{margin:0;font:700 clamp(2rem,4vw,3.6rem)/1.08 var(--font-display);letter-spacing:-.06em;text-wrap:balance}.section-intro{max-width:600px;margin:16px 0 0;color:#aaa9a4;font-size:1rem;line-height:1.7}
    .example-layout{display:grid;grid-template-columns:.75fr 1fr;gap:24px;align-items:stretch}.example-book{display:flex;flex-direction:column;justify-content:space-between;min-height:300px;padding:28px;border-radius:18px;background:linear-gradient(150deg,rgba(242,204,82,.16),rgba(255,255,255,.035) 62%);border:1px solid rgba(242,204,82,.24)}.book-meta{color:#c8c5bd;font-size:.78rem}.book-cover-title{max-width:240px;margin:50px 0 0;font:700 2rem/1.1 var(--font-display);letter-spacing:-.05em}.book-page-mark{align-self:flex-start;margin-top:20px;padding:8px 11px;border-radius:999px;background:rgba(9,9,9,.55);color:var(--yellow);font-size:.78rem;font-weight:600}.conversation{display:flex;flex-direction:column;gap:14px;padding:4px 0}.question-bubble{align-self:flex-end;max-width:90%;padding:16px 18px;border:1px solid rgba(255,255,255,.12);border-radius:18px 18px 4px 18px;background:rgba(255,255,255,.075);color:#f4f2ed;line-height:1.6}.answer-copy{padding:2px 0;color:#c8c6bf;font-size:.96rem;line-height:1.8}.answer-copy strong{color:#fff}.citation{display:inline-flex;align-items:center;gap:7px;margin-top:8px;padding:9px 12px;border:1px solid rgba(242,204,82,.28);border-radius:10px;color:var(--yellow);font-size:.8rem;text-decoration:none;transition:background .2s}.citation:hover{background:rgba(242,204,82,.1)}.citation svg{width:15px;height:15px}
    .feature-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:28px}.feature{padding:25px 0;border-top:1px solid var(--line);transition:transform .35s}.feature:hover{transform:translateY(-5px)}.feature-mark{display:grid;width:43px;height:43px;place-items:center;margin-bottom:25px;border:1px solid rgba(242,204,82,.3);border-radius:14px;color:var(--yellow)}.feature-mark svg{width:20px;height:20px}.feature h3{margin:0 0 10px;font:700 1.25rem var(--font-display);letter-spacing:-.035em}.feature p{max-width:290px;margin:0;color:#aaa9a4;font-size:.92rem;line-height:1.7}
    .steps{display:grid;grid-template-columns:repeat(3,1fr);gap:0;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}.step{position:relative;padding:25px 28px 28px 0}.step+.step{padding-left:28px;border-left:1px solid var(--line)}.step-label{display:block;margin-bottom:40px;color:var(--yellow);font:700 .77rem var(--font-display);letter-spacing:.1em;text-transform:uppercase}.step h3{margin:0 0 9px;font:700 1.2rem var(--font-display)}.step p{max-width:260px;margin:0;color:#aaa9a4;font-size:.9rem;line-height:1.7}
    .pricing-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}.price-option{padding:29px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}.price-option.premium{padding-right:24px;padding-left:24px;border:1px solid rgba(242,204,82,.26);border-radius:18px;background:linear-gradient(140deg,rgba(242,204,82,.09),rgba(255,255,255,.025) 70%)}.price-title{margin:0 0 8px;font:700 1.25rem var(--font-display)}.price-description{margin:0;color:#aaa9a4;font-size:.9rem;line-height:1.6}.price-amount{display:flex;align-items:baseline;gap:8px;margin:24px 0}.price-amount strong{font:700 2.7rem var(--font-display);letter-spacing:-.06em}.price-amount span{color:#aaa9a4;font-size:.9rem}.price-option .btn-primary{margin-top:14px}.telebirr-note{margin-top:14px;color:#b5b3ad;font-size:.8rem}.telebirr-note strong{color:var(--yellow)}
    .faq-list{border-top:1px solid var(--line)}.faq-item{border-bottom:1px solid var(--line)}.faq-item summary{display:flex;align-items:center;justify-content:space-between;gap:20px;padding:21px 0;list-style:none;cursor:pointer;font:600 1rem var(--font-display)}.faq-item summary::-webkit-details-marker{display:none}.faq-item summary:after{content:"+";color:var(--yellow);font-size:1.3rem;transition:transform .2s}.faq-item[open] summary:after{transform:rotate(45deg)}.faq-item p{max-width:720px;margin:0;padding:0 0 20px;color:#aaa9a4;font-size:.92rem;line-height:1.7}
    .site-footer{display:flex;align-items:center;justify-content:space-between;gap:20px;max-width:1120px;margin:0 auto;padding:26px 28px 38px;border-top:1px solid var(--line);color:#aaa9a4;font-size:.82rem}.footer-links{display:flex;gap:20px}.footer-links a{text-decoration:none}.footer-links a:hover{color:var(--yellow)}.footer-brand{display:flex;align-items:center;gap:9px;color:#e8e6e0;font-weight:600}.footer-brand img{width:24px;height:24px;filter:grayscale(1)}
    .reveal{opacity:0;transform:translateY(24px);transition:opacity .7s ease,transform .7s cubic-bezier(.2,.7,.2,1)}.reveal.is-visible{opacity:1;transform:translateY(0)}.reveal-delay-1{transition-delay:.1s}.reveal-delay-2{transition-delay:.2s}.invert-on-hover{transition:color .2s}.invert-on-hover:hover{color:var(--ink);background:var(--paper);mix-blend-mode:screen}.cursor-orbit{position:fixed;z-index:100;top:0;left:0;width:18px;height:18px;border:1px solid rgba(242,204,82,.8);border-radius:50%;pointer-events:none;transform:translate(-50%,-50%);opacity:0;transition:width .2s,height .2s,opacity .2s;mix-blend-mode:difference}.cursor-orbit.is-active{opacity:.85}.cursor-orbit.is-hovering{width:34px;height:34px;background:rgba(242,204,82,.13)}
    @media(max-width:800px){.hero{grid-template-columns:1fr;gap:30px;min-height:auto;padding-top:76px;padding-bottom:64px}.hero-copy{max-width:670px}.hero-art{min-height:340px}.verby-placeholder{width:min(72%,300px)}.float-note{right:4%;top:12%}.example-layout{grid-template-columns:1fr}.example-book{min-height:220px}.book-cover-title{margin-top:32px}.section{padding-top:76px;padding-bottom:76px}}
    @media(max-width:600px){.site-nav{padding:14px 18px}.brand-logo{width:29px;height:29px}.nav-actions{gap:14px}.nav-item{font-size:.84rem}.btn-nav-solid{padding:10px 14px;font-size:.82rem}.hero{gap:26px;padding:66px 20px 48px}.hero h1{font-size:clamp(3rem,14vw,4.6rem)}.hero-lead{font-size:.98rem}.question-entry{min-height:62px;padding-left:13px}.question-entry input{font-size:.88rem}.camera-button{width:42px;height:42px}.hero-actions{align-items:flex-start;flex-direction:column;gap:12px}.hero-art{min-height:315px}.verby-placeholder{width:min(78%,270px)}.section{padding:66px 20px}.section-heading{margin-bottom:30px}.feature-grid,.steps,.pricing-grid{grid-template-columns:1fr}.feature-grid{gap:4px}.feature{padding:22px 0}.feature-mark{margin-bottom:17px}.step,.step+.step{padding:22px 0;border-left:0}.step-label{margin-bottom:19px}.step+.step{border-top:1px solid var(--line)}.price-option.premium{padding:22px 18px}.site-footer{align-items:flex-start;flex-direction:column;padding:23px 20px 32px}.footer-links{gap:18px}.cursor-orbit{display:none}}
    @media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}.reveal{opacity:1;transform:none}.cursor-orbit{display:none}}
  </style>
</head>
<body>
  <div class="study-page">
    <header class="site-nav">
      <a class="brand-link" href="/" aria-label="Verbose AI home"><img class="brand-logo" src="/img/logo.svg" alt=""><span class="brand-title">Verbose AI</span></a>
      <div class="nav-actions">
        <a class="nav-item invert-on-hover" href="/login">Sign in</a>
        <a class="btn-nav-solid" href="<?= $currentUser ? '/app' : '/login' ?>"><?= $currentUser ? 'Open app' : 'Get started' ?></a>
      </div>
    </header>

    <main>
      <section class="hero" aria-labelledby="hero-title">
        <div class="hero-copy">
          <p class="eyebrow">Made for Ethiopian students · Grade 8</p>
          <h1 id="hero-title">Ask your textbook <span class="highlight">anything.</span></h1>
          <p class="hero-lead">Get clear explanations from the books you study—with the exact page, so you can check the answer for yourself.</p>
          <div class="hero-glass">
            <form class="question-entry" action="/app" method="get">
              <label class="sr-only" for="hero-question">Ask a textbook question</label>
              <input id="hero-question" name="prompt" type="text" placeholder="Ask your Grade 8 book a question…" autocomplete="off">
              <label class="camera-button" for="hero-photo" aria-label="Choose a photo of a question">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7.5h3l1.5-2h7l1.5 2h3A1.5 1.5 0 0 1 21.5 9v9a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 18V9A1.5 1.5 0 0 1 4 7.5Z"/><circle cx="12" cy="13" r="3.5"/></svg>
              </label>
              <input class="sr-only" id="hero-photo" type="file" accept="image/*" capture="environment" aria-label="Choose a photo of a question">
            </form>
          </div>
          <div class="hero-actions"><a class="btn-primary" href="<?= $currentUser ? '/app' : '/login' ?>">Start free <span aria-hidden="true">↗</span></a><span class="hero-note"><strong>Free to start.</strong> No card needed.</span></div>
        </div>
        <div class="hero-art" aria-label="Verby the owl illustration placeholder">
          <div class="verby-placeholder"><div class="placeholder-label"><strong>Verby goes here</strong>Owl mascot illustration placeholder</div></div>
          <div class="float-note">Answers with <span>page references</span></div>
          <p class="hero-art-caption">Your curious study companion</p>
        </div>
      </section>

      <section class="section" aria-labelledby="example-title">
        <div class="section-heading reveal"><p class="section-kicker">A real answer, grounded in your book</p><h2 id="example-title">Not just an answer.<br>Show me where.</h2></div>
        <div class="example-layout reveal reveal-delay-1">
          <div class="example-book"><span class="book-meta">GRADE 8 · BIOLOGY</span><h3 class="book-cover-title">The living world, explained.</h3><span class="book-page-mark">Textbook · Page 42</span></div>
          <div class="conversation"><div class="question-bubble">What do plants need to make their own food?</div><div class="answer-copy"><strong>Plants make food through photosynthesis.</strong> They use sunlight, water, and carbon dioxide to produce glucose. Chlorophyll in their leaves captures the light energy needed for this process.<br><a class="citation" href="/app" aria-label="Open the reader at Biology page 42"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3.5h7l4 4V21H7a2 2 0 0 1-2-2V5.5a2 2 0 0 1 2-2Z"/><path d="M14 3.5V8h4M8.5 12h7M8.5 15.5h7"/></svg>Biology · Page 42 <span aria-hidden="true">↗</span></a></div></div>
        </div>
      </section>

      <section class="section" aria-labelledby="features-title">
        <div class="section-heading reveal"><p class="section-kicker">A better way to study</p><h2 id="features-title">Your books, ready when you are.</h2></div>
        <div class="feature-grid">
          <article class="feature reveal"><span class="feature-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 5.5A2.5 2.5 0 0 1 5.5 3H11v17H5.5A2.5 2.5 0 0 0 3 22V5.5ZM21 5.5A2.5 2.5 0 0 0 18.5 3H13v17h5.5A2.5 2.5 0 0 1 21 22V5.5Z"/></svg></span><h3>Ask your book</h3><p>Ask a question in your own words. Get a clear explanation based on your textbook.</p></article>
          <article class="feature reveal reveal-delay-1"><span class="feature-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M9 11l2 2 4-4M12 3l2.2 1.5 2.7-.1 1.2 2.4 2.3 1.4-.6 2.7.6 2.7-2.3 1.4-1.2 2.4-2.7-.1L12 21l-2.2-1.5-2.7.1-1.2-2.4-2.3-1.4.6-2.7-.6-2.7 2.3-1.4 1.2-2.4 2.7.1L12 3Z"/></svg></span><h3>Quiz me</h3><p>Turn what you are learning into quick practice questions and check what you remember.</p></article>
          <article class="feature reveal reveal-delay-2"><span class="feature-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7.5h3l1.5-2h7l1.5 2h3A1.5 1.5 0 0 1 21.5 9v9a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 18V9A1.5 1.5 0 0 1 4 7.5Z"/><circle cx="12" cy="13" r="3.5"/></svg></span><h3>Snap a question</h3><p>Take a photo of a question that has you stuck. Get help finding your way through it.</p></article>
        </div>
      </section>

      <section class="section" aria-labelledby="steps-title">
        <div class="section-heading reveal"><p class="section-kicker">Three simple steps</p><h2 id="steps-title">From question to understanding.</h2></div>
        <div class="steps">
          <article class="step reveal"><span class="step-label">Pick a book</span><h3>Choose your textbook</h3><p>Start with the Grade 8 books you use in class.</p></article>
          <article class="step reveal reveal-delay-1"><span class="step-label">Ask</span><h3>Ask what you want to know</h3><p>Type a question or snap a photo of the exercise.</p></article>
          <article class="step reveal reveal-delay-2"><span class="step-label">Check the page</span><h3>Learn from the source</h3><p>Read the answer, then open the cited page in your book.</p></article>
        </div>
      </section>

      <section class="section" aria-labelledby="pricing-title">
        <div class="section-heading reveal"><p class="section-kicker">Straightforward plans</p><h2 id="pricing-title">Start free. Keep learning.</h2></div>
        <div class="pricing-grid">
          <article class="price-option reveal"><h3 class="price-title">Free</h3><p class="price-description">For everyday questions and getting started with your books.</p><div class="price-amount"><strong>0</strong><span>Birr, always</span></div><a class="btn-primary" href="<?= $currentUser ? '/app' : '/login' ?>">Start free <span aria-hidden="true">↗</span></a></article>
          <article class="price-option premium reveal reveal-delay-1"><h3 class="price-title">Premium</h3><p class="price-description">More room to ask, practice, and learn at your pace.</p><div class="price-amount"><strong>100</strong><span>Birr / week</span></div><a class="btn-primary" href="<?= $currentUser ? '/app' : '/login' ?>">Choose Premium <span aria-hidden="true">↗</span></a><p class="telebirr-note">Pay simply with <strong>Telebirr</strong>.</p></article>
        </div>
      </section>

      <section class="section" aria-labelledby="faq-title">
        <div class="section-heading reveal"><p class="section-kicker">Good to know</p><h2 id="faq-title">A few quick answers.</h2></div>
        <div class="faq-list reveal">
          <details class="faq-item"><summary>Which students is Verbose AI for?</summary><p>We are starting with Ethiopian students studying Grade 8 textbooks.</p></details>
          <details class="faq-item"><summary>Where do the answers come from?</summary><p>Answers are grounded in the selected textbook, with page references so you can check the source yourself.</p></details>
          <details class="faq-item"><summary>Can I ask with a photo?</summary><p>Yes. Use the camera button to choose or take a photo of a textbook question.</p></details>
          <details class="faq-item"><summary>How do I pay for Premium?</summary><p>Premium is 100 Birr per week, with payment through Telebirr.</p></details>
        </div>
      </section>
    </main>

    <footer class="site-footer"><a class="footer-brand" href="/"><img src="/img/logo.svg" alt=""><span>Verbose AI</span></a><div class="footer-links"><a href="/privacy">Privacy</a><a href="/terms">Terms</a></div><span>Made for curious minds.</span></footer>
  </div>
  <div class="cursor-orbit" aria-hidden="true"></div>
  <script>
    (() => {
      const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const revealItems = document.querySelectorAll('.reveal');
      if (reduceMotion || !('IntersectionObserver' in window)) revealItems.forEach(item => item.classList.add('is-visible'));
      else {
        const observer = new IntersectionObserver(entries => entries.forEach(entry => {
          if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target); }
        }), { threshold: 0.14, rootMargin: '0px 0px -36px 0px' });
        revealItems.forEach(item => observer.observe(item));
      }
      const cursor = document.querySelector('.cursor-orbit');
      if (cursor && window.matchMedia('(hover: hover) and (pointer: fine)').matches && !reduceMotion) {
        let x = 0, y = 0, targetX = 0, targetY = 0;
        window.addEventListener('pointermove', event => { targetX = event.clientX; targetY = event.clientY; cursor.classList.add('is-active'); }, { passive: true });
        const follow = () => { x += (targetX - x) * .24; y += (targetY - y) * .24; cursor.style.left = `${x}px`; cursor.style.top = `${y}px`; requestAnimationFrame(follow); };
        requestAnimationFrame(follow);
        document.querySelectorAll('a,button,summary,label').forEach(item => {
          item.addEventListener('pointerenter', () => cursor.classList.add('is-hovering'));
          item.addEventListener('pointerleave', () => cursor.classList.remove('is-hovering'));
        });
      }
    })();
  </script>
</body>
</html>
