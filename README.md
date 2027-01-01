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

## WordPress Plugin (Sakurairo)

A ready-to-upload plugin is included under [`wordpress-plugin/sakurairo-giscus-comments.zip`](wordpress-plugin/sakurairo-giscus-comments.zip) (source in [`wordpress-plugin/sakurairo-giscus-comments/`](wordpress-plugin/sakurairo-giscus-comments/)).

It hooks `comments_template` on singular posts/pages with open comments and syncs Giscus light/dark mode automatically with Sakurairo's `body.dark` class via `MutationObserver` + `postMessage`.

### One-time setup

1. Install the [Giscus GitHub App](https://github.com/apps/giscus) and grant access **only** to `init-new-world/blog-comments`.
2. Download [`sakurairo-giscus-comments.zip`](https://github.com/init-new-world/blog-comments/raw/main/wordpress-plugin/sakurairo-giscus-comments.zip).
3. In WordPress admin: **Plugins → Add New → Upload Plugin**, upload and activate `Sakurairo Giscus Comments`.
