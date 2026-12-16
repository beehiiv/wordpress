=== beehiiv ===
Contributors: beehiiv
Tags: newsletter, email, publishing, beehiiv, subscribe
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish WordPress posts as newsletters, grow your email subscriber lists, add signup forms, and send email marketing to your audience with beehiiv.


== Description ==

**The beehiiv integration is available to publications on the Max and Enterprise plans. [Learn more about plans](https://www.beehiiv.com/pricing?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace).**

The official [beehiiv](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace) plugin connects your WordPress site to your beehiiv account so you can create posts in the block editor and send posts to your newsletter subscribers.

Write once in WordPress, publish to your site, and queue the same post for delivery through beehiiv, without copying content between platforms or creating new content for your newsletters.

Three features help you get more from your content. **Subscriber gating** lets you show a preview of a post and keep the rest for readers who subscribe. The **Post Roundup** block collects your posts into a newsletter roundup with cards, so you can point subscribers to more of your writing. The **Newsletter form** puts a beehiiv signup form on any page or post to grow your subscriber list.

= Features =

* Connect your beehiiv account to WordPress
* Create posts in WordPress and publish or schedule them as newsletters through beehiiv
* Manage newsletter settings from the block editor
* Gate part of a post behind a beehiiv subscribe form with the Gated Content block, so readers see a preview and subscribe to unlock the rest
* Collect your posts into a newsletter roundup of cards with the Post Roundup block, with options for columns, author, date and image captions
* Add a newsletter signup form to your website with the Newsletter form, the beehiiv Subscribe Form block, to grow your subscriber list
* Include sponsored content in your newsletters

= Supported blocks =

When you send a post as a newsletter, the plugin includes the post's featured image and converts these WordPress blocks into beehiiv content:

* Heading
* Paragraph
* Image
* List
* Table
* Quote
* Pull quote
* Embed
* Media & Text
* Buttons
* Separator

The editor warns you about any unsupported blocks before you publish. More blocks are coming soon.

= What is beehiiv? =

[beehiiv](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace) is an all-in-one newsletter platform built for creators, writers, and publishers.

It brings together everything you need to write, grow, and monetize an email newsletter in one place.

With beehiiv you can:

* Write and send professional newsletters with a drag-and-drop editor
* Build a website and landing pages for your publication
* Grow your audience with referrals, recommendations, and other built-in growth tools
* Monetize through paid subscriptions, sponsorships, and beehiiv's native ad network
* Track performance with built-in analytics

beehiiv is designed for people who treat their newsletter as a core part of their business, not just another email blast.

You will need an active beehiiv account to use this plugin.

If you do not have one yet, you can [sign up at beehiiv.com](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace).


== Installation ==

= Requirements =

* WordPress 7.0 or later
* PHP 7.4 or later
* An active [beehiiv](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace) account on the Max or Enterprise plan ([learn more about plans](https://www.beehiiv.com/pricing?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace))

= Setup =

1. Install and activate the plugin through the WordPress **Plugins** screen, or upload the plugin files to `/wp-content/plugins/beehiiv/` and activate it.
2. Go to **beehiiv** in the WordPress admin sidebar to open the plugin settings.
3. Click **Connect to beehiiv** and sign in with your beehiiv account to authorize the connection via OAuth.
4. After connecting, select your **Publication** and **Default post template**, then save your settings.
5. Create or edit a post in the block editor, open the **beehiiv** panel in the editor sidebar, and turn on **Send to newsletter** before you publish.

Once connected and configured, any post with "Send to newsletter" enabled will be queued for delivery through beehiiv when you publish (or on the scheduled date you choose).


== External services ==

This plugin connects to beehiiv services hosted at [beehiiv.com](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace).
It is used to authenticate your account, sync publication settings, publish WordPress posts as newsletters, and embed beehiiv subscribe forms on your site.

When you connect your account, the plugin exchanges OAuth credentials with beehiiv. When you send a post as a newsletter, post content and related newsletter settings are sent to the beehiiv API. The subscribe form loads beehiiv’s form script so visitors can join your publication.

= Cookie =

The Gated Content block sets one first-party cookie, `beehiiv_gate_unlocked`, in a reader's browser after they subscribe through the block's form. It keeps the content unlocked on later visits. It holds no personal data. You choose how long it lasts (1 to 365 days, 30 by default) in the beehiiv settings. Add it to your privacy policy or cookie notice if you use the block.

Terms of Use: [beehiiv.com/tou](https://www.beehiiv.com/tou)
Privacy Policy: [beehiiv.com/privacy](https://www.beehiiv.com/privacy)


== Getting Started ==

Plugin settings and the block editor panel include clear, contextual hints and usage notes.

The beehiiv WordPress GitHub repository includes the uncompressed source files: [github.com/beehiiv/wordpress](https://github.com/beehiiv/wordpress).


== Frequently Asked Questions ==

= Does this require a beehiiv account? =

Yes. You need an active beehiiv account on the Max or Enterprise plan to connect the plugin and send newsletters. [Learn more about plans](https://www.beehiiv.com/pricing?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace).

You can create a free account at [beehiiv.com](https://www.beehiiv.com/?utm_source=wordpress&utm_medium=referral&utm_campaign=marketplace).

= How do I connect my beehiiv account? =

Go to **beehiiv** in the WordPress admin sidebar and click **Connect to beehiiv**. You will be redirected to beehiiv to sign in and authorize the connection.

When you return to WordPress, your account will be connected.

= Which WordPress blocks are supported in newsletters? =

The plugin converts common content blocks including headings, paragraphs, images, lists, tables, quotes, pull quotes, embeds, media & text, buttons, and separators. More blocks coming soon.

The editor will warn you about any unsupported blocks before you publish.

= Can I send only a teaser instead of the full post? =

Yes.

Enable snippet mode in the beehiiv post settings panel to send a teaser with a link to the full post on your website.

= How do I gate content behind a subscribe form? =

Add the **beehiiv Gated Content** block to a post, write the preview, and add the content you want to lock. Visitors see the preview, then the rest is blurred and locked until they subscribe through your beehiiv form. Logged-in users always see the full content.

= What does the Post Roundup block do? =

The **Post Roundup** block lists posts as cards, with options for columns, author, date, image captions and a "Read more" link style. It is for newsletters only, so it shows in the editor and in your email but outputs nothing on your website.

= How do I add a newsletter signup form to my site? =

Add the **beehiiv Subscribe Form** block to any post or page and enter your beehiiv form ID. Visitors can then join your newsletter without leaving your site.

= Does the Advertisement block appear on my website? =

No. The beehiiv Advertisement block is for newsletter content only.

It is visible in the editor but does not render on the front end of your site.


== Screenshots ==

1. **Plugin settings (disconnected)** - Connect your beehiiv account from the plugin settings page
2. **Plugin settings (connected)** - Choose your publication and default post template after connecting
3. **Post editor** - Manage newsletter settings from the beehiiv panel in the block editor sidebar


== Changelog ==

= 1.3.0 =
* Added a Gated Content block. It shows a preview, then blurs and locks the rest of the content until the reader subscribes through a beehiiv form.
* Added a Gate Divider block to mark where the preview ends inside a Gated Content block.
* Added a "Subscriber gating" section to the beehiiv settings page for the default headline, text, subscribe form ID and unlock cookie lifetime.
* Added an optional background and text color for the gate card.
* Logged-in users always see the full content.
* Added a Newsletters content type for writing newsletters that are not tied to a WordPress post.
* Added a Post Roundup block that lists posts as cards, with options for columns, author, date, image captions and a "Read more" link style.
* The beehiiv menu now opens to users who can publish posts. The Settings page stays administrator-only.
* Added support for WordPress 7.0 to 7.2. The minimum WordPress version is now 7.0.
* A post updated from WordPress now keeps its beehiiv template header.
* Columns and Media & Text blocks inside a Group block are now left out of the email and marked as omitted in the editor, because a beehiiv section cannot hold columns.

= 1.2.0 =
* Added a "Preview email" button to the post editor that shows the real beehiiv email of a saved post, in desktop and mobile views.
* Added a setting that requires editors to choose a post template before sending. When it is on, no template is chosen for them.
* A post template that is no longer available in beehiiv is now labeled "(unavailable)" in the template picker.
* Group blocks now become beehiiv sections, and top-level Columns blocks become beehiiv columns.
* Added support for the WordPress VIP Integration Center, including configuration through VIP_BEEHIIV_CONFIG.

= 1.1.0 =
* Added a newsletter title and subtitle for each post, used as the email subject line and subtitle on beehiiv.
* Added a "show title and subtitle in email" toggle for each post.
* Added the ability to choose which beehiiv publication each post is sent to.
* Added a "Send test email" section to the post editor, so you can send a test of the saved post to any addresses you choose without sending the newsletter.
* Newsletters that haven't been sent now stay in step with their post on every save, including SEO metadata and tags.
* A newsletter beehiiv has already sent is never changed by later edits.
* Clearing a previously set subtitle now removes it on beehiiv.

= 1.0.2 =
* Fixed connecting a beehiiv account on WordPress.org installs of 1.0.1.

= 1.0.1 =
* Updated readme.txt

= 1.0.0 =
* Initial release.
