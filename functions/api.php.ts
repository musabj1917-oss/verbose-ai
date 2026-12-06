import type { Env } from './_lib/env';
import { getAppOrigin, jsonResponse } from './_lib/env';
import { getDb } from './_lib/db';
import {
  buildGoogleAuthUrl,
  buildSessionCookie,
  deductCredits,
  getCurrentUserEmail,
  getQuotaSummary,
  getUserProfile,
  isAdminEmail,
  loginWithPassword,
  signupWithPassword,
  upsertGoogleUser,
} from './_lib/auth';
import { deleteBook, getBookChunks, getBooks, ingestBookChunks, searchBookChunks } from './_lib/books';
import { analyzePhotoCascade, chatCascade, type AiTier, type ChatMessage } from './_lib/ai';
import { embedBatch, toVectorLiteral } from './_lib/embedder';

export const onRequest: PagesFunction<Env> = async ({ request, env }) => {
  const url = new URL(request.url);
  const action = url.searchParams.get('action') || '';
  const body =
    request.method === 'POST'
      ? ((await request.json().catch(() => ({}))) as Record<string, unknown>)
      : {};

  try {
    const sql = getDb(env);
    const currentEmail = await getCurrentUserEmail(request, env);
    const currentProfile = currentEmail ? await getUserProfile(sql, currentEmail, env) : null;
    const isAdmin = isAdminEmail(currentEmail, env);

    // ------------------------------------------------------------------
    // Public / Auth Endpoints
    // ------------------------------------------------------------------
    if (action === 'get_books') {
      const books = await getBooks(sql);
      return jsonResponse({ success: true, books });
    }

    if (action === 'google_config') {
      return jsonResponse({
        success: true,
        enabled: Boolean(env.GOOGLE_CLIENT_ID),
        client_id: env.GOOGLE_CLIENT_ID || null,
      });
    }

    if (action === 'google_auth_url') {
      if (!env.GOOGLE_CLIENT_ID) {
        return jsonResponse({ success: false, error: 'Google Sign-In not configured' }, 400);
      }
      const { url: authUrl, stateCookie } = buildGoogleAuthUrl(request, env);
      return jsonResponse({ success: true, url: authUrl }, 200, { 'Set-Cookie': stateCookie });
    }

    if (action === 'google_verify_token') {
      const credential = String(body.credential || body.id_token || '');
      if (!credential) {
        return jsonResponse({ success: false, error: 'Missing Google credential' }, 400);
      }
      const infoRes = await fetch(
        `https://oauth2.googleapis.com/tokeninfo?id_token=${encodeURIComponent(credential)}`
      );
      if (!infoRes.ok) {
        return jsonResponse({ success: false, error: 'Invalid Google ID token' }, 401);
      }
      const info = (await infoRes.json()) as {
        aud?: string;
        sub?: string;
        email?: string;
        name?: string;
        picture?: string;
      };
      if (env.GOOGLE_CLIENT_ID && info.aud !== env.GOOGLE_CLIENT_ID) {
        return jsonResponse({ success: false, error: 'Token audience mismatch' }, 401);
      }
      if (!info.sub || !info.email) {
        return jsonResponse({ success: false, error: 'Google token missing email' }, 400);
      }
      const email = await upsertGoogleUser(
        sql,
        { sub: info.sub, email: info.email, name: info.name, picture: info.picture },
        env
      );
      const cookie = await buildSessionCookie(email, request, env);
      return jsonResponse({ success: true, email }, 200, { 'Set-Cookie': cookie });
    }

    if (action === 'auth') {
      const mode = String(body.mode || body.type || 'login');
      const email = String(body.email || '');
      const password = String(body.password || '');

      const result =
        mode === 'signup' || mode === 'register'
          ? await signupWithPassword(sql, email, password, env)
          : await loginWithPassword(sql, email, password);

      if (!result.success || !result.email) {
        return jsonResponse({ success: false, error: result.error || 'Authentication failed' }, 401);
      }

      const cookie = await buildSessionCookie(result.email, request, env);
      return jsonResponse({ success: true, email: result.email }, 200, { 'Set-Cookie': cookie });
    }

    if (action === 'user_profile') {
      if (!currentProfile) {
        return jsonResponse({
          success: true,
          is_guest: true,
          user: null,
          quota: await getQuotaSummary(sql, null, env),
          mcp_redirect_uri: `${getAppOrigin(request, env)}/api/mcp/oauth/callback`,
        });
      }
      return jsonResponse({
        success: true,
        is_guest: false,
        user: currentProfile,
        quota: await getQuotaSummary(sql, currentProfile.email, env),
        mcp_redirect_uri: `${getAppOrigin(request, env)}/api/mcp/oauth/callback`,
      });
    }

    if (action === 'get_quota') {
      const quota = await getQuotaSummary(sql, currentEmail, env);
      return jsonResponse({ success: true, ...quota });
    }

    if (action === 'set_tier') {
      const tier = String(body.tier || 'medium') as AiTier;
      if (!['light', 'medium', 'pro'].includes(tier)) {
        return jsonResponse({ success: false, error: 'Invalid tier' }, 400);
      }
      if (currentProfile) {
        await sql`UPDATE users SET selected_tier = ${tier} WHERE id = ${currentProfile.id}`;
      }
      return jsonResponse({ success: true, selected_tier: tier });
    }

    // ------------------------------------------------------------------
    // AI Query / RAG / Photo Analysis
    // ------------------------------------------------------------------
    if (action === 'query' || action === 'scan_image') {
      const question = String(body.question || body.prompt || body.query || '').trim();
      if (!question && !body.image) {
        return jsonResponse({ success: false, error: 'Question or image is required.' }, 400);
      }

      const tier = (['light', 'medium', 'pro'].includes(String(body.tier))
        ? String(body.tier)
        : currentProfile?.selected_tier || 'medium') as AiTier;

      const charge = await deductCredits(sql, currentEmail, tier, env);
      if (!charge.allowed) {
        return jsonResponse({ success: false, error: charge.error, quota_exceeded: true }, 402);
      }

      if (body.image) {
        const visionRes = await analyzePhotoCascade(
          sql,
          env,
          String(body.image),
          question || 'Analyze this image and answer any questions shown in it.',
          tier,
          currentProfile?.id ?? null
        );
        if (!visionRes.success) {
          return jsonResponse({ success: false, error: visionRes.error }, 502);
        }
        return jsonResponse({
          success: true,
          answer: visionRes.content,
          provider: visionRes.provider,
          model: visionRes.model,
          tier,
          credits_remaining: charge.remaining,
          sources: [],
        });
      }

      const bookId = body.book_id ? Number(body.book_id) : null;
      const matches = await searchBookChunks(sql, question, env, bookId, 6);

      const contextBlock = matches.length
        ? matches
            .map(
              (m, idx) =>
                `[Source ${idx + 1}: ${m.book_title || 'Book'} — ${m.chapter_title}]\n${m.chunk_text}`
            )
            .join('\n\n')
        : '';

      const systemPrompt = contextBlock
        ? `You are Verbose AI, a grounded literary and academic intelligence assistant. Answer accurately using the provided textbook/book sources whenever relevant, and cite the source numbers [Source 1], etc. If the sources do not cover the question, answer clearly and honestly.\n\nSOURCES:\n${contextBlock}`
        : `You are Verbose AI, an intelligent literary and academic assistant. Answer clearly, accurately, and concisely.`;

      const history = Array.isArray(body.history)
        ? (body.history as Array<{ role?: string; content?: string }>)
            .filter((h) => h.role && h.content)
            .slice(-8)
            .map((h) => ({
              role: (h.role === 'assistant' ? 'assistant' : 'user') as 'user' | 'assistant',
              content: String(h.content),
            }))
        : [];

      const messages: ChatMessage[] = [
        { role: 'system', content: systemPrompt },
        ...history,
        { role: 'user', content: question },
      ];

      const aiRes = await chatCascade(sql, env, messages, tier, currentProfile?.id ?? null);
      if (!aiRes.success) {
        return jsonResponse({ success: false, error: aiRes.error }, 502);
      }

      return jsonResponse({
        success: true,
        answer: aiRes.content,
        provider: aiRes.provider,
        model: aiRes.model,
        tier,
        credits_remaining: charge.remaining,
        sources: matches.map((m) => ({
          id: m.id,
          book_id: m.book_id,
          book_title: m.book_title,
          chapter_title: m.chapter_title,
          similarity: m.similarity,
          excerpt: m.chunk_text.slice(0, 240),
        })),
      });
    }

    if (action === 'analyze_photo') {
      const image = String(body.image || '');
      if (!image) {
        return jsonResponse({ success: false, error: 'Image is required' }, 400);
      }
      const tier = (currentProfile?.selected_tier || 'medium') as AiTier;
      const charge = await deductCredits(sql, currentEmail, tier, env);
      if (!charge.allowed) {
        return jsonResponse({ success: false, error: charge.error }, 402);
      }
      const res = await analyzePhotoCascade(
        sql,
        env,
        image,
        String(body.prompt || ''),
        tier,
        currentProfile?.id ?? null
      );
      return jsonResponse(res, res.success ? 200 : 502);
    }

    // ------------------------------------------------------------------
    // Telebirr Payment Submission
    // ------------------------------------------------------------------
    if (action === 'verify_telebirr') {
      if (!currentProfile) {
        return jsonResponse({ success: false, error: 'Sign in required' }, 401);
      }
      const txId = String(body.transaction_id || body.tx_id || '').trim();
      const amount = Number(body.amount || 0);
      if (!txId) {
        return jsonResponse({ success: false, error: 'Transaction ID is required' }, 400);
      }
      await sql`
        INSERT INTO telebirr_payments (user_id, transaction_id, amount, status)
        VALUES (${currentProfile.id}, ${txId}, ${amount}, 'pending')
        ON CONFLICT DO NOTHING
      `;
      return jsonResponse({
        success: true,
        status: 'pending',
        message: 'Payment submitted for verification.',
      });
    }

    // ------------------------------------------------------------------
    // MCP Server Config Endpoints
    // ------------------------------------------------------------------
    if (action === 'mcp_servers') {
      const servers = await sql`
        SELECT id, name, endpoint_url, is_enabled, auth_type, created_at
        FROM mcp_servers
        ORDER BY id DESC
      `;
      return jsonResponse({ success: true, servers });
    }

    if (action === 'mcp_internal_tools') {
      return jsonResponse({
        success: true,
        tools: [
          { name: 'search_passages', description: 'Semantic vector search across indexed books' },
          { name: 'list_books', description: 'List available books in the Verbose AI library' },
          { name: 'ask_book', description: 'Ask a grounded question against a specific book' },
          { name: 'create_flashcards', description: 'Generate study flashcards from a topic' },
          { name: 'create_test', description: 'Generate a practice quiz' },
        ],
      });
    }

    // ------------------------------------------------------------------
    // Admin Endpoints
    // ------------------------------------------------------------------
    if (
      [
        'ingest_book',
        'delete_book',
        'get_book_chunks',
        'backfill_embeddings',
        'get_admin_stats',
        'admin_ai_overview',
        'admin_ai_summary',
        'admin_usage',
        'admin_purge_analytics',
        'admin_list_pending_telebirr',
        'admin_approve_telebirr',
        'admin_reject_telebirr',
        'save_mcp_server',
        'delete_mcp_server',
        'toggle_mcp_server',
        'save_mcp_oauth_settings',
      ].includes(action)
    ) {
      if (!isAdmin) {
        return jsonResponse({ success: false, error: 'Admin authorization required' }, 403);
      }

      if (action === 'ingest_book') {
        const title = String(body.title || '').trim();
        const author = String(body.author || 'Unknown').trim();
        const description = String(body.description || '').trim();
        const chunks = Array.isArray(body.chunks)
          ? (body.chunks as Array<{
              chapter_title?: string;
              section_number?: number;
              chunk_text: string;
              chunk_index?: number;
            }>)
          : [];
        if (!title || !chunks.length) {
          return jsonResponse({ success: false, error: 'Title and chunks are required' }, 400);
        }
        const res = await ingestBookChunks(sql, title, author, description, chunks, env);
        return jsonResponse({ success: true, ...res });
      }

      if (action === 'delete_book') {
        const bookId = Number(body.book_id || url.searchParams.get('book_id'));
        const ok = await deleteBook(sql, bookId);
        return jsonResponse({ success: ok });
      }

      if (action === 'get_book_chunks') {
        const bookId = Number(url.searchParams.get('book_id') || body.book_id);
        const chunks = await getBookChunks(sql, bookId);
        return jsonResponse({ success: true, chunks });
      }

      if (action === 'backfill_embeddings') {
        const missing = (await sql`
          SELECT id, chunk_text FROM book_chunks WHERE embedding IS NULL ORDER BY id ASC LIMIT 20
        `) as Array<{ id: number; chunk_text: string }>;
        if (!missing.length) {
          return jsonResponse({ success: true, updated: 0, remaining: 0 });
        }
        const vectors = await embedBatch(
          missing.map((m) => m.chunk_text),
          env
        );
        let updated = 0;
        if (vectors) {
          for (let i = 0; i < missing.length; i++) {
            if (vectors[i]) {
              const lit = toVectorLiteral(vectors[i]);
              await sql`UPDATE book_chunks SET embedding = ${lit}::vector WHERE id = ${missing[i].id}`;
              updated++;
            }
          }
        }
        return jsonResponse({ success: true, updated });
      }

      if (action === 'get_admin_stats' || action === 'admin_ai_overview') {
        const [booksCount] = (await sql`SELECT COUNT(*)::int AS count FROM books`) as Array<{ count: number }>;
        const [chunksCount] = (await sql`
          SELECT COUNT(*)::int AS total, COUNT(embedding)::int AS embedded FROM book_chunks
        `) as Array<{ total: number; embedded: number }>;
        const [usersCount] = (await sql`SELECT COUNT(*)::int AS count FROM users`) as Array<{ count: number }>;
        const byProvider = await sql`
          SELECT provider,
                 COUNT(*)::int AS total_requests,
                 SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END)::int AS successes,
                 ROUND(AVG(latency_ms))::int AS avg_latency_ms
          FROM ai_usage_log
          WHERE ts > NOW() - INTERVAL '24 hours'
          GROUP BY provider
        `;
        return jsonResponse({
          success: true,
          books: booksCount?.count ?? 0,
          chunks_total: chunksCount?.total ?? 0,
          chunks_embedded: chunksCount?.embedded ?? 0,
          users: usersCount?.count ?? 0,
          providers_24h: byProvider,
        });
      }

      if (action === 'admin_usage') {
        const events = await sql`
          SELECT event_type, COUNT(*)::int AS count
          FROM analytics_events
          WHERE ts > NOW() - INTERVAL '7 days'
          GROUP BY event_type
          ORDER BY count DESC
        `;
        return jsonResponse({ success: true, events });
      }

      if (action === 'admin_purge_analytics') {
        await sql`DELETE FROM analytics_events WHERE ts < NOW() - INTERVAL '30 days'`;
        return jsonResponse({ success: true });
      }

      if (action === 'admin_ai_summary') {
        const range = url.searchParams.get('range') || '24h';
        const recent = await sql`
          SELECT provider, status, COUNT(*)::int AS count
          FROM ai_usage_log
          WHERE ts > NOW() - INTERVAL '24 hours'
          GROUP BY provider, status
        `;
        return jsonResponse({ success: true, range, summary: JSON.stringify(recent) });
      }
    }

    return jsonResponse({ success: false, error: `Unknown action: ${action}` }, 400);
  } catch (e) {
    return jsonResponse(
      { success: false, error: e instanceof Error ? e.message : 'Internal server error' },
      500
    );
  }
};
