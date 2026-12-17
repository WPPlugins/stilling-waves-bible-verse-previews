=== Stilling Waves Bible Verse Previews ===
Contributors: stillingwavespress
Tags: bible, scripture, tooltip, lectionary, church
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bible verse tooltips served from your own site, plus today's Daily Office lectionary readings. No external scripts, no tracking.

== Description ==

Your sermons, studies and newsletters are full of Bible references. Bible Verse Previews lets your readers see the verse without leaving the page. It does this without adding anyone else's script, cookie or tracker to your church's website.

Once you activate it, references such as John 3:16, Ps 23 or 1 Cor. 13:4-7 in your posts and pages become links.

* **Preview:** hover over a reference, tab to it, or tap it on a phone, and a small preview of the verses appears (a verse tooltip).
* **Click:** the passage opens in the free Stilling Waves Bible.

It also gives you **Today's readings**, from the Daily Office Lectionary of the Book of Common Prayer (1979):

* the day's name in the church year;
* the psalms and lessons for Morning and Evening Prayer, linked and previewed (readings from the Apocrypha are shown without a link);
* a block, a widget or a shortcode, whichever you prefer.

= Who it is for =

* Church and ministry websites that post sermons, Bible studies, devotions or newsletters.
* Episcopal parishes, and anyone who prays the Daily Office from the 1979 Prayer Book.
* Anyone who wants verse previews without signing up for, or loading, an outside service.

= Private by design (GDPR-friendly) =

* **No external scripts.** The plugin adds one small script and one small stylesheet of its own, with no jQuery and no libraries.
* **No tracking and no cookies.** The Bible text is bundled with the plugin, and previews come from your own site, so nothing is added to your cookie banner.
* **Nothing is sent anywhere.** A visitor's browser contacts stillingwaves.com only if they click a link.
* **No account, no API key, no outside service to go down.**

= Fast and cache-friendly =

* References are found on your server and the result is cached, one entry per post. Pages served by caching plugins already contain the links.
* The script and stylesheet load only on pages that have a reference.
* Previews cause no layout shift. On AMP pages, and without JavaScript, references are plain links.

= Easy to read, easy to control =

* **Previews:**
  * They open on hover, keyboard focus or tap, and Escape closes them.
  * On a phone, the first tap shows the preview with a close button; a second tap opens the passage.
  * They match your site's light or dark look and respect "reduce motion".
* **Skipping:** each post and page has a "Do not link Bible references" box. You can also skip passages, phrases ("Acts 2 Church") or whole sections such as headings.
* **Passages:** `[swbvp_passage ref="Isaiah 40:28-31"]` prints a whole passage for sermon notes. A Bible Passage block does the same.

== Where the links go ==

