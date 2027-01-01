<?php
/**
 * Plugin Name: Sakurairo Giscus Comments
 * Plugin URI: https://github.com/init-new-world/blog-comments
 * Description: Switchable comment system (Giscus GitHub Discussions / Native WordPress / Off) for blog.finalize.ink, with per-page control, custom Sakurairo frosted-glass themes, server-side native comment blocking, and automatic light/dark sync.
 * Version: 1.2.3
 * Author: init-new-world
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

const SAKURAIRO_GISCUS_VERSION = '1.2.3';
const SAKURAIRO_GISCUS_OPTION_MODE = 'sakurairo_giscus_mode';
const SAKURAIRO_GISCUS_OPTION_PAGES_LEGACY = 'sakurairo_giscus_enable_pages';
const SAKURAIRO_GISCUS_OPTION_PAGES_MODE = 'sakurairo_giscus_pages_mode';
const SAKURAIRO_GISCUS_OPTION_THEME_STYLE = 'sakurairo_giscus_theme_style';
const SAKURAIRO_GISCUS_VALID_MODES = ['giscus', 'native', 'off'];
const SAKURAIRO_GISCUS_VALID_PAGES_MODES = ['per_page', 'all', 'none'];
const SAKURAIRO_GISCUS_VALID_THEME_STYLES = ['sakurairo', 'github'];

/**
 * Sanitize comment mode strictly to the allowed enum values.
 *
 * @param mixed $raw Raw option value.
 * @return string One of 'giscus', 'native', 'off'.
 */
function sakurairo_giscus_sanitize_mode($raw): string {
    $value = is_string($raw) ? trim($raw) : '';
    if (in_array($value, SAKURAIRO_GISCUS_VALID_MODES, true)) {
        return $value;
    }
    return 'giscus';
}

/**
 * Sanitize standalone Page comment policy strictly to the allowed enum values.
 *
 * @param mixed $raw Raw option value.
 * @return string One of 'per_page', 'all', 'none'.
 */
function sakurairo_giscus_sanitize_pages_mode($raw): string {
    $value = is_string($raw) ? trim($raw) : '';
    if (in_array($value, SAKURAIRO_GISCUS_VALID_PAGES_MODES, true)) {
        return $value;
    }
    return 'per_page';
}

/**
 * Sanitize theme style strictly to allowed enum values.
 *
 * @param mixed $raw Raw option value.
 * @return string One of 'sakurairo', 'github'.
 */
function sakurairo_giscus_sanitize_theme_style($raw): string {
    $value = is_string($raw) ? trim($raw) : '';
    if (in_array($value, SAKURAIRO_GISCUS_VALID_THEME_STYLES, true)) {
        return $value;
    }
    return 'sakurairo';
}

/**
 * Get the active comment mode.
 */
function sakurairo_giscus_get_mode(): string {
    return sakurairo_giscus_sanitize_mode(get_option(SAKURAIRO_GISCUS_OPTION_MODE, 'giscus'));
}

/**
 * Get the active standalone Page comment policy, migrating smoothly from legacy boolean option.
 */
function sakurairo_giscus_get_pages_mode(): string {
    $raw = get_option(SAKURAIRO_GISCUS_OPTION_PAGES_MODE, false);
    if ($raw !== false) {
        return sakurairo_giscus_sanitize_pages_mode($raw);
    }
    $legacy = (int) get_option(SAKURAIRO_GISCUS_OPTION_PAGES_LEGACY, 0);
    return $legacy === 1 ? 'all' : 'per_page';
}

/**
 * Get the active Giscus iframe theme style.
 */
function sakurairo_giscus_get_theme_style(): string {
    return sakurairo_giscus_sanitize_theme_style(get_option(SAKURAIRO_GISCUS_OPTION_THEME_STYLE, 'sakurairo'));
}

/**
 * Return the Giscus theme identifier or CORS-enabled custom CSS URL for a light/dark variant.
 */
