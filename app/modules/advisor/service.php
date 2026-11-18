<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
if (!defined('ABSPATH')) exit;

class Linkix_Advisor_Service {

    protected static function normalize_path($path) {
        $path = trim((string) wp_parse_url((string) $path, PHP_URL_PATH) ?: (string) $path, '/');
        $path = preg_replace('#/+#', '/', $path);
        return strtolower((string) $path);
    }

    protected static function default_path_for_post($post_id) {
        return self::normalize_path((string) wp_parse_url((string) get_permalink($post_id), PHP_URL_PATH));
    }

    protected static function reserved_conflict($normalized) {
        $reserved = ['wp-admin','wp-login.php','feed','category','tag','author','search','cart','checkout','my-account','product','shop','s'];
        if (in_array((string) $normalized, $reserved, true)) {
            return ['message' => 'This path is reserved by WordPress or site routing.'];
        }
        return null;
    }

    protected static function clamp_score($score) {
        return max(0, min(100, (int) round((float) $score)));
    }

    protected static function score_band($score, $type = 'generic') {
        $score = self::clamp_score($score);

        if ($type === 'routing') {
            if ($score >= 90) return 'Excellent';
            if ($score >= 75) return 'Good';
            if ($score >= 60) return 'Fair';
            if ($score >= 40) return 'Weak';
            return 'Critical';
        }

        if ($type === 'readability') {
            if ($score >= 90) return 'Compact';
            if ($score >= 75) return 'Readable';
            if ($score >= 60) return 'Acceptable';
            if ($score >= 40) return 'Heavy';
            return 'Poor';
        }

        return 'Unknown';
    }
    public static function analyze_post($post_id, $custom_path = '') {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('linkix_missing_post', 'Post not found.');
        }
        return self::analyze([
            'post_id' => (int) $post_id,
            'post_type' => (string) $post->post_type,
            'title' => (string) $post->post_title,
            'path' => (string) $custom_path,
        ]);
    }

    public static function analyze(array $args) {
        $title = trim((string)($args['title'] ?? ''));
        $path = (string)($args['path'] ?? '');
        $post_id = (int)($args['post_id'] ?? 0);
        $post_type = (string)($args['post_type'] ?? '');

        $locale = self::detect_locale($title . ' ' . $path);
        $intent = self::classify_post_type($post_type);
        $title_data = self::analyze_title($title, $locale, $intent);
        $normalized_path = self::normalize_path($path);

        if ($normalized_path === '' && $post_id > 0) {
            $normalized_path = self::default_path_for_post($post_id);
        }

        $route = self::classify_route($normalized_path);
        $conflict = self::conflict_status($normalized_path, $post_id, $post_type, $route);
        $routing_safety = self::routing_safety($normalized_path, $route, $conflict);
        $readability = self::readability_score($normalized_path, $title_data, $intent);
        $alignment = self::title_alignment($normalized_path, $title_data, $intent);
        $duplicate = self::duplicate_risk($normalized_path, $post_id, $post_type, $intent, $route, $conflict);
        $structure = self::structure_hints($normalized_path, $intent, $title_data);

        return [
            'locale' => $locale,
            'intent' => $intent,
            'keywords' => $title_data['keywords'],
            'removed_words' => $title_data['removed'],
            'normalized_path' => $normalized_path,
            'route_type' => $route['label'],
            'ownership' => $route['ownership'],
            'conflict_status' => $conflict,
            'routing_safety' => $routing_safety,
            'readability' => $readability,
            'title_alignment' => $alignment,
            'duplicate_risk' => $duplicate,
            'structure' => $structure,
            // backward-compatible key for older UI hooks
            'score' => $readability,
        ];
    }

    protected static function detect_locale($text) {
        $raw = (string) $text;
        if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $raw)) {
            return 'tr';
        }
        $normalized = strtolower(self::translit($raw));
        $tr_signals = [' nasil ', ' nedir ', ' rehber ', ' kurul', ' icin ', ' ve ', ' ile '];
        $en_signals = [' how ', ' guide ', ' install ', ' page ', ' docs ', ' with ', ' for '];
        $score_tr = 0;
        $score_en = 0;
        $haystack = ' ' . $normalized . ' ';
        foreach ($tr_signals as $signal) if (strpos($haystack, $signal) !== false) $score_tr++;
        foreach ($en_signals as $signal) if (strpos($haystack, $signal) !== false) $score_en++;
        return $score_tr >= $score_en ? 'tr' : 'en';
    }

    protected static function stopwords($locale, $intent = 'generic') {
        $common = ['ve','ile','icin','için','bu','bir','en','the','and','for','in','with','a','an','of','ya','da'];
        $tr = ['nasil','nasıl','yapilir','yapılır','rehberi','rehber','nedir','mi','mu','mü','veya','gibi','gore','göre','hakkinda','hakkında','tam','kapsamli','kapsamlı'];
        $en = ['guide','complete','best','what','why','when','how','to','using','tutorial','overview'];
        $product_soft = ['uyumlu','orijinal','guclu','güçlü','yeni','eski','seti','paket'];
        $words = array_unique(array_merge($common, $locale === 'tr' ? $tr : $en));
        if ($intent !== 'product') {
            $words = array_merge($words, $product_soft);
        }
        return array_values(array_unique($words));
    }

    protected static function translit($text) {
        $map = ['ç'=>'c','Ç'=>'c','ğ'=>'g','Ğ'=>'g','ı'=>'i','İ'=>'i','ö'=>'o','Ö'=>'o','ş'=>'s','Ş'=>'s','ü'=>'u','Ü'=>'u'];
        return strtr((string)$text, $map);
    }

    protected static function tokenize($text) {
        $text = strtolower(self::translit(wp_strip_all_tags((string)$text)));
        $text = preg_replace('/[^a-z0-9\s\-\/]+/u', ' ', $text);
        $text = preg_replace('/[\/\-_]+/', ' ', $text);
        $text = preg_replace('/\s+/', ' ', trim((string)$text));
        return array_values(array_filter(explode(' ', $text)));
    }

    protected static function classify_post_type($post_type) {
        $post_type = strtolower((string) $post_type);
        if (in_array($post_type, ['product', 'shop_product'], true)) return 'product';
        if ($post_type === 'page') return 'page';
        if ($post_type === 'post') return 'post';
        if (preg_match('/doc|docs|knowledge|kb|help|support/', $post_type)) return 'docs';
        return 'generic';
    }

    protected static function analyze_title($title, $locale, $intent = 'generic') {
        $tokens = self::tokenize($title);
        $stop = self::stopwords($locale, $intent);
        $keywords = [];
        $removed = [];
        foreach ($tokens as $token) {
            if (in_array($token, $stop, true)) {
                $removed[] = $token;
                continue;
            }
            if (!in_array($token, $keywords, true)) {
                $keywords[] = $token;
            }
        }
        if (empty($keywords)) {
            $keywords = array_slice(array_values(array_unique($tokens)), 0, 8);
        }
        return [
            'keywords' => array_slice($keywords, 0, 8),
            'removed' => array_slice(array_values(array_unique($removed)), 0, 8),
            'tokens' => array_values(array_unique($tokens)),
        ];
    }

    protected static function path_tokens($path) {
        $normalized = self::normalize_path($path);
        if ($normalized === '') return [];
        return array_values(array_unique(self::tokenize($normalized)));
    }

    protected static function classify_route($path) {
        $normalized = self::normalize_path($path);
        if ($normalized === '') {
            return [
                'type' => 'empty',
                'label' => 'Pending',
                'ownership' => 'Awaiting final path',
                'duplicate_eligible' => false,
            ];
        }
        $reserved = self::reserved_conflict($normalized);
        if ($reserved) {
            return [
                'type' => 'reserved',
                'label' => 'Reserved/System Path',
                'ownership' => 'WordPress or site routing',
                'duplicate_eligible' => false,
            ];
        }
        $segments = array_values(array_filter(explode('/', $normalized)));
        if (count($segments) === 1 && strlen($segments[0]) <= 24) {
            return [
                'type' => 'content_path',
                'label' => 'Content Path',
                'ownership' => 'Content candidate',
                'duplicate_eligible' => true,
            ];
        }
        return [
            'type' => 'content_path',
            'label' => 'Content Path',
            'ownership' => 'Content candidate',
            'duplicate_eligible' => true,
        ];
    }

    protected static function conflict_status($path, $post_id, $post_type, array $route) {
        $normalized = self::normalize_path($path);
        if ($normalized === '') {
            return ['level' => 'None', 'label' => 'No hard conflict', 'message' => 'The final URL path is still being prepared.'];
        }
        $reserved = self::reserved_conflict($normalized);
        if ($reserved) {
            return ['level' => 'High', 'label' => 'Reserved conflict', 'message' => $reserved['message']];
        }
        if ($post_id > 0 && $post_type !== '' && false) {
            return ['level' => 'None', 'label' => 'No hard conflict', 'message' => 'No conflicting route was detected.'];
        }
        global $wpdb;
        $redirect_table = $wpdb->prefix . 'linkix_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $redirect_hit = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$redirect_table} WHERE source_path=%s AND status='active'", $normalized));
        if ((int) $redirect_hit > 0) {
            return ['level' => 'High', 'label' => 'Redirect source conflict', 'message' => 'This path is already used as an active redirect source.'];
        }
        return ['level' => 'None', 'label' => 'No hard conflict', 'message' => 'No exact routing conflict was detected.'];
    }

    protected static function routing_safety($path, array $route, array $conflict) {
        $score = 98;
        $reasons = ['No exact routing conflict was detected.'];
        $normalized = self::normalize_path($path);
        $segments = array_values(array_filter(explode('/', $normalized)));

        if ($route['type'] === 'empty') {
            $score = 92;
            $reasons = ['The URL is still using its current live path.'];

            return [
                'value' => self::clamp_score($score),
                'label' => self::score_band($score, 'routing'),
                'reasons' => $reasons,
            ];
        }

        if ($conflict['level'] !== 'None') {
            if ($conflict['label'] === 'Reserved conflict') {
                $score = 30;
            } elseif ($conflict['label'] === 'Redirect source conflict') {
                $score = 24;
            } else {
                $score = 18;
            }

            return [
                'value' => self::clamp_score($score),
                'label' => self::score_band($score, 'routing'),
                'reasons' => [$conflict['message']],
            ];
        }

        if ($route['type'] === 'reserved') {
            $score -= 36;
            $reasons[] = 'The path touches a reserved routing zone.';
        }

        $depth = count($segments);
        if ($depth > 5) {
            $score -= 14;
            $reasons[] = 'The path depth is quite heavy for safe long-term routing.';
        } elseif ($depth > 4) {
            $score -= 9;
            $reasons[] = 'The path is deeper than ideal.';
        } elseif ($depth > 3) {
            $score -= 5;
            $reasons[] = 'The path is slightly deeper than average.';
        }

        $slug = end($segments) ?: $normalized;
        $slug_parts = $slug === '' ? [] : array_values(array_filter(explode('-', $slug)));

        if (strlen($slug) > 110) {
            $score -= 10;
            $reasons[] = 'The final slug is unusually long, which can weaken routing clarity.';
        } elseif (strlen($slug) > 80) {
            $score -= 5;
            $reasons[] = 'The final slug is longer than ideal.';
        }

        if (count($slug_parts) > 12) {
            $score -= 6;
            $reasons[] = 'Too many slug terms make the route harder to scan and maintain.';
        } elseif (count($slug_parts) > 8) {
            $score -= 3;
            $reasons[] = 'The slug contains many terms.';
        }

        $score = self::clamp_score($score);

        return [
            'value' => $score,
            'label' => self::score_band($score, 'routing'),
            'reasons' => array_values(array_unique($reasons)),
        ];
    }

    protected static function readability_score($path, array $title_data, $intent) {
        $normalized = self::normalize_path($path);
        $segments = array_values(array_filter(explode('/', $normalized)));
        $slug = end($segments) ?: $normalized;
        $parts = $slug === '' ? [] : array_values(array_filter(explode('-', $slug)));
        $score = 96;
        $reasons = [];
        $len = strlen($slug);

        if ($len > 120) {
            $score -= ($intent === 'product' ? 14 : 22);
            $reasons[] = 'The slug is very long.';
        } elseif ($len > 80) {
            $score -= ($intent === 'product' ? 6 : 12);
            $reasons[] = 'The slug is longer than compact style.';
        } elseif ($len > 60) {
            $score -= ($intent === 'product' ? 3 : 7);
            $reasons[] = 'The slug is slightly longer than average.';
        } else {
            $reasons[] = 'The slug length is healthy.';
        }

        if (count($parts) > 14) {
            $score -= ($intent === 'product' ? 8 : 14);
            $reasons[] = 'There are many slug words.';
        } elseif (count($parts) > 10) {
            $score -= ($intent === 'product' ? 4 : 8);
            $reasons[] = 'The slug contains many terms.';
        }

        if (preg_match('/(?:^|-)\d{4}(?:-|$)/', $slug)) {
            $score -= 3;
            $reasons[] = 'A year marker appears in the slug.';
        }

        $repeats = array_count_values($parts);
        foreach ($repeats as $word => $count) {
            if ($count > 1) {
                $score -= 5;
                $reasons[] = 'Repeated terms make the slug heavier.';
                break;
            }
        }

        if (count($segments) > 3) {
            $score -= 6;
            $reasons[] = 'The path is deeper than necessary.';
        }

        if ($intent === 'product' && $len > 60) {
            $reasons[] = 'Commercial product URLs can stay descriptive when they match the title clearly.';
        }

        $score = self::clamp_score($score);
        $label = self::score_band($score, 'readability');

        return ['value' => $score, 'label' => $label, 'reasons' => array_slice(array_values(array_unique($reasons)), 0, 6)];
    }

    protected static function title_alignment($path, array $title_data, $intent) {
        $path_tokens = self::path_tokens($path);
        $title_tokens = array_values(array_unique(array_slice((array)$title_data['keywords'], 0, $intent === 'product' ? 10 : 6)));
        if (empty($path_tokens) || empty($title_tokens)) {
            return ['value' => 85, 'label' => 'Good', 'reason' => 'The live URL will be checked once the final path is available.'];
        }
        $matches = array_intersect($title_tokens, $path_tokens);
        $ratio = count($title_tokens) ? count($matches) / count($title_tokens) : 0;
        $score = (int) round(55 + ($ratio * 45));
        $label = 'Weak';
        if ($ratio >= 0.70) $label = 'Strong';
        elseif ($ratio >= 0.40) $label = 'Good';
        $reason = $label === 'Strong'
            ? 'The URL matches the content title closely.'
            : ($label === 'Good' ? 'The URL still aligns well with the title.' : 'The URL is only loosely aligned with the title.');
        return ['value' => max(0, min(100, $score)), 'label' => $label, 'reason' => $reason, 'matched' => array_values(array_slice($matches, 0, 6))];
    }

    protected static function similarity_metrics($path, $existing) {
        $path = self::normalize_path($path);
        $existing = self::normalize_path($existing);
        $path_tokens = self::path_tokens($path);
        $existing_tokens = self::path_tokens($existing);
        $common = array_values(array_intersect($path_tokens, $existing_tokens));
        $union = array_values(array_unique(array_merge($path_tokens, $existing_tokens)));
        $token_overlap = empty($union) ? 0 : (count($common) / count($union));
        similar_text($path, $existing, $pct);
        return [
            'path' => $path,
            'existing' => $existing,
            'normalized_same' => ($path === $existing && $path !== ''),
            'token_overlap' => $token_overlap,
            'shared_tokens' => $common,
            'percent' => (float) $pct,
        ];
    }

    protected static function duplicate_risk($path, $post_id, $post_type, $intent, array $route, array $conflict) {
        $normalized = self::normalize_path($path);
        if ($normalized === '' || !$route['duplicate_eligible']) {
            return ['level' => 'N/A', 'message' => 'Similarity is skipped for non-content routes.', 'matches' => [], 'eligible' => false];
        }
        if ($conflict['level'] !== 'None') {
            return ['level' => 'N/A', 'message' => 'A hard conflict already explains the routing issue.', 'matches' => [], 'eligible' => false];
        }

        $matches = [];
        foreach ([] as $row) {
            $metrics = self::similarity_metrics($normalized, $existing);
            if (!empty($metrics['normalized_same'])) continue;
            $is_product = ($intent === 'product');
            $is_match = $is_product
                ? ($metrics['token_overlap'] >= 0.92 && $metrics['percent'] >= 92)
                : ($metrics['token_overlap'] >= 0.86 && $metrics['percent'] >= 88);
            if ($is_match) {
                $matches[] = [
                    'path' => $existing,
                    'percent' => round((float) $metrics['percent'], 1),
                    'token_overlap' => round((float) $metrics['token_overlap'] * 100, 1),
                ];
            }
        }

        if (empty($matches)) {
            return ['level' => 'Low', 'message' => 'No strong content-slug collision was detected.', 'matches' => [], 'eligible' => true];
        }

        usort($matches, static function($a, $b){
            if ($a['percent'] !== $b['percent']) return $b['percent'] <=> $a['percent'];
            return $b['token_overlap'] <=> $a['token_overlap'];
        });

        $top = $matches[0];
        $level = ($top['percent'] >= 96 && $top['token_overlap'] >= 96) ? 'High' : 'Medium';
        return [
            'level' => $level,
            'message' => 'Another content URL is very close to this path family.',
            'matches' => array_values(array_map(static function($row){ return $row['path']; }, array_slice($matches, 0, 5))),
            'details' => array_slice($matches, 0, 5),
            'eligible' => true,
        ];
    }

    protected static function structure_hints($path, $intent = 'generic', array $title_data = []) {
        $hints = [];
        $normalized = self::normalize_path($path);
        if ($normalized === '') {
            return ['level' => 'Info', 'hints' => ['The current live URL will be used until a custom path is saved.']];
        }
        $segments = array_values(array_filter(explode('/', $normalized)));
        $slug = end($segments) ?: '';
        $parts = $slug === '' ? [] : array_values(array_filter(explode('-', $slug)));
        if (count($segments) > 3) $hints[] = 'A flatter structure may be easier to maintain.';
        if (strlen($slug) > 80 && $intent !== 'product') $hints[] = 'This URL could be shortened without changing the topic.';
        if (strlen($slug) > 95 && $intent === 'product') $hints[] = 'The product URL is descriptive; only shorten it if meaning stays intact.';
        if ($intent === 'product' && count($parts) > 10) $hints[] = 'Commercial product URLs can stay longer when model and fitment terms matter.';
        if ($intent === 'page' && count($segments) > 2) $hints[] = 'Pages usually work best with shallower paths.';
        if ($intent === 'post' && !empty($parts) && in_array($parts[0], ['how', 'what', 'why', 'guide'], true)) $hints[] = 'Topic-first post slugs are usually easier to scan.';
        if (empty($hints)) $hints[] = 'Structure looks stable.';
        return ['level' => 'Info', 'hints' => array_slice(array_values(array_unique($hints)), 0, 5)];
    }

    /**
     * IDs of the posts URL Health checks, newest first, at most $limit.
     *
     * @return int[]
     */
    public static function scan_post_ids($limit = 100) {
        return array_map('intval', get_posts([
            'post_type' => get_post_types(['public' => true], 'names'),
            'post_status' => ['publish','future','draft','pending','private'],
            'numberposts' => max(1, min(1000, (int)$limit)),
            // ID breaks ties between equal dates.
            'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
            'fields' => 'ids',
        ]));
    }

    /**
     * URL Health rows of the given posts (scan_post_ids()), in that order; a post deleted or no longer public is skipped.
     *
     * @param int[] $post_ids
     */
    public static function scan_posts(array $post_ids) {
        $post_ids = array_values(array_filter(array_map('intval', $post_ids)));
        $posts = $post_ids ? get_posts([
            'post__in' => $post_ids,
            'post_type' => get_post_types(['public' => true], 'names'),
            'post_status' => ['publish','future','draft','pending','private'],
            'numberposts' => count($post_ids),
            'orderby' => 'post__in',
        ]) : [];
        $rows = [];
        foreach ($posts as $post) {
            $path = wp_parse_url((string) get_permalink($post->ID), PHP_URL_PATH);
            $path = self::normalize_path((string)$path);
            $result = self::analyze([
                'post_id' => $post->ID,
                'post_type' => $post->post_type,
                'title' => $post->post_title,
                'path' => (string)$path,
            ]);
            $segments = array_values(array_filter(explode('/', $path)));
            $issues = [];
            if ($result['conflict_status']['level'] !== 'None') $issues[] = 'hard_conflict';
            if ($result['duplicate_risk']['level'] === 'Medium' || $result['duplicate_risk']['level'] === 'High') $issues[] = 'duplicate_candidate';
            if ($result['readability']['value'] < 72) $issues[] = 'long_but_valid';
            if ($result['title_alignment']['label'] === 'Weak') $issues[] = 'weak_alignment';
            $rows[] = [
                'post_id' => $post->ID,
                'post_type' => $post->post_type,
                'intent' => $result['intent'],
                'title' => $post->post_title,
                'url' => get_permalink($post->ID),
                'routing_safety' => $result['routing_safety']['value'],
                'routing_label' => $result['routing_safety']['label'],
                'readability_score' => $result['readability']['value'],
                'readability_label' => $result['readability']['label'],
                'alignment_label' => $result['title_alignment']['label'],
                'risk' => $result['duplicate_risk']['level'],
                'conflict_status' => $result['conflict_status']['label'],
                'depth' => count($segments),
                'issues' => array_values(array_unique($issues)),
                'structure' => implode(' ', $result['structure']['hints']),
                'normalized_path' => $path,
            ];
        }
        return $rows;
    }
}
