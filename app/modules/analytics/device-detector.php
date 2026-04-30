<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Device_Detector {
    public static function detect($user_agent) {
        $ua = strtolower((string) $user_agent);
        if ($ua === '') return 'unknown';
        if (preg_match('/bot|crawl|spider|slurp|facebookexternalhit|mediapartners/', $ua)) return 'bot';
        if (preg_match('/tablet|ipad|playbook|silk/', $ua)) return 'tablet';
        if (preg_match('/mobile|iphone|android.+mobile|windows phone/', $ua)) return 'mobile';
        return 'desktop';
    }
}
