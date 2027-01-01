<?php
/**
 * Plugin Name: Sakurairo Render Accelerator
 * Plugin URI: https://github.com/init-new-world/blog-comments
 * Description: Accelerates KaTeX, Prism, and Mermaid rendering on blog.finalize.ink by preloading WP Githuber MD's hashed chunks/CSS in parallel in <head>, loading Google Fonts asynchronously, automatically appending stat-based MD5 fingerprints (?v=) to local /wp-content/uploads/ media assets, racing direct Unsplash backgrounds against a Cloudflare-cached proxy, and fixing mobile & dark-mode code block styling.
 * Version: 1.3.0
 * Author: init-new-world
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

const SAKURAIRO_ACCEL_OPTION_PRELOAD = 'sakurairo_accel_preload_githuber';
const SAKURAIRO_ACCEL_OPTION_FONTS = 'sakurairo_accel_google_fonts';
const SAKURAIRO_ACCEL_OPTION_MEDIA_HASH = 'sakurairo_accel_media_hash';
const SAKURAIRO_ACCEL_OPTION_CODE_STYLE = 'sakurairo_accel_code_style';
const SAKURAIRO_ACCEL_OPTION_BG_HEDGE_ENABLED = 'sakurairo_accel_bg_hedge_enabled';
const SAKURAIRO_ACCEL_OPTION_BG_HEDGE_MS = 'sakurairo_accel_bg_hedge_ms';
const SAKURAIRO_ACCEL_OPTION_BG_BREAKER_MIN = 'sakurairo_accel_bg_breaker_min';
const SAKURAIRO_ACCEL_OPTION_BG_PROXY_FORMAT = 'sakurairo_accel_bg_proxy_format';
const SAKURAIRO_ACCEL_MEDIA_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'avif', 'gif', 'svg', 'ico', 'woff2', 'woff', 'ttf', 'otf'];
const SAKURAIRO_ACCEL_VALID_FONT_MODES = ['async_loli', 'async_only', 'keep'];
const SAKURAIRO_ACCEL_VALID_PROXY_FORMATS = ['webp', 'avif', 'jpg', 'auto'];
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
 * Sanitize background hedge delay in milliseconds (clamped 100..8000, default 500).
 *
 * @param mixed $raw Raw option value.
 */
function sakurairo_accel_sanitize_hedge_ms($raw): int {
    if (!is_numeric($raw)) {
        return 500;
    }
    $val = (int) round((float) $raw);
    return max(100, min(8000, $val));
}

/**
 * Sanitize background session circuit breaker duration in minutes (clamped 0..1440, default 15).
 *
 * @param mixed $raw Raw option value.
 */
function sakurairo_accel_sanitize_breaker_min($raw): int {
    if (!is_numeric($raw)) {
        return 15;
    }
    $val = (int) round((float) $raw);
    return max(0, min(1440, $val));
}

/**
 * Sanitize proxy image format strictly to allowed enum values.
 *
 * @param mixed $raw Raw option value.
 */
function sakurairo_accel_sanitize_proxy_format($raw): string {
    $value = is_string($raw) ? strtolower(trim($raw)) : '';
    if (in_array($value, SAKURAIRO_ACCEL_VALID_PROXY_FORMATS, true)) {
        return $value;
    }
    return 'webp';
}

/**
 * Get Google Fonts acceleration mode.
 */
function sakurairo_accel_get_font_mode(): string {
    return sakurairo_accel_sanitize_font_mode(get_option(SAKURAIRO_ACCEL_OPTION_FONTS, 'async_loli'));
}

/**
 * Get background-image hedged proxy configuration.
 *
 * @return array{enabled: bool, hedge_ms: int, breaker_min: int, proxy_format: string}
 */
