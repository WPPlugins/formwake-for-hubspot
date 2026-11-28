=== FormWake for HubSpot ===
Contributors: cedricborkowski
Tags: hubspot, forms, lazy load, google tag manager, datalayer
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lazy-load HubSpot forms and meeting schedulers, keep them working with cookie banners and send clean dataLayer events to GTM.

== Description ==

FormWake for HubSpot embeds forms built with HubSpot's updated form editor and HubSpot meeting schedulers without the official HubSpot plugin. It focuses on three things:

* **Performance:** the HubSpot form script is only loaded when a form comes close to the viewport (IntersectionObserver). A placeholder with a fixed minimum height prevents layout shift (CLS).
* **Cookie banners:** the form script can be exempted from marketing consent blocking via a filter, so forms keep working for visitors who decline marketing cookies.
* **GTM tracking:** form events are pushed to `window.dataLayer` as `hubspot_form_ready`, `hubspot_form_submit` and `hubspot_form_error` (names configurable). Only IDs and the page path are sent – never field values or other personal data.

Assets are only loaded on pages that actually contain a form. No jQuery, no build step, no HTTP requests from PHP.

= Benchmark =

The same landing page with two HubSpot forms below the fold, once with HubSpot's official embed code and once with FormWake. Simulated mid-range phone (4x CPU slowdown, 1.6 Mbit/s, 150 ms latency, empty cache), visitor stays at the top for 10 seconds. Median of 5 runs.

HubSpot embed → FormWake:

* **Transferred data:** 2,486 KB → 367 KB (−85 %)
* **Requests to HubSpot:** 72 → 0
* **Page fully loaded (load event):** 14.7 s → 3.6 s (−76 %)
* **Largest Contentful Paint:** 3.8 s → 3.4 s (−10 %)
* **Total Blocking Time:** 203 ms → 30 ms (−85 %)

The forms still load as soon as a visitor scrolls towards them. If a form is visible right away, FormWake cannot make that form faster – it still skips the forms further down the page (−45 % transferred data in the same test). Results depend on your page, theme and hosting.

This plugin is not affiliated with or endorsed by HubSpot, Inc.

= Requirements in HubSpot =

* The form must be created with the **updated** HubSpot form editor. Legacy forms are not supported.
* Add your website domain in HubSpot under the tracking code / domain settings. HubSpot marks submissions from domains that are not added as spam.
* The developer embed (no iframe) requires a Marketing Hub or Content Hub Professional or Enterprise subscription.

= Usage =

