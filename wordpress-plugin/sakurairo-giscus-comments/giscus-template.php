<?php
/**
 * Giscus (GitHub Discussions) comments template styled for Sakurairo.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (post_password_required()) {
    return;
}

$sgc_light_theme = function_exists('sakurairo_giscus_get_theme_url')
    ? sakurairo_giscus_get_theme_url('light')
    : 'light';
$sgc_dark_theme = function_exists('sakurairo_giscus_get_theme_url')
    ? sakurairo_giscus_get_theme_url('dark')
    : 'dark';
$sgc_term = function_exists('sakurairo_giscus_get_discussion_term')
    ? sakurairo_giscus_get_discussion_term()
    : '';
?>
<section id="comments" class="comments sgc-section" aria-label="评论与讨论">
    <style>
        .sgc-section {
            max-width: 800px;
            margin: 2.5rem auto 4rem;
            padding: 0 16px;
            box-sizing: border-box;
        }
        .sgc-card {
            background: rgba(255, 255, 255, 0.84);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(80, 80, 80, 0.10);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 8, 99, 0.06);
            padding: 24px 28px 20px;
            transition: background-color 0.35s ease, border-color 0.35s ease, box-shadow 0.35s ease;
        }
        body.dark .sgc-card {
            background: rgba(34, 34, 38, 0.84);
            border-color: rgba(255, 255, 255, 0.09);
            box-shadow: 0 12px 34px rgba(0, 0, 0, 0.32);
        }
        /* Fix Sakurairo's global `body.dark iframe { filter: brightness(0.8); }` dimming the dark Giscus theme. */
        body.dark .sgc-card iframe.giscus-frame {
            filter: none !important;
        }
        .sgc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding-bottom: 14px;
            margin-bottom: 18px;
            border-bottom: 1px solid rgba(80, 80, 80, 0.10);
        }
        body.dark .sgc-header {
            border-bottom-color: rgba(255, 255, 255, 0.08);
        }
        .sgc-title-group {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .sgc-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: rgba(0, 8, 99, 0.07);
            color: #1b2a7a;
            flex-shrink: 0;
        }
        body.dark .sgc-icon {
            background: rgba(147, 180, 255, 0.14);
            color: #93b4ff;
        }
        .sgc-title {
            margin: 0;
            font-family: 'Noto Serif SC', Georgia, serif;
            font-size: 18px;
            font-weight: 600;
            line-height: 1.3;
            color: #262629;
            letter-spacing: 0.02em;
        }
        body.dark .sgc-title {
            color: #eceef5;
        }
        .sgc-subtitle {
            font-family: 'Noto Sans SC', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 12px;
            font-weight: 400;
            color: #8b8b96;
            letter-spacing: 0.04em;
        }
        body.dark .sgc-subtitle {
            color: #8e92a0;
        }
        .sgc-gh-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 12px;
            border-radius: 999px;
            font-family: 'Noto Sans SC', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 12px;
            color: #50505a;
            background: rgba(80, 80, 80, 0.06);
            border: 1px solid rgba(80, 80, 80, 0.10);
            text-decoration: none;
            transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }
        .sgc-gh-link:hover {
            color: #000863;
            background: rgba(0, 8, 99, 0.08);
            border-color: rgba(0, 8, 99, 0.18);
            text-decoration: none;
        }
        body.dark .sgc-gh-link {
            color: #b5b9c7;
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(255, 255, 255, 0.10);
        }
        body.dark .sgc-gh-link:hover {
            color: #d7e4ff;
            background: rgba(147, 180, 255, 0.14);
            border-color: rgba(147, 180, 255, 0.28);
        }
        .sgc-body {
            position: relative;
            min-height: 92px;
        }
        .sgc-loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 28px 0;
            font-family: 'Noto Sans SC', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 13px;
            color: #7c7d88;
            transition: opacity 0.25s ease;
        }
        body.dark .sgc-loading {
            color: #9397a5;
        }
        .sgc-loading.sgc-hidden {
            opacity: 0;
            display: none;
        }
        .sgc-dot {
            width: 7px;
            height: 7px;
            border-radius: 999px;
            background: currentColor;
            animation: sgcPulse 1.2s ease-in-out infinite;
        }
        @keyframes sgcPulse {
            0%, 100% { opacity: 0.3; transform: scale(0.85); }
            50% { opacity: 0.9; transform: scale(1.1); }
        }
        .sgc-hint {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px dashed rgba(80, 80, 80, 0.12);
            font-family: 'Noto Sans SC', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 12px;
            line-height: 1.6;
            color: #8b8b96;
            text-align: center;
        }
        body.dark .sgc-hint {
            border-top-color: rgba(255, 255, 255, 0.10);
            color: #8c909e;
        }
        .sgc-hint code {
            font-family: 'Fira Code', ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11px;
            padding: 1px 5px;
            border-radius: 4px;
            background: rgba(80, 80, 80, 0.07);
            color: #50505a;
        }
        body.dark .sgc-hint code {
            background: rgba(255, 255, 255, 0.08);
            color: #c2c6d4;
        }
        @media (max-width: 640px) {
            .sgc-section {
                padding: 0 10px;
                margin: 2rem auto 3rem;
            }
            .sgc-card {
                padding: 18px 14px 16px;
                border-radius: 14px;
            }
            .sgc-title {
                font-size: 16px;
            }
        }
    </style>

    <div class="sgc-card">
        <div class="sgc-header">
            <div class="sgc-title-group">
                <span class="sgc-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    </svg>
                </span>
                <h3 class="sgc-title">评论与讨论</h3>
                <span class="sgc-subtitle">Comments</span>
            </div>
            <a class="sgc-gh-link" href="https://github.com/init-new-world/blog-comments/discussions" target="_blank" rel="noopener noreferrer">
                <span>GitHub Discussions</span>
                <span aria-hidden="true">↗</span>
            </a>
        </div>

        <div class="sgc-body">
            <div class="sgc-loading" role="status" aria-live="polite">
                <span class="sgc-dot" aria-hidden="true"></span>
                <span>正在加载评论…</span>
            </div>
            <div class="giscus"></div>
        </div>

        <div class="sgc-hint">
            支持 GitHub Markdown · 代码块 <code>```lang</code> · 行内公式 <code>$`x^2`$</code> · 块级公式 <code>```math</code>
        </div>
    </div>

    <script>
    (function () {
        var section = document.currentScript ? document.currentScript.parentNode : document.getElementById('comments');
        if (!section || section.getAttribute('data-giscus-mounted') === '1') {
            return;
        }
        section.setAttribute('data-giscus-mounted', '1');

        var mountTarget = section.querySelector('.sgc-body') || section;
        var loader = section.querySelector('.sgc-loading');
        var lightTheme = <?php echo wp_json_encode($sgc_light_theme); ?>;
        var darkTheme = <?php echo wp_json_encode($sgc_dark_theme); ?>;
        var discussionTerm = <?php echo wp_json_encode($sgc_term, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE); ?>;

        function getTheme() {
            return document.body && document.body.classList.contains('dark') ? darkTheme : lightTheme;
        }

        function hideLoader() {
            if (loader && !loader.classList.contains('sgc-hidden')) {
                loader.classList.add('sgc-hidden');
            }
        }

        function sendTheme() {
            var iframe = section.querySelector('iframe.giscus-frame') || document.querySelector('iframe.giscus-frame');
            if (!iframe || !iframe.contentWindow) {
                return;
            }
            iframe.contentWindow.postMessage(
                { giscus: { setConfig: { theme: getTheme() } } },
                'https://giscus.app'
            );
        }

        var script = document.createElement('script');
        script.src = 'https://giscus.app/client.js';
        script.setAttribute('data-repo', 'init-new-world/blog-comments');
        script.setAttribute('data-repo-id', 'R_kgDOWp_OoQ');
        script.setAttribute('data-category', 'Announcements');
        script.setAttribute('data-category-id', 'DIC_kwDOWp_Ooc4DO6Ma');
        if (discussionTerm) {
            script.setAttribute('data-mapping', 'specific');
            script.setAttribute('data-term', discussionTerm);
        } else {
            script.setAttribute('data-mapping', 'pathname');
        }
        script.setAttribute('data-strict', '1');
        script.setAttribute('data-reactions-enabled', '1');
        script.setAttribute('data-emit-metadata', '0');
        script.setAttribute('data-input-position', 'top');
        script.setAttribute('data-theme', getTheme());
        script.setAttribute('data-lang', 'zh-CN');
        script.setAttribute('data-loading', 'lazy');
        script.setAttribute('crossorigin', 'anonymous');
        script.async = true;
        mountTarget.appendChild(script);

        var lastTheme = getTheme();
        var observer = new MutationObserver(function () {
            var nextTheme = getTheme();
            if (nextTheme !== lastTheme) {
                lastTheme = nextTheme;
                sendTheme();
            }
        });
        if (document.body) {
            observer.observe(document.body, { attributes: true, attributeFilter: ['class'] });
        }

        var syncedOnce = false;
        window.addEventListener('message', function (event) {
            if (event.origin !== 'https://giscus.app') {
                return;
            }
            if (event.data && typeof event.data === 'object' && event.data.giscus) {
                hideLoader();
                if (!syncedOnce) {
                    syncedOnce = true;
                    sendTheme();
                }
            }
        });

        window.setTimeout(hideLoader, 8000);
    })();
    </script>
    <noscript>
        <p style="text-align: center; opacity: 0.75; margin-top: 12px;">
            请启用 JavaScript 以加载基于 <a href="https://github.com/init-new-world/blog-comments/discussions" target="_blank" rel="noopener noreferrer">GitHub Discussions</a> 的评论区。
        </p>
    </noscript>
</section>