function sakurairo_accel_get_bg_hedge_config(): array {
    return [
        'enabled' => (bool) get_option(SAKURAIRO_ACCEL_OPTION_BG_HEDGE_ENABLED, 1),
        'hedge_ms' => sakurairo_accel_sanitize_hedge_ms(get_option(SAKURAIRO_ACCEL_OPTION_BG_HEDGE_MS, 500)),
        'breaker_min' => sakurairo_accel_sanitize_breaker_min(get_option(SAKURAIRO_ACCEL_OPTION_BG_BREAKER_MIN, 15)),
        'proxy_format' => sakurairo_accel_sanitize_proxy_format(get_option(SAKURAIRO_ACCEL_OPTION_BG_PROXY_FORMAT, 'webp')),
    ];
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
 * Return CSS fixing mobile layout, compact line numbers, COPY button overlap, plain <pre> background,
 * scrollbar styling, and Dark Mode contrast/stripe corruption for WP Githuber MD + Sakurairo.
 */
function sakurairo_accel_get_code_style_css(): string {
    return <<<'CSS'
/* Base & light-mode code blocks (excludes KaTeX/Mermaid/diagram <pre> wrappers) */
.entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) {
    --sra-sb-thumb: #6e7781;
    --sra-sb-track: #eaeef2;
    background: #f6f8fa;
    color: #24292f;
    border: 1px solid rgba(31, 35, 40, 0.10);
    border-radius: 10px;
    margin: 0.9em 0;
    padding: 2.55em 1em 1em 1em;
    font-family: 'Fira Code', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Noto Sans SC', monospace;
    font-size: 14px;
    line-height: 1.55;
    tab-size: 4;
    text-shadow: none;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    -webkit-text-size-adjust: 100%;
    text-size-adjust: 100%;
    color-scheme: light;
    scrollbar-width: thin;
    scrollbar-color: var(--sra-sb-thumb) var(--sra-sb-track);
}

/* Collapse unused top button band on bare <pre> blocks without a language-* class */
.entry-content pre:not(:has(> code[class*="language-"])) {
    padding-top: 1em;
}

/* Keep outer spacing consistent when WP Githuber MD wraps <pre> for the COPY button */
.entry-content div:has(> pre + .copy-button) {
    margin: 0.9em 0;
}
.entry-content div:has(> pre + .copy-button) > pre {
    margin: 0;
}

/* Reset Sakurairo .entry-content code background/padding/radius leakage inside all <pre> blocks */
.entry-content pre code,
.entry-content pre[class*="language-"] code[class*="language-"],
body.dark .entry-content pre code,
body.dark .entry-content pre[class*="language-"] code[class*="language-"] {
    background: transparent;
    padding: 0;
    margin: 0;
    border: 0;
    border-radius: 0;
    text-shadow: none;
    word-break: normal;
    overflow-wrap: normal;
    font-size: inherit;
    line-height: inherit;
}

.entry-content :is(pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) code,
body.dark .entry-content :is(pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) code {
    font-family: inherit;
    color: inherit;
}

/* Remove Prism default translucent white operator/url boxes */
.entry-content pre[class*="language-"] .token.operator,
.entry-content pre[class*="language-"] .token.entity,
.entry-content pre[class*="language-"] .token.url,
.entry-content pre[class*="language-"].language-css .token.string,
.entry-content pre[class*="language-"] .style .token.string {
    background: transparent;
}

/* Desktop line numbers refinement */
.entry-content pre[class*="language-"].line-numbers {
    padding-left: 3.6em;
}
.entry-content pre[class*="language-"].line-numbers .line-numbers-rows {
    left: -3.6em;
    width: 2.9em;
    border-right: 1px solid rgba(31, 35, 40, 0.14);
}
.entry-content pre[class*="language-"].line-numbers .line-numbers-rows > span:before {
    padding-right: 0.65em;
    color: #8c959f;
}

/* Copy button sits cleanly inside the top padding band, never overlapping line 1 */
.entry-content .copy-button {
    top: 8px;
    right: 10px;
    padding: 3px 8px;
    font-size: 11px;
    line-height: 1.4;
    border-radius: 6px;
    background-color: rgba(255, 255, 255, 0.88);
    color: #24292f;
    border: 1px solid rgba(31, 35, 40, 0.14);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
    transition: background-color 0.2s ease, border-color 0.2s ease;
}
.entry-content .copy-button:hover {
    background-color: #ffffff;
    border-color: rgba(31, 35, 40, 0.26);
}
.entry-content .copy-button:before {
    width: 13px;
    height: 13px;
    top: 2px;
    margin-right: 4px;
}

/* Inline code readability (light & dark) */
.entry-content :not(pre) > code:not(.katex-inline):not(.mathjax-inline) {
    font-family: 'Fira Code', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Noto Sans SC', monospace;
    font-size: 0.9em;
    padding: 0.12em 0.38em;
    border-radius: 4px;
    word-break: normal;
    overflow-wrap: anywhere;
}
body.dark .entry-content :not(pre) > code:not(.katex-inline):not(.mathjax-inline) {
    background: rgba(110, 118, 129, 0.32);
    color: #93c5fd;
}

/* Dark mode code blocks & full Prism token palette */
body.dark .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) {
    --sra-sb-thumb: #8b949e;
    --sra-sb-track: #272b36;
    background: #1e2028;
    color: #e6edf3;
    border-color: rgba(255, 255, 255, 0.10);
    color-scheme: dark;
}
body.dark .entry-content pre[class*="language-"] .token.comment,
body.dark .entry-content pre[class*="language-"] .token.prolog,
body.dark .entry-content pre[class*="language-"] .token.doctype,
body.dark .entry-content pre[class*="language-"] .token.cdata {
    color: #8b949e;
}
body.dark .entry-content pre[class*="language-"] .token.punctuation {
    color: #b1bac4;
}
body.dark .entry-content pre[class*="language-"] .token.property,
body.dark .entry-content pre[class*="language-"] .token.tag,
body.dark .entry-content pre[class*="language-"] .token.boolean,
body.dark .entry-content pre[class*="language-"] .token.number,
body.dark .entry-content pre[class*="language-"] .token.constant,
body.dark .entry-content pre[class*="language-"] .token.symbol,
body.dark .entry-content pre[class*="language-"] .token.deleted {
    color: #79c0ff;
}
body.dark .entry-content pre[class*="language-"] .token.selector,
body.dark .entry-content pre[class*="language-"] .token.attr-name,
body.dark .entry-content pre[class*="language-"] .token.string,
body.dark .entry-content pre[class*="language-"] .token.char,
body.dark .entry-content pre[class*="language-"] .token.builtin,
body.dark .entry-content pre[class*="language-"] .token.inserted {
    color: #7ee787;
}
body.dark .entry-content pre[class*="language-"] .token.operator,
body.dark .entry-content pre[class*="language-"] .token.entity,
body.dark .entry-content pre[class*="language-"] .token.url,
body.dark .entry-content pre[class*="language-"] .token.regex,
body.dark .entry-content pre[class*="language-"] .token.important,
body.dark .entry-content pre[class*="language-"] .token.variable {
    color: #ffa657;
    background: transparent;
}
body.dark .entry-content pre[class*="language-"] .token.atrule,
body.dark .entry-content pre[class*="language-"] .token.attr-value,
body.dark .entry-content pre[class*="language-"] .token.keyword {
    color: #ff7b72;
}
body.dark .entry-content pre[class*="language-"] .token.function,
body.dark .entry-content pre[class*="language-"] .token.class-name {
    color: #d2a8ff;
}
body.dark .entry-content pre[class*="language-"].line-numbers .line-numbers-rows {
    border-right-color: rgba(255, 255, 255, 0.14);
}
body.dark .entry-content pre[class*="language-"].line-numbers .line-numbers-rows > span:before {
    color: #6e7681;
}
body.dark .entry-content .copy-button {
    background-color: rgba(255, 255, 255, 0.10);
    color: #d0d7de;
    border-color: rgba(255, 255, 255, 0.16);
}
body.dark .entry-content .copy-button:hover {
    background-color: rgba(255, 255, 255, 0.18);
    border-color: rgba(255, 255, 255, 0.28);
}
body.dark .entry-content .copy-button:before {
    filter: invert(0.85);
}

