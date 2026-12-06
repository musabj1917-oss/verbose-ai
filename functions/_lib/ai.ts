import type { SqlClient } from './db';
import type { Env } from './env';

export type AiTier = 'light' | 'medium' | 'pro';

export interface ChatMessage {
  role: 'system' | 'user' | 'assistant';
  content: string | Array<{ type: string; text?: string; image_url?: { url: string } }>;
}

interface ProviderCandidate {
  provider: 'groq' | 'nvidia' | 'openrouter' | 'gemini';
  model: string;
}

const TIER_CASCADE: Record<AiTier, ProviderCandidate[]> = {
  light: [
    { provider: 'groq', model: 'llama-3.1-8b-instant' },
    { provider: 'openrouter', model: 'meta-llama/llama-3.2-3b-instruct:free' },
    { provider: 'gemini', model: 'gemini-2.0-flash-lite' },
  ],
  medium: [
    { provider: 'groq', model: 'qwen/qwen3-32b' },
    { provider: 'groq', model: 'llama-3.3-70b-versatile' },
    { provider: 'nvidia', model: 'nvidia/llama-3.3-nemotron-super-49b-v1' },
    { provider: 'openrouter', model: 'google/gemma-3-27b-it:free' },
    { provider: 'gemini', model: 'gemini-2.0-flash' },
  ],
  pro: [
    { provider: 'groq', model: 'llama-3.3-70b-versatile' },
    { provider: 'nvidia', model: 'deepseek-ai/deepseek-r1' },
    { provider: 'openrouter', model: 'deepseek/deepseek-r1:free' },
    { provider: 'gemini', model: 'gemini-2.5-pro' },
  ],
};

function getProviderUrlAndKey(
  provider: ProviderCandidate['provider'],
  env: Env
): { url: string; apiKey: string | undefined; headers: Record<string, string> } {
  const referer = env.APP_URL || 'https://verboseai.pages.dev';
  switch (provider) {
    case 'groq':
      return {
        url: 'https://api.groq.com/openai/v1/chat/completions',
        apiKey: env.GROQ_API_KEY,
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${env.GROQ_API_KEY}`,
        },
      };
    case 'nvidia':
      return {
        url: 'https://integrate.api.nvidia.com/v1/chat/completions',
        apiKey: env.NVIDIA_API_KEY,
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${env.NVIDIA_API_KEY}`,
        },
      };
    case 'openrouter':
      return {
        url: 'https://openrouter.ai/api/v1/chat/completions',
        apiKey: env.OPENROUTER_API_KEY,
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${env.OPENROUTER_API_KEY}`,
          'HTTP-Referer': referer,
          'X-Title': 'Verbose AI',
        },
      };
    case 'gemini':
      return {
        url: 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
        apiKey: env.GEMINI_API_KEY,
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${env.GEMINI_API_KEY}`,
        },
      };
  }
}

export async function logAiUsage(
  sql: SqlClient,
  entry: {
    provider: string;
    model: string;
    tier: AiTier;
    userId: number | null;
    status: 'success' | 'error';
    httpCode: number;
    latencyMs: number;
    tokensIn?: number;
    tokensOut?: number;
    errorType?: string | null;
  }
): Promise<void> {
  try {
    await sql`
      INSERT INTO ai_usage_log (provider, model, tier, user_id, status, http_code, latency_ms, tokens_in, tokens_out, error_type)
      VALUES (
        ${entry.provider},
        ${entry.model},
        ${entry.tier},
        ${entry.userId},
        ${entry.status},
        ${entry.httpCode},
        ${entry.latencyMs},
        ${entry.tokensIn ?? 0},
        ${entry.tokensOut ?? 0},
        ${entry.errorType ?? null}
      )
    `;
  } catch {
    // Non-fatal
  }
}

