# blog-comments

GitHub Discussions comment store and lightweight WordPress plugins for **https://blog.finalize.ink**.

## Giscus Configuration

| Parameter | Value |
| :--- | :--- |
| `data-repo` | `init-new-world/blog-comments` |
| `data-repo-id` | `R_kgDOWp_OoQ` |
| `data-category` | `Announcements` |
| `data-category-id` | `DIC_kwDOWp_Ooc4DO6Ma` |
| `data-mapping` | `specific` (`data-term` = frozen post/page title) |
| `data-strict` | `1` |
| `data-lang` | `zh-CN` |
| `data-loading` | `lazy` |
| Allowed origin (`giscus.json`) | `https://blog.finalize.ink` |

## WordPress Plugins

### 1. `Sakurairo Giscus Comments` — v1.2.3

Download: [`wordpress-plugin/sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

- **Mode switch** under **Settings → Giscus 评论** (`giscus` / `native` / `off`) with server-side `403` native comment blocking and WP Admin **评论** menu preserved.
- **Per-page comment policy** (`per_page` / `all` / `none`, default `per_page`).
- **Visual theme switch** (`Sakurairo 磨砂定制主题` / `GitHub 原生默认主题`) with frosted-glass card, CORS-enabled custom light/dark CSS themes (`?sakurairo_giscus_css=light|dark&v=1.2.3`), code/math polish, and dark-mode `iframe` brightness fix.
- **v1.2.3 readable Discussions titles**: switched from URL-encoded `pathname` to `data-mapping="specific"` with normalized post/page titles (`_sgc_term` frozen on first view so later title edits keep the same thread, duplicate titles disambiguated with ` #<post_id>`).
- **v1.2.2 hint fix**: updated syntax hint to GitHub GFM Chinese-safe math syntax (`` $`x^2`$ `` and ```` ```math ````).

### 2. `Sakurairo Render Accelerator` — v1.3.0

Download: [`wordpress-plugin/sakurairo-render-accelerator.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-render-accelerator.zip) (source in [`wordpress-plugin/sakurairo-render-accelerator/`](wordpress-plugin/sakurairo-render-accelerator/)).

- **Parallel WP Githuber MD preload** (enabled by default): detects whether the current singular post contains KaTeX, Mermaid, or Prism code blocks, dynamically discovers hashed chunk/CSS filenames in `wp-githuber-md/build/` (cached via transient keyed on `filemtime`), and emits upfront `<link rel="stylesheet">` + `<link rel="modulepreload">` tags in `<head>` — collapsing the 4-hop runtime waterfall without editing WP Githuber MD.
- **Non-blocking Google Fonts** under **Settings → 渲染加速**:
  - `async_loli` *(default)*: mirrors `fonts.googleapis.com` → `fonts.loli.net` and loads asynchronously (`media="print" onload="this.media='all'"`) with `<noscript>` fallback.
  - `async_only`: keeps `fonts.googleapis.com` and loads asynchronously.
  - `keep`: leaves theme font tags untouched.
- **Automatic media version fingerprinting (`?v=`)** *(v1.1.0, enabled by default)*: appends a deterministic 10-hex MD5 fingerprint derived from `rel_path:mtime:ctime:size:ino` (zero file-content reads, zero DB writes) to same-host and root-relative `/wp-content/uploads/` media URLs (including `src`, `data-src`, `srcset`, CSS `url()`, and icons), catching even same-second same-size overwrites and atomic rename-replaces.
- **Hedged background-image acceleration** *(v1.2.0, enabled by default)*: transparently upgrades `<script id="sakurairo-background-start">` (preserving original attributes & `finalizeSakuraBind` / `coverBG_change` contracts) to try `images.unsplash.com` first, hedge concurrently to `unsplash.finalize.ink/random?photo_id=...&fm=webp` after a configurable delay (default `500 ms`, `0 ms` on immediate error), abort the slower request, preserve 4K preview on both direct and breaker paths, and remember slow-network status in `sessionStorage` (default `15 min`, cleared on network change).
- **Mobile & Dark Mode code block fixes** *(new in v1.3.0, enabled by default)*: injects scoped CSS at `wp_head` priority `99` to clear Sakurairo's dark-mode `#505050` stripe leakage inside `<pre><code>`, apply an opaque dark theme (`#1e2028`) with high-contrast Prism tokens and readable inline code (`#93c5fd`), give plain `<pre>` blocks opaque light/dark backgrounds, reserve top clearance for `COPY` buttons, keep compact mobile line numbers (`12.5px`, `3.1em` / `2.6em` gutter), and modernize scrollbars without affecting KaTeX or Mermaid blocks.
- **Recommended Cloudflare Cache Rules**:
  - `/wp-content/plugins/wp-githuber-md/build/*`: **Edge TTL = 1 year / Browser TTL = 1 year**
  - `/wp-content/uploads/*` with `query contains "v="`: **Edge TTL = 1 year / Browser TTL = 1 year** (zero manual Purge)
  - `blog.finalize.ink/wp-content/themes/Sakurairo/css/` with `query contains "minify"`: **Edge TTL = 1 month / Browser TTL = Respect origin**
  - `unsplash.finalize.ink/random` with `query contains "photo_id="` and `query contains "fm="`: **Edge TTL = 7 days (or 1 month) / Browser TTL = 7 days**