/* Mobile compact layout: keeps line numbers visible while widening usable code space */
@media (max-width: 640px) {
    .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) {
        font-size: 12.5px;
        line-height: 1.55;
        padding: 2.75em 0.75em 0.9em 0.75em;
        border-radius: 8px;
    }
    .entry-content pre[class*="language-"].line-numbers {
        padding-left: 3.1em;
    }
    .entry-content pre[class*="language-"].line-numbers .line-numbers-rows {
        left: -3.1em;
        width: 2.6em;
    }
    .entry-content pre[class*="language-"].line-numbers .line-numbers-rows > span:before {
        padding-right: 0.45em;
    }
    .entry-content .copy-button {
        top: 7px;
        right: 8px;
        padding: 2px 7px;
        font-size: 10.5px;
    }
    .entry-content :not(pre) > code:not(.katex-inline):not(.mathjax-inline) {
        font-size: 0.875em;
    }
}

/* Legacy WebKit scrollbar fallback (Safari < 26.2 / older Chromium) */
@supports not (scrollbar-color: auto) {
    .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax))) {
        scrollbar-width: auto;
    }
    .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax)))::-webkit-scrollbar {
        height: 6px;
        width: 6px;
    }
    .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax)))::-webkit-scrollbar-thumb {
        background: var(--sra-sb-thumb);
        border-radius: 999px;
    }
    .entry-content :is(pre[class*="language-"], pre:not(:has(> .katex-container, > .mermaid, > .flowchart, > .sequence, > .mathjax, > .language-katex, > .language-mermaid, > .language-flowchart, > .language-flow, > .language-sequence, > .language-seq, > .language-mathjax)))::-webkit-scrollbar-track {
        background: var(--sra-sb-track);
        border-radius: 999px;
    }
}
CSS;
}

/**
 * Output mobile & dark-mode code block style fixes in <head> on singular views.
 */
function sakurairo_accel_output_code_style(): void {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
        return;
    }
    if (!get_option(SAKURAIRO_ACCEL_OPTION_CODE_STYLE, 1)) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    echo "\n<!-- Sakurairo Render Accelerator: mobile & dark-mode code block fixes -->\n";
    echo '<style id="sakurairo-accel-code-style">' . "\n" . sakurairo_accel_get_code_style_css() . "\n</style>\n";
}

add_action('wp_head', 'sakurairo_accel_output_code_style', 99);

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
 * Compute a short deterministic version fingerprint (first 10 hex chars of MD5) for a local uploads file
 * using filesystem metadata (relative path, mtime, ctime, size, inode).
 * Zero file-content reads and zero database writes; ctime/inode catch same-second, same-size overwrites and rename-replaces.
 *
 * @param string $uploads_basedir Absolute filesystem path to wp-content/uploads.
 * @param string $rel_path        Path relative to uploads basedir (URL-decoded).
 */
function sakurairo_accel_compute_media_hash(string $uploads_basedir, string $rel_path): ?string {
    $rel_path = ltrim($rel_path, '/');
    if ($rel_path === '' || strpos($rel_path, "\0") !== false || strpos($rel_path, '\\') !== false) {
        return null;
    }
    if (preg_match('#(?:^|/)\.\.(?:/|$)#', $rel_path)) {
        return null;
    }
    $ext = strtolower(pathinfo($rel_path, PATHINFO_EXTENSION));
    if (!in_array($ext, SAKURAIRO_ACCEL_MEDIA_EXTENSIONS, true)) {
        return null;
    }

    $real_base = realpath($uploads_basedir);
    $real_file = realpath($uploads_basedir . DIRECTORY_SEPARATOR . $rel_path);
    if (
        $real_base === false
        || $real_file === false
        || strpos($real_file, $real_base . DIRECTORY_SEPARATOR) !== 0
        || !is_file($real_file)
        || !is_readable($real_file)
    ) {
        return null;
    }

    $st = @stat($real_file);
    if ($st === false) {
        return null;
    }

    return substr(md5($rel_path . ':' . $st['mtime'] . ':' . $st['ctime'] . ':' . $st['size'] . ':' . $st['ino']), 0, 10);
}

/**
 * Append ?v=<hash> (or &v=<hash>) to same-host or root-relative /wp-content/uploads/ media URLs in HTML.
 * Leaves <script>, <textarea>, <pre>, <code> blocks, foreign hosts, and URLs already containing v= untouched.
 *
 * @param string   $html             Full HTML document.
 * @param string   $uploads_host     Host (and optional :port) from wp_get_upload_dir()['baseurl'].
 * @param string   $uploads_url_path Path component from wp_get_upload_dir()['baseurl'] (e.g. '/wp-content/uploads').
 * @param callable $hash_resolver    fn(string $rel_path): ?string
 */
