<?php
/**
 * Verbose AI - AgentLoop tests
 *
 * Plain-PHP test suite (no framework). Run with:
 *   php tests/AgentLoopTest.php
 *
 * Uses a fake model and fake tools so no database, network or API keys are
 * required. Covers: multi-step, parallel calls, step limit, confirmation
 * gate, dedup of repeated calls, and provider error propagation.
 */

require_once __DIR__ . '/../src/AgentLoop.php';

$pass = 0;
$fail = 0;

function ok($cond, $name) {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "PASS: $name\n";
    } else {
        $fail++;
        echo "FAIL: $name\n";
    }
}

function eq($expected, $actual, $name) {
    ok($expected === $actual, $name . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

// ---------------------------------------------------------------------------
// Fake tools (toolExecutor)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeToolExecutor = function(string $name, array $args) use (&$toolExecCalls) {
    $toolExecCalls[] = ['name' => $name, 'args' => $args];
    if ($name === 'fail_tool') {
        return ['success' => false, 'result' => null, 'error' => 'boom'];
    }
    if ($name === 'slow_tool') {
        return ['success' => true, 'result' => 'done after ' . ($args['sec'] ?? 1) . 's', 'error' => null];
    }
    return ['success' => true, 'result' => 'result_for_' . $name, 'error' => null];
};

$fakeTools = [
    ['name' => 'get_weather', 'destructiveHint' => false],
    ['name' => 'send_email', 'destructiveHint' => true],
    ['name' => 'fail_tool'],
    ['name' => 'slow_tool'],
];

// ---------------------------------------------------------------------------
// Test 1: multi-step (model calls a tool, then answers)
// ---------------------------------------------------------------------------
$rounds = [
    ['text' => null, 'tool_calls' => [['id' => 't1', 'name' => 'get_weather', 'args' => ['city' => 'London']]]],
    ['text' => 'The weather in London is sunny.', 'tool_calls' => []],
];
$roundIndex = 0;
$fakeModel = function(array $msgs, array $t) use (&$roundIndex, $rounds) {
    $r = $rounds[$roundIndex++] ?? ['text' => 'done', 'tool_calls' => []];
    return ['text' => $r['text'], 'tool_calls' => $r['tool_calls'], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'What is the weather?']],
    'tools' => $fakeTools,
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
]);
eq(true, $res['success'], 'T1 multi-step: success');
eq('The weather in London is sunny.', $res['answer'], 'T1 multi-step: answer');
eq(1, $res['steps'], 'T1 multi-step: steps');
eq(1, count($toolExecCalls), 'T1 multi-step: one tool executed');
eq('get_weather', $toolExecCalls[0]['name'], 'T1 multi-step: tool name');

// ---------------------------------------------------------------------------
// Test 2: multiple parallel calls in one round (two non-destructive tools)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$round = 0;
$fakeModel = function(array $msgs, array $t) use (&$round) {
    $round++;
    if ($round === 1) {
        return [
            'text' => null,
            'tool_calls' => [
                ['id' => 'a', 'name' => 'get_weather', 'args' => ['city' => 'Paris']],
                ['id' => 'b', 'name' => 'slow_tool', 'args' => ['sec' => 1]],
            ],
            'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m',
        ];
    }
    return ['text' => 'Both done.', 'tool_calls' => [], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'do both']],
    'tools' => $fakeTools,
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
]);
eq(true, $res['success'], 'T2 parallel: success');
eq(2, count($toolExecCalls), 'T2 parallel: both tools executed');
$names = array_column($toolExecCalls, 'name');
ok(in_array('get_weather', $names) && in_array('slow_tool', $names), 'T2 parallel: both tool names');

// ---------------------------------------------------------------------------
// Test 3: step limit stop (model never answers, varies call to avoid dedup)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$city = 0;
$fakeModel = function(array $msgs, array $t) use (&$city) {
    $city++;
    return ['text' => null, 'tool_calls' => [['id' => 't', 'name' => 'get_weather', 'args' => ['city' => 'c'.$city]]], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'loop']],
    'tools' => $fakeTools,
    'maxSteps' => 3,
    'timeBudgetMs' => 25000,
]);
eq(false, $res['success'], 'T3 step-limit: not success');
eq('Max steps reached (3)', $res['error'], 'T3 step-limit: error message');
eq(3, $res['steps'], 'T3 step-limit: exactly 3 steps');

// ---------------------------------------------------------------------------
// Test 4: dedup of repeated identical calls
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeModel = function(array $msgs, array $t) {
    return ['text' => null, 'tool_calls' => [['id' => 't', 'name' => 'get_weather', 'args' => ['city' => 'X']]] , 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'repeat']],
    'tools' => $fakeTools,
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
]);
eq(false, $res['success'], 'T4 dedup: not success');
ok(stripos($res['error'] ?? '', 'Repeated identical') !== false, 'T4 dedup: repeated-call error');

