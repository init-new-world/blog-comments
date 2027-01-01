<?php
/**
 * Plugin Name: Sakurairo Render Accelerator
 * Plugin URI: https://github.com/init-new-world/blog-comments
 * Description: Accelerates KaTeX, Prism, and Mermaid rendering on blog.finalize.ink by preloading WP Githuber MD's hashed chunks/CSS in parallel in <head> and loading Google Fonts asynchronously.
 * Version: 1.0.0
 * Author: init-new-world
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

const SAKURAIRO_ACCEL_OPTION_PRELOAD = 'sakurairo_accel_preload_githuber';
const SAKURAIRO_ACCEL_OPTION_FONTS = 'sakurairo_accel_google_fonts';
const SAKURAIRO_ACCEL_VALID_FONT_MODES = ['async_loli', 'async_only', 'keep'];
const SAKURAIRO_ACCEL_MAX_LANG_CHUNKS = 8;

/**
 * Sanitize boolean checkbox option to 0 or 1.
 *
 * @param mixed $raw Raw option value.
 * @return int 0 or 1.
 */
function sakurairo_accel_sanitize_bool($raw): int {
    return !empty($raw) ? 1 : 0;
}

/**
 * Sanitize Google Fonts loading mode strictly to allowed enum values.
 *
 * @param mixed $raw Raw option value.
 * @return string One of 'async_loli', 'async_only', 'keep'.
 */
function sakurairo_accel_sanitize_font_mode($raw): string {
    $value = is_string($raw) ? trim($raw) : '';
    if (in_array($value, SAKURAIRO_ACCEL_VALID_FONT_MODES, true)) {
        return $value;
    }
    return 'async_loli';
}

/**
 * Get Google Fonts acceleration mode.
 */
function sakurairo_accel_get_font_mode(): string {
    return sakurairo_accel_sanitize_font_mode(get_option(SAKURAIRO_ACCEL_OPTION_FONTS, 'async_loli'));
}

/**
 * Normalize common fenced-code language aliases to Prism component names.
 */
function sakurairo_accel_normalize_lang(string $lang): string {
    $lower = strtolower(trim($lang));
    $aliases = [
        'js' => 'javascript',
        'mjs' => 'javascript',
        'cjs' => 'javascript',
        'ts' => 'typescript',
        'py' => 'python',
        'sh' => 'bash',
        'shell' => 'bash',
        'zsh' => 'bash',
        'yml' => 'yaml',
        'html' => 'markup',
        'xml' => 'markup',
        'svg' => 'markup',
        'c++' => 'cpp',
        'cc' => 'cpp',
        'cxx' => 'cpp',
        'h' => 'c',
        'hpp' => 'cpp',
        'cs' => 'csharp',
        'md' => 'markdown',
    ];
    return $aliases[$lower] ?? $lower;
}

/**
 * Expand Prism language names with their required base grammars.
 *
 * @param array<int, string> $langs Normalized language names.
 * @return array<int, string>
 */
function sakurairo_accel_expand_prism_deps(array $langs): array {
    $deps_map = [
        'cpp' => ['clike', 'c', 'cpp'],
        'c' => ['clike', 'c'],
        'javascript' => ['clike', 'javascript'],
        'java' => ['clike', 'java'],
        'go' => ['clike', 'go'],
        'rust' => ['clike', 'rust'],
        'csharp' => ['clike', 'csharp'],
        'php' => ['markup-templating', 'clike', 'php'],
        'typescript' => ['clike', 'javascript', 'typescript'],
    ];
    $expanded = [];
    foreach ($langs as $lang) {
        $seq = $deps_map[$lang] ?? [$lang];
        foreach ($seq as $item) {
            if (!in_array($item, $expanded, true)) {
                $expanded[] = $item;
            }
            if (count($expanded) >= SAKURAIRO_ACCEL_MAX_LANG_CHUNKS) {
                return $expanded;
            }
        }
    }
    return $expanded;
}

/**
 * Detect which WP Githuber MD modules are needed for a given post content string.
 *
 * @return array{has_katex: bool, has_mermaid: bool, has_prism: bool, prism_langs: array<int, string>}
 */