function sakurairo_giscus_get_theme_url(string $variant): string {
    $normalized = $variant === 'dark' ? 'dark' : 'light';
    if (sakurairo_giscus_get_theme_style() === 'github') {
        return $normalized;
    }
    return add_query_arg(
        [
            'sakurairo_giscus_css' => $normalized,
            'v' => SAKURAIRO_GISCUS_VERSION,
        ],
        home_url('/')
    );
}

/**
 * Normalize a post/page title (or fallback path) into a clean, readable Giscus discussion term.
 */
function sakurairo_giscus_normalize_term(string $raw_title, string $fallback_path = '', int $post_id = 0): string {
    $clean = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($raw_title) : strip_tags($raw_title);
    $clean = html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? trim($clean);
    if ($clean !== '') {
        $sliced = function_exists('mb_substr') ? mb_substr($clean, 0, 250, 'UTF-8') : substr($clean, 0, 250);
        return rtrim($sliced);
    }

    $path = trim(rawurldecode($fallback_path), '/');
    $path = preg_replace('/\s+/u', ' ', $path) ?? $path;
    if ($path !== '') {
        $sliced = function_exists('mb_substr') ? mb_substr($path, 0, 250, 'UTF-8') : substr($path, 0, 250);
        return rtrim($sliced);
    }

    return $post_id > 0 ? 'post-' . $post_id : 'home';
}

/**
 * Resolve (and freeze in `_sgc_term` post meta) the Giscus discussion term for a WordPress post/page.
 * Freezing ensures later title edits do not silently orphan existing comment threads;
 * duplicate titles are disambiguated with ` #<post_id>`.
 */
function sakurairo_giscus_get_discussion_term(?int $post_id = null): string {
    $id = $post_id !== null ? $post_id : (int) get_queried_object_id();
    if ($id === 0 && function_exists('get_the_ID')) {
        $id = (int) get_the_ID();
    }

    if ($id > 0 && function_exists('get_post_meta')) {
        $frozen = (string) get_post_meta($id, '_sgc_term', true);
        if ($frozen !== '') {
            return $frozen;
        }
    }

    $raw_title = ($id > 0 && function_exists('get_post_field'))
        ? (string) get_post_field('post_title', $id, 'raw')
        : '';

    $fallback_path = ($id > 0 && function_exists('get_permalink'))
        ? (string) parse_url((string) get_permalink($id), PHP_URL_PATH)
        : '';

    $term = sakurairo_giscus_normalize_term($raw_title, $fallback_path, $id);

    if ($id > 0 && $raw_title !== '') {
        if (function_exists('get_posts')) {
            $dups = get_posts([
                'post_type' => ['post', 'page'],
                'post_status' => 'any',
                'title' => $raw_title,
                'fields' => 'ids',
                'post__not_in' => [$id],
                'posts_per_page' => 1,
                'no_found_rows' => true,
            ]);
            if (is_array($dups) && count($dups) > 0) {
                $term .= ' #' . $id;
            }
        }
        if (function_exists('add_post_meta')) {
            add_post_meta($id, '_sgc_term', $term, true);
        }
    }

    return $term;
}

/**
 * Serve custom Giscus CSS files with CORS headers so giscus.app iframe can load them cleanly.
 */
