import bcrypt from 'bcryptjs';
import type { Env } from './env';
import { getAppOrigin, isHttpsRequest, parseCookies } from './env';
import type { SqlClient } from './db';

export const SESSION_COOKIE_NAME = 'verbose_session';
export const OAUTH_STATE_COOKIE = 'verbose_oauth_state';
export const SESSION_LIFETIME_SEC = 2592000; // 30 days

export const TIER_COSTS: Record<'light' | 'medium' | 'pro', number> = {
  light: 1,
  medium: 5,
  pro: 25,
};

export interface UserProfile {
  id: number;
  email: string;
  name: string | null;
  avatar_url: string | null;
  auth_provider: string;
  is_unlimited: boolean;
  is_premium: boolean;
  premium_expires_at: string | null;
  quota_credits_total: number;
  quota_credits_used: number;
  selected_tier: 'light' | 'medium' | 'pro';
  created_at?: string;
}

const enc = new TextEncoder();
const dec = new TextDecoder();

async function sha256Hex(input: string): Promise<string> {
  const buf = await crypto.subtle.digest('SHA-256', enc.encode(input));
  return Array.from(new Uint8Array(buf))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

async function getSessionSecret(env: Env): Promise<string> {
  if (env.SESSION_SECRET && env.SESSION_SECRET.trim() !== '') {
    return env.SESSION_SECRET.trim();
  }
  const dbUrl = env.DATABASE_URL || 'verbose_fallback_secret_key';
  return sha256Hex('verbose_hmac_secret_' + dbUrl);
}

async function hmacSha256Hex(message: string, secret: string): Promise<string> {
  const key = await crypto.subtle.importKey(
    'raw',
    enc.encode(secret),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign']
  );
  const sig = await crypto.subtle.sign('HMAC', key, enc.encode(message));
  return Array.from(new Uint8Array(sig))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

function timingSafeEqual(a: string, b: string): boolean {
  if (a.length !== b.length) return false;
  let diff = 0;
  for (let i = 0; i < a.length; i++) {
    diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return diff === 0;
}

function base64UrlEncode(str: string): string {
  const bytes = enc.encode(str);
  let binary = '';
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i]);
  }
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function base64UrlDecode(str: string): string | null {
  try {
    const padded = str.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((str.length + 3) % 4);
    const binary = atob(padded);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
      bytes[i] = binary.charCodeAt(i);
    }
    return dec.decode(bytes);
  } catch {
    return null;
  }
}

