<?php
/**
 * Verbose AI — landing page
 */
require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/Database.php';

$currentUser = AuthService::getCurrentUser();
$pdo = Database::getConnection();
$books = [];

if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, title, author FROM books WHERE is_active = true ORDER BY id ASC");
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {}
}
$desc = 'A study helper for Grades 1–12 students: ask about textbook homework, work through the explanation, and check the passage. Useful for anyone learning from a book.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Verbose AI | Textbook Homework Help</title>
  <meta name="description" content="<?= $desc ?>">
  <meta name="strix-verification" content="strix-verify-b73d3c8de782ddebd77ba3d0bc5d1f18">
  <meta name="google-site-verification" content="AbOBYNXisXp63l9nSAxLVfTJmx7gaJjawnQKn7TEd0E">
  <link rel="canonical" href="https://verboseai.vercel.app/">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://verboseai.vercel.app/">
  <meta property="og:title" content="Verbose AI | Textbook Homework Help">
  <meta property="og:description" content="<?= $desc ?>">
  <meta property="og:site_name" content="Verbose AI">
  <meta property="og:image" content="https://verboseai.vercel.app/img/study-workspace.webp">
  <meta property="og:image:alt" content="An open science textbook with a leaf diagram on a dark blue desk.">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="icon" type="image/svg+xml" href="/img/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:ital,wght@0,400;0,700;1,400&family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&display=swap" rel="stylesheet">
  <script type="application/ld+json">
  {"@context":"https://schema.org","@type":"WebApplication","name":"Verbose AI","applicationCategory":"EducationalApplication","operatingSystem":"Web","url":"https://verboseai.vercel.app/","description":"A study helper for Grades 1–12 students and anyone learning from a book. Ask about textbook homework and check the passage behind the explanation.","offers":{"@type":"Offer","price":"0","priceCurrency":"ETB"}}
  </script>
  <style>
    :root{--paper:#070b16;--ink:#fff;--soft:#b4c0dc;--rule:rgba(91,140,255,.32);--margin:#5b8cff;--mark:#21438f;--white:#070b16;
      --display:'Bricolage Grotesque',system-ui,sans-serif;--body:'Atkinson Hyperlegible',system-ui,sans-serif;--line:32px;--gutter:clamp(20px,7vw,104px)}
    :root{color-scheme:dark}
    *{box-sizing:border-box;margin:0;padding:0}
    html{scroll-behavior:smooth}
    body{background:var(--paper);color:var(--ink);font:1.0625rem/var(--line) var(--body);overflow-x:hidden;position:relative}
    /* the red margin of an exercise book */
    body::before{content:"";position:absolute;top:0;bottom:0;left:calc(var(--gutter) - 14px);width:2px;background:var(--margin);opacity:.45;pointer-events:none}
    a{color:inherit;text-underline-offset:4px}
    :focus-visible{outline:3px solid var(--margin);outline-offset:3px}
    h1,h2,h3{font-family:var(--display);line-height:1.08;letter-spacing:-.02em}
    h1{font-size:clamp(2.6rem,6vw,4.75rem);font-weight:800}
    h2{font-size:clamp(1.9rem,3.6vw,2.8rem);font-weight:800;margin-bottom:var(--line)}
    h3{font-size:1.4rem;font-weight:600;margin-bottom:8px}
    .wrap{padding-left:var(--gutter);padding-right:clamp(20px,5vw,72px);max-width:1360px}
    header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding-top:20px;padding-bottom:20px}
    .brand{display:flex;align-items:center;gap:10px;font:800 1.35rem var(--display);text-decoration:none}
    .brand span.logo{width:38px;height:38px;border-radius:9px;background:var(--mark);display:grid;place-items:center}
    nav{display:flex;align-items:center;gap:22px;flex-wrap:wrap}
    .btn{display:inline-block;background:var(--ink);color:var(--white);border:2px solid var(--ink);border-radius:8px;padding:8px 20px;font:700 1rem/28px var(--body);text-decoration:none;cursor:pointer}
    .btn:hover{background:var(--soft);border-color:var(--soft)}
    .btn.ghost{background:transparent;color:var(--ink)}
    .btn.ghost:hover{background:var(--rule)}
    .btn:disabled{opacity:.6;cursor:wait}

    .hero-wrap{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:clamp(32px,5vw,72px);align-items:start;padding-top:48px;padding-bottom:96px}
    .hero-wrap p.lead{font-size:1.25rem;color:var(--soft);max-width:30em;margin:24px 0 var(--line)}
    .hl{background:linear-gradient(var(--mark),var(--mark)) no-repeat 0 85%/100% .7em;box-decoration-break:clone;-webkit-box-decoration-break:clone;color:var(--ink)}
    .actions{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}
    .hero-badge{display:inline-block;font-size:.95rem;color:var(--soft)}
    .study-visual{margin-top:32px;border:1px solid var(--rule);border-radius:10px;overflow:hidden}
    .study-visual img{display:block;width:100%;aspect-ratio:3/2;object-fit:cover}
    .study-visual figcaption{padding:10px 14px;color:var(--soft);font-size:.9rem;line-height:1.5;border-top:1px solid var(--rule)}

    .sheet{background:var(--white);border:2px solid var(--ink);border-radius:4px 18px 4px 4px;box-shadow:10px 10px 0 var(--rule);padding:clamp(18px,3vw,32px)}
    label{display:block;font-weight:700;font-size:.95rem}
    select,input[type=text]{width:100%;font:1rem var(--body);color:var(--ink);background:var(--white);border:2px solid var(--rule);border-radius:8px;padding:10px 12px;margin-top:4px}
    select:focus,input:focus{border-color:var(--ink)}
    .row{display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px}
    .ask{display:flex;gap:8px;align-items:flex-end}
    .ask label{flex:1;min-width:0}
    .ask .btn{height:48px}
    .chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
    .chip{font:.9rem/24px var(--body);color:var(--ink);background:transparent;border:1px solid var(--rule);border-radius:20px;padding:3px 12px;cursor:pointer}
    .chip:hover{background:var(--mark);border-color:var(--mark)}
    .result{margin-top:24px;border-top:2px dashed var(--rule);padding-top:16px;
      background-image:repeating-linear-gradient(transparent 0 31px,var(--rule) 31px 32px);background-position:0 16px}
    .result .who{font-size:.9rem;color:var(--margin);font-weight:700}
    #output-content{white-space:pre-wrap;overflow-wrap:anywhere}
    .source{margin-top:var(--line);font-size:.95rem}
    .source strong{display:block}
    .source mark{animation:sweep .9s ease-out both;background:linear-gradient(var(--mark),var(--mark)) no-repeat 0 80%/100% .75em;color:inherit}
    @keyframes sweep{from{background-size:0 .75em}}
    #answer-panel{display:none}
    .demo-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:16px}
    .demo-tools .who{font-size:.9rem;color:var(--margin);font-weight:700}
    .demo-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .demo-toggle{font:700 .9rem var(--body);color:var(--ink);background:transparent;border:1px solid var(--rule);border-radius:8px;padding:6px 12px;cursor:pointer}
    .demo-toggle:hover,.demo-toggle[aria-pressed="true"]{background:var(--rule)}
    .demo-toggle:active{transform:translateY(1px)}
    .demo-status{min-height:32px;color:var(--soft);font-size:.95rem}
    .demo-answer{margin-top:8px}
    .shelf{display:flex;align-items:stretch;gap:14px;overflow-x:auto;padding:4px 4px 16px;scroll-snap-type:x mandatory}
    .book{flex:0 0 min(180px,45vw);min-height:190px;display:flex;flex-direction:column;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 14px;background:var(--mark);color:var(--ink);font:inherit;text-align:left;border:0;border-left:8px solid var(--margin);border-radius:3px 10px 10px 3px;box-shadow:4px 4px 0 var(--rule);scroll-snap-align:start;overflow-wrap:anywhere;cursor:pointer;transition:transform .18s ease,box-shadow .18s ease}
    .book:hover{transform:translateY(-4px);box-shadow:6px 8px 0 var(--rule)}
    .book[aria-pressed="true"]{outline:2px solid var(--ink);outline-offset:3px}
    .book:nth-child(3n+2){background:var(--mark);border-left-color:var(--margin)}
    .book:nth-child(3n){background:var(--paper);border-left-color:var(--soft)}
    .book-title{font:700 1.05rem/1.3 var(--display)}
    .book-author{font-size:.9rem;color:var(--soft);line-height:1.4}
    .book-action{font-size:.85rem;color:var(--ink);text-decoration:underline;text-underline-offset:3px}
    .faq-list{max-width:900px;border-top:2px solid var(--ink)}
    .faq-list details{border-bottom:1px solid var(--rule);padding:16px 0}
    .faq-list summary{cursor:pointer;font-weight:700;list-style-position:inside}
    .faq-list details p{color:var(--soft);margin:12px 0 0 24px;max-width:55em}

    section{padding-top:64px;padding-bottom:64px}
    .steps{list-style:none;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:32px;counter-reset:s}
    .steps li{counter-increment:s;border-top:2px solid var(--ink);padding-top:16px;color:var(--soft)}
    .steps h3{color:var(--ink)}
    .steps h3::before{content:counter(s) ". ";color:var(--margin)}

    .tiers{border-top:2px solid var(--ink);max-width:900px}
    .tier-card{display:grid;grid-template-columns:220px 1fr;gap:16px;padding:20px 0;border-bottom:1px solid var(--rule)}
    .tier-card h3{margin:0}

    .plans{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;align-items:stretch;max-width:900px}
    .plan{border:2px solid var(--rule);border-radius:12px;padding:24px;background:var(--white);display:flex;flex-direction:column;gap:12px}
    .plan.pay{border-color:var(--margin);background:var(--mark)}
    .plan .price{font:800 2.4rem/1.1 var(--display)}
    .plan p{flex:1}
    .plan .btn{text-align:center}
    .plan.pay .btn{background:var(--ink);border-color:var(--ink);color:var(--white)}
    .note{margin-top:16px;color:var(--soft);font-size:.95rem;max-width:44em}

    footer{border-top:2px solid var(--ink);margin-top:64px;padding-top:28px;padding-bottom:110px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:16px}
    footer div{display:flex;gap:20px;flex-wrap:wrap}

    @media (max-width:900px){.hero-wrap,.steps,.plans{grid-template-columns:minmax(0,1fr)}}
    @media (max-width:560px){:root{--gutter:28px}.row{grid-template-columns:1fr}.ask{flex-direction:column;align-items:stretch}.tier-card{grid-template-columns:1fr;gap:4px}header nav{display:none}}
    @media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}.source mark{animation:none}.book{transition:none}.book:hover{transform:none}}
  </style>
