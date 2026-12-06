import type { Env } from './_lib/env';
import { jsonResponse } from './_lib/env';

export const onRequest: PagesFunction<Env> = async () => {
  return jsonResponse({ status: 'ok', runtime: 'cloudflare-pages' });
};
