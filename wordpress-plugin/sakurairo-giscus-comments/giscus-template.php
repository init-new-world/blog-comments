<?php
/**
 * Giscus (GitHub Discussions) comments template for Sakurairo.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (post_password_required()) {
    return;
}
?>
<section id="comments" class="comments giscus-comments-section" style="max-width: 860px; margin: 2.5rem auto; padding: 0 16px;">
    <div class="giscus"></div>
    <script>
    (function () {
        var container = document.currentScript ? document.currentScript.parentNode : document.getElementById('comments');
        if (!container || container.getAttribute('data-giscus-mounted') === '1') {
            return;
        }
        container.setAttribute('data-giscus-mounted', '1');

        function getTheme() {
            return document.body && document.body.classList.contains('dark') ? 'dark' : 'light';
        }

        function sendTheme() {
            var iframe = document.querySelector('iframe.giscus-frame');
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
        script.setAttribute('data-mapping', 'pathname');
        script.setAttribute('data-strict', '1');
        script.setAttribute('data-reactions-enabled', '1');
        script.setAttribute('data-emit-metadata', '0');
        script.setAttribute('data-input-position', 'top');
        script.setAttribute('data-theme', getTheme());
        script.setAttribute('data-lang', 'zh-CN');
        script.setAttribute('data-loading', 'lazy');
        script.setAttribute('crossorigin', 'anonymous');
        script.async = true;
        container.appendChild(script);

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
            if (!syncedOnce && event.data && typeof event.data === 'object' && event.data.giscus) {
                syncedOnce = true;
                sendTheme();
            }
        });
    })();
    </script>
    <noscript>
        <p style="text-align: center; opacity: 0.75;">
            请启用 JavaScript 以加载基于 <a href="https://github.com/init-new-world/blog-comments/discussions" target="_blank" rel="noopener noreferrer">GitHub Discussions</a> 的评论区。
        </p>
    </noscript>
</section>
