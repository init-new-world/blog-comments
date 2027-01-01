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

## WordPress Plugin (Sakurairo) — v1.1.0

A ready-to-upload plugin is included under [`wordpress-plugin/sakurairo-giscus-comments.zip`](wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

### Features

- **Settings toggle** under **Settings → Giscus 评论** (`giscus` / `native` / `off`):
  - **`Giscus（GitHub Discussions）`** *(default)*: renders Giscus on posts (optionally also on Pages), decouples Giscus from WordPress's native `comments_open()` status, dequeues `comment-reply.js`, and blocks native comment submissions server-side (`wp-comments-post.php`, REST `/wp/v2/comments`, and XML-RPC `wp.newComment`) with HTTP `403`.
  - **`WordPress 原生评论`**: passes all WordPress/Sakurairo comment hooks through untouched.
  - **`全部关闭`**: disables both native comments and Giscus without CSS.
- **Admin Comments menu preserved**: never hides or removes WordPress's built-in **评论** menu so historical native comments remain accessible.
- **Theme sync**: automatically syncs Giscus light/dark mode with Sakurairo's `body.dark` class via `MutationObserver` + `postMessage`.

### Install / Upgrade

1. Install the [Giscus GitHub App](https://github.com/apps/giscus) and grant access **only** to `init-new-world/blog-comments`.
2. Download [`sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip).
3. In WordPress admin: **插件 → 安装插件 → 上传插件**, upload the `.zip` (when upgrading from v1.0.0, choose **用上传的版本替换当前版本**).
4. Switch modes anytime at **设置 → Giscus 评论**.
