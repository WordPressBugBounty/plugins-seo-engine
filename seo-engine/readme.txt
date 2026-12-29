=== SEO Engine - AI SEO, Lightweight, with MCP for AI Agents ===
Contributors: TigrouMeow
Tags: seo, ai-seo, schema, sitemap, mcp
Donate link: https://www.patreon.com/meowapps
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 1.1.3
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight AI SEO: AI writes your titles and excerpts, clean schema and sitemaps, and MCP so Claude or ChatGPT can handle your SEO.

== Description ==

**SEO Engine is the lightweight, intelligent SEO solution for WordPress.** Built from scratch for modern websites, it combines powerful AI with clean code to help you rank better without slowing down your site.

https://www.youtube.com/watch?v=5hvtiwqh7LM

Stop fighting bloated SEO plugins that promise everything while turning your WordPress into a slower experience! 😘

SEO Engine focuses on what actually matters: **Content Quality** and **Technical Excellence**. It implements AI in its free version and provides full MCP support. Explore [our official site](https://meowapps.com/seo-engine) and check out [the docs](https://seo.thehiddendocs.com/) to get started.

== Core Modules ==

🏝️ **Content SEO**
Analyze and optimize your content with AI-powered insights. Get real-time scores, actionable suggestions, and automated fixes—all from one clean dashboard.

🛠️ **Technical SEO**
All the SEO basics, straight to the point. No endless settings for features you don't need—just what actually matters.

🪄 **Magic Fix**
Detected issues come with a quiet "fix" affordance — AI generates a concrete suggestion, you review it, you apply it. Internal links, ALT text, grammar, titles, excerpts, featured images. No bulk "fix everything" that rewrites your site behind your back.

📡 **AI Visibility**
See how your brand or product shows up when people ask ChatGPT, Gemini and Claude. Track your rank on each assistant, who gets recommended alongside you, and how it all trends over time — running on your own AI Engine providers, no extra subscription.

🚦 **Redirections & 404**
A clean redirect manager paired with a 404 monitor. Spot broken links, convert any 404 into a redirect with one click, and let SEO Engine create 301s automatically when slugs change.

🧠 **Intelligence Features**
Full MCP support means your entire site's SEO data is queryable via ChatGPT or Claude. Ask anything, get insights, automate workflows. That's all in the free version.

🎯 **Analytics & Tracking**
Connect to Google Analytics, Plausible, Matomo, or use the built-in privacy-friendly tracking. All four are free. Monitor AI bot visits, Core Web Vitals, and performance, all in one place.

== 🏝️ Content SEO ==

Your content is your SEO foundation. SEO Engine helps you write better, rank higher, and engage readers.

**Smart Analysis:**

* AI-Powered Scoring
* Readability Checks
* Topic Completeness
* Structure Quality
* Originality & Personality

**Bulk Operations:**

* Analyze hundreds of posts at once
* Filter by score, status, or post type
* Export reports for team collaboration
* Import from Yoast or RankMath seamlessly

**Multi-Language:**

* Works with Polylang, WPML and Bogo
* Automatic language detection for AI suggestions
* Per-language SEO optimization

== 🛠️ Technical SEO ==

All the basics you need, without the bloat. Most SEO plugins bury essential features under endless settings. SEO Engine gets straight to the point—giving you settings only for what actually matters.

* Smart Sitemaps
* IndexNow (Bing, Yandex and Naver are pinged the moment you publish)
* Robots.txt Editor
* Canonical URLs
* Meta Tags
* Structured Data

== 🪄 Magic Fix ==

Most plugins flag SEO issues; very few actually fix them. Magic Fix is SEO Engine's AI-powered fixer — it sits next to each detected issue as a quiet, in-context affordance. Click it, and AI generates a concrete suggestion you can review before anything is written to your post. No bulk "fix everything" button that rewrites your site behind your back; every change is shown to you as a search/replace diff first.

Powered by AI Engine — bring your own provider (OpenAI, Anthropic, Google, etc.). All suggestions are generated in the post's language (Polylang, WPML and Bogo supported).

**Internal Links — section-aware suggestions:**

* Extracts keywords from the current post, then builds a candidate pool from the same category, same tags, and keyword search
* AI ranks the most relevant related posts and proposes link placements split by section: Introduction, Body, Conclusion
* Multiple placement strategies per target — link existing text (preferred), add a short parenthetical, or insert a new sentence
* You pick which option (or none) to apply per suggested target post
* Polylang, WPML and Bogo aware: only candidates in the same language; translations of the current post are excluded

**ALT Text — contextual generation:**

* Scans post content for `<img>` tags missing or with empty `alt` attributes
* Generates ALT using post title, content excerpt, image filename, and attachment title/caption as context
* Constrained to short, plain functional descriptions (no "stunning", "tranquil", or "Image of...")
* Updates the existing `<img>` tag in place — preserves all other attributes
* Up to 5 images per pass to keep the review surface manageable

**Grammar & Typos — HTML-aware:**

* AI returns precise search/replace pairs with 3-5 words of surrounding context
* Inline HTML inside the corrected phrase (`<strong>`, `<em>`, links) is preserved exactly
* Each correction is shown before it's applied; no blind rewrite of your prose

**Title & Excerpt:**

* Rewrite titles to your configured length range (default 30-75 chars) without losing the meaning
* Generate missing excerpts from content, or rewrite existing ones to a healthy 80-160 chars

**External Links:**

* Suggests authoritative external references (Wikipedia and similar) for relevant in-content terms
* Wraps existing phrases as links — never invents text

**Featured Image:**

* Generates a featured image with AI when a post is missing one
* Uploaded to your media library with proper title, description, and ALT text, then set as the post thumbnail

== 📡 AI Visibility ==

Search is moving into AI assistants. AI Visibility shows how your brand, product or site is recommended when people ask ChatGPT, Gemini and Claude the questions your buyers actually ask — and it runs entirely on your own AI Engine providers, with no extra subscription or credits.

Add a brand, describe it, and let AI draft the buyer-intent questions to track (or write your own, in any language). SEO Engine then asks each AI assistant and reads the answers back for you.

**What you see:**

* Your rank on each AI service, side by side (OpenAI, Anthropic, Google...)
* An overall AI Visibility score, trended over time
* The competitors recommended alongside you, so you know who you're up against
* Sentiment — how positively each assistant talks about you
* The full transcripts behind every result, so nothing is a black box
* A warning when an assistant confuses you with another product of the same name

**How it works:**

* Bring your own providers through AI Engine — your keys, your models, no metered add-on
* Pick one model per provider (for example GPT, Claude and Gemini) and scan across all of them
* Scans run from your browser, one question per provider at a time, so nothing times out
* Every result records the exact model used, and the whole history is queryable over MCP

By default, scans measure what the models already know about you from training. Turn on Web search to have OpenAI and Claude search the web first, and record the pages they cite. Gemini is always asked from memory, as Google does not allow its search answers to be analyzed.

== 🚦 Redirections & 404 ==

A focused redirect manager and 404 monitor that pair naturally: most 404s should become redirects, and the workflow is built around that.

**Redirect Manager:**

* Exact-path redirects with 301, 302, 307, 308, and 410 Gone
* Hit counter and last-hit timestamp on every rule, so you know which ones are useful
* Sub-millisecond lookup on the front-end (object-cached, hashed, deferred writes)
* Static assets (images, CSS, JS, fonts) skipped automatically — no log bloat
* Optional auto 301 when a published post or page slug changes (off by default)
* Regex match type with capture groups for advanced rewrites

**404 Monitor:**

* Aggregated log — one row per unique URL, with hit count, first/last seen, and last referer
* One-click "Convert to Redirect" from any 404 entry
* Crawler filter so the log stays focused on real visitors
* Path exclusions with wildcards (e.g. `/feed*`, `/wp-admin/*`)
* Daily auto-prune with configurable retention

== 🧠 Intelligence Features ==

The entire SEO Engine has full MCP (Model Context Protocol) support, so everything can be queried via ChatGPT or Claude. Intelligence features are included in the Free version.

**What You Can Do:**

* Get automated daily summaries
* Generate meta descriptions automatically
* Suggest relevant keywords
* Rewrite content for better readability
* Bulk-optimize your entire site
* Multi-language content generation
* Query your SEO data via ChatGPT or Claude using MCP

== 🎯 Analytics & Tracking ==

Understand your traffic, monitor performance, all from your WordPress dashboard.

**Multiple Data Sources:**

* Google Analytics: Connect directly via Google Cloud
* Plausible Analytics: Privacy-friendly, cloud or self-hosted
* Matomo Analytics: Privacy-friendly, cloud or self-hosted
* Private Analytics: Built-in tracking with full data ownership
* All four are in the free version. Switch between sources or... combine them!

SEO Engine can inject the tracking code for you, or simply read the data if you already track visitors another way.

**What You Can Track:**

* Visits, unique visitors, bounce rates
* Top performing posts and pages
* Traffic by country and source
* Google Search Console: clicks, impressions and positions per post
* Core Web Vitals from PageSpeed Insights
* Real-time performance monitoring

Referral spam and junk analytics rows are filtered out automatically, so the numbers you see are real humans.

**AI Bot Tracking:**

* OpenAI (GPTBot, ChatGPT)
* Anthropic (Claude)
* Google (Gemini)
* Perplexity, Meta, Microsoft, and more!

== Pro Features ==

* Magic Fix
* Search Console Insights (per-post search data, quick wins, opportunity views, clicks and impressions from AI Overviews and AI Mode)
* Content Intelligence (AI checks for originality, completeness, readability)
* WooCommerce AI
* Priority Support

== Why SEO Engine? ==

**Performance First**
Built from the ground up with modern code. No legacy bloat, no unnecessary features. Just clean, fast SEO, with a modern UI.

**AI-Powered**
Smart suggestions that actually help. Not "AI" slapped on as marketing, genuinely useful automation.

**Privacy-Friendly**
Choose between Google Analytics, Plausible, Matomo, or fully private tracking. You control your data.

**Developer Friendly**
Clean APIs, WordPress hooks. Extend it your way.

**Constantly Evolving**
Weekly updates based on real user feedback. We listen, we improve.

== Installation ==

1. Upload `seo-engine` to `/wp-content/plugins/`
2. Activate through the 'Plugins' menu
3. Visit SEO Engine in your admin menu
4. Start optimizing! 🚀

For AI features, install [AI Engine](https://wordpress.org/plugins/ai-engine/).

== Frequently Asked Questions ==

= Is SEO Engine really faster than other SEO plugins? =

Yes. We've built SEO Engine from scratch with performance as a priority. No legacy code, no feature bloat. Just modern, efficient code.

= Can I import my data from Yoast or RankMath? =

Absolutely! SEO Engine imports your SEO titles, descriptions, and keywords seamlessly.

= Do I need AI Engine for all features? =

No. SEO Engine works great standalone. AI Engine unlocks Magic Fix, content generation, and advanced AI features, but core SEO functionality works without it.

= Which analytics should I use? =

* **Google Analytics**: If you're already using it and want detailed insights
* **Plausible**: If you want privacy-friendly analytics with a clean interface
* **Matomo**: If you want privacy-friendly analytics you host and own yourself
* **Private Analytics**: If you want full data ownership and simplicity

All four are free. You can switch between them or compare data from multiple sources.

= Does this work with WooCommerce? =

Yes! SEO Engine has special features for WooCommerce products (Pro version).

= Is this suitable for large websites? =

Absolutely. Our bulk operations and efficient code make it perfect for sites of any size.

= Can I track AI bots visiting my site? =

Yes! SEO Engine can track visits from GPTBot, Claude, Gemini, Perplexity, and many other AI crawlers.

= Do I need to do anything special to rank in AI Overviews or AI Mode? =

No. Google's official AI Optimization Guide (May 2026) confirms that AI Overviews and AI Mode run on the same index and ranking as normal Search — there is no separate AI ranking, no AI-specific markup, and no llms.txt that helps. What works is the same thing that has always worked: original first-hand content with a clear point of view, crawlable pages, no JavaScript-only main content, and writing for humans (not for AI parsers). SEO Engine focuses on exactly those signals, and we surface AI Overview CTR cannibalization in the Search Console tab so you can see when summaries are eating your clicks.

= What about multilingual sites? =

SEO Engine works with Polylang, WPML and Bogo, including post filtering and automatic AI language detection.

= Do I still need a separate Redirection plugin? =

No. The Redirections & 404 module handles URL redirects (301, 302, 307, 308, 410) and tracks 404s in one place. You can convert any 404 into a redirect with one click, and slug changes can be auto-redirected for you. Regex redirects are available in the Pro version.

= Does SEO Engine support IndexNow? =

Yes, and it is fully automatic. When you publish or update a post, SEO Engine instantly notifies Bing, Yandex, Naver and every IndexNow-compatible engine, so your content gets crawled right away instead of waiting. The verification key is generated and served for you; there is nothing to configure. Note that Google does not use IndexNow and keeps reading your sitemap instead.

== Changelog ==

= 1.1.3 (2026/12/29) =
* Add: Analytics: visits from AI chatbots are now tracked with Matomo.
* Add: Pages: tag on pages with their own title or description, and the excerpt is easier to find.
* Update: AI writing: the "How should it write?" instructions now win over the built-in rules, and descriptions follow the lengths set in the settings (thanks Patrick).
* Update: AI writing: references and the signature at the end of long articles are skipped, and more reference headings are recognized.
* Update: Write with AI follows "How should it write?" and the length settings, and shows a clear message when the AI cannot answer.
* Fix: Sitemap: removed an address that doesn't exist from WordPress's sitemap (thanks Tim).
* Fix: Redirects: a changed address no longer hides a page living there, also in another language, or leads to the wrong domain.
* Fix: Links: robots guesses are no longer listed as broken links when each language has its own domain.
* Fix: Schema: HTML codes in titles and names, and empty offer on products without a price.
* Fix: Checks: one-word addresses said to be too long, menu and blog pages said to have no links (now worded as no other text links to them, costing fewer points), and the checks list still asking for two words in an address.
* Fix: Score: the score now matches the one on the Meow Apps dashboard.
* Fix: Titles: a category title could be given to other categories, and the empty warning when several are chosen.
* Fix: The How? button asked for an OpenAI model on sites using only Gemini or another provider.

= 1.1.2 (2026/12/25) =
* Add: AI Visibility: warning when AI gives a wrong site address for a brand, brands named in answers about other brands, and the cost of a scan.
* Add: Visitors: people sent by AI chatbots like ChatGPT, with the pages they arrive on.
* Add: Editor: live SEO panel showing the score while writing.
* Update: Content: better suggestions for broken links, import that finds Yoast, Rank Math and SEOPress even when they are off, plainer AI titles.
* Update: Dashboard: advice of the day is written only when the Dashboard is opened, once a day at most, and no longer runs in the background.
* Fix: Themes: pages stopping after the header with Neve, and themes that read Yoast settings when Yoast is off, including on PHP 8.4 and newer.
* Fix: Word counts in other alphabets, doubled canonicals, and the site address in schema when each language has its own domain.

= 1.1.1 (2026/12/24) =
* Add: Write titles and descriptions for many pages at once with AI, based on what people really search.
* Add: History list of your changes with the visits they brought and a button to revert them.
* Add: New Google, AI assistants, Visitors and Speed screens in the settings.
* Update: Content shows the list of pages to work on again, with what each page brings and its issues folded.
* Update: Dashboard shows traffic first, plus pictures and before and after numbers for pages going up and down.
* Update: Renamed Results to Metrics and Your changes to History, and replaced the second row of tabs and the Content filters with a slim bar of icons.
* Update: Every page of the site loads lighter.
* Fix: Pages missing in the Google lists, and Google numbers missing for the other domains of a site.
* Fix: Site name on translated pages.
* Fix: Content filters no longer move while loading.

= 1.1.0 (2026/12/23) =
* Add: Schema: schema type per post type (Event, Recipe, Course, Job posting, Local business) filled from custom fields, with a live preview on a real post.
* Add: Schema: Local Business settings with opening hours and a Google Maps link, plus a switch to turn off the Organization.
* Add: Content: rich result type per page, with its Rank Math and Yoast import.
* Add: MCP: tools to set SEO titles and descriptions in bulk, and to list, add, update and delete redirects.
* Add: Search Console: Google AI Overviews and AI Mode numbers, in the tab and in MCP.
* Add: AI Visibility: hint when an AI confuses your brand with a namesake.
* Add: Redirects: mwseo_manage_redirects capability, with a filter, so non-administrators get a screen with only redirects and 404s.
* Add: Content: sorting by visitors and by AI robots, search by several words including Japanese, and dates on the issue counts.
* Update: Admin redesigned around five tabs (Dashboard, Content, Results, Redirects, Settings), with a search bar, a guided setup including AI Engine, and a panel to improve each page.
* Update: Checks: choice of the AI to use, quick checks keep their AI results and use a cheaper model, and bulk scans have a time limit.
* Update: Rank Math and Yoast imports carry over much more.
* Update: AI Visibility: web search is no longer used with Gemini, as Google's terms don't allow analyzing its answers.
* Fix: Schema: products on backorder now say BackOrder instead of InStock (thanks Sergio).
* Fix: Redirects: warning when a target is itself redirected, and loop when a page went back to its previous slug.
* Fix: Backslashes lost in titles and descriptions, pause between checks far too short, pages of some post types not opening, and button labels in the brand and robots windows.
* 🎵 Discuss with others about Seo Engine on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/seo-engine/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.0.9 (2026/12/17) =
* Add: 404 log: suggested target page for each broken link, and vulnerability scanner hits now hidden.
* Update: Magic Fix: finds internal link placements in content written without paragraph tags, and explains why when it can't (thanks Remi).
* Update: Dashboard: synced the shared common library.
* Fix: Settings: tab links like content-seo and speed-vitals now open the right tab.

= 1.0.8 (2026/12/12) =
* Add: Schema: variable products now output a ProductGroup with one Product per variation, each with its own SKU, GTIN, price and availability.
* Add: Editor: SEO Engine box on the tag and category edit screens.
* Update: Dashboard: synced the common library with the new Meow Apps dashboard.
* Update: AI Engine: SEO stats are cached for 10 minutes.
* Fix: Sitemap: post types without their own URL are no longer listed.
* Fix: Schema: product Open Graph tags (price, availability, condition, SKU) are back on product pages, and WooCommerce's existing graph nodes are no longer duplicated.

= 1.0.7 (2026/12/08) =
* Add: Schema: Organization on every page, ItemPage and actions for products, and FAQs from Details and Accordion blocks.
* Add: Open Graph: missing product tags and the image type.
* Add: SEO box in the classic editor for WooCommerce products.
* Update: Breadcrumbs and schema settings are now carried over from Yoast as they were.
* Update: Breadcrumbs: the Shop item now uses the Shop page itself, with its title and ID.
* Update: WooCommerce: products output article:modified_time, the meta description tag starts with its name, and the Shop page uses its own SEO.
* Fix: Pages listed by a Page List block are no longer flagged as orphaned.

= 1.0.6 (2026/12/06) =
* Add: AI Visibility: providers can now search the web before answering, and the pages they cite are recorded.
* Add: Social Networks: default social image plus a per-post social image, and tags for product categories.
* Update: Social tags now use the SEO title and description, output cleaner tags, and the Yoast import covers more fields.
* Update: Sitemap: leaves out noindex pages, WooCommerce cart, checkout and account pages, and empty terms; Exclude Posts now accepts any post type or typed IDs.
* Update: Settings: AI Engine missing and AI Engine without an AI provider are now reported separately.
* Fix: Analysis: now judges the title and description actually published by SEOPress, Yoast or Rank Math, including their templates.
* Fix: Analysis: paragraphs are no longer glued together before the grammar check.
* Fix: Main Content: finds the real page content on Elementor and blog-card layouts instead of the first card.
* Fix: Posts: handles cases where a post no longer exists.

= 1.0.5 (2026/11/24) =
* Add: The analysis now lists which AI checks could not run and the reason.
* Update: A failed AI check is retried then skipped instead of stopping the whole analysis.
* Fix: Failed AI checks are no longer kept in the cache for a week, and their reason is now logged (thanks Quentin Le Duff).

= 1.0.4 (2026/11/22) =
* Fix: Referral spam entries, the pages whose title is just another domain, are now excluded from Google Analytics visits.
* Fix: Empty values are no longer saved as post meta.
* Fix: The analysis session is now cleared once the analysis is done.

= 1.0.3 (2026/11/10) =
* Add: AI Engine now appears as an On / Off switch in the plugin's status bar, with a download icon to install it when missing.
* Add: Hovering the AI Engine switch shows its default models with their friendly names.
* Update: Clicking the AI Engine switch opens the AI Engine dashboard.
* Update: The AI Engine switch's hints now open to the left with more space and two lines.

= 1.0.2 (2026/11/06) =
* Add: Keep Data setting for AI agent visits and private analytics visits, which are now deleted after 365 days by default.
* Fix: Escaped quotes in themes and page builders are now handled, and trailing content is no longer removed, which could break post content.

= 1.0.1 (2026/11/03) =
* Add: Breadcrumb Schema setting, on by default, to turn off the BreadcrumbList markup when your theme already outputs one.
* Update: The Posts page now uses its own SEO title and description instead of the page title and excerpt.
* Fix: The 404 log now says logging is off when 404 tracking is disabled, instead of saying visitors find everything.

= 1.0.0 (2026/10/30) =
* Fix: Security: Stored XSS where titles and descriptions were rendered as raw HTML in the admin preview, insights and JSON-LD.
* Add: SEO Engine card on the Meow Apps dashboard showing the average SEO score, posts with a poor score and posts not analyzed yet.
* Update: Sitemap exclusions now also apply to the WordPress sitemap when the Sitemap module is off, and can be set from Settings → Sitemap at any time.
* Update: Attachments are excluded from the sitemap, and empty attachment entries are removed from the filters.
* Fix: Private Analytics now reports a real bounce rate, the share of visits that saw a single page, instead of nearly 100% on every site.
* Fix: Google Analytics all-hosts row now weights bounce rate, session duration and pages per session by sessions, so a small host no longer skews them.
* Fix: Settings now save only the changed values, so hosts that rejected the full settings request with a 400 error can save again.

= 0.9.9 (2026/10/25) =
* Add: Daily Insights now refresh automatically once a day.
* Add: The header shows the installed version with update or renewal details, a Tutorial button and the Settings wrench.
* Update: Renamed "AI Keywords" to "Target Topics" to avoid confusion with Yoast's focus keywords.
* Update: AI generated titles and descriptions no longer use long dashes, and suggested SEO titles use the site's separator.
* Fix: AI Visibility scans now report failures instead of loading endlessly.
* Fix: The Daily Insights date no longer overlaps the title on narrow screens.

= 0.9.8 (2026/10/19) =
* Add: SEO Engine panel in the block editor to edit the SEO title and description.
* Add: Tags, custom taxonomies and post type archives can now have their own SEO title and description.
* Add: Import SEO data from SEOPress.
* Add: New filters in SEO Content for missing SEO description, missing SEO title and orphan posts.
* Update: Filters are now next to the sorts in the SEO Content tab.
* Update: The Free badge and logo in the plugin header now link to the Pro page.
* Fix: The homepage title and description now use the site name and tagline when the homepage shows the latest posts, instead of the newest post's.
* Fix: No trailing separator is added to the title when the site name is empty.
* 🎵 Discuss with others about Seo Engine on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/seo-engine/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.9.7 (2026/10/08) =
* Add: Title separator setting to control the character between the title and the site name.
* Add: Primary category selection for posts with multiple categories.
* Add: BreadcrumbList schema output and a breadcrumbs shortcode.
* Add: Last 20 years range to the Analytics dashboard.
* Add: SEO tag next to post titles that were edited in Quick Edit SEO.
* Fix: AI Overview suspects in the Search Console quick wins.
* Fix: Low CTR metric showing up empty in Search Console.

= 0.9.6 (2026/10/03) =
* Add: Support for the Divi button and blog blocks when parsing content for internal linking.
* Update: Sitemap translations now work with both WPML and Polylang.
* Fix: Polylang sitemaps now include all languages with the correct hreflang entries.
* Fix: Duplicate title checks now only consider valid post types.

= 0.9.5 (2026/09/26) =
* Add: Hide or keep a post in search from the Content tab, which sets no index and removes it from the sitemap, with a bulk undo after hiding.
* Update: The Bulk SEO tab now refreshes its list right after an update.
* Fix: License check failures now show the actual reason and no longer freeze the admin for minutes when our server cannot be reached.
* Fix: Duplicate title detection now includes posts without an SEO title, near duplicates and custom post types.
* Fix: Yoast import showed raw text placeholders instead of the actual values.
* Fix: The AI visibility dashboard tile no longer sends "score" as the period.
* Fix: Generating an SEO title or excerpt now reports a failure when the result comes back empty, instead of always reporting success.

= 0.9.4 (2026/09/13) =
* Add: MCP tools to create, scan and delete AI Visibility brands.
* Fix: Settings export produced an empty file, and empty imports no longer wipe all settings.
* Update: Title scoring and prompt now account for the title suffix.
* Fix: Google token is stored as an option instead of a transient, with automatic migration.
* Fix: PHP warning caused by a null value during list checks.

= 0.9.3 (2026/09/03) =
* Add: Live active users, page views, visit duration and pages per visit to the Analytics dashboard.
* Add: Date ranges up to 10 years in Analytics.

= 0.9.2 (2026/09/01) =
* Add: Matomo Analytics support for both cloud and self-hosted setups.
* Update: All analytics sources now use the same endpoints.
* Fix: Plausible Analytics not working in the free version.

= 0.9.1 (2026/08/29) =
* Add: AI cache reset in Maintenance settings.
* Update: Private Analytics and Plausible options are no longer Pro-only.
* Update: Refined the topic completeness prompt for better scoring accuracy.

= 0.9.0 (2026/08/21) =
* Add: WooCommerce custom instructions setting.
* Fix: Posts endpoint rebuilt in three passes to stop out-of-memory crashes on 128M hosts.
* Fix: GA4 reports are now scoped and fail-safe, and the analytics cache key matches correctly.
* Update: Content SEO filters respond instantly with loading feedback, a proper error state, and paging resets when filters change.
* Update: Tested up to WordPress 7.1.

= 0.8.9 (2026/08/14) =
* Add: AI Engine integration that feeds its SEO block with AI bot visits, AI visibility and top AI bots.
* Update: Shared dashboard now syncs with the new Board and AI site analysis.
* Update: Minimum required PHP version is now 8.1.
* Fix: Orphan page check now works with relative URLs and uses a static cache.
* Fix: Slug structure test returns 100 for the home page, which has no slug.
* Fix: Readability check now uses the rendered HTML content.
* 🎵 Discuss with others about Seo Engine on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/seo-engine/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.8.8 (2026/07/30) =
* Update: Mentioned Bogo alongside Polylang and WPML in the readme.
* Update: Reworked post type detection to use WordPress core functions instead of direct database queries.

= 0.8.7 (2026/07/27) =
* Fix: Bogo no longer limits queries to the site language, restoring the language filter, sitemap page count and internal link suggestions.
* Update: WooCommerce Assistant is now part of the Content SEO posts table, with bulk actions.

= 0.8.6 (2026/07/25) =
* Fix: MCP bulk tools no longer crash on large sites, and their SEO length checks are now consistent.
* Fix: mwseo_get_seo_statistics no longer crashes on large sites; the scan is now chunked and skips the content filter stack.
* Update: Google property and authentication checks are now handled separately.
* Update: Removed an unnecessary log entry.

= 0.8.5 (2026/07/23) =
* Add: Filter to override the language used for AI suggestions.
* Add: Bogo support for multilingual sites and centralised language handling.

= 0.8.4 (2026/07/22) =
* Add: custom instructions support for Magic Fix.
* Update: AI Visibility module is now available in the Pro version only.

= 0.8.3 (2026/07/22) =
* Add: AI Visibility module to track how brands rank across AI assistants.
* Update: Reworked the AI Visibility interface and made the scan safer and more reliable.
* Update: Turned the mentions count into a small coverage meter.
* Update: Extended SEO plugin compatibility mode to schema output and added a notice when another plugin renders the meta tags.

= 0.8.2 (2026/07/18) =
* Add: SEO plugin compatibility mode.
* Fix: JS-rendering false positive on content-dense pages.
* Add: Import redirections from Rank Math.
* Fix: Bulk tasks no longer stop on a failed entry, and only entries with a proposal value greater than zero are auto-selected.
* Update: Moved Quick Edit Suggest and undo buttons inside their fields.
* Update: WooCommerce AI assistant now works with any AI model.
* Fix: Ensure log file exists before opening to prevent warnings.

= 0.8.1 (2026/06/26) =
* Add: Quick Edit button on posts and new NekoMoreMenu for card actions.
* Update: Embedded Content SEO screens renamed to "All Posts (SEO)" and "All Pages (SEO)", with their header removed.
* Add: Parsers for third-party themes and builders (e.g., Divi) as a fallback when Live Content is unavailable.
* Update: Live Content user agent and SSL settings for broader compatibility.
* Fix: Check for empty parsers option.
* Update: MCP tools now accept ID, post_id, or id interchangeably for the post identifier, matching AI Engine's wp_* tools.

= 0.8.0 (2026/06/14) =
* Fix: Dashboard Search Visibility and Movers now query the active Search Console property, so multi-property sites no longer show empty stats.

= 0.7.9 (2026/06/14) =
* Update: Removed the Search Visibility ranking tracker and its Reverse Search companion, as Google closed the underlying API to new customers.
* Add: IndexNow support — publishing or updating a post now instantly notifies Bing, Yandex, and Naver, with a single toggle under Technical SEO (on by default).
* Add: Opportunity filters (Quick Wins, Low CTR, Invisible) and audience sorting (impressions, clicks, position, visitors, AI bots) to Content SEO.
* Fix: Google Search Console no longer auto-selects an unrelated property on agency accounts; it now only picks one matching the site's own domain.
* Fix: Analytics now filters out referral spam and drops GA4's "(not set)" and empty-host rows that inflated reports with fake visits.
* Add: A bot_type filter (ai, search, all) to bot traffic queries and the MCP tool, so a single call can answer how much AI traffic a site gets.
* Update: Published posts are now quietly re-scanned a few seconds after each save so scores no longer go stale, and the bulk scan MCP tool runs fast quick scans capped at 20 posts.
* Add: New mwseo_suggest_seo_excerpt MCP tool lets AI agents batch-fill missing meta descriptions.
* Update: Redesigned the dashboard with a Movers block, compact AI bots snapshot with analytics modal, Search Console visibility chart, and moved module toggles into Settings.
* Update: Rebuilt the Search Console tab around a weekly workflow with a performance chart, switchable opportunities workspace, and compact top-queries list.
* Update: Condensed the Content SEO toolbar and header into a single calm toolbar with overflow menu, and moved filter views and opportunity chips to the bottom bar.
* Update: Refreshed the readme to replace the retired Search Engine Ranking with Search Console Insights and Content Intelligence, and documented IndexNow and referral-spam filtering.
* 🎵 Discuss with others about Seo Engine on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/seo-engine/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.7.8 (2026/06/10) =
* Fix: Visitors panel now shows "No visits in the last 30 days" instead of empty bars on posts with no traffic.

= 0.7.7 (2026/06/10) =
* Add: Per-post Google Search Console data throughout Content SEO, including row metrics, a Search pulse in the post editor, and a Search Visibility block on the dashboard.
* Add: Redesigned post card with an audience panel showing AI bots, Search Console, and a 30-day visitors chart, plus a to-do issue list with in-place score spinner and Reset issues action.
* Add: Language filter (Polylang/WPML) to Bulk SEO, matching the existing Content SEO filter.
* Add: "Last insight" timestamp next to the Daily Insights refresh button.
* Update: AI Content Intelligence checks are now gated behind Pro.
* Update: Search Console tab reworked into actionable sections: pages with issues, top queries with landing pages, and most-visited pages with their top query.
* Fix: Thin Content bulk list incorrectly showed "Will be hidden" on every row; unselected posts now correctly show as kept in search.
* Fix: Bulk SEO "Generate all" and "Apply selected" actions could not be stopped once started; the progress bar stop button now works.
* Fix: Reserved-height spinners added to the post card so Search and Visitors data no longer cause layout jumps while loading.

= 0.7.6 (2026/06/03) =
* Fix: Bulk SEO proposals not visible due to broken style variables.
* Update: Issue tooltips now include a resolve hint.
* Add: Expandable diff preview for grammar and alt proposals.
* Update: Thin-content noindex is now opt-in for well-scored posts.

= 0.7.5 (2026/06/02) =
* Add: Bulk SEO tab for fixing SEO issues by type across multiple posts at once.
* Update: Content SEO redesigned as a full posts manager with a shared analysis toolbar.
* Update: Cleaner card layout in Content SEO.
* Update: Simpler, insights-first dashboard.

= 0.7.4 (2026/05/30) =
* Update: Improved logging for live content processing.
* Fix: Removed unused excluded taxonomies and tax query from post sitemap.
* Fix: Bulk Scan button now checks for AI Engine availability before proceeding.
* Add: Sitemap Types and Taxonomies clean up.

= 0.7.3 (2026/05/20) =
* Update: Deprecated the llms.txt editor and removed the chunkability signal, following Google's May 2026 AI Optimization Guide.
* Add: First-hand originality check has been strengthened.
* Add: JavaScript-rendered content detector.
* Add: AI Overview cannibalization view in Search Console.

= 0.7.2 (2026/05/17) =
* Update: Redesigned the LLMs tab with live-status indicator, size and links stats, AI-generation and delete actions, and an explanatory notice about llms.txt.
* Update: The llms.txt template now seeds from real pages and recent posts instead of placeholder text.

= 0.7.1 (2026/05/16) =
* Add: Google Search Console integration with OAuth, multi-property support (including Polylang/WPML multi-domain), and a new Search Console dashboard tab showing overview stats, quick wins, top pages, and top queries.
* Add: Several new MCP tools — `gsc_site_pulse`, `gsc_weekly_digest`, `quick_wins`, `post_pulse`, `status`, `suggest_seo_title`, `suggest_internal_links`, `generate_internal_link_placements`, and `get_orphan_pages`.
* Update: Reworked the Readability check as "Content Clarity," now scoring how easy a post is to skim and extract by AI bots, with concrete suggestions instead of a Flesch number. The check is off by default; existing internal data keys are preserved for API and MCP consumers.
* Fix: `og:type` no longer incorrectly emits "article" on the homepage when a static front page is set; it now correctly uses "website."
* Fix: MCP tools now perform real text search, support site-wide aggregate for `get_issues`, track Googlebot variants, and fall back to CrUX when PageSpeed is unavailable.

= 0.7.0 (2026/05/10) =
* Add: Redirections + 404 module — manage URL redirects, monitor 404 errors, and convert any 404 into a redirect with one click.
* Add: Optional auto 301 when a published post or page slug changes.
* Add: Regex match type for redirect rules.

= 0.6.5 (2026/04/25) =
* Add: Google Setup documentation link.
* Add: Canonical URL support in the post editor.
* Fix: AI suggestions now use the post's actual language instead of the global language on Polylang/WPML sites.
* Update: Better UI/UX.

= 0.6.4 (2026/04/15) =
* Fix: Downgraded XSL version from 2.0 to 1.0 in sitemap stylesheets for broader compatibility.
* Update: Improved sitemap file path handling and file writing logic.
* Update: Refactored robots.txt and llms.txt handling to use dynamic paths and improved file writing logic.
* Update: Empty LLMs now use a template instead of an error message.
* Fix: Corrected NekoMessage variant.
* Update: Switched to AI Engine's new hasAI() and hasMCP() helpers; MCP no longer requires an API key.
* Add: UTF-8 BOM for llms.txt.
* 🎵 Discuss with others about Seo Engine on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/seo-engine/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.6.3 (2026/03/10) =
* Fix: Corrected sitemap last modified dates so search engines receive accurate update information.
* Update: Improved sitemap generation to avoid unnecessary repeated processing.
* Update: Extended category handling to work with all relevant taxonomies.
* Add: Introduced bulk actions for categories to manage SEO settings more quickly.
* Update: Automatically disable dependent child features when the Technical SEO module is inactive to prevent confusion.

For older releases, see [changelog.txt](https://plugins.svn.wordpress.org/seo-engine/trunk/changelog.txt).

