=== PlugYourBlog ===
Contributors: nexrtechnologies
Tags: blog, seo, content, ai writer, publishing
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your PlugYourBlog posts on your WordPress site, at your own blog address, updated the moment you publish.

== Description ==

PlugYourBlog (https://plugyourblog.com) writes and publishes SEO-ready blog posts. This plugin brings them into your WordPress site:

* Posts appear at your blog address (for example yoursite.com/blog/your-post), using your theme.
* New and changed posts arrive within seconds (signed, verified messages), with a check every 15 minutes as a backup.
* Works with Yoast SEO and Rank Math: titles, descriptions and canonical links are filled in for you. Without an SEO plugin, PlugYourBlog adds them itself, plus structured data.
* Featured images are copied into your Media Library.
* Unpublished posts move to the bin, so nothing is lost.

You need a PlugYourBlog account (free during the beta). The plugin talks only to PlugYourBlog, using the API key you paste in. Details are under "External services" below.

== External services ==

This plugin connects to PlugYourBlog (https://plugyourblog.com), the service where you write and publish your posts. Without it the plugin has nothing to show.

* **When you press Connect:** your API key is sent to PlugYourBlog to check it, together with this site's webhook address (yoursite.com/wp-json/plugyourblog/v1/webhook), so PlugYourBlog can tell your site when a post changes.
* **When a post is published, changed or removed, and every 15 minutes as a backup:** the plugin asks PlugYourBlog for your posts (titles, text, SEO details, author and image addresses). Each request sends your API key and, in the User-Agent, the plugin version and your site's address.
* **When a post has a featured image:** the image is downloaded once from PlugYourBlog's image storage (hosted for PlugYourBlog by Supabase) into your Media Library.
* **When you press Disconnect:** nothing is sent. The plugin forgets your key and stops asking for posts, and messages from PlugYourBlog are no longer accepted.

No information about your site's visitors is sent anywhere.

PlugYourBlog terms of service: https://plugyourblog.com/terms
PlugYourBlog privacy policy: https://plugyourblog.com/privacy

== Installation ==

1. In WordPress: Plugins → Add New, search for "PlugYourBlog", then Install and Activate.
2. In PlugYourBlog: your site → Connect → WordPress plugin → Connect automatically. Your WordPress opens at Settings → PlugYourBlog; press "Connect to PlugYourBlog". (Or create a key in PlugYourBlog under Settings → API & webhooks and paste it in Settings → PlugYourBlog.)
3. Back in PlugYourBlog: Connect → Check connection.

== Frequently Asked Questions ==

= Can I edit posts in WordPress? =
Edit them in PlugYourBlog. Changes made in WordPress are replaced on the next update.

= How do I change the blog address? =
In PlugYourBlog: Settings → Blog address. The plugin moves the blog on its next check (or press Sync now).

= My site already has a blog at /blog. Will this replace it? =
No. The plugin only takes its blog address after you connect, and it won't connect to an address your site already uses (a page, your Posts page, or post addresses like /blog/my-post). Choose another address in PlugYourBlog, such as /articles, and connect again. Your existing posts are never changed.

== Screenshots ==

1. Write and edit posts in PlugYourBlog; they appear on your WordPress site at your blog address.
2. Plan posts on the content calendar; scheduled posts go live on your site automatically.

== Changelog ==

= 1.1.0 =
* One-click connect: press "Connect automatically" in PlugYourBlog, then "Connect to PlugYourBlog" in WordPress. No key to copy.
* Works with hosts that install the plugin for you (for example Hostinger through PlugYourBlog).

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
Adds one-click connect from PlugYourBlog. No changes needed if you're already connected.
