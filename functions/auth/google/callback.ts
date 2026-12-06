import type { Env } from '../../_lib/env';
import { parseCookies } from '../../_lib/env';
import { getDb } from '../../_lib/db';
import {
  OAUTH_STATE_COOKIE,
  buildCookieHeader,
  buildSessionCookie,
  getGoogleRedirectUri,
  upsertGoogleUser,
} from '../../_lib/auth';

export const onRequestGet: PagesFunction<Env> = async ({ request, env }) => {
  const url = new URL(request.url);
  const error = url.searchParams.get('error');
  const code = url.searchParams.get('code');
  const state = url.searchParams.get('state');

  const loginErr = (msg: string) =>
    Response.redirect(new URL(`/login?error=${encodeURIComponent(msg)}`, request.url).toString(), 302);

  if (error) return loginErr('Google sign-in was cancelled or denied.');
  if (!code || !state) return loginErr('Invalid Google callback parameters.');

  const cookies = parseCookies(request.headers.get('cookie'));
  const expectedState = cookies[OAUTH_STATE_COOKIE];
  if (!expectedState || expectedState !== state) {
    return loginErr('Invalid OAuth state. Please try again.');
  }

  if (!env.GOOGLE_CLIENT_ID || !env.GOOGLE_CLIENT_SECRET) {
    return loginErr('Google OAuth credentials are not configured.');
  }

  try {
    const tokenRes = await fetch('https://oauth2.googleapis.com/token', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        code,
        client_id: env.GOOGLE_CLIENT_ID,
        client_secret: env.GOOGLE_CLIENT_SECRET,
        redirect_uri: getGoogleRedirectUri(request, env),
        grant_type: 'authorization_code',
      }),
    });

    if (!tokenRes.ok) {
      return loginErr('Failed to exchange Google authorization code.');
    }

    const tokenData = (await tokenRes.json()) as { access_token?: string };
    if (!tokenData.access_token) {
      return loginErr('Google access token missing.');
    }

    const userRes = await fetch('https://www.googleapis.com/oauth2/v3/userinfo', {
      headers: { Authorization: `Bearer ${tokenData.access_token}` },
    });
    if (!userRes.ok) {
      return loginErr('Failed to fetch Google user profile.');
    }

    const profile = (await userRes.json()) as {
      sub?: string;
      email?: string;
      name?: string;
      picture?: string;
    };
    if (!profile.sub || !profile.email) {
      return loginErr('Google profile did not include an email.');
    }

    const sql = getDb(env);
    const email = await upsertGoogleUser(
      sql,
      {
        sub: profile.sub,
        email: profile.email,
        name: profile.name,
        picture: profile.picture,
      },
      env
    );

    const sessionCookie = await buildSessionCookie(email, request, env);
    const clearState = buildCookieHeader(OAUTH_STATE_COOKIE, '', request, 0);

    const headers = new Headers();
    headers.set('Location', '/app');
    headers.append('Set-Cookie', sessionCookie);
    headers.append('Set-Cookie', clearState);

    return new Response(null, { status: 302, headers });
  } catch (e) {
    return loginErr(e instanceof Error ? e.message : 'Google authentication failed.');
  }
};
