<?php
if (!defined('ABSPATH')) exit;
class Linkix_Shortlinks_Generator {
    public static function reserved() {        $settings = get_option('linkix_settings', ['prefix' => 's']);
        $prefix = sanitize_title($settings['prefix'] ?? 's') ?: 's';
        $reserved = ['admin','wp-admin','login','register','api','feed','category','tag','product','shop','cart','checkout','my-account', strtolower($prefix)];
        return array_unique($reserved);
    }

    public static function generate_unique_slug($length=5) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $max = strlen($chars)-1;
        do {
            $slug = '';
            for ($i=0; $i<$length; $i++) {
                $slug .= $chars[random_int(0, $max)];
            }
            $exists = Linkix_Shortlinks_Repository::get_by_slug($slug);
        } while ($exists || in_array(strtolower($slug), self::reserved(), true));
        return $slug;
    }
}
