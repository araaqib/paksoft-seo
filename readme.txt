=== Paksoft SEO ===
Contributors: araaqib
Tags: seo, ai seo, xml sitemap, google news, schema
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free, lightweight SEO with a multi-provider AI assistant (Claude, Gemini, OpenAI, free models), schema, News sitemaps, redirects and Search Console.

== Description ==

Paksoft SEO is a 100% free and open-source SEO plugin. It gives you the features people usually pay for, with no upsells, no ads, no tracking and no lock-in. It is built for speed: no jQuery on the front end, no CSS or JS on the front end at all, a single autoloaded option, and every heavy output (sitemaps, feeds) is cached in your persistent object cache (Redis / Memcached) and served with CDN-friendly HTTP headers.

= Zero setup: activate and you are done =
You do not need to know SEO. When you activate the plugin it studies your site and configures everything itself:

* detects whether you run a shop, news site, blog or business site
* uses your logo, site name, share image and social profiles (found in your menus, widgets and theme settings)
* writes a homepage description from your main products or topics
* picks which pages, products and categories go into the sitemap and hides thin pages from Google
* turns on Google News, NewsArticle schema, local business schema (from your WooCommerce store address) and llms.txt where they fit
* tells you if Yoast, Rank Math or All in One SEO data was found, so you can import it with one click

The automatic setup works only with data already on your site. It never contacts an outside service, never imports data and never switches on a feature that sends data elsewhere. Those features (IndexNow, the AI assistant, Search Console, Analytics, Cloudflare purge) stay off until you turn them on yourself. Settings you change yourself are never overwritten.

Optional: paste a free Google Gemini key in the setup box and tick "Autopilot" if you want the AI to write your homepage title and description and fill missing SEO titles, descriptions and keywords for existing pages and products in the background.

= AI Assistant – bring your own AI (free or paid) =
Connect one AI provider and use it for every SEO task: per post, in bulk or automatically.

* **Providers:** Anthropic Claude, Google Gemini (free tier), OpenAI, **OpenRouter** (one key for hundreds of models, including free ones), Groq (free tier), Mistral, DeepSeek, **Ollama** (self-hosted and free) and any OpenAI-compatible endpoint (LM Studio, vLLM, Together, Azure…)
* **Generate all SEO in one click:** SEO title, meta description, focus keywords, key takeaways, FAQ and the best schema type
* **Suggestions:** 3 title and description options to pick from, plus an "AI review" with a score and concrete improvements for Google and AI answers
* **Schema fields filled for you** (Product, Recipe, Event, Job, Course …) using only facts from the article
* **Internal links:** related posts with natural anchor text
* **Image alt text** written by AI (vision models), on upload or from the Media Library
* **Bulk Editor:** fill missing titles/descriptions/keywords for many posts at once
* **Autopilot:** new posts published without SEO data get it filled in the background, and your own values are never overwritten
* **Homepage SEO** generated from your site's content
* Your own instructions (tone, words to avoid) added to every request
* API keys are stored encrypted. Nothing is sent to any AI service until you enable the assistant and click an AI button (or turn on Autopilot). Requests are rate limited per user to protect your API bill.

= Core SEO =
* SEO title & meta description templates for every post type, taxonomy and archive, with variables (`%%title%%`, `%%sitename%%`, `%%category%%` …)
* Per-post / per-term title, description, canonical, noindex, nofollow and social image
* Robots meta handled through the WordPress core `wp_robots` API (no duplicate tags), including `max-image-preview:large` and `max-snippet:-1` for Google Discover & Top Stories
* Canonical URLs with pagination support
* Open Graph (Facebook, LinkedIn, WhatsApp, Telegram, Discord) and X / Twitter Cards
* Site verification for Google, Bing, Yandex, Baidu, Pinterest and Facebook
* Editor SEO box with a live Google preview, length counters, SEO score and on-page keyword checks, including **multiple focus keywords** (works in the block editor, with a sidebar panel, and in the classic editor)
* **Readability analysis:** sentence and paragraph length, subheading distribution and repeated sentence starts (all languages), plus Flesch reading ease, passive voice and transition words (English)
* **SEO Audit** page: site score, settings problems, and posts missing descriptions/keywords/images, thin, duplicate-title or outdated content
* **Bulk SEO Editor** for titles, descriptions, keywords and noindex
* **Image SEO:** automatic alt text fallback from the image title or file name
* **Role manager:** choose who can change settings, edit post SEO and manage redirects
* Primary category selection
* Breadcrumbs: shortcode `[paksoft_breadcrumbs]` and template tag `paksoft_breadcrumbs()`

