# blog-comments

GitHub Discussions comment store and lightweight WordPress plugins for **https://blog.finalize.ink**.

## Giscus Configuration

| Parameter | Value |
| :--- | :--- |
| `data-repo` | `init-new-world/blog-comments` |
| `data-repo-id` | `R_kgDOWp_OoQ` |
| `data-category` | `Announcements` |
| `data-category-id` | `DIC_kwDOWp_Ooc4DO6Ma` |
| `data-mapping` | `pathname` |
| `data-strict` | `1` |
| `data-lang` | `zh-CN` |
| `data-loading` | `lazy` |
| Allowed origin (`giscus.json`) | `https://blog.finalize.ink` |

## WordPress Plugins

### 1. `Sakurairo Giscus Comments` — v1.2.2

Download: [`wordpress-plugin/sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

- **Mode switch** under **Settings → Giscus 评论** (`giscus` / `native` / `off`) with server-side `403` native comment blocking and WP Admin **评论** menu preserved.
- **Per-page comment policy** (`per_page` / `all` / `none`, default `per_page`).
- **Visual theme switch** (`Sakurairo 磨砂定制主题` / `GitHub 原生默认主题`) with frosted-glass card, CORS-enabled custom light/dark CSS themes (`?sakurairo_giscus_css=light|dark&v=1.2.2`), code/math polish, and dark-mode `iframe` brightness fix.
- **v1.2.2 hint fix**: updated syntax hint to GitHub GFM Chinese-safe math syntax (`` $`x^2`$ `` and ```` ```math ````).

### 2. `Sakurairo Render Accelerator` — v1.0.0

Download: [`wordpress-plugin/sakurairo-render-accelerator.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-render-accelerator.zip) (source in [`wordpress-plugin/sakurairo-render-accelerator/`](wordpress-plugin/sakurairo-render-accelerator/)).

- **Parallel WP Githuber MD preload** (enabled by default): detects whether the current singular post contains KaTeX, Mermaid, or Prism code blocks, dynamically discovers hashed chunk/CSS filenames in `wp-githuber-md/build/` (cached via transient keyed on `filemtime`), and emits upfront `<link rel="stylesheet">` + `<link rel="modulepreload">` tags in `<head>` — collapsing the 4-hop runtime waterfall without editing WP Githuber MD.
- **Non-blocking Google Fonts** under **Settings → 渲染加速**:
  - `async_loli` *(default)*: mirrors `fonts.googleapis.com` → `fonts.loli.net` and loads asynchronously (`media="print" onload="this.media='all'"`) with `<noscript>` fallback.
  - `async_only`: keeps `fonts.googleapis.com` and loads asynchronously.
  - `keep`: leaves theme font tags untouched.
- **Recommended Cloudflare Cache Rule**: set **Edge Cache TTL = 1 month / Browser Cache TTL = 1 year** for `/wp-content/plugins/wp-githuber-md/build/*`.