function sakurairo_accel_fingerprint_uploads_html(
    string $html,
    string $uploads_host,
    string $uploads_url_path,
    callable $hash_resolver
): string {
    $uploads_url_path = rtrim($uploads_url_path, '/');
    if ($uploads_url_path === '' || stripos($html, $uploads_url_path . '/') === false) {
        return $html;
    }

    $quoted_path = preg_quote($uploads_url_path, '~');
    $ext_pattern = implode('|', array_map(static function (string $ext): string {
        return preg_quote($ext, '~');
    }, SAKURAIRO_ACCEL_MEDIA_EXTENSIONS));
    $uploads_host = trim($uploads_host);
    $host_prefix = $uploads_host !== ''
        ? '(?:(?:https?:)?\\/\\/' . preg_quote($uploads_host, '~') . ')?'
        : '';

    $pattern = '~<(script|textarea|pre|code)\b[^>]*>[^<]*+(?:<(?!\/\1\b)[^<]*+)*+<\/\1\s*>'
        . '|((?:(?<=["\'\s(,=])|^)' . $host_prefix . $quoted_path . '\/[^\s"\'<>(),?#]+\.(?:' . $ext_pattern . ')(?=[\s"\'<>(),?#]|$)(?:\?(?:&#0*38;|[^\s"\'<>(),#])*+)?(?:#[^\s"\'<>(),]*)?)~i';

    $prefix = $uploads_url_path . '/';
    $prefix_len = strlen($prefix);

    $result = preg_replace_callback(
        $pattern,
        static function (array $m) use ($prefix, $prefix_len, $hash_resolver): string {
            if (!empty($m[1])) {
                return $m[0];
            }
            $orig_url = $m[2];
            $norm_url = preg_replace('/&#0*38;/', '&amp;', $orig_url) ?? $orig_url;

            $fragment = '';
            $hash_pos = strpos($norm_url, '#');
            if ($hash_pos !== false) {
                $fragment = substr($norm_url, $hash_pos);
                $url_no_frag = substr($norm_url, 0, $hash_pos);
            } else {
                $url_no_frag = $norm_url;
            }

            $query = '';
            $query_pos = strpos($url_no_frag, '?');
            if ($query_pos !== false) {
                $query = substr($url_no_frag, $query_pos + 1);
                $path_part = substr($url_no_frag, 0, $query_pos);
            } else {
                $path_part = $url_no_frag;
            }

            if ($query !== '' && preg_match('/(?:^|&(?:amp;)?)v=/i', $query)) {
                return $orig_url;
            }

            $rel_pos = stripos($path_part, $prefix);
            if ($rel_pos === false) {
                return $orig_url;
            }
            $rel_path = rawurldecode(substr($path_part, $rel_pos + $prefix_len));
            $hash = $hash_resolver($rel_path);
            if (!is_string($hash) || $hash === '') {
                return $orig_url;
            }

            if ($query === '') {
                return $path_part . '?v=' . $hash . $fragment;
            }
            $sep = (strpos($query, '&amp;') !== false) ? '&amp;v=' : '&v=';
            return $path_part . '?' . $query . $sep . $hash . $fragment;
        },
        $html
    );

    return $result ?? $html;
}

/**
 * Fingerprint local uploads media URLs in a buffered HTML response.
 */
function sakurairo_accel_fingerprint_uploads_in_buffer(string $html): string {
    if (stripos($html, '<html') === false && stripos($html, '<!doctype html') === false) {
        return $html;
    }

    $upload_dir = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : wp_upload_dir(null, false);
    if (!is_array($upload_dir) || !empty($upload_dir['error']) || empty($upload_dir['baseurl']) || empty($upload_dir['basedir'])) {
        return $html;
    }

    $uploads_host = (string) parse_url($upload_dir['baseurl'], PHP_URL_HOST);
    $uploads_port = parse_url($upload_dir['baseurl'], PHP_URL_PORT);
    if ($uploads_host !== '' && is_int($uploads_port)) {
        $uploads_host .= ':' . $uploads_port;
    }
    $uploads_url_path = rtrim((string) parse_url($upload_dir['baseurl'], PHP_URL_PATH), '/');
    if ($uploads_url_path === '' || stripos($html, $uploads_url_path . '/') === false) {
        return $html;
    }

    $mem_cache = [];
    $basedir = (string) $upload_dir['basedir'];

    return sakurairo_accel_fingerprint_uploads_html(
        $html,
        $uploads_host,
        $uploads_url_path,
        static function (string $rel_path) use ($basedir, &$mem_cache): ?string {
            if (array_key_exists($rel_path, $mem_cache)) {
                return $mem_cache[$rel_path];
            }
            $hash = sakurairo_accel_compute_media_hash($basedir, $rel_path);
            $mem_cache[$rel_path] = $hash;
            return $hash;
        }
    );
}

/**
 * Upgrade the existing <script id="sakurairo-background-start"> inline loader to race direct
 * images.unsplash.com loads against the Cloudflare-cached unsplash.finalize.ink proxy using a
 * configurable staggered hedge delay and sessionStorage circuit breaker.
 *
 * Fail-safe: returns the original HTML unchanged if disabled, absent, or unparseable.
 *
 * @param string $html      Full HTML document.
 * @param array{enabled: bool, hedge_ms: int, breaker_min: int, proxy_format: string} $bg_config
 */
