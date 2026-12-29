=== ClassicPack ===
Contributors: butterflymedia
Donate link: https://buymeacoffee.com/wolffe
Tags: classicpress, modules, toolkit, admin, utilities
Requires at least: 6.2
Requires PHP: 8.0
Requires CP: 2.5
Tested up to: 2.7.3
Stable tag: 0.5.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A modular toolkit for ClassicPress and WordPress. Enable modules from the ClassicPack screen in ClassicPress or WordPress.

== Description ==

ClassicPack groups optional features into **modules**. Each module can be switched on or off from the ClassicPack screen—nothing runs until you enable it.

Find more tools at [ClassicPress Plugins](https://getbutterfly.com/classicpress-plugins/).

**Examples of what you can enable:**

* **Core Redirects Manager** — Inspect and remove automatic redirects that ClassicPress and WordPress store when URLs change.
* **Email Commenters** — Send one email to everyone who commented on a post or page.
* **Auto Save Images** — Pull remote images into your Media Library when you publish.
* **Delete Post with Attachments** — On permanent delete, clean up uploads tied to that post when safe.
* **Users Online** — See who is on the site and a dashboard summary.
* **User Manager** — Optional Users screen columns and members-only content helpers.
* **User Content Overview** — On a user’s profile, lists counts and admin links for content they author (and related rows such as media or customer orders), for cleanup and reassignment.
* **Post type switcher** — On the Classic post editor, change an item’s post type (with a clear warning).
* **Duplicate post** — Row action to duplicate a public post type as a draft, including meta and terms.

* **User Avatar** — Pick a profile picture from the Media Library on your profile; shown instead of Gravatar where avatars appear.
* **Admin Login** — Custom login URL; redirect visitors who hit wp-login.php or /wp-admin/ without signing in (Settings → Permalinks).
* **Lightweight Comments** — Add the `[lightweight_comments]` shortcode to any post or page for threaded visitor feedback, independent of native WordPress comments. Useful on password-protected pages, such as client-facing web design proposals, where you want feedback without exposing a public comment thread.

**AI:**

* **Markdown Endpoint** — Serves a Markdown copy of any public post or page when `.md` is appended to its URL. Helpful for AI/LLM crawlers and tools that prefer Markdown over HTML.

**Tools:**

* **Forms** — Build contact forms in the admin, place them with the `[classicpack_form id=N]` shortcode and receive submissions by email (wp_mail or SMTP2Go). Honeypot, optional CAPTCHA, optional email log.
* **Subscribers** — Email published posts to confirmed subscribers. Double opt-in signup form via `[classicpack_subscribe]`, send from the post editor or automatically on publish, queued in small batches with unsubscribe links and List-Unsubscribe headers.
* **Backup** — Scheduled local database backups with optional gzip, rotation and email delivery, optional wp-content file archives, and restore from the Backup Manager.

Requirements: ClassicPress 2.5+ (or WordPress 6.2+), PHP 8.0+.

== Installation ==

1. Upload the `classicpack` folder to `/wp-content/plugins/`, or install the zip from the ClassicPress / WordPress plugin screen.
2. Activate **ClassicPack** through the Plugins menu.
3. Go to **ClassicPack** in the admin menu and enable the modules you want.

== Frequently Asked Questions ==

= Does ClassicPack work with the block editor? =

Some modules target the Classic editor or list tables only. Enable modules individually and test in your environment.

= Where are settings stored? =

Enabled modules are stored in the `classicpack_modules` option. Individual modules may add their own options where documented.

== Changelog ==

= 0.5.3 =
* Fix Users Online, the Lightweight Comments shortcode and the "skip remote images" editor option not starting
* Fix Admin Login blocking forms sent by visitors through `admin-post.php`, such as the ones from Subscribers and Forms
* Fix the Markdown Endpoint showing members-only posts, and saving pages as seen by a logged-in user
* Remove the Markdown index from the sitemaps in `robots.txt`, because it is not a sitemap
* Hide the text of members-only posts in the REST API
* Lightweight Comments: ask for the password of protected posts before accepting feedback, and accept up to 30 messages an hour from one address
* Newsletters no longer include text from password-protected posts, or shortcodes
* Newsletter emails left behind by a crash are sent again, up to three times
* Fix the restore of large databases, and clear the object cache after a restore
* Backup file names are much harder to guess
* Fix the backup schedule using UTC instead of the site's timezone
* Fix backslashes being removed from duplicated posts

= 0.5.2 =
* Fix the Backup Manager refusing to restore compressed backups (`.sql.gz`)
* Fix incomplete database backups being logged as successful after a database or disk error
* Delete unfinished backup files when a backup fails
* Delete old backups only after the new backup has succeeded
* Fix backup downloads being blocked on Apache: they now go through WordPress, for administrators only
* Leave database views out of backups, because they stopped the restore
* Use the character set of the database connection in backups, so emoji and accents are restored correctly

= 0.5.1 =
* Fix database backups saving every `%` as a random code, which broke permalinks and other settings after a restore. Take a new backup after updating
* Fix numbers in text fields losing their leading zeros in database backups
* Fix database backups of tables with reserved words as column names, binary data or generated columns
* Read large tables in a fixed order from a single snapshot, so no rows are missed or repeated

= 0.5.0 =
* Add Forms module (from the FX Forms plugin): form builder, `[classicpack_form id=N]` shortcode, wp_mail or SMTP2Go delivery, honeypot, CAPTCHA and email log
* Add Subscribers module (from the SubPress plugin): double opt-in subscriber list, `[classicpack_subscribe]` form, post-to-email newsletters sent from the editor or automatically on publish, queued batches, unsubscribe links and List-Unsubscribe headers, privacy exporter and eraser
* Add Backup module (from the FX Backup plugin): scheduled database backups, file archives, rotation, email delivery and restore, in one tabbed screen under ClassicPack
* Register the backup interval without replacing other plugins' cron schedules
* Add a Tools category to the modules screen
* Redesign the ClassicPack screen: intro with module count and documentation link, modules shown as cards in a grid per category, sticky Save Changes

= 0.4.0 =
* Add Markdown Endpoint module: serves a Markdown copy of any public post/page when `.md` is appended to its URL, with a site index, discovery link tag, and robots.txt sitemap hint
* Confirm compatibility with ClassicPress 2.7.3.

= 0.3.9 =
* Add Lightweight Comments module: shortcode-based threaded feedback (`[lightweight_comments]`), independent of native WordPress comments, with a honeypot spam trap and email notifications

= 0.3.8 =
* Confirm compatibility with ClassicPress 2.7.2.
* Add links to ClassicPress Plugins and the donation page.

= 0.3.7 =
* Add per-page and total redirect counts, pagination, and plain-language help for Delete and Delete All to Core Redirects Manager
* Rename modules screen submit button from "Save modules" to "Save Changes"
* Use curly-brace control flow in PHP templates, short array syntax (`[]`), and single-line HTML opening tags (no behavior change)

= 0.3.6 =
* Admin Login: fix PHP 8 undefined-variable warnings on the custom login screen (`$user_login`, `$error`) when loading `wp-login.php`

= 0.3.5 =
* Admin Login: use `classicpack_admin_login_*` options and resolve CPCS violations

= 0.3.4 =
* Add Admin Login module (custom login URL and redirects; configure under Settings → Permalinks)

= 0.3.3 =
* Load the `classicpack` textdomain on `init` (no translation files required); avoid WP 6.7+ `_load_textdomain_just_in_time()` notices from early gettext
* Bootstrap enabled modules on `init` instead of `plugins_loaded` so module registry strings run after translations are allowed

= 0.3.2 =
* Remove the non-functional Details action for Delete Post with Attachments and User Avatar on the modules screen
* Add the `classicpack-ui-toggle` class to plugin admin checkboxes (Auto Save Images, User Manager, and post editor or meta box hooks)

= 0.3.1 =
* Align short descriptions with ClassicPress and WordPress
* Add Plugins list link to the ClassicPack modules screen
* Clarify Core Redirects Manager description for ClassicPress and WordPress

= 0.3.0 =
* User Avatar module: rename profile form table class from `easy-author-avatar-image-form-table` to `author-avatar-image-form-table`

= 0.2.1 =
* Add User Avatar module (profile picture from Media Library, legacy meta key retained)
* Remove legacy standalone Easy Author Avatar Image option usage; uninstall clears old option key

= 0.2.0 =
* Add User Content Overview module (profile content counts and admin links)
* Fix post type switcher nested-form submit (use detached form and HTML5 form association and fall back when wp_set_post_type is unavailable)
* Lower PHP requirement to 8.0
* Update documentation and readme

= 0.1.0 =
* Initial release
