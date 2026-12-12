=== BoltChat AI ===
Contributors: stackbolt
Tags: chatbot, ai, gemini, support, faq
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI website assistant that answers visitors from your own pages, products, FAQs and files, using your own Google Gemini API key.

== Description ==

BoltChat AI adds a small chat launcher to your site. Visitors ask questions and get short answers taken from your own content, with links to the pages the answer came from. When the answer is not on your site, the assistant says so instead of guessing.

* Bring your own Google Gemini key. No BoltChat account and no middleman server.
* Learns from your published pages, posts and WooCommerce products, plus FAQ entries, text snippets, extra URLs on your domain and .txt/.pdf files.
* Never indexes drafts, private or password-protected posts, or members-only content (YITH Membership, MemberPress, Paid Memberships Pro), or pages marked noindex.
* Light on page speed: a ~2 KB deferred launcher; the chat window loads only when opened.
* Conversations, feedback, unanswered questions, token usage and estimated cost in the WordPress admin.
* Rate limits, a daily token budget, spam checks, data retention, and WordPress privacy export/erase support.

== Installation ==

1. Upload the ZIP in Plugins > Add New > Upload Plugin and activate it.
2. Add your Gemini key to wp-config.php (recommended):
   `define( 'BOLTCHAT_GEMINI_API_KEY', 'your-key-here' );`
   Or paste it in BoltChat AI > Providers, where it is stored encrypted.
3. Follow the setup wizard: test the connection, choose what to learn from, try the test chat, then switch the chat on for visitors.

The chat starts in admins-only preview mode, so visitors see nothing until you switch it on.

== Frequently Asked Questions ==

= Do I need a real server cron? =
Background indexing runs on WP-Cron. On low-traffic sites, or when WP-Cron is disabled, add a real cron job that calls wp-cron.php every minute, or run `wp boltchat run_jobs`.

= Will caching plugins break the chat? =
No. The chat talks to the REST API with no cookies on the public routes and sends no-store headers. Exclude `/wp-json/boltchat/` from page caching if your cache plugin caches REST responses.

= What data goes to Google? =
The visitor's question, recent turns of the same conversation and the matching snippets of your own public content. Nothing else about the visitor is sent.

== Changelog ==

= 0.1.5 =
* The chat header now ends in the same small wave edge as the StackBolt offer bar; the welcome card sits below it instead of overlapping.

= 0.1.4 =
* New chat widget look: sparkle logo on a circle, "Ask Bolt" launcher pill, a large greeting in the header before the first message, starter questions as full-width buttons.
* Answers show a small logo avatar, sources as simple grey links with a link icon, and heart / broken-heart feedback (red and black when chosen).
* Paper-plane send button; the footer no longer shows the site address.

= 0.1.3 =
* Fix: questions like "starting price for memberships" picked other products' prices. Search now matches singular and plural words and ranks chunks by how many of the question's words they contain, merged with keyword matches.
* The assistant may compare facts across pages (for example the lowest price) instead of refusing.
* Titles are stored as plain text (no more &#8211; or &amp;).

= 0.1.2 =
* Fix: WooCommerce products were not in the knowledge base by default, so the bot could not answer prices. Products are now included, and existing sites re-crawl once after the update.
* Fix: product price, sale price, SKU and stock were dropped on some themes; they are now stored first in each product's knowledge.
* Switching on a content type in Knowledge settings starts indexing it straight away.

= 0.1.1 =
* Fix: the knowledge base stayed empty unless an admin started indexing by hand. The first crawl now starts by itself, newly published posts are learned straight away, and the daily sync picks up new content.
* Dashboard warns when the knowledge base is empty, with an "Index my site now" button.
* Gemini timeout raised from 20 to 30 seconds.

= 0.1.0 =
* First version.