Enter your portal ID and region under **Settings → FormWake**. Then add the shortcode to any page (works in the block editor's Shortcode block, Elementor, Divi and classic content):

`[formwake id="FORM-UUID" min_height="400"]`

* `id` (required): the form ID (UUID) from the HubSpot embed code (`data-form-id`).
* `min_height` (optional, default 400, max 3000): placeholder height in pixels to avoid layout shift.

For a HubSpot meeting scheduler, use your meeting link from HubSpot → Meetings (no portal ID needed):

`[formwake_meeting url="https://meetings-eu1.hubspot.com/your-name"]`

* `url` (required): your HubSpot meeting link (`meetings.hubspot.com` or `meetings-eu1.hubspot.com`). You can paste the `data-src` from HubSpot's embed code – parameters such as prefilled properties (`?interesse_an=…`) are kept. Use fixed values only – never personal data like an email address, as the link is visible in the page source.

To prefill personal values (e.g. from a link in an email), add them to the page URL instead, e.g. `/contact/?email=…` – HubSpot's meetings script passes the page's URL parameters to the scheduler. Note that such URLs also end up in server logs and analytics tools.
* `min_height` (optional, default 700, max 3000): placeholder height in pixels.

= dataLayer payload =

`{ event, form_id, instance_id, page_path, conversion_id }`

The `conversion_id` field is only included on successful submissions. `page_path` contains the path without query string.

= Cookie banner exceptions =

Use the `formwake_script_attributes` filter to add attributes your consent tool needs to leave the scripts alone:

`add_filter( 'formwake_script_attributes', function ( $attributes, $context ) {
	$attributes['data-cookieconsent'] = 'ignore'; // Cookiebot
	return $attributes;
}, 10, 2 );`

The `$context` parameter is `loader` (this plugin's own script tags) or `embed` (the HubSpot form and meetings scripts). Please check with your legal advisor whether loading the HubSpot form script without consent is acceptable for your use case.

== External services ==

This plugin embeds forms from **HubSpot** (HubSpot, Inc.), an external service. Without it, the plugin has no function.

* **What is loaded:** the HubSpot form embed script from `js.hsforms.net` (region na1) or `js-{region}.hsforms.net` (e.g. `js-eu1.hsforms.net`). This script then loads the form and further resources from HubSpot domains.
* **When:** only on pages that contain the `[formwake]` shortcode – with lazy loading enabled, only once a form comes close to the visible area of the page.
* **What data is sent:** loading the script transmits the visitor's IP address, browser information and the page URL to HubSpot, as with any external resource. When a visitor submits a form, the entered form data is sent to HubSpot and stored in the site owner's HubSpot account. The plugin itself does not send any data to HubSpot from the server.
* **Meeting schedulers:** the `[formwake_meeting]` shortcode loads HubSpot's meetings embed script from `static.hsappstatic.net` and the scheduler page from `meetings.hubspot.com` / `meetings-{region}.hubspot.com` – only once the scheduler comes close to the visible area. When a visitor books a meeting, the entered data is sent to HubSpot and stored in the site owner's HubSpot account.
* HubSpot terms of service: https://legal.hubspot.com/terms-of-service
* HubSpot privacy policy: https://legal.hubspot.com/privacy-policy

The dataLayer events are only written to the `window.dataLayer` array in the visitor's browser. No data is sent to Google or any other service unless the site owner has installed Google Tag Manager (or a similar tool) separately.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install it via Plugins → Add New.
2. Activate the plugin.
3. Configure it under Settings → FormWake.

== Frequently Asked Questions ==

= Does it work with legacy HubSpot forms? =

No. FormWake supports forms from the updated HubSpot form editor only.

= Where do I find the form ID and region? =

In HubSpot, open the form and click "Get embed code". The code contains `data-form-id`, `data-portal-id` and `data-region`.

= Do multiple forms on one page work? =

Yes. Each form loads on its own when it comes close to the viewport, so a form further down the page costs nothing until the visitor scrolls there. The HubSpot script itself is loaded only once per page.

= Does it work in popups, tabs and accordions? =

Yes. A form inside a hidden element (closed popup, inactive tab, collapsed accordion) loads when it becomes visible. Forms that a theme or page builder inserts later via JavaScript are detected automatically. If a custom script needs it, call `window.formwake.scan( element )` after inserting the form markup.

= Which dataLayer event does a meeting booking send? =

`{ event: "hubspot_meeting_booked", page_path }` (event name configurable under Settings → FormWake). The booking message from HubSpot also contains the visitor's name and email – FormWake only reads the success flag and never forwards personal data. Messages from other origins are ignored.

= Debug mode shows nothing =

Debug output is only printed for logged-in administrators. If you use a page cache that also caches pages for logged-in users, exclude administrators from caching.

== Screenshots ==

1. Settings page: status box, all options in clear sections and a help sidebar with the form and meeting shortcodes to copy.
2. A HubSpot form embedded with the [formwake] shortcode. The HubSpot script only loads when the form comes close to the viewport.
3. Google Tag Manager preview: the hubspot_form_submit event with form_id, instance_id, conversion_id and page_path.
4. A GTM Custom Event trigger on hubspot_form_submit – all you need to fire GA4 or Google Ads conversion tags.

== Changelog ==

= 0.4.0 =
* New: HubSpot meeting schedulers via `[formwake_meeting url="…"]` – lazy-loaded like forms, also in popups and tabs.
* New: dataLayer event `hubspot_meeting_booked` (name configurable) when a visitor books a meeting. Only the event and the page path are sent – never the visitor's name or email.

= 0.3.0 =
* Each form now loads on its own when it comes close to the viewport (previously all forms loaded with the first one).
* Forms in popups, tabs and accordions load when they become visible.
* Forms inserted later via JavaScript are detected automatically; new `window.formwake.scan()` for custom scripts.

= 0.2.0 =
* Settings page redesign: status box, sections as cards, help sidebar with copy-to-clipboard shortcode, GTM and cookie banner tips.
* Admin CSS/JS are loaded on the FormWake settings page only.

= 0.1.0 =
* Initial release: settings page, shortcode, lazy loading, dataLayer events, script attribute filter.
