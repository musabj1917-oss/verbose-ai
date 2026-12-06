export interface Env {
  DATABASE_URL: string;
  GROQ_API_KEY?: string;
  NVIDIA_API_KEY?: string;
  NVIDIA_DAILY_LIMIT?: string;
  OPENROUTER_API_KEY?: string;
  OPENAI_API_KEY?: string;
  GEMINI_API_KEY?: string;
  GOOGLE_CLIENT_ID?: string;
  GOOGLE_CLIENT_SECRET?: string;
  GOOGLE_REDIRECT_URI?: string;
  APP_URL?: string;
  SESSION_SECRET?: string;
  MCP_ENCRYPTION_KEY?: string;
  TELEBIRR_RECEIVER_PHONE?: string;
  ADMIN_EMAILS?: string;
  ASSETS: Fetcher;
}

export function jsonResponse(data: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: {
      'Content-Type': 'application/json; charset=utf-8',
      ...headers,
    },
  });
}

export function parseCookies(cookieHeader: string | null): Record<string, string> {
  const out: Record<string, string> = {};
  if (!cookieHeader) return out;
  for (const part of cookieHeader.split(';')) {
    const idx = part.indexOf('=');
    if (idx === -1) continue;
    const key = part.slice(0, idx).trim();
    const val = part.slice(idx + 1).trim();
    try {
      out[key] = decodeURIComponent(val);
    } catch {
      out[key] = val;
    }
  }
  return out;
}

export function getClientIp(request: Request): string {
  const cfIp = request.headers.get('cf-connecting-ip');
  if (cfIp) return cfIp.trim();
  const xff = request.headers.get('x-forwarded-for');
  if (xff) return xff.split(',')[0].trim();
  return '127.0.0.1';
}

export function isHttpsRequest(request: Request): boolean {
  const url = new URL(request.url);
  if (url.protocol === 'https:') return true;
  return request.headers.get('x-forwarded-proto') === 'https';
}

export function getAppOrigin(request: Request, env: Env): string {
  if (env.APP_URL && env.APP_URL.trim() !== '') {
    return env.APP_URL.trim().replace(/\/+$/, '');
  }
  const url = new URL(request.url);
  const proto = isHttpsRequest(request) ? 'https' : 'http';
  return `${proto}://${url.host}`;
}
