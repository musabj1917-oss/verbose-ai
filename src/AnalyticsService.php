<?php
/**
 * Verbose AI - Privacy-Respecting Analytics & Telemetry Service
 * Consent-gated first-party tracking without cross-site profiling or third-party cookies.
 */

require_once __DIR__ . '/Database.php';

class AnalyticsService {
    const ALLOWED_EVENTS = [
        'page_view',
        'login',
        'book_open',
        'question_asked',
        'tool_used',
        'flashcards_created',
        'quiz_created',
        'feature_click',
        'error',
        'session_start'
    ];

    /**
     * Check if a User-Agent looks like an automated crawler or bot
     */
    public static function isBot(string $ua): bool {
        if (empty(trim($ua))) return true;
        $pattern = '/bot|crawl|spider|slurp|headless|phantom|yandex|baidu|bingbot|googlebot|duckduckbot/i';
        return (bool)preg_match($pattern, $ua);
    }

    /**
     * Ingest a batch of client analytics events
     */
    public static function trackEvents(?string $vid, ?int $userId, array $events): array {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if (self::isBot($ua)) {
            return ['success' => true, 'ignored' => 'bot'];
        }

        $cleanVid = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($vid ?? ''));
        if (empty($cleanVid) || strlen($cleanVid) > 64) {
            return ['success' => false, 'error' => 'Invalid visitor ID'];
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            return ['success' => false, 'error' => 'Database unavailable'];
        }

        Database::ensureAnalyticsTables($pdo);

        // Link VID to authenticated user if available
        if ($userId) {
            self::linkUserVid($userId, $cleanVid);
        }