function sakurairo_accel_detect_content_features(string $content): array {
    $has_katex = (bool) preg_match('/katex-inline|language-katex|`\$\$|```katex/i', $content);
    $has_mermaid = (bool) preg_match('/language-mermaid|```mermaid/i', $content);

    $non_prism = [
        'katex', 'math', 'mathjax', 'mermaid',
        'flow', 'flowchart', 'seq', 'sequence',
        'text', 'plain', 'none', 'txt',
    ];
    $found_langs = [];

    if (preg_match_all('/\bclass=["\'][^"\']*\blanguage-([a-z0-9_+-]+)/i', $content, $m1)) {
        foreach ($m1[1] as $raw) {
            $norm = sakurairo_accel_normalize_lang($raw);
            if ($norm !== '' && !in_array($norm, $non_prism, true) && !in_array($norm, $found_langs, true)) {
                $found_langs[] = $norm;
            }
        }
    }
    if (preg_match_all('/^[ \t]*```([a-z0-9_+-]+)[ \t]*$/im', $content, $m2)) {
        foreach ($m2[1] as $raw) {
            $norm = sakurairo_accel_normalize_lang($raw);
            if ($norm !== '' && !in_array($norm, $non_prism, true) && !in_array($norm, $found_langs, true)) {
                $found_langs[] = $norm;
            }
        }
    }

    $has_prism = count($found_langs) > 0;
    if (!$has_prism) {
        // Also detect bare <pre> or ```text blocks that still want Prism base/line-numbers CSS.
        $without_special = preg_replace('/```(?:katex|mermaid)\b[\s\S]*?```/i', '', $content) ?? $content;
        $without_special = preg_replace('/<pre\b[^>]*>\s*<code\b[^>]*\blanguage-(?:katex|mermaid|math|mathjax|flow|flowchart|seq|sequence)\b[\s\S]*?<\/pre>/i', '', $without_special) ?? $without_special;
        if (preg_match('/<pre\b|^```/im', $without_special)) {
            $has_prism = true;
        }
    }

    return [
        'has_katex' => $has_katex,
        'has_mermaid' => $has_mermaid,
        'has_prism' => $has_prism,
        'prism_langs' => sakurairo_accel_expand_prism_deps($found_langs),
    ];
}

/**
 * Pick the first file matching a glob pattern and return its path relative to $build_dir.
 */
function sakurairo_accel_pick_rel(string $build_dir, string $pattern, ?string $regex_filter = null): ?string {
    $matches = glob($build_dir . '/' . $pattern);
    if (!is_array($matches) || count($matches) === 0) {
        return null;
    }
    sort($matches);
    foreach ($matches as $full) {
        $base = basename($full);
        if ($regex_filter !== null && !preg_match($regex_filter, $base)) {
            continue;
        }
        return ltrim(substr($full, strlen($build_dir)), '/');
    }
    return null;
}

/**
 * Discover WP Githuber MD's real content-hashed JS chunks and CSS assets under build/.
 *
 * @return array{
 *   entry: ?string,
 *   runtime: ?string,
 *   load_style: ?string,
 *   katex_js: ?string,
 *   diagram_block: ?string,
 *   katex_css: ?string,
 *   mermaid_js: ?string,
 *   prism_js: ?string,
 *   prism_core: ?string,
 *   dependencies: ?string,
 *   components: ?string,
 *   prism_langs: array<string, string>,
 *   prism_themes: array<string, string>,
 *   prism_line_numbers_css: ?string
 * }
 */
