=== HelpCenter.io – Smart Widget & FAQ Sections ===
Contributors: helpcenterio
Tags: faq, help center, knowledge base, help widget, ai search
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add the HelpCenter.io smart widget, place FAQ sections on any page, and serve your help center at a path of your site.

== Description ==

[HelpCenter.io](https://helpcenter.io) hosts your help center. This plugin brings it to your WordPress site:

* **The smart widget.** A help button on your pages that opens your help center in place: visitors search, read articles and ask AI without leaving the page.
* **FAQ sections.** Write the answers once in HelpCenter.io and show them on any page with a block or a shortcode. Edit a question in HelpCenter.io and every page that shows it changes with it.
* **Subfolder hosting.** Serve your help center at a path of your site, such as `example.com/help`, so readers stay on your domain and search engines credit it with your articles.

= Set up in a minute =

Paste a Read & write API key and click Connect, and the plugin:

* installs the widget on every page, with no code to copy;
* adds your site to the help center's allowed websites, so the widget is not refused (the most common reason a widget does not appear);
* shows a checklist of what is left to set up, each item with its fix;
* lists your FAQ sections in the block editor, so you pick one instead of copying its code.

= Widget options =

* Show it on every page, only on some, or on every page except some (`/pricing`, `/docs/*`).
* Bottom right or bottom left.
* Follow the page's language. With WPML, Polylang or another translation plugin, each page opens the help center in its own language.
* Hide the help button and open the widget from your own menu links: link a menu item to `#helpcenter`.
* Turn proactive messages on or off.
* Respect visitors' cookie choices with any consent plugin that supports the WP Consent API.

= FAQ sections =

* The **FAQ Section** block: pick a section, see its questions in the editor, and fix "not shown on this site" in one click.
* The `[helpcenter_faq id="…"]` shortcode, for the classic editor, widgets and page builders.
* FAQ structured data (schema.org `FAQPage`) for the questions on each page, so search engines and AI assistants can read them.

= Your help center at your own address =

With subfolder hosting, WordPress serves your help center from a path you choose, such as `https://www.example.com/help`. There is nothing to set up on your server: the plugin passes every request under that path to HelpCenter.io and sends its answer back, pages, search, sign-in and forms included.

* Choose the path and click **Start testing**. HelpCenter.io's setup check then runs through your site and shows each step, with what to fix.
* Go live in HelpCenter.io when you are ready: your help center's own address then sends readers, and search engines, to your path.
* Your `robots.txt` points search engines at the help center's sitemap.
* Help center pages are never served from a page cache, so each reader keeps their own session. The plugin's screen names the few host caches that need to be told so.

Subfolder hosting is part of HelpCenter.io plans that include it, and needs an API key allowed to manage subfolder hosting.

= Sign WordPress users in =

Already have members on WordPress? With HelpCenter.io single sign-on, signed-in users read your private articles in the widget, and on the help center itself, without a second account. Choose which roles are signed in. HelpCenter.io makes each one a reader, never a member of your team.

The widget, FAQ sections, subfolder hosting and single sign-on are part of HelpCenter.io plans that include them. [See pricing](https://helpcenter.io/pricing).

== Installation ==

1. Install and activate the plugin.
2. Open **HelpCenter.io** in the admin menu.
3. In HelpCenter.io, go to **Settings → API & webhooks → API keys**, create a key named "WordPress" with **Read & write** access, and paste it into the plugin.

That's it: the widget is live. Add a FAQ section to any page with the **FAQ Section** block.

No API key? Paste your widget ID instead, from **Embeddables** in HelpCenter.io. You then add your site to **Settings → Access & security → Embedding origins** yourself, and paste each FAQ section's key into the block.

== Frequently Asked Questions ==

= The widget does not appear. What do I check? =

Open **HelpCenter.io** in the admin menu. The **Setup** list names what is missing. Most often it is your site's address not being on the help center's **Embedding origins**: with a Read & write key, click **Allow** next to it.

Also check that the widget is switched on, that the page is not excluded by your page rules, and clear your page cache after changing settings.

= My site is reached at both www and without www. =

HelpCenter.io treats them as different websites. Add both to **Embedding origins** in HelpCenter.io, or a single entry starting with a dot (`.example.com`), which covers the domain and all its subdomains.

= A FAQ section shows in the editor but not on the page. =

HelpCenter.io draws a section only on the websites listed under its **Display on URLs**. The block warns you when your site is missing; click **Show it on** to add it, or use **Allow all on this site** on the plugin's screen.

= How do I sign WordPress users in to my help center? =

1. In HelpCenter.io, open **Settings → Access & security → Single sign-on**, choose **JWT (HS256)**, generate a **Shared secret** and copy it.
2. In WordPress, open **HelpCenter.io**, switch on **Sign WordPress users in to the help center**, paste the secret and save.
3. Copy the **Login URL for your help center** the plugin shows (it ends in `admin-post.php?action=helpcenter_io_sso`), paste it as the **Login URL** in HelpCenter.io and click **Save JWT settings**.

Signed-in users now read private articles in the widget. On a private help center, a reader who is not signed in is sent to your WordPress login and comes straight back. If you set an issuer or audience in HelpCenter.io, enter the same values under **Issuer and audience**.

= Does it slow my site down? =

The widget loads asynchronously, after your page. FAQ structured data is cached on your server for six hours, so a page view does not wait for HelpCenter.io.

With subfolder hosting, a help center page passes through your server on its way to the reader. The plugin answers it before WordPress loads your theme, so the extra time is mostly the trip from your server to HelpCenter.io. The rest of your site is not touched.

= How do I serve my help center at example.com/help? =

1. In HelpCenter.io, open **Settings → API & webhooks → API keys** and tick **Allow managing subfolder hosting** for the key this site uses. Only an Owner or Admin can tick it. A key with it can read the proxy secret, so give it only to this site.
2. In WordPress, open **HelpCenter.io**. Under **Subfolder hosting**, choose the path and click **Start testing**. HelpCenter.io runs one setup check of a help center at a time, and at most 10 a minute.
3. When the setup check passes, open your help center at its new address and look around. Then click **Go live in HelpCenter.io**.

Going live, going back to testing and replacing the proxy secret happen in HelpCenter.io, under **Settings → Domains & redirects → Subfolder hosting**. **Turn off subfolder hosting** on the plugin's screen gives the path back to WordPress.

= My host caches pages. What do I exclude? =

Help center pages carry each reader's own session and form token, so they must never come from a page cache. The plugin marks them as not cacheable, which caching plugins (WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache) and most hosts respect. Clear your cache once after you start.

A few caches answer before WordPress runs and need your path excluded:

* **Kinsta**: ask Kinsta support to bypass the server cache for the path, and Edge Caching if it is on. MyKinsta has no setting for it.
* **WP Engine**: ask WP Engine support to exclude the path from the page cache, and from Edge Full Page Cache if you use it.
* **SiteGround**: **Speed Optimizer → Caching → Exclude URLs from Caching**, and add the path.
* **Cloudflare**: add a Cache Rule with **URI Path starts with** your path and **Bypass cache**.

= What does robots.txt get? =

While subfolder hosting is on, WordPress adds a `Sitemap:` line with your help center's sitemap to the `robots.txt` it writes. If a real `robots.txt` file sits in your site's root folder, WordPress does not write one; the plugin's screen shows the line to copy into it.

= My site is behind a CDN or load balancer. Which visitor address does HelpCenter.io see? =

The plugin sends HelpCenter.io the address the request came from, in `X-Forwarded-For`. Behind a CDN or load balancer that is the CDN's address, unless your host already puts the visitor's in `REMOTE_ADDR` (most managed WordPress hosts and Cloudflare's own plugin do). Otherwise, return the visitor's address from the `helpcenter_io_proxy_visitor_ip` filter, read from a header only your CDN can set.

= Where is my API key stored? =

In your WordPress database, never in your pages. Visitors never see it. The single sign-on secret is kept the same way.

= Does it work with page caching? =

Yes. Clear the cache after you change the plugin's settings. With single sign-on, a signed-in user's page carries a sign-in token that HelpCenter.io accepts once and only for five minutes, and the widget asks your site for a fresh one whenever it needs it. Caching plugins serve signed-in users uncached pages by default; keep it that way.

= Can I change what the widget sends? =

Developers can use the `helpcenter_io_widget_options` filter for the widget's options, `helpcenter_io_show_widget` to decide per page whether it loads, `helpcenter_io_sso_claims` for the sign-in token, `helpcenter_io_sso_user_allowed` for who is signed in, `helpcenter_io_faq_schema` for the structured data, and `helpcenter_io_proxy_visitor_ip` and `helpcenter_io_proxy_args` for subfolder hosting's requests.

== External services ==

This plugin connects your site to HelpCenter.io, a hosted help center service run by HelpCenter.io. It is what the plugin is for: without it, nothing shows.

* **The widget script**, `https://helpcenter.io/js/init.js`, loads in your visitors' browsers on the pages the widget or a FAQ section shows on. The browser then talks to HelpCenter.io to draw the widget and FAQ sections, to search and read your help center, and to answer AI questions. It sends the page's address, the visitor's language, what they search for or ask, and, unless a consent plugin says the visitor declined statistics cookies, usage statistics.
* **The HelpCenter.io API**, `https://api.helpcenter.io`, is called from your server with your API key when you connect, when the plugin's screen checks your setup, when the block editor lists your FAQ sections, and when you click Allow. It sends your site's host name, to add it to your help center's allowed websites and to FAQ sections' Display on URLs. With subfolder hosting, it also saves, checks and turns off the address you choose, and reads the subfolder settings about once an hour.
* **Subfolder hosting**, when you turn it on, passes each request under its path (such as `/help`) from your server to your help center's address at HelpCenter.io (`https://<your-help-center>.helpcenter.io`): the page asked for, the visitor's IP address, their browser's headers, the cookies their browser holds for your site except WordPress's and WooCommerce's (so other plugins' and analytics cookies go along with the help center's own), and what they type into its search and forms. HelpCenter.io's answer goes back to the visitor unchanged.
* **FAQ sections**, `https://embed.helpcenter.io`, are read from your server for the block's preview and for the FAQ structured data on your pages. It sends the section's key and the page's language.
* **Single sign-on**, when you switch it on, sends a signed-in user's email address, display name, language, avatar address (often a Gravatar address) and an ID made of your site's host name and their user ID to HelpCenter.io, in a token signed with your shared secret, when they use the widget or sign in to your help center.

HelpCenter.io [terms of service](https://helpcenter.io/legal/terms) and [privacy policy](https://helpcenter.io/legal/privacy).

== Screenshots ==

1. The smart widget on a page: visitors search your help center and read its answers without leaving your site.
2. A FAQ section on a page. Its questions come from your help center, so editing an answer there updates every page that shows it.
3. The FAQ Section block: pick a section and see its questions in the editor.
4. Connect with an API key, in three steps.
5. The Setup list names what is left to do, each item with a one-click fix.
6. Widget settings: where it shows, its position and its language.
7. Single sign-on: WordPress users read your private articles without a second account.
8. Your FAQ sections, each with its shortcode, and a one-click Allow for this site.

== Changelog ==

= 1.1.0 =
* Subfolder hosting: serve your help center at a path of your site, such as `example.com/help`. Choose the path on the plugin's screen, run HelpCenter.io's setup check from there, and go live in HelpCenter.io. WordPress passes the path to HelpCenter.io, keeps help center pages out of page caches, and adds the help center's sitemap to `robots.txt`.

= 1.0.1 =
* Connect now adds your site to the help center's Embedding origins itself when your API key may change them, so the widget shows without a second click. A Read only key still leaves the **Allow** step to you.

= 1.0.0 =
* First release: the smart widget, the FAQ Section block and shortcode, FAQ structured data, guided setup with one-click fixes, and single sign-on for WordPress users.

== Upgrade Notice ==

= 1.1.0 =
Adds subfolder hosting: serve your help center at a path of your site, such as example.com/help.