function sakurairo_accel_upgrade_background_script_html(string $html, array $bg_config): string {
    if (empty($bg_config['enabled']) || stripos($html, 'sakurairo-background-start') === false) {
        return $html;
    }

    $pattern = '~(<script\b[^>]*\bid=["\']sakurairo-background-start["\'][^>]*)>([^<]*+(?:<(?!\/script\b)[^<]*+)*+)<\/script\s*>~i';

    $result = preg_replace_callback(
        $pattern,
        static function (array $m) use ($bg_config): string {
            $open_tag = $m[1];
            $inner = $m[2];
            $origin = 'https://unsplash.finalize.ink';
            if (preg_match('/const\s+origin\s*=\s*([\'"])(https?:\/\/[^\'"]+)\1\s*;/', $inner, $om)) {
                $origin = rtrim($om[2], '/');
            }

            if (!preg_match('/\}\)\s*\((\{[\s\S]*\})\)\s*;\s*$/', $inner, $sm)) {
                return $m[0];
            }

            $settings = json_decode($sm[1], true);
            if (!is_array($settings)) {
                return $m[0];
            }
            if (array_key_exists('enabled', $settings) && $settings['enabled'] === false) {
                return $m[0];
            }

            $accel = [
                'origin' => $origin,
                'hedgeMs' => sakurairo_accel_sanitize_hedge_ms($bg_config['hedge_ms'] ?? 500),
                'breakerMs' => sakurairo_accel_sanitize_breaker_min($bg_config['breaker_min'] ?? 15) * 60000,
                'proxyFormat' => sakurairo_accel_sanitize_proxy_format($bg_config['proxy_format'] ?? 'webp'),
            ];

            $flags = JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
            $settings_json = json_encode($settings, $flags);
            $accel_json = json_encode($accel, $flags);
            if (!is_string($settings_json) || !is_string($accel_json)) {
                return $m[0];
            }

            $tag = stripos($open_tag, 'data-accel=') === false
                ? $open_tag . ' data-accel="1.2.0">'
                : $open_tag . '>';

            return $tag
                . sakurairo_accel_build_bg_script_js($settings_json, $accel_json)
                . '</script>';
        },
        $html,
        1
    );

    return $result ?? $html;
}

/**
 * Build the upgraded background-image loader JavaScript with hedged direct/proxy racing.
 */
