=== Hiperlink SEO ===
Contributors: hiperlinkdigital
Tags: redirect, broken links, internal links, hreflang, 404
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.20
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight SEO: titles, meta, sitemaps, schema and breadcrumbs, Yoast and Rank Math import, redirects, 404 log, broken links, hreflang.

== Description ==

Hiperlink SEO is a free, lightweight technical SEO plugin for WordPress: a redirect manager with a 404 log, a broken link checker, internal link suggestions and orphan pages, hreflang fixes for Polylang and a maintenance mode that keeps your rankings. It works alongside your SEO plugin (Rank Math, Yoast SEO), fixing what site audits report and SEO plugins leave out. Each fix is a separate module under Settings > SEO. Only the maintenance preview link sets a cookie. Two choices, both off until you turn them on, contact outside services: the IndexNow module and the broken link checker's checks of links to other sites.

= Why Hiperlink SEO =

* **No weight for visitors**: with the default modules, +0 database queries on an uncached page (under 300 KB of memory in our measurements) and no script, stylesheet or inline JavaScript.
* **Heavy work in the background**: the link index is built in small WP-Cron batches.
* **What's free stays free.** No account, no cloud, no upsells; no ads or tracking. A module that is off is not loaded, and deleting the plugin removes everything it stored.

**Works with:** Rank Math and Yoast SEO, Polylang, WooCommerce, the Redirection plugin (import), Elementor and WPBakery.

= Titles, meta, sitemaps and schema (off by default) =

Six modules replace Yoast SEO or Rank Math: titles and meta, social tags, schema, sitemaps, breadcrumbs and an import. They print nothing while another SEO plugin is active. Local business adds your address and opening hours to the schema, and Bulk editing shows all titles and descriptions on one screen or in a CSV file. Source when copying adds the page address after longer text copied from a page.

= Redirects and 404 log (on by default) =

A free WordPress redirect plugin inside Hiperlink SEO: 301 redirects, 302 and 307 temporary redirects and 410 Gone, a 404 log, and import from the Redirection plugin and Rank Math. It adds a 301 by itself when the address of a published page changes.

* **Manual redirects**: from a path on your site to a path or a full address. Case and a trailing slash do not matter. A source with a query string, such as `/page/?id=5`, answers only that query string; you choose whether the query string of a request (for example `?utm_source=`) is passed on to the target (off by default).
* **Regex redirects**: a regular expression with capture groups, for example `^/blog/(.*)$` to `/news/$1`. Captures fill in the path of the target, never the site address, and a pattern that would take too long on a long address is refused when you save it.
* **410 Gone**: tells search engines that a page was removed on purpose and is not coming back, a clearer signal than a 404. Visitors see your theme's 404 page.
* **Automatic 301 redirects**: when you change the slug or the parent of a published post, page, product, category or tag, the old URL redirects to the new one, including every child page below a page you moved. Drafts get none.
* **No redirect chains or loops**: a target that is itself redirected is followed to the end (A to B, then B to C, becomes A to C), a rule that would lead back to its own source is refused, and changing a slug back removes the redirect from the address that is live again.
* **404 log**: the addresses that answer "404 Not Found", grouped by path, with how often (in all and by search engine crawlers) and when they were last requested, sortable, and a "Redirect this" button. Only the path is stored: no IP addresses, browsers, query strings or referrers. Paths only scanners ask for are not logged; the newest 500 paths are kept.
* **Fast**: the redirect check runs before WordPress parses the request or queries any posts. With no redirects it makes no database query, regex rules are read from one cached option, and an exact URL takes one indexed lookup.
* **Import and export**: import from the Redirection plugin and Rank Math's Redirections module, import and export CSV, and copy the same redirects as Apache `.htaccess` rules (RedirectMatch) or an nginx snippet. The plugin never writes server configuration.
* **Plays well with others**: the tab warns you when another redirect manager is active, so the same URL is not managed twice.

= Internal links and orphan pages (off by default) =

An internal linking plugin that works out everything on your own site, without outside services or AI APIs. When you turn it on, it indexes the links in your published content (including pages built with Elementor and links in WPBakery buttons) in small background batches (or at once with `wp hiperlink-seo links index`) and keeps the index up to date whenever content is saved.

* **Orphan pages (not linked from content)**: indexable pages that no other content links to. Links in content and menus count; links the theme prints do not. Home pages, the privacy policy and WooCommerce's cart, checkout and account pages are left out. With Polylang, each page shows its language.
* **Link counts**: for every post, how many posts link to it and how many internal and external links it has, sortable by incoming links.
* **Internal link suggestions while you write**: a panel in the block editor (and a box in the classic editor) lists related published posts in the same language that the post does not link to yet. A post is suggested when its focus keyword (from Rank Math or Yoast SEO), its title or a two-word phrase of its title or slug appears in your text, in any inflection, or when its title shares rare words your text uses often; words that most titles share count for little. One click copies the link or inserts it below the selected block.
* **Auto-linking** (off until you add phrases): chosen phrases become links when a post is shown, at most a few per post, never inside headings, existing links, buttons or code, never to the page itself and, with Polylang, only in posts of the target's language. The saved content is not changed.