</head>
<body>
  <header class="wrap">
    <a href="/" class="brand"><span class="logo"><img src="/img/logo.svg" width="30" height="30" alt=""></span>Verbose AI</a>
    <nav aria-label="Main">
      <a class="hide" href="#how">How it works</a>
      <?php if ($books): ?><a class="hide" href="#bookshelf">Books</a><?php endif; ?>
      <a class="hide" href="#plans">Prices</a>
      <a class="hide" href="#faq">FAQs</a>
      <?php if ($currentUser): ?>
        <a href="/app" class="btn">Open the app</a>
      <?php else: ?>
        <a href="/login">Sign in</a>
        <a href="/signup" class="btn">Create free account</a>
      <?php endif; ?>
    </nav>
  </header>

  <main>
    <div class="wrap hero-wrap">
      <div>
        <h1>Homework stuck? <span class="hl">Start with your textbook.</span></h1>
        <p class="lead">Ask about a tricky question, work through the explanation, and check the passage it came from. Built with Grades 1–12 students in mind, and useful for anyone learning from a book.</p>
        <div class="actions">
          <?php if ($currentUser): ?>
            <a href="/app" class="btn">Open the app</a>
          <?php else: ?>
            <a href="/signup" class="btn">Create free account</a>
            <a href="/login" class="btn ghost">Sign in</a>
          <?php endif; ?>
        </div>
        <span class="hero-badge">Free to create an account. No payment needed to start.</span>
        <figure class="study-visual">
          <img src="/img/study-workspace.webp" alt="An open science textbook with a leaf diagram and a passage underlined in blue." width="1248" height="832" loading="lazy" decoding="async">
          <figcaption>Find the passage. Understand the idea. Keep moving.</figcaption>
        </figure>
      </div>

      <div class="sheet" id="playground">
        <form id="playground-form" data-signed-in="<?= $currentUser ? '1' : '0' ?>">
          <div class="row">
            <label>Book
              <select id="playground-book">
                <?php if (!$books): ?><option value="">No particular book</option><?php endif; ?>
                <?php foreach ($books as $b): ?>
                  <option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Model
              <select id="playground-tier">
                <option value="light">Light</option>
                <option value="medium" selected>Medium</option>
                <option value="pro">Pro</option>
              </select>
            </label>
          </div>
          <div class="ask">
            <label>Your question
              <input type="text" id="playground-query" placeholder="What is photosynthesis?" required autocomplete="off">
            </label>
            <button type="submit" id="btn-query-run" class="btn"><?= $currentUser ? 'Ask' : 'Sign in to ask' ?></button>
          </div>
          <div class="chips">
            <button type="button" class="chip">Explain the main idea simply</button>
            <button type="button" class="chip">List the key definitions</button>
            <button type="button" class="chip">Give me 3 practice questions</button>
          </div>
        </form>

        <div class="demo-tools" id="demo-tools">
          <span class="who">Example</span>
          <div class="demo-actions">
            <button type="button" class="demo-toggle" id="demo-next">Next example</button>
            <button type="button" class="demo-toggle" id="demo-toggle" aria-pressed="false">Pause example</button>
            <button type="button" class="demo-toggle sound-toggle" id="sound-toggle" aria-pressed="false">Sound: off</button>
          </div>
        </div>
        <div class="result" id="example" aria-live="polite" aria-atomic="true">
          <p class="demo-status" id="demo-status">Example only — no question is sent.</p>
          <div id="demo-result" hidden>
            <p class="demo-answer" id="demo-answer"></p>
            <p class="source"><strong>Illustrative sample passage</strong><mark id="demo-passage"></mark></p>
          </div>
        </div>

        <div class="result" id="answer-panel" aria-live="polite">
          <div class="who" id="output-provider-badge">Answer</div>
          <div id="output-content"></div>
          <div id="output-citations"></div>
        </div>
      </div>
    </div>

    <?php if ($books): ?>
    <section class="wrap" id="bookshelf" aria-labelledby="bookshelf-title">
      <h2 id="bookshelf-title">On the book shelf</h2>
      <div class="shelf">
        <?php foreach ($books as $book): ?>
          <button type="button" class="book book-select" data-book-id="<?= htmlspecialchars((string)$book['id'], ENT_QUOTES, 'UTF-8') ?>" aria-pressed="false" aria-label="Ask a question about <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>">
            <span class="book-title"><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="book-author"><?= htmlspecialchars($book['author'] ?? 'Author not listed', ENT_QUOTES, 'UTF-8') ?></span>
            <span class="book-action">Choose this book</span>
          </button>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="wrap" id="how">
      <h2>How it works</h2>
      <ol class="steps">
        <li><h3>Pick your book</h3>Choose the textbook you are studying from.</li>
        <li><h3>Ask, or snap a page</h3>Type your question, or send a photo of the page you are stuck on.</li>
        <li><h3>Check, then quiz yourself</h3>Read the passages behind the answer. Then use Quiz Me to test what you remember.</li>
      </ol>
    </section>

    <section class="wrap">
      <h2>Choose how hard it thinks</h2>
      <div class="tiers">
        <div class="tier-card"><h3>Pro</h3><p>For the hard ones: long problems and questions that need careful reasoning.</p></div>
        <div class="tier-card"><h3>Medium</h3><p>The everyday choice for homework and revision.</p></div>
        <div class="tier-card"><h3>Light</h3><p>For quick definitions and short checks.</p></div>
      </div>
    </section>

    <section class="wrap" id="plans">
      <h2>Start free. Pay with Telebirr.</h2>
      <div class="plans">
        <div class="plan"><h3>Free account</h3><div class="price">0 Birr</div><p>1,000 answer credits to start.</p><p class="note"><strong>Here&apos;s the catch:</strong> 1,000 credits is a starting amount, not a daily one.</p><a href="/signup" class="btn ghost">Create free account</a></div>
        <div class="plan pay"><h3>Premium</h3><div class="price">100 Birr</div><p>One week of Premium and 10,000 answer credits.</p><a href="/app" class="btn">Upgrade in the app</a></div>
      </div>
      <p class="note">To upgrade, sign in, send the payment with Telebirr, then enter your transaction number or upload the receipt. AI can make mistakes, so check important answers in your book.</p>
    </section>

    <section class="wrap" id="faq">
      <h2>Questions, answered</h2>
      <div class="faq-list">
        <details><summary>Is it free?</summary><p>Yes. A free account starts with 1,000 answer credits. Credits are used as you get answers.</p></details>
        <details><summary>Which books can I use?</summary><p>The ones on the book shelf.</p></details>
        <details><summary>Can it be wrong?</summary><p>Yes. Check the passages shown with the answer, and your textbook.</p></details>
        <details><summary>How do I pay?</summary><p>Premium is 100 Birr for one week and 10,000 answer credits. Sign in, pay with Telebirr, then enter the transaction number or upload the receipt.</p></details>
        <details><summary>Do I need an account?</summary><p>Yes, it&apos;s free to create.</p></details>
      </div>
    </section>
  </main>

  <footer class="wrap">
    <span>&copy; <?= date('Y') ?> Verbose AI</span>
    <div><a href="/login">Sign in</a><a href="/privacy">Privacy</a><a href="/terms">Terms</a></div>
  </footer>

  <script src="/js/sfx.js"></script>
  <script>
  (function () {
    const $ = id => document.getElementById(id);
    const form = $('playground-form'), input = $('playground-query'), btn = $('btn-query-run');
    const panel = $('answer-panel'), out = $('output-content'), cites = $('output-citations'), who = $('output-provider-badge');
    const demoNext = $('demo-next');
    const soundToggle = $('sound-toggle');
    const bookSelect = $('playground-book');
    const soundPreference = localStorage.getItem('verbose_sfx');

    if (soundPreference !== 'true') window.SFX?.setEnabled(false);

    function updateSoundToggle() {
      const enabled = window.SFX?.enabled === true;
      soundToggle.textContent = enabled ? 'Sound: on' : 'Sound: off';
      soundToggle.setAttribute('aria-pressed', String(enabled));
    }

    updateSoundToggle();
    soundToggle.addEventListener('click', () => {
      window.SFX?.setEnabled(!window.SFX?.enabled);
      updateSoundToggle();
    });

    document.querySelectorAll('.chip').forEach(c => c.addEventListener('click', () => {
      window.SFX?.playBlip(540, 0.04);
      input.value = c.textContent; input.focus();
    }));

    function el(tag, cls, text) {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text) n.textContent = text;
      return n;
    }

    const demoStatus = $('demo-status');
    const demoResult = $('demo-result');
    const demoAnswer = $('demo-answer');
    const demoPassage = $('demo-passage');
    const demoToggle = $('demo-toggle');
    const examples = [
      {
        question: 'How do plants make their food?',
        answer: 'Plants use energy from sunlight to turn water and carbon dioxide into sugar. This process is called photosynthesis.',
        passage: 'During photosynthesis, green plants use sunlight, water and carbon dioxide to make food.'
      },
      {
        question: 'Why does a metal spoon feel cold?',
        answer: 'Metal transfers heat away from your hand quickly, so your skin cools faster than it would against many other materials.',
        passage: 'Metals are good conductors of heat and transfer thermal energy quickly.'
      },
      {
        question: 'What is the purpose of a constitution?',
        answer: 'A constitution sets out how a country is governed and describes the powers of government and the rights of its people.',
        passage: 'A constitution is a body of fundamental principles according to which a state is governed.'
      }
    ];
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let demoTimer = null;
    let demoPaused = false;
    let demoStopped = false;
    let pendingDemoStep = null;
    let resumeDemoStep = null;
    let demoIndex = 0;

    function scheduleDemo(callback, delay) {
      if (demoStopped) return;
      pendingDemoStep = callback;
      if (demoPaused) { resumeDemoStep = () => scheduleDemo(callback, 0); return; }
      demoTimer = window.setTimeout(() => {
        demoTimer = null;
        pendingDemoStep = null;
        if (demoStopped) return;
        if (demoPaused) { resumeDemoStep = () => scheduleDemo(callback, 0); return; }
        callback();
      }, delay);
    }

    function showDemoExample(index) {
      const example = examples[index];
      input.value = example.question;
      demoPassage.textContent = example.passage;
      demoAnswer.textContent = example.answer;
      demoResult.hidden = false;
      demoStatus.textContent = 'Example answer — illustrative sample; no question is sent.';
    }

    function typeDemoQuestion(index, character = 0) {
      const example = examples[index];
      input.value = example.question.slice(0, character);
      if (character > 0 && character % 8 === 0) window.SFX?.playKeyTick();
      if (character <= example.question.length) {
        scheduleDemo(() => typeDemoQuestion(index, character + 1), 42);
        return;
      }
      scheduleDemo(() => {
        demoStatus.textContent = 'Finding it in your book...';
        scheduleDemo(() => {
          demoPassage.textContent = example.passage;
          demoAnswer.textContent = example.answer;
          demoResult.hidden = false;
          demoStatus.textContent = 'Example answer — illustrative sample; no question is sent.';
          window.SFX?.playBlip(720, 0.05);
          scheduleDemo(() => {
            demoResult.hidden = true;
            demoIndex = (index + 1) % examples.length;
            typeDemoQuestion(demoIndex);
          }, 2800);
        }, 900);
      }, 700);
    }

    function stopDemo() {
      demoStopped = true;
      window.clearTimeout(demoTimer);
      demoTimer = null;
      demoToggle.hidden = true;
    }

    demoNext.addEventListener('click', () => {
      stopDemo();
      demoIndex = (demoIndex + 1) % examples.length;
      showDemoExample(demoIndex);
      window.SFX?.playBlip(660, 0.05);
    });

    document.querySelectorAll('.book-select').forEach(bookButton => {
      const selected = bookButton.dataset.bookId === bookSelect.value;
      bookButton.setAttribute('aria-pressed', String(selected));
      bookButton.addEventListener('click', () => {
        bookSelect.value = bookButton.dataset.bookId;
        document.querySelectorAll('.book-select').forEach(button => {
          button.setAttribute('aria-pressed', String(button === bookButton));
        });
        input.value = '';
        input.placeholder = 'Ask a question about this book';
        stopDemo();
        $('playground').scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'center' });
        input.focus({ preventScroll: true });
        window.SFX?.playBlip(740, 0.05);
      });
    });

    if (reducedMotion) {
      showDemoExample(0);
      demoToggle.hidden = true;
    } else {
      typeDemoQuestion(0);
    }

    input.addEventListener('focus', stopDemo, { once: true });
    input.addEventListener('click', stopDemo, { once: true });
    demoToggle.addEventListener('click', () => {
      demoPaused = !demoPaused;
      demoToggle.textContent = demoPaused ? 'Resume example' : 'Pause example';
      demoToggle.setAttribute('aria-pressed', String(demoPaused));
      window.SFX?.playBlip(demoPaused ? 460 : 620, 0.04);
      if (demoPaused) {
        window.clearTimeout(demoTimer);
        demoTimer = null;
        if (pendingDemoStep) resumeDemoStep = () => scheduleDemo(pendingDemoStep, 0);
      } else if (resumeDemoStep) {
        const resume = resumeDemoStep;
        resumeDemoStep = null;
        resume();
      } else if (!demoTimer && !demoStopped) {
        typeDemoQuestion(demoIndex);
      }
    });

    form.addEventListener('submit', async e => {
      e.preventDefault();
      stopDemo();
      const query = input.value.trim();
      if (!query) return;
      if (form.dataset.signedIn !== '1') { location.href = '/login'; return; }
      window.SFX?.playSend();
      btn.disabled = true; btn.textContent = 'Asking…';
      $('demo-tools').style.display = 'none';
      $('example').style.display = 'none';
      panel.style.display = 'block';
      who.textContent = 'Answer'; out.textContent = 'Querying your book…'; cites.textContent = '';
      try {
        const res = await fetch('/api.php?action=query', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ query, book_id: $('playground-book').value, mode: 'ask', tier: $('playground-tier').value })
        });
        const data = await res.json();
        if (data.success === false || !data.answer) {
          out.textContent = data.error || 'No answer came back. Try asking in a different way.';
          if (data.quota_exceeded) {
            const a = el('a', '', 'Upgrade in the app');
            a.href = '/app';
            cites.appendChild(a);
          }
          return;
        }
        window.SFX?.playReplyChime();
        out.textContent = data.answer;
        (data.citations || []).slice(0, 3).forEach(c => {
          const p = el('p', 'source');
          p.appendChild(el('strong', '', 'From the book: ' + (c.chapter_title || 'passage ' + (c.chunk_index ?? ''))));
          const text = c.chunk_text || '';
          p.appendChild(el('mark', '', text.length > 180 ? text.slice(0, 180) + '…' : text));
          cites.appendChild(p);
        });
      } catch (err) {
        out.textContent = 'Could not reach Verbose AI. Check your connection and press Ask again.';
      } finally {
        btn.disabled = false; btn.textContent = 'Ask';
      }
    });
  })();
  </script>
  <script src="/js/tracker.js?v=2"></script>
</body>
</html>