function sakurairo_accel_build_bg_script_js(string $settings_json, string $accel_json): string {
    return <<<JS
;(function (settings, accel) {
    const origin = accel.origin;
    const BREAKER_KEY = 'sakurairo_accel_unsplash_proxy_until';

    function isProxyPreferred() {
        if (!accel.breakerMs || accel.breakerMs <= 0) return false;
        try {
            const until = Number(window.sessionStorage.getItem(BREAKER_KEY) || 0);
            if (until > Date.now()) return true;
            if (until) window.sessionStorage.removeItem(BREAKER_KEY);
        } catch (_) {}
        return false;
    }

    function markProxyPreferred() {
        if (!accel.breakerMs || accel.breakerMs <= 0) return;
        try {
            window.sessionStorage.setItem(BREAKER_KEY, String(Date.now() + accel.breakerMs));
        } catch (_) {}
    }

    function clearProxyPreferred() {
        try {
            window.sessionStorage.removeItem(BREAKER_KEY);
        } catch (_) {}
    }

    function endpoint() {
        const w = window.innerWidth, h = window.innerHeight;
        const short = Math.min(w, h), long = Math.max(w, h);
        const save = settings.save && navigator.connection && navigator.connection.saveData;
        if (short <= 600 && long <= 1200) {
            return h > w ? settings.phone : settings.wide;
        }
        if (h > w) return save ? settings.phone : settings.portrait;
        if (save) return settings.lite;
        if (w <= 1400 && w / h < 1.55) return settings.tablet;
        const pixels = w * (window.devicePixelRatio || 1);
        if (pixels >= 3500 && w >= 1700) return settings.uhd;
        if (pixels >= 2200) return settings.qhd;
        return settings.desktop;
    }

    const target = () => cfg.site_bg_as_cover ? document.body : document.querySelector('.centerbg');
    let desired = endpoint();
    let current = null, pending = null;
    let preload = settings.home;
    let cfg = {site_bg_as_cover: settings.body, cover_api: origin + desired};
    window.finalizeSakuraBind = function (theme) {
        if (!theme || ![origin + '/random/desktop', origin + '/random/mobile'].includes(theme.cover_api)) return;
        cfg = theme;
        cfg.cache_cover = false;
        cfg.cover_api = origin + desired;
        if (current && target()) paint(target());
    };

    function paint(el) {
        el.style.backgroundImage = 'url("' + current.url + '")';
        el.dataset.sakuraPhoto = current.id;
        el.dataset.sakuraSource = current.source || 'direct';
        document.dispatchEvent(new CustomEvent('coverBG_change', {detail: current.url}));
    }

    function apiURL(size, id) {
        const url = new URL(size, origin);
        if (url.pathname !== '/random') url.searchParams.set('preset', url.pathname.split('/').pop());
        url.pathname = '/random/meta';
        if (id) url.searchParams.set('photo_id', id);
        return url;
    }

    function proxyImageURL(size, id) {
        const url = new URL(size, origin);
        if (url.pathname !== '/random') url.searchParams.set('preset', url.pathname.split('/').pop());
        url.pathname = '/random';
        url.searchParams.set('photo_id', id);
        if (accel.proxyFormat && accel.proxyFormat !== 'auto') {
            url.searchParams.set('fm', accel.proxyFormat);
        }
        return url.href;
    }

    function decode(url, signal, priority = 'high', timeoutMs = 8000) {
        return new Promise((resolve, reject) => {
            if (signal && signal.aborted) {
                reject(new Error('aborted'));
                return;
            }
            const img = new Image();
            img.fetchPriority = priority;
            let settled = false;
            let timer = null;
            const cleanup = () => {
                if (timer !== null) {
                    clearTimeout(timer);
                    timer = null;
                }
                if (signal) signal.removeEventListener('abort', onAbort);
            };
            const cancel = (reason) => {
                cleanup();
                try { img.removeAttribute('src'); } catch (_) {}
                if (!settled) {
                    settled = true;
                    reject(new Error(reason));
                }
            };
            const onAbort = () => cancel('aborted');
            if (signal) signal.addEventListener('abort', onAbort, {once: true});
            timer = setTimeout(() => cancel('timeout'), timeoutMs);
            img.src = url;
            img.decode().then(() => {
                if (settled) return;
                settled = true;
                cleanup();
                resolve(img);
            }, (err) => {
                if (settled) return;
                settled = true;
                cleanup();
                reject(err || new Error('decode failed'));
            });
        });
    }

    async function raceDirectAndProxy(cdnHref, proxyHref, signal, preview, previewHref, proxyPreviewHref, onPreview) {
        if (isProxyPreferred()) {
            const breakerCtrl = new AbortController();
            const onAbort = () => breakerCtrl.abort();
            if (signal.aborted) throw new Error('aborted');
            signal.addEventListener('abort', onAbort, {once: true});
            let breakerDone = false;
            try {
                if (preview && proxyPreviewHref) {
                    decode(proxyPreviewHref, breakerCtrl.signal, 'high', 8000).then((img) => {
                        if (!breakerDone && !signal.aborted) onPreview(img, 'proxy');
                    }).catch(() => {});
                }
                const img = await decode(proxyHref, breakerCtrl.signal, preview ? 'low' : 'high', 8000);
                breakerDone = true;
                breakerCtrl.abort();
                return {img, source: 'proxy'};
            } catch (err) {
                breakerDone = true;
                breakerCtrl.abort();
                if (signal.aborted) throw err;
                clearProxyPreferred();
                const img = await decode(cdnHref, signal, 'high', 8000);
                return {img, source: 'direct'};
            } finally {
                signal.removeEventListener('abort', onAbort);
            }
        }

        const directCtrl = new AbortController();
        const proxyCtrl = new AbortController();
        let winner = null;
        let proxyStarted = false;
        let directFailed = false;
        let proxyFailed = false;
        let directErr = null;
        let proxyErr = null;
        let hedgeTimer = null;

        const clearHedge = () => {
            if (hedgeTimer !== null) {
                clearTimeout(hedgeTimer);
                hedgeTimer = null;
            }
        };

        return new Promise((resolve, reject) => {
            const detachParent = () => signal.removeEventListener('abort', onParentAbort);
            const onParentAbort = () => {
                clearHedge();
                directCtrl.abort();
                proxyCtrl.abort();
                detachParent();
                if (!winner) reject(new Error('aborted'));
            };
            if (signal.aborted) {
                onParentAbort();
                return;
            }
            signal.addEventListener('abort', onParentAbort, {once: true});

            const finish = (img, source) => {
                if (winner || signal.aborted) return;
                winner = source;
                clearHedge();
                detachParent();
                directCtrl.abort();
                proxyCtrl.abort();
                if (source === 'proxy') {
                    markProxyPreferred();
                }
                resolve({img, source});
            };

            const maybeReject = () => {
                if (!winner && directFailed && proxyFailed) {
                    clearHedge();
                    detachParent();
                    reject(proxyErr || directErr || new Error('Both direct and proxy failed'));
                }
            };

            const startProxy = () => {
                if (winner || proxyStarted || signal.aborted) return;
                proxyStarted = true;
                clearHedge();
                decode(proxyHref, proxyCtrl.signal, preview ? 'low' : 'high', 8000).then((img) => {
                    finish(img, 'proxy');
                }, (err) => {
                    proxyFailed = true;
                    proxyErr = err;
                    maybeReject();
                });
            };

            if (preview && previewHref) {
                decode(previewHref, directCtrl.signal, 'high', 8000).then((img) => {
                    if (winner || signal.aborted) return;
                    if (!proxyStarted) clearHedge();
                    onPreview(img, 'direct');
                }).catch(() => {});
            }

            hedgeTimer = setTimeout(startProxy, accel.hedgeMs);

            decode(cdnHref, directCtrl.signal, preview ? 'low' : 'high', 8000).then((img) => {
                finish(img, 'direct');
            }, (err) => {
                directFailed = true;
                directErr = err;
                if (!winner && !signal.aborted) {
                    clearHedge();
                    startProxy();
                }
                maybeReject();
            });
        });
    }

    async function loadPhoto(randomize) {
        if (!randomize && !current) return;
        if (pending) pending.abort();
        const request = pending = new AbortController();
        const {signal} = request;
        const size = desired;
        let id = randomize ? null : current.id;
        let proxyTried = false;
        const url = apiURL(size, id);
        const show = (img, actual, source) => {
            if (signal.aborted) return;
            current = {id, size: actual, url: img.src, source: source || 'direct'};
            const el = target();
            if (el) paint(el);
        };
        try {
            const first = preload;
            preload = false;
            const response = await fetch(first ? origin + '/random/meta' : url, {signal, priority: 'high'});
            if (!response.ok) throw Error('Metadata unavailable');
            const meta = await response.json();
            if (!meta.photo_id || (id && meta.photo_id !== id)) throw Error('Photo mismatch');
            id = meta.photo_id;
            const proxyHref = proxyImageURL(size, id);
            const cdn = new URL(meta.url);
            if (cdn.origin !== 'https://images.unsplash.com') {
                proxyTried = true;
                const img = await decode(proxyHref, signal, 'high', 8000);
                show(img, size, 'proxy');
                return;
            }
            if (first) {
                const [width, height] = settings.dimensions[size].split('×').map(Number);
                cdn.searchParams.set('w', width);
                cdn.searchParams.set('h', height);
                cdn.searchParams.set('q', ['/random/card', '/random/mobile'].includes(size) ? 75 : 80);
            }
            cdn.searchParams.delete('fm');
            cdn.searchParams.set('auto', 'format');
            const preview = !current && Number(cdn.searchParams.get('w')) >= 2560 &&
                !(navigator.connection && navigator.connection.saveData);
            let previewHref = null;
            let proxyPreviewHref = null;
            if (preview) {
                const small = new URL(cdn);
                small.searchParams.set('w', '1920');
                small.searchParams.set('h', '1080');
                previewHref = small.href;
                proxyPreviewHref = proxyImageURL(settings.desktop, id);
            }
            proxyTried = true;
            const result = await raceDirectAndProxy(
                cdn.href,
                proxyHref,
                signal,
                preview,
                previewHref,
                proxyPreviewHref,
                (img, source) => {
                    if (pending === request && !current) show(img, settings.desktop, source || 'direct');
                }
            );
            show(result.img, size, result.source);
        } catch (error) {
            if (signal.aborted) return;
            if (id) {
                if (!proxyTried) {
                    try {
                        const img = await decode(proxyImageURL(size, id), signal, 'high', 8000);
                        show(img, size, 'proxy');
                    } catch (_) { /* Keep the last decoded photo. */ }
                }
            } else if (!current) {
                const el = target();
                if (el) el.style.backgroundImage = 'url("' + origin + size + '")';
            }
        } finally {
            if (pending === request) {
                request.abort();
                pending = null;
                if (current && desired !== size && current.size !== desired) loadPhoto(false);
            }
        }
    }

    document.addEventListener('coverBG_change', function (event) {
        if (current && event.detail === current.url) return;
        if (cfg.cover_api !== origin + desired) return;
        if (typeof event.detail !== 'string' || !event.detail.startsWith(origin + '/random')) return;
        const el = target();
        if (!el) return;
        event.stopImmediatePropagation();
        if (current) paint(el);
        else {
            el.style.backgroundImage = '';
            if (!pending) loadPhoto(true);
        }
    }, true);
    document.addEventListener('click', function (event) {
        if (!event.target.closest?.('#bg-next, #bg-pre') || cfg.cover_api !== origin + desired) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        loadPhoto(true);
    }, true);
    if (preload) loadPhoto(true);
    if (!settings.resize) return;
    const viewport = () => ({
        width: window.innerWidth, height: window.innerHeight,
        scale: window.devicePixelRatio || 1,
        save: !!(settings.save && navigator.connection && navigator.connection.saveData)
    });
    let previous = viewport();
    let timer;
    function refresh() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            const metrics = viewport();
            const widthChanged = Math.abs(metrics.width - previous.width) >= 32;
            const desktopHeightChanged = !window.matchMedia('(pointer: coarse)').matches
                && Math.abs(metrics.height - previous.height) >= 180;
            if (!widthChanged && !desktopHeightChanged && metrics.scale === previous.scale
                && metrics.save === previous.save) return;
            previous = metrics;
            const next = origin + endpoint();
            if (cfg.cover_api !== origin + desired || next === cfg.cover_api) return;
            desired = endpoint();
            cfg.cover_api = next;
            if (!pending && current && current.size !== desired
                && target()?.style.backgroundImage.includes(current.url)) loadPhoto(false);
        }, 400);
    }
    window.addEventListener('resize', refresh);
    window.addEventListener('pageshow', refresh);
    if (navigator.connection && navigator.connection.addEventListener) {
        navigator.connection.addEventListener('change', function () {
            clearProxyPreferred();
            refresh();
        });
    }
})({$settings_json}, {$accel_json});
JS;
}

