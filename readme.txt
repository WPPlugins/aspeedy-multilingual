=== aSpeedy Multilingual ===
Contributors: forkanhossain
Tags: multilingual, translation, hreflang, language switcher, sitemap
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight multilingual sites: language addresses, linked translations, hreflang, XML sitemap and a language switcher block.

== Description ==

aSpeedy Multilingual lets you run your site in several languages. Each translation is a normal WordPress page or post, so you edit it in the editor you already know.

You write the translations yourself (or paste them in). The plugin does not translate text automatically and sends your content to no outside service.

= Languages and addresses =

* Add a language from a list. Its address, locale and hreflang code are filled in for you.
* The default language sits at the root of the site. Other languages get a prefix, such as /en/.
* The same page address can exist in two languages, such as /contact/ and /en/contact/.
* Mistyped addresses are redirected within their own language.
* Site title and tagline per language.

= Translating =

* Create a draft copy of a page or post in another language with one click, then translate it.
* Link existing pages as translations of each other.
* Translate categories, tags and other public taxonomies.
* Translate the alt text, title and caption of media, without uploading a file twice.
* Use a separate navigation menu for each language.
* Translate fixed texts of your theme and plugins, such as button labels.
* An overview shows the progress of each language and what is still to translate.

= SEO =

* hreflang and x-default links between translations.
* One XML sitemap with every address and its language alternates and images, plus one per language. It builds on the WordPress sitemap. Very large sites get a sitemap index.
* Copy the sitemap link from the overview screen and submit it to search engines.
* Pages marked noindex in the plugin's SEO box are left out of the sitemap.
* SEO title, description, canonical address, robots, Open Graph and WebPage structured data for each language.
* The SEO fields switch off by themselves when Yoast SEO, Rank Math, SEOPress or All in One SEO is active.

= Language switcher =

* A block, a shortcode and a template function.
* Show a flag only, a short code (EN), the language name in its own language (Nederlands), or its English name (Dutch). Optionally add a flag next to the name.
* Choose the flag of each language under Multilingual, Languages. 70 small SVG flags are included.
* Show all languages, or only the other languages.
* Two languages sit side by side. Three or more become a dropdown.
* It links to the same page in the other language. When there is no translation, you choose: link to that language's home page, or hide the language. A language without a published home page stays hidden.

= Speed and privacy =

* No JavaScript libraries on your pages. Only the dropdown adds a few lines of script, so it closes when you click outside it.
* Translated theme and plugin texts need no extra database query and no files.
* No tracking and no accounts.

= Moving from WPML or Polylang =

Import your languages and the translation links of pages, posts, categories and tags.

= Not included =

WooCommerce product translation and automatic (machine) translation are not supported.

== Installation ==

1. In your dashboard, open Plugins, Add New, search for "aSpeedy Multilingual", then install and activate it. You can also upload the ZIP file there.
2. Check that Settings, Permalinks is not set to "Plain".
3. Open Multilingual in the admin menu and add your second language.
4. Edit a page and use the language and translations box to create its translation.
5. Translate the draft and publish it. Start with your home page: the switcher shows a language once its home page is published.
6. Add the Language switcher block to your header in the Site Editor.

= Shortcode =

`[aspeedy_ml_switcher]`

Options: `display="code"`, `display="native"` or `display="name"`, and `show_current="0"`.

= Template function =

`<?php if ( function_exists( 'aspeedy_ml_switcher' ) ) { aspeedy_ml_switcher(); } ?>`

== Frequently Asked Questions ==

= Does it translate my content automatically? =

No. You write each translation. This keeps the wording in your hands, and your content is not sent to a translation service.

= Which content can I translate? =

Pages, posts, navigation menus and public custom post types; categories, tags and other public taxonomies; media texts; and fixed theme and plugin texts. Choose the post types and taxonomies under Multilingual, Settings.

= Does it work with WooCommerce? =

WooCommerce translation is not supported. Do not use this plugin to translate a shop.

= Can I use it with Yoast SEO, Rank Math or another SEO plugin? =

Yes. The plugin's own SEO fields switch off when Yoast SEO, Rank Math, SEOPress or All in One SEO is active. Check which sitemap your SEO plugin provides and submit that one.

= Where is my sitemap? =

Open Multilingual, Overview and look for the Sitemap box. The address is usually https://example.com/wp-sitemap.xml. WordPress does not provide it while "Discourage search engines" is ticked under Settings, Reading.

= Why does my sitemap look like a table? =

So that people can read it. A small script, loaded only by the sitemap, draws the table. Search engines read the XML itself.

= Why is a language missing from the switcher? =

Publish the translation of your home page in that language. If you chose to hide untranslated pages, publish the translation of the current page too.

= I am moving from WPML or Polylang =

Make a database backup, deactivate the old plugin, then open Multilingual, Import. Languages and translation links of pages, posts, categories and tags are imported. String translations, menus, media translations, SEO fields and WooCommerce data are not. Check your main addresses afterwards.

= How do I translate the menu? =

Create one menu per language under Appearance, Editor, Navigation. Then choose the menu for each language under Multilingual, Settings.

= What happens if I deactivate the plugin? =

Your translations stay as normal pages and posts. The language prefixes, the switcher and the hreflang links stop working until you activate it again.

= What happens to my data if I delete the plugin? =

It is kept, unless you tick the option to delete data on removal under Multilingual, Settings. That option removes the plugin's settings, translation links, string translations, SEO fields and media texts. Your pages and posts are never deleted.

= Where do the flags come from? =

From the free "country-flags" collection by Hampus Borgos, based on Wikimedia Commons images. National flags are public domain. A flag stands for a country, not a language, so choose the one that fits your visitors.

= Does it connect to any external service? =

Only if you ask it to. When you add a language, you can tick a box to have WordPress download its own language files from WordPress.org. The plugin sends no other data.

= Can developers extend it? =

Yes. There are functions such as `aspeedy_ml_current_language()` and `aspeedy_ml_get_translation()`, and filters such as `aspeedy_ml/alternates`, `aspeedy_ml/switcher_items`, `aspeedy_ml/translatable_post_types` and `aspeedy_ml/sync_fields`.

== Changelog ==

= 1.0.0 =
* First release.
* Language switcher with flags: flag only, short code, name in its own language or English name, with an optional flag and an option to hide the current language.
* Block options and shortcode attributes: display, flags and show_current.
* Flag choice per language (70 SVG flags included).
* Language addresses, linked translations and one-click translation drafts.
* Categories, tags, media texts, menus and theme or plugin texts.
* hreflang, XML sitemap and SEO fields per language.
* Language switcher block, shortcode and template function.
* Import from WPML and Polylang.

== Screenshots ==

1. Overview: translation progress per language and the sitemap address.
2. Languages: add a language and choose its flag and names.
3. The language and translations box in the page editor.
4. The language switcher in the site header, showing language names with flags.
5. Settings: translatable content, switcher style, a menu per language and hreflang.

== Upgrade Notice ==

= 1.0.0 =
First release.