function randomHex(byteLen: number): string {
  const bytes = new Uint8Array(byteLen);
  crypto.getRandomValues(bytes);
  return Array.from(bytes)
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

export async function signSessionToken(email: string, env: Env): Promise<string> {
  const secret = await getSessionSecret(env);
  const now = Math.floor(Date.now() / 1000);
  const payload = {
    email: email.trim().toLowerCase(),
    iat: now,
    exp: now + SESSION_LIFETIME_SEC,
    nonce: randomHex(16),
  };
  const payloadEncoded = base64UrlEncode(JSON.stringify(payload));
  const signature = await hmacSha256Hex(payloadEncoded, secret);
  return `${payloadEncoded}.${signature}`;
}

export function buildCookieHeader(
  name: string,
  value: string,
  request: Request,
  maxAgeSec: number
): string {
  const secure = isHttpsRequest(request) ? '; Secure' : '';
  return `${name}=${encodeURIComponent(value)}; Path=/; Max-Age=${maxAgeSec}; HttpOnly; SameSite=Lax${secure}`;
}

export async function buildSessionCookie(email: string, request: Request, env: Env): Promise<string> {
  const token = await signSessionToken(email, env);
  return buildCookieHeader(SESSION_COOKIE_NAME, token, request, SESSION_LIFETIME_SEC);
}

export function buildClearSessionCookie(request: Request): string {
  return buildCookieHeader(SESSION_COOKIE_NAME, '', request, 0);
}

export async function getCurrentUserEmail(request: Request, env: Env): Promise<string | null> {
  const cookies = parseCookies(request.headers.get('cookie'));
  const token = cookies[SESSION_COOKIE_NAME];
  if (!token) return null;

  const parts = token.split('.');
  if (parts.length !== 2) return null;
  const [payloadEncoded, signature] = parts;

  const secret = await getSessionSecret(env);
  const expected = await hmacSha256Hex(payloadEncoded, secret);
  if (!timingSafeEqual(expected, signature)) return null;

  const json = base64UrlDecode(payloadEncoded);
  if (!json) return null;

  try {
    const data = JSON.parse(json) as { email?: string; exp?: number };
    if (!data.email || !data.exp) return null;
    if (Math.floor(Date.now() / 1000) > data.exp) return null;
    return data.email.trim().toLowerCase();
  } catch {
    return null;
  }
}

export function isAdminEmail(email: string | null, env: Env): boolean {
  if (!email) return false;
  const raw = env.ADMIN_EMAILS || '';
  const list = raw
    .split(',')
    .map((s) => s.trim().toLowerCase())
    .filter(Boolean);
  return list.includes(email.trim().toLowerCase());
}

export async function getUserProfile(
  sql: SqlClient,
  email: string,
  env: Env
): Promise<UserProfile | null> {
  const normalized = email.trim().toLowerCase();
  const rows = (await sql`
    SELECT id, email, name, avatar_url, auth_provider,
           COALESCE(is_unlimited, false) AS is_unlimited,
           COALESCE(is_premium, false) AS is_premium,
           premium_expires_at,
           COALESCE(quota_credits_total, 1000) AS quota_credits_total,
           COALESCE(quota_credits_used, 0) AS quota_credits_used,
           COALESCE(selected_tier, 'medium') AS selected_tier,
           created_at
    FROM users
    WHERE LOWER(email) = ${normalized}
    LIMIT 1
  `) as UserProfile[];

  if (!rows.length) return null;
  const user = rows[0];

  if (user.is_premium && user.premium_expires_at) {
    if (new Date(user.premium_expires_at).getTime() < Date.now()) {
      await sql`UPDATE users SET is_premium = false WHERE id = ${user.id}`;
      user.is_premium = false;
    }
  }

  if (isAdminEmail(user.email, env)) {
    user.is_unlimited = true;
  }

  if (!['light', 'medium', 'pro'].includes(user.selected_tier)) {
    user.selected_tier = 'medium';
  }
  return user;
}

export async function getQuotaSummary(sql: SqlClient, email: string | null, env: Env) {
  if (!email) {
    return {
      is_guest: true,
      is_unlimited: false,
      is_premium: false,
      credits_total: 25,
      credits_used: 0,
      credits_remaining: 25,
      selected_tier: 'medium' as const,
      tier_costs: TIER_COSTS,
    };
  }
  const profile = await getUserProfile(sql, email, env);
  if (!profile) {
    return {
      is_guest: true,
      is_unlimited: false,
      is_premium: false,
      credits_total: 25,
      credits_used: 0,
      credits_remaining: 25,
      selected_tier: 'medium' as const,
      tier_costs: TIER_COSTS,
    };
  }
  const total = profile.is_unlimited ? 999999 : profile.quota_credits_total;
  const used = profile.is_unlimited ? 0 : profile.quota_credits_used;
  const remaining = profile.is_unlimited ? 999999 : Math.max(0, total - used);

  return {
    is_guest: false,
    is_unlimited: profile.is_unlimited,
    is_premium: profile.is_premium,
    premium_expires_at: profile.premium_expires_at,
    credits_total: total,
    credits_used: used,
    credits_remaining: remaining,
    selected_tier: profile.selected_tier,
    tier_costs: TIER_COSTS,
  };
}

export async function deductCredits(
  sql: SqlClient,
  email: string | null,
  tier: 'light' | 'medium' | 'pro',
  env: Env
): Promise<{ allowed: boolean; cost: number; remaining: number; error?: string }> {
  const cost = TIER_COSTS[tier] ?? 5;
  if (!email) {
    return { allowed: true, cost, remaining: 25 };
  }
  const profile = await getUserProfile(sql, email, env);
  if (!profile) {
    return { allowed: true, cost, remaining: 25 };
  }
  if (profile.is_unlimited) {
    return { allowed: true, cost: 0, remaining: 999999 };
  }
  const remaining = Math.max(0, profile.quota_credits_total - profile.quota_credits_used);
  if (remaining < cost) {
    return {
      allowed: false,
      cost,
      remaining,
      error: `Insufficient credits (${remaining} left, ${tier} requires ${cost}).`,
    };
  }
  const nextUsed = profile.quota_credits_used + cost;
  await sql`UPDATE users SET quota_credits_used = ${nextUsed} WHERE id = ${profile.id}`;
  return {
    allowed: true,
    cost,
    remaining: Math.max(0, profile.quota_credits_total - nextUsed),
  };
}

export async function loginWithPassword(
  sql: SqlClient,
  email: string,
  password: string
): Promise<{ success: boolean; email?: string; error?: string }> {
  const normalized = email.trim().toLowerCase();
  if (!normalized || !password) {
    return { success: false, error: 'Email and password are required.' };
  }
  const rows = (await sql`
    SELECT id, email, password_hash, auth_provider
    FROM users
    WHERE LOWER(email) = ${normalized}
    LIMIT 1
  `) as Array<{ id: number; email: string; password_hash: string | null; auth_provider: string | null }>;

  if (!rows.length) {
    return { success: false, error: 'Invalid email or password.' };
  }
  const user = rows[0];
  if (!user.password_hash) {
    return { success: false, error: 'This account uses Google Sign-In. Please continue with Google.' };
  }

  // PHP's password_hash uses $2y$ prefix; bcryptjs expects $2a$ or $2b$
  const compatHash = user.password_hash.replace(/^\$2y\$/, '$2a$');
  const valid = await bcrypt.compare(password, compatHash);
  if (!valid) {
    return { success: false, error: 'Invalid email or password.' };
  }
  return { success: true, email: user.email };
}

export async function signupWithPassword(
  sql: SqlClient,
  email: string,
  password: string,
  env: Env
): Promise<{ success: boolean; email?: string; error?: string }> {
  const normalized = email.trim().toLowerCase();
  if (!normalized || !normalized.includes('@')) {
    return { success: false, error: 'Please enter a valid email address.' };
  }
  if (!password || password.length < 6) {
    return { success: false, error: 'Password must be at least 6 characters.' };
  }
  const existing = (await sql`
    SELECT id FROM users WHERE LOWER(email) = ${normalized} LIMIT 1
  `) as Array<{ id: number }>;
  if (existing.length > 0) {
    return { success: false, error: 'An account with this email already exists.' };
  }
  const hash = await bcrypt.hash(password, 10);
  const unlimited = isAdminEmail(normalized, env);
  await sql`
    INSERT INTO users (email, password_hash, auth_provider, is_unlimited)
    VALUES (${normalized}, ${hash}, 'local', ${unlimited})
  `;
  return { success: true, email: normalized };
}

export function getGoogleRedirectUri(request: Request, env: Env): string {
  if (env.GOOGLE_REDIRECT_URI && env.GOOGLE_REDIRECT_URI.trim() !== '') {
    return env.GOOGLE_REDIRECT_URI.trim();
  }
  return `${getAppOrigin(request, env)}/auth/google/callback`;
}

export function buildGoogleAuthUrl(request: Request, env: Env): { url: string; stateCookie: string } {
  const state = randomHex(24);
  const params = new URLSearchParams({
    client_id: env.GOOGLE_CLIENT_ID || '',
    redirect_uri: getGoogleRedirectUri(request, env),
    response_type: 'code',
    scope: 'openid email profile',
    state,
    access_type: 'online',
    prompt: 'select_account',
  });
  return {
    url: `https://accounts.google.com/o/oauth2/v2/auth?${params.toString()}`,
    stateCookie: buildCookieHeader(OAUTH_STATE_COOKIE, state, request, 600),
  };
}

export async function upsertGoogleUser(
  sql: SqlClient,
  profile: { sub: string; email: string; name?: string; picture?: string },
  env: Env
): Promise<string> {
  const normalized = profile.email.trim().toLowerCase();
  const existing = (await sql`
    SELECT id, email FROM users WHERE google_id = ${profile.sub} OR LOWER(email) = ${normalized} LIMIT 1
  `) as Array<{ id: number; email: string }>;

  const unlimited = isAdminEmail(normalized, env);
  if (existing.length > 0) {
    await sql`
      UPDATE users
      SET google_id = COALESCE(google_id, ${profile.sub}),
          name = COALESCE(${profile.name || null}, name),
          avatar_url = COALESCE(${profile.picture || null}, avatar_url),
          is_unlimited = is_unlimited OR ${unlimited}
      WHERE id = ${existing[0].id}
    `;
    return existing[0].email;
  }

  await sql`
    INSERT INTO users (email, google_id, name, avatar_url, auth_provider, is_unlimited)
    VALUES (${normalized}, ${profile.sub}, ${profile.name || null}, ${profile.picture || null}, 'google', ${unlimited})
  `;
  return normalized;
}
