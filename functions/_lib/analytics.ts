import type { SqlClient } from './db';

const ALLOWED_EVENTS = new Set([
  'page_view',
  'login',
  'book_open',
  'question_asked',
  'tool_used',
  'flashcards_created',
  'quiz_created',
  'feature_click',
  'error',
  'session_start',
]);

export function isBotUserAgent(ua: string): boolean {
  if (!ua.trim()) return true;
  return /bot|crawl|spider|slurp|headless|phantom|yandex|baidu|bingbot|googlebot|duckduckbot/i.test(ua);
}

export async function linkUserVid(sql: SqlClient, userId: number, vid: string): Promise<void> {
  const cleanVid = vid.replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
  if (!cleanVid) return;
  try {
    await sql`
      INSERT INTO user_visitor_links (user_id, vid)
      VALUES (${userId}, ${cleanVid})
      ON CONFLICT (user_id, vid) DO NOTHING
    `;
  } catch {
    // Non-fatal
  }
}

export async function trackEvents(
  sql: SqlClient,
  ua: string,
  vid: string | null,
  userId: number | null,
  events: Array<{ type?: string; event_type?: string; data?: Record<string, unknown> }>
): Promise<{ success: boolean; tracked: number; ignored?: string; error?: string }> {
  if (isBotUserAgent(ua)) {
    return { success: true, tracked: 0, ignored: 'bot' };
  }
  const cleanVid = (vid || '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 64);
  if (!cleanVid) {
    return { success: false, tracked: 0, error: 'Invalid visitor ID' };
  }

  if (userId) {
    await linkUserVid(sql, userId, cleanVid);
  }

  let tracked = 0;
  for (const ev of events.slice(0, 25)) {
    const type = String(ev?.type || ev?.event_type || '').trim();
    if (!ALLOWED_EVENTS.has(type)) continue;
    const dataJson = JSON.stringify(ev?.data && typeof ev.data === 'object' ? ev.data : {});
    await sql`
      INSERT INTO analytics_events (vid, user_id, event_type, event_data)
      VALUES (${cleanVid}, ${userId}, ${type}, ${dataJson}::jsonb)
    `;
    tracked++;
  }
  return { success: true, tracked };
}
