=== Optimizr ===
Contributors: alexandrevergnaud
Tags: seo, cookies, gdpr, security, cache
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 7.36.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie consent (GDPR), SEO tags, login protection with two-factor authentication, page cache and maintenance tools in one settings page, by module.

== Description ==

Optimizr gathers in a single admin page the settings a brochure website needs every day. Each feature is a **module** you can turn on or off from the plugin dashboard; a disabled module loads no code and its tab disappears.

An "Optimizr" menu in the admin bar, on the site and in the dashboard, opens the plugin dashboard and each of its tabs (administrators only).

= Cookies & GDPR =

* Cookie consent banner powered by Tarteaucitron.js (bundled), with configurable position and live preview. Blends in with your theme (background, text, fonts, buttons) or uses the colors you choose; texts always readable (WCAG AA contrast), mobile-friendly preferences panel.
* Google Tag Manager, loaded only after the visitor's consent.
* Google Analytics 4 with Google Consent Mode v2: until the visitor accepts, the Google tag runs with every consent type denied and sets no cookie.
* Campaign tracking wizard: conversions (contact form, newsletter sign-up, thank-you page, phone, email, WhatsApp, booking, directions, marked button, download, Google review and social clicks, WooCommerce cart, checkout and purchase) sent to Google Analytics 4 and Google Tag Manager.
* YouTube, Dailymotion, X, Facebook and Google Maps embeds offered in the consent panel on the pages that contain them.

= SEO =

* Default title and description patterns built from variables, with Google and social previews.
* OpenGraph tags and a "SEO & OpenGraph" meta box in the editor (custom title, description, image, noindex).

= Security =

* Custom login URL, login attempt limiting (IP whitelist, trusted proxies and Cloudflare), neutral login error messages, email alert on administrator login from a new IP address.
* Two-factor authentication with an authenticator app (TOTP codes computed by the plugin, no external service) or a code sent by email, backup codes, required for chosen roles.
* "Secure your account" screen right after login: users set up two-factor authentication in a few seconds.
* Turn off comments on the whole site: forms and existing comments hidden, comment feeds, pings and the comments REST API removed, Comments menu gone from the dashboard and the toolbar. Nothing is deleted.

= Images =

* Uploaded JPEG and PNG images saved as WebP or AVIF (when the server supports it) by WordPress's own image editor, with a quality setting. No external service; the original file is kept.
* Choice of the content types that accept a featured image.
* "Optimizr" panel in the details of each image of the media library: format, weight and savings, conversion status, alternative text.

= Lighthouse audit =

* Performance, accessibility, best practices and SEO scores of any page of the site, on mobile or desktop, run on demand by Google PageSpeed Insights (free Google API key required).
* Lab measurements (LCP, CLS, TBT…), real-visitor data from the Chrome UX Report when available, the main points to improve and a history of the last 30 audits.

= Cache =

* Page cache: pages are saved as HTML files and sent to visitors without loading WordPress (advanced-cache.php drop-in), with a lifespan, excluded addresses and an optional separate cache for phones. Logged-in users, searches, password-protected content and shopping carts are never cached.
* Cleared automatically when content, comments, menus, the theme or settings change, and on demand from the Cache tab or the Optimizr menu of the admin bar (whole site or current page).
* Browser cache and gzip compression rules written to .htaccess on Apache and LiteSpeed; rules to copy for Nginx.
* Detects other cache plugins and the host's own cache to avoid conflicts, and clears the host's cache (WP Engine, Pantheon, Nginx Helper) along with its own.

= Also included =

* Email settings.
* Settings export and import, setup wizard, choice of what is deleted when the plugin is uninstalled.
* A "Give feedback" button to write to the plugin author from the settings page.

== External services ==

Optimizr contacts no external service when it is activated. The services below are only reached in the cases described.

= Cookie banner: services loaded in the visitor's browser =

The Cookies module bundles Tarteaucitron.js 1.21.0 (MIT license), served from the plugin folder; it never contacts the Tarteaucitron website. Except for Google Analytics 4 (see below), a service is only loaded once the visitor has accepted it in the banner or the preferences panel; until then, nothing is requested from it. After consent, the visitor's browser loads the service's script or content directly from the service, which receives what any browser sends (IP address, browser and device details, address of the page) and sets its own cookies. Visitors can withdraw their consent at any time from the panel.

