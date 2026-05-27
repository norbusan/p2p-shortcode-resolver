=== P2P Shortcode Resolver ===
Contributors: norbert
Tags: shortcode, p2p, posts-to-posts, legacy
Requires at least: 5.0
Tested up to: 7.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Resolves legacy [p2p type="slug" value="post-slug"]link text[/p2p] shortcodes left behind by the old Posts 2 Posts plugin.

== Description ==

If your blog still contains shortcodes like:

    [p2p type="slug" value="joshua-tree-climbing"]ジョシュアツリー[/p2p]

this plugin will render them as internal links to the referenced post (looked up by slug), using the inner text as the anchor. No database changes are made — the shortcodes stay in your content untouched.

= Supported attributes =

* `type="slug"` (default) — looks up a post by its `post_name` (slug). Aliases: `post_name`, `name`.
* `type="id"` — looks up a post by numeric ID.
* `value="..."` — the slug or ID to resolve.

If the post cannot be found, the inner text is rendered as plain text so the page never breaks.

If the shortcode has no inner text, the target post's title is used as the link label.

Lookups are cached for an hour via `wp_cache_*`.

== Changelog ==

= 1.0.0 =
* Initial release.
