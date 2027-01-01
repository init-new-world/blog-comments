<?php
/**
 * Plugin Name: Sakurairo Giscus Comments
 * Plugin URI: https://github.com/init-new-world/blog-comments
 * Description: Switchable comment system (Giscus GitHub Discussions / Native WordPress / Off) for blog.finalize.ink, with server-side native comment blocking and automatic Sakurairo light/dark theme sync.
 * Version: 1.1.0
 * Author: init-new-world
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

const SAKURAIRO_GISCUS_OPTION_MODE = 'sakurairo_giscus_mode';
const SAKURAIRO_GISCUS_OPTION_PAGES = 'sakurairo_giscus_enable_pages';
const SAKURAIRO_GISCUS_VALID_MODES = ['giscus', 'native', 'off'];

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
 * Sanitize checkbox option to 0 or 1.
 *
 * @param mixed $raw Raw option value.
 * @return int 0 or 1.
 */
function sakurairo_giscus_sanitize_bool($raw): int {
    return !empty($raw) ? 1 : 0;
}

/**
 * Get the active comment mode.
 */
function sakurairo_giscus_get_mode(): string {
    return sakurairo_giscus_sanitize_mode(get_option(SAKURAIRO_GISCUS_OPTION_MODE, 'giscus'));
}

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
 * Determine whether the current singular request should render Giscus.
 */
function sakurairo_giscus_should_render_giscus(): bool {
    if (is_singular('post')) {
        return true;
    }
    if (is_page() && (bool) get_option(SAKURAIRO_GISCUS_OPTION_PAGES, 0)) {
        return true;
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
    // Giscus mode: force frontend comments_open() true on target views so Sakurairo always invokes comments_template().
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
        SAKURAIRO_GISCUS_OPTION_PAGES,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_giscus_sanitize_bool',
            'default' => 0,
        ]
    );

    add_settings_section(
        'sakurairo_giscus_main',
        '评论系统模式',
        static function (): void {
            echo '<p>在这里随时切换博客的评论系统，无需修改 CSS 或主题文件。后台左侧「评论」菜单始终保留，方便查阅历史原生评论。</p>';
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
        SAKURAIRO_GISCUS_OPTION_PAGES,
        '独立页面',
        static function (): void {
            $enabled = (int) get_option(SAKURAIRO_GISCUS_OPTION_PAGES, 0);
            $checked = checked($enabled, 1, false);
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s /> 也在独立页面（Page）启用 Giscus（仅在 Giscus 模式下生效）</label>',
                esc_attr(SAKURAIRO_GISCUS_OPTION_PAGES),
                $checked
            );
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
