<?php
/**
 * Verbose AI - Shared Agent Loop
 *
 * A single agent loop used by every provider (streaming and non-streaming).
 * Providers only translate formats: they produce a single model round.
 * AgentLoop owns: the step loop, tool execution, confirmation gating,
 * state save/resume, dedup, truncation, error recovery and step events.
 *
 * Limits:
 *   - maxSteps (default 8)
 *   - timeBudgetMs (default 25000, fits under Vercel function timeout)
 *   - stop on repeated identical tool calls
 *
 * Tool results are treated as untrusted data: they are returned to the
 * model as tool-role messages, never executed as instructions. Oversized
 * results are truncated. Tool errors are returned to the model so it can
 * recover.
 */

require_once __DIR__ . '/MCPService.php';

class AgentLoop {
    const MAX_STEPS = 8;
    const DEFAULT_TIME_BUDGET_MS = 25000;
    const MAX_TOOL_RESULT_CHARS = 4000;

    /**
     * Run the agent loop.
     *
     * @param array $options {
     *     callable $modelFn:      (array $messages, array $tools): array
     *                              single model round; returns
     *                              ['text'=>string|null, 'tool_calls'=>[['id','name','args']],
     *                               'tokens_in'=>int, 'tokens_out'=>int, 'error'=>string|null,
     *                               'provider'=>string, 'model'=>string]
     *     callable $toolExecutor: (string $name, array $args): array
     *                              returns ['success'=>bool,'result'=>mixed,'error'=>string|null]
     *     array   $initialMessages: starting conversation messages
     *     array   $tools: tool definitions
     *     int     $maxSteps:      maximum reasoning steps (default 8)
     *     int     $timeBudgetMs:  time budget in ms (default 25000)
     *     ?array  $resumeState:   {'messages'=>..., 'pendingToolCall'=>['id','name','args']}
     *     callable $onStep:       (array $step): void  step events for UI streaming
     *     callable $needsConfirmation: (string $name, array $args): bool
     *     callable $saveState:    (array $state): string  returns a resume token
     *     callable $logUsage:     (array $entry): void  per-step quota logging
     *     mixed $bookId, $userId, $tier: passed through to tool executor / logging
     * }
     * @return array
     */
    public static function run(array $options): array {
        $modelFn = $options['modelFn'] ?? null;
        $toolExecutor = $options['toolExecutor'] ?? null;
        $messages = $options['initialMessages'] ?? [];
        $tools = $options['tools'] ?? [];
        $toolNames = [];
        foreach ($tools as $t) {
            if (!empty($t['name'])) {
                $toolNames[] = $t['name'];
            }
        }
        $maxSteps = (int)($options['maxSteps'] ?? self::MAX_STEPS);
        $timeBudgetMs = (int)($options['timeBudgetMs'] ?? self::DEFAULT_TIME_BUDGET_MS);
        $onStep = $options['onStep'] ?? null;
        $needsConfirmation = $options['needsConfirmation'] ?? null;
        $saveState = $options['saveState'] ?? null;
        $logUsage = $options['logUsage'] ?? null;
        $bookId = $options['bookId'] ?? null;
        $userId = $options['userId'] ?? null;
        $tier = $options['tier'] ?? null;

        if (!is_callable($modelFn)) {
            return self::fail('modelFn is required', [], 0, 0);
        }
        if (!is_callable($toolExecutor)) {
            return self::fail('toolExecutor is required', $messages, 0, 0);
        }

        $toolNames = [];
        foreach ($tools as $t) {
            if (!empty($t['name'])) {
                $toolNames[] = $t['name'];
            }
        }

        $resumeState = $options['resumeState'] ?? null;
        $pendingToolCall = null;
        if (!empty($resumeState)) {
            $messages = $resumeState['messages'] ?? $messages;
            $pendingToolCall = $resumeState['pendingToolCall'] ?? null;
        }

        $step = 0;
        $startTime = microtime(true);
        $lastCallSignature = null;
        $totalTokensIn = 0;
        $totalTokensOut = 0;
        $lastProvider = null;
        $lastModel = null;
        $executedToolCalls = []; // ['id'=>..., 'name'=>..., 'args'=>..., 'result'=>...]

        // If resuming with a pending (already-confirmed) tool call, execute it first.
        if ($pendingToolCall !== null) {
            $step++;
            $result = self::executeTool(
                $toolExecutor, $pendingToolCall['name'], $pendingToolCall['args'],
                $pendingToolCall['id'], $bookId, $userId, $tier,
                $onStep, $logUsage, $step, $totalTokensIn, $totalTokensOut
            );
            $executedToolCalls[] = $result;
            $messages[] = [
                'role' => 'tool',
                'tool_call_id' => $pendingToolCall['id'],
                'content' => is_string($result['result'] ?? null)
                    ? $result['result']
                    : json_encode($result['result'] ?? [], JSON_UNESCAPED_UNICODE),
            ];
            $pendingToolCall = null;
        }

        while ($step < $maxSteps) {
            // Time budget check
            $elapsedMs = (int)((microtime(true) - $startTime) * 1000);
            if ($elapsedMs >= $timeBudgetMs) {
                return self::fail('Time budget exhausted', $messages, $step, $totalTokensIn, $totalTokensOut, [
                    'elapsed_ms' => $elapsedMs, 'budget_ms' => $timeBudgetMs,
                ]);
            }

            // Single model round (provider only translates formats)
            $round = $modelFn($messages, $tools);
            $lastProvider = $round['provider'] ?? null;
            $lastModel = $round['model'] ?? null;
            $totalTokensIn += (int)($round['tokens_in'] ?? 0);
            $totalTokensOut += (int)($round['tokens_out'] ?? 0);

            // Provider failure mid-run: return accumulated messages so the
            // cascade can fall back to the next provider without re-running
            // tools that already succeeded (their results are in $messages).
            if (!empty($round['error'])) {
                return self::fail($round['error'], $messages, $step, $totalTokensIn, $totalTokensOut, [
                    'provider' => $lastProvider, 'model' => $lastModel,
                    'http_code' => $round['http_code'] ?? null,
                ]);
            }

            $text = $round['text'] ?? null;
            $toolCalls = !empty($round['tool_calls']) && is_array($round['tool_calls'])
                ? $round['tool_calls']
                : [];

            // No tool calls -> final answer
            if (empty($toolCalls)) {
                $answer = $text !== null ? trim((string)$text) : '';
                if ($answer === '' && !empty($executedToolCalls)) {
                    $answer = self::summarizeToolResults($executedToolCalls);
                }
                return [
                    'success' => true,
                    'answer' => $answer,
                    'tool_calls' => $executedToolCalls,
                    'steps' => $step,
                    'tokens_in' => $totalTokensIn,
                    'tokens_out' => $totalTokensOut,
                    'provider' => $lastProvider,
                    'model' => $lastModel,
                    'messages' => $messages,
                ];
            }

            // Dedup: stop on repeated identical tool calls
            $signature = self::callSignature($toolCalls);
            if ($signature !== null && $signature === $lastCallSignature) {
                return self::fail('Repeated identical tool calls detected; stopping to avoid loop', $messages, $step, $totalTokensIn, $totalTokensOut, [
                    'provider' => $lastProvider, 'model' => $lastModel,
                ]);
            }
            $lastCallSignature = $signature;

            // Emit running events for all tool calls in this step
            foreach ($toolCalls as $tc) {
                if (is_callable($onStep)) {
                    $onStep([
                        'step' => $step + 1,
                        'tool' => $tc['name'] ?? '',
                        'status' => 'running',
                        'args' => $tc['args'] ?? [],
                    ]);
                }
            }

            $step++;
            $stepToolCalls = [];

            foreach ($toolCalls as $tc) {
                $toolName = $tc['name'] ?? '';
                $toolArgs = $tc['args'] ?? [];
                if (!is_array($toolArgs)) {
                    $toolArgs = [];
                }
                $toolCallId = $tc['id'] ?? uniqid('tc_');

                // Confirmation gate: send/change/delete/buy and unknown tools need confirmation.
                $needsConf = false;
                if (is_callable($needsConfirmation)) {
                    $needsConf = (bool)$needsConfirmation($toolName, $toolArgs);
                } elseif (self::defaultNeedsConfirmation($toolName, $toolNames)) {
                    $needsConf = true;
                }

                if ($needsConf) {
                    // Pause and save state so the run can resume after approval.
                    $messages[] = [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => array_values($toolCalls),
                    ];
                    $stateToken = null;
                    if (is_callable($saveState)) {
                        $stateToken = (string)$saveState([
                            'messages' => $messages,
                            'pendingToolCall' => [
                                'id' => $toolCallId,
                                'name' => $toolName,
                                'args' => $toolArgs,
                            ],
                            'step' => $step,
                            'tokens_in' => $totalTokensIn,
                            'tokens_out' => $totalTokensOut,
                        ]);
                    }
                    if (is_callable($onStep)) {
                        $onStep([
                            'step' => $step,
                            'tool' => $toolName,
                            'status' => 'confirmation_required',
                            'args' => $toolArgs,
                            'state_token' => $stateToken,
                        ]);
                    }
                    return [
                        'success' => false,
                        'needs_confirmation' => true,
                        'state_token' => $stateToken,
                        'pending_tool' => ['id' => $toolCallId, 'name' => $toolName, 'args' => $toolArgs],
                        'tool' => $toolName,
                        'args' => $toolArgs,
                        'steps' => $step,
                        'tokens_in' => $totalTokensIn,
                        'tokens_out' => $totalTokensOut,
                        'provider' => $lastProvider,
                        'model' => $lastModel,
                        'messages' => $messages,
                        'tool_calls' => $executedToolCalls,
                        'answer' => null,
                    ];
                }

                // Execute tool (all requested tools in this step run)
                $result = self::executeTool(
                    $toolExecutor, $toolName, $toolArgs, $toolCallId,
                    $bookId, $userId, $tier,
                    $onStep, $logUsage, $step, $totalTokensIn, $totalTokensOut
                );
                $stepToolCalls[] = $result;
                $executedToolCalls[] = $result;

                // Tool result is untrusted data -> tool-role message, truncated.
                $content = $result['result'] ?? null;
                if (is_string($content)) {
                    $content = self::truncate($content);
                } else {
                    $content = self::truncate(json_encode($content, JSON_UNESCAPED_UNICODE));
                }
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCallId,
                    'content' => $content,
                ];

                if (is_callable($onStep)) {
                    $onStep([
                        'step' => $step,
                        'tool' => $toolName,
                        'status' => $result['success'] ? 'done' : 'failed',
                        'result' => $content,
                        'error' => $result['error'] ?? null,
                    ]);
                }
            }
        }

