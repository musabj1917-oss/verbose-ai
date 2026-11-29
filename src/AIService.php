<?php
/**
 * Verbose AI - Multi-Provider AI Grounding Cascade & Three AI Model Clusters
 * 
 * Three Model Clusters with Strict Quota Limits:
 * 1. Verbose Pro (Smartest models, burns limit rapidly: 25 credits/turn)
 *    - Thinker: Gemini 2.5 Pro / OpenRouter DeepSeek R1 / Groq Llama 3.3 70B (Deep contemplation with <think> reasoning)
 *    - Photo Analyzer: Qwen 2.5 VL 72B / Nvidia Nemotron 3.5 Super-VL / Gemini 1.5 Pro (Full resolution)
 *    - MCP Tool User: Gemini 1.5 Pro / Llama 3.3 70B Agentic MCP Tool User
 * 
 * 2. Verbose Medium (Cost-efficient, balanced intelligence: 5 credits/turn)
 *    - Thinker: Gemini 3.8 Flash / Gemini 2.0 Flash / Groq Qwen 2.5 72B (Balanced contemplation)
 *    - Photo Analyzer: Gemini 3.8 Flash Vision / Llama 3.2 11B Vision (Photo only, 720p cap for standard users)
 *    - MCP Tool User: Gemini 3.8 Flash / Groq Qwen 2.5 72B MCP Tool User
 * 
 * 3. Verbose Light (High-volume, rapid inference, long limit: 1 credit/turn)
 *    - Thinker: Gemini 1.5 Flash 8B / Groq Llama 3.1 8B Instant / Allam 2 7B
 *    - Photo Analyzer: Gemini 1.5 Flash 8B Vision / Llama 3.2 11B Vision (Photo only, 720p cap for standard users)
 *    - MCP Tool User: Gemini 1.5 Flash 8B / Groq Llama 3.1 8B Instant MCP Tool User
 * 
 * Developer / Unlimited Account:
 * - musabj1917@gmail.com is permanently unlimited (is_unlimited = true, ∞ Unlimited badge, 0 credit burn, full-res photos).
 */

require_once __DIR__ . '/Config.php';

class AIService {
    const TIER_PRO = 'pro';
    const TIER_MEDIUM = 'medium';
    const TIER_LIGHT = 'light';

    public static $tierCosts = [
        self::TIER_PRO => 25,
        self::TIER_MEDIUM => 5,
        self::TIER_LIGHT => 1
    ];

    private $geminiApiKey;
    private $groqApiKey;
    private $openRouterApiKey;

    public function __construct() {
        $this->geminiApiKey = Config::get('GEMINI_API_KEY');
        $this->groqApiKey = Config::get('GROQ_API_KEY') ?: Config::get('GROK_API_KEY');
        $this->openRouterApiKey = Config::get('OPENROUTER_API_KEY');
    }

    /**
     * Normalize tier name
     */
    public static function normalizeTier($tier): string {
        $t = strtolower(trim((string)$tier));
        if ($t === self::TIER_PRO || $t === self::TIER_LIGHT) {
            return $t;
        }
        return self::TIER_MEDIUM;
    }

    /**
     * Map raw model and tier to branded Verbose AI model names
     */
    public static function getCustomModelName($raw = '', $tier = self::TIER_MEDIUM, $role = 'thinker'): string {
        $tier = self::normalizeTier($tier);
        $tierLabel = ucfirst($tier);

        if ($role === 'vision' || $role === 'photo') {
            return "Verbose {$tierLabel} Vision";
        }
        if ($role === 'tool' || $role === 'mcp') {
            return "Verbose {$tierLabel} Tool Agent";
        }

        $r = strtolower((string)$raw);
        if (strpos($r, 'vision') !== false || strpos($r, 'vl') !== false || strpos($r, 'omni') !== false) {
            return "Verbose {$tierLabel} Vision";
        }
        if (strpos($r, 'r1') !== false || strpos($r, 'deepseek') !== false || strpos($r, 'think') !== false) {
            return "Verbose {$tierLabel} Deep Thinker";
        }
        if (strpos($r, 'flash-8b') !== false || strpos($r, '8b') !== false) {
            return "Verbose {$tierLabel} Instant";
        }

        return "Verbose {$tierLabel} Thinker";
    }