        $inserted = 0;
        try {
            $stmt = $pdo->prepare("
                INSERT INTO analytics_events (vid, user_id, event_type, event_data, ts)
                VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
            ");

            foreach ($events as $event) {
                if (!is_array($event)) continue;
                $type = strtolower(trim((string)($event['event_type'] ?? ($event['type'] ?? ''))));
                if (empty($type) || !in_array($type, self::ALLOWED_EVENTS, true)) continue;

                $data = is_array($event['event_data'] ?? null) 
                    ? $event['event_data'] 
                    : (is_array($event['data'] ?? null) ? $event['data'] : []);

                // STRICT PRIVACY: For question_asked, store ONLY mode, book_id, length. Never store message text.
                if ($type === 'question_asked') {
                    $data = [
                        'mode' => in_array($data['mode'] ?? '', ['ask', 'quiz']) ? $data['mode'] : 'ask',
                        'book_id' => !empty($data['book_id']) ? intval($data['book_id']) : null,
                        'length' => max(0, min(10000, intval($data['length'] ?? 0)))
                    ];
                }

                $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $stmt->execute([$cleanVid, $userId, $type, $json]);
                $inserted++;
            }

            return ['success' => true, 'events_recorded' => $inserted];
        } catch (Throwable $e) {
            error_log("AnalyticsService trackEvents error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to record events'];
        }
    }

    /**
     * Link visitor ID to registered user account server-side
     */
    public static function linkUserVid(int $userId, string $vid): bool {
        $cleanVid = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($vid));
        if (empty($cleanVid) || empty($userId)) return false;

        $pdo = Database::getConnection();
        if (!$pdo) return false;

        try {
            Database::ensureAnalyticsTables($pdo);
            $stmt = $pdo->prepare("
                INSERT INTO user_visitor_links (user_id, vid, linked_at)
                VALUES (?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT (user_id, vid) DO NOTHING
            ");
            $stmt->execute([$userId, $cleanVid]);

            // Retroactively associate prior unlinked events from this VID
            $upd = $pdo->prepare("UPDATE analytics_events SET user_id = ? WHERE vid = ? AND user_id IS NULL");
            $upd->execute([$userId, $cleanVid]);
            return true;
        } catch (Throwable $e) {
            error_log("AnalyticsService linkUserVid error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch comprehensive usage analytics for the admin panel
     */
    public static function getUsageData(?string $userFilter = null): array {
        $pdo = Database::getConnection();
        if (!$pdo) return ['success' => false, 'error' => 'Database connection failed'];

        Database::ensureAnalyticsTables($pdo);

        try {
            // Auto purge events older than 180 days
            self::purgeOldEvents(180);

            // 1. Active Users (DAU, WAU, MAU)
            $dauStmt = $pdo->query("SELECT COUNT(DISTINCT COALESCE(user_id::text, vid)) FROM analytics_events WHERE ts >= NOW() - INTERVAL '24 hours'");
            $dau = intval($dauStmt->fetchColumn() ?: 0);

            $wauStmt = $pdo->query("SELECT COUNT(DISTINCT COALESCE(user_id::text, vid)) FROM analytics_events WHERE ts >= NOW() - INTERVAL '7 days'");
            $wau = intval($wauStmt->fetchColumn() ?: 0);

            $mauStmt = $pdo->query("SELECT COUNT(DISTINCT COALESCE(user_id::text, vid)) FROM analytics_events WHERE ts >= NOW() - INTERVAL '30 days'");
            $mau = intval($mauStmt->fetchColumn() ?: 0);

            // 2. Total Sessions
            $sessTodayStmt = $pdo->query("SELECT COUNT(*) FROM analytics_events WHERE event_type = 'session_start' AND ts >= CURRENT_DATE");
            $sessionsToday = intval($sessTodayStmt->fetchColumn() ?: 0);

            $sess30dStmt = $pdo->query("SELECT COUNT(*) FROM analytics_events WHERE event_type = 'session_start' AND ts >= NOW() - INTERVAL '30 days'");
            $sessions30d = intval($sess30dStmt->fetchColumn() ?: 0);

            // 3. Conversion Funnel (Visit -> Login -> Question)
            $visitorsStmt = $pdo->query("SELECT COUNT(DISTINCT vid) FROM analytics_events WHERE event_type = 'page_view' AND ts >= NOW() - INTERVAL '30 days'");
            $funnelVisitors = intval($visitorsStmt->fetchColumn() ?: 0);

            $loginsStmt = $pdo->query("SELECT COUNT(DISTINCT COALESCE(user_id::text, vid)) FROM analytics_events WHERE event_type = 'login' AND ts >= NOW() - INTERVAL '30 days'");
            $funnelLogins = intval($loginsStmt->fetchColumn() ?: 0);

            $inquiriesStmt = $pdo->query("SELECT COUNT(DISTINCT COALESCE(user_id::text, vid)) FROM analytics_events WHERE event_type = 'question_asked' AND ts >= NOW() - INTERVAL '30 days'");
            $funnelInquiries = intval($inquiriesStmt->fetchColumn() ?: 0);

            // 4. Top Features Used
            $featStmt = $pdo->query("
                SELECT 
                    COALESCE(event_data->>'feature', event_data->>'tool', event_type) as feature_name,
                    COUNT(*) as usage_count
                FROM analytics_events
                WHERE event_type IN ('feature_click', 'tool_used', 'flashcards_created', 'quiz_created')
                  AND ts >= NOW() - INTERVAL '30 days'
                GROUP BY feature_name
                ORDER BY usage_count DESC
                LIMIT 10
            ");
            $topFeatures = $featStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // 5. Top Books Explored
            $bookStmt = $pdo->query("
                SELECT 
                    (event_data->>'book_id')::int as book_id,
                    COUNT(*) as activity_count
                FROM analytics_events
                WHERE event_type IN ('book_open', 'question_asked', 'flashcards_created', 'quiz_created')
                  AND event_data->>'book_id' IS NOT NULL
                  AND event_data->>'book_id' != ''
                  AND ts >= NOW() - INTERVAL '30 days'
                GROUP BY (event_data->>'book_id')::int
                ORDER BY activity_count DESC
                LIMIT 8
            ");
            $topBookIds = $bookStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $topBooks = [];
            if (!empty($topBookIds)) {
                $ids = array_map(function($r) { return intval($r['book_id']); }, $topBookIds);
                $inList = implode(',', $ids);
                $titleStmt = $pdo->query("SELECT id, title, author FROM books WHERE id IN ({$inList})");
                $titles = [];
                foreach ($titleStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $b) {
                    $titles[$b['id']] = $b;
                }
                foreach ($topBookIds as $row) {
                    $bid = intval($row['book_id']);
                    $bMeta = $titles[$bid] ?? null;
                    $topBooks[] = [
                        'book_id' => $bid,
                        'title' => $bMeta['title'] ?? "Textbook #{$bid}",
                        'author' => $bMeta['author'] ?? 'Ministry of Education',
                        'count' => intval($row['activity_count'])
                    ];
                }
            }

            // 6. Retention (Day 1, Day 7, Day 30)
            $retStmt = $pdo->query("
                WITH first_seen AS (
                    SELECT COALESCE(user_id::text, vid) as uid, MIN(ts::date) as first_date
                    FROM analytics_events
                    GROUP BY uid
                ),
                activity AS (
                    SELECT DISTINCT COALESCE(user_id::text, vid) as uid, ts::date as act_date
                    FROM analytics_events
                )
                SELECT 
                    COUNT(DISTINCT f.uid) as total_cohort,
                    COUNT(DISTINCT CASE WHEN a.act_date = f.first_date + 1 THEN f.uid END) as d1_retained,
                    COUNT(DISTINCT CASE WHEN a.act_date BETWEEN f.first_date + 1 AND f.first_date + 7 THEN f.uid END) as w1_retained,
                    COUNT(DISTINCT CASE WHEN a.act_date BETWEEN f.first_date + 8 AND f.first_date + 30 THEN f.uid END) as m1_retained
                FROM first_seen f
                LEFT JOIN activity a ON f.uid = a.uid
                WHERE f.first_date >= CURRENT_DATE - 30
            ");
            $retentionData = $retStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $cohortSize = max(1, intval($retentionData['total_cohort'] ?? 1));
            $retention = [
                'cohort' => intval($retentionData['total_cohort'] ?? 0),
                'd1_pct' => round((intval($retentionData['d1_retained'] ?? 0) / $cohortSize) * 100, 1),
                'w1_pct' => round((intval($retentionData['w1_retained'] ?? 0) / $cohortSize) * 100, 1),
                'm1_pct' => round((intval($retentionData['m1_retained'] ?? 0) / $cohortSize) * 100, 1),
            ];

            // 7. Per-User Activity Timeline
            $timelineQuery = "
                SELECT e.id, e.ts, e.vid, e.user_id, e.event_type, e.event_data, u.email as user_email
                FROM analytics_events e
                LEFT JOIN users u ON u.id = e.user_id
            ";
            $timelineParams = [];
            if (!empty($userFilter)) {
                if (is_numeric($userFilter)) {
                    $timelineQuery .= " WHERE e.user_id = ? OR e.vid = ? ";
                    $timelineParams = [intval($userFilter), $userFilter];
                } else {
                    $timelineQuery .= " WHERE e.vid = ? OR u.email ILIKE ? ";
                    $timelineParams = [$userFilter, '%' . $userFilter . '%'];
                }
            }
            $timelineQuery .= " ORDER BY e.ts DESC LIMIT 40";

            $tStmt = $pdo->prepare($timelineQuery);
            $tStmt->execute($timelineParams);
            $timeline = $tStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            return [
                'success' => true,
                'dau' => $dau,
                'wau' => $wau,
                'mau' => $mau,
                'sessions_today' => $sessionsToday,
                'sessions_30d' => $sessions30d,
                'funnel' => [
                    'visitors' => $funnelVisitors,
                    'logins' => $funnelLogins,
                    'inquiries' => $funnelInquiries,
                    'login_rate' => $funnelVisitors > 0 ? round(($funnelLogins / $funnelVisitors) * 100, 1) : 0,
                    'inquiry_rate' => $funnelLogins > 0 ? round(($funnelInquiries / $funnelLogins) * 100, 1) : 0,
                ],
                'top_features' => $topFeatures,
                'top_books' => $topBooks,
                'retention' => $retention,
                'timeline' => $timeline
            ];
        } catch (Throwable $e) {
            error_log("AnalyticsService getUsageData error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Purge events older than designated days (default: 180 days)
     */
    public static function purgeOldEvents(int $days = 180): int {
        $pdo = Database::getConnection();
        if (!$pdo) return 0;
        try {
            $stmt = $pdo->prepare("DELETE FROM analytics_events WHERE ts < NOW() - (:days || ' days')::interval");
            $stmt->execute([':days' => $days]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            error_log("AnalyticsService purgeOldEvents error: " . $e->getMessage());
            return 0;
        }
    }
}
