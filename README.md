# Paksoft SEO

**A free, open-source, lightweight SEO plugin for WordPress with a bring-your-own-AI assistant, built for Nginx, Redis and Cloudflare.**
It covers meta tags, schema (including WooCommerce, Local and Video), XML, News and Video sitemaps, IndexNow, redirects, an SEO audit, a bulk editor, readability, and Search Console data. AI can fill all of it using Claude, Gemini, OpenAI, OpenRouter (free models), Groq, Mistral, DeepSeek or Ollama. There is no Pro version and no upsells.

[![CI](https://github.com/araaqib/paksoft-seo/actions/workflows/ci.yml/badge.svg)](https://github.com/araaqib/paksoft-seo/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-7.4%E2%80%938.4-777bb4)
![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

## Why

All in One SEO Pro and Rank Math Pro charge for features many sites need: news and video sitemaps, redirects, 404 monitoring, advanced schema, WooCommerce and local SEO, Search Console stats and AI content tools (often with credit limits). Paksoft SEO puts all of these into one small plugin with no build step, and for AI you bring your own key, including free ones:

| | Paksoft SEO |
|---|---|
| Front-end CSS/JS | **0 bytes** |
| Options | 1 autoloaded row |
| Sitemaps | Served before the main query runs, cached in Redis, with ETag/304 and s-maxage for the CDN |
| Admin | Plain Settings API and small vanilla JS files (no React bundle, no jQuery, no build step) |

## Features

- **Zero setup:** on activation it detects the site type (shop, news, blog, business), logo, share image, social profiles, store address and previous SEO plugin, and applies recommended settings. Owner changes are never overwritten. With a free Gemini key the AI also writes homepage texts and fills missing titles/descriptions/keywords for existing content in the background.

- **AI Assistant:** 9 providers (Claude, Gemini, OpenAI, OpenRouter incl. `openrouter/free`, Groq, Mistral, DeepSeek, Ollama, any OpenAI-compatible URL). It can generate everything in one click (title, description, keywords, takeaways, FAQ, schema type), offer title/description options, review content with a score and suggestions, fill schema fields, suggest internal links with anchor text, write image alt text (vision), fill many posts in the bulk editor, run Autopilot on publish, and generate homepage SEO. Keys are encrypted (AES-256-GCM) and requests are rate limited.
- **Editor:** live preview, SEO and readability scores, multiple focus keywords, readability checks (Flesch, passive voice and transitions in English; sentence, paragraph and heading checks in all languages), and a block editor sidebar panel
- **Audit, Bulk editor, Search Performance (GSC via service account), GA4, Role manager, Multisite, WPML/Polylang**
- **Meta:** title and description templates, canonical, robots (`wp_robots` API), Open Graph, X Cards, verification tags
- **Schema:** connected JSON-LD `@graph` (Organization/Person, WebSite with SearchAction, WebPage variants, BreadcrumbList, Article/BlogPosting/**NewsArticle**, author Person with `sameAs`). It also covers Product, Event, Recipe, VideoObject, JobPosting, Course, SoftwareApplication, Review, Service and Book with editor fields; WooCommerce Product; LocalBusiness; and automatic VideoObject for embeds.
- **Sitemaps:** index, post types, taxonomies, authors, images, XSL view. Core `wp-sitemap.xml` is redirected.
- **News:** Google News sitemap (`/sitemap-news.xml`, 48 h window, 1,000 cap), full-content **News RSS** (`/feed/news/`, `media:content`), and a **News Sources** panel (Google News, Bing/Microsoft, Yandex, Naver, Flipboard, SmartNews, NewsBreak, Apple News, RSS readers)
- **IndexNow:** instant pings to Bing, Yandex, Seznam, Naver and Yep, with a virtual key file
- **Redirects:** 301/302/307/308/410/451, exact (cached) and regex (404-only), CSV import/export, 404 monitor, import from Rank Math / Redirection / AIOSEO Pro / Yoast Premium
- **Caching:** Redis/Memcached-aware namespace caching, HTTP cache headers, **Cloudflare API purge**, Nginx Helper purge, `paksoft_seo_purge_urls` action
- **AI Search:** Key takeaways (`abstract`), FAQ editor with FAQPage schema, Speakable, author `jobTitle`/`knowsAbout`, "last updated" date, an AI readiness check in the editor, separate AI *search* bots (allowed by default) vs *training* bots, optional `/llms.txt`
- **Migration:** import from Yoast, Rank Math and AIOSEO, with template variables converted
- **WP-CLI:** `wp paksoft flush | warm | import <yoast|rankmath|aioseo> | indexnow <url>... | ai [<id>...] [--limit=<n>] [--overwrite]`
- **Headless:** all meta registered with `show_in_rest`

## URLs

| URL | What |
|---|---|
| `/sitemap_index.xml` | Sitemap index |
| `/post-sitemap.xml`, `/page-sitemap2.xml`, `/category-sitemap.xml`, `/author-sitemap.xml` | Sub-sitemaps |
| `/sitemap-news.xml` | Google/Bing News sitemap |
| `/sitemap-video.xml` | Video sitemap |
| `/feed/news/` | News RSS for aggregators |
| `/{indexnow-key}.txt` | IndexNow key file |
| `/llms.txt` | AI summary (optional) |

## REST API

`pkseo/v1/ai/run` (POST `task`, `post_id`, optional `title`, `content`), `ai/apply`, `ai/models`, `ai/test`, `links`. All require the WordPress REST nonce and the matching capability.

## Server setup

### Nginx

Most configs work as-is. If yours serves `.xml` or `.txt` as static files, add the snippet in [`docs/nginx.conf`](docs/nginx.conf).

With **fastcgi_cache**, Paksoft SEO's `Cache-Control: s-maxage` headers are respected if you use `fastcgi_cache_valid` together with `fastcgi_ignore_headers` *not* including `Cache-Control`. If you run the **Nginx Helper** plugin, Paksoft SEO purges changed sitemap and feed URLs through it.

### Redis

Install any persistent object cache drop-in (for example *Redis Object Cache*). Paksoft SEO detects it with `wp_using_ext_object_cache()` and stores built sitemaps there. Invalidation bumps a version key, which is O(1) with no `KEYS *` scans.

### Cloudflare

1. Create an API token with only **Zone → Cache Purge** permission.
2. Settings → Performance & Cache → enable Cloudflare purge, then add the Zone ID and token.
3. Optional Cache Rule: `http.request.uri.path wildcard "*sitemap*.xml"` or `eq "/feed/news/"`, set to *Eligible for cache*, with Edge TTL set to *Use cache-control header*.

If you use Cloudflare's managed robots.txt, check that it doesn't replace the Sitemap lines Paksoft SEO adds.

## Development

```bash
git clone https://github.com/araaqib/paksoft-seo.git wp-content/plugins/paksoft-seo
cd wp-content/plugins/paksoft-seo
composer install          # dev tools only (PHPCS + WPCS)
composer lint             # php -l on every file
composer phpcs            # WordPress Coding Standards
```

No build step. Edit PHP, CSS or JS and reload.

### Structure

```
paksoft-seo.php          bootstrap + autoloader
includes/
  class-plugin.php        module loader
  class-options.php       settings (one option)
  class-cache.php         Redis/transient cache + HTTP cache headers
  class-context.php       resolves title/description/canonical/robots/image once per request
  class-head.php          <head> tags
  class-schema.php        JSON-LD graph
  class-sitemaps.php      XML + Google News sitemaps
  class-news-feed.php     /feed/news/
  class-indexnow.php      IndexNow
  class-purger.php        cache invalidation + Cloudflare + Nginx
  class-redirects.php     redirects + 404 log
  class-robots.php        robots.txt
  class-llms-txt.php      /llms.txt
  class-importer.php      Yoast / Rank Math / AIOSEO import (+ redirects)
  class-ai.php            AI providers, tasks, REST API, Autopilot
  class-ai-search.php     takeaways / FAQ / speakable output
  class-schema-types.php  rich-result types + fields
  class-video.php         video detection, schema, sitemap
  class-woocommerce.php   Product schema, shop noindex
  class-local-seo.php     LocalBusiness + [paksoft_local]
  class-images.php        alt fallback + AI alt
  class-gsc.php           Search Console (service-account JWT) + GA4
  class-cli.php           WP-CLI
  admin/                  settings, meta box, audit, bulk editor, performance, redirects UI
assets/                   admin.css, admin.js, ai.js, sidebar.js, sitemap.xsl
```

### Releasing to WordPress.org

Push a tag such as `1.0.1`. The `deploy.yml` workflow publishes to the WordPress.org SVN using the `SVN_USERNAME` and `SVN_PASSWORD` repository secrets. See [`docs/PUBLISHING.md`](docs/PUBLISHING.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Bug reports, translations and PRs are welcome.

## Credits

- **Author:** Atiq ur Rehman – [Paksoft](https://paksoft.org)
- Built with the assistance of [Claude](https://www.anthropic.com/claude) by Anthropic
- Website: [paksoft.org](https://paksoft.org)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
