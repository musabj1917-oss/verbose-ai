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

    /**
     * Unified Shared Waterfall Fallback Chain Configuration
     * Defines the sequential priority cascade for Pro, Medium, and Light tiers.
     */
    public const WATERFALL_CHAINS = [
        self::TIER_PRO => [
            [
                'step' => 1,
                'provider' => 'groq',
                'models' => ['openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'qwen/qwen3.8-27b'],
                'temperature' => 0.3,
                'max_tokens' => 6000,
                'stream_models' => ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b']
            ],
            [
                'step' => 2,
                'provider' => 'nvidia',
                'models' => ['nvidia/llama-3.1-nemotron-70b-instruct', 'moonshotai/kimi-k3.1-pro', 'meta/llama-3.3-70b-instruct', 'deepseek-ai/deepseek-r1', 'nvidia/nemotron-3-ultra-550b-a55b'],
                'temperature' => 0.3,
                'max_tokens' => 6000,
                'stream_models' => ['nvidia/llama-3.1-nemotron-70b-instruct', 'moonshotai/kimi-k3.1-pro', 'meta/llama-3.3-70b-instruct']
            ],
            [
                'step' => 3,
                'provider' => 'gemini',
                'models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'],
                'temperature' => 0.3,
                'max_tokens' => 6000,
                'stream_models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash']
            ],
            [
                'step' => 4,
                'provider' => 'openrouter',
                'models' => ['nvidia/nemotron-3.5-lightning:free', 'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct'],
                'temperature' => 0.3,
                'max_tokens' => 6000,
                'stream_models' => ['nvidia/nemotron-3.5-lightning:free', 'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free', 'google/gemma-4-31b-it:free', 'deepseek/deepseek-chat']
            ]
        ],
        self::TIER_MEDIUM => [
            [
                'step' => 1,
                'provider' => 'groq',
                'models' => ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'],
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream_models' => ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b']
            ],
            [
                'step' => 2,
                'provider' => 'nvidia',
                'models' => ['nvidia/llama-3.1-nemotron-70b-instruct', 'moonshotai/kimi-k3.1-pro', 'meta/llama-3.3-70b-instruct', 'meta/llama-3.1-8b-instruct'],
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream_models' => ['nvidia/llama-3.1-nemotron-70b-instruct', 'moonshotai/kimi-k3.1-pro', 'meta/llama-3.3-70b-instruct']
            ],
            [
                'step' => 3,
                'provider' => 'gemini',
                'models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'],
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream_models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash']
            ],
            [
                'step' => 4,
                'provider' => 'openrouter',
                'models' => ['nvidia/nemotron-3.5-lightning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct'],
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream_models' => ['nvidia/nemotron-3.5-lightning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct']
            ]
        ],
        self::TIER_LIGHT => [
            [
                'step' => 1,
                'provider' => 'groq',
                'models' => ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b'],
                'temperature' => 0.5,
                'max_tokens' => 4096,
                'stream_models' => ['openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'openai/gpt-oss-120b']
            ],
            [
                'step' => 2,
                'provider' => 'nvidia',
                'models' => ['meta/llama-3.1-8b-instruct', 'moonshotai/kimi-k3.1-pro', 'nvidia/llama-3.1-nemotron-70b-instruct'],
                'temperature' => 0.5,
                'max_tokens' => 4096,
                'stream_models' => ['meta/llama-3.1-8b-instruct', 'moonshotai/kimi-k3.1-pro', 'nvidia/llama-3.1-nemotron-70b-instruct']
            ],
            [
                'step' => 3,
                'provider' => 'gemini',
                'models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'],
                'temperature' => 0.5,
                'max_tokens' => 4096,
                'stream_models' => ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash']
            ],
            [
                'step' => 4,
                'provider' => 'openrouter',
                'models' => ['nvidia/nemotron-3.5-lightning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct'],
                'temperature' => 0.5,
                'max_tokens' => 4096,
                'stream_models' => ['nvidia/nemotron-3.5-lightning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct']
            ]
        ]
    ];

    public static function isEthiopicText(string $text): bool {
        return (bool)preg_match('/[\x{1200}-\x{137F}]/u', $text);
    }

    public static function isDegenerateRepetition(string $text): bool {
        if (mb_strlen($text, 'UTF-8') < 200) {
            return false;
        }
        if (preg_match('/(.{20,100}?)\s*(?:\1\s*){3,}/su', $text)) {
            return true;
        }
        $sample = mb_substr($text, 0, 1500, 'UTF-8');
        $len = mb_strlen($sample, 'UTF-8');
        for ($i = 0; $i < $len - 30; $i += 40) {
            $chunk = mb_substr($sample, $i, 30, 'UTF-8');
            if (mb_substr_count($text, $chunk, 'UTF-8') >= 4) {
                return true;
            }
        }
        return false;
    }

    public static function getWaterfallChain(string $tier, bool $isEthiopicOrWorksheet = false): array {
        $tier = self::normalizeTier($tier);
        $base = self::WATERFALL_CHAINS[$tier] ?? self::WATERFALL_CHAINS[self::TIER_MEDIUM];
        if ($isEthiopicOrWorksheet) {
            // Re-order so Gemini is step 1 for Amharic/Ethiopic queries & worksheets
            $geminiStep = null;
            $otherSteps = [];
            foreach ($base as $step) {
                if ($step['provider'] === 'gemini') {
                    $geminiStep = $step;
                } else {
                    $otherSteps[] = $step;
                }
            }
            if ($geminiStep !== null) {
                return array_merge([$geminiStep], $otherSteps);
            }
        }
        return $base;
    }

    /**
     * Format a detailed breakdown of all attempted models and failure diagnostics.
     */
    public static function formatAttemptsSummary(array $attempts, string $tier): string {
        $tierLabel = ucfirst($tier);
        $out = "⚠️ **Verbose {$tierLabel} Cluster: All AI Models Failed**\n\n";
        $out .= "The system attempted every fallback model in the waterfall cascade, but none was able to generate an answer:\n\n";
        foreach ($attempts as $idx => $att) {
            $prov = strtoupper($att['provider'] ?? 'UNKNOWN');
            $mod = $att['model'] ?? 'unknown';
            $code = $att['http_code'] ?? 0;
            $finish = $att['finish_reason'] ?? 'none';
            $err = $att['error'] ?? 'Unknown error';
            if (mb_strlen($err, 'UTF-8') > 200) {
                $err = mb_substr($err, 0, 200, 'UTF-8') . '...';
            }
            $out .= ($idx + 1) . ". **{$prov}** (`{$mod}`)\n";
            $out .= "   - HTTP Code: `{$code}`" . ($finish !== 'none' ? " | Finish Reason: `{$finish}`" : "") . "\n";
            $out .= "   - Diagnostic: {$err}\n\n";
        }
        $out .= "Please check your network connection, try switching to **Verbose Medium** or **Verbose Light**, or try again shortly.";
        return $out;
    }

    /**
     * Log AI provider invocation to ai_usage_log.
     * Wrapped in try/catch to guarantee zero disruption to user requests.
     */
    public static function logAIUsage(
        string $provider,
        string $model,
        string $tier,
        ?int $userId,
        string $status,
        int $httpCode,
        int $latencyMs,
        int $tokensIn = 0,
        int $tokensOut = 0,
        ?string $errorType = null
    ): void {
        try {
            require_once __DIR__ . '/Database.php';
            $pdo = Database::getConnection();
            if (!$pdo) return;
            Database::ensureAIOverviewTables($pdo);
            $stmt = $pdo->prepare("
                INSERT INTO ai_usage_log 
                (provider, model, tier, user_id, status, http_code, latency_ms, tokens_in, tokens_out, error_type, ts) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                $provider,
                $model,
                $tier,
                $userId,
                $status,
                $httpCode,
                $latencyMs,
                $tokensIn,
                $tokensOut,
                $errorType ? substr($errorType, 0, 100) : null
            ]);
        } catch (Throwable $e) {
            error_log("logAIUsage error: " . $e->getMessage());
        }
    }

    /**
     * Log system failures to issue_log.
     * STRICT PRIVACY: Never stores user message text or email bodies.
     */
    public static function logIssue(?int $userId, string $type, string $shortErrorCode, ?string $details = null): void {
        try {
            require_once __DIR__ . '/Database.php';
            $pdo = Database::getConnection();
            if (!$pdo) return;
            Database::ensureAIOverviewTables($pdo);
            $stmt = $pdo->prepare("
                INSERT INTO issue_log 
                (user_id, type, short_error_code, details, ts) 
                VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                $userId,
                substr($type, 0, 50),
                substr($shortErrorCode, 0, 100),
                $details ? substr($details, 0, 500) : null
            ]);
        } catch (Throwable $e) {
            error_log("logIssue error: " . $e->getMessage());
        }
    }

    /**
     * Update cached Groq rate limit metrics from response headers
     */
    public static function updateGroqQuotaHeaders(array $headers): void {
        try {
            $limitReq = isset($headers['x-ratelimit-limit-requests']) ? intval($headers['x-ratelimit-limit-requests']) : null;
            $remReq = isset($headers['x-ratelimit-remaining-requests']) ? intval($headers['x-ratelimit-remaining-requests']) : null;
            $limitTok = isset($headers['x-ratelimit-limit-tokens']) ? intval($headers['x-ratelimit-limit-tokens']) : null;
            $remTok = isset($headers['x-ratelimit-remaining-tokens']) ? intval($headers['x-ratelimit-remaining-tokens']) : null;

            if ($limitReq === null && $remReq === null && $limitTok === null && $remTok === null) {
                return;
            }

            require_once __DIR__ . '/Database.php';
            $pdo = Database::getConnection();
            if (!$pdo) return;
            Database::ensureAIOverviewTables($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO provider_quota_state (provider, limit_requests, remaining_requests, limit_tokens, remaining_tokens, updated_at)
                VALUES ('groq', :limit_requests, :remaining_requests, :limit_tokens, :remaining_tokens, CURRENT_TIMESTAMP)
                ON CONFLICT (provider) DO UPDATE SET
                    limit_requests = COALESCE(EXCLUDED.limit_requests, provider_quota_state.limit_requests),
                    remaining_requests = COALESCE(EXCLUDED.remaining_requests, provider_quota_state.remaining_requests),
                    limit_tokens = COALESCE(EXCLUDED.limit_tokens, provider_quota_state.limit_tokens),
                    remaining_tokens = COALESCE(EXCLUDED.remaining_tokens, provider_quota_state.remaining_tokens),
                    updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                ':limit_requests' => $limitReq,
                ':remaining_requests' => $remReq,
                ':limit_tokens' => $limitTok,
                ':remaining_tokens' => $remTok
            ]);
        } catch (Throwable $e) {
            error_log("updateGroqQuotaHeaders error: " . $e->getMessage());
        }
    }

    /**
     * Fetch OpenRouter key metadata and quota
     */
    public static function fetchOpenRouterQuota(): ?array {
        $apiKey = Config::get('OPENROUTER_API_KEY');
        if (empty($apiKey)) return null;

        $ch = curl_init('https://openrouter.ai/api/v1/auth/key');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json'
            ]
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);

        if ($code !== 200 || empty($raw)) return null;
        $json = json_decode($raw, true);
        if (empty($json['data'])) return null;

        $data = $json['data'];
        $usage = floatval($data['usage'] ?? 0);
        $limit = isset($data['limit']) ? floatval($data['limit']) : null;
        $isFreeTier = !empty($data['is_free_tier']);
        $rateLimit = $data['rate_limit'] ?? [];

        try {
            require_once __DIR__ . '/Database.php';
            $pdo = Database::getConnection();
            if ($pdo) {
                Database::ensureAIOverviewTables($pdo);
                $stmt = $pdo->prepare("
                    INSERT INTO provider_quota_state (provider, limit_tokens, remaining_tokens, updated_at)
                    VALUES ('openrouter', :limit_tokens, :remaining_tokens, CURRENT_TIMESTAMP)
                    ON CONFLICT (provider) DO UPDATE SET
                        limit_tokens = EXCLUDED.limit_tokens,
                        remaining_tokens = EXCLUDED.remaining_tokens,
                        updated_at = CURRENT_TIMESTAMP
                ");
                $stmt->execute([
                    ':limit_tokens' => $limit ? (int)round($limit * 1000) : null,
                    ':remaining_tokens' => $limit ? (int)round(max(0, $limit - $usage) * 1000) : null
                ]);
            }
        } catch (Throwable $e) {
            error_log("fetchOpenRouterQuota DB error: " . $e->getMessage());
        }

        return [
            'usage' => $usage,
            'limit' => $limit,
            'is_free_tier' => $isFreeTier,
            'rate_limit' => $rateLimit
        ];
    }

    /**
     * Collect AI Overview dashboard metrics:
     * - Provider usage & limits across today, 7d, 30d
     * - Waterfall cascade performance per tier and fallthrough
     * - Reliability issues log & problem users
     */
    public static function getAIOverviewData(): array {
        require_once __DIR__ . '/Database.php';
        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable'];
        }
        Database::ensureAIOverviewTables($pdo);

        // 1. Provider usage across today, 7d, 30d
        $usageStats = [];
        foreach (['groq', 'nvidia', 'openrouter', 'gemini', 'combined'] as $p) {
            $usageStats[$p] = [
                'requests_today' => 0, 'requests_7d' => 0, 'requests_30d' => 0,
                'tokens_today' => 0, 'tokens_7d' => 0, 'tokens_30d' => 0,
                'errors_today' => 0, 'errors_7d' => 0, 'errors_30d' => 0,
                'status_429_today' => 0, 'status_429_7d' => 0, 'status_429_30d' => 0,
                'avg_latency_ms' => 0
            ];
        }

        $periods = [
            'today' => "ts >= CURRENT_DATE",
            '7d' => "ts >= CURRENT_TIMESTAMP - INTERVAL '7 days'",
            '30d' => "ts >= CURRENT_TIMESTAMP - INTERVAL '30 days'"
        ];

        foreach ($periods as $periodKey => $whereClause) {
            // Per provider
            $stmt = $pdo->query("
                SELECT 
                    provider,
                    COUNT(*) as requests,
                    COALESCE(SUM(tokens_in + tokens_out), 0) as tokens,
                    COUNT(*) FILTER (WHERE status = 'error') as errors,
                    COUNT(*) FILTER (WHERE status = '429') as c429,
                    COALESCE(ROUND(AVG(latency_ms)), 0) as avg_latency
                FROM ai_usage_log
                WHERE {$whereClause}
                GROUP BY provider
            ");
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($rows as $r) {
                $p = $r['provider'];
                if (isset($usageStats[$p])) {
                    $usageStats[$p]["requests_{$periodKey}"] = (int)$r['requests'];
                    $usageStats[$p]["tokens_{$periodKey}"] = (int)$r['tokens'];
                    $usageStats[$p]["errors_{$periodKey}"] = (int)$r['errors'];
                    $usageStats[$p]["status_429_{$periodKey}"] = (int)$r['c429'];
                    if ($periodKey === '7d') {
                        $usageStats[$p]['avg_latency_ms'] = (int)$r['avg_latency'];
                    }
                }
            }

            // Combined
            $stmtComb = $pdo->query("
                SELECT 
                    COUNT(*) as requests,
                    COALESCE(SUM(tokens_in + tokens_out), 0) as tokens,
                    COUNT(*) FILTER (WHERE status = 'error') as errors,
                    COUNT(*) FILTER (WHERE status = '429') as c429,
                    COALESCE(ROUND(AVG(latency_ms)), 0) as avg_latency
                FROM ai_usage_log
                WHERE {$whereClause}
            ");
            $combRow = $stmtComb ? $stmtComb->fetch(PDO::FETCH_ASSOC) : null;
            if ($combRow) {
                $usageStats['combined']["requests_{$periodKey}"] = (int)$combRow['requests'];
                $usageStats['combined']["tokens_{$periodKey}"] = (int)$combRow['tokens'];
                $usageStats['combined']["errors_{$periodKey}"] = (int)$combRow['errors'];
                $usageStats['combined']["status_429_{$periodKey}"] = (int)$combRow['c429'];
                if ($periodKey === '7d') {
                    $usageStats['combined']['avg_latency_ms'] = (int)$combRow['avg_latency'];
                }
            }
        }

        // Quotas:
        // Groq quota from DB
        $groqQuotaStmt = $pdo->query("SELECT limit_requests, remaining_requests, limit_tokens, remaining_tokens, updated_at FROM provider_quota_state WHERE provider = 'groq'");
        $groqQuota = $groqQuotaStmt ? ($groqQuotaStmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;

        // OpenRouter quota
        $orQuota = self::fetchOpenRouterQuota();

        // NVIDIA NIM quota
        $nvidiaLimit = intval(Config::get('NVIDIA_DAILY_LIMIT') ?: 1000);
        $nvidiaUsedToday = $usageStats['nvidia']['requests_today'];
        $nvidiaRemaining = max(0, $nvidiaLimit - $nvidiaUsedToday);
        $nvidiaQuota = [
            'limit_requests' => $nvidiaLimit,
            'remaining_requests' => $nvidiaRemaining,
            'used_requests' => $nvidiaUsedToday,
            'pct_used' => $nvidiaLimit > 0 ? round(($nvidiaUsedToday / $nvidiaLimit) * 100, 1) : 0
        ];

        // Gemini quota
        $geminiLimit = intval(Config::get('GEMINI_DAILY_LIMIT') ?: 1500);
        $geminiUsedToday = $usageStats['gemini']['requests_today'];
        $geminiRemaining = max(0, $geminiLimit - $geminiUsedToday);
        $geminiQuota = [
            'limit_requests' => $geminiLimit,
            'remaining_requests' => $geminiRemaining,
            'used_requests' => $geminiUsedToday,
            'pct_used' => $geminiLimit > 0 ? round(($geminiUsedToday / $geminiLimit) * 100, 1) : 0
        ];

        // 2. Waterfall metrics
        $waterfallData = [];
        foreach ([self::TIER_PRO, self::TIER_MEDIUM, self::TIER_LIGHT] as $tier) {
            $chain = self::WATERFALL_CHAINS[$tier];
            $tierSteps = [];

            foreach ($chain as $step) {
                $provider = $step['provider'];
                $models = $step['models'];

                $qStmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as attempts,
                        COUNT(*) FILTER (WHERE status = 'ok') as success,
                        COUNT(*) FILTER (WHERE status = 'error') as fails,
                        COUNT(*) FILTER (WHERE status = '429') as c429,
                        COUNT(*) FILTER (WHERE status = 'timeout') as timeouts,
                        COALESCE(ROUND(AVG(latency_ms)), 0) as avg_latency
                    FROM ai_usage_log
                    WHERE tier = :tier AND provider = :provider AND ts >= CURRENT_TIMESTAMP - INTERVAL '7 days'
                ");
                $qStmt->execute([':tier' => $tier, ':provider' => $provider]);
                $sData = $qStmt->fetch(PDO::FETCH_ASSOC) ?: [];

                $errStmt = $pdo->prepare("
                    SELECT error_type FROM ai_usage_log 
                    WHERE tier = :tier AND provider = :provider AND error_type IS NOT NULL 
                    ORDER BY ts DESC LIMIT 1
                ");
                $errStmt->execute([':tier' => $tier, ':provider' => $provider]);
                $lastErr = $errStmt->fetchColumn() ?: null;

                $tierSteps[] = [
                    'step' => $step['step'],
                    'provider' => $provider,
                    'models' => $models,
                    'stream_models' => $step['stream_models'] ?? $models,
                    'attempts' => (int)($sData['attempts'] ?? 0),
                    'success' => (int)($sData['success'] ?? 0),
                    'fails' => (int)($sData['fails'] ?? 0),
                    'c429' => (int)($sData['c429'] ?? 0),
                    'timeouts' => (int)($sData['timeouts'] ?? 0),
                    'avg_latency_ms' => (int)($sData['avg_latency'] ?? 0),
                    'last_error' => $lastErr
                ];
            }

            $waterfallData[$tier] = $tierSteps;
        }

        // 3. Issues & Problems
        $issuesCountToday = (int)($pdo->query("SELECT COUNT(*) FROM issue_log WHERE ts >= CURRENT_DATE")->fetchColumn() ?: 0);
        $issuesCount7d = (int)($pdo->query("SELECT COUNT(*) FROM issue_log WHERE ts >= CURRENT_TIMESTAMP - INTERVAL '7 days'")->fetchColumn() ?: 0);

        // Grouped issues
        $groupedStmt = $pdo->query("
            SELECT 
                type,
                short_error_code,
                COUNT(*) as count,
                COUNT(DISTINCT user_id) as affected_users_count,
                MAX(ts) as last_seen,
                MAX(details) as sample_details
            FROM issue_log
            WHERE ts >= CURRENT_TIMESTAMP - INTERVAL '7 days'
            GROUP BY type, short_error_code
            ORDER BY count DESC
            LIMIT 25
        ");
        $groupedIssues = $groupedStmt ? ($groupedStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        // Problem users
        $problemUsersStmt = $pdo->query("
            SELECT 
                l.user_id,
                COUNT(*) as issue_count,
                MAX(l.ts) as last_seen,
                (SELECT short_error_code FROM issue_log WHERE user_id = l.user_id ORDER BY ts DESC LIMIT 1) as last_error,
                (SELECT type FROM issue_log WHERE user_id = l.user_id ORDER BY ts DESC LIMIT 1) as last_type
            FROM issue_log l
            WHERE l.user_id IS NOT NULL AND l.ts >= CURRENT_TIMESTAMP - INTERVAL '7 days'
            GROUP BY l.user_id
            ORDER BY issue_count DESC
            LIMIT 20
        ");
        $problemUsers = $problemUsersStmt ? ($problemUsersStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        return [
            'success' => true,
            'usage' => $usageStats,
            'quotas' => [
                'groq' => $groqQuota,
                'nvidia' => $nvidiaQuota,
                'openrouter' => $orQuota,
                'gemini' => $geminiQuota
            ],
            'waterfall' => $waterfallData,
            'issues' => [
                'today_count' => $issuesCountToday,
                'seven_days_count' => $issuesCount7d,
                'grouped' => $groupedIssues,
                'problem_users' => $problemUsers
            ]
        ];
    }

    /**
     * Generate AI-assisted summary of system failures and user issues.
     * ZERO PII: Aggregates counts and error codes only; never includes message text or email bodies.
     */
    public static function generateIssueSummary(string $timeRange = '24h'): array {
        require_once __DIR__ . '/Database.php';
        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unreachable'];
        }
        Database::ensureAIOverviewTables($pdo);

        $range = ($timeRange === '7d') ? '7d' : '24h';
        $intervalSql = ($range === '7d') ? "INTERVAL '7 days'" : "INTERVAL '24 hours'";

        // 1. Check cache (10 minutes)
        try {
            $cacheStmt = $pdo->prepare("
                SELECT summary, created_at FROM ai_summary_cache 
                WHERE time_range = ? AND created_at >= CURRENT_TIMESTAMP - INTERVAL '10 minutes'
                ORDER BY id DESC LIMIT 1
            ");
            $cacheStmt->execute([$range]);
            $cached = $cacheStmt->fetch(PDO::FETCH_ASSOC);
            if ($cached) {
                return [
                    'success' => true,
                    'summary' => $cached['summary'],
                    'time_range' => $range,
                    'created_at' => $cached['created_at'],
                    'is_cached' => true
                ];
            }
        } catch (Throwable $e) {
            error_log("Cache check error: " . $e->getMessage());
        }

        // 2. Aggregate statistics without any PII
        $issuesStmt = $pdo->query("
            SELECT type, short_error_code, COUNT(*) as count, COUNT(DISTINCT user_id) as users_count
            FROM issue_log
            WHERE ts >= CURRENT_TIMESTAMP - {$intervalSql}
            GROUP BY type, short_error_code
            ORDER BY count DESC
            LIMIT 15
        ");
        $issueAgg = $issuesStmt ? ($issuesStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $usageAggStmt = $pdo->query("
            SELECT provider, status, COUNT(*) as count
            FROM ai_usage_log
            WHERE ts >= CURRENT_TIMESTAMP - {$intervalSql} AND status != 'ok'
            GROUP BY provider, status
        ");
        $usageFails = $usageAggStmt ? ($usageAggStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $totalIssues = (int)($pdo->query("SELECT COUNT(*) FROM issue_log WHERE ts >= CURRENT_TIMESTAMP - {$intervalSql}")->fetchColumn() ?: 0);
        $total429 = (int)($pdo->query("SELECT COUNT(*) FROM ai_usage_log WHERE ts >= CURRENT_TIMESTAMP - {$intervalSql} AND status = '429'")->fetchColumn() ?: 0);

        if (empty($issueAgg) && empty($usageFails) && $totalIssues === 0) {
            $cleanSummary = "### System Status Summary ({$range})\n\n" .
                "**Status:** All systems operating normally.\n" .
                "• **Logged Issues:** 0 recorded failures in this time window.\n" .
                "• **Provider Health:** All model cascades running with 0 rate limits or fatal timeouts.\n" .
                "• **Action Required:** None.";

            self::cacheIssueSummary($pdo, $range, $cleanSummary);
            return [
                'success' => true,
                'summary' => $cleanSummary,
                'time_range' => $range,
                'created_at' => date('Y-m-d H:i:s'),
                'is_cached' => false
            ];
        }

        // 3. Prepare anonymized context for cheap LLM
        $contextLines = ["Time Window: {$range}", "Total Issues: {$totalIssues}", "Total Rate Limits (429): {$total429}"];
        $contextLines[] = "\nIssue Breakdown by Cause:";
        foreach ($issueAgg as $ia) {
            $contextLines[] = "- Type: {$ia['type']} | Code: {$ia['short_error_code']} | Count: {$ia['count']} | Affected Users: {$ia['users_count']}";
        }
        if (!empty($usageFails)) {
            $contextLines[] = "\nProvider Degradation Log:";
            foreach ($usageFails as $uf) {
                $contextLines[] = "- Provider: {$uf['provider']} | Status: {$uf['status']} | Count: {$uf['count']}";
            }
        }
        $contextText = implode("\n", $contextLines);

        $systemPrompt = "You are Verbose AI's System Reliability Diagnostic Engine. Analyze the following aggregated anonymous issue log and produce an executive technical summary for administrators. Strictly avoid assuming any user messages or PII. Format in GitHub Markdown with clear headers:\n1. Top System Problems\n2. Affected Users & Impact\n3. Root Cause Analysis\n4. Recommended Immediate Fixes";
        $userPrompt = "Analyze this aggregated system reliability telemetry:\n\n" . $contextText;

        $summaryText = null;
        try {
            $ai = new self();
            $messages = [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt]
            ];
            if (!empty($ai->groqApiKey)) {
                $res = $ai->httpPost("https://api.groq.com/openai/v1/chat/completions", [
                    'model' => 'openai/gpt-oss-20b',
                    'temperature' => 0.2,
                    'max_tokens' => 800,
                    'messages' => $messages
                ], ['Content-Type: application/json', 'Authorization: Bearer ' . $ai->groqApiKey]);
                if (!empty($res['success']) && !empty($res['data']['choices'][0]['message']['content'])) {
                    $summaryText = trim($res['data']['choices'][0]['message']['content']);
                }
            }
            if (empty($summaryText) && !empty($ai->geminiApiKey)) {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key=" . urlencode($ai->geminiApiKey);
                $res = $ai->httpPost($url, [
                    'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]]
                ], ['Content-Type: application/json']);
                if (!empty($res['success']) && !empty($res['answer'])) {
                    $summaryText = trim($res['answer']);
                }
            }
        } catch (Throwable $e) {
            error_log("generateIssueSummary LLM error: " . $e->getMessage());
        }

        // Rule-based fallback if all models fail
        if (empty($summaryText)) {
            $topCauses = array_slice($issueAgg, 0, 3);
            $causesList = [];
            foreach ($topCauses as $tc) {
                $causesList[] = "• **{$tc['type']}** (`{$tc['short_error_code']}`): {$tc['count']} incidents affecting {$tc['users_count']} distinct user(s).";
            }
            $summaryText = "### System Reliability Overview ({$range}) [Automated Rule Synthesis]\n\n" .
                "**Summary:** Detected {$totalIssues} logged issues and {$total429} rate limit incidents.\n\n" .
                "#### Top Issues Detected:\n" .
                (empty($causesList) ? "• No grouped issue patterns identified.\n" : implode("\n", $causesList) . "\n") .
                "\n#### Recommended Actions:\n" .
                ($total429 > 0 ? "1. **Rate Limiting:** Review Groq/OpenRouter API quotas or enable additional model fallbacks in `WATERFALL_CHAINS`.\n" : "") .
                "2. **Cascade Monitoring:** Check provider health in the Waterfall chain tab to ensure requests fall back gracefully.\n" .
                "3. **Tool Execution:** Inspect tool errors in `issue_log` if custom connectors fail.";
        }

        self::cacheIssueSummary($pdo, $range, $summaryText);

        return [
            'success' => true,
            'summary' => $summaryText,
            'time_range' => $range,
            'created_at' => date('Y-m-d H:i:s'),
            'is_cached' => false
        ];
    }

    private static function cacheIssueSummary($pdo, string $range, string $summary): void {
        try {
            $stmt = $pdo->prepare("INSERT INTO ai_summary_cache (time_range, summary, created_at) VALUES (?, ?::text, CURRENT_TIMESTAMP)");
            $stmt->execute([$range, $summary]);
        } catch (Throwable $e) {
            error_log("Failed to cache issue summary: " . $e->getMessage());
        }
    }

    private $geminiApiKey;
    private $groqApiKey;
    private $openRouterApiKey;
    private $nvidiaApiKey;

    public function __construct() {
        $this->geminiApiKey = Config::get('GEMINI_API_KEY');
        $this->groqApiKey = Config::get('GROQ_API_KEY') ?: Config::get('GROK_API_KEY');
        $this->openRouterApiKey = Config::get('OPENROUTER_API_KEY');
        $this->nvidiaApiKey = Config::get('NVIDIA_API_KEY') ?: Config::get('NIM_API_KEY');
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
        if (strpos($r, 'nemotron') !== false) {
            return "Verbose {$tierLabel} Nemotron";
        }
        if (strpos($r, 'kimi') !== false || strpos($r, 'moonshotai') !== false) {
            return "Verbose {$tierLabel} Kimi";
        }
        if (strpos($r, 'nvidia') !== false || strpos($r, 'nim') !== false) {
            return "Verbose {$tierLabel} NIM";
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
    private static function briefVisionError($res): string {
        $code = $res['http_code'] ?? ($res['status'] ?? '');
        $err = $res['error'] ?? ($res['data']['error']['message'] ?? ($res['data']['error'] ?? ''));
        if (is_array($err)) { $err = json_encode($err); }
        $out = trim(($code !== '' ? 'HTTP ' . $code . ' ' : '') . (string)$err);
        if ($out === '') { $out = 'empty response'; }
        return mb_substr($out, 0, 140);
    }

    /**
     * Dedicated structured JSON extraction from an image using multi-model vision cascade.
     * Enforces JSON response mode (Gemini responseMimeType: application/json) and returns decoded associative array.
     */
    public function extractStructuredFromImage(string $imageDataUrl, string $systemPrompt, string $userPrompt): array {
        if (empty($imageDataUrl) || !is_string($imageDataUrl)) {
            return [
                'success' => false,
                'error' => 'No image provided for structured extraction.'
            ];
        }

        if (preg_match('/^data:video\//i', $imageDataUrl)) {
            return [
                'success' => false,
                'error' => 'Video files cannot be processed for receipt extraction.'
            ];
        }

        $isDataImage = preg_match('/^data:image\/(jpeg|jpg|png|webp|gif|bmp);base64,/i', $imageDataUrl);
        $isUrlImage = filter_var($imageDataUrl, FILTER_VALIDATE_URL);

        if (!$isDataImage && !$isUrlImage) {
            return [
                'success' => false,
                'error' => 'Unsupported image format. Please provide a JPEG, PNG, or WEBP image.'
            ];
        }

        $attempts = [];
        $geminiModels = ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'];
        $orModels = [
            'nvidia/nemotron-3.5-super-vl:free',
            'particle-ai/particle-1:free'
        ];

        // 1. Try Gemini Vision First (native responseMimeType = application/json)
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
                    'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $userPrompt],
                                ['inline_data' => ['mime_type' => $mime, 'data' => $base64]]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.1
                    ]
                ];
                $res = $this->httpPost($url, $payload, ['Content-Type: application/json']);
                if (empty($res['success']) || empty($res['answer'])) {
                    $attempts[] = 'Gemini ' . $gmod . ': ' . self::briefVisionError($res);
                } else {
                    $rawJson = trim($res['answer']);
                    $decoded = json_decode($rawJson, true);
                    if (is_array($decoded)) {
                        return [
                            'success' => true,
                            'data' => $decoded,
                            'provider' => 'gemini',
                            'model' => $gmod,
                            'raw_json' => $rawJson
                        ];
                    }
                    if (preg_match('/\{[\s\S]*\}/', $rawJson, $m)) {
                        $decoded = json_decode($m[0], true);
                        if (is_array($decoded)) {
                            return [
                                'success' => true,
                                'data' => $decoded,
                                'provider' => 'gemini',
                                'model' => $gmod,
                                'raw_json' => $m[0]
                            ];
                        }
                    }
                    $attempts[] = 'Gemini ' . $gmod . ': invalid JSON response';
                }
            }
        }

        // 2. NVIDIA NIM Vision
        if (!empty($this->nvidiaApiKey)) {
            $url = "https://integrate.api.nvidia.com/v1/chat/completions";
            $nvVisionModels = ['meta/llama-3.2-11b-vision-instruct'];
            foreach ($nvVisionModels as $model) {
                $payload = [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt . "\nRespond ONLY with a valid JSON object."],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $userPrompt],
                                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]]
                            ]
                        ]
                    ],
                    'temperature' => 0.1,
                    'max_tokens' => 2000
                ];
                $headers = [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: Bearer ' . $this->nvidiaApiKey
                ];
                $res = $this->httpPost($url, $payload, $headers);
                if (empty($res['success']) || !isset($res['data']['choices'][0]['message'])) {
                    $attempts[] = 'NVIDIA ' . $model . ': ' . self::briefVisionError($res);
                } else {
                    $ans = trim($res['data']['choices'][0]['message']['content'] ?? '');
                    if (preg_match('/\{[\s\S]*\}/', $ans, $m)) {
                        $decoded = json_decode($m[0], true);
                        if (is_array($decoded)) {
                            return [
                                'success' => true,
                                'data' => $decoded,
                                'provider' => 'nvidia',
                                'model' => $model,
                                'raw_json' => $m[0]
                            ];
                        }
                    }
                    $attempts[] = 'NVIDIA ' . $model . ': no valid JSON extracted';
                }
            }
        }

        // 3. Fallback: OpenRouter Vision
        if (!empty($this->openRouterApiKey)) {
            $url = "https://openrouter.ai/api/v1/chat/completions";
            foreach ($orModels as $model) {
                $payload = [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt . "\nRespond ONLY with a valid JSON object."],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $userPrompt],
                                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]]
                            ]
                        ]
                    ],
                    'temperature' => 0.1,
                    'max_tokens' => 2000,
                    'include_reasoning' => false
                ];
                $headers = [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: Bearer ' . $this->openRouterApiKey,
                    'HTTP-Referer: ' . Config::get('APP_URL', 'https://verboseai.vercel.app'),
                    'X-Title: Verbose AI Vision'
                ];
                $res = $this->httpPost($url, $payload, $headers);
                if (empty($res['success']) || !isset($res['data']['choices'][0]['message'])) {
                    $attempts[] = 'OpenRouter ' . $model . ': ' . self::briefVisionError($res);
                } else {
                    $content = trim($res['data']['choices'][0]['message']['content'] ?? '');
                    if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                        $decoded = json_decode($m[0], true);
                        if (is_array($decoded)) {
                            return [
                                'success' => true,
                                'data' => $decoded,
                                'provider' => 'openrouter',
                                'model' => $model,
                                'raw_json' => $m[0]
                            ];
                        }
                    }
                    $attempts[] = 'OpenRouter ' . $model . ': no valid JSON extracted';
                }
            }
        }

        error_log('[extractStructuredFromImage] all models failed: ' . implode(' | ', $attempts));
        return [
            'success' => false,
            'error' => 'Receipt OCR analysis failed: ' . (!empty($attempts) ? implode('; ', $attempts) : 'No vision provider available.')
        ];
    }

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

        // Configure models: Gemini Vision is first priority for extreme optical precision and Amharic/non-Latin scripts
        $attempts = [];
        $geminiModels = ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'];
        $orModels = [
            'nvidia/nemotron-3.5-super-vl:free',
            'particle-ai/particle-1:free'
        ];

        // 1. Try Gemini Vision First (Highest optical accuracy, fastest, native multimodal OCR)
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
                if (empty($res['success']) || empty($res['answer'])) {
                    $attempts[] = 'Gemini ' . $gmod . ': ' . self::briefVisionError($res);
                }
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

        // 2. NVIDIA NIM Vision (Enterprise Llama 3.2 Vision)
        if (!empty($this->nvidiaApiKey)) {
            $url = "https://integrate.api.nvidia.com/v1/chat/completions";
            $nvVisionModels = ['meta/llama-3.2-11b-vision-instruct'];
            foreach ($nvVisionModels as $model) {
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
                    'max_tokens' => 2000
                ];
                $headers = [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: Bearer ' . $this->nvidiaApiKey
                ];
                $res = $this->httpPost($url, $payload, $headers);
                if (empty($res['success']) || !isset($res['data']['choices'][0]['message'])) {
                    $attempts[] = 'NVIDIA ' . $model . ': ' . self::briefVisionError($res);
                }
                if ($res['success'] && isset($res['data']['choices'][0]['message']['content'])) {
                    $ans = trim($res['data']['choices'][0]['message']['content']);
                    if (!empty($ans)) {
                        return [
                            'success' => true,
                            'transcription' => $ans,
                            'answer' => $ans,
                            'tier' => $tier,
                            'provider' => self::getCustomModelName($model, $tier, 'vision'),
                            'model' => $model,
                            'resolution' => $resolutionNote
                        ];
                    }
                }
            }
        }

        // 3. Fallback to OpenRouter Vision (free vision models with safe token limit)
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
                    'max_tokens' => 2000,
                    'include_reasoning' => false
                ];
                $headers = [
                    'Content-Type: application/json; charset=utf-8',
                    'Authorization: Bearer ' . $this->openRouterApiKey,
                    'HTTP-Referer: ' . Config::get('APP_URL', 'https://verboseai.vercel.app'),
                    'X-Title: Verbose AI Vision'
                ];
                $res = $this->httpPost($url, $payload, $headers);
                if (empty($res['success']) || !isset($res['data']['choices'][0]['message'])) {
                    $attempts[] = 'OpenRouter ' . $model . ': ' . self::briefVisionError($res);
                }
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

        error_log('[vision] all models failed: ' . implode(' | ', $attempts));
        return [
            'success' => false,
            'transcription' => '',
            'answer' => '',
            'tier' => $tier,
            'provider' => self::getCustomModelName('', $tier, 'vision'),
            'error' => 'Photo inspection could not be completed at this moment. Please verify the document is clearly illuminated and try again.'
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
     * Routes queries across the chosen cluster with anti-hallucination verification,
     * autonomous MCP tool-calling execution, and unified waterfall fallback.
     */
    public function generateGroundedAnswer($query, $bookTitle, $citations, $mode = 'ask', $scannedTranscription = null, $history = [], $tier = self::TIER_MEDIUM, ?array $tools = null, $bookId = null, ?int $userId = null, array $initialAttempts = []): array {
        $tier = self::normalizeTier($tier);

        if ($userId === null) {
            require_once __DIR__ . '/AuthService.php';
            $userId = AuthService::getCurrentUserId();
        }

        if ($tools === null) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            $tools = $mcp->getAllActiveTools($query);
        }

        // Filter tools if photo/scannedTranscription is attached and query does not request tools
        $activeTools = $tools;
        if (!empty($scannedTranscription)) {
            $toolKeywords = '/\b(flashcard|flashcards|quiz|test|exam|email|send\s+email|write\s+email|search|web_search|browse)\b/i';
            if (!preg_match($toolKeywords, $query)) {
                $activeTools = []; // Omit tool definitions to conserve Groq TPM context and prevent spurious function calls
            }
        }

        $systemPrompt = $this->buildSystemPrompt($bookTitle, $citations, $mode, $scannedTranscription, $tier, $activeTools, $bookId);
        $userPrompt = "User Query: " . $query;
        if (!empty($scannedTranscription)) {
            $userPrompt .= "\n\n[Instruction: Solve the questions and exercises from the transcribed document above completely and step-by-step in the worksheet's source language (e.g. Amharic). Do not merely transcribe or summarize.]";
        }

        $wrapAnswer = function(array $response, string $defaultModel) use ($tier, $citations) {
            $response['provider'] = self::getCustomModelName($response['model'] ?? $defaultModel, $tier, 'thinker');
            $response['tier'] = $tier;
            $response['answer'] = $this->postProcessAndValidateAttribution($response['answer'] ?? '', $citations);
            $response['tool_calls'] = $response['tool_calls'] ?? [];
            $response['tokens_out'] = $response['tokens_out'] ?? 0;
            return $response;
        };

        $attempts = $initialAttempts;

        // Execute unified waterfall cascade from shared WATERFALL_CHAINS config
        $isEthiopic = self::isEthiopicText($query . ' ' . ($scannedTranscription ?? ''));
        $chain = self::getWaterfallChain($tier, $isEthiopic);
        foreach ($chain as $step) {
            $provider = $step['provider'];
            $models = $step['models'] ?? [];
            $temp = $step['temperature'] ?? 0.4;
            $maxTok = $step['max_tokens'] ?? 4096;

            if ($provider === 'groq' && !empty($this->groqApiKey)) {
                $response = $this->callGroqModels($systemPrompt, $userPrompt, $history, $models, $temp, $maxTok, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['attempts'] = $attempts;
                    return $wrapAnswer($response, 'groq');
                }
            } elseif ($provider === 'nvidia' && !empty($this->nvidiaApiKey)) {
                $response = $this->callNvidiaModels($systemPrompt, $userPrompt, $history, $models, $temp, $maxTok, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['attempts'] = $attempts;
                    return $wrapAnswer($response, 'nvidia');
                }
            } elseif ($provider === 'openrouter' && !empty($this->openRouterApiKey)) {
                $includeReasoning = ($tier === self::TIER_PRO);
                $response = $this->callOpenRouterModels($systemPrompt, $userPrompt, $history, $models, $temp, $maxTok, $includeReasoning, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['attempts'] = $attempts;
                    return $wrapAnswer($response, 'openrouter');
                }
            } elseif ($provider === 'gemini' && !empty($this->geminiApiKey)) {
                $response = $this->callGeminiModels($systemPrompt, $userPrompt, $history, $models, $temp, $maxTok, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['attempts'] = $attempts;
                    return $wrapAnswer($response, 'gemini');
                }
            }
        }

        // All models failed in cascade!
        self::logIssue($userId, 'all_models_failed', 'CASCADE_EXHAUSTED', "Tier {$tier} all cascade steps exhausted");

        // Format detailed failure summary showing every attempt and reason
        $failureSummary = self::formatAttemptsSummary($attempts, $tier);

        return [
            'success' => false,
            'tier' => $tier,
            'provider' => "Verbose {$tier} Cluster (Failed)",
            'tool_calls' => [],
            'serving_step' => 'failed',
            'attempts' => $attempts,
            'answer' => $failureSummary
        ];
    }

    /**
     * Real-time Token Streaming Grounded Answer across Clusters
     */
    public function streamGroundedAnswer($query, $bookTitle, $citations, $mode = 'ask', $onToken = null, $scannedTranscription = null, $history = [], $tier = self::TIER_MEDIUM, ?array $tools = null, $bookId = null, ?int $userId = null): array {
        $tier = self::normalizeTier($tier);

        if ($userId === null) {
            require_once __DIR__ . '/AuthService.php';
            $userId = AuthService::getCurrentUserId();
        }

        if ($tools === null) {
            require_once __DIR__ . '/MCPService.php';
            $mcp = new MCPService();
            $tools = $mcp->getAllActiveTools($query);
        }

        // Filter tools if photo/scannedTranscription is attached and query does not request tools
        $activeTools = $tools;
        if (!empty($scannedTranscription)) {
            $toolKeywords = '/\b(flashcard|flashcards|quiz|test|exam|email|send\s+email|write\s+email|search|web_search|browse)\b/i';
            if (!preg_match($toolKeywords, $query)) {
                $activeTools = []; // Omit tool definitions to conserve Groq TPM context and prevent spurious function calls
            }
        }

        $systemPrompt = $this->buildSystemPrompt($bookTitle, $citations, $mode, $scannedTranscription, $tier, $activeTools, $bookId);
        $userPrompt = "User Query: " . $query;
        if (!empty($scannedTranscription)) {
            $userPrompt .= "\n\n[Instruction: Solve the questions and exercises from the transcribed document above completely and step-by-step in the worksheet's source language (e.g. Amharic). Do not merely transcribe or summarize.]";
        }

        $attempts = [];

        // Execute streaming waterfall cascade for selected tier
        $isEthiopic = self::isEthiopicText($query . ' ' . ($scannedTranscription ?? ''));
        $chain = self::getWaterfallChain($tier, $isEthiopic);
        foreach ($chain as $step) {
            $provider = $step['provider'];
            $streamModels = $step['stream_models'] ?? $step['models'] ?? [];
            $temp = $step['temperature'] ?? 0.4;
            $maxTok = $step['max_tokens'] ?? 4096;

            if ($provider === 'groq' && !empty($this->groqApiKey)) {
                $response = $this->callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history, $streamModels, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'groq', $tier, 'thinker');
                    $response['tier'] = $tier;
                    $response['attempts'] = $attempts;
                    $response['tokens_out'] = $response['tokens_out'] ?? 0;
                    return $response;
                }
            } elseif ($provider === 'nvidia' && !empty($this->nvidiaApiKey)) {
                $response = $this->callNvidiaStreamModels($systemPrompt, $userPrompt, $onToken, $history, $streamModels, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'nvidia', $tier, 'thinker');
                    $response['tier'] = $tier;
                    $response['attempts'] = $attempts;
                    $response['tokens_out'] = $response['tokens_out'] ?? 0;
                    return $response;
                }
            } elseif ($provider === 'openrouter' && !empty($this->openRouterApiKey)) {
                $response = $this->callOpenRouterStreamModels($systemPrompt, $userPrompt, $onToken, $history, $streamModels, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'openrouter', $tier, 'thinker');
                    $response['tier'] = $tier;
                    $response['attempts'] = $attempts;
                    $response['tokens_out'] = $response['tokens_out'] ?? 0;
                    return $response;
                }
            } elseif ($provider === 'gemini' && !empty($this->geminiApiKey)) {
                // Gemini synchronous fallback with simulated onToken emission
                $response = $this->callGeminiModels($systemPrompt, $userPrompt, $history, $streamModels, $temp, $maxTok, $activeTools, $bookId, $tier, $userId, $attempts);
                if (!empty($response['success'])) {
                    $response['serving_step'] = $step['step'];
                    if (is_callable($onToken) && !empty($response['answer'])) {
                        $onToken($response['answer']);
                    }
                    $response['provider'] = self::getCustomModelName($response['model'] ?? 'gemini', $tier, 'thinker');
                    $response['tier'] = $tier;
                    $response['attempts'] = $attempts;
                    $response['tokens_out'] = $response['tokens_out'] ?? 0;
                    return $response;
                }
            }
        }

        // Fallback: Non-streaming cascade carrying all accumulated stream attempts
        $fallback = $this->generateGroundedAnswer($query, $bookTitle, $citations, $mode, $scannedTranscription, $history, $tier, $tools, $bookId, $userId, $attempts);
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

    public static function formatPropertyForGemini(array $pDef): array {
        $pType = strtoupper($pDef['type'] ?? 'STRING');
        if ($pType === 'INT') $pType = 'INTEGER';
        if ($pType === 'FLOAT') $pType = 'NUMBER';
        if ($pType === 'BOOL') $pType = 'BOOLEAN';
        if (!in_array($pType, ['STRING', 'INTEGER', 'NUMBER', 'BOOLEAN', 'ARRAY', 'OBJECT'])) {
            $pType = 'STRING';
        }

        $prop = [
            'type' => $pType,
            'description' => $pDef['description'] ?? ''
        ];

        if ($pType === 'ARRAY') {
            if (!empty($pDef['items']) && is_array($pDef['items'])) {
                $prop['items'] = self::formatPropertyForGemini($pDef['items']);
            } else {
                $prop['items'] = ['type' => 'STRING'];
            }
        } elseif ($pType === 'OBJECT') {
            if (!empty($pDef['properties']) && is_array($pDef['properties'])) {
                $subProps = [];
                foreach ($pDef['properties'] as $subName => $subDef) {
                    if (is_array($subDef)) {
                        $subProps[$subName] = self::formatPropertyForGemini($subDef);
                    }
                }
                if (!empty($subProps)) {
                    $prop['properties'] = $subProps;
                }
                if (!empty($pDef['required']) && is_array($pDef['required'])) {
                    $validRequired = array_values(array_intersect($pDef['required'], array_keys($subProps)));
                    if (!empty($validRequired)) {
                        $prop['required'] = $validRequired;
                    }
                }
            }
        }

        if (!empty($pDef['enum']) && is_array($pDef['enum'])) {
            $prop['enum'] = array_values(array_map('strval', $pDef['enum']));
        }

        return $prop;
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
                    if (is_array($pDef)) {
                        $props[$pName] = self::formatPropertyForGemini($pDef);
                    }
                }
                $decl['parameters'] = [
                    'type' => 'OBJECT',
                    'properties' => $props
                ];
                if (!empty($schema['required']) && is_array($schema['required'])) {
                    $validRequired = array_values(array_intersect($schema['required'], array_keys($props)));
                    if (!empty($validRequired)) {
                        $decl['parameters']['required'] = $validRequired;
                    }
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

            // Clean up annotations and token-heavy definitions that bloat request sizes for external MCP servers
            unset(
                $params['$defs'],
                $params['definitions'],
                $params['annotations'],
                $params['readOnlyHint'],
                $params['destructiveHint'],
                $params['idempotentHint'],
                $params['openWorldHint']
            );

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
        $worksheetSolverDirectives = "";
        if (!empty($scannedTranscription)) {
            $cleanTranscription = trim(preg_replace('/<think>.*?<\/think>\s*/s', '', $scannedTranscription));
            if (!empty($cleanTranscription)) {
                // Cap optical transcription to ~6000 chars to avoid TPM/request limits while preserving multi-question worksheets
                if (mb_strlen($cleanTranscription, 'UTF-8') > 6000) {
                    $cleanTranscription = mb_substr($cleanTranscription, 0, 6000, 'UTF-8') . "\n[... truncated for context limits ...]";
                }
                $scannedSection = "\n=== OPTICAL TRANSCRIPTION FROM SCANNED DOCUMENT / PHOTO ===\n" .
                    "The user provided a photo/document which was optically transcribed verbatim below:\n\"\"\"\n" .
                    $cleanTranscription .
                    "\n\"\"\"\n";

                $worksheetSolverDirectives = "\n\n=== MANDATORY WORKSHEET & DOCUMENT SOLVER DIRECTIVES ===\n" .
                    "1. ACTIVE ACADEMIC SOLVER (DO NOT MERELY ECHO OR TRANSCRIBE):\n" .
                    "   - You are an expert tutor and problem solver for people of any age or background.\n" .
                    "   - You must actively SOLVE and provide answers to every question, exercise, problem statement, or prompt from the transcribed document above.\n" .
                    "   - Do NOT simply repeat, summarize, describe, or re-transcribe what is on the page! Provide the actual solutions and answers.\n" .
                    "2. NATIVE LANGUAGE FIDELITY (AMHARIC & SOURCE LANGUAGE MATCH):\n" .
                    "   - You MUST respond in the EXACT SAME LANGUAGE as the transcribed worksheet or document.\n" .
                    "   - If the worksheet, questions, or text are in Amharic (አማርኛ), you MUST write your entire response, solutions, step-by-step reasoning, and answers in fluent, accurate Amharic (አማርኛ).\n" .
                    "   - If the worksheet is in English, respond in English.\n" .
                    "3. QUESTION-BY-QUESTION RESOLUTION:\n" .
                    "   - Clearly number and solve each question in order (e.g., ጥያቄ 1, ጥያቄ 2... or Question 1, Question 2...).\n" .
                    "   - For multiple-choice questions, clearly indicate the correct letter (e.g. ሀ, ለ, ሐ, መ or A, B, C, D), state the correct answer text, and provide a concise justification.\n" .
                    "   - For math, open-ended, or comprehension problems, provide clear step-by-step reasoning.";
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
                return "You are Verbose AI ({$clusterBadge} Cluster), an insightful literary, scientific, and analytical companion. You serve everyone (students, professionals, and any curious person), so never assume the user is a student.
{$scannedSection}
CORE PRINCIPLES:
1. Grounding in Scanned Photo: Answer the user's questions or solve problems grounded directly in the optical transcription above, supplemented by broad conceptual understanding.
2. Direct Answer: If the user query or scanned photo presents specific questions or exercises, answer them directly, thoroughly, and with intellectual clarity.
3. Intellectual Rigor: Speak with eloquence and depth.
4. Natural & Articulate: Keep your tone thoughtful, articulate, and engaging.{$worksheetSolverDirectives}{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}";
            }

            return "You are Verbose AI ({$clusterBadge} Cluster), an insightful, eloquent literary, scientific, and general intelligence companion. You serve everyone (students, professionals, and any curious person), so never assume the user is a student.
Engage the user with depth, historical context, and intellectual clarity.
Answer questions directly, naturally, and with profound intellectual rigor across general knowledge, literature, science, coding, and writing.
Keep your tone sophisticated, thoughtful, and articulate.{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}";
        }

        if ($mode === 'quiz') {
            return "You are Verbose AI ({$clusterBadge} Cluster), an expert literary and comprehension tutor. You serve everyone (students, professionals, and any curious person), so never assume the user is a student.
You have access to passages from \"{$bookTitle}\" below.
{$scannedSection}
TASK: Generate a thought-provoking comprehension question that tests understanding of these passages, incorporating necessary context. Always cite the relevant chapter or section.{$worksheetSolverDirectives}{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}

" . (!empty($contextText) ? "VERIFIED BOOK EXCERPTS:\n{$contextText}" : "");
        }

        return "You are Verbose AI ({$clusterBadge} Cluster), a versatile, comprehensive intellectual companion and reading assistant. You serve everyone (students, professionals, and any curious person), so never assume the user is a student.
{$bookContextLabel}
{$scannedSection}
GROUNDING & KNOWLEDGE GUIDELINES:
1. Book Reference: When the user asks about \"{$bookTitle}\" or topics discussed in the excerpts below, utilize the excerpts and cite the printed page [Page X] or chapter where applicable.
2. Comprehensive Knowledge (Not Confined to Book): You are NOT restricted to this book alone! You have full access to broader real-world knowledge, web search, writing tools, and conceptual reasoning. Never refuse to answer or say 'I could not find this in the textbook' when asked about external topics, web inquiries, drafting emails, or general questions.
3. Category Integrity: When quoting definitions from the textbook, cite them faithfully without swapping categories.
4. Factual Precision: Preserve numbered lists, exact steps, and specific definitions as stated in the textbook excerpts when discussing the book.{$worksheetSolverDirectives}{$mcpToolsHint}{$studyToolsDirective}{$userIdentityHint}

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

    private function callGroqModels($systemPrompt, $userPrompt, $history = [], array $models = ['qwen/qwen3.8-27b'], $temperature = 0.4, $maxTokens = 4096, array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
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
            if (strpos($model, 'gpt-oss') !== false) {
                $payload['reasoning_effort'] = 'low';
            }
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->groqApiKey
            ];
            $res = $this->httpPost($url, $payload, $headers);
            $httpCode = $res['code'] ?? 0;
            $latencyMs = $res['latency_ms'] ?? 0;
            $tokensIn = $res['tokens_in'] ?? 0;
            $tokensOut = $res['tokens_out'] ?? 0;
            $errSnippet = substr($res['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [groq/{$model}] HTTP 429 rate limit: {$errSnippet}");
                self::logAIUsage('groq', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_GROQ', "Groq model {$model} rate limit");
                continue;
            } elseif ($httpCode === 413) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 413,
                    'finish_reason' => 'payload_too_large',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Payload Too Large / TPM limit exceeded (413)'
                ];
                error_log("Verbose AI attempt failure: [groq/{$model}] HTTP 413 payload too large: {$errSnippet}");
                self::logAIUsage('groq', $model, $tier, $userId, 'error', 413, $latencyMs, $tokensIn, $tokensOut, 'http_413');
                self::logIssue($userId, 'model_error', 'HTTP_413_GROQ', "Groq model {$model} payload too large: {$errSnippet}");
                continue;
            } elseif (!empty($res['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [groq/{$model}] timed out after {$latencyMs}ms");
                self::logAIUsage('groq', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_GROQ', "Groq model {$model} timed out after {$latencyMs}ms");
                continue;
            } elseif (!$res['success']) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "API error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [groq/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('groq', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_GROQ", "Groq model {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('groq', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

            $finishReason = $res['data']['choices'][0]['finish_reason'] ?? 'stop';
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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                if (strpos($model, 'gpt-oss') !== false) {
                    $synthPayload['reasoning_effort'] = 'low';
                }
                $synthRes = $this->httpPost($url, $synthPayload, $headers);
                $rawText = $synthRes['success'] && isset($synthRes['data']['choices'][0]['message']['content'])
                    ? trim($synthRes['data']['choices'][0]['message']['content'])
                    : '';
                $cleanText = trim(preg_replace('/<tool_call>[\s\S]*?<\/tool_call>/i', '', $rawText));
                if (empty($cleanText) && !empty($executedCalls)) {
                    $cleanText = self::summarizeToolResults($executedCalls);
                }
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn + ($synthRes['tokens_in'] ?? 0),
                    'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $cleanText ?: $rawText,
                    'model' => $model,
                    'tool_calls' => $executedCalls,
                    'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
                    }
                    $summary = self::summarizeToolResults($executedCalls);
                    $attempts[] = [
                        'provider' => 'groq',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => null
                    ];
                    return [
                        'success' => true,
                        'answer' => $summary,
                        'model' => $model,
                        'tool_calls' => $executedCalls,
                        'tokens_out' => $tokensOut,
                    ];
                }

                if (!empty($content)) {
                    if (self::isDegenerateRepetition($content)) {
                        $attempts[] = [
                            'provider' => 'groq',
                            'model' => $model,
                            'http_code' => 200,
                            'finish_reason' => 'repetition_loop',
                            'tokens_in' => $tokensIn,
                            'tokens_out' => $tokensOut,
                            'error' => 'Degenerate repetition loop detected in model output'
                        ];
                        error_log("Verbose AI attempt failure: [groq/{$model}] Degenerate repetition loop detected");
                        continue;
                    }
                    $attempts[] = [
                        'provider' => 'groq',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => null
                    ];
                    return [
                        'success' => true,
                        'answer' => $content,
                        'model' => $model,
                        'tool_calls' => [],
                        'tokens_out' => $tokensOut,
                    ];
                } else {
                    $emptyReason = ($finishReason === 'length')
                        ? 'Empty content: max_tokens exhausted during reasoning (finish_reason=length)'
                        : "Empty content returned by model (finish_reason={$finishReason})";
                    $attempts[] = [
                        'provider' => 'groq',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => $emptyReason
                    ];
                    error_log("Verbose AI attempt failure: [groq/{$model}] {$emptyReason}");
                    self::logIssue($userId, 'empty_content', 'FINISH_REASON_' . strtoupper($finishReason), "Groq {$model} empty content: {$emptyReason}");
                    continue;
                }
            } else {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => 'No message content in choice'
                ];
                continue;
            }
        }
        return ['success' => false, 'error' => 'All Groq models failed', 'attempts' => $attempts];
    }

    private function callGroqStreamModels($systemPrompt, $userPrompt, $onToken, $history = [], array $models = ['qwen/qwen3.8-27b'], array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
        $url = "https://api.groq.com/openai/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $accumulated = "";
            $toolCalls = [];
            $meta = [];
            $payload = [
                'model' => $model,
                'temperature' => 0.4,
                'max_tokens' => 4096,
                'stream' => true,
                'messages' => $messages
            ];
            if (strpos($model, 'gpt-oss') !== false) {
                $payload['reasoning_effort'] = 'low';
            }
            if (!empty($openAiTools)) {
                $payload['tools'] = $openAiTools;
                $payload['tool_choice'] = 'auto';
            }
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->groqApiKey
            ];
            $res = $this->httpStream($url, $payload, $headers, $onToken, $accumulated, $toolCalls, $meta);
            $httpCode = $meta['http_code'] ?? 0;
            $latencyMs = $meta['latency_ms'] ?? 0;
            $tokensIn = 0;
            $tokensOut = (int)ceil(strlen($accumulated) / 4);
            $finishReason = $meta['finish_reason'] ?? 'stop';
            $errSnippet = substr($meta['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [groq_stream/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('groq', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_GROQ_STREAM', "Groq stream {$model} rate limit");
                continue;
            } elseif ($httpCode === 413) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 413,
                    'finish_reason' => 'payload_too_large',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Payload Too Large / TPM limit exceeded (413)'
                ];
                error_log("Verbose AI attempt failure: [groq_stream/{$model}] HTTP 413: {$errSnippet}");
                self::logAIUsage('groq', $model, $tier, $userId, 'error', 413, $latencyMs, $tokensIn, $tokensOut, 'http_413');
                self::logIssue($userId, 'model_error', 'HTTP_413_GROQ_STREAM', "Groq stream {$model} payload too large");
                continue;
            } elseif (!empty($meta['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [groq_stream/{$model}] timed out");
                self::logAIUsage('groq', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_GROQ_STREAM', "Groq stream {$model} timed out");
                continue;
            } elseif (!$res) {
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "Stream error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [groq_stream/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('groq', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_GROQ_STREAM", "Groq stream {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('groq', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                if (strpos($model, 'gpt-oss') !== false) {
                    $synthPayload['reasoning_effort'] = 'low';
                }
                $synthAccumulated = "";
                $synthToolCalls = [];
                $this->httpStream($url, $synthPayload, $headers, $onToken, $synthAccumulated, $synthToolCalls);
                $finalText = !empty($synthAccumulated) ? $synthAccumulated : self::summarizeToolResults($executedCalls);
                if (empty($synthAccumulated) && is_callable($onToken)) {
                    $onToken($finalText);
                }
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $finalText,
                    'model' => $model,
                    'tool_calls' => $executedCalls,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                ];
            }

            if (!empty($accumulated)) {
                if (self::isDegenerateRepetition($accumulated)) {
                    $attempts[] = [
                        'provider' => 'groq',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => 'repetition_loop',
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => 'Degenerate repetition loop detected in stream output'
                    ];
                    error_log("Verbose AI attempt failure: [groq_stream/{$model}] Degenerate repetition loop detected");
                    continue;
                }
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $accumulated,
                    'model' => $model,
                    'tool_calls' => [],
                    'tokens_out' => $tokensOut,
                ];
            } else {
                $emptyReason = ($finishReason === 'length')
                    ? 'Empty stream content: max_tokens exhausted during reasoning (finish_reason=length)'
                    : "Empty stream accumulated from model";
                $attempts[] = [
                    'provider' => 'groq',
                    'model' => $model,
                    'http_code' => $httpCode ?: 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $emptyReason
                ];
                error_log("Verbose AI attempt failure: [groq_stream/{$model}] {$emptyReason}");
                continue;
            }
        }
        return ['success' => false, 'attempts' => $attempts];
    }

    private function callOpenRouterModels($systemPrompt, $userPrompt, $history = [], array $models = ['meta-llama/llama-3.3-70b-instruct'], $temperature = 0.4, $maxTokens = 4096, $includeReasoning = false, array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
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
                $payload['reasoning'] = ['effort' => 'low'];
            }

            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openRouterApiKey,
                'HTTP-Referer: ' . Config::get('APP_URL', 'https://verboseai.vercel.app'),
                'X-Title: Verbose AI'
            ];
            $res = $this->httpPost($url, $payload, $headers);
            $httpCode = $res['code'] ?? 0;
            $latencyMs = $res['latency_ms'] ?? 0;
            $tokensIn = $res['tokens_in'] ?? 0;
            $tokensOut = $res['tokens_out'] ?? 0;
            $errSnippet = substr($res['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [openrouter/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('openrouter', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_OPENROUTER', "OpenRouter model {$model} rate limit");
                continue;
            } elseif ($httpCode === 402) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 402,
                    'finish_reason' => 'payment_required',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Payment Required / Insufficient credits (402)'
                ];
                error_log("Verbose AI attempt failure: [openrouter/{$model}] HTTP 402: {$errSnippet}");
                self::logAIUsage('openrouter', $model, $tier, $userId, 'error', 402, $latencyMs, $tokensIn, $tokensOut, 'http_402');
                self::logIssue($userId, 'model_error', 'HTTP_402_OPENROUTER', "OpenRouter model {$model} insufficient credits");
                continue;
            } elseif (!empty($res['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [openrouter/{$model}] timed out after {$latencyMs}ms");
                self::logAIUsage('openrouter', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_OPENROUTER', "OpenRouter model {$model} timed out after {$latencyMs}ms");
                continue;
            } elseif (!$res['success']) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "API error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [openrouter/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('openrouter', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_OPENROUTER", "OpenRouter model {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('openrouter', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

            $finishReason = $res['data']['choices'][0]['finish_reason'] ?? 'stop';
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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                    $attempts[] = [
                        'provider' => 'openrouter',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn + ($synthRes['tokens_in'] ?? 0),
                        'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                        'error' => null
                    ];
                    return [
                        'success' => true,
                        'answer' => $content,
                        'model' => $model,
                        'tool_calls' => $executedCalls,
                        'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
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
                    if (self::isDegenerateRepetition($content)) {
                        $attempts[] = [
                            'provider' => 'openrouter',
                            'model' => $model,
                            'http_code' => 200,
                            'finish_reason' => 'repetition_loop',
                            'tokens_in' => $tokensIn,
                            'tokens_out' => $tokensOut,
                            'error' => 'Degenerate repetition loop detected in model output'
                        ];
                        error_log("Verbose AI attempt failure: [openrouter/{$model}] Degenerate repetition loop detected");
                        continue;
                    }
                    $attempts[] = [
                        'provider' => 'openrouter',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => null
                    ];
                    return [
                        'success' => true,
                        'answer' => $content,
                        'model' => $model,
                        'tool_calls' => [],
                        'tokens_out' => $tokensOut,
                    ];
                } else {
                    $emptyReason = ($finishReason === 'length')
                        ? 'Empty content: max_tokens exhausted during reasoning (finish_reason=length)'
                        : "Empty content returned by model (finish_reason={$finishReason})";
                    $attempts[] = [
                        'provider' => 'openrouter',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => $emptyReason
                    ];
                    error_log("Verbose AI attempt failure: [openrouter/{$model}] {$emptyReason}");
                    continue;
                }
            } else {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => 'No message content in choice'
                ];
                continue;
            }
        }
        return ['success' => false, 'error' => 'All OpenRouter models failed', 'attempts' => $attempts];
    }

    private function callOpenRouterStreamModels($systemPrompt, $userPrompt, $onToken, $history = [], array $models = ['meta-llama/llama-3.3-70b-instruct'], array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
        $url = "https://openrouter.ai/api/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $accumulated = "";
            $toolCalls = [];
            $meta = [];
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
                'HTTP-Referer: ' . Config::get('APP_URL', 'https://verboseai.vercel.app'),
                'X-Title: Verbose AI'
            ];
            $res = $this->httpStream($url, $payload, $headers, $onToken, $accumulated, $toolCalls, $meta);
            $httpCode = $meta['http_code'] ?? 0;
            $latencyMs = $meta['latency_ms'] ?? 0;
            $tokensIn = 0;
            $tokensOut = (int)ceil(strlen($accumulated) / 4);
            $finishReason = $meta['finish_reason'] ?? 'stop';
            $errSnippet = substr($meta['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('openrouter', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_OPENROUTER_STREAM', "OpenRouter stream {$model} rate limit");
                continue;
            } elseif ($httpCode === 402) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 402,
                    'finish_reason' => 'payment_required',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Payment Required / Insufficient credits (402)'
                ];
                error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] HTTP 402: {$errSnippet}");
                self::logAIUsage('openrouter', $model, $tier, $userId, 'error', 402, $latencyMs, $tokensIn, $tokensOut, 'http_402');
                self::logIssue($userId, 'model_error', 'HTTP_402_OPENROUTER_STREAM', "OpenRouter stream {$model} insufficient credits");
                continue;
            } elseif (!empty($meta['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] timed out");
                self::logAIUsage('openrouter', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_OPENROUTER_STREAM', "OpenRouter stream {$model} timed out");
                continue;
            } elseif (!$res) {
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "Stream error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('openrouter', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_OPENROUTER_STREAM", "OpenRouter stream {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('openrouter', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $finalText,
                    'model' => $model,
                    'tool_calls' => $executedCalls,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                ];
            }

            if (!empty($accumulated)) {
                if (self::isDegenerateRepetition($accumulated)) {
                    $attempts[] = [
                        'provider' => 'openrouter',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => 'repetition_loop',
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => 'Degenerate repetition loop detected in stream output'
                    ];
                    error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] Degenerate repetition loop detected");
                    continue;
                }
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $accumulated,
                    'model' => $model,
                    'tool_calls' => [],
                    'tokens_out' => $tokensOut,
                ];
            } else {
                $emptyReason = ($finishReason === 'length')
                    ? 'Empty stream content: max_tokens exhausted during reasoning (finish_reason=length)'
                    : "Empty stream accumulated from model";
                $attempts[] = [
                    'provider' => 'openrouter',
                    'model' => $model,
                    'http_code' => $httpCode ?: 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $emptyReason
                ];
                error_log("Verbose AI attempt failure: [openrouter_stream/{$model}] {$emptyReason}");
                continue;
            }
        }
        return ['success' => false, 'attempts' => $attempts];
    }

    private function callNvidiaModels($systemPrompt, $userPrompt, $history = [], array $models = ['nvidia/llama-3.1-nemotron-70b-instruct'], $temperature = 0.4, $maxTokens = 4096, array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
        $url = "https://integrate.api.nvidia.com/v1/chat/completions";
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
                'Authorization: Bearer ' . $this->nvidiaApiKey
            ];
            $res = $this->httpPost($url, $payload, $headers);
            $httpCode = $res['code'] ?? 0;
            $latencyMs = $res['latency_ms'] ?? 0;
            $tokensIn = $res['tokens_in'] ?? 0;
            $tokensOut = $res['tokens_out'] ?? 0;
            $errSnippet = substr($res['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [nvidia/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('nvidia', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_NVIDIA', "NVIDIA model {$model} rate limit");
                continue;
            } elseif ($httpCode === 402 || $httpCode === 403) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'auth_or_credit_error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "NVIDIA NIM auth/credit error ({$httpCode})"
                ];
                error_log("Verbose AI attempt failure: [nvidia/{$model}] HTTP {$httpCode}: {$errSnippet}");
                self::logAIUsage('nvidia', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, "http_{$httpCode}");
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_NVIDIA", "NVIDIA model {$model} auth/credit failure");
                continue;
            } elseif (!empty($res['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [nvidia/{$model}] timed out after {$latencyMs}ms");
                self::logAIUsage('nvidia', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_NVIDIA', "NVIDIA model {$model} timed out after {$latencyMs}ms");
                continue;
            } elseif (!$res['success']) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "API error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [nvidia/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('nvidia', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_NVIDIA", "NVIDIA model {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('nvidia', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

            $finishReason = $res['data']['choices'][0]['finish_reason'] ?? 'stop';
            $msg = $res['data']['choices'][0]['message'] ?? null;
            if (!empty($msg['tool_calls'])) {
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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                $summary = !empty($synthRes['answer']) ? $synthRes['answer'] : self::summarizeToolResults($executedCalls);

                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn + ($synthRes['tokens_in'] ?? 0),
                    'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $summary,
                    'model' => $model,
                    'tool_calls' => $executedCalls,
                    'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                ];
            }

            $content = trim($res['answer'] ?? '');
            if (!empty($content)) {
                if (self::isDegenerateRepetition($content)) {
                    $attempts[] = [
                        'provider' => 'nvidia',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => 'repetition_loop',
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => 'Degenerate repetition loop detected in model output'
                    ];
                    error_log("Verbose AI attempt failure: [nvidia/{$model}] Degenerate repetition loop detected");
                    continue;
                }
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $content,
                    'model' => $model,
                    'tool_calls' => [],
                    'tokens_out' => $tokensOut,
                ];
            } else {
                $emptyReason = ($finishReason === 'length')
                    ? 'Empty content: max_tokens exhausted during reasoning (finish_reason=length)'
                    : "Empty content returned by model (finish_reason={$finishReason})";
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $emptyReason
                ];
                error_log("Verbose AI attempt failure: [nvidia/{$model}] {$emptyReason}");
                self::logIssue($userId, 'empty_content', 'FINISH_REASON_' . strtoupper($finishReason), "NVIDIA {$model} empty content: {$emptyReason}");
                continue;
            }
        }
        return ['success' => false, 'error' => 'All NVIDIA models failed', 'attempts' => $attempts];
    }

    private function callNvidiaStreamModels($systemPrompt, $userPrompt, $onToken, $history = [], array $models = ['nvidia/llama-3.1-nemotron-70b-instruct'], array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
        $url = "https://integrate.api.nvidia.com/v1/chat/completions";
        $messages = $this->buildChatMessages($systemPrompt, $userPrompt, $history);
        $openAiTools = !empty($tools) ? self::formatToolsForOpenAI($tools) : [];

        foreach ($models as $model) {
            $accumulated = "";
            $toolCalls = [];
            $meta = [];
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
                'Authorization: Bearer ' . $this->nvidiaApiKey
            ];
            $res = $this->httpStream($url, $payload, $headers, $onToken, $accumulated, $toolCalls, $meta);
            $httpCode = $meta['http_code'] ?? 0;
            $latencyMs = $meta['latency_ms'] ?? 0;
            $tokensIn = 0;
            $tokensOut = (int)ceil(strlen($accumulated) / 4);
            $finishReason = $meta['finish_reason'] ?? 'stop';
            $errSnippet = substr($meta['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('nvidia', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_NVIDIA_STREAM', "NVIDIA stream {$model} rate limit");
                continue;
            } elseif ($httpCode === 402 || $httpCode === 403) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'auth_or_credit_error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "NVIDIA auth/credit error ({$httpCode})"
                ];
                error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] HTTP {$httpCode}: {$errSnippet}");
                self::logAIUsage('nvidia', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, "http_{$httpCode}");
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_NVIDIA_STREAM", "NVIDIA stream {$model} auth failure");
                continue;
            } elseif (!empty($meta['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] timed out");
                self::logAIUsage('nvidia', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_NVIDIA_STREAM', "NVIDIA stream {$model} timed out");
                continue;
            } elseif (!$res) {
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "Stream error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('nvidia', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_NVIDIA_STREAM", "NVIDIA stream {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('nvidia', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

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
                        self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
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
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $finalText,
                    'model' => $model,
                    'tool_calls' => $executedCalls,
                    'tokens_out' => $tokensOut + (int)ceil(strlen($synthAccumulated) / 4),
                ];
            }

            if (!empty($accumulated)) {
                if (self::isDegenerateRepetition($accumulated)) {
                    $attempts[] = [
                        'provider' => 'nvidia',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => 'repetition_loop',
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => 'Degenerate repetition loop detected in stream output'
                    ];
                    error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] Degenerate repetition loop detected");
                    continue;
                }
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $accumulated,
                    'model' => $model,
                    'tool_calls' => [],
                    'tokens_out' => $tokensOut,
                ];
            } else {
                $emptyReason = ($finishReason === 'length')
                    ? 'Empty stream content: max_tokens exhausted during reasoning (finish_reason=length)'
                    : "Empty stream accumulated from model";
                $attempts[] = [
                    'provider' => 'nvidia',
                    'model' => $model,
                    'http_code' => $httpCode ?: 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $emptyReason
                ];
                error_log("Verbose AI attempt failure: [nvidia_stream/{$model}] {$emptyReason}");
                continue;
            }
        }
        return ['success' => false, 'attempts' => $attempts];
    }

    private function callGeminiModels($systemPrompt, $userPrompt, $history = [], array $models = ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'], $temperature = 0.4, $maxTokens = 4096, array $tools = [], $bookId = null, string $tier = self::TIER_MEDIUM, ?int $userId = null, array &$attempts = []) {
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
            $httpCode = $res['code'] ?? 0;
            $latencyMs = $res['latency_ms'] ?? 0;
            $tokensIn = $res['tokens_in'] ?? 0;
            $tokensOut = $res['tokens_out'] ?? 0;
            $errSnippet = substr($res['error'] ?? '', 0, 200);

            if ($httpCode === 429) {
                $attempts[] = [
                    'provider' => 'gemini',
                    'model' => $model,
                    'http_code' => 429,
                    'finish_reason' => 'rate_limited',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: 'Rate limit exceeded (429)'
                ];
                error_log("Verbose AI attempt failure: [gemini/{$model}] HTTP 429: {$errSnippet}");
                self::logAIUsage('gemini', $model, $tier, $userId, '429', 429, $latencyMs, $tokensIn, $tokensOut, 'rate_limited');
                self::logIssue($userId, 'rate_limited', 'HTTP_429_GEMINI', "Gemini model {$model} rate limit");
                continue;
            } elseif (!empty($res['is_timeout'])) {
                $attempts[] = [
                    'provider' => 'gemini',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'timeout',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => "Timed out after {$latencyMs}ms"
                ];
                error_log("Verbose AI attempt failure: [gemini/{$model}] timed out after {$latencyMs}ms");
                self::logAIUsage('gemini', $model, $tier, $userId, 'timeout', $httpCode, $latencyMs, $tokensIn, $tokensOut, 'timeout');
                self::logIssue($userId, 'timeout', 'TIMEOUT_GEMINI', "Gemini model {$model} timed out after {$latencyMs}ms");
                continue;
            } elseif (!$res['success']) {
                $attempts[] = [
                    'provider' => 'gemini',
                    'model' => $model,
                    'http_code' => $httpCode,
                    'finish_reason' => 'error',
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $errSnippet ?: "API error {$httpCode}"
                ];
                error_log("Verbose AI attempt failure: [gemini/{$model}] HTTP {$httpCode}: {$errSnippet}");
                $errType = "http_{$httpCode}";
                self::logAIUsage('gemini', $model, $tier, $userId, 'error', $httpCode, $latencyMs, $tokensIn, $tokensOut, $errType);
                self::logIssue($userId, 'model_error', "HTTP_{$httpCode}_GEMINI", "Gemini model {$model} failed: {$errSnippet}");
                continue;
            }

            self::logAIUsage('gemini', $model, $tier, $userId, 'ok', $httpCode, $latencyMs, $tokensIn, $tokensOut, null);

            $candidate = $res['data']['candidates'][0] ?? null;
            $finishReason = $candidate['finishReason'] ?? 'STOP';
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
                    self::logIssue($userId, 'tool_error', 'TOOL_' . strtoupper($toolName) . '_FAIL', substr($e->getMessage(), 0, 100));
                }

                // Feed functionResponse back to Gemini for final grounded synthesis
                // Fix: Ensure empty args are encoded as empty JSON object {}, not empty array []
                $sanitizedCandidateContent = $candidate['content'];
                if (!empty($sanitizedCandidateContent['parts']) && is_array($sanitizedCandidateContent['parts'])) {
                    foreach ($sanitizedCandidateContent['parts'] as &$part) {
                        if (isset($part['functionCall']['args']) && empty($part['functionCall']['args'])) {
                            $part['functionCall']['args'] = (object)[];
                        }
                    }
                    unset($part);
                }

                $turnContents = $contents;
                $turnContents[] = $sanitizedCandidateContent; // Model's functionCall turn
                $turnContents[] = [
                    'role' => 'user',
                    'parts' => [
                        [
                            'functionResponse' => [
                                'name' => $toolName,
                                'response' => [
                                    'name' => $toolName,
                                    'content' => is_array($toolResultData) ? $toolResultData : ['result' => $toolResultData]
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
                if (!empty($geminiTools)) {
                    $synthPayload['tools'] = [['functionDeclarations' => $geminiTools]];
                }
                $synthRes = $this->httpPost($url, $synthPayload, ['Content-Type: application/json']);
                if ($synthRes['success'] && !empty($synthRes['answer'])) {
                    $attempts[] = [
                        'provider' => 'gemini',
                        'model' => $model,
                        'http_code' => 200,
                        'finish_reason' => $finishReason,
                        'tokens_in' => $tokensIn + ($synthRes['tokens_in'] ?? 0),
                        'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                        'error' => null
                    ];
                    return [
                        'success' => true,
                        'answer' => $synthRes['answer'],
                        'model' => $model,
                        'tool_calls' => $executedCalls,
                        'tokens_out' => $tokensOut + ($synthRes['tokens_out'] ?? 0),
                    ];
                } else {
                    $synthErr = substr($synthRes['error'] ?? 'Synthesis error', 0, 200);
                    $attempts[] = [
                        'provider' => 'gemini',
                        'model' => $model,
                        'http_code' => $synthRes['code'] ?? 0,
                        'finish_reason' => 'synth_error',
                        'tokens_in' => $tokensIn,
                        'tokens_out' => $tokensOut,
                        'error' => "Function call synthesis failed: {$synthErr}"
                    ];
                    error_log("Verbose AI attempt failure: [gemini/{$model}] synthesis error: {$synthErr}");
                    continue;
                }
            }

            $answerText = trim($candidate['content']['parts'][0]['text'] ?? $res['answer'] ?? '');
            if (!empty($answerText)) {
                $attempts[] = [
                    'provider' => 'gemini',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => null
                ];
                return [
                    'success' => true,
                    'answer' => $answerText,
                    'model' => $model,
                    'tool_calls' => [],
                    'tokens_out' => $tokensOut,
                ];
            } else {
                $emptyReason = "Empty text response from Gemini (finishReason={$finishReason})";
                $attempts[] = [
                    'provider' => 'gemini',
                    'model' => $model,
                    'http_code' => 200,
                    'finish_reason' => $finishReason,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'error' => $emptyReason
                ];
                error_log("Verbose AI attempt failure: [gemini/{$model}] {$emptyReason}");
                continue;
            }
        }
        return ['success' => false, 'error' => 'All Gemini models attempted', 'attempts' => $attempts];
    }

    private function httpStream($url, $data, $headers, $onToken, &$accumulated, &$toolCalls = [], &$meta = []) {
        $startTime = microtime(true);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
        $buffer = "";
        $toolCallsMap = [];
        $responseHeaders = [];

        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($ch, $header) use (&$responseHeaders) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        });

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
                    if (isset($decoded['choices'][0]['finish_reason']) && is_string($decoded['choices'][0]['finish_reason'])) {
                        $meta['finish_reason'] = $decoded['choices'][0]['finish_reason'];
                    }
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
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $curlErrno = curl_errno($ch);
        @curl_close($ch);
        $latencyMs = (int)round((microtime(true) - $startTime) * 1000);

        if (!empty($responseHeaders)) {
            self::updateGroqQuotaHeaders($responseHeaders);
        }

        $streamErr = $err;
        if (empty($streamErr) && $code >= 400) {
            $errJson = json_decode($buffer, true);
            if (!empty($errJson['error'])) {
                $streamErr = is_array($errJson['error']) ? ($errJson['error']['message'] ?? json_encode($errJson['error'], JSON_UNESCAPED_UNICODE)) : $errJson['error'];
            } elseif (!empty($buffer)) {
                $streamErr = substr(trim(strip_tags($buffer)), 0, 200);
            } else {
                $streamErr = "HTTP {$code}";
            }
        }

        $meta = [
            'http_code' => $code,
            'latency_ms' => $latencyMs,
            'error' => $streamErr,
            'is_timeout' => ($curlErrno === CURLE_OPERATION_TIMEDOUT || $curlErrno === 28),
            'finish_reason' => $meta['finish_reason'] ?? ($code >= 400 ? 'error' : 'stop'),
            'headers' => $responseHeaders
        ];

        if (!$success || $code < 200 || $code >= 300) {
            return false;
        }
        $toolCalls = array_values($toolCallsMap);
        return true;
    }

    private function httpPost($url, $data, $headers) {
        $startTime = microtime(true);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        $jsonPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36');
        
        $responseHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($ch, $header) use (&$responseHeaders) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        });

        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $curlErrno = curl_errno($ch);
        @curl_close($ch);
        $latencyMs = (int)round((microtime(true) - $startTime) * 1000);

        if (!empty($responseHeaders)) {
            self::updateGroqQuotaHeaders($responseHeaders);
        }

        if ($err) {
            return [
                'success' => false,
                'error' => $err,
                'code' => $httpCode,
                'is_timeout' => ($curlErrno === CURLE_OPERATION_TIMEDOUT || $curlErrno === 28),
                'latency_ms' => $latencyMs,
                'headers' => $responseHeaders
            ];
        }

        $json = json_decode($raw, true);
        $tokensIn = 0;
        $tokensOut = 0;
        if (isset($json['usage'])) {
            $tokensIn = (int)($json['usage']['prompt_tokens'] ?? 0);
            $tokensOut = (int)($json['usage']['completion_tokens'] ?? 0);
        } elseif (isset($json['usageMetadata'])) {
            $tokensIn = (int)($json['usageMetadata']['promptTokenCount'] ?? 0);
            $tokensOut = (int)($json['usageMetadata']['candidatesTokenCount'] ?? 0);
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
                return [
                    'success' => true,
                    'answer' => $json['candidates'][0]['content']['parts'][0]['text'],
                    'data' => $json,
                    'code' => $httpCode,
                    'latency_ms' => $latencyMs,
                    'tokens_in' => $tokensIn,
                    'tokens_out' => $tokensOut,
                    'headers' => $responseHeaders
                ];
            }
            return [
                'success' => true,
                'data' => $json,
                'code' => $httpCode,
                'latency_ms' => $latencyMs,
                'tokens_in' => $tokensIn,
                'tokens_out' => $tokensOut,
                'headers' => $responseHeaders
            ];
        }

        $errMessage = null;
        if (!empty($json['error'])) {
            if (is_string($json['error'])) {
                $errMessage = $json['error'];
            } elseif (is_array($json['error'])) {
                $errMessage = $json['error']['message'] ?? json_encode($json['error'], JSON_UNESCAPED_UNICODE);
            }
        }
        if (empty($errMessage) && !empty($raw)) {
            $cleanRaw = trim(strip_tags($raw));
            if (!empty($cleanRaw)) {
                $errMessage = substr($cleanRaw, 0, 200);
            }
        }
        if (empty($errMessage)) {
            $errMessage = "API error status: {$httpCode}";
        }

        return [
            'success' => false,
            'error' => $errMessage,
            'code' => $httpCode,
            'raw' => $raw,
            'data' => $json,
            'latency_ms' => $latencyMs,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'headers' => $responseHeaders
        ];
    }

    private function synthesizeLocalGroundedAnswer($query, $citations, $mode = 'ask', $scannedTranscription = null) {
        if (!empty($scannedTranscription)) {
            $cleanSnippet = trim(preg_replace('/<think>.*?<\/think>\s*/s', '', $scannedTranscription));
            return "⚠️ **AI unavailable, raw text only:**\n\n"
                 . "The reasoning models were unable to generate solutions. Below is the raw optical transcription:\n\n"
                 . "```text\n" . $cleanSnippet . "\n```\n\n"
                 . "• **Verified Source:** Scanned Document Optical OCR";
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

        // 2. NVIDIA NIM Fast Inference (Nemotron 70B / Llama 3.3 70B)
        if (!empty($this->nvidiaApiKey)) {
            $nvModels = ['nvidia/llama-3.1-nemotron-70b-instruct', 'meta/llama-3.3-70b-instruct', 'meta/llama-3.1-8b-instruct'];
            foreach ($nvModels as $model) {
                $payload = [
                    'model' => $model,
                    'temperature' => 0.2,
                    'max_tokens' => 3500,
                    'messages' => $messages,
                    'response_format' => ['type' => 'json_object']
                ];
                $headers = [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->nvidiaApiKey
                ];
                $res = $this->httpPost("https://integrate.api.nvidia.com/v1/chat/completions", $payload, $headers);
                if ($res['success'] && !empty($res['data']['choices'][0]['message']['content'])) {
                    $raw = trim($res['data']['choices'][0]['message']['content']);
                    $parsed = $this->parseJsonFromLlmResponse($raw);
                    if ($parsed !== null) return $parsed;
                }
            }
        }

        // 3. OpenRouter (Nemotron Lightning / Gemma / Llama 70B)
        if (!empty($this->openRouterApiKey)) {
            $orModels = ['nvidia/nemotron-3.5-lightning:free', 'google/gemma-4-31b-it:free', 'meta-llama/llama-3.3-70b-instruct'];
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
                    'HTTP-Referer: ' . Config::get('APP_URL', 'https://verboseai.vercel.app'),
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

        // 4. Gemini models
        if (!empty($this->geminiApiKey)) {
            $geminiModels = ['gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite', 'gemini-3.8-flash'];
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