function sakurairo_accel_discover_githuber_assets(string $build_dir): array {
    $build_dir = rtrim($build_dir, '/');
    $assets = [
        'entry' => sakurairo_accel_pick_rel($build_dir, 'js/frontend-*.js'),
        'runtime' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/rolldown-runtime-*.js'),
        'load_style' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/load-style-*.js'),
        'katex_js' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/katex-*.js'),
        'diagram_block' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/diagram-block-*.js'),
        'katex_css' => sakurairo_accel_pick_rel($build_dir, 'assets/katex-*.css'),
        'mermaid_js' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/mermaid-*.js'),
        // Match hashed entry like prism-DMq5aWKi.js, excluding prism-core-* and prism-<lang>-*.
        'prism_js' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/prism-*.js', '/^prism-[A-Za-z0-9_-]{8}\.js$/'),
        'prism_core' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/prism-core-*.js'),
        'dependencies' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/dependencies-*.js'),
        'components' => sakurairo_accel_pick_rel($build_dir, 'js/chunks/components-*.js'),
        'prism_langs' => [],
        'prism_themes' => [],
        'prism_line_numbers_css' => sakurairo_accel_pick_rel($build_dir, 'assets/prism-line-numbers.min-*.css'),
    ];

    $lang_files = glob($build_dir . '/js/chunks/prism-*.js');
    if (is_array($lang_files)) {
        foreach ($lang_files as $full) {
            $base = basename($full);
            if ($assets['prism_js'] !== null && basename($assets['prism_js']) === $base) {
                continue;
            }
            if (preg_match('/^prism-([a-z0-9-]+)-[A-Za-z0-9_-]{8}\.js$/', $base, $m)) {
                $lang = $m[1];
                if ($lang !== 'core') {
                    $assets['prism_langs'][$lang] = 'js/chunks/' . $base;
                }
            }
        }
    }

    $default_theme = sakurairo_accel_pick_rel($build_dir, 'assets/prism.min-*.css');
    if ($default_theme !== null) {
        $assets['prism_themes']['default'] = $default_theme;
    }
    $theme_files = glob($build_dir . '/assets/prism-*.min-*.css');
    if (is_array($theme_files)) {
        foreach ($theme_files as $full) {
            $base = basename($full);
            if (preg_match('/^prism-([a-z0-9-]+)\.min-[A-Za-z0-9_-]+\.css$/', $base, $m)) {
                if ($m[1] !== 'line-numbers') {
                    $assets['prism_themes'][$m[1]] = 'assets/' . $base;
                }
            }
        }
    }

    return $assets;
}

/**
 * Retrieve cached WP Githuber MD asset manifest, automatically invalidated on build/js mtime changes.
 *
 * @return array<string, mixed>|null
 */
function sakurairo_accel_get_cached_assets(): ?array {
    $build_dir = WP_PLUGIN_DIR . '/wp-githuber-md/build';
    $js_dir = $build_dir . '/js';
    if (!is_dir($js_dir)) {
        return null;
    }
    $mtime = (int) @filemtime($js_dir);
    $key = 'sakurairo_accel_gmd_' . $mtime;
    $cached = get_transient($key);
    if (is_array($cached)) {
        return $cached;
    }
    $assets = sakurairo_accel_discover_githuber_assets($build_dir);
    set_transient($key, $assets, HOUR_IN_SECONDS);
    return $assets;
}

/**
 * Build the exact list of JS modulepreload and CSS stylesheet relative paths for a post.
 *
 * @param array{has_katex: bool, has_mermaid: bool, has_prism: bool, prism_langs: array<int, string>} $features
 * @param array<string, mixed> $assets
 * @param array<string, mixed> $gmd_modules
 * @return array{js: array<int, string>, css: array<int, string>}
 */
function sakurairo_accel_collect_preload_urls(array $features, array $assets, array $gmd_modules): array {
    if (!$features['has_katex'] && !$features['has_mermaid'] && !$features['has_prism']) {
        return ['js' => [], 'css' => []];
    }

    $js = [];
    $css = [];
    $add_js = static function (?string $rel) use (&$js): void {
        if ($rel !== null && $rel !== '' && !in_array($rel, $js, true)) {
            $js[] = $rel;
        }
    };
    $add_css = static function (?string $rel) use (&$css): void {
        if ($rel !== null && $rel !== '' && !in_array($rel, $css, true)) {
            $css[] = $rel;
        }
    };

    $add_js(is_string($assets['entry'] ?? null) ? $assets['entry'] : null);
    $add_js(is_string($assets['runtime'] ?? null) ? $assets['runtime'] : null);
    $add_js(is_string($assets['load_style'] ?? null) ? $assets['load_style'] : null);

    if ($features['has_katex']) {
        $add_js(is_string($assets['diagram_block'] ?? null) ? $assets['diagram_block'] : null);
        $add_js(is_string($assets['katex_js'] ?? null) ? $assets['katex_js'] : null);
        $add_css(is_string($assets['katex_css'] ?? null) ? $assets['katex_css'] : null);
    }

    if ($features['has_mermaid']) {
        $add_js(is_string($assets['diagram_block'] ?? null) ? $assets['diagram_block'] : null);
        $add_js(is_string($assets['mermaid_js'] ?? null) ? $assets['mermaid_js'] : null);
    }

    if ($features['has_prism']) {
        $add_js(is_string($assets['prism_js'] ?? null) ? $assets['prism_js'] : null);
        $add_js(is_string($assets['prism_core'] ?? null) ? $assets['prism_core'] : null);
        $add_js(is_string($assets['dependencies'] ?? null) ? $assets['dependencies'] : null);
        $add_js(is_string($assets['components'] ?? null) ? $assets['components'] : null);

        $lang_map = is_array($assets['prism_langs'] ?? null) ? $assets['prism_langs'] : [];
        foreach ($features['prism_langs'] as $lang) {
            if (isset($lang_map[$lang]) && is_string($lang_map[$lang])) {
                $add_js($lang_map[$lang]);
            }
        }

        $theme_map = is_array($assets['prism_themes'] ?? null) ? $assets['prism_themes'] : [];
        $active_theme = is_string($gmd_modules['prism_theme'] ?? null) ? $gmd_modules['prism_theme'] : 'default';
        $theme_css = $theme_map[$active_theme] ?? ($theme_map['default'] ?? null);
        $add_css(is_string($theme_css) ? $theme_css : null);

        $line_numbers = ($gmd_modules['prism_line_number'] ?? 'no') === 'yes';
        if ($line_numbers) {
            $add_css(is_string($assets['prism_line_numbers_css'] ?? null) ? $assets['prism_line_numbers_css'] : null);
        }
    }

    return ['js' => $js, 'css' => $css];
}

