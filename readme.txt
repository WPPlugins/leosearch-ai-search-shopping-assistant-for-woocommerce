=== CartMuse - Product Search for WooCommerce ===
Contributors: yuss246
Tags: woocommerce, product search, live search, search
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight live product search for WooCommerce. No account, licence key or AI connection required.

== Description ==

CartMuse Free adds live keyword search to your WooCommerce store.

* Search published products by name, content or exact SKU.
* Show product images, titles and WooCommerce-formatted prices.
* Keep results compact and responsive, with a configurable limit of 1-8 products.
* Add the CartMuse Product Search block or use [cartmuse].
* Optionally replace the theme's standard search form.
* Customize the placeholder, accent color, height, font size and theme-search width.
* Use keyboard controls and reduced-motion preferences.

CartMuse Free works locally with your WooCommerce catalogue. It does not require an account, subscription, licence key, separate index or AI provider. WooCommerce is required.

CartMuse Pro is distributed separately by Iconotick and offers AI search, a shopping assistant and business learning. No premium functionality or licence verification code is bundled in this free plugin. The optional Pro link opens the Iconotick store; it does not install or download code.

== Important update from earlier versions ==

Version 1.2.0 replaces the earlier all-in-one free edition with a basic product-search-only edition. AI providers, chat, learning, analytics, merchandising, external app APIs and their configuration screens are not included in this release. Existing [leosearch] shortcodes and the leosearch/search block continue to render product search.

Legacy options and custom tables are retained without being used for AI or analytics. Old scheduled jobs are stopped. API keys are not transmitted or copied into free-edition settings. Upgrading does not silently install Pro or migrate a store to a paid subscription. Back up your site and review this change before updating. Purge full-page/CDN caches after installing the update so the old chat widget is removed.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate CartMuse.
3. Open CartMuse in the WordPress menu.
4. Add the CartMuse Product Search block or [cartmuse] to a page.
5. Save your preferred appearance settings. Theme search replacement is optional.

If CartMuse Pro is already active, deactivate the free edition. Do not run both editions together.

== Frequently Asked Questions ==

= Is a licence or API key required? =

No. All included free features work without a licence, registration or external service.

= Does this version include AI or the shopping assistant? =

No. This version performs keyword and exact-SKU product search only. AI and assistant functionality are part of the separate Pro edition.

= What happens to existing settings? =

Compatible appearance preferences are used as defaults. Legacy options and tables remain untouched. No customer records, orders, API keys or Pro licences are deleted by this free edition's uninstall script.

= Does it respect catalogue visibility? =

Search excludes drafts, private and password-protected products and products excluded from search. It respects WooCommerce's hide-out-of-stock setting. SKU matches for variations are shown as their parent products to avoid duplicates. Product visibility and multilingual search can also be affected by your store's installed plugins.

= Does it work without JavaScript? =

The search form submits to the store's standard WooCommerce product-search results page when JavaScript is unavailable.

== Privacy ==

No analytics, customer profiling, cookies, remote fonts, external requests or automatic storefront credits are added. Queries are sent to your own site's search endpoint. A short-lived, salted identifier derived from the request IP is used locally for search-rate limiting; raw IP addresses and search histories are not stored by this plugin. These identifiers expire after one minute. WordPress, WooCommerce and your server may maintain their own logs.

== Changelog ==

= 1.2.0 =
* Replace the earlier all-in-one free edition with a lightweight product-search-only edition.
* Add responsive keyword and exact-SKU search with configurable appearance and result limits.
* Preserve legacy shortcodes, block name, settings and stored data.
* Remove AI, chat, analytics, licensing and premium code from the free distribution.

== Upgrade Notice ==

= 1.2.0 =
The free edition now provides basic product search only. AI, chat and analytics are no longer included. Existing data is retained. Back up your site and review this change before updating.