* **Google Analytics 4**, audience measurement, only if a measurement ID is entered in the Cookies tab. Loads `https://www.googletagmanager.com/gtag/js` on each page view, before consent too: until the visitor accepts Google Analytics, Google Consent Mode v2 tells the tag that every consent type (analytics storage, ad storage, ad user data, ad personalization) is denied, so it sets no cookie and only sends cookieless measurements (address of the page, browser details, consent state). Once accepted, it sends page views, visit data and the conversions chosen in the Tracking tab, with Google Analytics cookies. Provided by Google: [Terms of Service](https://marketingplatform.google.com/about/analytics/terms/us/), [Privacy Policy](https://policies.google.com/privacy).
* **Google Tag Manager**, only if a container ID is entered in the Cookies tab. Loads `https://www.googletagmanager.com/gtm.js` and the tags of that container, with the consent state and the conversions chosen in the Tracking tab. Provided by Google: [Terms of Service](https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/), [Privacy Policy](https://policies.google.com/privacy).
* **YouTube**, offered in the panel on every page. Once accepted, the player script `https://www.youtube.com/player_api` is loaded on each page, and videos added with Tarteaucitron's YouTube markup are loaded from `https://www.youtube-nocookie.com`. Provided by Google: [Terms of Service](https://www.youtube.com/t/terms), [Privacy Policy](https://policies.google.com/privacy).
* **Dailymotion**, offered in the panel on every page. Once accepted, videos added with Tarteaucitron's Dailymotion markup are loaded from `https://www.dailymotion.com`. Provided by Dailymotion: [Terms of Use](https://legal.dailymotion.com/en/terms-of-use/), [Privacy Policy](https://legal.dailymotion.com/en/privacy-policy/).
* **X (Twitter)**, offered in the panel on every page. Once accepted, `https://platform.twitter.com/widgets.js` is loaded on each page to display posts added with Tarteaucitron's X markup. Provided by X Corp.: [Terms of Service](https://x.com/en/tos), [Privacy Policy](https://x.com/en/privacy).
* **Facebook**, offered in the panel on every page. Once accepted, the Facebook SDK is loaded from `https://connect.facebook.net` on each page to display buttons and posts added with Facebook's markup. Provided by Meta: [Terms of Service](https://www.facebook.com/terms.php), [Privacy Policy](https://www.facebook.com/privacy/policy/).
* **Google Maps**, offered in the panel on every page. Once accepted, maps added with Tarteaucitron's Google Maps markup (embed without API key) are loaded from `https://www.google.com/maps/embed`. Provided by Google: [Terms of Service](https://maps.google.com/help/terms_maps/), [Privacy Policy](https://policies.google.com/privacy).

= Google PageSpeed Insights (Lighthouse audit) =

The Audit tab uses the Google PageSpeed Insights API to run Lighthouse on a page of your site. Nothing is sent until an administrator clicks "Run the audit"; the plugin then sends the address of the page, the device (mobile or desktop), the admin language and the Google API key entered in the tab to `https://www.googleapis.com/pagespeedonline/v5/runPagespeed`. Google loads the page from its servers, like any visitor, and returns the report. Provided by Google: [Terms of Service](https://developers.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).

= Feedback to the plugin author =

The "Give feedback" button of the Optimizr settings page sends nothing by itself. When an administrator writes a message and clicks "Send", the site sends it by email (wp_mail(), through the site's own mail server) to hello@hapticstudio.fr, the address of Optimizr's author (Haptic, Alexandre Vergnaud). The email contains the chosen subject, the message, the reply address if the administrator leaves one, and, if the box stays ticked, the site address, the versions of Optimizr, Optimizr Pro, WordPress and PHP, the theme, the admin language and the active modules. No password, setting or site content is sent. Developers can change or empty the recipient with the HAPTIC_OPTIMIZR_FEEDBACK_EMAIL constant or the haptic_feedback_recipient filter (an empty address hides the button).

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the zip file.
2. Activate Optimizr. The setup wizard opens on first activation; you can run it again from Optimizr > Wizard.
3. Turn on the modules you need from the Optimizr dashboard.

== Frequently Asked Questions ==

= What is deleted when I uninstall the plugin? =

You choose when deactivating the plugin, or in the Tools tab. By default, settings, redirects (created with version 4.x) and logs are kept; scheduled tasks, caches and generated files are always removed.

= Which files does the page cache change? =

When you turn it on, Optimizr writes wp-content/advanced-cache.php, adds define('WP_CACHE', true); to wp-config.php and stores pages in wp-content/cache/optimizr. The browser cache rules go into a "# BEGIN Optimizr Cache" block of .htaccess. All of this is removed when you turn the feature, the module or the plugin off. If another cache plugin is active, the page cache stays off.

== Changelog ==

= 7.36.0 =
* Cookies: new "Google consent mode" setting (Cookies tab). Basic, the default for new sites: nothing is requested from Google until the visitor accepts. Advanced: the Google script is loaded on every visit and sends signals without cookies until the visitor accepts. Sites that already show the banner keep the advanced mode they had; the texts of the plugin now describe it accurately.
* Cookies: YouTube, Dailymotion, X (Twitter), Facebook and Google Maps are now only offered on the pages that embed them. Before, "Accept all" loaded the Facebook, X and YouTube scripts on every page.
* Fixed, conversion tracking: conversions seen while the page loads (WooCommerce order, checkout started, add to cart from a classic form, thank-you page, sign-up box ticked at checkout) now reach Google Analytics 4. They were sent before the Google script was loaded, so they were lost. With Optimizr Pro, they now also reach Google Ads and Meta. In the Tracking tab, these conversions are no longer counted as "without consent" for visitors who accepted cookies.
* Conversion tracking: your own tests are no longer counted. When you are logged in as an administrator, editor or author, a message shows which conversion was detected, and nothing is sent or counted. Use a private window to test for real.
* Conversion tracking: a thank-you page is counted when the visitor arrives on it, no longer when it is reloaded. The Tracking tab now tells apart visitors who refused cookies and visitors who had not answered the banner yet.
* Cookies: identifiers typed in the Cookies tab (Google Analytics, Google Tag Manager) are checked; a malformed one is not saved. The visitor's choice is now kept 6 months instead of 12.
* Privacy: the optimizr:conversion browser event no longer carries the fields typed in a form, except email addresses when Optimizr Pro enhanced conversions are on.

= 7.35.0 =
* Conversion tracking: a newsletter sign-up is now also counted when the visitor ticks a sign-up box ("I want to receive the newsletter") in a contact form (Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Elementor Pro, Ninja Forms, Formidable), at WooCommerce checkout, under a comment or when creating a WooCommerce account. Works with most emailing plugins (Mailchimp for WordPress, MailPoet, Brevo, Mailjet, Kit, ActiveCampaign, Klaviyo, Omnisend, MailerLite, Newsletter...). Never counted when the box is left unticked. A box with unusual wording can be named in the campaign tracking wizard (its text or field name), or given the CSS class optimizr-newsletter.

= 7.34.1 =
* Fixed, version distributed outside WordPress.org: the Optimizr logo is now shown next to a proposed update (Dashboard > Updates). Nothing changes for the version installed from WordPress.org.

= 7.34.0 =
* SEO: a content hidden from Google now gets "noindex, follow" instead of "noindex, nofollow": the page leaves the search results, the links it contains are still followed. The haptic_seo_noindex_nofollow filter brings the previous behaviour back.
* SEO: the publication date variable follows the date format of the site (Settings > General) instead of dd/mm/yyyy.
* SEO: pattern variables can also be written in English ({page_title}, {site_name}, {excerpt}...).

= 7.33.0 =
* Security: the Google API key of the Audit tab is now encrypted in the database (and so are the API keys of Optimizr Pro, from Optimizr Pro 1.34.4). Nothing to do: existing keys are encrypted on the next visit to the admin. If the security keys of wp-config.php change, the API keys must be entered again.

= 7.32.4 =
* Security tab: the overview now warns when a proxy is detected but not declared while login attempts are limited (a lockout would block every visitor).
* Settings import: a setting imported while its module is turned off goes through a general clean-up until its own one applies.
* Version distributed outside WordPress.org: when GitHub does not answer, the Plugins and Updates screens wait 5 seconds at most.

= 7.32.3 =
* Privacy, WooCommerce: the buyer's email address is no longer written in the order confirmation page, unless Optimizr Pro's enhanced conversions are turned on and the visitor accepted advertising data in the cookie banner.
* Custom login address: it no longer appears in the password form of password-protected content.
* Page cache: the X-Forwarded-Proto header is only trusted when the site address is in https, and a warning appears when the lifespan is above 12 hours (forms on cached pages may stop working).

= 7.32.2 =
* Fixed, cookie banner with Optimizr Pro: Microsoft Clarity was loaded before the visitor answered the banner, and even after a refusal. It is now loaded only once the visitor has accepted it.

= 7.32.1 =
* Maintenance: new automated tests for two-factor authentication codes and for the files used by the page cache. Nothing changes on your site.

= 7.32.0 =
* Maintenance of the version distributed outside WordPress.org (update source, update check). Nothing changes for the version installed from WordPress.org.

= 7.31.1 =
* Maintenance: the few lines Optimizr changes in the Tarteaucitron library are now applied by the build script instead of by hand, and checked on every change. Nothing changes on your site.

= 7.31.0 =
* Page cache: plugins can now declare HTTP headers sent with every page served from the cache (`haptic_cache_headers` and `haptic_cache_https_headers` filters). A cached page is sent before WordPress loads, so headers added in PHP were missing from it. Optimizr Pro 1.32.0 uses this for its security headers.

= 7.30.1 =
* Security, Tracking tab: the public counter that receives each conversion is hardened against robots. It now only accepts the actions tracked on the site, and only pages the site really served (the page path is signed by the site; without a signature, only the home page and published content are accepted).
* Tracking tab: the limit of 30 signals per minute now follows the visitor's address behind Cloudflare or a proxy declared in the Security tab, instead of the proxy's address shared by every visitor (real conversions could be lost).
* Tracking tab: at most 2,000 rows are created per day in the counting table. Beyond that, conversions are still counted without device, time or element, and the Tracking tab says so in its points to check.

= 7.30.0 =
* Banner colors (background, preferences panel, Accept, Deny and Customize buttons) can now be chosen in the Cookies tab, with the readability ratio of each button. They apply with the "Banner colors" appearance.
* The bundled Tarteaucitron.js now only contains the services the Cookies module can turn on (Google Analytics 4, Google Tag Manager, YouTube, Dailymotion, X, Facebook, Google Maps, Google Consent Mode), and never contacts the Tarteaucitron website. Each of these services is described in the "External services" section of this readme.
* Form data of the setup wizard and request data read by the page cache are sanitized as soon as they are received.
* Fixed: PHP warnings on the first load after a new installation (cleanup of files from old versions). Fixed: the readability ratio of the banner colors was not displayed.
* The dashboard card is now called "Versions". The plugin package from WordPress.org no longer includes translation files: translations come from translate.wordpress.org.

= 7.29.0 =
* Tracking tab: hovering a bar of the chart shows a tooltip with the date, the total, the gap with the period average, the detail by action, sales and the conversions Google does not see.
* Tracking tab: clicking a bar opens the details of that day (of that week over 90 days) under the chart: by action, by page, compared with the period average and the week before.
* Tracking tab: clicking a family, an action or a page filters the chart, the totals and the lists. Filters combine, show as labels above the summary and are removed with one click. The view is kept in the page address, so it can be bookmarked or shared.
* Tracking tab: new "Days of the week" card (average per day, best and quietest day), new "What Google does not see" card (actions and pages with the highest share of conversions from visitors who refused cookies), change of each page compared with the previous period, and WooCommerce purchase steps in the details of a day.
* Tracking tab: each conversion now also records the type of device (mobile, tablet, computer), the time of day and what was used on the site (number called, file downloaded, form sent, button text). Still no cookie, nothing written in the browser and nothing about the visitor. New "Devices" card (click a device to filter), "Hours" card (hours of the day, then day of the week by three-hour slot) and "What is used" card; the details of a day show what was used and the hours. Earlier conversions are kept, without these details.
* Tracking tab: when another plugin provides visits (Optimizr Pro reads them from Google Analytics 4), a visits curve under the chart, the conversion rate in the tooltip and in the day details, Visits and Rate columns in "Pages that convert", and where the visits of the day came from. Under each page, the Google searches that lead to it when a plugin provides them (Optimizr Pro: Search Console). New `haptic_tracking_visits` and `haptic_tracking_page_queries` filters. Optimizr itself still counts no visit and sets no cookie.

= 7.28.0 =
* New: tracking indicators for the WordPress dashboard widget (last 30 days, with the change against the previous 30 days): conversions (shown by default), contacts, appointments and visits, engagement, share of conversions unseen by Google Analytics, sales and orders (WooCommerce, shown by default) and tracking items to check. Choose them with "Customize".

= 7.27.0 =
* New: a "Give feedback" button in the Optimizr settings header sends a message (problem, idea, question) to the plugin author by email, with optional technical information (site address, versions, theme, language, active modules) and an optional reply address. Nothing is sent until you click "Send".

= 7.26.0 =
* New: an "Optimizr" widget on the WordPress dashboard (Dashboard > Home): items to fix, latest Performance score, page cache and quick actions (open Optimizr, run an audit, clear the cache). Shown to administrators, on by default; it can be turned off in Optimizr > Tools, and each account can hide it in Screen Options. With Optimizr Pro, it also shows Google clicks and impressions, the Google rating and recent pages not found. Each account chooses its indicators and their order with "Customize" (drag and drop).

= 7.25.0 =
* New (multisite): the page cache now works on a multisite network (subdomains, subdirectories or one domain per site). Each site turns it on, sets it and clears it for itself; a network administrator turns it on first.
* New (multisite): an "Optimizr" screen in the network admin lists every site and copies the settings of a model site to the other sites, and to new sites.
* New (multisite): the custom login address now works on a multisite network, one address per site.
* Fixed (multisite): deactivating Optimizr for the whole network now cleans every site (scheduled tasks, generated files), not only the main one.
* Fixed (multisite): the files shared by the network (browser cache rules in .htaccess, robots.txt, old sitemap files) are only written or removed from the main site; another site can no longer remove them for everyone.
* Fixed (multisite): deleting a site of the network also deletes its Optimizr tables (redirects, pages not found, conversions).

= 7.24.0 =
* Improved: the emails sent by Optimizr (login code, login alert, new login address) now use the Optimizr design: dark header with the logo, large code to copy, summary table and a button (red for an alert). A plain-text version is sent alongside.

= 7.23.0 =
* New: the posts page (Settings > Reading, with a static home page) now uses its "SEO & sharing" box on the site: title, description, share image and "Visible in Google". The "Home page" card of Optimizr > SEO links to it.

= 7.22.0 =
* New: "Home page" card in Optimizr > SEO. When the home page shows the latest posts, set its SEO title, description and share image there (no page holds its "SEO & sharing" box). When the home page is a static page, the card links to that page's box instead.
* New: the latest-posts home page now gets its meta description and OpenGraph tags.

= 7.21.0 =
* New: the "SEO & sharing" box of the editor has two columns, fields on the left and a preview always in view on the right, with a summary at the top (title, description and image states) and a "Visible in Google" switch instead of the "Do not index" checkbox.
* New: sharing preview (Facebook, LinkedIn, messaging apps) next to the Google preview, "Back to the pattern" links, and a "Choose…" button to pick the share image in the media library.
* Tweak: the box follows the Optimizr design system: rounded fields with a blue focus halo, character counters with a progress bar and a colored badge (orange too short, green ideal, red too long), AI button with sparkles, Google preview closer to a real result.

= 7.20.1 =
* Tweak: interface aligned with the Optimizr design system: shared colors, gradient primary button, clearer form fields (focus halo, error state, redrawn checkboxes and radio buttons), unified greys in the setup wizard and the floating toolbar.
* Fix: the compact device switch of the dashboard no longer changes the other segmented controls.
* French translation: "email" everywhere.

= 7.20.0 =
* New: "Optimizr" panel in the media library. In the details of an image (media library window, media modal, Edit Media screen), it shows the image format and weight, whether it was converted to WebP or AVIF and how much lighter it got, why it was not converted (conversion turned off, GIF, print image, excluded format) and whether its alternative text is filled in. Optimizr Pro adds its actions there.

= 7.19.2 =
* Second maintenance release used to check updates from GitHub releases now that the repository is public. No functional change.

= 7.19.1 =
* Maintenance release used to check updates from GitHub releases on installed sites. No functional change.

= 7.19.0 =
* GitHub distribution only: new versions published as GitHub releases are offered in Dashboard > Updates and Plugins, automatic updates included. No account or licence, no site data sent. This code is not part of the WordPress.org version, and it steps aside as soon as WordPress.org provides Optimizr.

= 7.18.1 =
* Google Ads consent rate: visitors who have not answered the cookie banner yet are no longer reported to Google as having refused (Consent Mode v2). Only a real refusal sends "denied".

= 7.18.0 =
* Comments can now be turned off on the whole site (Security tab): comment forms, existing comments, comment feeds, pings, the comments REST API and the Comments menu disappear. Nothing is deleted.

= 7.17.0 =
* The settings page now has a side menu: sections are grouped like the dashboard themes (Security & compliance, Visibility, Performance, Content & tools), instead of a single row of tabs. On small screens, the menu becomes a drop-down list.
* Featured images and image formats move to their own Images tab, under Performance. The former Content address opens it.

= 7.16.0 =
* New Tracking tab: conversions over 7, 30 or 90 days, counted on the site without a cookie, with the share Google Analytics does not see (visitors who refused cookies), conversions by action, points to check, pages that convert and shop funnel.

= 7.15.0 =
* Contact form conversions now also come from WPForms, Gravity Forms, Fluent Forms, Elementor Pro, Ninja Forms and Formidable.
* New conversions: thank-you page viewed, click for directions (Google Maps, Waze, Apple Maps), click on a button given the optimizr-conversion CSS class, click to leave a Google review, click to a social network.
* WooCommerce: add to cart, checkout started and order placed, with the amount, sent to Google Analytics 4 as recommended ecommerce events.

= 7.14.0 =
* New conversion: newsletter sign-ups made with MailPoet, Brevo or Mailchimp for WordPress, counted only once the plugin confirms them, sent to Google Analytics 4 (sign_up) and Google Tag Manager.

= 7.13.1 =
* Fix: the floating toolbar did not appear on sites whose theme or a plugin hides the WordPress admin bar.

= 7.13.0 =
* New import from Yoast SEO, All in One SEO, Rank Math, SEOPress and The SEO Framework (Tools tab): SEO title, description, share image and "noindex" of each content, and optionally the title and description patterns. Values already set in Optimizr are kept, the other plugin's data stays in the database, and the plugin can be deactivated right after the import.
* The same card imports Solid Security settings: hidden login address, login attempts limit, allowed IP addresses, Cloudflare and two-factor authentication.

= 7.12.0 =
* New floating toolbar, off by default (Tools tab): on the site, it replaces the WordPress admin bar with a small floating module to edit the page, create content, check the page SEO, clear the cache and see pending comments and updates. Three designs to choose from (bubble, dock, page panel), left or right side, and the roles that get it.
* "Audit this page" opens the Audit tab with the page address filled in and runs the audit.

= 7.11.0 =
* New "Optimizr" menu in the admin bar, on the site and in the dashboard: it opens the plugin dashboard and links to each tab, the setup wizard and campaign tracking. Shown to administrators only.
* The admin bar "Cache" menu (clear all cache, clear this page) now sits under Optimizr › Cache.

= 7.10.0 =
* New "Google Search" card on the dashboard, with a link to Google Search Console. It can be hidden.

= 7.9.0 =
* New campaign tracking wizard (Optimizr › Campaign tracking): a guided path to set up Google Analytics 4 or Google Tag Manager for Google campaigns, with help to find each ID and a warning against counting visits twice.
* Conversions: contact form sent (Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Elementor Pro, Ninja Forms, Formidable), thank-you page, newsletter sign-up (MailPoet, Brevo, Mailchimp for WordPress), clicks on a phone number, an email address, WhatsApp, a booking service (Doctolib, Calendly…) or a file to download (PDF, Word, Excel, ZIP…) are sent to Google Analytics 4 as events (generate_lead, sign_up, click_phone…) and to Google Tag Manager, through the consent banner and Google Consent Mode v2.
* The Cookies & GDPR tab shows the tracking status and when each conversion was last seen on the site. The final screen of the wizard lists the checks to do before launching the campaigns.

= 7.8.0 =
* New dashboard. An illustrated header greets you and lists what needs your attention, with one status per theme (security, visibility, performance, content); passed checks can be shown below.
* Modules are grouped by theme in a compact list. A switch now enables or disables a module right away, without the Save button, with a confirmation offering "Configure" or "Undo". The module's tab appears or disappears at once.
* The latest PageSpeed audit (scores on mobile and desktop, trend of the Performance score) and the cache status are shown on the dashboard, with quick actions: clear the cache, run an audit.
* One "Versions and licence" card, which says when WordPress offers an update. The setup wizard invitation can be postponed ("Later").
* Without Optimizr Pro, it is presented in a single card that can be hidden.

= 7.7.0 =
* New: "Site theme" appearance for the cookie banner (default). The banner and the "Customize" panel use your theme's background, text color, fonts and button style, with block themes as well as classic themes. Sites whose banner colors were saved with Optimizr Pro keep them.
* New look for the cookie banner and the "Customize" panel: rounded card on a dimmed background (center) or floating bar (top, bottom), clearer buttons, one card per service with Allow / Deny choices, Close and Save at the bottom of the panel. The theme's font is used.
* Fixed: unreadable texts (white on a light background) in the banner and the panel, and the color of the "Customize" button, which was not applied. Text color is now computed for each background so that it always reaches 4.5:1 (WCAG AA).
* New default colors: white banner and panel, dark "Deny all" button, light "Customize" button. Colors saved with Optimizr Pro are kept.

= 7.6.2 =
* Fixed: with a custom login address, admin addresses (/wp-admin/) now show the theme's 404 page to logged-out visitors, like any address that does not exist, instead of a plain "Page not found" page.

= 7.6.1 =
* The plugin is now named "Optimizr" (formerly "Haptic Optimizr"). Settings, slug and folder are unchanged.
* Code cleanup following Plugin Check: page cache request data validated in a single place, script of the "Secure your account" screen moved to its own file, unique handle for the Tarteaucitron script.
* Fixed: pages whose address contains an apostrophe were never saved in the page cache.

= 7.6.0 =
* New: Cache module and tab. Page cache served before WordPress loads, browser cache and compression rules (.htaccess), automatic clearing when content changes, manual clearing from the tab and the admin bar, and detection of other cache plugins and host caches. Off by default.

= 7.5.0 =
* New: Lighthouse audit (Audit tab). Performance, accessibility, best practices and SEO scores of any page of the site, on mobile or desktop, with lab measurements, real-visitor data (Chrome UX Report), the main points to improve and a history of the last 30 audits. Run by Google PageSpeed Insights, on demand, with a free Google API key.

= 7.4.1 =
* Fixed: CMYK JPEG images (prepared for print) converted to WebP or AVIF had very different colors, because their color profile was ignored. With Imagick they are now converted to sRGB with their profile; with GD, which cannot do it faithfully, they stay in JPEG.

= 7.4.0 =
* New: uploaded JPEG and PNG images can be converted to WebP or AVIF (Content tab, "Image formats" card). Conversion is done by your server, with no external service; the original file is kept. AVIF is offered only when the server supports it.

= 7.3.0 =
* New: the setup wizard turns on two-factor authentication (and the passkeys of Optimizr Pro) in its Security step, then lets the administrator secure their own account right away, before the final screen.
* Improved: the "Secure your account" screen shown after login was redesigned. It is no longer broken by the styles of the login page (missing spacing, floating buttons): clear cards with an icon per step, method choice, code fields on one line, backup codes in a grid, a checked state once a step is done, and a layout that fits small screens.

= 7.2.0 =
* New: the code can be sent by email instead of an authenticator app (setting "Code by email", on by default). Valid for 10 minutes, up to 3 emails per login, always sent to the address verified at setup. A setting can require the app for the roles where two-factor authentication is mandatory.
* New: "Secure your account" screen. At the first login after two-factor authentication is enabled, users are offered to set it up in a few seconds before reaching the dashboard. "Later" postpones it by a week; required roles can only set it up.
* Security: new backup codes, changing the method and disabling two-factor authentication now require a code. At most 5 wrong codes per account every 15 minutes (login and profile together) and 10 emailed codes per hour. An administrator can no longer reset their own two-factor authentication without a code. Application passwords of a protected account can only be created within 10 minutes of logging in.

= 7.1.0 =
* New: two-factor authentication. After the password, a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…). Set up from each user's profile with a QR code, with 10 single-use backup codes. Can be required for chosen roles.
* Codes are computed by the plugin itself (TOTP, RFC 6238): no external service. The QR code is drawn in the browser by the bundled qrcode-generator library (MIT).
* Recovery: backup codes, reset by an administrator from the user's profile, or the `OPTIMIZR_DISABLE_2FA` constant in wp-config.php.
* XML-RPC logins with the password of a protected account are refused (application passwords still work).

= 7.0.0 =
* Removed: the Content types module (ready-made "Events" type and custom post types). It is now part of Optimizr Pro 1.3.0, without ACF Pro.
* Existing content types and their content stay in the database: Optimizr Pro 1.3.0 picks them up as they are. Without Optimizr Pro, they are no longer registered.
* An older Optimizr Pro (before 1.3.0) shows a notice asking for its update.

= 6.0.1 =
* Removed unused legacy admin hooks (`haptic_before_admin_init`, `haptic_add_options_tabs`, `haptic_after_admin_init`).

= 6.0.0 =
* Removed: updates from GitHub (Plugin Update Checker) in the GitHub distribution. Updates now come from WordPress.org only. Sites installed from GitHub get them once Optimizr is published there under the `optimizr` slug.
* The `OPTIMIZR_GITHUB_TOKEN` constant is no longer used.

= 5.0.1 =
* Tested up to WordPress 7.1.
* Development files of the bundled Tarteaucitron library are no longer shipped.
* Code cleanup following Plugin Check: URL parameters are unslashed and sanitized, intended direct database queries are documented.

= 5.0.0 =
* Removed: the Redirects module (redirects and 404 log). It is now part of Optimizr Pro 1.2.0, without the 5-redirect limit.
* Existing redirects and the 404 log stay in the database: Optimizr Pro 1.2.0 picks them up as they are. Without Optimizr Pro, they no longer apply.
* An older Optimizr Pro (before 1.2.0) pauses its redirects and shows a notice asking for its update.

= 4.0.0 =
* The plugin now covers cookie consent with Google Analytics and Google Tag Manager, SEO meta tags, the 404 log with up to 5 redirects, login protection, custom post types, featured images, emails and tools.
* Removed: AI assistant, local SEO, special pages (404 page, maintenance mode), XML sitemap, robots.txt, IndexNow, structured data, other cookie services and banner colors, redirect wildcards and CSV import, automatic redirects, broken link checker, other security options.
* New hooks for add-ons (modules, tabs, cookie services, redirects, security, setup wizard).

= 3.0.0 =
* All functions, options, hooks and constants now use the `haptic_` prefix. Existing settings, SEO data and scheduled tasks are migrated automatically on update; custom code using the old `hpt_` hooks must be updated.
* Developer tools removed (debug mode, debug log, `vd()` function).
* Plugin translatable: English source strings, French translation included.
* Main file renamed to `optimizr.php`: reactivate the plugin after updating.
* Security hardening: all output escaped, inline scripts and styles printed with the WordPress APIs, prepared SQL queries, request data sanitized.
* File operations use the WordPress Filesystem API.
* Requires WordPress 6.2 or later.

= 2.5.0 =
* Version ready for the WordPress.org plugin directory: updates are handled by WordPress.
* The developer debug tool no longer loads Bootstrap from a CDN.

== Upgrade Notice ==

= 4.0.0 =
Several modules and options were removed. Settings are kept.

= 3.0.0 =
The main plugin file is renamed: reactivate the plugin after updating. Settings are migrated automatically to the new `haptic_` prefix. Custom code using `hpt_` hooks or functions must be renamed.