A light, free alternative to the link suggestions of Link Whisper and similar tools: the suggestions are worked out when you ask for them, in the editor, and visitors never load anything from this module.

= Broken link checker (off by default) =

Finds broken internal links from the same link index, without loading a single page:

* links to a page that does not exist, a missing file in the uploads folder, a page that was deleted, is in the trash or is not published;
* links that go through a redirect (an old address after a slug change), so you can link to the final page directly.

Each finding has a quick fix: edit the post, or create a redirect with the Redirects module. A dashboard widget shows the count. Media served from a CDN or cloud storage (WP Offload Media and similar) are not reported as missing.

Checking links to other sites is a separate choice, off by default, because your server then requests each linked address itself, at most once a second per site, in the background.

= Maintenance mode and coming soon page (off by default) =

A WordPress maintenance mode that keeps your rankings. While you work on the site, visitors see a simple page, and search engines get the status code they expect:

* **Maintenance**: 503 Service Unavailable with `Retry-After` (1 to 72 hours). Search engines treat it as a short break, come back later and keep the pages in their index.
* **Coming soon, 200 with noindex**: for a new site that search engines may already see but should not index yet.
* **Coming soon, 503**: for a new site that search engines should not see at all until launch.

Logged-in users with the role you choose (editors and administrators by default) see the real site, with a red notice in the admin bar. A **secret preview link** (valid 1, 3, 7 or 30 days, revoked with one click) lets a client see the real site without an account.

Feeds, sitemaps and anonymous REST API requests answer 503 while a mode is on; robots.txt, the login page and WP-Cron work as usual. Page caches do not keep the maintenance page. The page itself is plain HTML with your title, text and an optional logo, in your theme's colours, with no script.

= Hreflang check for Polylang =

On by default when Polylang is active (without Polylang the module stays off and is greyed out with "Needs Polylang"). Polylang links every translation with hreflang, also translations that your SEO plugin keeps out of search engines. Site audits then report hreflang errors such as "hreflang to non-canonical" or "hreflang to a noindex page", and search engines ignore those language pairs. This module fixes the hreflang tags before Polylang prints them:

* A link to a translation that is set to noindex, has a canonical URL pointing at another page, is protected with a password or is not published is removed. The language switcher still shows it.
* A page that is itself noindex or canonicalised to another page gets no hreflang tags at all.
* A page left with only its own language gets no hreflang tags, instead of a lone self-reference.
* It reads the robots and canonical settings of Rank Math and Yoast SEO, for posts, pages and category and tag archives, including Rank Math's "noindex empty archives".

The module's tab is a multilingual SEO report for your site: published pages whose translation is hidden from search engines (and why), pages without a language, and pages that miss a translation in one of your languages, each with a link to the editor.

= Hreflang x-default for Polylang =

On by default when Polylang is active. Polylang adds `hreflang="x-default"` only on the front page, and only when it detects the visitor's language. This module adds `x-default` to every group of translations, pointing at the language you choose (or Polylang's default). A page without a translation in that language gets none, and an x-default Polylang adds itself is left as it is.

= Sitemap refresh for Rank Math =

On by default when Rank Math is active (without it the module stays off and is greyed out). Rank Math clears its saved sitemaps only after changes made in the dashboard or by WP-Cron, so posts saved through the REST API, WP-CLI, a server cron or front-end forms leave the sitemap out of date. The module clears the sitemap types Rank Math would, once per request, through Rank Math's own cache functions. Its tab shows the last refresh and has a button that clears the whole sitemap cache.

= IndexNow (off by default) =

IndexNow tells Bing, Yandex, Seznam, Naver and the other search engines that use it that a page was published, updated or removed, so they can crawl it at once. Rank Math has IndexNow built in; this module is for sites with Yoast SEO, another SEO plugin or none.

* Sends the URL when you publish or update a post, page or product (also from WP-CLI or a server cron), and the old URL when you unpublish, trash, delete or rename it.
* Never sends content that is noindex, protected with a password or not published.
* Sends once per request, skips a URL sent less than a minute ago, and serves its own key file.
* Sends nothing from a staging, development or local site (WP_ENVIRONMENT_TYPE), or from a site that discourages search engines.
* Steps aside when Rank Math's Instant Indexing module is on.

The tab shows the key file, the last answer from IndexNow and a test button.