/**
 * Output upfront <link rel="modulepreload"> and <link rel="stylesheet"> hints in <head>.
 */
function sakurairo_accel_output_preloads(): void {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
        return;
    }
    if (!get_option(SAKURAIRO_ACCEL_OPTION_PRELOAD, 1)) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!is_object($post) || !isset($post->post_content) || !is_string($post->post_content)) {
        return;
    }
    $features = sakurairo_accel_detect_content_features($post->post_content);
    if (!$features['has_katex'] && !$features['has_mermaid'] && !$features['has_prism']) {
        return;
    }
    $assets = sakurairo_accel_get_cached_assets();
    if ($assets === null) {
        return;
    }
    $gmd_modules = get_option('githuber_modules', []);
    if (!is_array($gmd_modules)) {
        $gmd_modules = [];
    }
    $urls = sakurairo_accel_collect_preload_urls($features, $assets, $gmd_modules);
    if (count($urls['js']) === 0 && count($urls['css']) === 0) {
        return;
    }
    $base_url = rtrim(plugins_url('wp-githuber-md/build'), '/') . '/';
    echo "\n<!-- Sakurairo Render Accelerator: WP Githuber MD parallel preload -->\n";
    foreach ($urls['css'] as $rel) {
        printf('<link rel="stylesheet" href="%s" />' . "\n", esc_url($base_url . $rel));
    }
    foreach ($urls['js'] as $rel) {
        printf('<link rel="modulepreload" href="%s" crossorigin />' . "\n", esc_url($base_url . $rel));
    }
}

add_action('wp_head', 'sakurairo_accel_output_preloads', 2);

/**
 * Rewrite Google Fonts <link> tags strictly inside <head> to be non-blocking (and optionally mirrored).
 */
function sakurairo_accel_rewrite_google_fonts_html(string $html, string $mode): string {
    if ($mode === 'keep' || stripos($html, 'fonts.googleapis.com') === false) {
        return $html;
    }
    $head_end = stripos($html, '</head>');
    if ($head_end === false) {
        return $html;
    }
    $head = substr($html, 0, $head_end);
    $rest = substr($html, $head_end);

    if ($mode === 'async_loli') {
        $head = preg_replace_callback(
            '/<link\b[^>]*fonts\.googleapis\.com[^>]*>/i',
            static function (array $m): string {
                return str_ireplace('https://fonts.googleapis.com', 'https://fonts.loli.net', $m[0]);
            },
            $head
        ) ?? $head;
    }

    $head = preg_replace_callback(
        '/<link\b[^>]*href=["\'](https:\/\/fonts\.(?:googleapis\.com|loli\.net)\/css[^"\']*)["\'][^>]*>/i',
        static function (array $m): string {
            $tag = $m[0];
            $href = $m[1];
            if (!preg_match('/\brel=["\']stylesheet["\']/i', $tag)) {
                return $tag;
            }
            if (stripos($tag, 'onload=') !== false) {
                return $tag;
            }
            $async_tag = preg_replace('/\s+media=["\'][^"\']*["\']/i', '', $tag) ?? $tag;
            $async_tag = preg_replace(
                '/(\s*\/?>)$/',
                ' media="print" onload="this.onload=null;this.media=\'all\'"$1',
                $async_tag,
                1
            ) ?? $async_tag;
            return $async_tag . '<noscript><link rel="stylesheet" href="' . $href . '"></noscript>';
        },
        $head
    ) ?? $head;

    return $head . $rest;
}