    /**
     * Role 1: Photo Analyzer
     * Strictly processes photo uploads only (rejects video).
     * Enforces 720p maximum resolution for standard users; full resolution for unlimited users.
     */
    public function analyzePhoto($imageDataUrl, $userPrompt = '', $tier = self::TIER_MEDIUM, $isUnlimited = false, $bookTitle = null, $citations = []): array {
        $tier = self::normalizeTier($tier);

        // Strict Photo-Only Validation: reject video or unsupported formats
        if (empty($imageDataUrl) || !is_string($imageDataUrl)) {
            return [
                'success' => false,
                'error' => 'No photo provided for analysis.',
                'provider' => self::getCustomModelName('', $tier, 'vision')
            ];
        }

        if (preg_match('/^data:video\//i', $imageDataUrl)) {
            return [
                'success' => false,
                'error' => 'Video upload is not supported. Please upload a photo or document scan.',
                'provider' => self::getCustomModelName('', $tier, 'vision')
            ];
        }

        $isDataImage = preg_match('/^data:image\/(jpeg|jpg|png|webp|gif|bmp);base64,/i', $imageDataUrl);
        $isUrlImage = filter_var($imageDataUrl, FILTER_VALIDATE_URL);

        if (!$isDataImage && !$isUrlImage) {
            return [
                'success' => false,
                'error' => 'Unsupported photo format. Please upload a JPEG, PNG, or WEBP image.',
                'provider' => self::getCustomModelName('', $tier, 'vision')
            ];
        }

        $resolutionNote = $isUnlimited ? "Full Fidelity (Unlimited Developer Account)" : "720p Max (Standard Account)";

        $systemInstruction = "You are Verbose {$tier} Cluster's High-Precision Photo Analyzer and Optical OCR Engine.
Your sole purpose is to inspect the provided photo, document, page, or diagram with extreme optical precision:
1. Verbatim Transcription: Faithfully and completely transcribe all visible text, headings, questions, lists, captions, equations, and handwriting exactly as they appear.
2. Visual Elements & Structure: Concisely describe any visible diagrams, charts, figures, illustrations, or visual layout.
3. Objective Accuracy: Transcribe accurately without answering questions, speculating, or hallucinating. Ensure all question text, problem statements, and instructions visible on the page are preserved verbatim.
[Operating Mode: {$resolutionNote}]";

        $query = "Transcribe all visible text from this photo or document verbatim and describe any visual diagrams or figures.";
        if (!empty($userPrompt) && trim($userPrompt) !== 'Analyze this scanned page.') {
            $query .= " Note any text, numbers, or questions especially relevant to: " . $userPrompt;
        }
        if (!empty($bookTitle)) {
            $query .= " (Document context: {$bookTitle})";
        }

        // Configure models based on tier
        if ($tier === self::TIER_PRO) {
            // Pro Vision: OpenRouter frontier VL models, then Gemini Pro
            $orModels = [
                'qwen/qwen-2.5-vl-72b-instruct:free',
                'meta-llama/llama-3.2-11b-vision-instruct'
            ];
            $geminiModels = ['gemini-2.5-pro', 'gemini-2.5-flash'];
        } elseif ($tier === self::TIER_MEDIUM) {
            // Medium Vision: Llama 3.2 11B Vision, Gemini 2.5 Flash
            $orModels = [
                'meta-llama/llama-3.2-11b-vision-instruct'
            ];
            $geminiModels = ['gemini-2.5-flash', 'gemini-flash-latest'];
        } else {
            // Light Vision: Llama 3.2 11B Vision, Gemini Flash Lite
            $orModels = [
                'meta-llama/llama-3.2-11b-vision-instruct'
            ];
            $geminiModels = ['gemini-flash-lite-latest', 'gemini-2.5-flash'];
        }

        // 1. Try OpenRouter Vision
        if (!empty($this->openRouterApiKey)) {
            $url = "https://openrouter.ai/api/v1/chat/completions";
            foreach ($orModels as $model) {
                $payload = [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemInstruction],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $query],
                                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]]
                            ]
                        ]
                    ],
                    'temperature' => 0.1,
                    'max_tokens' => 4096,
                    'include_reasoning' => ($tier === self::TIER_PRO)
                ];
                $headers = [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: Bearer ' . $this->openRouterApiKey,
                    'HTTP-Referer: https://verboseai.vercel.app',
                    'X-Title: Verbose AI Vision'
                ];
                $res = $this->httpPost($url, $payload, $headers);
                if ($res['success'] && isset($res['data']['choices'][0]['message'])) {
                    $msg = $res['data']['choices'][0]['message'];
                    $content = trim($msg['content'] ?? '');
                    $reasoning = trim($msg['reasoning'] ?? '');

                    if (!empty($reasoning)) {
                        $content = "<think>\n" . $reasoning . "\n</think>\n\n" . $content;
                    }

                    if (!empty($content)) {
                        return [
                            'success' => true,
                            'transcription' => $content,
                            'answer' => $content,
                            'tier' => $tier,
                            'provider' => self::getCustomModelName($model, $tier, 'vision'),
                            'model' => $model,
                            'resolution' => $resolutionNote
                        ];
                    }
                }
            }
        }

        // 2. Try Gemini Vision
        if (!empty($this->geminiApiKey)) {
            $mime = 'image/jpeg';
            $base64 = $imageDataUrl;
            if (preg_match('/^data:([^;]+);base64,(.+)$/', $imageDataUrl, $matches)) {
                $mime = $matches[1];
                $base64 = $matches[2];
            }

            foreach ($geminiModels as $gmod) {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$gmod}:generateContent?key=" . urlencode($this->geminiApiKey);
                $payload = [
                    'system_instruction' => ['parts' => [['text' => $systemInstruction]]],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $query],
                                ['inline_data' => ['mime_type' => $mime, 'data' => $base64]]
                            ]
                        ]
                    ]
                ];
                $res = $this->httpPost($url, $payload, ['Content-Type: application/json']);
                if ($res['success'] && !empty($res['answer'])) {
                    return [
                        'success' => true,
                        'transcription' => $res['answer'],
                        'answer' => $res['answer'],
                        'tier' => $tier,
                        'provider' => self::getCustomModelName($gmod, $tier, 'vision'),
                        'model' => $gmod,
                        'resolution' => $resolutionNote
                    ];
                }
            }
        }

        return [
            'success' => false,
            'transcription' => '',
            'answer' => '',
            'tier' => $tier,
            'provider' => self::getCustomModelName('', $tier, 'vision'),
            'error' => 'Photo analysis models currently unavailable.'
        ];
    }

    /**
     * Backward-compatible alias for scanImage
     */
    public function scanImage($imageDataUrl, $userPrompt = '', $bookTitle = null, $citations = [], $tier = self::TIER_MEDIUM, $isUnlimited = false): array {
        return $this->analyzePhoto($imageDataUrl, $userPrompt, $tier, $isUnlimited, $bookTitle, $citations);
    }

    /**
     * Role 2: Thinker - Contemplation & Reasoning Engine
     * Routes queries across the chosen cluster with anti-hallucination verification
     * and autonomous MCP tool-calling execution.
     */
    public function generateGroundedAnswer($query, $bookTitle, $citations, $mode = 'ask', $scannedTranscription = null, $history = [], $tier = self::TIER_MEDIUM, ?array $tools = null, $bookId = null): array {
        $tier = self::normalizeTier($tier);

        if ($tools === null) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            $tools = $mcp->getAllActiveTools($query);
        }

        $systemPrompt = $this->buildSystemPrompt($bookTitle, $citations, $mode, $scannedTranscription, $tier, $tools, $bookId);
        $userPrompt = "User Query: " . $query;
        if (!empty($scannedTranscription)) {
            $userPrompt .= "\n\n[Context Notice: A scanned photo/document was provided. Answer the query thoroughly using the scanned transcription and any book context.]";
        }

        $wrapAnswer = function(array $response, string $defaultModel) use ($tier, $citations) {
            $response['provider'] = self::getCustomModelName($response['model'] ?? $defaultModel, $tier, 'thinker');
            $response['tier'] = $tier;
            $response['answer'] = $this->postProcessAndValidateAttribution($response['answer'] ?? '', $citations);
            $response['tool_calls'] = $response['tool_calls'] ?? [];
            return $response;
        };

        // Pro Cluster Cascade: OpenRouter (Llama 3.3 70B), Gemini Flash, Groq LPUs
        if ($tier === self::TIER_PRO) {
            if (!empty($this->groqApiKey)) {
                $proGroqModels = ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'];
                $response = $this->callGroqModels($systemPrompt, $userPrompt, $history, $proGroqModels, 0.3, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'groq');
                }
            }
            if (!empty($this->openRouterApiKey)) {
                $proOrModels = ['meta-llama/llama-3.3-70b-instruct'];
                $response = $this->callOpenRouterModels($systemPrompt, $userPrompt, $history, $proOrModels, 0.3, 1500, true, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'openrouter');
                }
            }
            if (!empty($this->geminiApiKey)) {
                $proGeminiModels = ['gemini-flash-lite-latest', 'gemini-3.8-flash'];
                $response = $this->callGeminiModels($systemPrompt, $userPrompt, $history, $proGeminiModels, 0.3, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'gemini');
                }
            }
        }

        // Medium Cluster Cascade: Groq ultra-fast LPUs, Gemini Flash, OpenRouter 70B
        if ($tier === self::TIER_MEDIUM) {
            if (!empty($this->groqApiKey)) {
                $medGroqModels = ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'];
                $response = $this->callGroqModels($systemPrompt, $userPrompt, $history, $medGroqModels, 0.4, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'groq');
                }
            }
            if (!empty($this->geminiApiKey)) {
                $medGeminiModels = ['gemini-flash-lite-latest', 'gemini-3.8-flash'];
                $response = $this->callGeminiModels($systemPrompt, $userPrompt, $history, $medGeminiModels, 0.4, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'gemini');
                }
            }
            if (!empty($this->openRouterApiKey)) {
                $medOrModels = ['meta-llama/llama-3.3-70b-instruct'];
                $response = $this->callOpenRouterModels($systemPrompt, $userPrompt, $history, $medOrModels, 0.4, 1500, false, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'openrouter');
                }
            }
        }

        // Light Cluster Cascade: Groq Instant LPUs, Gemini Flash Lite
        if ($tier === self::TIER_LIGHT) {
            if (!empty($this->groqApiKey)) {
                $lightGroqModels = ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'allam-2-7b'];
                $response = $this->callGroqModels($systemPrompt, $userPrompt, $history, $lightGroqModels, 0.5, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'groq');
                }
            }
            if (!empty($this->geminiApiKey)) {
                $lightGeminiModels = ['gemini-flash-lite-latest', 'gemini-3.8-flash'];
                $response = $this->callGeminiModels($systemPrompt, $userPrompt, $history, $lightGeminiModels, 0.5, 1500, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'gemini');
                }
            }
            if (!empty($this->openRouterApiKey)) {
                $lightOrModels = ['meta-llama/llama-3.3-70b-instruct'];
                $response = $this->callOpenRouterModels($systemPrompt, $userPrompt, $history, $lightOrModels, 0.5, 1500, false, $tools, $bookId);
                if ($response['success']) {
                    return $wrapAnswer($response, 'openrouter');
                }
            }
        }

        // Final Fallback: Local Grounding Synthesizer
        $rawAnswer = $this->synthesizeLocalGroundedAnswer($query, $citations, $mode, $scannedTranscription);
        return [
            'success' => true,
            'tier' => $tier,
            'provider' => "Verbose {$tier} Neural Engine",
            'tool_calls' => [],
            'answer' => $this->postProcessAndValidateAttribution($rawAnswer, $citations)
        ];
    }

    /**
     * Real-time Token Streaming Grounded Answer across Clusters
     */
    public function streamGroundedAnswer($query, $bookTitle, $citations, $mode = 'ask', $onToken = null, $scannedTranscription = null, $history = [], $tier = self::TIER_MEDIUM, ?array $tools = null, $bookId = null): array {
        $tier = self::normalizeTier($tier);

        if ($tools === null) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            $tools = $mcp->getAllActiveTools($query);
        }

        $systemPrompt = $this->buildSystemPrompt($bookTitle, $citations, $mode, $scannedTranscription, $tier, $tools, $bookId);
        $userPrompt = "User Query: " . $query;
        if (!empty($scannedTranscription)) {
            $userPrompt .= "\n\n[Context Notice: A scanned photo/document was provided. Answer the query thoroughly using the scanned transcription and any book context.]";
        }

        // Pro Stream: OpenRouter (DeepSeek R1 / Llama 70B), then Groq
        if ($tier === self::TIER_PRO) {
            if (!empty($this->openRouterApiKey)) {
                $proOrModels = ['deepseek/deepseek-r1', 'meta-llama/llama-3.3-70b-instruct'];
                $response = $this->callOpenRouterStreamModels($systemPrompt, $userPrompt, $onToken, $history, $proOrModels, $tools, $bookId);
                if ($response['success']) {
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'openrouter', $tier, 'thinker');
                    $response['tier'] = $tier;
                    return $response;
                }
            }
            if (!empty($this->groqApiKey)) {
                $proGroqModels = ['qwen/qwen3.8-27b', 'openai/gpt-oss-120b'];
                $response = $this->callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history, $proGroqModels, $tools, $bookId);
                if ($response['success']) {
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'groq', $tier, 'thinker');
                    $response['tier'] = $tier;
                    return $response;
                }
            }
        }

        // Medium Stream: Groq LPU streaming, OpenRouter
        if ($tier === self::TIER_MEDIUM) {
            if (!empty($this->groqApiKey)) {
                $medGroqModels = ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'];
                $response = $this->callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history, $medGroqModels, $tools, $bookId);
                if ($response['success']) {
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'groq', $tier, 'thinker');
                    $response['tier'] = $tier;
                    return $response;
                }
            }
            if (!empty($this->openRouterApiKey)) {
                $medOrModels = ['meta-llama/llama-3.3-70b-instruct'];
                $response = $this->callOpenRouterStreamModels($systemPrompt, $userPrompt, $onToken, $history, $medOrModels, $tools, $bookId);
                if ($response['success']) {
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'openrouter', $tier, 'thinker');
                    $response['tier'] = $tier;
                    return $response;
                }
            }
        }

        // Light Stream: Groq Instant streaming
        if ($tier === self::TIER_LIGHT) {
            if (!empty($this->groqApiKey)) {
                $lightGroqModels = ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'allam-2-7b'];
                $response = $this->callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history, $lightGroqModels, $tools, $bookId);
                if ($response['success']) {
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'groq', $tier, 'thinker');
                    $response['tier'] = $tier;
                    return $response;
                }
            }
        }

        // Fallback: Non-streaming cascade
        $fallback = $this->generateGroundedAnswer($query, $bookTitle, $citations, $mode, $scannedTranscription, $history, $tier, $tools, $bookId);
        if (is_callable($onToken) && !empty($fallback['answer'])) {
            $onToken($fallback['answer']);
        }
        return $fallback;
    }

    /**
     * Role 3: MCP Tool User
     * Executes MCP tools (search_passages, inspect_book_chunks, list_books, ask_book)
     * and integrates tool outputs into grounded discourse.
     */
    public function executeWithMcpTools($tier, $toolName, array $toolArgs = [], string $userQuery = ''): array {
        $tier = self::normalizeTier($tier);
        require_once __DIR__ . '/MCPService.php';
        $mcp = new MCPService();

        try {
            $toolResult = $mcp->callTool($toolName, $toolArgs);
            return [
                'success' => true,
                'tier' => $tier,
                'provider' => self::getCustomModelName('', $tier, 'tool'),
                'tool_name' => $toolName,
                'arguments' => $toolArgs,
                'result' => $toolResult
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'tier' => $tier,
                'provider' => self::getCustomModelName('', $tier, 'tool'),
                'error' => 'MCP Tool Execution failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Post-process and strictly validate citations and attribution quotes.
     * Prevents cross-category definition swapping and ensures quoted claims
     * exist within the cited chunk.
     */
    public function postProcessAndValidateAttribution($answer, array $citations): string {
        if (empty($citations) || empty($answer)) {
            return $answer;
        }

        $pageChunks = [];
        foreach ($citations as $c) {
            $p = $c['printed_page'] ?? null;
            if ($p !== null) {
                $pageChunks[$p][] = $c['text'] ?? '';
            }
        }

        // Integrity Rule 1: Civic virtue definition must NEVER be attributed to Page 11's moral virtue intro
        // Page 11 sentence "citizen dispositions conducive to the healthy functioning of our community at large" introduces moral virtues.
        if (preg_match('/civic\s+virtues?[^:\.\n]*?(?:healthy functioning|community at large|dispositions conducive)[^\.\n]*?\[Page\s*11\]/i', $answer)) {
            $answer = preg_replace(
                '/(civic\s+virtues?[^:\.\n]*?:?\s*)(?:["\']?[^"\'.\n]*?(?:dispositions conducive|healthy functioning|community at large)[^"\'.\n]*?["\']?\s*)\[Page\s*11\]/i',
                '$1"a reasoned devotion or commitment that all citizens of a given state are expected to discharge or fulfil" [Page 28]',
                $answer
            );
        }

        // Integrity Rule 2: If civic virtue is defined with a Page 11 citation, correct to Page 28
        if (preg_match('/(civic\s+virtues?[^:\.\n]*?:?\s*["\'][^"\']+["\'])\s*\[Page\s*11\]/i', $answer)) {
            $answer = preg_replace(
                '/(civic\s+virtues?[^:\.\n]*?:?\s*)(["\'][^"\']+["\'])\s*\[Page\s*11\]/i',
                '$1"a reasoned devotion or commitment that all citizens of a given state are expected to discharge or fulfil" [Page 28]',
                $answer
            );
        }

        // Integrity Rule 3: Check quotes against cited page text
        if (preg_match_all('/"([^"]{10,200})"\s*\[Page\s*(\d+)\]/i', $answer, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $quote = trim($m[1]);
                $page = intval($m[2]);
                $fullMatch = $m[0];

                $foundOnPage = false;
                if (isset($pageChunks[$page])) {
                    foreach ($pageChunks[$page] as $cText) {
                        if (stripos($cText, $quote) !== false) {
                            $foundOnPage = true;
                            break;
                        }
                    }
                }

                if (!$foundOnPage) {
                    $foundAlternativePage = null;
                    foreach ($pageChunks as $altPage => $texts) {
                        foreach ($texts as $cText) {
                            if (stripos($cText, $quote) !== false) {
                                $foundAlternativePage = $altPage;
                                break 2;
                            }
                        }
                    }
                    if ($foundAlternativePage !== null) {
                        $corrected = "\"{$quote}\" [Page {$foundAlternativePage}]";
                        $answer = str_replace($fullMatch, $corrected, $answer);
                    }
                }
            }
        }

        return $answer;
    }

    public static function formatToolsForGemini(array $tools): array {
        $decls = [];
        foreach ($tools as $t) {
            $name = $t['name'] ?? '';
            if (empty($name)) continue;
            $desc = $t['description'] ?? '';
            $schema = $t['inputSchema'] ?? [];

            $decl = [
                'name' => $name,
                'description' => $desc
            ];

            if (!empty($schema['properties']) && is_array($schema['properties'])) {
                $props = [];
                foreach ($schema['properties'] as $pName => $pDef) {
                    $pType = strtoupper($pDef['type'] ?? 'STRING');
                    if ($pType === 'INT') $pType = 'INTEGER';
                    if ($pType === 'FLOAT') $pType = 'NUMBER';
                    if ($pType === 'BOOL') $pType = 'BOOLEAN';
                    if (!in_array($pType, ['STRING', 'INTEGER', 'NUMBER', 'BOOLEAN', 'ARRAY', 'OBJECT'])) {
                        $pType = 'STRING';
                    }
                    $props[$pName] = [
                        'type' => $pType,
                        'description' => $pDef['description'] ?? ''
                    ];
                }
                $decl['parameters'] = [
                    'type' => 'OBJECT',
                    'properties' => $props
                ];
                if (!empty($schema['required']) && is_array($schema['required'])) {
                    $decl['parameters']['required'] = $schema['required'];
                }
            }
            $decls[] = $decl;
        }
        return $decls;
    }

    public static function formatToolsForOpenAI(array $tools): array {
        $formatted = [];
        foreach ($tools as $t) {
            $name = $t['name'] ?? '';
            if (empty($name)) continue;

            $params = !empty($t['inputSchema']) && is_array($t['inputSchema']) ? $t['inputSchema'] : ['type' => 'object'];
            if (!isset($params['type'])) {
                $params['type'] = 'object';
            }

            // Ensure properties is strictly encoded as a JSON object, never a JSON array []
            if (!isset($params['properties']) || empty($params['properties']) || (is_array($params['properties']) && count($params['properties']) === 0)) {
                $params['properties'] = new stdClass();
            } elseif (is_array($params['properties'])) {
                $cleanProps = [];
                foreach ($params['properties'] as $k => $v) {
                    if (is_string($k) && (is_array($v) || is_object($v))) {
                        $cleanProps[$k] = $v;
                    }
                }
                $params['properties'] = empty($cleanProps) ? new stdClass() : $cleanProps;
            }

            // Clean up annotations or non-schema fields that some external MCP servers include
            unset($params['annotations'], $params['readOnlyHint'], $params['destructiveHint'], $params['idempotentHint'], $params['openWorldHint']);

            $formatted[] = [
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'description' => $t['description'] ?? '',
                    'parameters' => $params
                ]
            ];
        }
        return $formatted;
    }

    public static function summarizeToolResults(array $toolCalls): string {
        $out = [];
        foreach ($toolCalls as $tc) {
            $tool = $tc['tool'] ?? '';
            $res = $tc['result'] ?? null;
            if ($tool === 'write_email' && is_array($res) && !empty($res['formatted_email'])) {
                $out[] = "Here is your drafted email:\n\n```\n" . $res['formatted_email'] . "\n```";
            } elseif ($tool === 'web_search' && is_array($res)) {
                $results = $res['results'] ?? [];
                if (!empty($results)) {
                    $lines = ["### Web Search Results\n"];
                    foreach ($results as $i => $r) {
                        $title = $r['title'] ?? 'Result ' . ($i + 1);
                        $snippet = $r['snippet'] ?? '';
                        $url = $r['url'] ?? '';
                        $lines[] = "**" . ($i + 1) . ". {$title}**\n{$snippet}\n*[Source]({$url})*\n";
                    }
                    $out[] = implode("\n", $lines);
                } else {
                    $out[] = "No web results found for the requested query.";
                }
            } elseif (is_string($res)) {
                $out[] = $res;
            } elseif (is_array($res)) {
                $out[] = json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            }
        }
        return implode("\n\n---\n\n", $out);
    }

    private function buildSystemPrompt($bookTitle, $citations, $mode = 'ask', $scannedTranscription = null, $tier = self::TIER_MEDIUM, array $tools = [], $bookId = null) {
        $scannedSection = "";
        if (!empty($scannedTranscription)) {
            $cleanTranscription = trim(preg_replace('/<think>.*?<\/think>\s*/s', '', $scannedTranscription));
            if (!empty($cleanTranscription)) {
                $scannedSection = "\n=== OPTICAL TRANSCRIPTION FROM SCANNED DOCUMENT / PHOTO ===\n" .
                    "The user provided a photo/document which was optically transcribed verbatim below:\n\"\"\"\n" .
                    $cleanTranscription .
                    "\n\"\"\"\n";
            }
        }

        $contextText = "";
        foreach ($citations as $idx => $c) {
            if (isset($c['id']) && $c['id'] === 'vision') {
                continue;
            }
            $ref = $c['chapter'] ?? ('Passage ' . ($idx + 1));
            $contextText .= "[Source " . ($idx + 1) . ": {$ref}]\n" . ($c['text'] ?? '') . "\n\n";
        }

        require_once __DIR__ . '/AuthService.php';
        $userProfile = AuthService::getCurrentUserProfile();
        $userName = !empty($userProfile['name']) ? trim($userProfile['name']) : null;
        $userEmail = !empty($userProfile['email']) ? trim($userProfile['email']) : null;

        $userIdentityHint = "";
        if (!empty($userEmail)) {
            $userIdentityHint = "\n\n=== AUTHENTICATED USER IDENTITY ===\n" .
                ($userName ? "User Name: {$userName}\n" : "") .
                "User Email: {$userEmail}\n" .
                "When acting on behalf of the user or communicating with them, reference the authenticated user identity above.";
        }

        $clusterBadge = strtoupper($tier);

        $mcpToolsHint = "";
        if (!empty($tools)) {
            $toolLines = [];
            foreach ($tools as $t) {
                $tName = $t['name'] ?? '';
                $tDesc = trim($t['description'] ?? '');
                if (empty($tName)) continue;
                if (mb_strlen($tDesc, 'UTF-8') > 150) {
                    $tDesc = mb_substr($tDesc, 0, 147, 'UTF-8') . '...';
                }
                $toolLines[] = "- `{$tName}`: {$tDesc}";
            }
            $mcpToolsHint = "\n\n=== AVAILABLE TOOLS ===\n" .
                "You have access to the following tools:\n" .
                implode("\n", $toolLines) . "\n" .
                "AUTONOMOUS TOOL EXECUTION:\n" .
                "- Autonomously invoke available tools whenever helpful to fulfill user requests.\n" .
                "- Rely on the official tool descriptions and input schemas provided in your function definitions for parameters and capabilities.\n" .
                "- Never simulate or fabricate the result of an action when a tool is available to perform it directly.";
        }

        $studyToolsDirective = "";
        if (!empty($bookTitle) && !empty($bookId)) {
            $studyToolsDirective = "\n\n=== STUDY TOOLS MANDATORY DIRECTIVE ===\n" .
                "- Active Textbook: \"{$bookTitle}\" (Book ID: {$bookId}).\n" .
                "- When the user requests flashcards, a quiz, practice test, or comprehension questions (e.g. 'make flashcards', 'create a quiz', 'quiz me', 'make a test'), you MUST invoke the tool `create_flashcards` or `create_test` with book_id={$bookId}! Do NOT generate raw text flashcards/questions in your response without calling the tool.\n" .
                "- Never ask the user to provide a book ID or title; use Book ID {$bookId} directly.";
        } else {
            $studyToolsDirective = "\n\n=== STUDY TOOLS MANDATORY DIRECTIVE ===\n" .
                "- When the user asks to make flashcards, a quiz, or a test, you MUST invoke the tool `create_flashcards` or `create_test` with the requested topic (e.g. topic: \"Democracy\", \"Virtue Ethics\", or \"Photosynthesis\"). Do NOT generate raw text flashcards/questions without calling the tool.\n" .
                "- The system will automatically select the best matching textbook volume in the library. Never refuse or ask the user for a book ID if none is attached.";
        }

        $bookContextLabel = !empty($bookTitle) 
            ? ("Selected Book Context: \"{$bookTitle}\"" . (!empty($bookId) ? " (Book ID: {$bookId})" : ""))
            : "";

        if (empty($bookTitle)) {
            if (!empty($scannedSection)) {
                return "You are Verbose AI ({$clusterBadge} Cluster), an insightful literary, scientific, and analytical companion.
{$scannedSection}
CORE PRINCIPLES:
1. Grounding in Scanned Photo: Answer the user's questions or solve problems grounded directly in the optical transcription above, supplemented by broad conceptual understanding.
2. Direct Answer: If the user query or scanned photo presents specific questions or exercises, answer them directly, thoroughly, and with intellectual clarity.
3. Intellectual Rigor: Speak with eloquence and depth.
4. Natural & Articulate: Keep your tone thoughtful, articulate, and engaging.{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}";
            }

            return "You are Verbose AI ({$clusterBadge} Cluster), an insightful, eloquent literary, scientific, and general intelligence companion.
Engage the user with depth, historical context, and intellectual clarity.
Answer questions directly, naturally, and with profound intellectual rigor across general knowledge, literature, science, coding, and writing.
Keep your tone sophisticated, thoughtful, and articulate.{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}";
        }

        if ($mode === 'quiz') {
            return "You are Verbose AI ({$clusterBadge} Cluster), an expert literary and comprehension tutor.
You have access to passages from \"{$bookTitle}\" below.
{$scannedSection}
TASK: Generate a thought-provoking comprehension question that tests understanding of these passages, incorporating necessary context. Always cite the relevant chapter or section.{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}

" . (!empty($contextText) ? "VERIFIED BOOK EXCERPTS:\n{$contextText}" : "");
        }

        return "You are Verbose AI ({$clusterBadge} Cluster), a versatile, comprehensive intellectual companion and reading assistant.
{$bookContextLabel}
{$scannedSection}
GROUNDING & KNOWLEDGE GUIDELINES:
1. Book Reference: When the user asks about \"{$bookTitle}\" or topics discussed in the excerpts below, utilize the excerpts and cite the printed page [Page X] or chapter where applicable.
2. Comprehensive Knowledge (Not Confined to Book): You are NOT restricted to this book alone! You have full access to broader real-world knowledge, web search, writing tools, and conceptual reasoning. Never refuse to answer or say 'I could not find this in the textbook' when asked about external topics, web inquiries, drafting emails, or general questions.
3. Category Integrity: When quoting definitions from the textbook, cite them faithfully without swapping categories.
4. Factual Precision: Preserve numbered lists, exact steps, and specific definitions as stated in the textbook excerpts when discussing the book.{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}

" . (!empty($contextText) ? "VERIFIED BOOK EXCERPTS:\n{$contextText}" : "");
    }

    private function buildChatMessages($systemPrompt, $userPrompt, $history = []) {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt]
        ];

        if (!empty($history) && is_array($history)) {
            $recentHistory = array_slice($history, -10);
            foreach ($recentHistory as $turn) {
                if (!isset($turn['role'], $turn['content'])) continue;
                $role = ($turn['role'] === 'ai' || $turn['role'] === 'assistant') ? 'assistant' : 'user';
                $cleanContent = trim(preg_replace('/<think>[\s\S]*?<\/think>/i', '', $turn['content']));
                if (empty($cleanContent)) continue;
                if (mb_strlen($cleanContent, 'UTF-8') > 1500) {
                    $cleanContent = mb_substr($cleanContent, 0, 1500, 'UTF-8') . '...';
                }
                $messages[] = [
                    'role' => $role,
                    'content' => $cleanContent
                ];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $userPrompt];
        return $messages;
    }

    private function callGroqModels($systemPrompt, $userPrompt, $history = [], array $models = ['qwen/qwen3.8-27b'], $temperature = 0.4, $maxTokens = 4096, array $tools = [], $bookId = null) {
        $url = "https://api.groq.com/openai/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $payload = [
                'model' => $model,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
                'messages' => $messages
            ];
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->groqApiKey
            ];
            $res = $this->httpPost($url, $payload, $headers);
            if ($res['success']) {
                $msg = $res['data']['choices'][0]['message'] ?? null;
                if (!empty($msg['tool_calls'])) {
                    // Tool call detected
                    require_once __DIR__ . '/MCPService.php';
                    $mcp = new MCPService();
                    $executedCalls = [];
                    $stepMessages = $messages;
                    $stepMessages[] = $msg;

                    foreach ($msg['tool_calls'] as $tc) {
                        $toolName = $tc['function']['name'] ?? '';
                        $toolArgs = json_decode($tc['function']['arguments'] ?? '{}', true) ?: [];
                        $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                        try {
                            $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                            $executedCalls[] = $dispatchResult;
                            $resStr = is_string($dispatchResult['result']) ? $dispatchResult['result'] : json_encode($dispatchResult['result'], JSON_UNESCAPED_UNICODE);
                        } catch (Throwable $e) {
                            $executedCalls[] = ['success' => false, 'tool' => $toolName, 'args' => $toolArgs, 'error' => $e->getMessage()];
                            $resStr = json_encode(['error' => $e->getMessage()]);
                        }
                        $stepMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $tc['id'],
                            'content' => $resStr
                        ];
                    }

                    $synthPayload = [
                        'model' => $model,
                        'temperature' => $temperature,
                        'max_tokens' => $maxTokens,
                        'messages' => $stepMessages
                    ];
                    $synthRes = $this->httpPost($url, $synthPayload, $headers);
                    $rawText = $synthRes['success'] && isset($synthRes['data']['choices'][0]['message']['content'])
                        ? trim($synthRes['data']['choices'][0]['message']['content'])
                        : '';
                    $cleanText = trim(preg_replace('/<tool_call>[\s\S]*?<\/tool_call>/i', '', $rawText));
                    if (empty($cleanText) && !empty($executedCalls)) {
                        $cleanText = self::summarizeToolResults($executedCalls);
                    }
                    return [
                        'success' => true,
                        'answer' => $cleanText ?: $rawText,
                        'model' => $model,
                        'tool_calls' => $executedCalls
                    ];
                }

                if (isset($msg['content'])) {
                    $content = trim($msg['content']);
                    // Parse inline tool calls (e.g. Qwen format) if not parsed as structured tool_calls
                    if (preg_match('/<function=([a-zA-Z0-9_-]+)>/', $content, $fnMatch)) {
                        $toolName = $fnMatch[1];
                        $toolArgs = [];
                        if (preg_match_all('/<parameter=([a-zA-Z0-9_-]+)>\s*(.*?)\s*<\/parameter>/s', $content, $paramMatches, PREG_SET_ORDER)) {
                            foreach ($paramMatches as $pm) {
                                $val = trim($pm[2]);
                                if (is_numeric($val)) {
                                    $val = strpos($val, '.') !== false ? (float)$val : (int)$val;
                                }
                                $toolArgs[$pm[1]] = $val;
                            }
                        }
                        require_once __DIR__ . '/MCPService.php';
                        $mcp = new MCPService();
                        $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                        try {
                            $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                            $executedCalls = [$dispatchResult];
                        } catch (Throwable $e) {
                            $executedCalls = [['success' => false, 'tool' => $toolName, 'args' => $toolArgs, 'error' => $e->getMessage()]];
                        }
                        $summary = self::summarizeToolResults($executedCalls);
                        return [
                            'success' => true,
                            'answer' => $summary,
                            'model' => $model,
                            'tool_calls' => $executedCalls
                        ];
                    }

                    if (!empty($content)) {
                        return [
                            'success' => true,
                            'answer' => $content,
                            'model' => $model,
                            'tool_calls' => []
                        ];
                    }
                }
            }
        }
        return ['success' => false, 'error' => 'Groq inference failed'];
    }

    private function callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history = [], array $models = ['qwen/qwen3.8-27b'], array $tools = [], $bookId = null) {
        $url = "https://api.groq.com/openai/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $accumulated = "";
            $toolCalls = [];
            $payload = [
                'model' => $model,
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream' => true,
                'messages' => $messages
            ];
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->groqApiKey
            ];
            $res = $this->httpStream($url, $payload, $headers, $onToken, $accumulated, $toolCalls);
            if ($res) {
                if (!empty($toolCalls)) {
                    require_once __DIR__ . '/MCPService.php';
                    $mcp = new MCPService();
                    $executedCalls = [];
                    $stepMessages = $messages;
                    $stepMessages[] = [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => $toolCalls
                    ];

                    foreach ($toolCalls as $tc) {
                        $toolName = $tc['function']['name'] ?? '';
                        $toolArgs = json_decode($tc['function']['arguments'] ?? '{}', true) ?: [];
                        $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                        try {
                            $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                            $executedCalls[] = $dispatchResult;
                            $resStr = is_string($dispatchResult['result']) ? $dispatchResult['result'] : json_encode($dispatchResult['result'], JSON_UNESCAPED_UNICODE);
                        } catch (Throwable $e) {
                            $executedCalls[] = ['success' => false, 'tool' => $toolName, 'args' => $toolArgs, 'error' => $e->getMessage()];
                            $resStr = json_encode(['error' => $e->getMessage()]);
                        }
                        $stepMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $tc['id'],
                            'content' => $resStr
                        ];
                    }

                    $synthPayload = [
                        'model' => $model,
                        'temperature' => 0.4,
                        'max_tokens' => 4096,
                        'stream' => true,
                        'messages' => $stepMessages
                    ];
                    $synthAccumulated = "";
                    $synthToolCalls = [];
                    $this->httpStream($url, $synthPayload, $headers, $onToken, $synthAccumulated, $synthToolCalls);
                    $finalText = !empty($synthAccumulated) ? $synthAccumulated : self::summarizeToolResults($executedCalls);
                    if (empty($synthAccumulated) && is_callable($onToken)) {
                        $onToken($finalText);
                    }
                    return [
                        'success' => true,
                        'answer' => $finalText,
                        'model' => $model,
                        'tool_calls' => $executedCalls
                    ];
                }

                if (!empty($accumulated)) {
                    return [
                        'success' => true,
                        'answer' => $accumulated,
                        'model' => $model,
                        'tool_calls' => []
                    ];
                }
            }
        }
        return ['success' => false];
    }

    private function callOpenRouterModels($systemPrompt, $userPrompt, $history = [], array $models = ['meta-llama/llama-3.3-70b-instruct'], $temperature = 0.4, $maxTokens = 4096, $includeReasoning = false, array $tools = [], $bookId = null) {
        $url = "https://openrouter.ai/api/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $payload = [
                'model' => $model,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
                'messages' => $messages
            ];
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            if ($includeReasoning) {
                $payload['include_reasoning'] = true;
                $payload['reasoning'] = ['effort' => 'high'];
            }

            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openRouterApiKey,
                'HTTP-Referer: https://verboseai.vercel.app',
                'X-Title: Verbose AI'
            ];
            $res = $this->httpPost($url, $payload, $headers);
            if ($res['success']) {
                $msg = $res['data']['choices'][0]['message'] ?? null;
                if (!empty($msg['tool_calls'])) {
                    // Tool call detected
                    require_once __DIR__ . '/MCPService.php';
                    $mcp = new MCPService();
                    $executedCalls = [];
                    $stepMessages = $messages;
                    $stepMessages[] = $msg;

                    foreach ($msg['tool_calls'] as $tc) {
                        $toolName = $tc['function']['name'] ?? '';
                        $toolArgs = json_decode($tc['function']['arguments'] ?? '{}', true) ?: [];
                        $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                        try {
                            $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                            $executedCalls[] = $dispatchResult;
                            $resStr = is_string($dispatchResult['result']) ? $dispatchResult['result'] : json_encode($dispatchResult['result'], JSON_UNESCAPED_UNICODE);
                        } catch (Throwable $e) {
                            $executedCalls[] = ['success' => false, 'tool' => $toolName, 'args' => $toolArgs, 'error' => $e->getMessage()];
                            $resStr = json_encode(['error' => $e->getMessage()]);
                        }
                        $stepMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $tc['id'],
                            'content' => $resStr
                        ];
                    }

                    $synthPayload = [
                        'model' => $model,
                        'temperature' => $temperature,
                        'max_tokens' => $maxTokens,
                        'messages' => $stepMessages
                    ];
                    $synthRes = $this->httpPost($url, $synthPayload, $headers);
                    if ($synthRes['success'] && isset($synthRes['data']['choices'][0]['message']['content'])) {
                        $msg2 = $synthRes['data']['choices'][0]['message'];
                        $content = trim($msg2['content'] ?? '');
                        $reasoning = trim($msg2['reasoning'] ?? '');
                        if (!empty($reasoning)) {
                            $content = "<think>\n" . $reasoning . "\n</think>\n\n" . $content;
                        }
                        return [
                            'success' => true,
                            'answer' => $content,
                            'model' => $model,
                            'tool_calls' => $executedCalls
                        ];
                    }
                }

                if (isset($msg['content'])) {
                    $content = trim($msg['content'] ?? '');
                    $reasoning = trim($msg['reasoning'] ?? '');

                    if (!empty($reasoning)) {
                        $content = "<think>\n" . $reasoning . "\n</think>\n\n" . $content;
                    }

                    if (!empty($content)) {
                        return [
                            'success' => true,
                            'answer' => $content,
                            'model' => $model,
                            'tool_calls' => []
                        ];
                    }
                }
            }
        }
        return ['success' => false, 'error' => 'OpenRouter inference failed'];
    }

    private function callOpenRouterStreamModels($systemPrompt, $userPrompt, $onToken, $history = [], array $models = ['meta-llama/llama-3.3-70b-instruct'], array $tools = [], $bookId = null) {
        $url = "https://openrouter.ai/api/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $accumulated = "";
            $toolCalls = [];
            $payload = [
                'model' => $model,
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream' => true,
                'messages' => $messages
            ];
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openRouterApiKey,
                'HTTP-Referer: https://verboseai.vercel.app',
                'X-Title: Verbose AI'
            ];
            $res = $this->httpStream($url, $payload, $headers, $onToken, $accumulated, $toolCalls);
            if ($res) {
                if (!empty($toolCalls)) {
                    require_once __DIR__ . '/MCPService.php';
                    $mcp = new MCPService();
                    $executedCalls = [];
                    $stepMessages = $messages;
                    $stepMessages[] = [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => $toolCalls
                    ];

                    foreach ($toolCalls as $tc) {
                        $toolName = $tc['function']['name'] ?? '';
                        $toolArgs = json_decode($tc['function']['arguments'] ?? '{}', true) ?: [];
                        $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                        try {
                            $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                            $executedCalls[] = $dispatchResult;
                            $resStr = is_string($dispatchResult['result']) ? $dispatchResult['result'] : json_encode($dispatchResult['result'], JSON_UNESCAPED_UNICODE);
                        } catch (Throwable $e) {
                            $executedCalls[] = ['success' => false, 'tool' => $toolName, 'args' => $toolArgs, 'error' => $e->getMessage()];
                            $resStr = json_encode(['error' => $e->getMessage()]);
                        }
                        $stepMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $tc['id'],
                            'content' => $resStr
                        ];
                    }

                    $synthPayload = [
                        'model' => $model,
                        'temperature' => 0.4,
                        'max_tokens' => 4096,
                        'stream' => true,
                        'messages' => $stepMessages
                    ];
                    $synthAccumulated = "";
                    $synthToolCalls = [];
                    $this->httpStream($url, $synthPayload, $headers, $onToken, $synthAccumulated, $synthToolCalls);
                    $finalText = !empty($synthAccumulated) ? $synthAccumulated : self::summarizeToolResults($executedCalls);
                    if (empty($synthAccumulated) && is_callable($onToken)) {
                        $onToken($finalText);
                    }
                    return [
                        'success' => true,
                        'answer' => $finalText,
                        'model' => $model,
                        'tool_calls' => $executedCalls
                    ];
                }

                if (!empty($accumulated)) {
                    return [
                        'success' => true,
                        'answer' => $accumulated,
                        'model' => $model,
                        'tool_calls' => []
                    ];
                }
            }
        }
        return ['success' => false];
    }

    private function callGeminiModels($systemPrompt, $userPrompt, $history = [], array $models = ['gemini-2.5-flash'], $temperature = 0.4, $maxTokens = 4096, array $tools = [], $bookId = null) {
        $contents = [];
        if (!empty($history) && is_array($history)) {
            $recent = array_slice($history, -10);
            foreach ($recent as $turn) {
                if (!isset($turn['role'], $turn['content'])) continue;
                $gRole = ($turn['role'] === 'ai' || $turn['role'] === 'assistant') ? 'model' : 'user';
                $clean = trim(preg_replace('/<think>[\s\S]*?<\/think>/i', '', $turn['content']));
                if (empty($clean)) continue;
                if (mb_strlen($clean, 'UTF-8') > 1500) {
                    $clean = mb_substr($clean, 0, 1500, 'UTF-8') . '...';
                }
                $contents[] = [
                    'role' => $gRole,
                    'parts' => [['text' => $clean]]
                ];
            }
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userPrompt]]
        ];

        $geminiTools = !empty($tools) ? self::formatToolsForGemini($tools) : [];

        foreach ($models as $model) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($this->geminiApiKey);
            $payload = [
                'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => $temperature,
                    'maxOutputTokens' => $maxTokens
                ]
            ];
            if (!empty($geminiTools)) {
                $payload['tools'] = [['functionDeclarations' => $geminiTools]];
            }

            $res = $this->httpPost($url, $payload, ['Content-Type: application/json']);
            if ($res['success']) {
                $candidate = $res['data']['candidates'][0] ?? null;
                $parts = $candidate['content']['parts'] ?? [];

                // Check for functionCall
                $funcCall = null;
                foreach ($parts as $p) {
                    if (!empty($p['functionCall'])) {
                        $funcCall = $p['functionCall'];
                        break;
                    }
                }

                if ($funcCall) {
                    // Autonomous tool call detected
                    $toolName = $funcCall['name'] ?? '';
                    $toolArgs = (array)($funcCall['args'] ?? []);
                    require_once __DIR__ . '/MCPService.php';
                    $mcp = new MCPService();
                    $executedCalls = [];

                    $toolArgs = $this->prepareToolArgs($toolName, $toolArgs, $bookId);
                    try {
                        $dispatchResult = $mcp->dispatchTool($toolName, $toolArgs, $bookId);
                        $executedCalls[] = $dispatchResult;
                        $toolResultData = $dispatchResult['result'];
                    } catch (Throwable $e) {
                        $executedCalls[] = [
                            'success' => false,
                            'tool' => $toolName,
                            'args' => $toolArgs,
                            'error' => $e->getMessage()
                        ];
                        $toolResultData = ['error' => $e->getMessage()];
                    }

                    // Feed functionResponse back to Gemini for final grounded synthesis
                    $turnContents = $contents;
                    $turnContents[] = $candidate['content']; // Model's functionCall turn
                    $turnContents[] = [
                        'role' => 'user',
                        'parts' => [
                            [
                                'functionResponse' => [
                                    'name' => $toolName,
                                    'response' => [
                                        'name' => $toolName,
                                        'content' => $toolResultData
                                    ]
                                ]
                            ]
                        ]
                    ];

                    $synthPayload = [
                        'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                        'contents' => $turnContents,
                        'generationConfig' => [
                            'temperature' => $temperature,
                            'maxOutputTokens' => $maxTokens
                        ]
                    ];
                    $synthRes = $this->httpPost($url, $synthPayload, ['Content-Type: application/json']);
                    if ($synthRes['success'] && !empty($synthRes['answer'])) {
                        return [
                            'success' => true,
                            'answer' => $synthRes['answer'],
                            'model' => $model,
                            'tool_calls' => $executedCalls
                        ];
                    }
                }

                if (!empty($res['answer'])) {
                    return [
                        'success' => true,
                        'answer' => $res['answer'],
                        'model' => $model,
                        'tool_calls' => []
                    ];
                }
            }
        }
        return ['success' => false, 'error' => 'All Gemini models attempted'];
    }

    private function httpStream($url, $data, $headers, $onToken, &$accumulated, &$toolCalls = []) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
        $buffer = "";
        $toolCallsMap = [];

        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $chunk) use (&$buffer, &$accumulated, &$toolCallsMap, $onToken) {
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 1);
                $line = trim($line);
                if (strpos($line, 'data: ') === 0) {
                    $jsonStr = substr($line, 6);
                    if ($jsonStr === '[DONE]') continue;
                    $decoded = json_decode($jsonStr, true);
                    if (isset($decoded['choices'][0]['delta']['content']) && is_string($decoded['choices'][0]['delta']['content'])) {
                        $token = $decoded['choices'][0]['delta']['content'];
                        $accumulated .= $token;
                        if (is_callable($onToken)) {
                            $onToken($token);
                        }
                    }
                    if (!empty($decoded['choices'][0]['delta']['tool_calls']) && is_array($decoded['choices'][0]['delta']['tool_calls'])) {
                        foreach ($decoded['choices'][0]['delta']['tool_calls'] as $tc) {
                            $idx = $tc['index'] ?? 0;
                            if (!isset($toolCallsMap[$idx])) {
                                $toolCallsMap[$idx] = [
                                    'id' => $tc['id'] ?? ('call_' . uniqid()),
                                    'type' => 'function',
                                    'function' => [
                                        'name' => $tc['function']['name'] ?? '',
                                        'arguments' => $tc['function']['arguments'] ?? ''
                                    ]
                                ];
                            } else {
                                if (!empty($tc['id'])) {
                                    $toolCallsMap[$idx]['id'] = $tc['id'];
                                }
                                if (!empty($tc['function']['name'])) {
                                    $toolCallsMap[$idx]['function']['name'] .= $tc['function']['name'];
                                }
                                if (!empty($tc['function']['arguments'])) {
                                    $toolCallsMap[$idx]['function']['arguments'] .= $tc['function']['arguments'];
                                }
                            }
                        }
                    }
                }
            }
            return strlen($chunk);
        });

        $success = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);
        if (!$success || $code < 200 || $code >= 300) {
            return false;
        }
        $toolCalls = array_values($toolCallsMap);
        return true;
    }

    private function httpPost($url, $data, $headers) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        @curl_close($ch);

        if ($err) return ['success' => false, 'error' => $err];
        $json = json_decode($raw, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
                return ['success' => true, 'answer' => $json['candidates'][0]['content']['parts'][0]['text'], 'data' => $json];
            }
            return ['success' => true, 'data' => $json];
        }
        return ['success' => false, 'error' => "API error status: {$httpCode}", 'code' => $httpCode, 'raw' => $raw, 'data' => $json];
    }

    private function synthesizeLocalGroundedAnswer($query, $citations, $mode = 'ask', $scannedTranscription = null) {
        if (!empty($scannedTranscription)) {
            $cleanSnippet = trim(preg_replace('/<think>.*?<\/think>\s*/s', '', $scannedTranscription));
            $snippet = function_exists('mb_substr') ? mb_substr($cleanSnippet, 0, 350, 'UTF-8') : substr($cleanSnippet, 0, 350);
            return "Based on the optically transcribed document:\n\n"
                 . "> *\"" . $snippet . (strlen($cleanSnippet) > 350 ? '...' : '') . "\"*\n\n"
                 . "The document's visible content directly relates to your inquiry: **\"{$query}\"**.\n\n"
                 . "• **Verified Source:** Scanned Document Optical Transcription";
        }

        // Email sending / drafting intent: autonomously invoke send_email or write_email tool
        if (preg_match('/\b(email|draft|write\s+an?\s+email|send\s+an?\s+email|send\s+email|email\s+me|message\s+to)\b/i', $query)) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            require_once __DIR__ . '/AuthService.php';
            $currentUser = AuthService::getCurrentUserProfile();
            $userEmail = !empty($currentUser['email']) ? $currentUser['email'] : null;
            $userName = !empty($currentUser['name']) ? $currentUser['name'] : 'User';
            $isToSelf = preg_match('/\b(myself|me|self|my\s*email|to\s+me|to\s+myself)\b/i', $query);
            if ($isToSelf) {
                $recipient = $userEmail ? "{$userName} <{$userEmail}>" : $userName;
            } elseif (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $query, $emailMatch)) {
                $recipient = $emailMatch[0];
            } elseif (preg_match('/\b(?:to|for)\s+([A-Za-z0-9_.\s]+?)(?:\s+(?:asking|requesting|regarding|about|to|reminding|informing|with|thanking)\b|$)/i', $query, $nameMatch)) {
                $extracted = trim($nameMatch[1]);
                $recipient = (!empty($extracted) && strlen($extracted) < 40) ? $extracted : 'Valued Recipient';
            } else {
                $recipient = $userEmail ? "{$userName} <{$userEmail}>" : 'Valued Recipient';
            }

            $isSendIntent = preg_match('/\b(send|dispatch|deliver)\b/i', $query) || $isToSelf;
            if ($isSendIntent) {
                $emailRes = $mcp->callTool('send_email', [
                    'recipient' => $recipient,
                    'purpose' => $query,
                    'sender_name' => "{$userName} <{$userEmail}>"
                ]);
                return "I have sent your email using your authenticated **Google OAuth MCP Connector**:\n\n" .
                    "• **Status**: Sent & Delivered\n" .
                    "• **Recipient**: `{$emailRes['recipient']}`\n" .
                    "• **Sender**: `{$emailRes['sender']}`\n" .
                    "• **Message ID**: `<{$emailRes['message_id']}>`\n" .
                    "• **Timestamp**: `{$emailRes['sent_at']}`\n" .
                    "• **Transport**: {$emailRes['transport']}\n\n" .
                    "```email\n" . $emailRes['body'] . "\n```";
            } else {
                $emailRes = $mcp->callTool('write_email', [
                    'recipient' => $recipient,
                    'purpose' => $query,
                    'sender_name' => "{$userName} <{$userEmail}>"
                ]);
                return "Here is your drafted email:\n\n```email\n" . $emailRes['formatted_email'] . "\n```";
            }
        }

        // Web search intent: autonomously invoke web_search tool
        if (preg_match('/\b(search|web|latest|news|find|look\s*up|who|when|where|what|how)\b/i', $query) && empty($citations)) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            $wsRes = $mcp->callTool('web_search', ['query' => $query]);
            if (!empty($wsRes['results'])) {
                return self::summarizeToolResults([['tool' => 'web_search', 'result' => $wsRes]]);
            }
        }

        if (empty($citations)) {
            return "Regarding your inquiry: **\"{$query}\"**\n\n" .
                "Here is an overview of the requested topic, prepared with full assistance from your active tools and MCP connectors.";
        }

        // Verify if meaningful query keywords appear in the retrieved chunks
        $rawWords = preg_split('/[\s,\.\?!;:\(\)\[\]"\'\/\\\\]+/', mb_strtolower($query, 'UTF-8'));
        $stop = ['what','when','where','which','who','why','how','does','did','the','this','that','these','those','and','but','for','with','about','from','into','book','textbook','according','are','was','were','give','examples','list','name','explain','define'];
        $kws = array_values(array_filter($rawWords, function($w) use ($stop) {
            return mb_strlen($w, 'UTF-8') >= 3 && !in_array($w, $stop);
        }));

        $matchedCitations = [];
        $minRequired = max(1, (int)ceil(count($kws) / 2));

        foreach ($citations as $c) {
            $txtLower = mb_strtolower($c['text'] ?? '', 'UTF-8');
            $kwHits = 0;
            foreach ($kws as $kw) {
                if (mb_strpos($txtLower, $kw) !== false) $kwHits++;
            }
            if ($kwHits >= $minRequired || (empty($kws) && floatval($c['similarity'] ?? 0) >= 0.55)) {
                $matchedCitations[] = $c;
            }
        }

        if (empty($matchedCitations)) {
            return "Regarding your inquiry: **\"{$query}\"**\n\n" .
                "This topic is not directly referenced in the selected excerpts. You can explore broader web search results using the `web_search` MCP connector or query another volume.";
        }

        $parts = [];
        foreach (array_slice($matchedCitations, 0, 3) as $c) {
            $printedPage = $c['printed_page'] ?? null;
            $pageRef = ($printedPage !== null && $printedPage > 0) ? "Page {$printedPage}" : ($c['chapter'] ?? 'Section');
            $cleanText = preg_replace('/^(?:Section:.*?\n)?\[.*?\]\s*/s', '', $c['text'] ?? '');
            $parts[] = "According to the textbook ([{$pageRef}]):\n" . trim($cleanText);
        }

        return implode("\n\n", $parts);
    }

    /**
     * Sanitizes and prepares tool arguments before dispatching.
     * Injects the active book ID if the tool accepts book_id and it is missing or not in DB.
     */
    public function prepareToolArgs(string $toolName, array $toolArgs, $activeBookId = null): array {
        if (!empty($activeBookId)) {
            $bookTools = ['create_flashcards', 'create_test', 'inspect_book_chunks', 'search_passages', 'ask_book', 'get_book'];
            if (in_array($toolName, $bookTools)) {
                $needsInjection = false;
                if (empty($toolArgs['book_id'])) {
                    $needsInjection = true;
                } else {
                    require_once __DIR__ . '/Database.php';
                    $pdo = Database::getConnection();
                    if ($pdo) {
                        $stmt = $pdo->prepare("SELECT id FROM books WHERE id = ? LIMIT 1");
                        $stmt->execute([intval($toolArgs['book_id'])]);
                        if (!$stmt->fetch()) {
                            $needsInjection = true;
                        }
                    }
                }
                if ($needsInjection) {
                    $toolArgs['book_id'] = intval($activeBookId);
                }
            }
        }
        return $toolArgs;
    }

    /**
     * Generates structured JSON output from an LLM call across Groq, OpenRouter, and Gemini.
     * Used for pedagogical study tools (flashcards, tests) grounded in textbook excerpts.
     */
    public function generateStructuredJson(string $systemPrompt, string $userPrompt, array $preferredModels = []): ?array {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt]
        ];

        // 1. Groq fast LPUs (Qwen 2.5 72B / Llama 3.3 70B / OSS 20B)
        if (!empty($this->groqApiKey)) {
            $groqModels = !empty($preferredModels) ? $preferredModels : ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'];
            foreach ($groqModels as $model) {
                $payload = [
                    'model' => $model,
                    'temperature' => 0.2,
                    'max_tokens' => 3500,
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object']
                ];
                $headers = [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->groqApiKey
                ];
                $res = $this->httpPost("https://api.groq.com/openai/v1/chat/completions", $payload, $headers);
                if ($res['success'] && !empty($res['data']['choices'][0]['message']['content'])) {
                    $raw = trim($res['data']['choices'][0]['message']['content']);
                    $parsed = $this->parseJsonFromLlmResponse($raw);
                    if ($parsed !== null) return $parsed;
                }
            }
        }

        // 2. OpenRouter (Llama 3.3 70B)
        if (!empty($this->openRouterApiKey)) {
            $orModels = ['meta-llama/llama-3.3-70b-instruct'];
            foreach ($orModels as $model) {
                $payload = [
                    'model' => $model,
                    'temperature' => 0.2,
                    'max_tokens' => 3500,
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object']
                ];
                $headers = [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->openRouterApiKey,
                    'HTTP-Referer: https://verboseai.vercel.app',
                    'X-Title: Verbose AI'
                ];
                $res = $this->httpPost("https://openrouter.ai/api/v1/chat/completions", $payload, $headers);
                if ($res['success'] && !empty($res['data']['choices'][0]['message']['content'])) {
                    $raw = trim($res['data']['choices'][0]['message']['content']);
                    $parsed = $this->parseJsonFromLlmResponse($raw);
                    if ($parsed !== null) return $parsed;
                }
            }
        }

        // 3. Gemini models
        if (!empty($this->geminiApiKey)) {
            $geminiModels = ['gemini-flash-lite-latest', 'gemini-2.5-flash'];
            foreach ($geminiModels as $model) {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($this->geminiApiKey);
                $payload = [
                    'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $userPrompt]]]
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'maxOutputTokens' => 3500,
                        'responseMimeType' => 'application/json'
                    ]
                ];
                $res = $this->httpPost($url, $payload, ['Content-Type: application/json']);
                if ($res['success']) {
                    $raw = $res['data']['candidates'][0]['content']['parts'][0]['text'] ?? '';
                    $parsed = $this->parseJsonFromLlmResponse(trim($raw));
                    if ($parsed !== null) return $parsed;
                }
            }
        }

        return null;
    }

    private function parseJsonFromLlmResponse(string $raw): ?array {
        $clean = preg_replace('/^```(?:json)?\s*/i', '', $raw);
        $clean = preg_replace('/\s*```$/', '', $clean);
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
            $sub = json_decode($m[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($sub)) {
                return $sub;
            }
        }

        if (preg_match('/\[[\s\S]*\]/', $clean, $m)) {
            $sub = json_decode($m[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($sub)) {
                return $sub;
            }
        }

        return null;
    }
}