function sakurairo_giscus_maybe_serve_theme_css(): void {
    if (!isset($_GET['sakurairo_giscus_css'])) {
        return;
    }
    $variant = $_GET['sakurairo_giscus_css'];
    if (!is_string($variant) || !in_array($variant, ['light', 'dark'], true)) {
        status_header(404);
        exit;
    }
    $file = plugin_dir_path(__FILE__) . 'themes/sakurairo-' . $variant . '.css';
    if (!file_exists($file)) {
        status_header(404);
        exit;
    }
    header('Content-Type: text/css; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=86400');
    header('Vary: Origin');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

add_action('init', 'sakurairo_giscus_maybe_serve_theme_css', 1);

/**
 * Check whether this is a frontend (non-admin, non-REST, non-AJAX) request.
 */
function sakurairo_giscus_is_frontend_request(): bool {
    if (is_admin()) {
        return false;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return false;
    }
    if (wp_doing_ajax()) {
        return false;
    }
    return true;
}

/**
 * Read raw post comment_status directly without invoking comments_open() recursively.
 */
function sakurairo_giscus_current_page_allows_comments(): bool {
    $page_id = get_queried_object_id();
    if (!$page_id) {
        return false;
    }
    return get_post_field('comment_status', $page_id) === 'open';
}

/**
 * Determine whether the current singular request should render Giscus.
 */
function sakurairo_giscus_should_render_giscus(): bool {
    if (is_singular('post')) {
        return true;
    }
    if (is_page()) {
        $pages_mode = sakurairo_giscus_get_pages_mode();
        if ($pages_mode === 'all') {
            return true;
        }
        if ($pages_mode === 'per_page') {
            return sakurairo_giscus_current_page_allows_comments();
        }
        return false;
    }
    return false;
}

/**
 * Block native comment form submissions via wp-comments-post.php.
 *
 * @param array<string, mixed> $commentdata Comment data.
 * @return array<string, mixed>
 */
function sakurairo_giscus_block_preprocess_comment(array $commentdata): array {
    $mode = sakurairo_giscus_get_mode();
    if ($mode === 'giscus') {
        wp_die(
            '原生评论已关闭，请使用页面底部的 GitHub Discussions (Giscus) 评论区。',
            'Comments Disabled',
            ['response' => 403]
        );
    }
    wp_die('评论功能已关闭。', 'Comments Disabled', ['response' => 403]);
    return $commentdata;
}

/**
 * Block native comment creation via REST API (/wp-json/wp/v2/comments).
 *
 * @param array<string, mixed>|WP_Error $prepared_comment Prepared comment data.
 * @return array<string, mixed>|WP_Error
 */
function sakurairo_giscus_block_rest_comment($prepared_comment) {
    $mode = sakurairo_giscus_get_mode();
    $message = $mode === 'giscus'
        ? 'Native WordPress comments are disabled while Giscus mode is active.'
        : 'Comments are disabled.';
    return new WP_Error('rest_comments_disabled', $message, ['status' => 403]);
}

/**
 * Remove wp.newComment XML-RPC method when native comments are disabled.
 *
 * @param array<string, string> $methods XML-RPC methods map.
 * @return array<string, string>
 */
function sakurairo_giscus_block_xmlrpc_comment(array $methods): array {
    unset($methods['wp.newComment']);
    return $methods;
}

/**
 * Filter comments_open according to active mode.
 */
function sakurairo_giscus_filter_comments_open(bool $open): bool {
    $mode = sakurairo_giscus_get_mode();
    if ($mode === 'native') {
        return $open;
    }
    if ($mode === 'off') {
        return false;
    }
    // Giscus mode: drive frontend comments_open() from plugin policy so Sakurairo calls comments_template() reliably.
    if (sakurairo_giscus_is_frontend_request()) {
        return sakurairo_giscus_should_render_giscus();
    }
    return $open;
}

/**
 * Filter pings_open according to active mode.
 */
function sakurairo_giscus_filter_pings_open(bool $open): bool {
    return sakurairo_giscus_get_mode() === 'native' ? $open : false;
}

/**
 * Swap comments template according to active mode.
 */
function sakurairo_giscus_filter_comments_template(string $template): string {
    $mode = sakurairo_giscus_get_mode();
    if ($mode === 'native') {
        return $template;
    }
    $dir = plugin_dir_path(__FILE__);
    if ($mode === 'off') {
        $empty = $dir . 'empty-template.php';
        return file_exists($empty) ? $empty : $template;
    }
    if (sakurairo_giscus_should_render_giscus()) {
        $giscus = $dir . 'giscus-template.php';
        return file_exists($giscus) ? $giscus : $template;
    }
    if (is_singular()) {
        $empty = $dir . 'empty-template.php';
        return file_exists($empty) ? $empty : $template;
    }
    return $template;
}

/**
 * Dequeue unused comment-reply script when native comments are disabled.
 */
function sakurairo_giscus_dequeue_comment_reply(): void {
    if (sakurairo_giscus_get_mode() === 'native') {
        return;
    }
    wp_dequeue_script('comment-reply');
    wp_deregister_script('comment-reply');
}

/**
 * Register runtime comment hooks based on the current option value.
 */
function sakurairo_giscus_register_runtime_hooks(): void {
    $mode = sakurairo_giscus_get_mode();
    if ($mode === 'native') {
        return;
    }
    add_filter('comments_open', 'sakurairo_giscus_filter_comments_open', 99);
    add_filter('pings_open', 'sakurairo_giscus_filter_pings_open', 99);
    add_filter('comments_template', 'sakurairo_giscus_filter_comments_template', 99);
    add_action('wp_enqueue_scripts', 'sakurairo_giscus_dequeue_comment_reply', 100);
    add_filter('preprocess_comment', 'sakurairo_giscus_block_preprocess_comment', 1);
    add_filter('rest_pre_insert_comment', 'sakurairo_giscus_block_rest_comment', 10);
    add_filter('xmlrpc_methods', 'sakurairo_giscus_block_xmlrpc_comment', 10);
}

sakurairo_giscus_register_runtime_hooks();

/* -------------------------------------------------------------------------
 * Admin Settings Page (Settings -> Giscus 评论)
 * Note: WP Admin "Comments" menu is intentionally left untouched.
 * ------------------------------------------------------------------------- */

add_action('admin_init', static function (): void {
    register_setting(
        'sakurairo_giscus_settings',
        SAKURAIRO_GISCUS_OPTION_MODE,
        [
            'type' => 'string',
            'sanitize_callback' => 'sakurairo_giscus_sanitize_mode',
            'default' => 'giscus',
        ]
    );
    register_setting(
        'sakurairo_giscus_settings',
        SAKURAIRO_GISCUS_OPTION_PAGES_MODE,
        [
            'type' => 'string',
            'sanitize_callback' => 'sakurairo_giscus_sanitize_pages_mode',
            'default' => 'per_page',
        ]
    );
    register_setting(
        'sakurairo_giscus_settings',
        SAKURAIRO_GISCUS_OPTION_THEME_STYLE,
        [
            'type' => 'string',
            'sanitize_callback' => 'sakurairo_giscus_sanitize_theme_style',
            'default' => 'sakurairo',
        ]
    );

    add_settings_section(
        'sakurairo_giscus_main',
        '评论系统模式与外观',
        static function (): void {
            echo '<p>在这里随时切换博客的评论系统、独立页面策略与外观风格，无需修改 CSS 或主题文件。后台左侧「评论」菜单始终保留，方便查阅历史原生评论。</p>';
        },
        'sakurairo-giscus-comments'
    );

    add_settings_field(
        SAKURAIRO_GISCUS_OPTION_MODE,
        '当前模式',
        static function (): void {
            $mode = sakurairo_giscus_get_mode();
            $choices = [
                'giscus' => [
                    'title' => 'Giscus（GitHub Discussions）',
                    'desc' => '文章页替换为 Giscus，同时从服务端彻底拦截 WordPress 原生评论提交与 comment-reply.js（不使用 CSS，保留后台「评论」菜单可随时查阅历史评论）。',
                ],
                'native' => [
                    'title' => 'WordPress 原生评论',
                    'desc' => '完全恢复 Sakurairo / WordPress 原生评论系统，不做任何拦截。',
                ],
                'off' => [
                    'title' => '全部关闭',
                    'desc' => '前后端同时关闭原生评论与 Giscus（不输出任何评论区 HTML）。',
                ],
            ];
            echo '<fieldset>';
            foreach ($choices as $value => $meta) {
                $checked = checked($mode, $value, false);
                printf(
                    '<label style="display:block;margin-bottom:10px;"><input type="radio" name="%s" value="%s" %s /> <strong>%s</strong><br /><span class="description" style="margin-left:24px;display:inline-block;">%s</span></label>',
                    esc_attr(SAKURAIRO_GISCUS_OPTION_MODE),
                    esc_attr($value),
                    $checked,
                    esc_html($meta['title']),
                    esc_html($meta['desc'])
                );
            }
            echo '</fieldset>';
        },
        'sakurairo-giscus-comments',
        'sakurairo_giscus_main'
    );

    add_settings_field(
        SAKURAIRO_GISCUS_OPTION_THEME_STYLE,
        '评论外观风格',
        static function (): void {
            $style = sakurairo_giscus_get_theme_style();
            $choices = [
                'sakurairo' => [
                    'title' => 'Sakurairo 磨砂定制主题（推荐）',
                    'desc' => '透明画布无缝融入毛玻璃卡片，配色与字体对齐博客（深灰/藏蓝 + Noto Sans SC / Fira Code），精修代码块与公式间距，并修复夜间模式 iframe 变暗问题。',
                ],
                'github' => [
                    'title' => 'GitHub 原生默认主题',
                    'desc' => '使用 Giscus 官方 light / dark 主题（保留外层毛玻璃卡片）。',
                ],
            ];
            echo '<fieldset>';
            foreach ($choices as $value => $meta) {
                $checked = checked($style, $value, false);
                printf(
                    '<label style="display:block;margin-bottom:10px;"><input type="radio" name="%s" value="%s" %s /> <strong>%s</strong><br /><span class="description" style="margin-left:24px;display:inline-block;">%s</span></label>',
                    esc_attr(SAKURAIRO_GISCUS_OPTION_THEME_STYLE),
                    esc_attr($value),
                    $checked,
                    esc_html($meta['title']),
                    esc_html($meta['desc'])
                );
            }
            echo '</fieldset>';
        },
        'sakurairo-giscus-comments',
        'sakurairo_giscus_main'
    );

    add_settings_field(
        SAKURAIRO_GISCUS_OPTION_PAGES_MODE,
        '独立页面（Page）评论策略',
        static function (): void {
            $pages_mode = sakurairo_giscus_get_pages_mode();
            $choices = [
                'per_page' => [
                    'title' => '跟随各页面自身的「允许评论」开关（推荐）',
                    'desc' => '在页面编辑页单独控制是否显示 Giscus（如已为「关于」「友情链接」开启，未为「功能测试」开启）。',
                ],
                'all' => [
                    'title' => '全部独立页面均启用 Giscus',
                    'desc' => '忽略各页面自身的「允许评论」状态，所有 Page 统一展示 Giscus。',
                ],
                'none' => [
                    'title' => '独立页面全部不启用 Giscus',
                    'desc' => '仅在文章（Post）页展示 Giscus。',
                ],
            ];
            echo '<fieldset>';
            foreach ($choices as $value => $meta) {
                $checked = checked($pages_mode, $value, false);
                printf(
                    '<label style="display:block;margin-bottom:10px;"><input type="radio" name="%s" value="%s" %s /> <strong>%s</strong><br /><span class="description" style="margin-left:24px;display:inline-block;">%s</span></label>',
                    esc_attr(SAKURAIRO_GISCUS_OPTION_PAGES_MODE),
                    esc_attr($value),
                    $checked,
                    esc_html($meta['title']),
                    esc_html($meta['desc'])
                );
            }
            echo '</fieldset>';
        },
        'sakurairo-giscus-comments',
        'sakurairo_giscus_main'
    );
});

add_action('admin_menu', static function (): void {
    add_options_page(
        'Giscus 评论设置',
        'Giscus 评论',
        'manage_options',
        'sakurairo-giscus-comments',
        static function (): void {
            if (!current_user_can('manage_options')) {
                return;
            }
            echo '<div class="wrap">';
            echo '<h1>Giscus 评论设置</h1>';
            echo '<form method="post" action="options.php">';
            settings_fields('sakurairo_giscus_settings');
            do_settings_sections('sakurairo-giscus-comments');
            submit_button('保存设置');
            echo '</form>';
            echo '</div>';
        }
    );
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    $url = admin_url('options-general.php?page=sakurairo-giscus-comments');
    array_unshift($links, '<a href="' . esc_url($url) . '">设置</a>');
    return $links;
});
