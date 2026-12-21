=== Manny Wenas SEO ===
Contributors: mannywenas
Donate link: https://paypal.me/manfr3dw
Tags: seo, schema, sitemap, llms.txt, search console
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.4.1
License: GPLv2 or later

SEO guidance for the WordPress block editor, with metadata, schema and sitemaps, without a keyword-density target.

== Description ==

**Write it your way.**

I built Manny Wenas SEO after watching an SEO score improve when I repeated a keyphrase in an article that was already finished. The score went up. The writing got worse.

Manny Wenas SEO helps you check how clearly a post describes its subject without setting a keyword-density target. Its score summarizes automated checks. It cannot judge your writing or promise search traffic.

In the WordPress block editor, Manny Wenas SEO's sidebar shows the score and your H2 and H3 headings at the top, with the tabs Focus, Headings, Checks, Snippet and Advanced below. You can:

* Add one focus keyphrase and up to two related keyphrases.
* Review checks for the SEO title, meta description, opening text, headings and URL slug, with plain notes on link anchors and image alt text.
* Set an SEO title, meta description and indexing options.
* Mark your central articles as Hive content (also known as cornerstone or pillar content).
* Preview and review your SEO information before saving the post.
* Optionally connect Google Search Console to see queries associated with a post.

The SEO Overview lists your published posts and pages with their SEO title, meta description and focus keyphrase, and shows where each value comes from: Manny Wenas SEO, Yoast SEO or Rank Math. Filter for posts where a field is not set, or check the stored values for a leftover template variable and for titles and descriptions outside the usual length. The overview only reads; it changes nothing.

The plugin also provides Open Graph and X cards, connected JSON-LD structured data, XML sitemaps, an HTML sitemap shortcode, and controls for WordPress's virtual robots.txt and llms.txt.

**Your choices remain yours.** You do not have to repeat a phrase a set number of times or turn every indicator green. Save or update the post in WordPress to keep changes to its SEO fields.

Manny Wenas SEO works in the block editor for post types that support custom fields. When Yoast SEO or Rank Math is active, Manny Wenas SEO defers its frontend SEO output to avoid duplicate tags and sitemaps. This lets you try its editor workflow before changing your existing SEO setup.

Redirects and 404 logging are available separately in Manny Wenas Redirect Manager. They are not required to use Manny Wenas SEO.

== Frequently Asked Questions ==

= Does the score predict my Google ranking? =

No. It reports the checks the plugin can perform. It does not measure the quality of an article or guarantee traffic.

= Do I need to use a keyphrase a certain number of times? =

No. Choose a phrase that describes the post, and use it naturally where it helps readers.

= Can I try it alongside Yoast SEO or Rank Math? =

Yes. While either plugin is active, Manny Wenas SEO defers its frontend SEO output. Check your settings and imported data before switching SEO plugins.

= What is Hive content? =

Hive content (also known as cornerstone or pillar content) is how you mark the central articles of your site. It does two things: up to 50 Hive posts come first in llms.txt, when llms.txt is enabled and the post is listed there (published, not noindex, not password-protected), and the Posts and Pages lists get a Hive column and filter. It does not change indexing, and Manny Wenas SEO does not add or check links.

A post marked as cornerstone content in Yoast SEO or as pillar content in Rank Math counts as Hive content until you set Hive content in Manny Wenas SEO. From then on your own setting wins, also when you untick it.

= Does it work in the Classic Editor? =

The SEO controls require the WordPress block editor and a post type with custom-fields support. Previously saved SEO information can still be used on the frontend.

= Does the sidebar store anything? =

Only which tab you used last, as your own editor preference in WordPress. It is not part of the post. WordPress keeps it with your user account, so deleting the plugin does not remove it.

= Are SEO changes saved automatically? =

Save the draft or update the post explicitly after changing SEO fields. A WordPress draft autosave may preserve the last saved SEO values rather than your latest unsaved edits.

= Support development =

If you find Manny Wenas SEO useful, consider supporting its continued development with a voluntary donation.

