<?php
if (!defined('ABSPATH')) exit;

class Linkix_Analytics_Source_Classifier {
    public static function classify($referrer) {
        $host = wp_parse_url((string) $referrer, PHP_URL_HOST);
        $host = strtolower((string) $host);
        if ($host === '') return 'direct';
        $host = preg_replace('/^www\./', '', $host);
        if (preg_match('/(google\.|bing\.|yahoo\.|duckduckgo\.)/', $host)) return 'search';
        if (preg_match('/(facebook\.com|instagram\.com|t\.co|twitter\.com|linkedin\.com|pinterest\.com|youtube\.com|reddit\.com)/', $host)) return 'social';
        if (preg_match('/(mail\.|outlook\.|gmail\.|protection\.outlook\.)/', $host)) return 'email';
        return 'referral';
    }
}