= Schema.org (JSON-LD) =
* One connected `@graph`: Organization or Person, WebSite with Sitelinks Search Box, WebPage / CollectionPage / ProfilePage / SearchResultsPage, ImageObject, BreadcrumbList
* Article, BlogPosting, **NewsArticle**, TechArticle and Report, with author Person and `sameAs` profiles (E-E-A-T)
* **Rich-result types with editor fields:** Product, Event, Recipe, VideoObject, JobPosting, Course, SoftwareApplication, Review, Service and Book
* **Automatic VideoObject** schema for YouTube, Vimeo and self-hosted videos
* **WooCommerce:** full Product schema (price, sale dates, stock, SKU, GTIN, brand, variations as AggregateOffer, ratings and reviews). WooCommerce's duplicate markup is switched off, and cart, checkout, account and filter URLs are noindexed.
* **Local SEO:** LocalBusiness (20+ types) with address, map coordinates, phone, opening hours and price range, plus the `[paksoft_local]` shortcode
* Filter `paksoft_seo_schema_graph` to add your own nodes

= XML sitemaps =
* Sitemap index at `/sitemap_index.xml` (`/sitemap.xml` and the core `/wp-sitemap.xml` are 301-redirected to it)
* Post types, taxonomies, authors and images
* **Video sitemap** at `/sitemap-video.xml`
* Works with **WPML** and **Polylang** (all languages included) and on **Multisite**
* Excludes noindexed, canonicalised and password-protected content automatically
* Styled XSL view for humans
* Served before the main WordPress query runs, cached in Redis and invalidated automatically when you publish

= News publishing =
* **Google News sitemap** at `/sitemap-news.xml`: articles from the last 48 hours, max 1,000, publication name & language, refreshed every 5 minutes. Bing News uses the same sitemap.
* **News RSS feed** at `/feed/news/`: full content, `media:content` images, categories and authors. Use it for Flipboard, SmartNews, NewsBreak, Naver, Feedly, Inoreader and other aggregators.
* **News Sources panel**: turn on the places you want to appear (Google News, Bing / Microsoft, Yandex, Naver, Flipboard, SmartNews, NewsBreak, Apple News, RSS readers). Paksoft SEO turns on what each one needs and links to its publisher portal.
* Exclude categories or single articles from news output

= Instant indexing =
* **IndexNow** for Bing, Yandex, Seznam, Naver and Yep (off by default, opt-in): pings on publish, update and delete. The key file is served automatically.

= Redirects & 404 =
* 301 / 302 / 307 / 308 / 410 / 451 redirects, exact or regex with `$1` back-references
* Exact rules are cached lookups, and regex rules only run on 404 pages, so normal pages stay fast
* 404 monitor with one-click "create redirect", auto-pruned
* CSV import/export, plus one-click import from **Rank Math, Redirection, All in One SEO Pro and Yoast Premium**

= Performance & server integration =
* Persistent object cache (Redis / Memcached) aware, with transient fallback
* `Cache-Control: s-maxage`, `stale-while-revalidate`, `ETag`, `Last-Modified` and `304 Not Modified` on sitemaps and feeds, so Nginx fastcgi_cache and Cloudflare can serve them from the edge
* **Cloudflare API purge** of sitemap, feed and post URLs when you publish (token with Cache Purge permission only)
* **Nginx Helper** integration (fastcgi / Redis page cache purge) and a copy-paste Nginx snippet
* Action `paksoft_seo_purge_urls` for any other cache plugin
* WP-CLI: `wp paksoft flush|warm|import|indexnow|ai`

