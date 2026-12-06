import type { Env } from './env';

const DIMS = 768;
const MODEL = 'gemini-embedding-2';

function normalizeVector(v: number[]): number[] {
  let norm = 0;
  for (const x of v) norm += x * x;
  norm = Math.sqrt(norm) || 1;
  return v.map((x) => x / norm);
}

export function toVectorLiteral(v: number[]): string {
  return '[' + v.map((x) => x.toFixed(6)).join(',') + ']';
}

export async function embedBatch(texts: string[], env: Env): Promise<number[][] | null> {
  if (!texts.length) return [];
  const apiKey = env.GEMINI_API_KEY;
  if (!apiKey) return null;

  const requests = texts.map((t) => ({
    model: `models/${MODEL}`,
    content: { parts: [{ text: String(t).slice(0, 8000) }] },
    outputDimensionality: DIMS,
  }));

  const url = `https://generativelanguage.googleapis.com/v1beta/models/${MODEL}:batchEmbedContents?key=${encodeURIComponent(apiKey)}`;

  for (let attempt = 1; attempt <= 3; attempt++) {
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json; charset=utf-8' },
        body: JSON.stringify({ requests }),
      });

      if (res.ok) {
        const data = (await res.json()) as { embeddings?: Array<{ values?: number[] }> };
        if (Array.isArray(data.embeddings) && data.embeddings.length === texts.length) {
          const out: number[][] = [];
          let valid = true;
          for (const e of data.embeddings) {
            if (!Array.isArray(e.values) || e.values.length !== DIMS) {
              valid = false;
              break;
            }
            out.push(normalizeVector(e.values));
          }
          if (valid) return out;
        }
      }

      if (attempt < 3) {
        const delayMs = res.status === 429 ? 1500 * attempt : 500 * attempt;
        await new Promise((r) => setTimeout(r, delayMs));
      }
    } catch {
      if (attempt < 3) {
        await new Promise((r) => setTimeout(r, 500 * attempt));
      }
    }
  }

  return null;
}

export async function embedOne(text: string, env: Env): Promise<number[] | null> {
  const res = await embedBatch([text], env);
  return res ? res[0] : null;
}
