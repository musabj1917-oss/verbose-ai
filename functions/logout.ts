import type { Env } from './_lib/env';
import { buildClearSessionCookie } from './_lib/auth';

export const onRequest: PagesFunction<Env> = async ({ request }) => {
  return new Response(null, {
    status: 302,
    headers: {
      Location: '/login',
      'Set-Cookie': buildClearSessionCookie(request),
    },
  });
};
