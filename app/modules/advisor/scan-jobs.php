<?php
if (!defined('ABSPATH')) exit;

/**
 * The URL Health scan and the QR maintenance of the Short Links screen run as background
 * WP-Cron jobs in short steps, so a job never holds an admin request open for every post,
 * short link or QR file.
 */
class Linkix_Scan_Jobs {
    public const URL_HEALTH = 'url_health';
    public const QR_MAINTENANCE = 'qr_maintenance';
    // QR maintenance modes: the buttons of the Short Links screen.
    public const QR_MODES = ['scan_missing', 'regenerate_missing', 'cleanup_orphans', 'rebuild_all'];
    // The admin request that starts QR maintenance runs its first step, at most this long.
    public const QR_FIRST_STEP_SECONDS = 2;

    // Linkix_Bootstrap::boot() registers run_step() on this event by name, so the class loads only when a step runs.
    private const HOOK = 'linkix_scan_job_step';
    private const URL_HEALTH_LIMIT = 500;
    private const URL_HEALTH_CHUNK = 50;
    private const QR_CHECK_CHUNK = 500;
    private const QR_DRAW_CHUNK = 25;
    private const QR_FILE_CHUNK = 200;
    private const STEP_SECONDS = 20;
    // A job whose state has not moved for this long is treated as abandoned and may be restarted.
    private const STALE_SECONDS = 10 * MINUTE_IN_SECONDS;