/**
 * Start unified output buffer for non-blocking Google Fonts, media fingerprinting, and background hedging.
 */
function sakurairo_accel_start_output_buffer(): void {
    if (
        is_admin()
        || (defined('REST_REQUEST') && REST_REQUEST)
        || wp_doing_ajax()
        || is_feed()
        || (function_exists('is_robots') && is_robots())
    ) {
        return;
    }
    $font_mode = sakurairo_accel_get_font_mode();
    $media_hash = (bool) get_option(SAKURAIRO_ACCEL_OPTION_MEDIA_HASH, 1);
    $bg_config = sakurairo_accel_get_bg_hedge_config();
    if ($font_mode === 'keep' && !$media_hash && !$bg_config['enabled']) {
        return;
    }
    ob_start(static function (string $buffer) use ($font_mode, $media_hash, $bg_config): string {
        if ($font_mode !== 'keep') {
            $buffer = sakurairo_accel_rewrite_google_fonts_html($buffer, $font_mode);
        }
        if ($media_hash) {
            $buffer = sakurairo_accel_fingerprint_uploads_in_buffer($buffer);
        }
        if ($bg_config['enabled']) {
            $buffer = sakurairo_accel_upgrade_background_script_html($buffer, $bg_config);
        }
        return $buffer;
    });
}

