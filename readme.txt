=== Proselay AI Article Designer ===
Contributors: smartcontentseo
Tags: ai, content, seo, design, blog
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let AI turn any post into a visually designed article with its own layout: timelines, tables, cards, sliders and FAQs.

== Description ==

Proselay AI Article Designer turns ordinary blog posts into visually designed articles: timelines for steps, comparison tables, card grids, sliders, galleries, stat blocks, FAQ accordions and callouts, chosen by AI for each post. Every article gets its own hand-crafted HTML and CSS that follows your site's colours and fonts.

**Design with Proselay**

* Click "Design with Proselay" in the post editor. The AI redesigns the post; your original post is kept, and "Revert to original post" brings it back at any time.
* Preview on desktop, tablet and mobile widths inside your own theme.
* Every new design is checked at phone and tablet widths. If text overlaps or sticks out, the AI is asked to fix it once, automatically (usually a few cents).
* Select any part of the article, leave a comment ("make this a slider", "add a comparison table here") and ask the AI to apply all comments in one go. Every revision is saved as a version you can restore.
* Change the post's primary and accent colours instantly, without another AI call.
* Replace any photo in one click with a free stock photo (Pexels, Wikimedia Commons or Openverse) or an image from your Media Library.
* Long posts are designed in parts and joined, so length is not a limit.
* Publish or schedule like any other post. For posts already live, the new design only goes live when you click "Update post".
* Proselay posts stay in the normal Posts list, with a badge, a column and filters.
* Each article's CSS is scoped to that post and every class is prefixed, so it never clashes with your theme.

**Bring your own AI**

On WordPress 7.0 and later, the plugin uses the AI provider you connected in Settings > Connectors, through the WordPress AI Client. You can also choose Claude (Anthropic), ChatGPT (OpenAI) or Google Gemini in the plugin settings and use your own API key; this also works on older WordPress versions and shows live progress on long posts. Google Gemini's Flash models offer a free tier.

* See the estimated AI cost of every task, per post and per month.
* AI tasks run in the background on your server, so you can close the tab, and they retry automatically after temporary provider errors.
* Your words and figures stay yours: the AI is told to keep your numbers exactly and never to invent prices, statistics or testimonials.

**SEO friendly**

* The design is normal HTML in your post, so Yoast SEO, Rank Math and caching plugins work as usual.
* FAQ sections get FAQPage structured data automatically.
* Responsive images (srcset) for photos from your Media Library.

**Proselay Pro**

The free plugin converts as many posts as you like. Pro, sold separately, adds:

* An AI writer that plans and writes SEO posts with photos, a cover photo and internal links.
* Converting many posts at once.
* A content plan that writes and publishes posts on a schedule, from your own titles or from topics the AI suggests and you approve.

== Installation ==

1. Upload the plugin and activate it.
2. Go to **Proselay** in the admin menu. Use the AI provider connected to WordPress, or choose one and paste your API key. Then click "Detect from site" to pick up your theme's colours and fonts, then save.
3. Recommended: add a free Pexels API key for more and better stock photos.
4. Open any post in the editor and click **Design with Proselay**.

API keys can also be defined in `wp-config.php` instead of the database:

`define( 'SCSEO_API_KEY', '...' );     // Claude`
`define( 'SCSEO_OPENAI_KEY', '...' );  // ChatGPT`
`define( 'SCSEO_GEMINI_KEY', '...' );  // Gemini`
`define( 'SCSEO_PEXELS_KEY', '...' );  // Pexels (optional)`

== Frequently Asked Questions ==

= Do I need an API key? =

Yes, from an AI provider. Either connect it once for the whole site in Settings > Connectors (WordPress 7.0 or later), or paste a key for Claude, ChatGPT or Gemini in the plugin settings. Any AI cost is billed to that account. Gemini's Flash models have a free tier.

= How much does the AI cost? =

It depends on your provider, model and post length. The plugin shows the estimated cost after each task, in the Posts list and per month on the Proselay dashboard. Your provider's bill is the exact amount.

= Will the AI make up facts or numbers? =

It is instructed not to. It keeps your numbers exactly and adds none. Always review AI output before publishing.

= Can I go back to my original post? =

Yes. The post as written in the WordPress editor is kept. "Revert to original post" restores it and removes the AI design and its versions.

= Will converting change my live post right away? =

No. For published posts, the new design is a draft until you review it and click "Update post" in the Proselay editor. Drafts follow the design immediately.

= Does it work with page builders such as Elementor or Divi? =