/**
 * Start output buffer for non-blocking Google Fonts on frontend HTML requests.
 */
function sakurairo_accel_start_font_buffer(): void {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax() || is_feed()) {
        return;
    }
    $mode = sakurairo_accel_get_font_mode();
    if ($mode === 'keep') {
        return;
    }
    ob_start(static function (string $buffer) use ($mode): string {
        return sakurairo_accel_rewrite_google_fonts_html($buffer, $mode);
    });
}

add_action('template_redirect', 'sakurairo_accel_start_font_buffer', 1);

/* -------------------------------------------------------------------------
 * Admin Settings Page (Settings -> 渲染加速)
 * ------------------------------------------------------------------------- */

add_action('admin_init', static function (): void {
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_PRELOAD,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_bool',
            'default' => 1,
        ]
    );
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_FONTS,
        [
            'type' => 'string',
            'sanitize_callback' => 'sakurairo_accel_sanitize_font_mode',
            'default' => 'async_loli',
        ]
    );

    add_settings_section(
        'sakurairo_accel_main',
        '公式、代码与字体加载优化',
        static function (): void {
            echo '<p>无需修改 WP Githuber MD 或主题源码，自动将串行加载瀑布流改为 &lt;head&gt; 并行预加载，并解除外部字体对脚本启动的阻塞。</p>';
        },
        'sakurairo-render-accelerator'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_PRELOAD,
        '并行预加载 KaTeX / Prism / Mermaid',
        static function (): void {
            $enabled = (int) get_option(SAKURAIRO_ACCEL_OPTION_PRELOAD, 1);
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s /> 开启按需并行预加载（推荐）</label><p class="description">自动识别当前文章是否含公式、代码块或图表，并动态扫描 WP Githuber MD 的哈希文件名提前在 &lt;head&gt; 预加载。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_PRELOAD),
                checked($enabled, 1, false)
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_main'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_FONTS,
        'Google Fonts 加载策略',
        static function (): void {
            $mode = sakurairo_accel_get_font_mode();
            $choices = [
                'async_loli' => [
                    'title' => '替换为 fonts.loli.net 镜像并异步加载（推荐）',
                    'desc' => '兼顾国内访问速度与零阻塞，不再拖慢 KaTeX/Prism 启动。',
                ],
                'async_only' => [
                    'title' => '保留 fonts.googleapis.com，仅改为异步非阻塞加载',
                    'desc' => '适合海外为主的访客，避免阻塞脚本执行。',
                ],
                'keep' => [
                    'title' => '保持主题默认（不修改）',
                    'desc' => '不改写任何字体链接。',
                ],
            ];
            echo '<fieldset>';
            foreach ($choices as $value => $meta) {
                printf(
                    '<label style="display:block;margin-bottom:10px;"><input type="radio" name="%s" value="%s" %s /> <strong>%s</strong><br /><span class="description" style="margin-left:24px;display:inline-block;">%s</span></label>',
                    esc_attr(SAKURAIRO_ACCEL_OPTION_FONTS),
                    esc_attr($value),
                    checked($mode, $value, false),
                    esc_html($meta['title']),
                    esc_html($meta['desc'])
                );
            }
            echo '</fieldset>';
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_main'
    );
});

add_action('admin_menu', static function (): void {
    add_options_page(
        '渲染加速设置',
        '渲染加速',
        'manage_options',
        'sakurairo-render-accelerator',
        static function (): void {
            if (!current_user_can('manage_options')) {
                return;
            }
            echo '<div class="wrap">';
            echo '<h1>渲染加速设置</h1>';
            echo '<form method="post" action="options.php">';
            settings_fields('sakurairo_accel_settings');
            do_settings_sections('sakurairo-render-accelerator');
            submit_button('保存设置');
            echo '</form>';
            echo '</div>';
        }
    );
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    $url = admin_url('options-general.php?page=sakurairo-render-accelerator');
    array_unshift($links, '<a href="' . esc_url($url) . '">设置</a>');
    return $links;
});
