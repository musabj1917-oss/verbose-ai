import type { SqlClient } from './db';
import type { Env } from './env';
import { embedBatch, embedOne, toVectorLiteral } from './embedder';

export interface BookRow {
  id: number;
  title: string;
  author: string;
  description: string | null;
  chunks_count: number;
  is_active: boolean;
  created_at: string;
}

export interface BookChunkMatch {
  id: number;
  book_id: number;
  book_title?: string;
  chapter_title: string;
  section_number: number;
  chunk_text: string;
  chunk_index: number;
  similarity?: number;
}

export async function getBooks(sql: SqlClient): Promise<BookRow[]> {
  return (await sql`
    SELECT id, title, author, description, chunks_count, is_active, created_at
    FROM books
    WHERE COALESCE(is_active, true) = true
    ORDER BY id DESC
  `) as BookRow[];
}

export async function deleteBook(sql: SqlClient, bookId: number): Promise<boolean> {
  const res = (await sql`DELETE FROM books WHERE id = ${bookId} RETURNING id`) as Array<{ id: number }>;
  return res.length > 0;
}

export async function getBookChunks(sql: SqlClient, bookId: number, limit = 50, offset = 0) {
  return await sql`
    SELECT id, book_id, chapter_title, section_number, chunk_text, chunk_index,
           (embedding IS NOT NULL) AS has_embedding
    FROM book_chunks
    WHERE book_id = ${bookId}
    ORDER BY chunk_index ASC, id ASC
    LIMIT ${limit} OFFSET ${offset}
  `;
}

export async function searchBookChunks(
  sql: SqlClient,
  query: string,
  env: Env,
  bookId?: number | null,
  limit = 6
): Promise<BookChunkMatch[]> {
  const vec = await embedOne(query, env);
  if (vec) {
    const lit = toVectorLiteral(vec);
    if (bookId && bookId > 0) {
      return (await sql`
        SELECT c.id, c.book_id, b.title AS book_title, c.chapter_title, c.section_number,
               c.chunk_text, c.chunk_index,
               1 - (c.embedding <=> ${lit}::vector) AS similarity
        FROM book_chunks c
        JOIN books b ON b.id = c.book_id
        WHERE c.book_id = ${bookId} AND c.embedding IS NOT NULL
        ORDER BY c.embedding <=> ${lit}::vector ASC
        LIMIT ${limit}
      `) as BookChunkMatch[];
    }
    return (await sql`
      SELECT c.id, c.book_id, b.title AS book_title, c.chapter_title, c.section_number,
             c.chunk_text, c.chunk_index,
             1 - (c.embedding <=> ${lit}::vector) AS similarity
      FROM book_chunks c
      JOIN books b ON b.id = c.book_id
      WHERE COALESCE(b.is_active, true) = true AND c.embedding IS NOT NULL
      ORDER BY c.embedding <=> ${lit}::vector ASC
      LIMIT ${limit}
    `) as BookChunkMatch[];
  }

  // Fallback keyword search when embeddings are unavailable
  const pattern = `%${query.trim().slice(0, 120)}%`;
  if (bookId && bookId > 0) {
    return (await sql`
      SELECT c.id, c.book_id, b.title AS book_title, c.chapter_title, c.section_number,
             c.chunk_text, c.chunk_index, 0.5 AS similarity
      FROM book_chunks c
      JOIN books b ON b.id = c.book_id
      WHERE c.book_id = ${bookId} AND c.chunk_text ILIKE ${pattern}
      ORDER BY c.chunk_index ASC
      LIMIT ${limit}
    `) as BookChunkMatch[];
  }
  return (await sql`
    SELECT c.id, c.book_id, b.title AS book_title, c.chapter_title, c.section_number,
           c.chunk_text, c.chunk_index, 0.5 AS similarity
    FROM book_chunks c
    JOIN books b ON b.id = c.book_id
    WHERE COALESCE(b.is_active, true) = true AND c.chunk_text ILIKE ${pattern}
    ORDER BY c.chunk_index ASC
    LIMIT ${limit}
  `) as BookChunkMatch[];
}

export async function ingestBookChunks(
  sql: SqlClient,
  title: string,
  author: string,
  description: string,
  chunks: Array<{ chapter_title?: string; section_number?: number; chunk_text: string; chunk_index?: number }>,
  env: Env
): Promise<{ book_id: number; inserted: number; embedded: number }> {
  const insertedBook = (await sql`
    INSERT INTO books (title, author, description, chunks_count, is_active)
    VALUES (${title}, ${author || 'Unknown'}, ${description || ''}, ${chunks.length}, true)
    RETURNING id
  `) as Array<{ id: number }>;

  const bookId = insertedBook[0].id;
  let embedded = 0;

  const batchSize = 20;
  for (let i = 0; i < chunks.length; i += batchSize) {
    const slice = chunks.slice(i, i + batchSize);
    const vectors = await embedBatch(
      slice.map((c) => c.chunk_text),
      env
    );
    for (let j = 0; j < slice.length; j++) {
      const c = slice[j];
      const vec = vectors && vectors[j] ? toVectorLiteral(vectors[j]) : null;
      if (vec) {
        embedded++;
        await sql`
          INSERT INTO book_chunks (book_id, chapter_title, section_number, chunk_text, chunk_index, embedding)
          VALUES (
            ${bookId},
            ${c.chapter_title || 'Section 1'},
            ${c.section_number ?? 1},
            ${c.chunk_text},
            ${c.chunk_index ?? i + j + 1},
            ${vec}::vector
          )
        `;
      } else {
        await sql`
          INSERT INTO book_chunks (book_id, chapter_title, section_number, chunk_text, chunk_index)
          VALUES (
            ${bookId},
            ${c.chapter_title || 'Section 1'},
            ${c.section_number ?? 1},
            ${c.chunk_text},
            ${c.chunk_index ?? i + j + 1}
          )
        `;
      }
    }
  }

  return { book_id: bookId, inserted: chunks.length, embedded };
}
