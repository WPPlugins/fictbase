<?php

define('ABSPATH', '/tmp/');

// When running via the backend's vendor/bin/phpunit, Laravel's helpers.php is
// auto-loaded, so its __() calls app('translator'). Bind a no-op translator so
// WP plugin tests that hit __() don't blow up.
use Illuminate\Container\Container;

$container = Container::getInstance();
$container->bind('translator', fn() => new class {
    public function get($key, $replace = [], $locale = null, $fallback = true): string { return (string) $key; }
    public function trans($key, $replace = [], $locale = null): string { return (string) $key; }
    public function choice($key, $number, $replace = [], $locale = null): string { return (string) $key; }
    public function getLocale(): string { return 'en'; }
    public function setLocale(string $locale): void {}
    public function has($key): bool { return false; }
    public function addLines(array $lines, string $locale, string $namespace = '*'): void {}
    public function addNamespace(string $namespace, string $hint): void {}
    public function addJsonPath(string $path): void {}
});

// Minimal WordPress function stubs for unit testing pure plugin logic.

if (!function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = [])
    {
        if (is_string($args)) {
            parse_str($args, $args);
        }
        return array_merge($defaults, (array) $args);
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false)
    {
        return $GLOBALS['_wp_options'][$option] ?? $default;
    }
}

if (!function_exists('update_option')) {
    function update_option($option, $value)
    {
        $GLOBALS['_wp_options'][$option] = $value;
        return true;
    }
}

if (!function_exists('delete_option')) {
    function delete_option($option)
    {
        unset($GLOBALS['_wp_options'][$option]);
        return true;
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($string, $remove_breaks = false)
    {
        $string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $string);
        $string = strip_tags($string);
        if ($remove_breaks) {
            $string = preg_replace('/[\r\n\t ]+/', ' ', $string);
        }
        return trim($string);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str)
    {
        return trim(strip_tags($str));
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str)
    {
        return trim($str);
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title($title)
    {
        return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post($content)
    {
        return $content;
    }
}

if (!function_exists('current_time')) {
    function current_time($_type = 'mysql')
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('home_url')) {
    function home_url($path = '')
    {
        return 'http://localhost' . $path;
    }
}

if (!function_exists('absint')) {
    function absint($value)
    {
        return abs((int) $value);
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default')
    {
        return $text;
    }
}

if (!function_exists('esc_url_raw')) {
    function esc_url_raw($url)
    {
        return $url;
    }
}

// Load plugin classes under test.
require_once __DIR__ . '/../includes/class-license.php';
require_once __DIR__ . '/../includes/class-chapter.php';
