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

## WordPress Plugin (Sakurairo) — v1.2.0

A ready-to-upload plugin is included under [`wordpress-plugin/sakurairo-giscus-comments.zip`](wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

### Features

- **Mode switch** under **Settings → Giscus 评论** (`giscus` / `native` / `off`):
  - **`Giscus（GitHub Discussions）`** *(default)*: renders Giscus on posts (optionally also on Pages), decouples Giscus from WordPress's native `comments_open()` status, dequeues `comment-reply.js`, and blocks native comment submissions server-side (`wp-comments-post.php`, REST `/wp/v2/comments`, and XML-RPC `wp.newComment`) with HTTP `403`.
  - **`WordPress 原生评论`**: passes all WordPress/Sakurairo comment hooks through untouched.
  - **`全部关闭`**: disables both native comments and Giscus without CSS.
- **Visual theme switch** under **Settings → Giscus 评论** (`Sakurairo 磨砂定制主题` / `GitHub 原生默认主题`):
  - Frosted-glass outer card aligned to Sakurairo (`max-width: 800px`, `16px` radius, `backdrop-filter: blur(14px)`, `Noto Serif SC` header, `GitHub Discussions ↗` pill link, and animated loading indicator).
  - Custom CORS-enabled light & dark Giscus iframe themes served from `/?sakurairo_giscus_css=light|dark&v=1.2.0` (`transparent` canvas, slate-navy accent `#000863` / `#6b93f5`, `Noto Sans SC` + `Fira Code`, `12px` input/card radii, `999px` reaction pills).
  - Fixes Sakurairo's global `body.dark iframe { filter: brightness(0.8); }` dimming bug on the Giscus iframe.
- **Admin Comments menu preserved**: never hides or removes WordPress's built-in **评论** menu so historical native comments remain accessible.
- **Live light/dark sync**: observes `body.dark` mutations via `MutationObserver` + `postMessage`.

### Install / Upgrade

1. Install the [Giscus GitHub App](https://github.com/apps/giscus) and grant access **only** to `init-new-world/blog-comments`.
2. Download [`sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip).
3. In WordPress admin: **插件 → 安装插件 → 上传插件**, upload the `.zip` (when upgrading from an earlier version, choose **用上传的版本替换当前版本**).
4. Configure mode and appearance anytime at **设置 → Giscus 评论**.
