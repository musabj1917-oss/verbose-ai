import { neon, type NeonQueryFunction } from '@neondatabase/serverless';
import type { Env } from './env';

export type SqlClient = NeonQueryFunction<false, false>;

export function getDb(env: Env): SqlClient {
  if (!env.DATABASE_URL) {
    throw new Error('DATABASE_URL is not configured');
  }
  return neon(env.DATABASE_URL);
}

export async function ensureVectorExtension(sql: SqlClient): Promise<void> {
  await sql`CREATE EXTENSION IF NOT EXISTS vector`;
}
