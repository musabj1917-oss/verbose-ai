import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const dist = path.join(root, 'dist');

fs.rmSync(dist, { recursive: true, force: true });
fs.mkdirSync(dist, { recursive: true });

for (const dir of ['css', 'js', 'img']) {
  const src = path.join(root, 'public', dir);
  const dest = path.join(dist, dir);
  if (fs.existsSync(src)) {
    fs.cpSync(src, dest, { recursive: true });
  }
}

const logoSvg = path.join(root, 'public', 'img', 'logo.svg');
if (fs.existsSync(logoSvg)) {
  fs.copyFileSync(logoSvg, path.join(dist, 'favicon.ico'));
}

function stripPhpToHtml(content, mode) {
  // Remove leading <?php ... ?> block if present
  let out = content.replace(/^<\?php[\s\S]*?\?>\s*/m, '');

  if (mode === 'landing') {
    out = out
      .replace(/<\?php\s+if\s*\(\$currentUser\):[\s\S]*?<\?php\s+else:\s*\?>([\s\S]*?)<\?php\s+endif;\s*\?>/g, '$1')
      .replace(/<\?=\s*\$embeddedChunks\s*\?>/g, '0')
      .replace(/<\?=\s*\$totalChunks\s*\?>/g, '0')
      .replace(/<\?php\s+if\s*\(!empty\(\$books\)\):[\s\S]*?<\?php\s+else:\s*\?>([\s\S]*?)<\?php\s+endif;\s*\?>/g, '$1')
      .replace(/<\?=\s*date\('Y'\)\s*\?>/g, String(new Date().getFullYear()));
  }

  if (mode === 'reader') {
    out = out
      .replace(/data-is-unlimited="[^"]*"/g, 'data-is-unlimited="0"')
      .replace(/data-is-premium="[^"]*"/g, 'data-is-premium="0"')
      .replace(/data-selected-tier="[^"]*"/g, 'data-selected-tier="medium"')
      .replace(/<\?php\s+if\s*\(\$isGuest\):[\s\S]*?<\?php\s+else:[\s\S]*?<\?php\s+endif;\s*\?>/g, (m) => {
        const inner = m.match(/<\?php\s+if\s*\(\$isGuest\):\s*\?>([\s\S]*?)<\?php\s+else:/);
        return inner ? inner[1] : '';
      })
      .replace(/<\?php\s+if\s*\(\$isUnlimited\):[\s\S]*?<\?php\s+else:\s*\?>([\s\S]*?)<\?php\s+endif;\s*\?>/g, '$1')
      .replace(/<\?=\s*\$selectedTier\s*===\s*'medium'\s*\?\s*'active'\s*:\s*''\s*\?>/g, 'active')
      .replace(/<\?=[\s\S]*?\?>/g, '')
      .replace(/<\?php[\s\S]*?\?>/g, '');
  }

  if (mode === 'admin') {
    out = out
      .replace(/<\?=[\s\S]*?\?>/g, '')
      .replace(/<\?php[\s\S]*?\?>/g, '');
  }

  // Safety strip any remaining PHP tags
  out = out.replace(/<\?=[\s\S]*?\?>/g, '').replace(/<\?php[\s\S]*?\?>/g, '');
  return out;
}

const copySimple = (srcName, targets) => {
  const html = fs.readFileSync(path.join(root, 'templates', srcName), 'utf8');
  for (const t of targets) {
    fs.writeFileSync(path.join(dist, t), html, 'utf8');
  }
};

copySimple('auth.php', ['login.html', 'signup.html', 'auth.html']);
copySimple('privacy.php', ['privacy.html', 'privacy-policy.html']);
copySimple('terms.php', ['terms.html', 'terms-of-service.html']);

const landingHtml = stripPhpToHtml(
  fs.readFileSync(path.join(root, 'templates', 'landing.php'), 'utf8'),
  'landing'
);
for (const t of ['landing.html', 'model.html', 'showcase.html', 'vgpu.html']) {
  fs.writeFileSync(path.join(dist, t), landingHtml, 'utf8');
}

const readerHtml = stripPhpToHtml(
  fs.readFileSync(path.join(root, 'templates', 'reader.php'), 'utf8'),
  'reader'
);
for (const t of ['index.html', 'app.html']) {
  fs.writeFileSync(path.join(dist, t), readerHtml, 'utf8');
}

const adminHtml = stripPhpToHtml(
  fs.readFileSync(path.join(root, 'templates', 'admin.php'), 'utf8'),
  'admin'
);
fs.writeFileSync(path.join(dist, 'admin.html'), adminHtml, 'utf8');

console.log('Built Cloudflare Pages static output in dist/');