It works on the same site, but not on a post that is itself built with a page builder, because the builder shows its own design instead of the post content. The plugin tells you before any AI call. Use a post made with the WordPress editor.

= Does it work with the classic editor? =

Yes, with both the block editor and the classic editor.

= Can I try it without an API key? =

For development, add `define( 'SCSEO_MOCK_AI', true );` to `wp-config.php`: the plugin returns fixed sample content instead of calling an AI.

== Screenshots ==

1. Before and after: the same words, with a layout chosen for the content.
2. One button in the WordPress editor converts the post.
3. Click any part, leave a comment and let the AI revise everything in one go.
4. Change colours instantly, or give the AI design instructions and start again.
5. Preview on desktop, tablet and mobile widths inside your own theme.
6. Proselay posts stay in your normal Posts list, with the AI cost of each post.
7. The dashboard: first steps, recent posts and monthly AI usage.

== External services ==

This plugin contacts third-party services only for the tasks you start or schedule. Nothing is sent just by installing or activating it. Requests are made:

* **When you start a task:** converting or redesigning a post, asking the AI to revise it, or searching for and importing photos. Pro adds creating an outline, writing a post and suggesting topics.
* **Later, in the background, for a task you already started:** AI tasks run on your server through WP-Cron and background requests, so they continue after you close the page. Long posts are sent in several requests. If the AI service has a temporary error or the server interrupts the task, it is retried automatically, up to 3 attempts for each step.
* **Automatically, once per new design:** if the phone and tablet check finds overlapping or overflowing content, the AI is asked once to fix it.
* **On a schedule (Pro only):** posts in the content plan and bulk conversions are processed one after another in the background, at or before their planned dates, without further clicks. To stop them, delete the items from the plan.


**AI provider (the one you choose in the settings, or the one connected to WordPress in Settings > Connectors)** — receives the post title and content, your instructions and comments, and small thumbnails of the related images. Pro's AI writer also sends thumbnails of related Media Library images and of candidate stock photos, so the AI can choose among them, and the titles of your posts when it suggests topics or internal links.

* Anthropic (Claude): https://api.anthropic.com — [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy](https://www.anthropic.com/legal/privacy)
* OpenAI (ChatGPT): https://api.openai.com — [Terms](https://openai.com/policies/services-agreement), [Privacy](https://openai.com/policies/privacy-policy)
* Google (Gemini): https://generativelanguage.googleapis.com — [Terms](https://ai.google.dev/gemini-api/terms), [Privacy](https://policies.google.com/privacy). On Gemini's free tier, Google may use submitted data to improve its products.

**Stock photos** — when you search for a replacement photo (or Pro's AI writer looks for photos), the search keywords and your site's address (as the software identifier these services ask for) are sent. Search results show thumbnails loaded from the photo service in your browser. Chosen photos are downloaded into your Media Library; the author, source and license are stored in the image description, and CC BY photos get a credit line in the post.

* Pexels (used when a Pexels API key is set): https://api.pexels.com — [Terms](https://www.pexels.com/terms-of-service/), [Privacy](https://www.pexels.com/privacy-policy/)
* Wikimedia Commons (public-domain, CC0 and CC BY images): https://commons.wikimedia.org — [Terms](https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use), [Privacy](https://foundation.wikimedia.org/wiki/Policy:Privacy_policy)
* Openverse (public-domain, CC0 and CC BY images): https://api.openverse.org — [Terms](https://docs.openverse.org/terms_of_service.html), [Privacy](https://wordpress.org/about/privacy/)

**Embedded videos** — only if your post contains a YouTube or Vimeo video. The player is loaded when a visitor clicks play, not before; the visitor's browser then connects to that service, which receives the visitor's IP address and the video ID.

* YouTube (privacy-enhanced mode): https://www.youtube-nocookie.com — [Terms](https://www.youtube.com/t/terms), [Privacy](https://policies.google.com/privacy)
* Vimeo: https://player.vimeo.com — [Terms](https://vimeo.com/terms), [Privacy](https://vimeo.com/privacy)

**Freemius** — used for Pro licenses, trials and upgrades. Nothing is sent unless you choose "Allow & Continue" on the welcome screen, start a trial, or activate a license; you can press "Skip" and use the plugin as usual. If you allow it, your name, email, site address, WordPress, PHP and plugin versions are sent to Freemius.

* Freemius: https://freemius.com — [Terms](https://freemius.com/terms/), [Privacy](https://freemius.com/privacy/)

== Changelog ==

= 1.0.0 =
* Initial release.