    public static function jobs() {
        return [self::URL_HEALTH, self::QR_MAINTENANCE];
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
     * Result of the last finished QR maintenance (mode, processed, missing, generated, removed
     * and finished), or null. It stays until the next run or until the plugin is deactivated.
     */
    public static function qr_result() {
        $saved = get_option(self::option(self::QR_MAINTENANCE), []);
        if (!is_array($saved) || !empty($saved['started']) || !is_array($saved['result'] ?? null)) {
            return null;
        }
        return array_merge($saved['result'], ['finished' => (string) ($saved['finished'] ?? '')]);
    }

    /**
     * Queues a job. Returns false when the same job is already running.
     * QR maintenance takes its mode as $args['mode'] (QR_MODES; a missing mode only looks for missing QR files).
     */
    public static function start($job, array $args = []) {
        if (!in_array($job, self::jobs(), true) || self::is_running($job)) {
            return false;
        }
        $state = [
            'started' => current_time('mysql'),
            'updated' => time(),
            'offset' => 0,
            'processed' => 0,
        ];
        if ($job === self::QR_MAINTENANCE) {
            $mode = (string) ($args['mode'] ?? '');
            $state += [
                'mode' => in_array($mode, self::QR_MODES, true) ? $mode : 'scan_missing',
                // The orphan cleanup reads every short link first ("links"), then the QR folders ("files").
                'phase' => 'links',
                'folder' => 0,
                'cursor' => '',
                'renamed' => [],
                'skip_shortlinks' => false,
                'missing' => 0,
                'generated' => 0,
                'removed' => 0,
            ];
        }
        update_option(self::option($job), $state, false);
        self::schedule($job);
        return true;
    }

    private static function schedule($job) {
        if (!wp_next_scheduled(self::HOOK, [$job])) {
            wp_schedule_single_event(time(), self::HOOK, [$job]);
        }
    }

    /**
     * Runs one step of a job: WP-Cron passes only the job, the admin request that starts QR
     * maintenance passes a shorter time budget.
     */
    public static function run_step($job, $seconds = self::STEP_SECONDS) {
        $job = (string) $job;
        if (!in_array($job, self::jobs(), true)) {
            return;
        }
        $state = self::state($job);
        if ($state === null) {
            return;
        }
        $deadline = microtime(true) + (float) $seconds;

        if ($job === self::QR_MAINTENANCE) {
            $done = self::qr_maintenance_step($state, $deadline);
        } else {
            $done = self::url_health_step($state, $deadline);
        }

        if ($done && $job === self::QR_MAINTENANCE) {
            // The result stays for the Short Links screen (qr_result()).
            update_option(self::option($job), [
                'finished' => current_time('mysql'),
                'result' => [
                    'mode' => (string) $state['mode'],
                    'processed' => (int) $state['processed'],
                    'missing' => (int) $state['missing'],
                    'generated' => (int) $state['generated'],
                    'removed' => (int) $state['removed'],
                ],
            ], false);
            return;
        }
        if ($done) {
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
        // The posts are chosen on the first step and later steps go through that list, so a post added
        // or deleted between steps neither shifts nor repeats the others (an offset into a list read
        // again on every step did).
        if (!isset($state['post_ids']) || !is_array($state['post_ids'])) {
            $state['post_ids'] = Linkix_Advisor_Service::scan_post_ids(self::URL_HEALTH_LIMIT);
        }

        while (!$finished && microtime(true) < $deadline) {
            $offset = (int) $state['offset'];
            $post_ids = array_slice($state['post_ids'], $offset, self::URL_HEALTH_CHUNK);
            if (!$post_ids) {
                $finished = true;
                break;
            }
            $rows = Linkix_Advisor_Service::scan_posts($post_ids);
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
            $state['offset'] = $offset + count($post_ids);
            $state['processed'] = (int) $state['processed'] + count($rows);
            $finished = (int) $state['offset'] >= count($state['post_ids']);
        }

        if ($finished) {
            update_option('linkix_url_health_last_scan', current_time('mysql'), false);
        }
        return $finished;
    }

    /**
     * QR maintenance: finding, creating and rebuilding QR files walk every short link in ID
     * order; the orphan cleanup goes on in qr_orphans_step(). Every step handles at least one
     * chunk, so the job always moves forward.
     */
    private static function qr_maintenance_step(array &$state, $deadline) {
        if ($state['mode'] === 'cleanup_orphans') {
            return self::qr_orphans_step($state, $deadline);
        }
        $chunk = $state['mode'] === 'scan_missing' ? self::QR_CHECK_CHUNK : self::QR_DRAW_CHUNK;

        do {
            $rows = Linkix_Shortlinks_Repository::after_id((int) $state['offset'], $chunk);
            if ($state['mode'] === 'scan_missing') {
                $state['missing'] += count(Linkix_Shortlinks_Qr_Engine::scan_missing_ids($rows));
            } elseif ($state['mode'] === 'regenerate_missing') {
                $state['generated'] += Linkix_Shortlinks_Qr_Engine::regenerate_missing($rows);
            } else {
                $state['generated'] += Linkix_Shortlinks_Qr_Engine::rebuild_all($rows);
            }
            $state['processed'] += count($rows);
            if (count($rows) < $chunk) {
                return true;
            }
            $state['offset'] = (int) end($rows)->id;
        } while (microtime(true) < $deadline);

        return false;
    }

    /**
     * Orphan cleanup: first every short link is read for the slugs whose QR file name differs
     * from the slug, then each QR folder is checked in file name order. A file goes only when
     * no short link, QR Studio item or Bio page of its folder owns it.
     */
    private static function qr_orphans_step(array &$state, $deadline) {
        global $wpdb;

        $listed = -1;
        $pending = [];
        do {
            if ($state['phase'] === 'links') {
                $rows = Linkix_Shortlinks_Repository::after_id((int) $state['offset'], self::QR_CHECK_CHUNK);
                if ($wpdb->last_error !== '') {
                    // Without every slug no short link file is removed.
                    $state['skip_shortlinks'] = true;
                    $rows = [];
                }
                $state['renamed'] = array_values(array_unique(array_merge($state['renamed'], Linkix_Shortlinks_Qr_Engine::renamed_file_keys($rows))));
                if (count($rows) < self::QR_CHECK_CHUNK) {
                    $state['phase'] = 'files';
                } else {
                    $state['offset'] = (int) end($rows)->id;
                }
                continue;
            }

            $folders = Linkix_Shortlinks_Qr_Engine::qr_folders();
            $index = (int) $state['folder'];
            if (!isset($folders[$index])) {
                return true;
            }
            $folder = $folders[$index];
            if ($folder['owner'] === 'shortlink' && !empty($state['skip_shortlinks'])) {
                $state['folder'] = $index + 1;
                continue;
            }
            // A folder is listed once per step; the cursor keeps the place between steps.
            if ($listed !== $index) {
                $pending = Linkix_Shortlinks_Qr_Engine::qr_file_names((string) $folder['dir'], (string) $state['cursor']);
                $listed = $index;
            }
            if (!$pending) {
                $state['folder'] = $index + 1;
                $state['cursor'] = '';
                continue;
            }
            $names = array_splice($pending, 0, self::QR_FILE_CHUNK);
            $extra = $folder['owner'] === 'shortlink' ? (array) $state['renamed'] : [];
            $state['removed'] += Linkix_Shortlinks_Qr_Engine::remove_orphan_files($folder, $names, $extra);
            $state['processed'] += count($names);
            $state['cursor'] = (string) end($names);
        } while (microtime(true) < $deadline);

        return false;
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
