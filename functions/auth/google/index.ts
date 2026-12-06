import type { Env } from '../../_lib/env';
import { buildGoogleAuthUrl } from '../../_lib/auth';

export const onRequestGet: PagesFunction<Env> = async ({ request, env }) => {
  if (!env.GOOGLE_CLIENT_ID) {
    return Response.redirect(new URL('/login?error=Google+Sign-In+is+not+configured', request.url).toString(), 302);
  }
  const { url, stateCookie } = buildGoogleAuthUrl(request, env);
  return new Response(null, {
    status: 302,
    headers: {
      Location: url,
      'Set-Cookie': stateCookie,
    },
  });
};
