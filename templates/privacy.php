<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Privacy Policy - Verbose AI</title>
<link rel="icon" href="/img/logo.svg">
<style>
:root{color-scheme:dark}
*{box-sizing:border-box}
body{margin:0;background:#07070a;color:#d4d4d8;font:16px/1.7 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif}
header{display:flex;align-items:center;gap:12px;padding:20px 24px;border-bottom:1px solid #1f1f26}
header a{color:#fff;text-decoration:none;font-weight:600;display:flex;align-items:center;gap:10px}
header img{width:32px;height:32px;border-radius:8px;background:#111}
main{max-width:760px;margin:0 auto;padding:32px 24px 64px}
h1{color:#fff;font-size:2rem;margin:0 0 4px}
h2{color:#fff;font-size:1.2rem;margin:32px 0 8px}
.meta{color:#8b8b96;font-size:.9rem;margin-bottom:24px}
a{color:#8ab4f8}
ul{padding-left:20px}
li{margin:6px 0}
footer{border-top:1px solid #1f1f26;padding:20px 24px;text-align:center;color:#8b8b96;font-size:.9rem}
footer a{margin:0 8px}
.box{background:#101016;border:1px solid #23232c;border-radius:12px;padding:16px 18px;margin:16px 0}
</style></head><body>
<header><a href="/"><img src="/img/logo.svg" alt="">Verbose AI</a></header>
<main>
<h1>Privacy Policy</h1>
<div class="meta">Last updated: November 28, 2026</div>
<p>Verbose AI ("Verbose AI", "we", "us") is a book-grounded AI assistant that answers questions from the books and documents you add. This policy explains what we collect, how we use it, and the choices you have.</p>

<h2>1. Information we collect</h2>
<ul>
<li><b>Account information.</b> If you sign in with Google we receive your name, email address and profile picture.</li>
<li><b>Content you provide.</b> Books, documents and text you add, and the questions and conversations you submit.</li>
<li><b>Connector credentials.</b> If you connect an external service (for example Gmail), we store the OAuth tokens needed to act on your behalf, encrypted at rest.</li>
<li><b>Technical data.</b> Session cookies, IP address and browser type, used to keep you signed in and to protect the service from abuse.</li>
</ul>

<h2>2. How we use information</h2>
<ul>
<li>To provide the service: sign you in, index your documents, and answer your questions with citations.</li>
<li>To perform actions you explicitly request through a connector.</li>
<li>To secure the service, prevent abuse and fix problems.</li>
</ul>
<p>We do not sell your personal information and we do not use it for advertising.</p>

<h2>3. Google user data (Gmail connector)</h2>
<div class="box">
<p><b>Scope requested:</b> <code>https://www.googleapis.com/auth/gmail.send</code> (plus basic profile: openid, email, profile).</p>
<ul>
<li>Verbose AI uses Gmail access only to <b>send an email when you ask it to</b>.</li>
<li>We do <b>not</b> read, search, list, index or store the contents of your Gmail messages.</li>
<li>We do not send any data obtained from your Google account to AI model providers, and we do not use it to train AI models.</li>
<li>Access tokens are stored encrypted. You can disconnect the connector in the app at any time, which deletes the stored tokens, or revoke access at <a href="https://myaccount.google.com/permissions">myaccount.google.com/permissions</a>.</li>
<li><b>No Google Data for Analytics:</b> We never use Google account data, Google profile details, or Gmail connector data for analytics or usage tracking.</li>
</ul>
<p>Verbose AI's use and transfer to any other app of information received from Google APIs will adhere to the <a href="https://developers.google.com/terms/api-services-user-data-policy">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>
</div>

<h2>4. Cookies and Usage Tracking (Consent-Based)</h2>
<p>Verbose AI employs a minimal, privacy-first cookie policy. Optional analytics cookies are only placed if you explicitly click <b>Accept</b> on our consent banner. If you click <b>Decline</b>, no analytics events or tracking cookies are stored.</p>
<ul>
<li><b><code>verbose_session</code> (Essential):</b> HMAC-signed session token used to authenticate your session and protect against csrf/forgery. HttpOnly, Secure, SameSite=Lax. Duration: 30 days. Required for sign-in functionality.</li>
<li><b><code>verbose_consent</code> (Essential Preference):</b> Stores your consent preference (<code>accepted</code> or <code>declined</code>). Secure, SameSite=Lax. Duration: 1 year.</li>
<li><b><code>verbose_vid</code> (Optional Analytics):</b> Random first-party pseudonymous UUID assigned upon clicking <b>Accept</b>. Secure, SameSite=Lax. Duration: 1 year. Contains zero PII (no name, email, or IP). Used to measure aggregate metrics (daily active users, feature usage, retention, and error rates).</li>
</ul>
<p><b>Telemetry Privacy Protection:</b> Our analytics tracker measures high-level platform events (such as page views, book opens, tool executions, and question frequency). <b>We never store user question text, message content, or email bodies in analytics.</b> For questions asked, only the length of the inquiry and active book ID are counted.</p>
<p><b>How to Decline or Delete:</b> You can decline tracking at any time by selecting "Decline" on the banner, or by clearing cookies in your browser settings. You may also contact us to purge any associated telemetry events.</p>

<h2>5. Service providers</h2>
<p>We use trusted providers to run the service: Vercel (hosting), Neon (database), and AI model providers (Groq, OpenRouter and Google Gemini) that process the questions and document text needed to generate answers and embeddings. Each processes data only to provide its service to us. We do not allow them to use your content for their own advertising.</p>

<h2>6. Sharing</h2>
<p>We share information only with the providers above, when you direct us to (for example, sending an email through your connector), when required by law, or to protect the security of the service. Nothing is sold.</p>

<h2>7. Retention and deletion</h2>
<p>We keep your information while your account is active. You can delete books and disconnect connectors in the app at any time. To delete your account and all associated data, email <a href="mailto:musabj1917@gmail.com">musabj1917@gmail.com</a>; we will complete the deletion within 30 days.</p>

<h2>8. Security</h2>
<p>Connector tokens are encrypted at rest, traffic is served over HTTPS, and access to stored data is restricted. No system is perfectly secure, so we cannot guarantee absolute security.</p>

<h2>9. Children</h2>
<p>Verbose AI is not directed to children under 13 and we do not knowingly collect their information.</p>

<h2>10. Changes</h2>
<p>We may update this policy. The date at the top shows when it last changed; material changes will be announced in the app.</p>

<h2>11. Contact</h2>
<p>Questions or requests: <a href="mailto:musabj1917@gmail.com">musabj1917@gmail.com</a></p>
</main>
<footer><a href="/">Home</a><a href="/privacy">Privacy Policy</a><a href="/terms">Terms of Service</a></footer>
<script src="/js/tracker.js?v=2"></script>
</body></html>
