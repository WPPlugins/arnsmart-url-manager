<?php
if (!defined('ABSPATH')) exit;

/**
 * The URL Health scan runs as a background WP-Cron job in short steps,
 * so a scan never holds an admin request open for every post.
 */
class Linkix_Scan_Jobs {
    public const URL_HEALTH = 'url_health';

    private const HOOK = 'linkix_scan_job_step';
    private const URL_HEALTH_LIMIT = 500;
    private const URL_HEALTH_CHUNK = 50;
    private const STEP_SECONDS = 20;
    // A job whose state has not moved for this long is treated as abandoned and may be restarted.
    private const STALE_SECONDS = 10 * MINUTE_IN_SECONDS;

    public static function init() {
        add_action(self::HOOK, [__CLASS__, 'run_step'], 10, 1);
    }

    public static function jobs() {
        return [self::URL_HEALTH];
    }

    private static function option($job) {
        return 'linkix_scan_job_' . $job;
    }

    /**
     * Current state of a running job, or null when the job is idle.
     */
    public static function state($job) {
        $state = get_option(self::option($job), []);
        return is_array($state) && !empty($state['started']) ? $state : null;
    }

    public static function is_running($job) {
        $state = self::state($job);
        return $state !== null && (time() - (int) ($state['updated'] ?? 0)) < self::STALE_SECONDS;
    }

    /**
     * Queues a job. Returns false when the same job is already running.
     */
    public static function start($job) {
        if (!in_array($job, self::jobs(), true) || self::is_running($job)) {
            return false;
        }
        update_option(self::option($job), [
            'started' => current_time('mysql'),
            'updated' => time(),
            'offset' => 0,
            'processed' => 0,
        ], false);
        self::schedule($job);
        return true;
    }

    private static function schedule($job) {
        if (!wp_next_scheduled(self::HOOK, [$job])) {
            wp_schedule_single_event(time(), self::HOOK, [$job]);
        }
    }

    public static function run_step($job) {
        $job = (string) $job;
        if (!in_array($job, self::jobs(), true)) {
            return;
        }
        $state = self::state($job);
        if ($state === null) {
            return;
        }
        $deadline = microtime(true) + self::STEP_SECONDS;

        if (self::url_health_step($state, $deadline)) {
            delete_option(self::option($job));
            return;
        }
        $state['updated'] = time();
        update_option(self::option($job), $state, false);
        self::schedule($job);
    }

    private static function url_health_step(array &$state, $deadline) {
        global $wpdb;
        $table = Linkix_Admin_Url_Health_Page::url_health_table();
        $finished = false;

        while (!$finished && microtime(true) < $deadline) {
            $offset = (int) $state['offset'];
            $chunk = min(self::URL_HEALTH_CHUNK, self::URL_HEALTH_LIMIT - $offset);
            if ($chunk <= 0) {
                $finished = true;
                break;
            }
            $rows = Linkix_Advisor_Service::scan_posts($chunk, $offset);
            $now = current_time('mysql');
            foreach ($rows as $row) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->replace(
                    $table,
                    [
                        'post_id' => (int) $row['post_id'],
                        'post_type' => (string) $row['post_type'],
                        'intent' => (string) $row['intent'],
                        'title' => (string) $row['title'],
                        'url' => (string) $row['url'],
                        'routing_safety' => (int) $row['routing_safety'],
                        'routing_label' => (string) $row['routing_label'],
                        'readability_score' => (int) $row['readability_score'],
                        'readability_label' => (string) $row['readability_label'],
                        'alignment_label' => (string) $row['alignment_label'],
                        'risk' => (string) $row['risk'],
                        'conflict_status' => (string) $row['conflict_status'],
                        'depth' => (int) $row['depth'],
                        'issues' => maybe_serialize((array) $row['issues']),
                        'scanned_at' => $now,
                    ],
                    ['%d','%s','%s','%s','%s','%d','%s','%d','%s','%s','%s','%s','%d','%s','%s']
                );
            }
            $state['offset'] = $offset + $chunk;
            $state['processed'] = (int) $state['processed'] + count($rows);
            // scan_posts returns one row per post, so a short chunk means there are no more posts.
            $finished = count($rows) < $chunk || (int) $state['offset'] >= self::URL_HEALTH_LIMIT;
        }

        if ($finished) {
            update_option('linkix_url_health_last_scan', current_time('mysql'), false);
        }
        return $finished;
    }

    /**
     * Removes queued steps and job state (deactivation and uninstall).
     */
    public static function clear() {
        wp_unschedule_hook(self::HOOK);
        foreach (self::jobs() as $job) {
            delete_option(self::option($job));
        }
    }
}
