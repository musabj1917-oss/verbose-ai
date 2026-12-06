import type { Env } from '../_lib/env';
import { jsonResponse, parseCookies } from '../_lib/env';
import { getDb } from '../_lib/db';
import { getCurrentUserEmail, getUserProfile } from '../_lib/auth';
import { trackEvents } from '../_lib/analytics';

export const onRequestPost: PagesFunction<Env> = async ({ request, env }) => {
  try {
    const body = (await request.json().catch(() => ({}))) as {
      events?: Array<{ type?: string; event_type?: string; data?: Record<string, unknown> }>;
      event?: { type?: string; event_type?: string; data?: Record<string, unknown> };
      vid?: string;
    };
    const events = Array.isArray(body.events) ? body.events : body.event ? [body.event] : [];
    const cookies = parseCookies(request.headers.get('cookie'));
    const vid = cookies['verbose_vid'] || body.vid || null;

    const sql = getDb(env);
    const email = await getCurrentUserEmail(request, env);
    const profile = email ? await getUserProfile(sql, email, env) : null;

    const result = await trackEvents(
      sql,
      request.headers.get('user-agent') || '',
      vid,
      profile?.id ?? null,
      events
    );
    return jsonResponse(result);
  } catch (e) {
    return jsonResponse(
      { success: false, tracked: 0, error: e instanceof Error ? e.message : 'Tracking error' },
      500
    );
  }
};
