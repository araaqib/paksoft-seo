# Publishing Paksoft SEO

## 1. Before you publish

- **Name & slug:** search https://wordpress.org/plugins/ for "Paksoft SEO". If the name or slug `paksoft-seo` is taken, rename it: change the plugin header, the `Text Domain`, the folder name and `readme.txt`. The slug is fixed once your submission is approved. Don't use trademarks such as "Yoast", "Rank Math" or "Google" in the plugin name.
- The `Contributors:` field in `readme.txt` must be the WordPress.org username of the account that submits the plugin (currently `araaqib`).
- Test on a clean site with `WP_DEBUG` on, on PHP 7.4 and 8.3+, with and without Redis, behind Nginx and Cloudflare. Then update `Tested up to:`.
- Run [Plugin Check](https://wordpress.org/plugins/plugin-check/) on a test site and fix anything it reports.

## 2. GitHub

```bash
cd paksoft-seo
git init && git add . && git commit -m "Paksoft SEO 1.0.0"
git branch -M main
git remote add origin git@github.com:YOUR-ORG/paksoft-seo.git
git push -u origin main
```

Add topics such as `wordpress-plugin`, `seo`, `google-news`, `sitemap`, `indexnow`, `cloudflare`, `redis` and `nginx`.

## 3. WordPress.org

1. Build the zip (it excludes dev files via `.distignore`):
   `git archive --format=zip --prefix=paksoft-seo/ -o paksoft-seo.zip HEAD`
2. Submit at https://wordpress.org/plugins/developers/add/
3. A volunteer review usually takes a few weeks. Answer the review email from the same account.
4. After approval you get SVN access. Add `SVN_USERNAME` and `SVN_PASSWORD` as GitHub repository secrets.
5. Release: bump `Version` in `paksoft-seo.php`, `PKSEO_VERSION`, `Stable tag` and the changelog in `readme.txt`, then:
   `git tag 1.0.1 && git push --tags`. The **deploy** workflow publishes to SVN.

Screenshots and banners go in `.wordpress-org/` (`banner-1544x500.png`, `banner-772x250.png`, `icon-256x256.png`, `screenshot-1.png` …). The deploy action uploads them to SVN `/assets`.

## 4. Translations

After approval, translations are managed at translate.wordpress.org. To generate a POT locally:
`wp i18n make-pot . languages/paksoft-seo.pot`
