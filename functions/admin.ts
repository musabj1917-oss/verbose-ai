import type { Env } from './_lib/env';
import { getCurrentUserEmail, isAdminEmail } from './_lib/auth';

export const onRequestGet: PagesFunction<Env> = async ({ request, env }) => {
  const email = await getCurrentUserEmail(request, env);
  if (!email) {
    return Response.redirect(new URL('/login', request.url).toString(), 302);
  }
  if (!isAdminEmail(email, env)) {
    return new Response(
      `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 Forbidden - Verbose AI</title><style>body{background:#000;color:#fff;font-family:ui-monospace,monospace;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}div{text-align:center;max-width:480px;border:1px solid #333;padding:40px 24px;border-radius:6px;background:#0d0d0d}h1{font-size:20px;color:#f44}p{color:#888;font-size:13px}a{display:inline-block;padding:8px 16px;background:#fff;color:#000;text-decoration:none;font-size:12px;font-weight:600;border-radius:4px}</style></head><body><div><h1>[403] ACCESS DENIED</h1><p>Account is not authorized to access the Verbose AI administrative panel.</p><a href="/">Return to Verbose AI</a></div></body></html>`,
      { status: 403, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    );
  }
  return env.ASSETS.fetch(new URL('/admin.html', request.url));
};