The plugin is made by [Hiperlink Digital](https://hiperlink.digital/), a web agency from Croatia that does technical SEO and builds websites.

== External services ==

Two choices, both off until you turn them on, make requests outside your site. A third only writes addresses of an outside service into your pages.

**Checks of links to other sites** (Broken link checker): your server requests each address that your published content links to (HEAD, or GET when the site does not answer HEAD), to see whether it still works. Only the linked sites receive these requests, as when a visitor opens the link; nothing is sent to us.

**IndexNow**: the module connects to the IndexNow API at https://api.indexnow.org/indexnow, which passes the URLs on to the search engines that take part in IndexNow (Microsoft Bing, Yandex, Seznam, Naver and others).

* What is sent: your site's host name, the IndexNow key made on your site, the address of its key file and the addresses of the pages that changed.
* When: at the end of a request in which content was published, updated, unpublished, trashed, deleted or renamed, and when you press "Send the home page now". Never from a site marked as staging, development or local, one that discourages search engines, or one with a local host name.
* Nothing about your visitors or users is sent.

IndexNow terms: https://www.indexnow.org/terms

**YouTube addresses in structured data** (Schema, Videos): for a YouTube video embedded in a post, the structured data names the video's thumbnail at i.ytimg.com and its player at www.youtube.com. These are only addresses written into the page; the plugin makes no request to YouTube and sends it nothing. The video itself is embedded by WordPress or your editor, not by this plugin.
Microsoft privacy statement: https://privacy.microsoft.com/privacystatement

**Addresses that are only printed, never requested**: when you enter an X (Twitter) username on the Social tab, the Schema module names your profile, https://x.com/your-username, among the profiles of your organisation in the structured data of your pages. The plugin does not contact x.com or any other site for this.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the `hiperlink-seo` folder to `/wp-content/plugins/`, and activate it.
2. Review the modules under Settings > SEO. Redirects is on and, apart from logging addresses that answer 404, makes no database query until you add a redirect; the hreflang modules need Polylang, the sitemap refresh needs Rank Math, and Internal links, Broken link checker, Maintenance and IndexNow are off until you turn them on.
3. For x-default, choose the language under Settings > SEO > Hreflang x-default; without a choice it uses Polylang's default language.

== Frequently Asked Questions ==

= Does it slow down my site? =

No. With the default modules, visitors' pages get no extra database queries and no scripts or styles, and the plugin takes about 150 KB of memory per page view (about 275 KB with Polylang and Rank Math, when all four default modules work; measured without opcache, which lowers both). Code that only saving content, a 404 or the dashboard needs is loaded only then. Once you add redirects, a request costs one indexed lookup; only a 404 and a served redirect write one row. The link index and link checks run in the background.

= Is it free? =

Yes. Every module described here is in this plugin, with no locked features and no upsell notices.

= Does it work with WPML? =

Not yet. The hreflang modules and the language of link suggestions use Polylang. The other modules work on any site, with or without a multilingual plugin.

= Which plugins is it tested with? =

Rank Math and Yoast SEO (each on its own), Polylang, WooCommerce (products, product categories and the shop page in redirects and the broken link checker) and the Redirection plugin next to the Redirects module. Where Redirects and another redirect manager both have a rule for the same address, Hiperlink SEO answers first, with one redirect.

= Does it work on large sites? =

Yes. On a test site with 5,000 posts and 25,000 links, the link index was built by one WP-Cron run of about 16 seconds, the admin lists load in about half a second with paging, the Hreflang check reads its pages and their translations in a few queries however many there are, and visitors' pages get no extra database queries from the default modules.

= Does maintenance mode hurt SEO? =

Not for a short break. The module answers 503 with Retry-After, which tells search engines the site is down for maintenance and when to come back, so they keep your pages in the index. Keep the break short: a site that answers 503 for days can start to lose pages.

= Should a coming soon page use 200 or 503? =

Use 503 when search engines should not see anything before launch. Use 200 with noindex when you want them to find the domain but not index the page yet; at launch the noindex goes away with the mode.

= How do I find orphan pages in WordPress? =

Turn on Internal links and open Settings > SEO > Internal links. Once the link index is built, the first view, "Not linked from content", lists every published, indexable page that no other post or page links to in its content. Link to each one from a related post; the editor panel suggests where.

= Does the broken link checker slow down my site? =

No. Internal links are checked from the link index, which is built in small background batches and updated when you save content; no page is loaded and visitors' requests do nothing. Links to other sites are checked only when you turn that on, in the background, with at most one request a second to the same site.

= Are the link suggestions made by AI? =

No. They are worked out on your own site from titles, focus keywords and the words in your text, only when you press the button in the editor. No text leaves your site.

= The link index is not complete yet. =

It is built in batches by WP-Cron, and faster while a module tab is open. On a site where WP-Cron runs from a server cron, the next batch runs at its next start. With WP-CLI, `wp hiperlink-seo links index` builds it at once.

= Can it replace the Redirection plugin? =

For most sites, yes: 301, 302, 307 and 410 redirects, regex redirects, automatic redirects when a URL changes and a 404 log, with an import of your Redirection rules. It has no conditional redirects (by login, browser, cookie or referrer) and no hit log per visitor; those rules are skipped by the import and counted, so you can see what was left out.

= Can I import redirects from Redirection or Rank Math? =

Yes. Each redirect from the Redirection plugin keeps how Redirection matched the query string, letter case and trailing slash, its target and its hit count, so no redirect answers more addresses than before. Rank Math's redirects are imported from its Redirections module; while that module is off its saved redirects are not in use, and the tab asks before importing them. Both plugins may be switched off for the import. Redirects to other sites in a CSV file are imported only when you tick the box for them.

= Can I use it next to another redirect manager? =

When Rank Math's Redirections, the Redirection plugin or Yoast SEO Premium's redirect manager is active, the Redirects tab warns you, so the same URL is not managed twice, and it says so when Rank Math's 404 Monitor logs the same 404s.

= How does it check links to other sites? =

Only when you turn that on. Your server requests each linked address itself: a HEAD request (GET when a site does not answer HEAD), at most one request a second to the same site, in small background batches, again every 7 days, with the user agent "Mozilla/5.0 (compatible; WordPress link check)". Results show broken links (404, 410, server errors, unreachable sites) and links a site refused, which may still work in a browser.

= How do I fix 404 errors in WordPress? =

Turn on Redirects and open Settings > SEO > Redirects > 404 log. It lists the missing addresses with how often they are requested, in all and by search engine crawlers. Sort by "Search engines" to see first the addresses Google and Bing keep asking for. Scanners sometimes send a crawler's name too, so read that column next to the path. Press "Redirect this" to send one to the right page with a 301, or answer it with 410 if the page is gone for good.

= Should I use 410 or 404 for a deleted page? =

Both tell search engines the page is not there. 410 Gone says you removed it on purpose, so use it for pages that will not come back. Use a 301 instead when another page now covers the same topic.

= Does the redirect manager slow down my site? =

No. Without any redirects it makes no database query. With redirects, a request costs one indexed lookup before WordPress loads posts, and regex rules are matched from one cached option. Only a 404 and a served redirect write to the database (one row each).

= My redirect does not work. =

A page cache may still serve the old page: clear it after adding a redirect. Rules in the web server (.htaccess or nginx) and other redirect plugins answer before or next to this one; the tab warns about the plugins it knows. Redirects apply to visitors' front-end requests, not to the dashboard, the REST API or files that exist on the server.

= Does it replace my SEO plugin? =

It can, but it does not have to. By default it adds technical SEO fixes that Rank Math, Yoast SEO and Polylang leave out, and works next to them. To replace them, turn on the six SEO modules (titles and meta, social sharing, schema, sitemaps, breadcrumbs and the import), import the data on the Import tab and deactivate the other plugin: until then those modules print nothing.

= How do I add my business address and opening hours for Google? =

Turn on the Schema and Local business modules, fill in the Local business tab and check your home page with Google's Rich Results Test. The organisation in the structured data becomes a local business of the kind you choose, with the address, phone, opening hours and map location. Keep them the same as in your Google Business Profile.

= Can I edit the titles and descriptions of many pages at once? =

Yes, with the Bulk editing module: a table per post type or taxonomy, or a CSV file. A semicolon separates the columns when the site's language writes decimals with a comma (as Croatian Excel expects), and the file starts with a byte order mark so Excel shows č, ć, ž, š and đ. The import also reads files saved in Windows-1250. A cell that starts with =, +, - or @ is exported with an apostrophe in front, so a spreadsheet does not run it as a formula.

= Can it add a link to my page when someone copies my text? =

Yes, with the Source when copying module. When a visitor copies at least 40 characters (you choose how many) from a published post or page, a blank line, "Source:" and the page address are added after the text, and in the formatted copy the address is a link. Text copied from forms is left as it is, and logged-in users copy without it unless you choose otherwise. It is one small script without tracking or requests. Most social networks and forums make such links nofollow, so treat it as credit for your text, not as link building.

= How do I find hreflang errors on my site? =

Open Settings > SEO > Hreflang check. It lists the pages whose translation is noindex, canonicalised elsewhere, password protected or not published, which are the usual causes of hreflang errors in site audits, and the pages that miss a translation. The module already removes the faulty hreflang links; the list shows what to publish or change if you want the pages linked.

= Why does a page have no hreflang tags any more? =

Either the page itself is not indexable (noindex or a canonical URL pointing at another page), or none of its translations is indexable. Search engines ignore hreflang on such pages, so no tags is the correct result.

= Which language should x-default point at? =

The one that serves visitors best when their language is missing. For most sites that is English, even when English is not the default language.

= Why is my Rank Math sitemap not updating? =

Rank Math clears its saved sitemaps only after changes made in the dashboard. Posts saved through the REST API, WP-CLI or a server cron leave the old sitemap in place. Keep the Sitemap refresh module on, or press "Clear the sitemap cache now" on its tab once.

= I use Yoast SEO. Do I need the sitemap refresh? =

No. Yoast SEO builds its sitemaps on each request unless a sitemap cache is turned on, and clears that cache on every kind of change; WordPress's own sitemaps are built on each request too. The module clears the sitemaps Rank Math saves, so it only acts while Rank Math makes the sitemaps.

= Does IndexNow help with Google? =

No. Google does not use IndexNow. It helps Bing, Yandex, Seznam, Naver and the other search engines that take part. For Google, keep your sitemap up to date, which the sitemap refresh module does for Rank Math.

= Why is IndexNow not sending anything? =

The IndexNow tab says why: Rank Math's own IndexNow is on, the site is not marked as production (`WP_ENVIRONMENT_TYPE`), search engines are discouraged under Settings > Reading, or the address is local. Developers can change this with the `hiperlink_seo_indexnow_blocked` filter.

= How do I check the hreflang tags? =

Open a translated page, view the page source and look for `<link rel="alternate" hreflang=` in the head.

= Can visitors or scanners tell that the site uses this plugin? =

Not in quiet mode, which the "Hide footprints" module of Hiperlink Security turns on for all Hiperlink plugins. That module also keeps the plugin's readme and folders from answering, which a plugin cannot do for itself.

In quiet mode nothing visitors can see names this plugin. The maintenance preview link gets a cookie and a parameter, and the maintenance notice in the admin bar (which authors also see on the site) an id and a class, whose names are made from your site's secret keys, redirects say `X-Redirect-By: WordPress`, the REST error during maintenance has a plain code, and the editor's link suggestions route is registered only for logged-in users, so `/wp-json/` does not list it to visitors. Redirects, the 404 log, hreflang and IndexNow leave no name in pages or headers anyway. Quiet mode is on when the "Hide footprints" module of Hiperlink Security is on, or when you add `define( 'HIPERLINK_QUIET', true );` to wp-config.php (`false` there keeps it off). Changing the mode, or the site's keys, ends an open preview: the client opens the preview link again. The dashboard is never hidden.

= Which languages does it come in? =

English. Every text in the settings and every word it prints for visitors ("Page 2 of 5" in titles, "Home" in breadcrumbs) can be translated, for example with Loco Translate or through translate.wordpress.org.

= Does it work with Polylang and a domain or subdomain per language? =

Polylang with the language in the address (example.com/en/) is supported. With a subdomain or a separate domain per language (en.example.com, example.de), redirects, the link index and IndexNow see only the main domain, so links and redirects on the other addresses are not handled.

== Screenshots ==

1. The Modules screen: a status card with the 404 errors and broken links, and a switch for each module.
2. Broken links lists internal links to missing pages, with a fix for each.
3. Redirects shows each rule with its type and how often it was used.
4. The 404 log keeps only the path, the count (in all, and from search engine crawlers, by their user agent, which is compared and not stored) and the last visit.
5. Internal links lists orphan pages that no other page links to.

== Changelog ==

= 1.0.20 =
* Automatic redirects: a post moved out of Published (draft, pending, private, trash) gets no redirect, and saving it no longer leaves its old address for the next save in the same request; a redirect someone made for the old address is never replaced by an automatic one.

= 1.0.19 =
* Sitemap addresses come from WordPress (get_sitemap_url()), so they are right with plain permalinks too; the link checks find theme and plugin files where WP_CONTENT_DIR and WP_PLUGIN_DIR put them; a redirect source is sanitized by its own function.
* VideoObject for YouTube videos embedded in posts and pages (an iframe, an embed block, the [embed] shortcode or an address alone on its line; up to three per page), with the page's title, description and date and YouTube's thumbnail; nothing is fetched from YouTube. On by default, Schema > Videos.
* Links to other sites in the content can open in a new tab (Titles and meta > General, off by default): target="_blank" with rel="noopener", links with a target of their own left alone. The import from Rank Math carries over its "Open external links in new window".
* Thin pages (Titles and meta), four rules, each off until you turn it on: terms with fewer posts than a number you set (2 by default), the author archive while all posts have one author, attachment pages, and posts (not pages or products) with fewer words than a number you set (50 by default). Pages they hide get noindex and are left out of the sitemaps; a page's own robots "index" still wins, and the screen shows how many pages each rule hides.
* Sitemaps leave out a post type or taxonomy hidden from search engines even when its sitemap box was ticked (an import could list 65 noindex tags); the box shows why.
* Sitemap lastmod: the later of the last change and the publication, so a scheduled post changed before it went out has its publication date.
* og:image:alt without an alt text on the image: the title of the post (the site's name for the default image), not the image's file name.
* A static front page without a featured image shares the default image before the first image of its content.
* The posts page (latest posts on a page of their own) is a CollectionPage in the structured data, without an Article.
* Breadcrumbs: the posts page is in a post's trail only while the front page is a static page, as in Yoast SEO.
* New variable %excerpt_only%: the excerpt written for the post, else nothing (Yoast SEO's and Rank Math's variable of that name are imported as it).
* Import from Rank Math: "Primary Taxonomy: off" leaves the category out of the trail; an empty description template becomes %excerpt_only% and an empty home description with the latest posts the tagline, as Rank Math prints them.
* Another SEO plugin counts as active only while its files are installed: a stale entry left in the active plugins no longer pauses the modules.

= 1.0.18 =
* Automatic description (%excerpt%) as Yoast SEO makes it: the start of the whole text, about 156 characters, not only a short first paragraph; a space where paragraphs and list items meet. After an import from Rank Math: the first paragraph, as Rank Math (a setting under Titles and meta).
* The featured image is shared in the size Yoast SEO picks (the largest of full, large and medium_large within 2000 pixels and 2 MB), so a large upload is not shared at 2560 pixels. After an import from Rank Math: full size, as Rank Math (a setting under Social).
* Import from Yoast SEO: a category or tag with only a social title, description or image is imported too.
* Import from Yoast SEO: a home page with the latest posts and no description of its own is described with the tagline, as Yoast SEO does; a person without a user or a company without a name gives no owner in the structured data (new choice None on the Schema tab).
* Status card: "no 404 errors" and "no broken links" are said only when the 404 log is on and the link index is complete; until then the card and the Broken links tab say what is not counted yet.
* Hreflang check: "none" is said of the pages it checked (the newest 1,000), not of every page.
* Deleting the plugin also removes its short-lived notes (transients).

= 1.0.17 =
* Import: while Rank Math and Yoast SEO are off, a later change to their SEO title, description and other post fields (a script that still writes them) is copied into the post's own values.
* No primary category while the post type's primary taxonomy is off (Rank Math's Primary Taxonomy: None): post addresses stay as Rank Math made them.
* WP-CLI: `wp hiperlink-seo import --from=rank-math` also brings Rank Math's redirects while the Redirects module is on (`--only=redirects` for just those).
* Import from Rank Math: its Remove Post Title breadcrumb choice is carried over.
* Sharing image from the content: tracking pixels, spacers and icons (under 50 pixels) are skipped.
* Social: own site name for og:site_name and the website in the structured data; an import from Rank Math brings its Website Name.
* Schema: the trail (BreadcrumbList) can be turned off; an import from Rank Math turns it off when Rank Math's breadcrumbs were off, as Rank Math has none then.
* An automatic meta description is cut as Rank Math cuts it: one word less when the cut falls on a space.
* article:modified_time only when the post was changed after it was published (not for a scheduled post edited before its date).

= 1.0.16 =
* New admin look, the same as in the other Hiperlink plugins: a header with the version, a status card with the 404 errors and broken links, and a switch per module, the less used ones under Advanced. At most five tabs side by side, the rest in a list.
* New, off by default: Source when copying. Longer text copied from a published post or page gets a blank line, "Source:" and the page address (a link in the formatted copy); not in forms, not for logged-in users unless chosen, per post type.
* New, off by default: Local business, with the address, phone, opening hours, map location and kind of business in the structured data of the Schema module.
* New, off by default: Bulk editing of SEO titles and meta descriptions, in a table with missing, too long and repeated ones marked, or as a CSV file for a spreadsheet.
* Redirects import: a Rank Math regex with alternatives (^old$|^other$) allows the slashes in every alternative, not only the last; a Redirection rule that matches only the exact case or trailing slash no longer hides a later rule for one query string on that address; clearer reason for Redirection rules that apply to another host name.
* Internal links: auto-link rules are kept in an option that only a post view with auto-linking reads (2000 rules no longer load on every request); a phrase that starts inside one that cannot be linked there is linked; the import from Internal Link Juicer keeps the same keyword in each language, keeps a post's own limit above 10 and now saves its rules also when started from the dashboard.
* Social and schema: a page without a featured image is shared with the first image of its content at full size (with width and height) and gets it as the primary image of the page, as with Yoast SEO; a static front page is shared with its own social title, else its SEO title, and shows when it was last changed.
* Schema: without a logo of its own the organization gets the site logo (Site Identity or the theme), as in Yoast SEO. After an import from Yoast SEO, robots.txt names the sitemap at its new address (wp-sitemap.xml) instead of the redirected sitemap_index.xml.
* Saving the Social sharing, Schema or Breadcrumbs tab, or importing from the dashboard, keeps the settings an import from Yoast SEO made (archives shared as "article", Yoast's way of describing archives, the wording of search and date crumbs). The Breadcrumbs tab now has fields for those two crumb texts, and Polylang can translate them.
* New, off by default: six modules that replace Yoast SEO or Rank Math: Titles and meta, Social sharing, Schema, Sitemaps, Breadcrumbs and Import from Yoast SEO and Rank Math. While another SEO plugin is active they print nothing.
* Tested against copies of real sites: after the import, titles, meta descriptions, robots, canonical links and the sitemap URLs (with their dates) were the same as with Yoast SEO and with Rank Math.
* Hreflang check and IndexNow read this plugin's robots and canonical settings when the Titles and meta module is on.
* Matches Yoast SEO more closely after the pilot: the front page is shared with Yoast's own social title and description, a post without a meta description is shared with WordPress's excerpt, the date of the last change is printed when there is one, author and reading time are printed for X and Slack, the 404 page has Open Graph tags, a search is shared at its /search/ address, and (after an import from Yoast SEO) later pages of archives are shared as the first page and the home page gets a one-item BreadcrumbList.
* Sitemaps: there is no author sitemap while author archives are turned off, hidden from search engines or hidden by Hiperlink Security's "Hide user names".
* After an import from Yoast SEO: the front page keeps Yoast's social title even when settings were saved before, categories, tags and search are shared as "article" with the first post's image, search and date archives keep Yoast's breadcrumb wording, the reading time Yoast counted is kept, and Yoast's robots.txt text stays. The "not found" page has the site's structured data. Importing again fills settings added by an update and keeps the rest.
* Reading time for X and Slack as Yoast SEO prints it: the minutes Yoast counted (also from its own table), else its own estimate (words at 200 a minute, rounded); "Written by" on posts only.
* The settings page shows the Hiperlink logo and name in its heading (dashboard only).
* Fixes from a code review: hreflang checks find a translation by its address when two regional languages share a short code; Rank Math's sitemap is no longer cleared when a shop customer registers; template post types (Elementor and similar) are not counted as content or sent to IndexNow; external link checks start again after the module is turned off and on; the link index never runs two batches at once; a # escaped in a regular expression is accepted; a rule that sends an address to itself counts no hits; IndexNow answers the editor first and tries again after a timeout or a busy service; the Redirects tab warns when regular expression rules go over the 200 that are applied, and the import notice says when it stopped at 20,000 rows.
* Lighter for visitors: code used only in the dashboard or only for sitemap requests is no longer loaded on other page views (the suite now adds 0 queries on posts and pages and under 300 KB of memory).
* Redirects: after a save error the form keeps percent-encoded characters; when a redirect added by hand hides a newly published page, administrators are told even when an editor published it, and the editor learns whom to ask. Maintenance mode: with Hiperlink Security's custom login address, wp-login.php and /wp-admin/ show the maintenance page instead of the theme's "not found" page.

= 1.0.15 =
* Redirects import: a rule for one query string that comes after a rule for any query string on the same address is left out, with the reason, because Redirection answered those requests with the earlier rule.
* Internal links: 0 links per post means no limit, and the import from Internal Link Juicer keeps its "no limit".

= 1.0.14 =
* Internal links: auto-linking takes up to 2,000 phrases instead of 100. They are compiled into a few patterns when you save, so a page view checks 600 phrases in about a millisecond. The longest phrase wins, and a new setting limits links to the same page in one post (1 by default).
* Internal links: import from Internal Link Juicer, with a preview: keywords of posts, pages and terms, links per page and per target, each post's own outgoing limit and keyword blacklist, and a list of what is not carried over. Also as wp hiperlink-seo autolinks import-ilj [--dry-run].

= 1.0.13 =
* Maintenance mode: a login page at another address (Hiperlink Security's custom login address and similar plugins) is no longer answered with the maintenance page, which could lock administrators out.
* Redirects: a 410 rule is no longer turned into a 301 by WordPress's guess of a similar address. A page published at an address with an automatic redirect removes that redirect; a redirect added by hand stays, and the dashboard says so. The form keeps percent-encoded characters (%C3%A9). REST API requests are never redirected.
* Import: Rank Math "ends with" and regex rules with $ also match the address with its trailing slash. Redirection rules for a server (host) are imported (for this site's host, and the "not from" target of another host), home page sources with a query string (/?author=3) keep their query string, and the notice lists why rules were skipped.
* Broken links: the list of file hosts is no longer lost on the first save. Internal links: very long HTML comments no longer stop the page. 404 log: two first requests for the same address at once no longer log a database error.

= 1.0.12 =
* Broken links: the dashboard widget and the tab count every broken link. Before, a site with more than 1,000 showed 1,000 on the dashboard and at most 2,000 on the tab. The tab reads one page of the list at a time.
* Not linked from content: the list has pages of 100 instead of showing the first 200. When there are more than 500 candidates, the tab says that only the newest 500 were checked.
* Redirects: a search box finds a redirect by its source or target once there is more than one page of them. A page number past the end of the list, or of the 404 log, shows the last page instead of saying there is nothing.

= 1.0.11 =
* 404 log: the "Search engines" count is described as a hint. Scanners send Googlebot's name too, and on a live site every address with a crawler hit was a probe.
* 404 log: .axd handlers (elmah.axd, trace.axd), /_debugbar/, /nacos/ and /actuator are not logged, and rows like these logged before are removed once on update.

= 1.0.10 =
* Quiet mode: the maintenance notice in the admin bar, which authors and contributors also see on the site, gets an id and a class made from the site's keys instead of the plugin's name.
* Maintenance mode: the notice's colour is added only for those who get the notice, not to every admin bar.
* Readme: the FAQ explains sorting the 404 log by search engines, the memory a page view takes and the hreflang report on large sites.

= 1.0.9 =
* Hreflang check: the report reads its pages, their SEO settings and their translations in a few queries instead of several per page, so the tab stays quick on sites with hundreds of pages.

= 1.0.8 =
* 404 log: a "Search engines" column counts the requests from search engine crawlers (Googlebot, Bingbot and others, by their user agent, which is compared and never stored), and the list can be sorted by it. An address crawlers keep asking for is known to them, so it is the one to redirect first; scanner noise never has it.
* Maintenance mode: on a site in a subfolder (/blog), a path that only starts with the same letters (/blogger/) is no longer cut.

= 1.0.7 =
* 404 log: secret and debug names (/env, /credentials, /phpinfo, /actuator/env) are skipped only at the site root or under a language code, so a missing page such as /about/credentials/ is logged again.
* 404 log: with Hiperlink Ads active, a missing /ads.txt or /app-ads.txt is logged, because those ads need one.
* 404 log: pages of the list keep a fixed order when many addresses share the same count and time.

= 1.0.6 =
* Lighter page views on sites with Polylang and Rank Math: Sitemap refresh loads its watcher with the first change that alters a sitemap, and the Hreflang check loads its indexability checks only on a post or term page. With Polylang and Rank Math active, an uncached page view takes 274 KB of memory for this plugin instead of 310 KB (388 KB in 1.0.4; measured without opcache).

= 1.0.5 =
* Lighter page views: with the default modules, an uncached page view takes 151 KB of memory for this plugin instead of 278 KB (measured without opcache). The automatic redirects are loaded when content is saved, the 404 log on a 404, the indexability checks only by the modules that use them, and the settings of x-default and Sitemap refresh only in the dashboard. Nothing else changes.

= 1.0.4 =
* 404 log: /login, /admin and /dashboard are no longer logged. WordPress sends them to the login page and the dashboard after the log has run, and a plugin that hides the login page answers 404 for them on purpose.
* 404 log: probes for secrets and settings files (/config.js, /credentials.json, /sendgrid.env, /phpinfo, /actuator/env, copies of wp-config.php), WordPress's readme.html and license.txt, and files crawlers ask every site for (/ads.txt, /app-ads.txt, /llms.txt) are not logged. Rows like these logged before are removed once on update.
* 404 log: sort by how often an address was requested, so a bot asking for many paths at once does not bury the addresses that keep coming back.
* Hreflang check: leaves the translations of a cleared page to Hiperlink Cache 1.0.6 and later, which clears them itself.

= 1.0.3 =
* Hreflang check: when Hiperlink Cache clears a page, it also clears the published translations of that page, so their hreflang links follow at once when a scheduled translation goes out, is unpublished or set to noindex.
* Hreflang check: a scheduled translation is listed with the date its link is added, instead of as not published.

= 1.0.2 =
* 404 log: folder probes under wp-content (/wp-content/uploads/2024/), wp-admin and wp-includes under any folder, Joomla probes (/administrator/components/, /media/jui/), and MIME types that bots read from attributes as links (/page/image/webp) are not logged.
* 404 log: rows logged before that would not be logged now (home pages, scanner paths) are removed once on update.

= 1.0.1 =
* 404 log: with Polylang, a 404 on a language's home page (/hr/?author=1 turned away by another plugin) is no longer logged, as for the main home page.
* The scripts of the link suggestions panel and the maintenance settings get a new address whenever they change, so browsers and CDNs do not keep an old copy.

= 1.0.0 =
* First public version.
* Hreflang check for Polylang: removes hreflang links to translations that are noindex, canonicalised elsewhere, password protected or not published, and reports pages that miss a translation or have no language.
* Hreflang x-default for Polylang on every translated page.
* Sitemap refresh for Rank Math after changes through the REST API, WP-CLI and server cron.
* Redirects and 404 log, on by default: 301, 302, 307 and 410, regex, automatic redirects when a published URL changes, no chains or loops, 404 log without personal data, import from Redirection, Rank Math and CSV, export to CSV, Apache and nginx.
* Internal links, off by default: link index in background batches with WP-CLI, orphan pages, link counts, link suggestions in the block and classic editor, optional auto-linking.
* Broken link checker, off by default: broken internal links from the link index with quick fixes, optional checks of links to other sites, dashboard widget.
* Maintenance and coming soon mode, off by default: 503 with Retry-After or 200 with noindex, chosen roles and a preview link see the real site, feeds, sitemaps and anonymous REST answer 503, no page cache, plain page with logo and theme colours.
* IndexNow, off by default, for sites without Rank Math's own IndexNow.
* Croatian translation.