export async function chatCascade(
  sql: SqlClient,
  env: Env,
  messages: ChatMessage[],
  tier: AiTier = 'medium',
  userId: number | null = null,
  temperature = 0.3,
  maxTokens = 2048
): Promise<{
  success: boolean;
  content?: string;
  provider?: string;
  model?: string;
  error?: string;
}> {
  const candidates = TIER_CASCADE[tier] || TIER_CASCADE.medium;
  const errors: string[] = [];

  for (const cand of candidates) {
    const { url, apiKey, headers } = getProviderUrlAndKey(cand.provider, env);
    if (!apiKey) continue;

    const start = Date.now();
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers,
        body: JSON.stringify({
          model: cand.model,
          messages,
          temperature,
          max_tokens: maxTokens,
        }),
      });
      const latencyMs = Date.now() - start;
      if (!res.ok) {
        const errText = await res.text().catch(() => '');
        errors.push(`${cand.provider}/${cand.model} (${res.status})`);
        await logAiUsage(sql, {
          provider: cand.provider,
          model: cand.model,
          tier,
          userId,
          status: 'error',
          httpCode: res.status,
          latencyMs,
          errorType: errText.slice(0, 90),
        });
        continue;
      }

      const data = (await res.json()) as {
        choices?: Array<{ message?: { content?: string } }>;
        usage?: { prompt_tokens?: number; completion_tokens?: number };
      };
      const content = data.choices?.[0]?.message?.content;
      if (!content) {
        errors.push(`${cand.provider}/${cand.model} (empty)`);
        continue;
      }

      await logAiUsage(sql, {
        provider: cand.provider,
        model: cand.model,
        tier,
        userId,
        status: 'success',
        httpCode: 200,
        latencyMs,
        tokensIn: data.usage?.prompt_tokens ?? 0,
        tokensOut: data.usage?.completion_tokens ?? 0,
      });

      return {
        success: true,
        content,
        provider: cand.provider,
        model: cand.model,
      };
    } catch (e) {
      errors.push(`${cand.provider}/${cand.model}: ${e instanceof Error ? e.message : 'network error'}`);
    }
  }

  return {
    success: false,
    error: errors.length ? `All AI providers failed: ${errors.join(', ')}` : 'No AI provider API keys configured.',
  };
}

export async function analyzePhotoCascade(
  sql: SqlClient,
  env: Env,
  imageDataUrl: string,
  prompt: string,
  tier: AiTier = 'medium',
  userId: number | null = null
): Promise<{ success: boolean; content?: string; provider?: string; model?: string; error?: string }> {
  const visionCandidates: ProviderCandidate[] = [
    { provider: 'groq', model: 'meta-llama/llama-4-scout-17b-16e-instruct' },
    { provider: 'openrouter', model: 'google/gemma-3-27b-it:free' },
    { provider: 'gemini', model: 'gemini-2.0-flash' },
  ];

  const messages: ChatMessage[] = [
    {
      role: 'user',
      content: [
        { type: 'text', text: prompt || 'Analyze this image thoroughly and transcribe any visible text.' },
        { type: 'image_url', image_url: { url: imageDataUrl } },
      ],
    },
  ];

  for (const cand of visionCandidates) {
    const { url, apiKey, headers } = getProviderUrlAndKey(cand.provider, env);
    if (!apiKey) continue;

    const start = Date.now();
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers,
        body: JSON.stringify({
          model: cand.model,
          messages,
          temperature: 0.2,
          max_tokens: 2048,
        }),
      });
      const latencyMs = Date.now() - start;
      if (!res.ok) {
        await logAiUsage(sql, {
          provider: cand.provider,
          model: cand.model,
          tier,
          userId,
          status: 'error',
          httpCode: res.status,
          latencyMs,
          errorType: `vision_${res.status}`,
        });
        continue;
      }
      const data = (await res.json()) as {
        choices?: Array<{ message?: { content?: string } }>;
      };
      const content = data.choices?.[0]?.message?.content;
      if (content) {
        await logAiUsage(sql, {
          provider: cand.provider,
          model: cand.model,
          tier,
          userId,
          status: 'success',
          httpCode: 200,
          latencyMs,
        });
        return { success: true, content, provider: cand.provider, model: cand.model };
      }
    } catch {
      // continue to next
    }
  }

  return { success: false, error: 'All vision providers failed or no keys configured.' };
}