Every reference links to the **Stilling Waves Bible**, a free online Bible at [stillingwaves.com/bible](https://stillingwaves.com/bible/). It is run by [Stilling Waves Press](https://stillingwaves.com/), who publish this plugin. Linking there is what this plugin is for, and the settings page and a notice after activation say so.

A link looks like this:

`https://stillingwaves.com/bible/john/3/#v16`

* **nofollow:** links carry `rel="nofollow"` by default. You can switch this off.
* **Campaign tags:** you can switch on `utm_` tags (`utm_source=verse-linker&utm_medium=plugin&utm_campaign=yourchurch.org`). They tell Stilling Waves which website the link was on. They are off by default and never carry anything about the visitor.
* **No credit links:** the plugin adds no "powered by" link to your site.

== Privacy ==

The plugin collects no personal data, sets no cookies and makes no requests to other servers. Previews are loaded from your own site's REST API (`/wp-json/swbvp/v1/passage`), without cookies.

A visitor's browser contacts stillingwaves.com only if they click a reference link, as with any other link on your site. After that, the Stilling Waves privacy policy applies: https://stillingwaves.com/privacy/

The plugin adds suggested wording to **Settings > Privacy > Policy Guide**.

== Bible text ==

* **World English Bible (WEB).** A modern English translation in the public domain worldwide, so it is free to use on any site, in any country.

Previews, links, passages and readings all use the WEB.

== What it recognises ==

* **Books:** all 66, by full name and by common abbreviation, including the SBL short forms and the short forms Bible software uses (Gen, Gn, Ex, Exod, Ps, Pss, Ro, Jno, Song of Songs or Song of Solomon, Phil or Philem, and many more).
* **Numbered books:** written as 1 John, 1Jn, I John, First John or 1st John (also with a superscript "st").
* **Single-chapter books:** by verse alone, such as Jude 3.
* **Chapters and verses:**
  * chapters on their own (Psalm 23);
  * verse ranges (3:16-18, 3:16-4:2 and Genesis 1-2:3), with an en or em dash;
  * lists (John 3:16; 4:2, 5);
  * "v." and "vv.", and "John chapter 3 verse 16".
* **Checked against the translation:** every chapter and verse. So "John 3:37" or "Psalm 151" is never linked, and "3 John 15" (another Bible's numbering) does not become a link to John 15.
* **Not linked:** words that only look like references, such as "mark 5", "Job 3 offers", "Acts 2 of the play", "Mark 6:30 pm", "Call John 021 555 1234", "Thanks to John. 3 volunteers" and "Week 1 John".

== Where it looks, and where it doesn't ==

* **Where it looks:** post and page content, excerpts, and text and block widgets. In the settings you can add custom post types, category and tag descriptions, comments, bbPress and BuddyPress.
* **Never touched:** existing links, buttons, code, scripts, forms, HTML attributes, block comments and other shortcodes.
* **Optional skips:** headings, quotes, bold, italic, lists, tables, citations and captions.
* **Skipping a passage:** wrap it in `[swbvp_noverselink]...[/swbvp_noverselink]` or give its element the class `no-verse-link`.
* **Names that look like references:** add them to the "Never link these phrases" list.

== Shortcodes and blocks ==

* **`[swbvp_passage ref="John 3:16-18"]`:** prints the whole passage with its reference and a "Read in context" link. The "Bible Passage" block does the same.
* **`[swbvp_readings]`:** prints today's Daily Office readings in your site's time zone. You can add:
  * `office="morning"`, `office="evening"` or `office="both"`;
  * `show="text"`, to include the full text of each reading, folded (it works without JavaScript);
  * `heading="h3"`, to set the heading level (h2, h3, h4 or p);
  * `date="2026-12-01"`, to show a chosen day instead of today, for example on an Advent page.

  The "Today's Bible Readings" block and the "Today's Bible readings" widget do the same.
* **`[swbvp_noverselink]...[/swbvp_noverselink]`:** leaves the text inside it alone. The text inside is filtered like post content, so scripts, iframes and forms placed inside it are removed; for those, use the class `no-verse-link` instead.

== Works with ==

* **Editors:** the block editor and the Classic editor.
* **Themes:** block themes and classic themes. The plugin works on post content, which every theme passes through WordPress, and it adds a classic widget as well as blocks. It was tested with Twenty Twenty-Five and Twenty Twenty-Four.
* **Page builders:** those that output post content through WordPress's content filter. Headers, footers and templates that a builder draws outside the post content are not scanned, and builders that bypass the content filter may not be linked.
* **Caching plugins:** the links are already in the cached HTML. Pages showing today's readings should expire at midnight; see the FAQ.
* **Multisite:** each site keeps its own settings. It can be network-activated.

== Installation ==

1. Install the plugin from **Plugins > Add New** (search for "Bible Verse Previews"), or upload the zip file.
2. Activate it. References in your posts and pages are linked straight away. A notice tells you where they link to.
3. Optional: in **Settings > Bible Verse Previews**, choose how links look and where to add them.
4. Optional: add the "Today's Bible Readings" block or widget to a page or sidebar.

== Frequently Asked Questions ==

= Where do the links go? =

They go to the matching chapter of the free [Stilling Waves Bible](https://stillingwaves.com/bible/), and open at the verse. Readers can switch translations there if they wish.

= Why is there no NIV, ESV, NKJV or NLT? =

Those translations are copyrighted. Their publishers allow them on websites only through their own services, usually with an outside script or an API key and their own terms.

This plugin keeps the Bible text on your own server, so it can only include a translation that anyone may share freely everywhere: the World English Bible.

= What is the World English Bible? =

The World English Bible (WEB) is a modern English translation. It was updated from the American Standard Version of 1901 and checked against the Hebrew and Greek.

It is in the public domain everywhere, so it can be bundled and quoted without permission or fees. It uses "the LORD" for God's name, as most English Bibles do.

= Does the plugin send any data to Stilling Waves or anyone else? =

No. The Bible text is inside the plugin, and previews come from your own site. A visitor reaches stillingwaves.com only by clicking a link, just like any other link on your site.

= Do I need to update my privacy policy or cookie banner? =

The plugin sets no cookies, collects no personal data and contacts no other server, so it adds nothing to your cookie banner. A visitor who clicks a reference goes to stillingwaves.com, like any other link on your site, and the [Stilling Waves privacy policy](https://stillingwaves.com/privacy/) then applies.

Suggested wording is in **Settings > Privacy > Policy Guide**.

= Does it change my posts? =

No. References are linked as the page is shown, and nothing is written into your posts. If you deactivate the plugin, your content is exactly as you wrote it. Uninstalling removes the plugin's settings and cache.

= I use another verse-linking plugin (such as Logos Reftagger). =

Use one verse-linking plugin at a time, or a reference may get two previews. To switch, deactivate the other plugin and activate this one. Your posts do not need editing, because neither plugin stores links in them.

= Where do the daily readings come from? =

From the Daily Office Lectionary of the Book of Common Prayer (1979) of the Episcopal Church. This covers Year One and Year Two, the major holy days, their Eves, and the Prayer Book's rules for moving a holy day that falls on a Sunday or in Holy Week or Easter Week.

Church Publishing, the official publisher of the Prayer Book, states: "The Book of Common Prayer is in the public domain. This means that no copyright permission is required." The Revised Common Lectionary is not used.

On some days the lectionary appoints a reading from the Apocrypha. These readings are shown without a link, because the Stilling Waves Bible has the 66 books only.

= Our church follows the Revised Common Lectionary (or another lectionary). =

Version 1.0 includes only the Daily Office Lectionary of the 1979 Book of Common Prayer (Episcopal Church, USA). Other Anglican provinces and other churches often use different lectionaries.

Verse previews work for every church; the readings block is for those who use this lectionary. Tell us which lectionary you use, because that decides what we add next.

= The readings show yesterday's day. =

The readings follow your site's time zone (Settings > General), and the plugin's own cache ends at midnight. If you use a page-caching plugin, let pages with today's readings expire at midnight, or leave them out of the cache.

= Will it slow my site down? =

Not noticeably.

* **Speed:** finding references in a 5,000-word sermon takes a few hundredths of a second, and the result is cached.
* **Size:** the script (about 4 KB compressed) and the stylesheet load only on pages that have a reference.
* **Previews:** they are cached by the visitor's browser and by any page or object cache you use.

= It linked something that is not a Bible reference. =

* Add the phrase to **Never link these phrases** in the settings.
* Or wrap the text in `[swbvp_noverselink]...[/swbvp_noverselink]`, or give it the class `no-verse-link`.

Please tell us too, because every report helps us improve the rules.

= It did not link "jn 3:16" or "JOHN 3:16". =

By default, book names must be capitalised as usual, which avoids linking ordinary words. Turn on "Accept any capital letters" in the settings.

= Is the plugin translated? =

All of the plugin's own words can be translated on translate.wordpress.org. The Bible text and the names of the days in the church year are in English.

= Can I style the links and previews? =

Yes. In the settings you can choose:

* a dotted underline or your theme's link style;
* previews that match your site, are always light or always dark, or use your theme's fonts and colours;
* your own link colour, preview colours and text size.

The settings warn you if the colours you choose would be hard to read. Everything uses CSS classes that start with `swbvp-`.

== Screenshots ==

1. Hover over a reference to read the verses without leaving the page.
2. On a phone, the first tap shows the preview with a close button; a second tap opens the passage.
3. Today's readings: the day in the church year and the psalms and lessons for Morning and Evening Prayer, as a block, widget or shortcode.
4. Today's readings with the full text of each lesson, folded until opened.
5. The Bible Passage block prints a whole passage for sermon notes.
6. Settings: the notice at the top says exactly where links go.
7. Previews match a dark site. You can also set them always light or always dark.
8. Keyboard users get the same preview on focus.
9. Longer passages show six verses, then "Read more".
10. Morning Prayer only, for a chosen date.
11. Add the Today's Bible Readings block in the editor and choose the office, the text and the heading level.
12. A dark preview on a phone.

== Changelog ==

= 1.0.0 =
* First release. It includes:
  * verse linking with previews (World English Bible);
  * the Bible Passage shortcode and block;
  * Today's readings from the Daily Office Lectionary (Book of Common Prayer, 1979), as a shortcode, block and widget.

== Upgrade Notice ==

= 1.0.0 =
First release.
