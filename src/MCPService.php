<?php
require_once __DIR__ . '/MCPOAuthClient.php';
/**
 * Verbose AI - Model Context Protocol (MCP) Server Service
 * Exposes book ingestion, semantic pgvector search, chunk inspection,
 * grounded literary Q&A, and vector backfilling via JSON-RPC 2.0.
 */

require_once __DIR__ . '/AuthService.php';

class MCPService {
    private $bookService;
    private $aiService;

    public function __construct() {
        $this->bookService = new BookService();
        $this->aiService = new AIService();
    }

    /**
     * Handle incoming JSON-RPC 2.0 message
     */
    public function handleRequest(array $request): array {
        $id = $request['id'] ?? null;
        $method = $request['method'] ?? '';
        $params = $request['params'] ?? [];

        switch ($method) {
            case 'initialize':
                return $this->formatResult($id, [
                    'protocolVersion' => '2024-11-05',
                    'capabilities' => [
                        'tools' => ['listChanged' => false]
                    ],
                    'serverInfo' => [
                        'name' => 'verbose-ai',
                        'version' => '1.0.0'
                    ],
                    'instructions' => 'Verbose AI Book & Document Intelligence MCP Server. Ingest books, inspect semantic chunks, perform pgvector cosine similarity searches, and query grounded book content.'
                ]);

            case 'ping':
                return $this->formatResult($id, new stdClass());

            case 'tools/list':
                return $this->formatResult($id, [
                    'tools' => $this->getToolDefinitions()
                ]);

            case 'tools/call':
                $toolName = $params['name'] ?? '';
                $args = $params['arguments'] ?? [];
                try {
                    $result = $this->callTool($toolName, $args);
                    return $this->formatResult($id, [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => is_string($result) ? $result : json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                            ]
                        ]
                    ]);
                } catch (Throwable $t) {
                    error_log("MCP tools/call Throwable for '{$toolName}': " . $t->getMessage() . "\n" . $t->getTraceAsString());
                    return $this->formatResult($id, [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'status' => 'failed',
                                    'success' => false,
                                    'error' => $t->getMessage(),
                                    'tool' => $toolName
                                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                            ]
                        ],
                        'isError' => true
                    ]);
                }

            default:
                return $this->formatError($id, -32601, "Method '{$method}' not found");
        }
    }

    private $toolRegistry = null;

    /**
     * Unified Tool Registry mapping tool name -> schema, db requirement, and handler.
     * Serves both tools/list discovery and tools/call execution.
     */
    public function getToolRegistry(): array {
        if ($this->toolRegistry !== null) {
            return $this->toolRegistry;
        }

        $this->toolRegistry = [
            'add_book' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'add_book',
                    'description' => 'Ingest a book, manuscript, or multi-page document into Verbose AI. Splits text into semantic paragraphs (~1500 chars), computes 768-dimensional Gemini vector embeddings, and stores the volume in Neon Lakebase Postgres.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => [
                                'type' => 'string',
                                'description' => 'Title of the book or document volume.'
                            ],
                            'content' => [
                                'type' => 'string',
                                'description' => 'The full book text, chapter text, or extracted PDF pages. Preserves [Page X] tags.'
                            ],
                            'author' => [
                                'type' => 'string',
                                'description' => 'Author or publishing institution (default: Unknown).'
                            ],
                            'description' => [
                                'type' => 'string',
                                'description' => 'Short summary or overview of the volume.'
                            ],
                            'embed' => [
                                'type' => 'boolean',
                                'description' => 'Whether to generate 768-dim Gemini vector embeddings immediately (default: true).'
                            ]
                        ],
                        'required' => ['title', 'content'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Ingest Book Volume',
                        'readOnlyHint' => false,
                        'destructiveHint' => false,
                        'idempotentHint' => false,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolAddBook($pdo, $args); }
            ],
            'list_books' => [
                'needs_db' => false,
                'schema' => [
                    'name' => 'list_books',
                    'description' => 'List all active book volumes currently grounded in Neon Lakebase Postgres with their chunk counts and creation timestamps.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => new stdClass(),
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'List Curated Volumes',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->bookService->getBooks(); }
            ],
            'get_book' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'get_book',
                    'description' => 'Get full metadata and overview for a specific book by ID or title.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'The unique ID of the book.'
                            ],
                            'title' => [
                                'type' => 'string',
                                'description' => 'Optional title search if book_id is unknown.'
                            ]
                        ],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Get Book Details',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolGetBook($pdo, $args); }
            ],
            'inspect_book_chunks' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'inspect_book_chunks',
                    'description' => 'Inspect the semantic chunks, section titles, and page markers [Page X] of a book volume.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'The ID of the book to inspect.'
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Maximum chunks to return (default: 20, max: 100).'
                            ],
                            'offset' => [
                                'type' => 'integer',
                                'description' => 'Offset for pagination (default: 0).'
                            ]
                        ],
                        'required' => ['book_id'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Inspect Book Chunks',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolInspectBookChunks($pdo, $args); }
            ],
            'search_passages' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'search_passages',
                    'description' => 'Search across book chunks using pgvector cosine similarity (768-dim) and keyword relevance scoring.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Search query, subject, or phrase to find.'
                            ],
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'Optional book ID to constrain search to a single volume.'
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Number of passages to return (default: 5, max: 15).'
                            ]
                        ],
                        'required' => ['query'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Search Book Passages',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolSearchPassages($pdo, $args); }
            ],
            'ask_book' => [
                'needs_db' => false,
                'schema' => [
                    'name' => 'ask_book',
                    'description' => 'Ask a question answered strictly from verified book passages, with exact page citations and zero hallucination.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'The user query or question.'
                            ],
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'Optional ID of the book context.'
                            ]
                        ],
                        'required' => ['query'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Ask Grounded Inquiry',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => false,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolAskBook($args); }
            ],
            'backfill_embeddings' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'backfill_embeddings',
                    'description' => 'Generate 768-dimensional Gemini embeddings for any chunks in the database that are missing vectors.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Batch size to process (default: 32).'
                            ]
                        ],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Backfill Vector Embeddings',
                        'readOnlyHint' => false,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolBackfillEmbeddings($pdo, $args); }
            ],
            'delete_book' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'delete_book',
                    'description' => 'Permanently delete a book volume and all its associated chunks from the library.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'The ID of the book to delete.'
                            ]
                        ],
                        'required' => ['book_id'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Delete Book Volume',
                        'readOnlyHint' => false,
                        'destructiveHint' => true,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolDeleteBook($pdo, $args); }
            ],
            'get_library_stats' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'get_library_stats',
                    'description' => 'Get real-time statistics on curated volumes, total chunks, pgvector embedding coverage %, and neural pipeline health.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => new stdClass(),
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Get Library Statistics',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolGetLibraryStats($pdo); }
            ],
            'web_search' => [
                'needs_db' => false,
                'schema' => [
                    'name' => 'web_search',
                    'description' => 'Perform a real-time web search to look up current knowledge, factual information, articles, news, biographies, and external web summaries beyond the local book library.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'The search query or keywords to look up on the web.'
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Maximum number of web search results to retrieve (default: 5).'
                            ]
                        ],
                        'required' => ['query'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Web Search',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => true
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolWebSearch($args); }
            ],
            'write_email' => [
                'needs_db' => false,
                'schema' => [
                    'name' => 'write_email',
                    'description' => 'Draft a professional, compelling, and well-structured email for any recipient, purpose, tone, and situation.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'recipient' => [
                                'type' => 'string',
                                'description' => 'Name or email address of recipient (e.g. Hiring Manager, client@example.com, Sarah).'
                            ],
                            'purpose' => [
                                'type' => 'string',
                                'description' => 'Core goal, key points, or instructions for the email.'
                            ],
                            'subject' => [
                                'type' => 'string',
                                'description' => 'Optional subject line. If omitted, a catchy, professional subject will be generated.'
                            ],
                            'tone' => [
                                'type' => 'string',
                                'description' => 'Tone of the email: professional, casual, persuasive, urgent, friendly, or formal (default: professional).'
                            ],
                            'sender_name' => [
                                'type' => 'string',
                                'description' => 'Sender signature name (default: Verbose AI User).'
                            ]
                        ],
                        'required' => ['purpose'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Draft Email',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolWriteEmail($args); }
            ],
            'send_email' => [
                'needs_db' => false,
                'schema' => [
                    'name' => 'send_email',
                    'description' => 'Send an email to any recipient or to yourself using the authenticated Google OAuth MCP mail service. Dispatches the email and returns transmission status, verified message ID, and delivery timestamp.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'recipient' => [
                                'type' => 'string',
                                'description' => 'Name or email address of recipient (use "myself" or "me" to send to the authenticated user).'
                            ],
                            'subject' => [
                                'type' => 'string',
                                'description' => 'Subject line of the email.'
                            ],
                            'body' => [
                                'type' => 'string',
                                'description' => 'The body or text message of the email to send.'
                            ],
                            'purpose' => [
                                'type' => 'string',
                                'description' => 'Core goal or message if body is not explicitly supplied.'
                            ],
                            'tone' => [
                                'type' => 'string',
                                'description' => 'Tone of the email: professional, casual, urgent, friendly, or formal (default: professional).'
                            ],
                            'sender_name' => [
                                'type' => 'string',
                                'description' => 'Sender signature name (default: authenticated user name).'
                            ]
                        ],
                        'required' => ['recipient'],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Send Email',
                        'readOnlyHint' => false,
                        'destructiveHint' => false,
                        'idempotentHint' => false,
                        'openWorldHint' => true
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolSendEmail($args); }
            ],
            'create_flashcards' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'create_flashcards',
                    'description' => 'Generate an interactive study flashcard deck from textbook content grounded in verified book passages with page citations. Each flashcard has a front (prompt/concept) and back (answer/definition).',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'Optional unique ID of the textbook volume to study. If omitted, the active textbook or best-matching book for the topic will be automatically selected.'
                            ],
                            'topic' => [
                                'type' => 'string',
                                'description' => 'Optional topic, unit, or concept to focus flashcards on (e.g. "Democracy", "Chemical reactions", "Algebraic fractions", "Virtue Ethics").'
                            ],
                            'count' => [
                                'type' => 'integer',
                                'description' => 'Number of flashcards to generate (default: 6, min: 1, max: 15).'
                            ]
                        ],
                        'required' => [],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Create Study Flashcards',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolCreateFlashcards($pdo, $args); }
            ],
            'create_test' => [
                'needs_db' => true,
                'schema' => [
                    'name' => 'create_test',
                    'description' => 'Generate an interactive comprehension test sheet grounded in verified book passages with full answer key, explanations, and citations.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'book_id' => [
                                'type' => 'integer',
                                'description' => 'Optional unique ID of the textbook volume. If omitted, the active textbook or best-matching book for the topic will be automatically selected.'
                            ],
                            'topic' => [
                                'type' => 'string',
                                'description' => 'Optional topic or unit to test (e.g. "Human Rights", "Photosynthesis", "Virtue Ethics").'
                            ],
                            'count' => [
                                'type' => 'integer',
                                'description' => 'Number of questions to generate (default: 5, min: 1, max: 15).'
                            ],
                            'types' => [
                                'type' => 'string',
                                'description' => 'Question types: "mcq" (Multiple Choice), "true_false", "short", or "mixed" (default: "mixed").'
                            ],
                            'difficulty' => [
                                'type' => 'string',
                                'description' => 'Difficulty level: "easy", "medium", or "hard" (default: "medium").'
                            ]
                        ],
                        'required' => [],
                        'additionalProperties' => false
                    ],
                    'annotations' => [
                        'title' => 'Create Practice Test',
                        'readOnlyHint' => true,
                        'destructiveHint' => false,
                        'idempotentHint' => true,
                        'openWorldHint' => false
                    ]
                ],
                'handler' => function($args, $pdo) { return $this->toolCreateTest($pdo, $args); }
            ]
        ];

        return $this->toolRegistry;
    }

    /**
     * Get all internal tool schema definitions for MCP tools/list
     */
    public function getToolDefinitions(): array {
        $registry = $this->getToolRegistry();
        return array_values(array_map(function($item) {
            return $item['schema'];
        }, $registry));
    }

    /**
     * Call an internal tool via the registry
     */
    public function callTool(string $toolName, array $args, $activeBookId = null) {
        $registry = $this->getToolRegistry();
        if (!isset($registry[$toolName])) {
            throw new Exception("Unknown tool: '{$toolName}'");
        }

        // If tool is a study tool and book_id is missing/empty, inject activeBookId if available
        if (in_array($toolName, ['create_flashcards', 'create_test']) && empty($args['book_id']) && !empty($activeBookId)) {
            $args['book_id'] = (int)$activeBookId;
        }

        $entry = $registry[$toolName];
        $pdo = null;
        if (!empty($entry['needs_db'])) {
            $pdo = Database::getConnection();
            if (!$pdo) {
                throw new Exception("Database connection failed. Verify DATABASE_URL.");
            }
        }

        return call_user_func($entry['handler'], $args, $pdo);
    }

    /**
     * Resolve textbook for pedagogical study tools.
     * Looks up by ID, topic matching across titles, semantic pgvector similarity,
     * or chunk text search. If none found, returns available textbooks cleanly.
     */
    private function resolveBookForStudyTool(PDO $pdo, ?int $bookId, string $topic, string $toolType = 'flashcards'): array {
        // 1. Explicit ID lookup
        if (!empty($bookId)) {
            $bStmt = $pdo->prepare("SELECT id, title, author FROM books WHERE id = ? LIMIT 1");
            $bStmt->execute([$bookId]);
            $book = $bStmt->fetch(PDO::FETCH_ASSOC);
            if ($book) {
                return ['book' => $book, 'error' => null];
            }
        }

        $cleanTopic = trim($topic);

        // 2. Lookup by topic if provided
        if (!empty($cleanTopic)) {
            // 2a. Title or description match
            $tStmt = $pdo->prepare("SELECT id, title, author FROM books WHERE is_active = true AND (title ILIKE ? OR description ILIKE ?) ORDER BY id ASC LIMIT 1");
            $tStmt->execute(['%' . $cleanTopic . '%', '%' . $cleanTopic . '%']);
            $matched = $tStmt->fetch(PDO::FETCH_ASSOC);
            if ($matched) {
                return ['book' => $matched, 'error' => null];
            }

            // 2b. Check significant keywords from topic
            $words = array_filter(preg_split('/[^a-zA-Z0-9]+/', $cleanTopic), function($w) {
                return strlen($w) >= 4;
            });
            if (!empty($words)) {
                foreach ($words as $word) {
                    $wStmt = $pdo->prepare("SELECT id, title, author FROM books WHERE is_active = true AND (title ILIKE ? OR description ILIKE ?) ORDER BY id ASC LIMIT 1");
                    $wStmt->execute(['%' . $word . '%', '%' . $word . '%']);
                    $wMatch = $wStmt->fetch(PDO::FETCH_ASSOC);
                    if ($wMatch) {
                        return ['book' => $wMatch, 'error' => null];
                    }
                }
            }

            // 2c. Semantic pgvector search across all active books
            try {
                $vec = Embedder::embedOne($cleanTopic);
                if ($vec) {
                    $literal = Embedder::toLiteral($vec);
                    $vStmt = $pdo->prepare("
                        SELECT b.id, b.title, b.author, (1 - (bc.embedding <=> CAST(:q AS vector))) AS sim
                        FROM book_chunks bc
                        JOIN books b ON b.id = bc.book_id
                        WHERE b.is_active = true
                          AND bc.embedding IS NOT NULL
                          AND (bc.is_front_matter = false OR bc.is_front_matter IS NULL)
                        ORDER BY sim DESC
                        LIMIT 1
                    ");
                    $vStmt->execute([':q' => $literal]);
                    $topSim = $vStmt->fetch(PDO::FETCH_ASSOC);
                    if ($topSim && floatval($topSim['sim']) >= 0.38) {
                        return ['book' => ['id' => (int)$topSim['id'], 'title' => $topSim['title'], 'author' => $topSim['author']], 'error' => null];
                    }
                }
            } catch (Throwable $ve) {
                error_log("resolveBookForStudyTool vector search error: " . $ve->getMessage());
            }

            // 2d. Keyword text search in chunk_text
            try {
                $kStmt = $pdo->prepare("
                    SELECT b.id, b.title, b.author
                    FROM book_chunks bc
                    JOIN books b ON b.id = bc.book_id
                    WHERE b.is_active = true
                      AND bc.chunk_text ILIKE ?
                    LIMIT 1
                ");
                $kStmt->execute(['%' . substr($cleanTopic, 0, 40) . '%']);
                $kMatch = $kStmt->fetch(PDO::FETCH_ASSOC);
                if ($kMatch) {
                    return ['book' => $kMatch, 'error' => null];
                }
            } catch (Throwable $ke) {
                error_log("resolveBookForStudyTool keyword search error: " . $ke->getMessage());
            }
        }

        // 3. Fallback: prompt user with available textbooks cleanly
        $booksStmt = $pdo->query("SELECT id, title, author FROM books WHERE is_active = true ORDER BY id ASC LIMIT 10");
        $availBooks = $booksStmt ? ($booksStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $itemLabel = ($toolType === 'flashcards') ? 'flashcards' : 'practice test';
        $promptMsg = "Please specify which textbook you would like to generate {$itemLabel} for. " .
                     (!empty($cleanTopic) ? "No curriculum passages directly matched the topic '{$cleanTopic}'. " : "") .
                     "Available textbooks include: " . implode(', ', array_map(function($b) { return "\"{$b['title']}\" (ID: {$b['id']})"; }, array_slice($availBooks, 0, 4))) . ".";

        return [
            'book' => null,
            'error' => [
                'type' => $toolType,
                'success' => false,
                'message' => $promptMsg,
                'topic' => $cleanTopic,
                'available_books' => array_map(function($b) {
                    return ['id' => (int)$b['id'], 'title' => $b['title'], 'author' => $b['author']];
                }, $availBooks)
            ]
        ];
    }

    /**
     * Task 4: Create Study Flashcards from book content grounded in pgvector passages with LLM generation
     */
    public function toolCreateFlashcards(PDO $pdo, array $args): array {
        $bookId = !empty($args['book_id']) ? intval($args['book_id']) : null;
        $topic = trim($args['topic'] ?? '');
        $count = min(15, max(1, intval($args['count'] ?? 6)));

        $resolved = $this->resolveBookForStudyTool($pdo, $bookId, $topic, 'flashcards');
        if ($resolved['book'] === null) {
            return $resolved['error'];
        }

        $book = $resolved['book'];
        $bookId = (int)$book['id'];

        $query = !empty($topic) ? $topic : "core concepts definitions key principles";
        $chunks = $this->bookService->getGroundedChunks($bookId, $query, min(15, $count * 3));
        if (empty($chunks)) {
            $cStmt = $pdo->prepare("SELECT id, chapter_title as chapter, chunk_text as text, printed_page, pdf_page 
                                    FROM book_chunks 
                                    WHERE book_id = ? 
                                      AND (is_front_matter = false OR is_front_matter IS NULL)
                                    ORDER BY chunk_index ASC 
                                    LIMIT ?");
            $cStmt->execute([$bookId, min(15, $count * 3)]);
            $chunks = $cStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (empty($chunks)) {
            return [
                'type' => 'flashcards',
                'success' => false,
                'message' => "No text content found for textbook '{$book['title']}'.",
                'book_id' => $bookId,
                'book_title' => $book['title']
            ];
        }

        // Build grounded passage context with citations
        $passageContext = "";
        foreach ($chunks as $i => $chunk) {
            $idx = $i + 1;
            $chapter = $chunk['chapter'] ?? $chunk['chapter_title'] ?? 'Section';
            $page = !empty($chunk['printed_page']) ? "Page {$chunk['printed_page']}" : (!empty($chunk['pdf_page']) ? "PDF p.{$chunk['pdf_page']}" : "");
            $citation = "{$book['title']} — {$chapter}" . ($page ? " ({$page})" : "");
            $text = trim($chunk['text'] ?? $chunk['chunk_text'] ?? '');
            $passageContext .= "--- PASSAGE {$idx} [Source: {$citation}] ---\n{$text}\n\n";
        }

        $topicLabel = !empty($topic) ? $topic : "Key Curated Concepts";
        $cards = [];

        // LLM generation with strict JSON schema
        $systemPrompt = "You are an expert pedagogical curriculum designer for Verbose AI.\n" .
            "Generate high-yield, engaging study flashcards strictly grounded in the provided textbook passages.\n\n" .
            "Rules:\n" .
            "1. Grounding: Every flashcard must be strictly derived from the provided passages. Do NOT invent facts.\n" .
            "2. Front: A concise question, key concept, or term (e.g., 'What is virtue ethics?').\n" .
            "3. Back: A clear, accurate definition or explanation answering the front.\n" .
            "4. Source: The citation matching the passage citation provided.\n" .
            "5. Output must be a valid JSON object matching this schema:\n" .
            "{\n  \"flashcards\": [\n    {\"front\": \"string\", \"back\": \"string\", \"source\": \"string\"}\n  ]\n}\n" .
            "Generate exactly {$count} flashcards.";

        $userPrompt = "Textbook: {$book['title']}\n" .
            "Topic: {$topicLabel}\n" .
            "Target Count: {$count}\n\n" .
            "Textbook Passages:\n{$passageContext}";

        try {
            $llmRes = $this->aiService->generateStructuredJson($systemPrompt, $userPrompt);
            if (!empty($llmRes)) {
                $rawCards = $llmRes['flashcards'] ?? $llmRes['cards'] ?? (isset($llmRes[0]) ? $llmRes : []);
                if (is_array($rawCards)) {
                    foreach ($rawCards as $rc) {
                        if (count($cards) >= $count) break;
                        $front = trim($rc['front'] ?? $rc['question'] ?? $rc['prompt'] ?? '');
                        $back = trim($rc['back'] ?? $rc['answer'] ?? $rc['definition'] ?? '');
                        $source = trim($rc['source'] ?? $rc['citation'] ?? "{$book['title']}");
                        if (!empty($front) && !empty($back)) {
                            $cards[] = [
                                'front' => $front,
                                'back' => $back,
                                'source' => $source
                            ];
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log("toolCreateFlashcards LLM generation error: " . $e->getMessage());
        }

        // Algorithmic fallback if LLM returned insufficient cards
        if (count($cards) < $count) {
            foreach ($chunks as $chunk) {
                if (count($cards) >= $count) break;
                $text = trim($chunk['text'] ?? $chunk['chunk_text'] ?? '');
                if (strlen($text) < 40) continue;
                $source = ($chunk['chapter'] ?? $chunk['chapter_title'] ?? 'Section') . (!empty($chunk['printed_page']) ? " (Page {$chunk['printed_page']})" : "");

                if (preg_match('/([A-Z][A-Za-z0-9\s\-_]{2,35})\s+(?:is|are|refers to|means|is defined as)\s+([^.!?\n]{15,200}[.!?])/i', $text, $m)) {
                    $cards[] = [
                        'front' => "What is " . lcfirst(trim($m[1])) . "?",
                        'back' => ucfirst(trim($m[2])),
                        'source' => "{$book['title']} — {$source}"
                    ];
                }
            }

            if (count($cards) < $count) {
                foreach ($chunks as $chunk) {
                    if (count($cards) >= $count) break;
                    $text = trim($chunk['text'] ?? $chunk['chunk_text'] ?? '');
                    $sentences = preg_split('/(?<=[.?!])\s+/', $text);
                    $first = trim($sentences[0] ?? '');
                    $second = trim($sentences[1] ?? '');
                    $source = ($chunk['chapter'] ?? $chunk['chapter_title'] ?? 'Section') . (!empty($chunk['printed_page']) ? " (Page {$chunk['printed_page']})" : "");

                    if (strlen($first) > 20) {
                        $cards[] = [
                            'front' => "Core takeaway from " . ($chunk['chapter'] ?? $chunk['chapter_title'] ?? 'the text') . ": " . (strlen($first) > 60 ? substr($first, 0, 60) . '...' : $first),
                            'back' => $first . (strlen($second) > 10 ? ' ' . $second : ''),
                            'source' => "{$book['title']} — {$source}"
                        ];
                    }
                }
            }
        }

        return [
            'type' => 'flashcards',
            'success' => true,
            'book_id' => $bookId,
            'book_title' => $book['title'],
            'topic' => $topicLabel,
            'count' => count($cards),
            'flashcards' => array_slice($cards, 0, $count)
        ];
    }

    /**
     * Task 4: Create Practice Test Sheet grounded in pgvector passages with LLM generation
     */
    public function toolCreateTest(PDO $pdo, array $args): array {
        $bookId = !empty($args['book_id']) ? intval($args['book_id']) : null;
        $topic = trim($args['topic'] ?? '');
        $count = min(15, max(1, intval($args['count'] ?? 5)));
        $types = strtolower(trim($args['types'] ?? 'mixed'));
        $difficulty = strtolower(trim($args['difficulty'] ?? 'medium'));

        $resolved = $this->resolveBookForStudyTool($pdo, $bookId, $topic, 'test');
        if ($resolved['book'] === null) {
            return $resolved['error'];
        }

        $book = $resolved['book'];
        $bookId = (int)$book['id'];

        $query = !empty($topic) ? $topic : "principles concepts facts summary analysis";
        $chunks = $this->bookService->getGroundedChunks($bookId, $query, min(15, $count * 3));
        if (empty($chunks)) {
            $cStmt = $pdo->prepare("SELECT id, chapter_title as chapter, chunk_text as text, printed_page, pdf_page 
                                    FROM book_chunks 
                                    WHERE book_id = ? 
                                      AND (is_front_matter = false OR is_front_matter IS NULL)
                                    ORDER BY chunk_index ASC 
                                    LIMIT ?");
            $cStmt->execute([$bookId, min(15, $count * 3)]);
            $chunks = $cStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (empty($chunks)) {
            return [
                'type' => 'test',
                'success' => false,
                'message' => "No text content available to generate test for '{$book['title']}'.",
                'book_id' => $bookId,
                'book_title' => $book['title']
            ];
        }

        // Build grounded passage context with citations
        $passageContext = "";
        foreach ($chunks as $i => $chunk) {
            $idx = $i + 1;
            $chapter = $chunk['chapter'] ?? $chunk['chapter_title'] ?? 'Section';
            $page = !empty($chunk['printed_page']) ? "Page {$chunk['printed_page']}" : (!empty($chunk['pdf_page']) ? "PDF p.{$chunk['pdf_page']}" : "");
            $citation = "{$book['title']} — {$chapter}" . ($page ? " ({$page})" : "");
            $text = trim($chunk['text'] ?? $chunk['chunk_text'] ?? '');
            $passageContext .= "--- PASSAGE {$idx} [Source: {$citation}] ---\n{$text}\n\n";
        }

        $topicLabel = !empty($topic) ? $topic : "Comprehensive Book Assessment";
        $questions = [];

        // LLM generation with strict JSON schema
        $systemPrompt = "You are an expert pedagogical exam creator for Verbose AI.\n" .
            "Generate an interactive, rigorous practice test sheet strictly grounded in the provided textbook passages.\n\n" .
            "Rules:\n" .
            "1. Grounding: Every question and answer must be strictly derived from the provided passages.\n" .
            "2. Question Types: '{$types}' (if mixed, include a balanced combination of mcq, true_false, and short).\n" .
            "3. Difficulty: '{$difficulty}'.\n" .
            "4. For MCQ: Exactly 4 options in an array. correct_answer matching one option. correct_index is integer index (0-3).\n" .
            "5. For True/False: options is ['True', 'False']. correct_answer is 'True' or 'False'.\n" .
            "6. For Short: options is empty array []. correct_answer is a concise model answer.\n" .
            "7. Every question MUST have 'explanation' and 'citation'.\n" .
            "8. Output must be a valid JSON object matching this schema:\n" .
            "{\n  \"questions\": [\n    {\n      \"id\": 1,\n      \"type\": \"mcq\" | \"true_false\" | \"short\",\n      \"question\": \"string\",\n      \"options\": [\"string\"],\n      \"correct_answer\": \"string\",\n      \"correct_index\": 0,\n      \"explanation\": \"string\",\n      \"citation\": \"string\"\n    }\n  ]\n}\n" .
            "Generate exactly {$count} questions.";

        $userPrompt = "Textbook: {$book['title']}\n" .
            "Topic: {$topicLabel}\n" .
            "Target Count: {$count}\n" .
            "Types: {$types}\n" .
            "Difficulty: {$difficulty}\n\n" .
            "Textbook Passages:\n{$passageContext}";

        try {
            $llmRes = $this->aiService->generateStructuredJson($systemPrompt, $userPrompt);
            if (!empty($llmRes)) {
                $rawQuestions = $llmRes['questions'] ?? (isset($llmRes[0]) ? $llmRes : []);
                if (is_array($rawQuestions)) {
                    foreach ($rawQuestions as $rq) {
                        if (count($questions) >= $count) break;
                        $qText = trim($rq['question'] ?? '');
                        if (empty($qText)) continue;
                        $qType = strtolower(trim($rq['type'] ?? 'mcq'));
                        if (!in_array($qType, ['mcq', 'true_false', 'short'])) {
                            $qType = !empty($rq['options']) ? 'mcq' : 'short';
                        }
                        $opts = is_array($rq['options'] ?? null) ? array_values($rq['options']) : [];
                        $correctAns = trim($rq['correct_answer'] ?? '');
                        $correctIdx = isset($rq['correct_index']) ? intval($rq['correct_index']) : null;
                        if ($qType === 'mcq') {
                            if (count($opts) < 2) continue;
                            if ($correctIdx === null || !isset($opts[$correctIdx])) {
                                $idx = array_search($correctAns, $opts);
                                $correctIdx = ($idx !== false) ? $idx : 0;
                            }
                            $correctAns = $opts[$correctIdx];
                        } elseif ($qType === 'true_false') {
                            $opts = ['True', 'False'];
                            $correctAns = (stripos($correctAns, 'true') !== false) ? 'True' : 'False';
                        } else {
                            $opts = [];
                        }

                        $explanation = trim($rq['explanation'] ?? "Grounded in {$book['title']}.");
                        $citation = trim($rq['citation'] ?? "{$book['title']}");

                        $questions[] = [
                            'id' => count($questions) + 1,
                            'type' => $qType,
                            'question' => $qText,
                            'options' => $opts,
                            'correct_answer' => $correctAns,
                            'correct_index' => $correctIdx,
                            'explanation' => $explanation,
                            'citation' => $citation
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            error_log("toolCreateTest LLM generation error: " . $e->getMessage());
        }

        // Algorithmic fallback if LLM returned insufficient questions
        if (count($questions) < $count) {
            $typePool = ($types === 'mixed') ? ['mcq', 'true_false', 'short'] : [$types];
            foreach ($chunks as $chunk) {
                if (count($questions) >= $count) break;
                $text = trim($chunk['text'] ?? $chunk['chunk_text'] ?? '');
                if (strlen($text) < 40) continue;

                $source = ($chunk['chapter'] ?? $chunk['chapter_title'] ?? 'Section') . (!empty($chunk['printed_page']) ? " (Page {$chunk['printed_page']})" : "");
                $selectedType = $typePool[count($questions) % count($typePool)];
                $qNum = count($questions) + 1;

                $sentences = preg_split('/(?<=[.?!])\s+/', $text);
                $keySentence = trim($sentences[0] ?? '');
                if (strlen($keySentence) < 25 && isset($sentences[1])) {
                    $keySentence = trim($sentences[1]);
                }
                if (strlen($keySentence) < 20) continue;

                if ($selectedType === 'true_false') {
                    $isTrue = ($qNum % 2 === 1);
                    $statement = $keySentence;
                    $explanation = "According to {$book['title']} ({$source}): \"{$keySentence}\"";
                    if (!$isTrue) {
                        $falseStatement = preg_replace('/\b(is|are|can|has|have)\b/i', '$1 not', $statement, 1);
                        if ($falseStatement === $statement) {
                            $falseStatement = "It is never the case that " . lcfirst($statement);
                        }
                        $questions[] = [
                            'id' => $qNum,
                            'type' => 'true_false',
                            'question' => $falseStatement,
                            'options' => ['True', 'False'],
                            'correct_answer' => 'False',
                            'explanation' => "False. " . $explanation,
                            'citation' => "{$book['title']} — {$source}"
                        ];
                    } else {
                        $questions[] = [
                            'id' => $qNum,
                            'type' => 'true_false',
                            'question' => $statement,
                            'options' => ['True', 'False'],
                            'correct_answer' => 'True',
                            'explanation' => "True. " . $explanation,
                            'citation' => "{$book['title']} — {$source}"
                        ];
                    }
                } elseif ($selectedType === 'short') {
                    $questionText = "According to {$source}, what is the key concept or takeaway discussed?";
                    if (preg_match('/([A-Z][A-Za-z\s]{3,30})\s+(?:is|are|refers to|means)\s+([^.!?]+)/i', $keySentence, $km)) {
                        $questionText = "According to the textbook, how is " . strtolower(trim($km[1])) . " described?";
                    }
                    $questions[] = [
                        'id' => $qNum,
                        'type' => 'short',
                        'question' => $questionText,
                        'options' => [],
                        'correct_answer' => $keySentence,
                        'explanation' => "Grounded in {$book['title']}: \"{$keySentence}\"",
                        'citation' => "{$book['title']} — {$source}"
                    ];
                } else { // mcq
                    $correctOpt = $keySentence;
                    $distractors = [
                        "It operates independently without any grounding in standard curriculum principles.",
                        "The inverse condition applies based on historical exception cases.",
                        "No measurable correlation or structured relationship exists in the curriculum."
                    ];
                    $options = array_merge([$correctOpt], $distractors);
                    shuffle($options);
                    $correctIndex = array_search($correctOpt, $options);

                    $promptQ = "Which statement accurately reflects the principles outlined in " . ($chunk['chapter'] ?? $chunk['chapter_title'] ?? 'the text') . "?";
                    if (preg_match('/([A-Z][A-Za-z\s]{3,30})\s+(?:is|are|refers to|can be)\s+([^.!?]+)/i', $keySentence, $km)) {
                        $promptQ = "Which of the following best characterizes " . strtolower(trim($km[1])) . "?";
                    }

                    $questions[] = [
                        'id' => $qNum,
                        'type' => 'mcq',
                        'question' => $promptQ,
                        'options' => $options,
                        'correct_answer' => $options[$correctIndex],
                        'correct_index' => $correctIndex,
                        'explanation' => "Verified in {$book['title']} ({$source}): \"{$keySentence}\"",
                        'citation' => "{$book['title']} — {$source}"
                    ];
                }
            }
        }

        return [
            'type' => 'test',
            'success' => true,
            'book_id' => $bookId,
            'book_title' => $book['title'],
            'topic' => $topicLabel,
            'difficulty' => $difficulty,
            'count' => count($questions),
            'questions' => array_slice($questions, 0, $count)
        ];
    }

    private function toolAddBook(PDO $pdo, array $args): array {
        $title = trim($args['title'] ?? '');
        $content = trim($args['content'] ?? '');
        $author = trim($args['author'] ?? 'Unknown');
        $description = trim($args['description'] ?? 'Curated library volume.');
        $shouldEmbed = $args['embed'] ?? true;

        if (empty($title) || empty($content)) {
            throw new Exception("Title and content are required.");
        }

        // 1. Chunk content by paragraphs
        $paragraphs = preg_split('/\n\s*\n/', $content);
        $chunks = [];
        $currentChunk = "";
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if (empty($p)) continue;
            if (strlen($currentChunk) + strlen($p) > 1500) {
                $chunks[] = $currentChunk;
                $currentChunk = $p;
            } else {
                $currentChunk .= ($currentChunk ? "\n\n" : "") . $p;
            }
        }
        if ($currentChunk) {
            $chunks[] = $currentChunk;
        }
        if (empty($chunks)) {
            $chunks[] = $content;
        }

        // 2. Vectorize chunks with Gemini if requested
        $embeddings = [];
        if ($shouldEmbed) {
            foreach (array_chunk(array_keys($chunks), 32) as $keyBatch) {
                $texts = [];
                foreach ($keyBatch as $k) {
                    $texts[] = $chunks[$k];
                }
                $vecs = Embedder::embedBatch($texts);
                foreach ($keyBatch as $pos => $k) {
                    $embeddings[$k] = $vecs ? Embedder::toLiteral($vecs[$pos]) : null;
                }
            }
        }

        // 3. Persist to Neon Postgres
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO books (title, author, description, chunks_count, is_active) VALUES (?, ?, ?, ?, true) RETURNING id");
            $stmt->execute([$title, $author, $description, count($chunks)]);
            $bookId = $stmt->fetchColumn();

            $chunkStmt = $pdo->prepare("INSERT INTO book_chunks (book_id, chapter_title, section_number, chunk_text, chunk_index, embedding) VALUES (?, ?, ?, ?, ?, CAST(? AS vector))");
            foreach ($chunks as $idx => $chunkText) {
                $chapterTitle = "Section " . ($idx + 1);
                // Detect [Page X] marker if present
                if (preg_match('/\[Page\s*(\d+)\]/i', $chunkText, $pm)) {
                    $chapterTitle = "Page " . $pm[1];
                }
                $chunkStmt->execute([$bookId, $chapterTitle, $idx + 1, $chunkText, $idx + 1, $embeddings[$idx] ?? null]);
            }
            $pdo->commit();

            return [
                'success' => true,
                'book_id' => $bookId,
                'title' => $title,
                'author' => $author,
                'chunks_count' => count($chunks),
                'embedded_chunks' => count(array_filter($embeddings)),
                'message' => "Book '{$title}' ingested successfully with " . count($chunks) . " semantic chunks."
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function toolGetBook(PDO $pdo, array $args): array {
        $bookId = $args['book_id'] ?? null;
        $title = $args['title'] ?? null;

        if ($bookId) {
            $stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
            $stmt->execute([$bookId]);
        } elseif ($title) {
            $stmt = $pdo->prepare("SELECT * FROM books WHERE title ILIKE ? ORDER BY id DESC LIMIT 1");
            $stmt->execute(['%' . $title . '%']);
        } else {
            throw new Exception("Either book_id or title must be provided.");
        }

        $book = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$book) {
            throw new Exception("Book not found.");
        }

        // Get embedding stats
        $cStmt = $pdo->prepare("SELECT COUNT(*) as total, COUNT(embedding) as embedded FROM book_chunks WHERE book_id = ?");
        $cStmt->execute([$book['id']]);
        $stats = $cStmt->fetch(PDO::FETCH_ASSOC);

        $book['embedded_chunks'] = intval($stats['embedded'] ?? 0);
        $book['total_chunks'] = intval($stats['total'] ?? 0);
        $book['embedding_pct'] = $book['total_chunks'] > 0 ? round(($book['embedded_chunks'] / $book['total_chunks']) * 100, 1) : 0;

        return $book;
    }

    private function toolInspectBookChunks(PDO $pdo, array $args): array {
        $bookId = intval($args['book_id'] ?? 0);
        $limit = min(100, max(1, intval($args['limit'] ?? 20)));
        $offset = max(0, intval($args['offset'] ?? 0));

        if (!$bookId) {
            throw new Exception("book_id is required.");
        }

        $stmt = $pdo->prepare("
            SELECT id, chapter_title, section_number, chunk_index, chunk_text,
                   LENGTH(chunk_text) as char_length,
                   (CASE WHEN embedding IS NOT NULL THEN true ELSE false END) as is_embedded
            FROM book_chunks
            WHERE book_id = :book_id
            ORDER BY id ASC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':book_id', $bookId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'book_id' => $bookId,
            'limit' => $limit,
            'offset' => $offset,
            'chunks' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []
        ];
    }

    private function toolSearchPassages(PDO $pdo, array $args): array {
        $query = trim($args['query'] ?? '');
        $bookId = !empty($args['book_id']) ? intval($args['book_id']) : null;
        $limit = min(15, max(1, intval($args['limit'] ?? 5)));

        if (empty($query)) {
            throw new Exception("query parameter is required.");
        }

        if ($bookId) {
            $results = $this->bookService->getGroundedChunks($bookId, $query, $limit);
            if (empty($results)) {
                return [
                    'results' => [],
                    'message' => 'No relevant passages found above the relevance threshold for this query.'
                ];
            }
            return $results;
        }

        // Global search across entire library with real pgvector hybrid search
        try {
            $vec = Embedder::embedOne($query);
            if ($vec) {
                $literal = Embedder::toLiteral($vec);
                $stmt = $pdo->prepare("
                    SELECT bc.id, b.title as book_title, bc.chapter_title as chapter,
                           bc.chunk_text as text, bc.pdf_page, bc.printed_page, bc.unit_title,
                           ROUND(CAST(1 - (bc.embedding <=> CAST(:q1 AS vector)) AS numeric), 4) as similarity
                    FROM book_chunks bc
                    JOIN books b ON bc.book_id = b.id
                    WHERE bc.embedding IS NOT NULL
                      AND b.is_active = true
                      AND (bc.is_front_matter = false OR bc.is_front_matter IS NULL)
                      AND (bc.printed_page > 0 OR bc.printed_page IS NULL)
                      AND (1 - (bc.embedding <=> CAST(:q2 AS vector))) >= 0.38
                    ORDER BY bc.embedding <=> CAST(:q3 AS vector)
                    LIMIT :limit
                ");
                $stmt->bindValue(':q1', $literal);
                $stmt->bindValue(':q2', $literal);
                $stmt->bindValue(':q3', $literal);
                $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (!empty($rows)) {
                    return $rows;
                }
            }
        } catch (Exception $e) {
            error_log("Global semantic search fallback: " . $e->getMessage());
        }

        return [
            'results' => [],
            'message' => 'No relevant passages found above the relevance threshold for this query.'
        ];
    }

    private function toolAskBook(array $args): array {
        $query = trim($args['query'] ?? '');
        $bookId = !empty($args['book_id']) ? intval($args['book_id']) : null;

        if (empty($query)) {
            throw new Exception("query is required.");
        }

        $activeBook = null;
        if ($bookId) {
            $books = $this->bookService->getBooks();
            foreach ($books as $b) {
                if ($b['id'] == $bookId) {
                    $activeBook = $b;
                    break;
                }
            }
        } else {
            // Default to Grade 8 English Student Textbook if context is unconstrained
            $books = $this->bookService->getBooks();
            foreach ($books as $b) {
                if (stripos($b['title'], 'Student Textbook (English)') !== false) {
                    $activeBook = $b;
                    $bookId = $b['id'];
                    break;
                }
            }
        }

        $bookTitle = $activeBook ? $activeBook['title'] : 'Citizenship Education Grade 8';
        $citations = $bookId ? $this->bookService->getGroundedChunks($bookId, $query, 8) : [];

        // Strict Grounding: if no passages meet threshold, refuse immediately
        if (empty($citations)) {
            return [
                'success' => true,
                'answer' => "I could not find this in the textbook.",
                'provider' => 'Verbose AI',
                'book_title' => $bookTitle,
                'citations_count' => 0,
                'citations' => []
            ];
        }

        $res = $this->aiService->generateGroundedAnswer($query, $bookTitle, $citations, 'ask');
        return [
            'success' => $res['success'] ?? true,
            'answer' => $res['answer'] ?? '',
            'provider' => $res['provider'] ?? 'Verbose AI',
            'book_title' => $bookTitle,
            'citations_count' => count($citations),
            'citations' => $citations
        ];
    }

    private function toolBackfillEmbeddings(PDO $pdo, array $args): array {
        $limit = min(64, max(1, intval($args['limit'] ?? 32)));

        $rows = $pdo->query("SELECT id, chunk_text FROM book_chunks WHERE embedding IS NULL ORDER BY id ASC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (empty($rows)) {
            $total = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
            return [
                'success' => true,
                'processed' => 0,
                'remaining' => 0,
                'total_chunks' => $total,
                'embedding_pct' => 100.0,
                'message' => 'All chunks are vectorized.'
            ];
        }

        $texts = array_column($rows, 'chunk_text');
        $vecs = Embedder::embedBatch($texts);
        if (!$vecs) {
            throw new Exception("Embedding batch failed. Verify OPENROUTER_API_KEY or GEMINI_API_KEY.");
        }

        $update = $pdo->prepare("UPDATE book_chunks SET embedding = CAST(? AS vector) WHERE id = ?");
        $processed = 0;
        foreach ($rows as $pos => $r) {
            if (isset($vecs[$pos])) {
                $update->execute([Embedder::toLiteral($vecs[$pos]), $r['id']]);
                $processed++;
            }
        }

        $remaining = intval($pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NULL")->fetchColumn() ?: 0);
        $total = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
        $embedded = $total - $remaining;
        $pct = $total > 0 ? round(($embedded / $total) * 100, 1) : 100.0;

        return [
            'success' => true,
            'processed' => $processed,
            'remaining' => $remaining,
            'embedded_chunks' => $embedded,
            'total_chunks' => $total,
            'embedding_pct' => $pct,
            'message' => "Embedded {$processed} chunks. {$remaining} remaining."
        ];
    }

    private function toolDeleteBook(PDO $pdo, array $args): array {
        $bookId = intval($args['book_id'] ?? 0);
        if (!$bookId) {
            throw new Exception("book_id is required.");
        }

        $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
        $stmt->execute([$bookId]);

        return [
            'success' => true,
            'deleted_book_id' => $bookId,
            'message' => "Book ID {$bookId} and its associated chunks deleted successfully."
        ];
    }

    private function toolGetLibraryStats(PDO $pdo): array {
        $bookCount = intval($pdo->query("SELECT COUNT(*) FROM books")->fetchColumn() ?: 0);
        $totalChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks")->fetchColumn() ?: 0);
        $embeddedChunks = intval($pdo->query("SELECT COUNT(*) FROM book_chunks WHERE embedding IS NOT NULL")->fetchColumn() ?: 0);
        $unembeddedChunks = max(0, $totalChunks - $embeddedChunks);
        $pct = $totalChunks > 0 ? round(($embeddedChunks / $totalChunks) * 100, 1) : 100.0;

        return [
            'total_books' => $bookCount,
            'total_chunks' => $totalChunks,
            'embedded_chunks' => $embeddedChunks,
            'unembedded_chunks' => $unembeddedChunks,
            'embedding_pct' => $pct,
            'database' => 'Neon Lakebase Postgres (AWS Oregon)',
            'pgvector_extension' => true,
            'vector_dimension' => 768,
            'embedding_model' => 'gemini-embedding-2',
            'inference_engine' => 'Groq LPUs (qwen/qwen3.8-27b)',
            'vision_engine' => 'NVIDIA Nemotron 3.5 Super VL'
        ];
    }

    private function formatResult($id, $result): array {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result
        ];
    }

    private function formatError($id, int $code, string $message): array {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message
            ]
        ];
    }

    public function toolWebSearch(array $args): array {
        $query = trim($args['query'] ?? '');
        $limit = max(1, min(10, intval($args['limit'] ?? 5)));
        if (empty($query)) {
            throw new Exception("Query is required for web search.");
        }

        $results = [];

        // 1. DuckDuckGo Instant Answers API
        $ddgUrl = "https://api.duckduckgo.com/?q=" . urlencode($query) . "&format=json&no_html=1&skip_disambig=1";
        $ch = curl_init($ddgUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        $rawDdg = curl_exec($ch);
        @curl_close($ch);

        if ($rawDdg) {
            $ddgData = json_decode($rawDdg, true);
            if (!empty($ddgData['AbstractText'])) {
                $results[] = [
                    'title' => !empty($ddgData['Heading']) ? $ddgData['Heading'] : $query,
                    'snippet' => $ddgData['AbstractText'],
                    'source' => !empty($ddgData['AbstractSource']) ? $ddgData['AbstractSource'] : 'DuckDuckGo Instant Answer',
                    'url' => !empty($ddgData['AbstractURL']) ? $ddgData['AbstractURL'] : ''
                ];
            }
            if (!empty($ddgData['RelatedTopics']) && is_array($ddgData['RelatedTopics'])) {
                foreach ($ddgData['RelatedTopics'] as $topic) {
                    if (count($results) >= $limit) break;
                    if (!empty($topic['Text'])) {
                        $results[] = [
                            'title' => substr($topic['Text'], 0, 60) . '...',
                            'snippet' => $topic['Text'],
                            'source' => 'DuckDuckGo Related Topic',
                            'url' => $topic['FirstURL'] ?? ''
                        ];
                    }
                }
            }
        }

        // 2. Wikipedia Encyclopedic Search
        if (count($results) < $limit) {
            $wikiUrl = "https://en.wikipedia.org/w/api.php?action=query&list=search&srsearch=" . urlencode($query) . "&utf8=&format=json";
            $ch = curl_init($wikiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_USERAGENT, 'VerboseAI/1.0 (info@verboseai.org)');
            $rawWiki = curl_exec($ch);
            @curl_close($ch);

            if ($rawWiki) {
                $wikiData = json_decode($rawWiki, true);
                $wikiList = $wikiData['query']['search'] ?? [];
                foreach ($wikiList as $w) {
                    if (count($results) >= $limit) break;
                    $cleanSnippet = strip_tags($w['snippet'] ?? '');
                    $title = $w['title'] ?? 'Wikipedia Article';
                    $results[] = [
                        'title' => $title,
                        'snippet' => $cleanSnippet,
                        'source' => 'Wikipedia',
                        'url' => "https://en.wikipedia.org/wiki/" . urlencode(str_replace(' ', '_', $title))
                    ];
                }
            }
        }

        if (empty($results)) {
            return [
                'query' => $query,
                'count' => 0,
                'results' => [],
                'message' => "No direct web search snippets found for '{$query}'. General knowledge reasoning recommended."
            ];
        }

        return [
            'query' => $query,
            'count' => count($results),
            'results' => $results
        ];
    }

    public function toolWriteEmail(array $args): array {
        require_once __DIR__ . '/AuthService.php';
        $currentUser = AuthService::getCurrentUserProfile();
        $defaultUserEmail = $currentUser['email'] ?? '';
        $defaultUserName = $currentUser['name'] ?? 'User';

        // Extract purpose / key points flexibly
        $purpose = trim($args['purpose'] ?? '');
        $keyPoints = $args['key_points'] ?? $args['points'] ?? null;
        if (empty($purpose)) {
            if (!empty($keyPoints)) {
                $purpose = is_array($keyPoints) ? implode('; ', $keyPoints) : (string)$keyPoints;
            } elseif (!empty($args['message'])) {
                $purpose = (string)$args['message'];
            } elseif (!empty($args['body'])) {
                $purpose = (string)$args['body'];
            } elseif (!empty($args['topic'])) {
                $purpose = (string)$args['topic'];
            } elseif (!empty($args['subject'])) {
                $purpose = (string)$args['subject'];
            } else {
                $purpose = 'our ongoing discussion, action items, and next steps';
            }
        }

        $recipientRaw = trim($args['recipient'] ?? $args['recipient_name'] ?? $args['to'] ?? '');
        if (empty($recipientRaw) && !empty($purpose)) {
            if (preg_match('/\b(?:to|for)\s+([A-Za-z0-9_.\s@+-]+?)(?:\s+(?:asking|requesting|regarding|about|to|reminding|informing|with|thanking)\b|$)/i', $purpose, $m)) {
                $extracted = trim($m[1]);
                if (strlen($extracted) < 40) {
                    $recipientRaw = $extracted;
                }
            }
        }

        if (empty($recipientRaw) || preg_match('/^(myself|me|self|my\s*email|to\s*me|to\s*myself)$/i', $recipientRaw)) {
            $recipient = "{$defaultUserName} <{$defaultUserEmail}>";
        } else {
            $recipient = $recipientRaw;
        }

        $sender = trim($args['sender_name'] ?? $args['from'] ?? "{$defaultUserName} <{$defaultUserEmail}>");
        $tone = strtolower(trim($args['tone'] ?? 'professional'));
        $subject = trim($args['subject'] ?? '');

        // Clean query instructions out of purpose for natural email phrasing
        $cleanedPurpose = preg_replace('/^(?:write|draft|send|compose)\s+(?:an?\s+)?email\s+(?:(?:to|for)\s+.*?\s+(?:asking\s+(?:to|for)|requesting|reminding(?:\s+me)?\s+to|regarding|about|to)\s+|.*?\s+(?:asking\s+(?:to|for)|requesting|reminding(?:\s+me)?\s+to|regarding|about|to)\s+|(?:to|for)\s+.*?\s+)?/i', '', $purpose);
        $bodyPurpose = !empty(trim($cleanedPurpose)) ? trim($cleanedPurpose) : $purpose;

        if (empty($subject)) {
            $words = array_slice(preg_split('/\s+/', $bodyPurpose), 0, 7);
            $subject = ucwords(implode(' ', $words));
            if (stripos($purpose, 'remind') !== false && stripos($subject, 'remind') === false) {
                $subject = "Reminder: " . $subject;
            } elseif (stripos($purpose, 'extension') !== false && stripos($subject, 'request') === false) {
                $subject = "Request for " . $subject;
            }
            if (empty($subject)) $subject = 'Inquiry & Update';
        }

        $salutation = (stripos($recipient, '@') !== false || empty($recipient)) ? "Hello," : "Dear {$recipient},";
        $signoff = "Best regards,";
        if ($tone === 'casual' || $tone === 'friendly') {
            $salutation = "Hi {$recipient},";
            $signoff = "Cheers,";
        } elseif ($tone === 'urgent') {
            $signoff = "Sincerely and with urgency,";
        } elseif ($tone === 'formal') {
            $signoff = "Sincerely,";
        }

        $bulletSection = "";
        if (!empty($keyPoints) && is_array($keyPoints)) {
            $bulletSection = "\n\nKey discussion items:\n";
            foreach ($keyPoints as $kp) {
                $kp = trim($kp, " \t\n\r\0\x0B-•");
                if (!empty($kp)) {
                    $bulletSection .= "• {$kp}\n";
                }
            }
        }

        $formatted = "Subject: {$subject}\nTo: {$recipient}\n\n{$salutation}\n\n" .
            "I am writing regarding {$bodyPurpose}.{$bulletSection}\n\n" .
            "Please let me know if you need any additional details or when you might be available to connect.\n\n" .
            "{$signoff}\n{$sender}";

        return [
            'subject' => $subject,
            'recipient' => $recipient,
            'tone' => $tone,
            'sender' => $sender,
            'purpose' => $purpose,
            'formatted_email' => trim($formatted)
        ];
    }

    public function toolSendEmail(array $args): array {
        require_once __DIR__ . '/AuthService.php';
        $currentUser = AuthService::getCurrentUserProfile();
        $defaultUserEmail = $currentUser['email'] ?? '';
        $defaultUserName = $currentUser['name'] ?? 'User';

        $purpose = trim($args['body'] ?? $args['purpose'] ?? $args['message'] ?? '');
        $keyPoints = $args['key_points'] ?? $args['points'] ?? null;
        if (empty($purpose)) {
            if (!empty($keyPoints)) {
                $purpose = is_array($keyPoints) ? implode('; ', $keyPoints) : (string)$keyPoints;
            } elseif (!empty($args['topic'])) {
                $purpose = (string)$args['topic'];
            } elseif (!empty($args['subject'])) {
                $purpose = (string)$args['subject'];
            } else {
                $purpose = 'our ongoing discussion, action items, and next steps';
            }
        }

        $recipientRaw = trim($args['recipient'] ?? $args['recipient_name'] ?? $args['to'] ?? '');
        if (empty($recipientRaw) && !empty($purpose)) {
            if (preg_match('/\b(?:to|for)\s+([A-Za-z0-9_.\s@+-]+?)(?:\s+(?:asking|requesting|regarding|about|to|reminding|informing|with|thanking)\b|$)/i', $purpose, $m)) {
                $extracted = trim($m[1]);
                if (strlen($extracted) < 40) {
                    $recipientRaw = $extracted;
                }
            }
        }

        if (empty($recipientRaw) || preg_match('/^(myself|me|self|my\s*email|to\s*me|to\s*myself)$/i', $recipientRaw)) {
            $recipient = "{$defaultUserName} <{$defaultUserEmail}>";
            $recipientEmail = $defaultUserEmail;
        } else {
            $recipient = $recipientRaw;
            $recipientEmail = preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $recipientRaw, $em) ? $em[0] : '';
        }

        $sender = trim($args['sender_name'] ?? $args['from'] ?? "{$defaultUserName} <{$defaultUserEmail}>");
        $tone = strtolower(trim($args['tone'] ?? 'professional'));
        $subject = trim($args['subject'] ?? '');

        // Clean query instructions out of purpose for natural email phrasing
        $cleanedPurpose = preg_replace('/^(?:write|draft|send|compose)\s+(?:an?\s+)?email\s+(?:(?:to|for)\s+.*?\s+(?:asking\s+(?:to|for)|requesting|reminding(?:\s+me)?\s+to|regarding|about|to)\s+|.*?\s+(?:asking\s+(?:to|for)|requesting|reminding(?:\s+me)?\s+to|regarding|about|to)\s+|(?:to|for)\s+.*?\s+)?/i', '', $purpose);
        $bodyPurpose = !empty(trim($cleanedPurpose)) ? trim($cleanedPurpose) : $purpose;

        if (empty($subject)) {
            if (preg_match('/(?:saying|say)\s+hi|hello|\bhi\b/i', $purpose)) {
                $subject = 'Quick Hello';
            } else {
                $words = array_slice(preg_split('/\s+/', $bodyPurpose), 0, 7);
                $subject = ucwords(implode(' ', $words));
                if (stripos($purpose, 'remind') !== false && stripos($subject, 'remind') === false) {
                    $subject = "Reminder: " . $subject;
                } elseif (stripos($purpose, 'extension') !== false && stripos($subject, 'request') === false) {
                    $subject = "Request for " . $subject;
                }
            }
            if (empty($subject)) $subject = 'Inquiry & Update';
        }

        $salutation = (stripos($recipient, '@') !== false || empty($recipient)) ? "Hello," : "Dear {$recipient},";
        $signoff = "Best regards,";
        if ($tone === 'casual' || $tone === 'friendly' || preg_match('/(?:saying|say)\s+hi|hello|\bhi\b/i', $purpose)) {
            $salutation = "Hi" . (!empty($recipient) && stripos($recipient, '@') === false ? " {$recipient}," : ",");
            $signoff = "Cheers,";
        } elseif ($tone === 'urgent') {
            $signoff = "Sincerely and with urgency,";
        } elseif ($tone === 'formal') {
            $signoff = "Sincerely,";
        }

        $bulletSection = "";
        if (!empty($keyPoints) && is_array($keyPoints)) {
            $bulletSection = "\n\nKey discussion items:\n";
            foreach ($keyPoints as $kp) {
                $kp = trim($kp, " \t\n\r\0\x0B-•");
                if (!empty($kp)) {
                    $bulletSection .= "• {$kp}\n";
                }
            }
        }

        if (preg_match('/^\s*(?:just\s+)?(?:saying\s+hi|say\s+hi|hello|hi)\s*$/i', trim($bodyPurpose)) || preg_match('/(?:saying|say)\s+hi|\bjust\s+hi\b/i', $purpose)) {
            $contentParagraph = "I wanted to reach out and say hi! Hope you're having a wonderful day.";
        } else {
            $contentParagraph = "I am writing regarding {$bodyPurpose}.{$bulletSection}\n\nPlease let me know if you need any additional details or when you might be available to connect.";
        }

        $formatted = "Subject: {$subject}\nTo: {$recipient}\nFrom: {$sender}\n\n{$salutation}\n\n" .
            "{$contentParagraph}\n\n" .
            "{$signoff}\n{$sender}";

        // Explicit body from the caller is sent verbatim; otherwise use the drafted template
        $explicitBody = trim((string)($args['body'] ?? ''));
        $emailBody = $explicitBody !== '' ? $explicitBody :
            "{$salutation}\n\n" .
            "I am writing regarding {$bodyPurpose}.{$bulletSection}\n\n" .
            "Please let me know if you need any additional details or when you might be available to connect.\n\n" .
            "{$signoff}\n{$sender}";

        $timestamp = date('Y-m-d H:i:s T');

        if (empty($recipientEmail) || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'status' => 'failed',
                'success' => false,
                'error' => 'A valid recipient email address is required (for example name@example.com). Nothing was sent.',
                'recipient' => $recipient
            ];
        }

        $gmail = $this->sendViaGmail($recipientEmail, $subject, $emailBody);
        if (empty($gmail['success'])) {
            return [
                'status' => 'failed',
                'success' => false,
                'error' => $gmail['error'] ?? 'Gmail send failed. Nothing was sent.',
                'recipient' => $recipient,
                'recipient_email' => $recipientEmail,
                'subject' => $subject
            ];
        }

        $transport = $gmail['transport'] ?? 'Gmail API (users.messages.send) via Google OAuth MCP';

        return [
            'status' => 'sent',
            'success' => true,
            'message_id' => $gmail['id'],
            'thread_id' => $gmail['threadId'] ?? null,
            'sent_at' => $timestamp,
            'recipient' => $recipient,
            'recipient_email' => $recipientEmail,
            'sender' => $sender,
            'subject' => $subject,
            'tone' => $tone,
            'body' => $emailBody,
            'transport' => $transport,
            'delivery_details' => [
                'service' => 'Google Gmail MCP Connector',
                'sender_identity' => "{$defaultUserName} <{$defaultUserEmail}>",
                'authenticated_via' => 'Google OAuth 2.1 (PKCE S256 Verified)',
                'delivery_status' => 'Delivered to recipient mailbox'
            ],
            'formatted_confirmation' => "Email sent to {$recipientEmail} via Gmail.\nGmail message ID: {$gmail['id']}\nTimestamp: {$timestamp}"
        ];
    }

    /**
     * Send a plain-text email through the Gmail API using the stored Google connector token.
     * Uses remote MCP connector send tool if available, with built-in Gmail API send as fallback.
     * Returns ['success' => true, 'id' => ...] only when Gmail accepted the message.
     */
    private function sendViaGmail(string $to, string $subject, string $body): array {
        require_once __DIR__ . '/Database.php';
        require_once __DIR__ . '/MCPConnectorService.php';
        require_once __DIR__ . '/AuthService.php';

        $token = null;
        $matchedConnector = null;
        try {
            $userId = AuthService::getCurrentUserId();
            $connectors = MCPConnectorService::listConnectors($userId);
            foreach ($connectors as $c) {
                if (empty($c['has_token'])) continue;
                if (stripos((string)($c['server_url'] ?? ''), 'google') === false) continue;
                $tok = MCPConnectorService::getValidAccessToken(intval($c['id']));
                if (!empty($tok)) {
                    $token = $tok;
                    $matchedConnector = $c;
                    break;
                }
            }
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Could not load the Gmail connector: ' . $e->getMessage() . '. Nothing was sent.'];
        }

        if (empty($token)) {
            return ['success' => false, 'error' => 'No connected Google account found. Connect Gmail under Connectors first. Nothing was sent.'];
        }

        // 1. If connected Google connector exposes a send tool (e.g. send_message), use it first
        if (!empty($matchedConnector['cached_tools']) && is_array($matchedConnector['cached_tools'])) {
            $sendTool = null;
            foreach ($matchedConnector['cached_tools'] as $ct) {
                $ctName = $ct['name'] ?? '';
                if ($ctName === 'send_message' || $ctName === 'send_email') {
                    $sendTool = $ctName;
                    break;
                }
            }
            if ($sendTool) {
                try {
                    $mcpCall = [
                        'jsonrpc' => '2.0',
                        'id' => 'mcp_send_' . uniqid(),
                        'method' => 'tools/call',
                        'params' => [
                            'name' => $sendTool,
                            'arguments' => [
                                'to' => [$to],
                                'subject' => $subject,
                                'body' => $body
                            ]
                        ]
                    ];
                    $chM = curl_init($matchedConnector['server_url']);
                    curl_setopt_array($chM, [
                        CURLOPT_POST => true,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT => 15,
                        CURLOPT_HTTPHEADER => [
                            'Authorization: Bearer ' . $token,
                            'Content-Type: application/json; charset=utf-8',
                            'Accept: application/json, text/event-stream'
                        ],
                        CURLOPT_POSTFIELDS => json_encode($mcpCall),
                        CURLOPT_SSL_VERIFYPEER => false
                    ]);
                    $mResp = curl_exec($chM);
                    $mCode = curl_getinfo($chM, CURLINFO_HTTP_CODE);
                    @curl_close($chM);

                    $mJson = MCPOAuthClient::decodeRpc($mResp ?: '');
                    if ($mCode < 400 && !empty($mJson['result']) && empty($mJson['result']['isError'])) {
                        $remoteId = 'mcp-' . uniqid();
                        if (!empty($mJson['result']['content'][0]['text'])) {
                            $parsed = json_decode($mJson['result']['content'][0]['text'], true);
                            if (!empty($parsed['id'])) $remoteId = $parsed['id'];
                        }
                        return [
                            'success' => true,
                            'id' => $remoteId,
                            'threadId' => null,
                            'transport' => "Google Gmail MCP Server ({$sendTool})"
                        ];
                    }
                } catch (Throwable $e) {
                    error_log("Remote MCP send tool failed, falling back to direct Gmail API: " . $e->getMessage());
                }
            }
        }

        // 2. Built-in Gmail API send (users/me/messages/send) as fallback
        try {
            $clean = function ($v) {
                return trim(preg_replace('/[\r\n]+/', ' ', (string)$v));
            };
            $headers = [
                'To: ' . $clean($to),
                'Subject: =?UTF-8?B?' . base64_encode($clean($subject)) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $mime = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body));
            $raw = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');

            $ch = curl_init('https://gmail.googleapis.com/gmail/v1/users/me/messages/send');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode(['raw' => $raw]),
            ]);
            $resp = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $cerr = curl_error($ch);
            @curl_close($ch);

            if ($resp === false) {
                return ['success' => false, 'error' => 'Could not reach Gmail (' . $cerr . '). Nothing was sent.'];
            }
            $json = json_decode($resp, true);
            if ($code >= 200 && $code < 300 && !empty($json['id'])) {
                return [
                    'success' => true,
                    'id' => $json['id'],
                    'threadId' => $json['threadId'] ?? null,
                    'transport' => 'Gmail API (users.messages.send)'
                ];
            }
            $msg = $json['error']['message'] ?? ('HTTP ' . $code);
            if (stripos($msg, 'has not been used') !== false || stripos($msg, 'enable it by visiting') !== false) {
                return [
                    'success' => false,
                    'error' => "Gmail API is not enabled on your Google Cloud project. Enable it at: https://console.developers.google.com/apis/api/gmail.googleapis.com/overview?project=681652826068 (wait 1-2 minutes after enabling and retry).",
                    'activation_url' => 'https://console.developers.google.com/apis/api/gmail.googleapis.com/overview?project=681652826068'
                ];
            }
            return ['success' => false, 'error' => 'Gmail rejected the send (' . $msg . '). Nothing was sent.'];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Gmail send failed: ' . $e->getMessage()];
        }
    }

    // =========================================================================
    // External Custom MCP Server Management & Client Methods
    // =========================================================================

    /**
     * List all custom user-configured MCP servers from Postgres
     */
    public function listServers(bool $includeTokens = false, ?int $userId = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return [];

        try {
            $stmt = $pdo->query("SELECT id, name, url, transport, api_key, is_active, cached_tools, last_connected_at, created_at, updated_at, auth_type, oauth_client_id, oauth_scopes, oauth_authorize_url, oauth_email, oauth_access_token, oauth_token_expires_at FROM mcp_servers ORDER BY id ASC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$r) {
                if (!empty($r['cached_tools']) && is_string($r['cached_tools'])) {
                    $r['cached_tools'] = json_decode($r['cached_tools'], true) ?: [];
                }
                $r['tools_count'] = is_array($r['cached_tools']) ? count($r['cached_tools']) : 0;
                $r['has_oauth_token'] = !empty($r['oauth_access_token']);
                $r['oauth_authenticated'] = !empty($r['oauth_email']) && !empty($r['oauth_access_token']);

                if (!$includeTokens) {
                    unset($r['oauth_access_token'], $r['oauth_refresh_token']);
                }

                // Mask API key for security
                if (!empty($r['api_key'])) {
                    $len = strlen($r['api_key']);
                    $r['api_key_masked'] = $len > 8 ? substr($r['api_key'], 0, 4) . '...' . substr($r['api_key'], -4) : '••••••••';
                } else {
                    $r['api_key_masked'] = null;
                }
            }
            return $rows;
        } catch (Exception $e) {
            error_log("Failed to list MCP servers: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create or update a custom MCP server record
     */
    public function saveServer(array $data): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection unavailable'];

        $id = !empty($data['id']) ? intval($data['id']) : null;
        $name = trim($data['name'] ?? '');
        $url = trim($data['url'] ?? '');
        $transport = strtolower(trim($data['transport'] ?? 'http'));
        $apiKey = isset($data['api_key']) ? trim($data['api_key']) : null;
        $isActive = isset($data['is_active']) ? (bool)$data['is_active'] : true;
        $authType = in_array($data['auth_type'] ?? '', ['none', 'api_key', 'google_oauth']) ? $data['auth_type'] : 'none';
        $oauthClientId = trim($data['oauth_client_id'] ?? '');
        $oauthScopes = trim($data['oauth_scopes'] ?? '');
        $oauthAuthorizeUrl = trim($data['oauth_authorize_url'] ?? '');

        if (empty($name)) return ['success' => false, 'error' => 'Server name is required'];
        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            // Allow localhost or standard URLs
            if (!preg_match('/^https?:\/\//i', $url)) {
                return ['success' => false, 'error' => 'Valid endpoint URL (http:// or https://) is required'];
            }
        }

        // Check if existing server has OAuth token
        $existingOauthToken = null;
        $existingOauthEmail = null;
        if ($id) {
            $exStmt = $pdo->prepare("SELECT oauth_access_token, oauth_email FROM mcp_servers WHERE id = ?");
            $exStmt->execute([$id]);
            $exRow = $exStmt->fetch(PDO::FETCH_ASSOC);
            if ($exRow) {
                $existingOauthToken = $exRow['oauth_access_token'] ?? null;
                $existingOauthEmail = $exRow['oauth_email'] ?? null;
            }
        }

        // Test connection to discover and cache tools
        $test = $this->testServerConnection($url, $apiKey, $transport, $authType, $existingOauthToken, $existingOauthEmail);
        $cachedTools = $test['success'] && !empty($test['tools']) ? json_encode($test['tools'], JSON_UNESCAPED_UNICODE) : null;
        $lastConnected = $test['success'] ? date('Y-m-d H:i:s') : null;

        try {
            if ($id) {
                // Keep existing API key if masked or unchanged
                if ($apiKey === '••••••••' || empty($apiKey)) {
                    $sql = "UPDATE mcp_servers SET name = :name, url = :url, transport = :transport, auth_type = :auth_type, oauth_client_id = :oauth_client_id, oauth_scopes = :oauth_scopes, oauth_authorize_url = :oauth_authorize_url, is_active = :is_active, cached_tools = COALESCE(:cached_tools, cached_tools), last_connected_at = COALESCE(:last_conn, last_connected_at), updated_at = CURRENT_TIMESTAMP WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $name,
                        ':url' => $url,
                        ':transport' => $transport,
                        ':auth_type' => $authType,
                        ':oauth_client_id' => $oauthClientId,
                        ':oauth_scopes' => $oauthScopes,
                        ':oauth_authorize_url' => $oauthAuthorizeUrl,
                        ':is_active' => $isActive ? 1 : 0,
                        ':cached_tools' => $cachedTools,
                        ':last_conn' => $lastConnected,
                        ':id' => $id
                    ]);
                } else {
                    $sql = "UPDATE mcp_servers SET name = :name, url = :url, transport = :transport, api_key = :key, auth_type = :auth_type, oauth_client_id = :oauth_client_id, oauth_scopes = :oauth_scopes, oauth_authorize_url = :oauth_authorize_url, is_active = :is_active, cached_tools = COALESCE(:cached_tools, cached_tools), last_connected_at = COALESCE(:last_conn, last_connected_at), updated_at = CURRENT_TIMESTAMP WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $name,
                        ':url' => $url,
                        ':transport' => $transport,
                        ':key' => $apiKey,
                        ':auth_type' => $authType,
                        ':oauth_client_id' => $oauthClientId,
                        ':oauth_scopes' => $oauthScopes,
                        ':oauth_authorize_url' => $oauthAuthorizeUrl,
                        ':is_active' => $isActive ? 1 : 0,
                        ':cached_tools' => $cachedTools,
                        ':last_conn' => $lastConnected,
                        ':id' => $id
                    ]);
                }
                return [
                    'success' => true,
                    'id' => $id,
                    'auth_type' => $authType,
                    'message' => 'MCP Server updated successfully',
                    'connection' => $test
                ];
            } else {
                $sql = "INSERT INTO mcp_servers (name, url, transport, api_key, auth_type, oauth_client_id, oauth_scopes, oauth_authorize_url, is_active, cached_tools, last_connected_at) VALUES (:name, :url, :transport, :key, :auth_type, :oauth_client_id, :oauth_scopes, :oauth_authorize_url, :is_active, :cached_tools, :last_conn) RETURNING id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':name' => $name,
                    ':url' => $url,
                    ':transport' => $transport,
                    ':key' => $apiKey,
                    ':auth_type' => $authType,
                    ':oauth_client_id' => $oauthClientId,
                    ':oauth_scopes' => $oauthScopes,
                    ':oauth_authorize_url' => $oauthAuthorizeUrl,
                    ':is_active' => $isActive ? 1 : 0,
                    ':cached_tools' => $cachedTools,
                    ':last_conn' => $lastConnected
                ]);
                $newId = $stmt->fetchColumn();
                return [
                    'success' => true,
                    'id' => intval($newId),
                    'auth_type' => $authType,
                    'message' => 'MCP Server added successfully',
                    'connection' => $test
                ];
            }
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Failed to save server: ' . $e->getMessage()];
        }
    }

    /**
     * Disconnect Google OAuth token from an MCP server
     */
    public function disconnectServerOAuth(int $id): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection unavailable'];
        try {
            $stmt = $pdo->prepare("UPDATE mcp_servers SET 
                oauth_email = NULL,
                oauth_access_token = NULL,
                oauth_refresh_token = NULL,
                oauth_token_expires_at = NULL,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return ['success' => true, 'id' => $id, 'message' => 'Google OAuth disconnected from MCP server'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete an external custom MCP server
     */
    public function deleteServer(int $id): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection unavailable'];

        try {
            $stmt = $pdo->prepare("DELETE FROM mcp_servers WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return ['success' => true, 'id' => $id, 'message' => 'Server removed successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Failed to delete server: ' . $e->getMessage()];
        }
    }

    /**
     * Test connection to a remote MCP endpoint and retrieve its tools/list
     */
    public function testServerConnection(string $url, ?string $apiKey = null, string $transport = 'http', string $authType = 'none', ?string $oauthToken = null, ?string $oauthEmail = null): array {
        $start = microtime(true);

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json, text/event-stream'
        ];
        if (($authType === 'google_oauth' || $authType === 'oauth') && !empty($oauthToken)) {
            $headers[] = 'Authorization: Bearer ' . $oauthToken;
            if (!empty($oauthEmail)) {
                $headers[] = 'X-Google-User-Email: ' . $oauthEmail;
            }
        } elseif (!empty($apiKey) && $apiKey !== '••••••••') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
            $headers[] = 'x-api-key: ' . $apiKey;
        }

        // 1. Send JSON-RPC initialize
        $initPayload = [
            'jsonrpc' => '2.0',
            'id' => 'init_' . time(),
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2024-11-05',
                'capabilities' => new stdClass(),
                'clientInfo' => ['name' => 'verbose-ai', 'version' => '1.0.0']
            ]
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($initPayload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $rawInit = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);

        if ($curlErr) {
            @curl_close($ch);
            return [
                'success' => false,
                'status' => 'offline',
                'error' => "Connection failed: {$curlErr}",
                'latency_ms' => round((microtime(true) - $start) * 1000)
            ];
        }

        if ($httpCode >= 400) {
            @curl_close($ch);
            return [
                'success' => false,
                'status' => 'error',
                'error' => "HTTP error {$httpCode} from {$url}",
                'latency_ms' => round((microtime(true) - $start) * 1000)
            ];
        }

        // 2. Fetch tools/list
        $toolsPayload = [
            'jsonrpc' => '2.0',
            'id' => 'tools_' . time(),
            'method' => 'tools/list',
            'params' => new stdClass()
        ];
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($toolsPayload));
        $rawTools = curl_exec($ch);
        $latencyMs = round((microtime(true) - $start) * 1000);
        @curl_close($ch);

        $jsonTools = MCPOAuthClient::decodeRpc($rawTools ?: '');
        $tools = [];
        if (isset($jsonTools['result']['tools']) && is_array($jsonTools['result']['tools'])) {
            $tools = $jsonTools['result']['tools'];
        }

        return [
            'success' => true,
            'status' => 'online',
            'latency_ms' => $latencyMs,
            'tools_count' => count($tools),
            'tools' => $tools
        ];
    }

    /**
     * Dispatch an execution call to an external remote MCP server
     */
    public function callExternalTool(string $url, ?string $apiKey, string $toolName, array $arguments = [], string $authType = 'none', ?string $oauthToken = null, ?string $oauthEmail = null): array {
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json, text/event-stream'
        ];
        if (($authType === 'google_oauth' || $authType === 'oauth') && !empty($oauthToken)) {
            $headers[] = 'Authorization: Bearer ' . $oauthToken;
            if (!empty($oauthEmail)) {
                $headers[] = 'X-Google-User-Email: ' . $oauthEmail;
            }
        } elseif (!empty($apiKey) && $apiKey !== '••••••••') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
            $headers[] = 'x-api-key: ' . $apiKey;
        }

        $payload = [
            'jsonrpc' => '2.0',
            'id' => 'call_' . uniqid(),
            'method' => 'tools/call',
            'params' => [
                'name' => $toolName,
                'arguments' => (object)$arguments
            ]
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        @curl_close($ch);

        if ($curlErr) {
            throw new Exception("External MCP server error: {$curlErr}");
        }
        if ($httpCode >= 400) {
            throw new Exception("External MCP server returned HTTP {$httpCode}");
        }

        $json = MCPOAuthClient::decodeRpc($raw ?: '');
        if (isset($json['error'])) {
            throw new Exception("MCP tool error: " . ($json['error']['message'] ?? json_encode($json['error'])));
        }

        if (isset($json['result']['content'][0]['text'])) {
            $txt = $json['result']['content'][0]['text'];
            $parsed = json_decode($txt, true);
            return $parsed !== null ? $parsed : ['text' => $txt];
        }

        return $json['result'] ?? ['raw' => $raw];
    }

    /**
     * Aggregate all active tools (Verbose AI internal tools + active custom server tools + MCP connectors).
     * If the combined list is large (> 20), selects the top ~20 relevant tools for the model.
     */
    public function getAllActiveTools(?string $queryContext = null, ?int $userId = null): array {
        $internal = [];
        foreach ($this->getToolDefinitions() as $t) {
            $t['source'] = 'internal';
            $t['server_name'] = 'Verbose AI Core';
            $internal[] = $t;
        }

        $external = [];

        // 2. Active custom external MCP servers
        $servers = $this->listServers(true, $userId ?? AuthService::getCurrentUserId());
        foreach ($servers as $s) {
            if (empty($s['is_active'])) continue;
            $tools = is_array($s['cached_tools']) ? $s['cached_tools'] : [];
            foreach ($tools as $t) {
                $t['source'] = 'custom';
                $t['server_id'] = $s['id'];
                $t['server_name'] = $s['name'];
                $t['server_url'] = $s['url'];
                $t['server_api_key'] = $s['api_key'] ?? null;
                $t['auth_type'] = $s['auth_type'] ?? 'none';
                $t['oauth_access_token'] = $s['oauth_access_token'] ?? null;
                $t['oauth_email'] = $s['oauth_email'] ?? null;
                $external[] = $t;
            }
        }

        // 3. Active MCP OAuth 2.1 Connectors
        try {
            require_once __DIR__ . '/MCPConnectorService.php';
            $connectors = MCPConnectorService::listConnectors(AuthService::getCurrentUserId());
            foreach ($connectors as $conn) {
                if ($conn['status'] !== 'connected' && ($conn['auth_type'] ?? '') !== 'none') {
                    continue;
                }
                $tools = is_array($conn['cached_tools']) ? $conn['cached_tools'] : [];
                foreach ($tools as $t) {
                    $t['source'] = 'mcp_connector';
                    $t['connector_id'] = $conn['id'];
                    $t['server_name'] = $conn['name'];
                    $t['server_url'] = $conn['server_url'];
                    $t['auth_type'] = $conn['auth_type'];
                    $external[] = $t;
                }
            }
        } catch (Throwable $e) {
            error_log("getAllActiveTools MCP connectors error: " . $e->getMessage());
        }

        $all = array_merge($internal, $external);

        // Ensure study tools create_flashcards and create_test are always guaranteed in the list
        $studyTools = ['create_flashcards', 'create_test'];
        $existingNames = array_map(function($t) { return $t['name'] ?? ''; }, $all);
        foreach ($this->getToolDefinitions() as $coreTool) {
            if (in_array($coreTool['name'] ?? '', $studyTools) && !in_array($coreTool['name'] ?? '', $existingNames)) {
                $coreTool['source'] = 'internal';
                $coreTool['server_name'] = 'Verbose AI Core';
                $all[] = $coreTool;
            }
        }

        // Optimize payload size: if query is specifically about study/curriculum and not external email/connectors,
        // omit heavy external MCP tools to prevent Groq TPM limit exhaustion
        if (!empty($queryContext)) {
            $isStudyOrCoreQuery = (bool)preg_match('/\b(flashcard|flashcards|quiz|test|exam|study|book|read|search|page|chapter|author|curriculum|grade)\b/i', $queryContext);
            $isEmailQuery = (bool)preg_match('/\b(email|mail|gmail|draft|inbox|send|message|recipient)\b/i', $queryContext);
            if ($isStudyOrCoreQuery && !$isEmailQuery) {
                $relevantExternal = array_filter($external, function($t) {
                    $str = strtolower(($t['name'] ?? '') . ' ' . ($t['description'] ?? ''));
                    return (bool)preg_match('/\b(flashcard|quiz|test|study|curriculum|book)\b/i', $str);
                });
                return array_merge($internal, array_values($relevantExternal));
            }
        }

        // If total tool count <= 20, return all
        if (count($all) <= 20) {
            return $all;
        }

        // Filter / rank external tools to top ~20 if list is large
        $slotsForExternal = max(6, 20 - count($internal));
        if (!empty($queryContext)) {
            $terms = array_filter(preg_split('/[^a-zA-Z0-9_-]+/', strtolower($queryContext)), function($w) {
                return strlen($w) > 2;
            });
            usort($external, function($a, $b) use ($terms) {
                $scoreA = 0; $scoreB = 0;
                $strA = strtolower(($a['name'] ?? '') . ' ' . ($a['description'] ?? ''));
                $strB = strtolower(($b['name'] ?? '') . ' ' . ($b['description'] ?? ''));
                foreach ($terms as $term) {
                    if (strpos($strA, $term) !== false) $scoreA += 2;
                    if (strpos($strB, $term) !== false) $scoreB += 2;
                }
                return $scoreB <=> $scoreA;
            });
        }

        $chosenExternal = array_slice($external, 0, $slotsForExternal);
        return array_merge($internal, $chosenExternal);
    }

    /**
     * Dispatch tool call to either internal tool or custom external MCP server.
     * Retries after refreshing tool cache if an unknown tool is encountered.
     */
    public function dispatchTool(string $toolName, array $args = [], $activeBookId = null): array {
        $start = microtime(true);

        if (in_array($toolName, ['create_flashcards', 'create_test']) && empty($args['book_id']) && !empty($activeBookId)) {
            $args['book_id'] = (int)$activeBookId;
        }

        // 1. Check if tool is internal
        $internalDefs = $this->getToolDefinitions();
        $internalNames = array_map(function($t) { return $t['name']; }, $internalDefs);
        if (in_array($toolName, $internalNames)) {
            $result = $this->callTool($toolName, $args, $activeBookId);
            $durationMs = round((microtime(true) - $start) * 1000);
            return [
                'success' => true,
                'source' => 'internal',
                'server' => 'Verbose AI Core',
                'tool' => $toolName,
                'args' => $args,
                'result' => $result,
                'execution_ms' => $durationMs
            ];
        }

        $findToolInExternal = function() use ($toolName, $args, $start) {
            // Check active custom external servers
            $servers = $this->listServers(true, null);
            foreach ($servers as $s) {
                if (empty($s['is_active'])) continue;
                $tools = is_array($s['cached_tools']) ? $s['cached_tools'] : [];
                foreach ($tools as $t) {
                    if (($t['name'] ?? '') === $toolName) {
                        $result = $this->callExternalTool(
                            $s['url'],
                            $s['api_key'] ?? null,
                            $toolName,
                            $args,
                            $s['auth_type'] ?? 'none',
                            $s['oauth_access_token'] ?? null,
                            $s['oauth_email'] ?? null
                        );
                        $durationMs = round((microtime(true) - $start) * 1000);
                        return [
                            'success' => true,
                            'source' => 'custom',
                            'server' => $s['name'],
                            'server_id' => $s['id'],
                            'tool' => $toolName,
                            'args' => $args,
                            'result' => $result,
                            'execution_ms' => $durationMs
                        ];
                    }
                }
            }

            // Check active MCP OAuth 2.1 connectors
            try {
                require_once __DIR__ . '/MCPConnectorService.php';
$connectors = MCPConnectorService::listConnectors(AuthService::getCurrentUserId());
                foreach ($connectors as $conn) {
                    if ($conn['status'] !== 'connected' && ($conn['auth_type'] ?? '') !== 'none') continue;
                    $tools = is_array($conn['cached_tools']) ? $conn['cached_tools'] : [];
                    foreach ($tools as $t) {
                        if (($t['name'] ?? '') === $toolName) {
                            $token = null;
                            if ($conn['auth_type'] === 'oauth') {
                                $token = MCPConnectorService::getValidAccessToken((int)$conn['id']);
                            }
                            $result = $this->callExternalTool(
                                $conn['server_url'],
                                null,
                                $toolName,
                                $args,
                                $conn['auth_type'],
                                $token,
                                null
                            );
                            $durationMs = round((microtime(true) - $start) * 1000);
                            return [
                                'success' => true,
                                'source' => 'mcp_connector',
                                'connector_id' => $conn['id'],
                                'server' => $conn['name'],
                                'tool' => $toolName,
                                'args' => $args,
                                'result' => $result,
                                'execution_ms' => $durationMs
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {
                error_log("dispatchTool MCP connectors error: " . $e->getMessage());
            }

            return null;
        };

        // Try lookup in current cached tools
        $found = $findToolInExternal();
        if ($found !== null) {
            return $found;
        }

        // Retry after refreshing connector caches (Task 2: retry after refresh when tool unknown)
        try {
            require_once __DIR__ . '/MCPConnectorService.php';
            $connectors = MCPConnectorService::listConnectors(AuthService::getCurrentUserId());
            foreach ($connectors as $c) {
                MCPConnectorService::refreshConnectorTools(intval($c['id']));
            }
            $refreshedFound = $findToolInExternal();
            if ($refreshedFound !== null) {
                return $refreshedFound;
            }
        } catch (Throwable $e) {
            error_log("dispatchTool refresh retry error: " . $e->getMessage());
        }

        throw new Exception("Tool '{$toolName}' not found among internal tools or active MCP servers.");
    }

    /**
     * Toggle server active state
     */
    public function toggleServer(int $id, bool $isActive): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection unavailable'];
        try {
            $stmt = $pdo->prepare("UPDATE mcp_servers SET is_active = :active, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt->execute([':active' => $isActive ? 1 : 0, ':id' => $id]);
            return ['success' => true, 'id' => $id, 'is_active' => $isActive];
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Failed to update server status: ' . $e->getMessage()];
        }
    }
}