add_action('template_redirect', 'sakurairo_accel_start_output_buffer', 1);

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
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_MEDIA_HASH,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_bool',
            'default' => 1,
        ]
    );

    add_settings_section(
        'sakurairo_accel_main',
        '公式、代码、字体与媒体缓存优化',
        static function (): void {
            echo '<p>无需修改 WP Githuber MD 或主题源码，自动将串行加载瀑布流改为 &lt;head&gt; 并行预加载、解除外部字体阻塞，并为本地媒体文件追加版本指纹。</p>';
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

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_MEDIA_HASH,
        '媒体库文件自动版本指纹 (?v=Hash)',
        static function (): void {
            $enabled = (int) get_option(SAKURAIRO_ACCEL_OPTION_MEDIA_HASH, 1);
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s /> 自动给本地 <code>/wp-content/uploads/</code> 媒体文件追加版本哈希 <code>?v=xxxxxxxxxx</code>（推荐）</label><p class="description">基于文件 <code>mtime / ctime / size / inode</code> 生成 10 位 MD5 指纹（零文件内容读取、零数据库写入）；即使同秒原地覆盖或原子替换同名图片也会自动变更 URL。配合 Cloudflare Cache Rule（匹配 <code>query contains "v="</code>，Edge/Browser TTL 设为 1 年）可实现零手动 Purge。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_MEDIA_HASH),
                checked($enabled, 1, false)
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_main'
    );

    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_CODE_STYLE,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_bool',
            'default' => 1,
        ]
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_CODE_STYLE,
        '代码块移动端与暗黑模式样式优化',
        static function (): void {
            $enabled = (int) get_option(SAKURAIRO_ACCEL_OPTION_CODE_STYLE, 1);
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s /> 修复手机端代码块排版、保留紧凑行号、防 COPY 遮挡并修复暗黑模式破相（推荐）</label><p class="description">清理 Sakurairo 对 <code>pre code</code> 的深灰条纹泄漏，补齐暗黑模式 Prism 高亮与行内代码对比度；纯文本 <code>```text</code> 改用实色底避免背景图干扰；手机端缩小字号与行号栏宽度，给 COPY 按钮留出顶部空间并优化细滚动条（不影响 KaTeX / Mermaid 图表）。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_CODE_STYLE),
                checked($enabled, 1, false)
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_main'
    );

    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_BG_HEDGE_ENABLED,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_bool',
            'default' => 1,
        ]
    );
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_BG_HEDGE_MS,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_hedge_ms',
            'default' => 500,
        ]
    );
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_BG_BREAKER_MIN,
        [
            'type' => 'integer',
            'sanitize_callback' => 'sakurairo_accel_sanitize_breaker_min',
            'default' => 15,
        ]
    );
    register_setting(
        'sakurairo_accel_settings',
        SAKURAIRO_ACCEL_OPTION_BG_PROXY_FORMAT,
        [
            'type' => 'string',
            'sanitize_callback' => 'sakurairo_accel_sanitize_proxy_format',
            'default' => 'webp',
        ]
    );

    add_settings_section(
        'sakurairo_accel_bg_section',
        '背景图智能加速（直连优先 + 错峰竞速 + 会话熔断）',
        static function (): void {
            echo '<p>自动接管升级页面中的 <code>sakurairo-background-start</code> 脚本：优先直连 <code>images.unsplash.com</code>，超时未就绪或失败立即并发竞速 <code>unsplash.finalize.ink</code> 边缘缓存代理，谁先加载完就画谁，并按会话短期记住慢网状态。<br />配套 Cloudflare Cache Rule（<code>unsplash.finalize.ink</code>，Edge/Browser TTL 建议 7 天或 1 个月）：<br /><code>(http.host eq "unsplash.finalize.ink" and http.request.uri.path eq "/random" and http.request.uri.query contains "photo_id=" and http.request.uri.query contains "fm=")</code></p>';
        },
        'sakurairo-render-accelerator'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_BG_HEDGE_ENABLED,
        '启用背景图错峰竞速加速',
        static function (): void {
            $cfg = sakurairo_accel_get_bg_hedge_config();
            printf(
                '<label><input type="checkbox" name="%s" value="1" %s /> 开启直连优先 + 代理错峰竞速（推荐）</label><p class="description">关闭后原样保留现有的背景加载脚本。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_BG_HEDGE_ENABLED),
                checked($cfg['enabled'] ? 1 : 0, 1, false)
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_bg_section'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_BG_HEDGE_MS,
        '错峰竞速阈值 (ms)',
        static function (): void {
            $cfg = sakurairo_accel_get_bg_hedge_config();
            printf(
                '<input type="number" name="%s" value="%d" min="100" max="8000" step="50" class="small-text" /> 毫秒<p class="description">范围 100–8000，默认 <code>500</code> ms。直连超过此时间仍未解码完成，立即并发拉起代理竞速；若直连提前报错则 0 ms 秒切。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_BG_HEDGE_MS),
                (int) $cfg['hedge_ms']
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_bg_section'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_BG_BREAKER_MIN,
        '会话熔断时长 (分钟)',
        static function (): void {
            $cfg = sakurairo_accel_get_bg_hedge_config();
            printf(
                '<input type="number" name="%s" value="%d" min="0" max="1440" step="1" class="small-text" /> 分钟<p class="description">范围 0–1440，默认 <code>15</code> 分钟（填 <code>0</code> 关闭熔断）。一旦代理胜出，当前标签页会话内在此期间直接 0 ms 走代理吃 CF 边缘缓存；切换网络或到期自动恢复探测直连。</p>',
                esc_attr(SAKURAIRO_ACCEL_OPTION_BG_BREAKER_MIN),
                (int) $cfg['breaker_min']
            );
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_bg_section'
    );

    add_settings_field(
        SAKURAIRO_ACCEL_OPTION_BG_PROXY_FORMAT,
        '代理图片格式 (fm=)',
        static function (): void {
            $cfg = sakurairo_accel_get_bg_hedge_config();
            $formats = [
                'webp' => 'webp — 兼容性与缓存命中率最佳（推荐，所有设备共用同一份缓存）',
                'avif' => 'avif — 体积最小（注意极少数旧浏览器可能不支持）',
                'jpg' => 'jpg — 最高兼容性，体积相对较大',
                'auto' => 'auto — 不附加 fm= 参数（注意 CF 免费版忽略 Vary: Accept）',
            ];
            printf('<select name="%s">', esc_attr(SAKURAIRO_ACCEL_OPTION_BG_PROXY_FORMAT));
            foreach ($formats as $val => $label) {
                $sel = $cfg['proxy_format'] === $val ? ' selected="selected"' : '';
                printf('<option value="%s"%s>%s</option>', esc_attr($val), $sel, esc_html($label));
            }
            echo '</select>';
        },
        'sakurairo-render-accelerator',
        'sakurairo_accel_bg_section'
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