        return self::fail('Max steps reached (' . $maxSteps . ')', $messages, $step, $totalTokensIn, $totalTokensOut, [
            'provider' => $lastProvider, 'model' => $lastModel,
        ]);
    }

    /**
     * Execute a single tool via the tool executor, wrapping errors.
     */
    private static function executeTool(
        callable $toolExecutor,
        string $toolName,
        array $toolArgs,
        string $toolCallId,
        $bookId,
        $userId,
        $tier,
        $onStep,
        $logUsage,
        int $step,
        int &$totalTokensIn,
        int &$totalTokensOut
    ): array {
        try {
            $result = $toolExecutor($toolName, $toolArgs);
            if (!is_array($result)) {
                $result = ['success' => true, 'result' => $result];
            }
            $success = !empty($result['success']);
            $res = $result['result'] ?? null;
            $err = $result['error'] ?? null;
            if (is_callable($logUsage)) {
                $logUsage([
                    'step' => $step,
                    'tool' => $toolName,
                    'success' => $success,
                    'error' => $err,
                ]);
            }
            return [
                'id' => $toolCallId,
                'tool' => $toolName,
                'name' => $toolName,
                'args' => $toolArgs,
                'success' => $success,
                'result' => $res,
                'error' => $err,
            ];
        } catch (Throwable $e) {
            if (is_callable($logUsage)) {
                $logUsage([
                    'step' => $step,
                    'tool' => $toolName,
                    'success' => false,
                    'error' => $e->getMessage(),
                ]);
            }
            return [
                'id' => $toolCallId,
                'name' => $toolName,
                'args' => $toolArgs,
                'success' => false,
                'result' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Default confirmation policy: unknown tools and destructive tools
     * (send/write/create/add/delete/update/remove/buy/purchase) require confirmation.
     */
    public static function defaultNeedsConfirmation(string $toolName, array $toolNames): bool {
        if (!in_array($toolName, $toolNames, true)) {
            return true; // unknown tool -> confirmation
        }
        $destructive = '/^(send|write|create|add|delete|update|remove|buy|purchase|submit|post|put|patch)/i';
        return (bool)preg_match($destructive, $toolName);
    }

    private static function truncate(string $s): string {
        if (mb_strlen($s, 'UTF-8') > self::MAX_TOOL_RESULT_CHARS) {
            return mb_substr($s, 0, self::MAX_TOOL_RESULT_CHARS, 'UTF-8')
                . '... [truncated]';
        }
        return $s;
    }

    private static function callSignature(array $toolCalls): ?string {
        if (empty($toolCalls)) {
            return null;
        }
        $parts = [];
        foreach ($toolCalls as $tc) {
            $parts[] = ($tc['name'] ?? '') . ':' . json_encode($tc['args'] ?? [], JSON_UNESCAPED_UNICODE);
        }
        return implode('||', $parts);
    }

    private static function summarizeToolResults(array $calls): string {
        $lines = [];
        foreach ($calls as $c) {
            $status = !empty($c['success']) ? 'ok' : 'failed';
            $lines[] = "- {$c['name']}: {$status}" . (!empty($c['error']) ? " ({$c['error']})" : '');
        }
        return implode("\n", $lines);
    }

    private static function fail(string $error, array $messages, int $step, int $tokensIn, int $tokensOut, array $extra = []): array {
        return array_merge([
            'success' => false,
            'answer' => null,
            'tool_calls' => [],
            'steps' => $step,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'provider' => null,
            'model' => null,
            'messages' => $messages,
            'error' => $error,
        ], $extra);
    }
}