// ---------------------------------------------------------------------------
// Test 5: confirmation gate (unknown tool -> confirmation)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeModel = function(array $msgs, array $t) {
    return ['text' => null, 'tool_calls' => [['id' => 'c1', 'name' => 'mystery_tool', 'args' => []]], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'mystery']],
    'tools' => [['name' => 'get_weather']], // mystery_tool not in list -> unknown -> confirmation
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
    'needsConfirmation' => function(string $name, array $args) {
        return true; // everything needs confirmation
    },
]);
eq(false, $res['success'], 'T5 confirmation: not success');
eq(true, $res['needs_confirmation'] ?? false, 'T5 confirmation: needs_confirmation flag');
eq('mystery_tool', $res['pending_tool']['name'] ?? null, 'T5 confirmation: pending tool');
eq(0, count($toolExecCalls), 'T5 confirmation: no tool executed');

// ---------------------------------------------------------------------------
// Test 6: confirmation gate allows destructive tool by name policy (send_email)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeModel = function(array $msgs, array $t) use (&$toolExecCalls) {
    static $called = 0;
    $called++;
    if ($called === 1) {
        return ['text' => null, 'tool_calls' => [['id' => 'e1', 'name' => 'send_email', 'args' => ['to' => 'a@b.c']]], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
    }
    return ['text' => 'email sent', 'tool_calls' => [], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
// send_email is in tools list but matches destructive pattern -> needs confirmation by default policy.
// To exercise the happy path after confirmation, use resumeState with the pending call already confirmed.
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'email']],
    'tools' => [['name' => 'send_email', 'destructiveHint' => true]],
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
    'needsConfirmation' => function(string $name, array $args) {
        return true; // require confirmation
    },
]);
eq(true, $res['needs_confirmation'] ?? false, 'T6 destructive: needs confirmation first');
// Resume: pass the pending call as already-confirmed via resumeState.
$res2 = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'email']],
    'tools' => [['name' => 'send_email', 'destructiveHint' => true]],
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
    'needsConfirmation' => function(string $name, array $args) {
        return false; // after approval, no re-confirmation
    },
    'resumeState' => [
        'messages' => [['role' => 'user', 'content' => 'email'], ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'e1', 'name' => 'send_email', 'args' => ['to' => 'a@b.c']]]]],
        'pendingToolCall' => ['id' => 'e1', 'name' => 'send_email', 'args' => ['to' => 'a@b.c']],
    ],
]);
eq(true, $res2['success'], 'T6 resume: success after confirmation');
eq('email sent', $res2['answer'], 'T6 resume: answer');
eq(1, count($toolExecCalls), 'T6 resume: confirmed tool executed once');

// ---------------------------------------------------------------------------
// Test 7: provider error propagation (errors returned to model)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeModel = function(array $msgs, array $t) {
    return ['text' => null, 'tool_calls' => [], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => 'provider down', 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'hi']],
    'tools' => $fakeTools,
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
]);
eq(false, $res['success'], 'T7 provider error: not success');
eq('provider down', $res['error'], 'T7 provider error: message propagated');

// ---------------------------------------------------------------------------
// Test 8: tool error returned to model (model can recover)
// ---------------------------------------------------------------------------
$toolExecCalls = [];
$fakeModel = function(array $msgs, array $t) use (&$toolExecCalls) {
    static $called = 0;
    $called++;
    if ($called === 1) {
        return ['text' => null, 'tool_calls' => [['id' => 'f1', 'name' => 'fail_tool', 'args' => []]], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
    }
    return ['text' => 'recovered from tool error', 'tool_calls' => [], 'tokens_in' => 1, 'tokens_out' => 1, 'error' => null, 'provider' => 'fake', 'model' => 'fake-m'];
};
$res = AgentLoop::run([
    'modelFn' => $fakeModel,
    'toolExecutor' => $fakeToolExecutor,
    'initialMessages' => [['role' => 'user', 'content' => 'fail']],
    'tools' => $fakeTools,
    'maxSteps' => 8,
    'timeBudgetMs' => 25000,
]);
eq(true, $res['success'], 'T8 tool error: success');
eq('recovered from tool error', $res['answer'], 'T8 tool error: model recovered');
eq(1, count($toolExecCalls), 'T8 tool error: tool executed');
eq(false, $res['tool_calls'][0]['success'] ?? true, 'T8 tool error: tool marked failed');

// ---------------------------------------------------------------------------
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