[Donate via PayPal](https://paypal.me/manfr3dw)

== External Services ==

This plugin optionally connects to the following third-party services. All external 
connections are disabled by default and must be explicitly enabled by the site administrator.

**IndexNow** (optional, disabled by default)
When enabled, notifies search engines of new or updated content via the IndexNow protocol.
Sends: the URL of the published/updated post, plus the site's IndexNow API key.
Triggered: when a post is published or updated, if the feature is enabled (Manny Wenas SEO > Verification & IndexNow).
Service provider: IndexNow (Microsoft/Bing)
Terms of use: https://www.indexnow.org/documentation
Privacy policy: https://privacy.microsoft.com/en-us/privacystatement

**Google Trends** (optional, disabled by default)
When enabled, shows a search-interest score for your focus keyphrase in the post editor.
Sends: the focus keyphrase you typed, to trends.google.com (unofficial endpoint, no account or API key).
Triggered: about 800 milliseconds after you stop typing the focus keyphrase in the native SEO sidebar, if the feature is enabled (Manny Wenas SEO > General). Results are cached for 24 hours, failed requests for 1 hour.
Service provider: Google LLC
Terms of use: https://policies.google.com/terms
Privacy policy: https://policies.google.com/privacy

**Google Search Console** (optional, OAuth-based)
When enabled, connects to your GSC account to display search query data for a post.
Sends: OAuth tokens managed by the site administrator and, when the SEO sidebar asks for query data, the URL of the post. No post content is sent.
Triggered: only after the GSC integration is manually authorized by the administrator.
Service provider: Google LLC
Terms of use: https://policies.google.com/terms
Privacy policy: https://policies.google.com/privacy

== Changelog ==

= 1.4.0 =
* New: the Checks tab notes what it finds in the links and images of the text: links without anchor text, generic anchors such as "click here" or "lees meer", a web address used as the anchor, the same anchor text pointing to different pages, and image alt text that looks like a file name or placeholder ("IMG_1234", "photo.jpg") or is the same on every image. The featured image's alt text is checked too. These are plain observations: they suggest no wording and never change the score. A post without any of them shows nothing.
* New: the filters `mwseo_notices` (the notices in the Checks tab) and `mwseo_generic_anchors` (the anchor texts reported as generic, for other languages).

= 1.4.1 =
* Changed: a new installation now starts with the optional output off: the News, image, video, category, tag and author sitemaps, the HTML sitemap and /llms.txt. You switch on what you want in the settings. The sitemap of posts and pages is always there, and robots.txt still points to it. A site that is already set up keeps what it was running; nothing changes for it.
* Changed: the keyphrase field says what the matching does: it looks at which words appear, not their order, and common variants count. It no longer calls this "semantic". The plugin description says the same.
* Changed: the Trends line in the editor is labelled "worldwide", because that is what Google Trends is asked for.
* Fixed: IndexNow now pings every post type you enabled SEO for, not only posts and pages.
* Fixed: on a site with plain permalinks the sitemap index now links to child sitemaps that work.
* Fixed: the Search Console connection uses a random one-time value for the sign-in step instead of a WordPress nonce.
* Changed: the SEO abilities list for low-scoring posts says whether a post has a focus keyphrase (`keyphrase_active`) and can list only such posts (`keyphrase_only`), because a post without one is scored out of fewer points.
* Changed: comments about the Person ids in the structured data no longer suggest privacy; the ids hide the user ID, nothing more.
* Changed: the SEO Overview no longer treats a title outside 50-60 characters or a description outside 120-155 as something to find. It now says what it sees: a title over 60 characters or a description over 155 may be cut off in search results, and a title under 20 or a description under 70 is very short, most likely a field left half filled in. Nothing in between is flagged. A template variable left in the text is still found. Saved filter links keep working.
* Changed: /llms.txt is kept for up to ten minutes, so a crawler asking for it repeatedly does not make the site rebuild it each time. Saving or deleting a post, a change to its robots, title, description or Hive content setting, and saving the settings clear it at once.
* Fixed: while /llms.txt is switched off, the plugin no longer builds it in the background each week (or when you save the settings), and removes the stored copy it kept from an earlier time it was on.
* Fixed: the HTML sitemap now leaves out pages marked noindex, like the XML sitemaps.
* Fixed: a post whose robots value is stored as an empty database value (NULL) is no longer dropped from the sitemaps and /llms.txt.
* Fixed: backslashes in a title, description or keyphrase saved through the SEO abilities are kept.
* Fixed: the list of low-scoring posts is ordered by ID within equal scores, and with keyphrase_only it looks at every candidate instead of the first 5,000.
* Fixed: an /llms.txt that was being built while a post changed can no longer be cached after that change.
* Fixed: the XML sitemaps and /llms.txt now leave out a post marked noindex however the flag was stored ("1", "true" or "on"), the same way the page itself decides, and judge a key with duplicate rows by its first row, as the page does.
* Fixed: clearing a keyphrase, title or description through the SEO abilities now stays cleared; before, a value left behind by Yoast SEO or Rank Math could show up again. A save that did not stick is reported as an error. The abilities now refuse post ID 0 and IDs that do not exist.
* Fixed: after you disconnect Search Console, its cached data is no longer served, and data cached for one property is never shown for another.
* Fixed: without an image or a video sitemap the plugin no longer reads your content to prepare them. Switching one on starts a fresh read. A database error during that read is no longer taken for "finished".
* Fixed: the SEO Overview no longer reports the plugin's own title variables (%%title%%, %%sitename%%, %%tagline%%, %%sep%%) as left-over template variables in an SEO title.
* Fixed: with keyphrase_only the list of low-scoring posts uses the keyphrase the score uses (also one imported from Yoast SEO or Rank Math), and the scores are described as stored snapshots.
* Fixed: a site added to a network where the plugin is network-activated starts with the new defaults.

= 1.3.1 =
* Changed: uninstall now also clears the Google OAuth client ID and client secret from the plugin settings. The rest of your settings is still kept. The client secret has no use once the Search Console connection is removed, so it should not stay in the database after the plugin is gone.

= 1.3.0 =
* New: SEO Overview can check the stored SEO titles and descriptions: a template variable left in the text (such as %sep%), an SEO title that is not 50-60 characters, a description that is not 120-155 characters. Only values stored by Manny Wenas SEO are checked, and a field that is not set is not a length problem. Read-only, like the rest of the screen.
* Changed: the Import screen of the SEO data importer is now called "SEO Import", so it is not confused with the redirect import of Manny Wenas Redirect Manager.

= 1.2.0 =
* New: the editor sidebar has a compact overview on top (score, section scores, heading count) and five tabs: Focus, Headings, Checks, Snippet and Advanced. The chosen tab is remembered per user. Checks for the SEO title, meta description and slug sit directly under their field.
* New: a search-result preview in the Snippet tab, built with the same code that prints the title and description on the site.
* New: edit the slug in the Snippet tab. It works like WordPress's own URL panel and stays in sync with it.
* New: SEO Overview can be filtered by publication date (from, until, or both).
* Changed: cornerstone content is now called Hive content in the interface. Stored data, hooks, REST fields and imports from Yoast SEO and Rank Math are unchanged.
* Improved: the sidebar is calmer: no warning colours, no counts in titles, no badge on the icon, and the analysis waits for a short pause in typing.

= 1.1.0 =
* New: SEO Overview, under the Manny Wenas SEO menu. A read-only list of published posts and pages with their SEO title, meta description and focus keyphrase, and the plugin each value comes from (Manny Wenas SEO, Yoast SEO or Rank Math). Filter by post type, status, search term, and fields that are not set. It scores nothing and changes nothing.
* Improved: the translation template is regenerated from the current source.
* Fixed: all Plugin Check warnings (prefixed uninstall variables; code-standard annotations on the lines they cover).

= 1.0.9.8 =
* Fixed: the Google News sitemap now lists up to 10 older posts as plain URLs without News metadata, so it remains populated when no article was published in the last two days.

= 1.0.9.7 =
* Fixed: an untitled post or page now uses a readable name from its slug in the page title and breadcrumb schema, instead of leaving those names empty.

= 1.0.9.6 =
* Improved: category, tag, author, date and post type archives now get the same title format as posts (with the site name), instead of a bare name. Later pages of an archive get "Page 2" and so on.
* Improved: date archives are set to noindex, since they only repeat lists of posts. Author archives stay indexable. Return false from the `mwseo_noindex_date_archives` filter to index date archives.

= 1.0.9.5 =
* Fixed: on Genesis sites, Genesis no longer switches its own SEO back on after Yoast SEO or Rank Math is removed, so pages no longer get a second canonical link or old Genesis titles and descriptions.
* Fixed: Jetpack no longer prints its own Open Graph and Twitter tags next to ours. When Manny Wenas SEO defers to another SEO plugin, Jetpack's setting is left alone.
* Fixed: automatic meta descriptions keep a space where a paragraph uses a line break (<br>) or where table cells meet, so words no longer run together.
* Fixed: a static front page without its own SEO title now gets the site name (and tagline, if set) as its title, instead of the page's name, such as "Homepage".

= 1.0.9.4 =
* Updated compatibility with WordPress 7.2.
* Fixed: stored-post SEO analysis no longer counts content from blocks that list other posts.
* Improved: ability input rejects unsupported fields; editor and importer code formatting updated.

= 1.0.9.3 =
* Fixed: canonical URLs for separate posts pages and paginated content and archives, including PATHINFO permalinks. Unrelated tracking parameters are omitted from paginated archive canonicals.
* Fixed: image, video, tag, category and author sitemaps now cover entries beyond the first 1,000. Image and video sitemaps list only posts with the corresponding media after the background index has completed.
* Fixed: the Yoast SEO and Rank Math importer includes draft, pending, scheduled and private posts, and correctly recognises disabled flags already stored by WordPress. Import remains previewed and manually started.
* Changed: an existing site's media index is built in small background steps. During this initial build, media sitemaps continue to list eligible posts using the prior selection method.
= 1.0.9.2 =
* Fixed: sitemap rewrite rules are restored automatically after a conflicting SEO plugin is deactivated.
* Fixed: the "sitemap rules missing" warning no longer stays after the rules are restored.
* Fixed: the physical robots.txt warning now checks the public site root, including when WordPress has its own folder, and no longer appears when WordPress cannot serve a virtual robots.txt.
* Changed: the minimum PHP version is now 8.2. PHP 8.1 and older no longer receive security fixes from the PHP project.

= 1.0.9.1 =
* Fixed recursive title processing that could exhaust PHP memory when reading legacy Yoast or Rank Math titles.
* Added fallback to the default title format for unresolved legacy title templates. Native Manny Wenas SEO titles remain unchanged.

= 1.0.9 =
* Scoring (version 1.3): the keyphrase-in-URL-slug check is not scored while a post has no slug yet, such as a new draft. It no longer counts as 0 out of 6, so that draft can score higher. A slug that exists is scored as before. Re-analysing a post can change its score; stored scores are not migrated
* Fixed: an import preview that finds nothing to change now says "No changes would be made with the current selections." instead of telling you to click Run Import. What an import maps and writes is unchanged
* Added: a Cornerstone column and an "Only cornerstone" filter on the Posts and Pages lists. They use the existing setting, which is now labelled Cornerstone content (it was called Anchor post). No data is changed and the score is not affected
* Fixed: unticking Cornerstone content is now respected everywhere. Previously a post you had unticked could still be listed first in llms.txt because an older Yoast SEO or Rank Math cornerstone flag remained. The checkbox, the Cornerstone column, the filter and llms.txt now agree; a post that was never set in this plugin still follows an older Yoast or Rank Math flag

= 1.0.8 =
* Added: a first-time "Get started" screen. It offers a previewed import of supported post SEO data from Yoast SEO or Rank Math, then a site identity step (name and logo). It opens once after a new installation, can be skipped, and is never forced on existing sites; "Get started" stays in the menu
* Changed: settings use a left navigation with section descriptions and a stable save bar; the logo and default social image are chosen from the media library (the stored attachment ID is unchanged)
* Changed: the editor panel groups the SEO fields, labels the number as the score of automated checks (not a judgement of your writing) and drops the redundant quick-navigation row. The slug link, heading navigation, analysis and Search Console tools remain
* Changed: administration texts that were still Dutch are now English translation sources
* Removed: the paragraph about a separate Pro AI service from the readme's External Services section; this plugin has no such feature
* Unchanged: scoring (version 1.2), stored SEO data, frontend output and Search Console behaviour

= 1.0.7 =
* Changed: Equinox moves all SEO controls into a native Gutenberg sidebar, saved through WordPress editor metadata. Edit the slug using WordPress's own control
* Preserved: existing SEO values, written analysis, heading navigation, optional Search Console queries/suggestions and Trends, and the working PHP/frontend core
* Removed: Classic Editor SEO metaboxes, their POST save handler, TinyMCE bindings and the duplicate slug adapter. Unsupported edit screens explain that the block editor is required; saved SEO remains active
* Fixed: intentional empty values and disabled flags remain authoritative; untouched fields and title-only REST updates retain their data. Editable metadata supports WordPress revisions and published-post autosave recovery
* Fixed: the derived score is excluded from editable REST responses so Gutenberg saves refresh it from the final stored inputs; explicit API score operations remain supported
* Fixed: enabled post types without custom-fields support load no SEO editor assets and show a native Gutenberg notice; Classic retains the PHP notice. No support is automatically added to external post types
* Known limitation: changed SEO input requires explicit Save Draft, Save or Update for durable storage; native draft autosave does not guarantee recovery of unsaved SEO input. The independent review found no autosave regression
* Scoring version remains 1.2; no scoring rules or stored scores are migrated

= 1.0.6.1 =
* Fixed: in the block editor, a repeated editor-initialisation callback could cause a JavaScript error and a blank editor; it is now ignored safely once the slug adapter has started

= 1.0.6 =
* Changed: the importer now offers Yoast SEO and Rank Math only; import from All in One SEO, SEOPress and The SEO Framework is switched off, because those imports did not fill the plugin's own fields. Data already written by those imports is not changed
* Fixed: the importer's Dry run checkbox is now honoured for every source; a checked Dry run could previously write data for some sources
* Fixed: the AI ability that lists low-scoring posts now honours its threshold; it returned every scored post before
* Fixed: llms.txt now leaves out posts marked noindex, including when they are anchor (cornerstone) posts. llms.txt is built when it is requested; the settings text no longer says it is regenerated weekly
* Fixed: Article wordCount in the schema now counts words the same way as the analyzer, including accented and non-Latin text
* Fixed: a repeated schema build could emit a publisher logo reference without its image; fixed
* Fixed: the Classic Editor now analyzes the saved content when the editor opens
* Fixed: SEO score updates after content or SEO field changes made through the REST API; the stored score is refreshed after the post is saved
* Fixed: block navigation, error display and keyboard focus in the editor Companion on WordPress 6.4
* Changed: uninstall no longer deletes your SEO titles, descriptions, keyphrases, indexing settings, stored scores or plugin settings; it removes only operational data such as the Search Console connection, llms.txt snapshot, caches and the schedule
* Scoring (version 1.2): related keyphrases are not scored when no focus keyphrase is set. Re-analysing a post can raise or lower its score; stored scores are not migrated and change only when a post is analysed again
* Scoring: word count below 300 words is now an advisory notice only, and the Technical section is 11 points (image alt text 8 + clean slug 3). With no focus keyphrase, all keyphrase checks show N/A instead of 0. The opening paragraph check falls back to the first block of body text when content uses div elements
* Changed: the readability message states the average sentence length without calling the text easy to read; scoring is unchanged
* Docs: added PHILOSOPHY.md (scoring rubric and founding principles), AMENDMENTS.md (intentional change record) and a process amendment on proportional testing

= 1.0.5 =
* Fixed: Search Console "Suggest" button now shows a clear "not connected" message when GSC is not linked
* Removed: Dead internal methods pages_report() and youtube_id()
* Fixed: Uninstall now cleans up Trends transients (mwseo_trends_*)

= 1.0.4 =
* Compliance: the ABSPATH direct-access guard (`defined( 'ABSPATH' ) || exit;`) is now the first statement of every file in includes/
* Packaging: removed the Domain Path header until translation files ship

= 1.0.3 =
* Compliance: every PHP file in includes/ now starts with the standard ABSPATH direct-access guard
* Packaging: the languages/ folder (Domain Path) is always present in the distribution

= 1.0.2 =
* Compliance: removed pro-tier licence gate; all included features are now fully functional
* Security: replaced wp_salt('auth') with a neutral site-specific hash seed in schema output
* Code quality: replaced inline script tag in importer with wp_add_inline_script()
* Privacy: IndexNow and Google Trends integrations are now disabled by default and require explicit opt-in
* Docs: added External Services section to readme.txt disclosing all third-party connections
* Hardening: tightened REST API permission callback for low-scoring posts endpoint
* Branding: updated Plugin URI to mannywenas.com

= 1.0.1 =
* New 100-point scoring system (Text & Content 45, Placement 30, Technical 15, Optional 10)
* Optional keyphrases field: shows N/A instead of 0 when empty
* Alt text check is now accessibility-based (any non-empty alt passes)
* Word count under 300 words is now a notice, not a score deduction
* External links: advisory notice only, no point deduction
* Rank Math / Yoast title templates rendered before scoring
* All user-facing strings are now i18n-ready (.pot included)

= 1.0.0 =
* Initial release.