= AI Search (Google AI Overviews, Bing Copilot, ChatGPT search, Perplexity) =
* **Key takeaways** box per post: shown at the top of the article and added to schema as `abstract`. AI answers often quote short summaries like this.
* **FAQ editor** with visible Q&A section and **FAQPage** schema
* **Speakable** schema for voice and AI assistants
* **Author signals:** job title, areas of expertise (`knowsAbout`), bio, photo and profile links in Person schema
* Optional **"Last updated"** date on refreshed articles
* **AI readiness check** in the editor: takeaways, questions answered, direct first paragraph, lists/tables, cited sources, author bio
* **Separate AI crawler controls:** AI *search* bots (ChatGPT search, Claude, Perplexity …) are allowed by default with a clear warning before blocking. AI *training* bots (GPTBot, ClaudeBot, Google-Extended, CCBot …) can be blocked without affecting search or AI answers.
* Optional `/llms.txt`
* Virtual robots.txt editor with automatic Sitemap lines

= Google Search Console & Analytics =
* **Search Performance** page: clicks, impressions, CTR and position with period comparison, top keywords and pages, **quick-win keywords** (positions 5–20) and **pages losing traffic**
* Connects with a Google service account, so no third-party server sits in the middle
* Google Analytics 4 tag (optionally skipping logged-in users)

= Migration =
* One-click import from **Yoast SEO**, **Rank Math** and **All in One SEO** (Tools tab, only when you click it): titles, descriptions, focus keywords, canonicals, robots, social images, primary categories and term SEO, with template variables converted in the imported texts only. Existing Paksoft SEO data is never overwritten.

