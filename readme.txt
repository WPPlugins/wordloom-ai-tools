=== Wordloom AI – AI Writing Tools ===
Contributors: parasuc
Tags: ai, ai writer, ai content, seo, translate
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI writer for WordPress: refresh old posts, write excerpts, SEO titles and meta descriptions, and translate posts right in the block editor.

== Description ==

Wordloom AI is a lightweight AI writing assistant for WordPress. It adds a small, focused AI panel to the block editor and a single AI Tools screen in the dashboard, so you can improve AI content, SEO titles and translations without copying text into a separate chatbot.

It is built for bloggers, small businesses and agencies who want to keep old posts fresh, publish better SEO copy and reach readers in other languages.

**Free features**

* **Refresh article** — improves clarity and flow while keeping facts, names, numbers, links and headings. Every change is a revision you can roll back.
* **Write excerpt** — writes the excerpt field in the author's voice.
* **SEO title** — returns a title under 60 characters and a meta description under 155 characters.
* **Translate article** — translates a post into nine languages while keeping tone, headings and proper names.
* **10 free AI actions every month** for each site, without an account or a license key.

The free plan is fully functional within its monthly allowance. No feature is time-limited or disabled after a trial.

**Wordloom AI Pro** (optional, separate plugin) adds a larger monthly allowance, credit packs, new-article writing with AI-generated images, bulk refresh and a layout library. The free plugin never requires it.

== External service ==

This plugin sends requests to the Wordloom AI API at `https://wordloom.xingke888.com/api/ai`, operated by the plugin author.

* **What is sent:** the post text you choose to process, the requested task, the target language (for translation), and your site URL (used only to count the free monthly allowance).
* **What is received:** the AI-generated text returned to your editor.
* **What is stored:** per-site monthly counters and per-network daily counters. Post text is processed for the request and is not stored by the service.
* **When:** only when you press one of the AI buttons.

The service requires an internet connection. By using the AI buttons you agree to send the selected post text to this service. See the privacy policy at https://wordloom.xingke888.com/privacy.html.

== Installation ==

1. Install the plugin from the Plugins screen, or upload the zip through **Plugins → Add New → Upload Plugin**.
2. Activate it.
3. Open any post in the block editor and choose the **Wordloom AI** panel, or go to **Wordloom AI → AI Tools**.

No account, API key or license is needed for the free plan.

== Frequently Asked Questions ==

= Do I need an account? =

No. The free plan works without an account or a license key. The site URL is used only to count the monthly allowance.

= What happens when the 10 free actions are used up? =

The AI buttons stop until the next calendar month. You can upgrade to Wordloom AI Pro for a larger monthly allowance and credit packs.

= Is my post content stored? =

No. The text is sent to the AI service for the request and is not stored after the response. Usage counters contain no post content.

= Does it work with any theme? =

Yes. The tools live in the block editor and work with any block theme on WordPress 6.6 or newer.

= Can I use it on client sites? =

Yes. Each site gets its own free monthly allowance.

== Screenshots ==

1. The Wordloom AI panel in the block editor — refresh, excerpt, SEO title and translation in one place.
2. Refresh article: the AI improves clarity and flow, then you replace the post content with one click.
3. SEO title and meta description, with live character counts for the 60 / 155 limits.
4. Translate posts into nine languages, including Japanese, Chinese, Spanish, French and German.
5. The AI Tools screen: refresh any published post and see how many free AI actions are left this month.
6. A quick tour of the editor tools.

== Changelog ==

= 1.0.2 =
* Clearer allowance and upgrade messages in the editor and on the AI Tools screen, including when the monthly allowance resets.
* Added a "See Pro plans" link on the Plugins screen.

= 1.0.0 =
* First release: refresh, excerpt, SEO title, translation, and 10 free AI actions per site per month.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
