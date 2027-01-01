<?php
/**
 * Plugin Name: Sakurairo Giscus Comments
 * Plugin URI: https://github.com/init-new-world/blog-comments
 * Description: Replaces WordPress comments with Giscus (GitHub Discussions) for blog.finalize.ink, with automatic Sakurairo light/dark theme sync.
 * Version: 1.0.0
 * Author: init-new-world
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('comments_template', static function (string $template): string {
    if (is_singular() && comments_open()) {
        $giscus_template = plugin_dir_path(__FILE__) . 'giscus-template.php';
        if (file_exists($giscus_template)) {
            return $giscus_template;
        }
    }
    return $template;
}, 99);
