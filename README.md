# blog-comments

GitHub Discussions comment store for **https://blog.finalize.ink** powered by [Giscus](https://giscus.app/zh-CN).

## Configuration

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

## WordPress Plugin (Sakurairo) — v1.2.1

A ready-to-upload plugin is included under [`wordpress-plugin/sakurairo-giscus-comments.zip`](wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

### Features

- **Mode switch** under **Settings → Giscus 评论** (`giscus` / `native` / `off`):
  - **`Giscus（GitHub Discussions）`** *(default)*: renders Giscus on posts (and Pages per policy below), decouples Giscus from WordPress's native `comments_open()` status, dequeues `comment-reply.js`, and blocks native comment submissions server-side (`wp-comments-post.php`, REST `/wp/v2/comments`, and XML-RPC `wp.newComment`) with HTTP `403`.
  - **`WordPress 原生评论`**: passes all WordPress/Sakurairo comment hooks through untouched.
  - **`全部关闭`**: disables both native comments and Giscus without CSS.
- **Per-page comment policy** (`per_page` / `all` / `none`, default `per_page`):
  - **`跟随各页面自身的「允许评论」开关（推荐）`**: honors each Page's own `comment_status` (e.g., open on `关于` and `友情链接`, closed on `功能测试`).
  - **`全部独立页面均启用 Giscus`** / **`独立页面全部不启用 Giscus`**.
  - Migrates seamlessly from legacy `sakurairo_giscus_enable_pages`.
- **Visual theme switch** under **Settings → Giscus 评论** (`Sakurairo 磨砂定制主题` / `GitHub 原生默认主题`):
  - Frosted-glass outer card aligned to Sakurairo (`max-width: 800px`, `16px` radius, `backdrop-filter: blur(14px)`, `Noto Serif SC` header, `GitHub Discussions ↗` pill link, animated loading indicator, and subtle Markdown/LaTeX syntax hint footer).
  - Custom CORS-enabled light & dark Giscus iframe themes served from `/?sakurairo_giscus_css=light|dark&v=1.2.1` (`transparent` canvas, slate-navy accent `#000863` / `#6b93f5`, `Noto Sans SC` + `Fira Code`, polished code blocks & `math-renderer` formula spacing, `12px` input/card radii, `999px` reaction pills).
  - Fixes Sakurairo's global `body.dark iframe { filter: brightness(0.8); }` dimming bug on the Giscus iframe.
- **Admin Comments menu preserved**: never hides or removes WordPress's built-in **评论** menu.
- **Live light/dark sync**: observes `body.dark` mutations via `MutationObserver` + `postMessage`.

### Install / Upgrade

1. Install the [Giscus GitHub App](https://github.com/apps/giscus) and grant access **only** to `init-new-world/blog-comments`.
2. Download [`sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip).
3. In WordPress admin: **插件 → 安装插件 → 上传插件**, upload the `.zip` (when upgrading, choose **用上传的版本替换当前版本**).
4. Configure mode, page policy, and appearance anytime at **设置 → Giscus 评论**.