= Credits =
* Developed by **Atiq ur Rehman** – [Paksoft](https://paksoft.org)
* Built with the assistance of [Claude](https://www.anthropic.com/claude) by Anthropic
* Website and support: [paksoft.org](https://paksoft.org)

= Developers =
* REST-exposed post & term meta (`_pkseo_title`, `_pkseo_desc` …) for headless builds
* Filters: `paksoft_seo_title`, `paksoft_seo_description`, `paksoft_seo_canonical`, `paksoft_seo_noindex`, `paksoft_seo_head_tags`, `paksoft_seo_schema_graph`, `paksoft_seo_breadcrumbs`, `paksoft_seo_sitemap_index`, `paksoft_seo_news_query_args`, `paksoft_seo_llms_txt`
* Development happens on GitHub. Pull requests are welcome.

== External services ==

Paksoft SEO does not phone home and has no tracking or telemetry. Activating it, and the automatic setup, contact no external server. The services below are used only after the site owner turns on the matching feature, and only the data listed is sent.

= IndexNow =
Used to tell search engines (Bing, Yandex, Seznam, Naver, Yep) that a URL changed so they recrawl it quickly. Off by default; turned on only by the owner – in the setup box, in the Indexing tab, or by choosing Bing, Yandex or Naver in the News Sources panel (which says so). When a post, page or term is published, updated or deleted, its URL, your site's host name and your IndexNow key (a random string that is also served from your own site) are sent to `https://api.indexnow.org/indexnow`. The shared endpoint is run by Microsoft Bing and forwards the URLs to the other participating search engines: [IndexNow documentation and FAQ](https://www.indexnow.org/faq) · [Microsoft Services Agreement](https://www.microsoft.com/servicesagreement) · [Microsoft Privacy Statement](https://privacy.microsoft.com/privacystatement)

= AI providers (AI Assistant) =
Used to write SEO titles, descriptions, keywords, FAQs, schema suggestions and image alt text. Off by default. Data is sent only to the single provider the owner selects and enters an API key for, and only when (a) the owner clicks an AI button, or (b) the owner switches on "Autopilot" (then for new posts when they are published, and once for existing posts without a description), or (c) the owner switches on AI alt text (then for newly uploaded images). Sent: the post title, excerpt and text (up to about 12,000 characters), category/tag names, site name, language, the owner's custom instructions and – for alt text only – the image file. The owner's API key is sent to that provider only.

* Google Gemini API (`generativelanguage.googleapis.com`) by Google: [Terms](https://ai.google.dev/gemini-api/terms) · [Privacy policy](https://policies.google.com/privacy)
* Anthropic Claude API (`api.anthropic.com`) by Anthropic: [Terms](https://www.anthropic.com/legal/commercial-terms) · [Privacy policy](https://www.anthropic.com/legal/privacy)
* OpenAI API (`api.openai.com`) by OpenAI: [Terms](https://openai.com/policies/services-agreement/) · [Privacy policy](https://openai.com/policies/privacy-policy/)
* OpenRouter (`openrouter.ai`) by OpenRouter Inc.: [Terms](https://openrouter.ai/terms) · [Privacy policy](https://openrouter.ai/privacy)
* Groq (`api.groq.com`) by Groq Inc.: [Terms](https://groq.com/terms-of-use/) · [Privacy policy](https://groq.com/privacy-policy/)
* Mistral AI (`api.mistral.ai`) by Mistral AI: [Terms](https://legal.mistral.ai/terms/commercial-terms-of-service) · [Privacy policy](https://legal.mistral.ai/terms/privacy-policy)
* DeepSeek (`api.deepseek.com`) by DeepSeek: [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html) · [Privacy policy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* Ollama or a custom OpenAI-compatible endpoint: data goes only to the server address the owner enters (for example a server the owner runs); no third party is involved unless the owner chooses one.

= Google Search Console API =
Used to show clicks, impressions and positions inside WordPress. Off until the owner uploads a Google service-account key and enters a property. A signed token request is sent to `oauth2.googleapis.com`, then Search Analytics queries for that property (date range, dimensions) are sent to `www.googleapis.com`. Provided by Google: [Google APIs Terms of Service](https://developers.google.com/terms) · [Privacy policy](https://policies.google.com/privacy)

= Google Analytics 4 =
Off until the owner enters a GA4 Measurement ID. Then Google's gtag.js script is loaded from `www.googletagmanager.com` on the public pages of the site (never in wp-admin; optionally not for logged-in users), and visitors' browsers send page views to Google Analytics. Site owners are responsible for any cookie consent their visitors need. Provided by Google: [Terms](https://marketingplatform.google.com/about/analytics/terms/us/) · [Privacy policy](https://policies.google.com/privacy)

= Cloudflare API =
Used to purge the Cloudflare cache when content changes. Off until the owner enters a Cloudflare Zone ID and API token. The URLs to purge, the Zone ID and the token are sent to `api.cloudflare.com`. Provided by Cloudflare, Inc.: [Terms](https://www.cloudflare.com/website-terms/) · [Privacy policy](https://www.cloudflare.com/privacypolicy/)

= Links only (no data sent) =
The News tab and the setup box contain plain links to publisher portals and sign-up pages (Google Publisher Center, Bing Webmaster Tools, Yandex Webmaster, Naver Search Advisor, Flipboard, SmartNews, NewsBreak, Apple News Publisher, Feedly, Google AI Studio). The plugin does not connect to these services; they open only if the owner clicks them. YouTube/Vimeo video URLs found in your own content are written into your schema and video sitemap but are not fetched.

== Installation ==

1. Install from Plugins → Add New (search "Paksoft SEO"), or upload the zip.
2. Activate, then open the Paksoft SEO menu. Paksoft SEO configures your site automatically from your own site data and shows what it did under Paksoft SEO → Settings → Status. Nothing else is required.
3. Optional: turn on IndexNow and/or connect a free Google Gemini key in the "Automatic setup" box (see External services).
4. Moving from another SEO plugin? Click Import in the Tools tab, then deactivate the old plugin.
5. On Nginx: if virtual files return 404, add the snippet from Settings → Performance & Cache.

== Frequently Asked Questions ==

= Is it really free? =
Yes. Every feature is in this plugin under the GPL. There is no Pro version.

= My sitemap returns 404 on Nginx =
Your server block probably serves `*.xml` as static files. Add the snippet shown under Settings → Performance & Cache (it uses `try_files $uri /index.php?$args;`), then reload Nginx. Also visit Settings → Permalinks once to refresh rewrite rules.

= How do I get into Google News? =
Enable the News sitemap, submit `/sitemap-news.xml` in Google Search Console, and make sure your articles show clear dates, author bylines and contact information. Google decides inclusion automatically. Publisher Center is optional.

= What about Bing News? =
Bing PubHub no longer accepts new applications, and Bing now discovers news automatically. Verify your site in Bing Webmaster Tools, submit both sitemaps and enable IndexNow.

= Does it work with Redis Object Cache, LiteSpeed, WP Rocket, Cloudflare APO? =
Yes. Caches are stored in whatever object cache is installed. Hook `paksoft_seo_purge_urls` to purge other page caches.

= Does it help me appear in Google AI Overviews and ChatGPT answers? =
It removes the technical blockers and gives AI systems clear signals: large snippets allowed, AI search bots allowed, Key takeaways, FAQ, author expertise and freshness in schema, plus IndexNow for Bing (which powers Copilot and ChatGPT search). No plugin can guarantee AI citations. AI answers mostly cite pages that already rank well and answer the question clearly.

= Which AI should I choose? Is there a free one? =
Free options: **Google Gemini** (free tier key from Google AI Studio), **OpenRouter** with the model `openrouter/free`, **Groq** (free tier), or **Ollama** on your own server (completely free and private). Claude and OpenAI are paid per use, and the cost for SEO tasks is usually a fraction of a cent per post. Free tiers have rate limits, and some providers may use free-tier data to improve their models, so check their terms. Always review AI text before publishing.

= Is the Claude API free? =
No. The Claude chat app and the Claude API are separate products, and the API is billed per use. You can still reach Claude models through OpenRouter with one key.

= Will it slow down my site? =
No. The front end only outputs a few meta tags and one JSON-LD script. No front-end CSS or JS is loaded. All AI features, the audit, Search Console and the bulk editor run only in the admin area, and their code is not loaded on the front end.

== Screenshots ==

1. Dashboard with health checks and your SEO URLs
2. AI Assistant settings: choose a free or paid provider
3. Editor SEO box with AI buttons, Google preview, SEO and readability scores
4. Bulk SEO Editor with AI fill
5. SEO Audit
6. Search Performance (Google Search Console)
7. News sources panel
8. Redirects and 404 monitor

== Changelog ==

= 1.0.2 =
* Privacy: the automatic setup no longer switches on IndexNow or imports data from other plugins; both are opt-in buttons now.
* Privacy: background AI writing runs only when the owner switches on Autopilot.
* Google Analytics is loaded with wp_enqueue_script.
* Stricter sanitization of settings, server variables and the Search Console key.
* Importing from Rank Math/Yoast converts variables only in the imported texts.
* Admin styles scoped to the plugin; the setup notice shows once on the Plugins screen.
* Readme: full External services documentation.

= 1.0.1 =
* New: zero setup. On activation the plugin detects the site type, logo, share image, social profiles, store address and previous SEO plugin, and applies recommended settings without overwriting owner choices.
* New: optional free AI connect (Google Gemini) that writes homepage texts and fills missing SEO titles, descriptions and keywords for existing content in the background.
* Fix: the video sitemap is only listed when the site has videos.

= 1.0.0 =
* Initial release: AI assistant (9 providers), schema (articles, 10 rich-result types, WooCommerce, Local, Video), XML/News/Video sitemaps, News RSS, IndexNow, redirects & 404 monitor, SEO audit, bulk editor, readability, Search Console & GA4, role manager, Yoast/Rank Math/AIOSEO import, multisite.
