=== ForgeHub LLMs.txt & AI Crawler Manager ===
Contributors: wpforgehub
Tags: llms.txt, ai seo, robots.txt, gptbot, claudebot
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve a virtual /llms.txt Markdown index of your site and latest 20 posts, plus Pro per-bot robots.txt rules, /llms-full.txt export, and bot hits.

== Description ==

**ForgeHub LLMs.txt & AI Crawler Manager** automatically publishes a clean, standards-aligned `/llms.txt` Markdown index at your site root using a virtual rewrite rule—no manual text files, no FTP edits, and zero frontend bloat.

### Key Features (Free Version)
* **Virtual `/llms.txt` Endpoint**: Dynamically serves your site title, tagline (or custom summary), and latest 20 published posts in clean Markdown format.
* **Automatic Excerpt Summaries & Optional Pages**: Include concise Markdown summaries beside each post and optionally list top-level pages.
* **Smart Transient Caching**: Caches generated Markdown automatically and refreshes whenever you publish, update, or delete content.
* **Live Admin Preview & One-Click Copy**: Inspect your live `/llms.txt` output right from **Settings > LLMs.txt**, copy Markdown, or rebuild rewrite rules in one click.
* **Zero Frontend Assets & Local Execution**: 100% local PHP with zero external API calls, zero cloud dependencies, and WCAG 2.1 AA admin contrast.

### Pro Features (Separate Commercial Plugin)
Need granular AI crawler governance and full-text LLM indexing? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/llms-txt/) and is not bundled in this free plugin:
* **Per-Bot `robots.txt` Controls**: Set individual `Allow` or `Disallow` rules for **GPTBot**, **ClaudeBot**, **PerplexityBot**, and **Google-Extended**.
* **Full-Text `/llms-full.txt` Export**: Export selected post categories and WooCommerce products (including SKU, price, and description) as structured full-text Markdown.
* **AI Bot Hit Counter**: Track visits from GPTBot, ClaudeBot, PerplexityBot, Google-Extended, ChatGPT-User, OAI-SearchBot, and more with last path and UTC timestamp.
* **Expanded Post Cap**: Index up to 100 posts in `/llms.txt` and up to 200 items in `/llms-full.txt`.

== Installation ==

1. Upload the `forgehub-llms-txt` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Open **Settings > LLMs.txt** to preview your live `/llms.txt` output and customize your site summary.

== Frequently Asked Questions ==

= Does this plugin create a physical file on my server? =
No. It serves `/llms.txt` (and Pro `/llms-full.txt`) dynamically via WordPress virtual rewrite rules, keeping your root directory clean and always up to date.

= How many posts are included in the Free version? =
Free includes up to the latest 20 published posts (configurable from 1 to 20) plus optional top-level pages. Pro expands this up to 100 posts and adds `/llms-full.txt` full-text export.

= Can I block or allow specific AI bots like GPTBot or ClaudeBot? =
Yes. The Pro edition adds dedicated `User-agent` rules in WordPress virtual `robots.txt` for GPTBot, ClaudeBot, PerplexityBot, and Google-Extended.

= Does it slow down my site or call external APIs? =
No. It loads zero frontend CSS/JS, makes zero external network requests, and caches generated Markdown in WordPress transients.

== Screenshots ==

1. ForgeHub LLMs.txt & AI Crawler Manager settings screen with live /llms.txt Markdown preview, KPI cards, and crawler controls.

== Changelog ==

= 1.0.0 =
* Initial stable release with virtual /llms.txt Markdown index (site title, description, latest 20 posts), transient caching, and live preview, plus Pro per-bot robots.txt rules (GPTBot, ClaudeBot, PerplexityBot, Google-Extended), /llms-full.txt full-text export, and AI bot hit counter.
