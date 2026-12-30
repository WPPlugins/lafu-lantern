=== LAFU Lantern – Dropshipping for AliExpress ===
Contributors: elsama101
Tags: dropshipping, aliexpress, woocommerce, order tracking, import
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find AliExpress products, import them with your prices, keep price and stock in sync, order with one click and give customers live tracking.

== Description ==

LAFU Lantern connects your WooCommerce shop to AliExpress through the official AliExpress Dropshipping API. It runs on the LAFU Lantern service, so you set up no AliExpress app and share no daily limit with other shops. Every plan has every feature, the free plan included.

LAFU Lantern is made by LAFU. It is not affiliated with, endorsed by or sponsored by AliExpress or Alibaba Group. AliExpress is a trademark of its owner.

= Find products =

* Search AliExpress by word, or paste a product link to go straight to it.
* Narrow by AliExpress category and sort by best match, most sold or price.
* Browse ready-made AliExpress collections. Local-stock collections (Germany, Spain, France, Poland and more) ship from a warehouse in that country: faster, and no customs inside the EU.
* Every result shows what it costs you and what it will sell for in your shop.

= Import with a preview =

* See every variant with stock, your cost and your price before you import.
* Pick the variants to keep, edit the title, choose the category and import as a draft or published.
* Import many products at once from the results.
* Images, options, description, specifications, weight and size come along. Choose how many images, and whether description and specifications are imported. Description images are copied into your media library, so product pages never load anything from AliExpress. Weight and size are saved in your shop's WooCommerce units.
* Unbranded mains chargers and adapters are skipped (EU product safety). Branded devices are fine. You can turn this off.

= Prices you control =

* Price rules by cost: multiply, add a margin or set a fixed price per cost range, plus a default rule.
* The cost can include the cheapest AliExpress shipping and the EU customs duty on items from outside the EU (3 € per item from 1 July 2026).
* Round up to .90 / .95 / .99 or whole amounts, with an optional compare-at price. Works in your shop's currency.

= Always in sync =

* Price and stock are checked on a schedule (every 1 to 24 hours). A product AliExpress no longer sells goes out of stock; nothing is deleted.
* Pause sync per product, or lock a product's price.
* A run never spends more than half of the day's remaining requests, so searching and ordering always have room.

= Orders =

* Every paid order with AliExpress items shows up under **Lantern → Orders**, sorted by what it needs next: to order, pay on AliExpress, being prepared, shipped, delivered.
* Order one order from the order screen, many from the WooCommerce orders list (bulk action), or turn on automatic ordering when an order is paid.
* The shipping method is picked by your rule: cheapest with tracking, cheapest, fastest, or the one saved on the product. You can always change it per item.
* Add your own note to the seller, for example "no invoice in the parcel".
* Every address is checked before it goes to AliExpress: missing fields, Latin letters only, phone format and the customer tax ID where AliExpress needs it (Brazil, Chile).
* You pay the AliExpress order in your own AliExpress account. LAFU Lantern links you there and shows how long AliExpress keeps the order open.

= Tracking for your customers =

* LAFU Lantern checks your AliExpress orders every hour. When a parcel gets its tracking number, the order gets a note.
* Customers see their parcel, its tracking number, the courier in their country, the estimated delivery and every tracking event on the order page in My Account.
* An "on its way" email goes out with the tracking link (a normal WooCommerce email you can edit), and tracking numbers appear in later order emails.
* A tracking page for guests: put `[lafu_lantern_tracking]` on any page. Customers enter their order number and email.
* Optionally mark orders Completed when every parcel is sent, or when every parcel is delivered.
* Tracking links open Cainiao, 17TRACK or Parcels, your choice.

= Chrome extension =

* LAFU Lantern for AliExpress shows your own price on AliExpress product cards, marks products already in your shop and imports from the page you are on, with the same preview. It never scrolls the page for you.
* Connect it with a code from Settings > Connection. The shop keeps only a hash of the key; create a new code any time.

= Storefront =

* Optionally show the delivery time on product pages, for example "Delivery in 7–12 days".

= Move from another plugin =

* **AliNext (Ali2Woo):** products, variations, AliExpress variant ids, ordered items with their tracking numbers, price rules and your AliExpress connection move over. Start with a dry run. The old plugin's data is never changed or deleted, so you can go back. Lantern never deactivates it: you do that on the Plugins screen when you are ready.
* **AliDropship:** products move with their AliExpress id and store; variants are matched on the first sync.

= Plans =

Every plan has every feature. Plans differ only in requests a day and shops.

* Free: 1 shop, 300 requests a day (about 50 products with hourly sync).
* Starter: 1 shop, 2,000 requests a day (about 300 products), 29 € a year.
* Growth: 1 shop, 8,000 requests a day (about 1,500 products), 59 € a year.
* Pro: 3 shops, 30,000 requests a day (about 5,000 products), 99 € a year.
* Agency: 15 shops, 150,000 requests a day, any catalogue size, 199 € a year.

== Installation ==

1. Install and activate the plugin. WooCommerce is required.
2. Open **Lantern**. The home screen walks you through the setup.
3. Add your licence key (a free key takes a minute at lanetti.fi).
4. Press **Connect AliExpress** and sign in with the AliExpress account you use for dropshipping.
5. Set your prices under **Settings → Pricing**, then search under **Find products**.

Coming from AliNext or AliDropship? Open **Settings → Move from another plugin** and run the dry run first.

== Frequently Asked Questions ==

= Does LAFU Lantern place orders by itself? =

Only when you turn on automatic ordering under **Settings → Orders**. Otherwise orders go to AliExpress when you press **Order on AliExpress**.

= Does it pay AliExpress for me? =

No. You pay each AliExpress order in your own AliExpress account, so no payment details are ever stored in your shop or with us.

= When does the customer get the tracking number? =

As soon as the AliExpress seller ships and AliExpress gives the parcel a number, usually 1 to 5 days after you pay. LAFU Lantern checks every hour.

= What is a request? =

One search, one product check, one shipping-cost check, one order or one tracking check with AliExpress. Imports and syncs reuse recent answers when they can.

= What data leaves my shop? =

Your licence key, your shop address, your AliExpress access token and the data of the call (search word, product id, AliExpress order number, or for orders the customer's name, phone and shipping address). They go to the LAFU Lantern service, which passes them to AliExpress. The service keeps only a daily request count. See External services below for every service, what is sent and when.

== External services ==

LAFU Lantern is a client for the LAFU Lantern service. It needs the service to search, import, sync, order and track, and it needs a key for that service. The free key gives every feature; paid plans only raise the number of requests a day and shops.

= LAFU Lantern service (oma.lanetti.fi) =

Talks to AliExpress for your shop through the official AliExpress Dropshipping API.

* Sent: your service key, your shop address, the plugin version, your AliExpress access token, your shop currency and the data of the call: a search word, a product or category id, an AliExpress order number, or, when you order an item, the customer's name, phone number, shipping address and, where AliExpress requires it, tax id.
* When: when you open the LAFU Lantern screens (your plan and today's requests, kept for 5 minutes), when you search, preview or import (also from the optional browser extension), when you press Connect AliExpress (the address of your Lantern settings page, to come back to), when you order (by hand or with automatic ordering turned on), and on the schedules you set for price and stock sync (every 1 to 24 hours), tracking (hourly) and renewing your AliExpress connection (twice a day). Nothing is sent before you add a key.
* Kept: a daily request count per key. Product and shipping answers are cached for up to 30 minutes in memory. Order and customer data are passed on to AliExpress and not stored by the service.
* Provided by LAFU: [LAFU Lantern terms](https://www.lafu.fi/en/lantern/terms/), [LAFU Lantern privacy policy](https://www.lafu.fi/en/lantern/privacy/).

= LAFU licence service (license.lanetti.fi) =

Checks the service key and keeps track of which shops use it.

* Sent: the key, the plugin's slug and version, your shop's address and host name, and the site number on a multisite network.
* When: when you save a key and when you remove it.
* Provided by LAFU: [LAFU Lantern terms](https://www.lafu.fi/en/lantern/terms/), [LAFU Lantern privacy policy](https://www.lafu.fi/en/lantern/privacy/).

= AliExpress =

The LAFU Lantern service passes your calls to AliExpress. When you press Connect AliExpress, your browser goes to AliExpress to sign in, and AliExpress sends your shop an access token. You pay your AliExpress orders on AliExpress yourself.

* Provided by AliExpress (Alibaba.com Singapore E-Commerce Private Limited): [Terms of use](https://terms.alicdn.com/legal-agreement/terms/suit_bu1_aliexpress/suit_bu1_aliexpress202204182115_66077.html), [API use agreement](https://terms.alicdn.com/legal-agreement/terms/suit_bu1_aliexpress/suit_bu1_aliexpress202201220006_10755.html), [Privacy policy](https://terms.alicdn.com/legal-agreement/terms/suit_bu1_aliexpress/suit_bu1_aliexpress201909171350_82407.html).

= AliExpress image servers (alicdn.com) =

Product pictures come from AliExpress's image servers.

* When: the import screens show product pictures straight from AliExpress in your browser, and on import your shop downloads the pictures you keep into your media library.
* Sent: only the request for the picture (its address), with your browser's or your server's usual request details.
* Provided by AliExpress: [Terms of use](https://terms.alicdn.com/legal-agreement/terms/suit_bu1_aliexpress/suit_bu1_aliexpress202204182115_66077.html), [Privacy policy](https://terms.alicdn.com/legal-agreement/terms/suit_bu1_aliexpress/suit_bu1_aliexpress201909171350_82407.html).

Tracking links on the order page open the tracking site you chose (Cainiao, 17TRACK or Parcels) or the local carrier's site only when you or your customer click them. Nothing is sent to them by the plugin.

== Screenshots ==

1. Home: what needs doing, recent changes and your plan.
2. Find products: search, collections and your price on every result.
3. Import preview with variants, prices and shipping.
4. Orders by what they need next.
5. Tracking on the customer's order page.

== Changelog ==

= 1.7.5 =
* Large shops: the Attributes screen reads your products in the background instead of in the page, and the attribute and pricing previews, Apply to all and the AliNext and AliDropship moves now work through products a page at a time.
* The terms and privacy policy now live at lafu.fi.

= 1.7.4 =
* New plans: Free now has 300 requests a day, and a Growth plan sits between Starter and Pro. Each plan says about how many products it keeps in sync. Existing keys keep their plan.

= 1.7.3 =
* Privacy: description images are copied into the media library; images that cannot be copied, tracking pixels and other remote media are removed, so product pages load nothing from AliExpress.
* Moving from AliNext or AliDropship no longer deactivates the old plugin; you deactivate it on the Plugins screen.
* Fix: weight and size are converted to the shop's WooCommerce weight and dimension units.

= 1.7.2 =
* Security: every form field, list and request header is sanitized where it is read.

= 1.7.1 =
* Fix: deactivating the plugin no longer stops with an error.
* Fix: the home screen and Connection settings said the free plan has 500 requests a day; it has 50.
* Fix: the shipping fee in the product's Lantern tab showed as code.
* Safer: Connect AliExpress only follows a sign-in address on aliexpress.com, and coming back from AliExpress is checked with a one-time WordPress code.
* Safer: the guest tracking form always checks its form code, and settings forms read only their own fields.
* The connection notice can be closed.
* The readme lists every outside service the plugin uses: what is sent, when, and the terms and privacy links.
* Uninstall also removes the settings, background jobs and temporary data of Import all, Apply to all products, the attribute map and the shipped email.

= 1.7.0 =
* New Attributes settings: map each AliExpress attribute name (Color, Colour, Main Color…) to one of your own WooCommerce attributes, pick the matching value for each AliExpress value with a type-to-find picker, or leave an attribute out. New imports use the map, so customers can filter by it.
* Apply the map to products already in your shop: count first, then change them in the background with progress shown. Variants keep their AliExpress link, so sync and orders work as before, and running it again changes nothing more.
* Lantern remembers the attribute names and values it sees on import, so the list fills itself.

= 1.6.9 =
* Automatic orders no longer give up when AliExpress says a product was asked about too often (DELIVERY_RATE_LIMIT_FOR_SINGLE_PRODUCT). The order tries again after 10 minutes, 30 minutes and 2 hours, then stops and tells you. Every retry checks the shipping first: if the usual method is gone or shipping costs more than before, it stops and tells you instead of ordering.

= 1.6.8 =
* Faster "Import all": while the import page is open it imports without pausing between rounds, instead of waiting for the site's timed jobs (which some hosts run only every few minutes). With the page closed it carries on as before.

= 1.6.7 =
* No duplicates: importing a product that is already in the shop skips it, also when it is in the bin or came from AliNext or AliDropship and was not moved yet.
* New Import settings: update price and stock of products already in the shop, and import products from the bin again.

= 1.6.6 =
* Get a free key opens the new Free plan: 50 AliExpress requests a day, every feature.

= 1.6.5 =
* Fixes an error on the Pricing page and in the preview in 1.6.4.

= 1.6.4 =
* Pricing: Apply to all products. Preview what your pricing would change first (prices up and down, median change, margin now and after on what AliExpress really charges you, any variant sold at a loss, the biggest changes), then save and apply it to every product at once in the background, with progress and a stop button. Locked prices never change.
* The price-jump limit now looks at your selling price, so a big change from new shipping, VAT or a pricing rule is held for your review too, not only a jump in the AliExpress cost. Sync now on the product, or Apply to all products, takes a held price.
* Order screen: after Order on AliExpress the button turns into Pay on AliExpress, one per AliExpress order, opening that order itself.

= 1.6.3 =
* Shipping in the price is automatic: sync checks each product's real AliExpress shipping once a week, with the same method your orders use (cheapest tracked by default, or the one picked in the product's Lantern tab). Products moved from another plugin get theirs on the next sync; the fixed fee is only a fallback.

= 1.6.1 =
* Tracking events stay in one language when China or a Chinese city is taken out (AliExpress writes them in English).

= 1.6.0 =
* Import all: every product of a search, a collection or a store, imported in the background at a safe pace. Preview first (found, already in the shop, API calls, calls left today), then confirm. Pause, resume or stop; it waits when AliExpress is busy and continues the next day when the plan's calls run out. One import at a time; the next one waits its turn.
* New Stores tab: pick one of your stores by name or paste a store ID or link, then import its products. The browser extension 1.1 adds "Import this store" on AliExpress store pages and opens the tab with every product filled in.
* Tracking: links open the local carrier when Lantern knows it (Posti, Matkahuolto, PostNord, Bring, DHL, UPS, GLS, DPD), else the site you chose (17TRACK by default). Customers no longer see AliExpress, Cainiao, China or Chinese cities in carrier names and tracking events. The order box keeps an "AliExpress view" link for you.
* Works with WooCommerce Shipment Tracking and Advanced Shipment Tracking: a switch decides whether Lantern adds its tracking numbers there.
* Pricing: cost can include the VAT AliExpress charges and a default shipping fee for products whose shipping is not known yet. Shops that set up pricing earlier keep their prices until they turn VAT on. Margin in the product tab is after your own VAT.
* The mains-charger import filter is off for new shops.

= 1.5.7 =
* Orders: new "Use my phone on every AliExpress order" switch. Carrier texts (pickup code, customs) then come to the shop instead of the customer. Off by default; the shop phone is still used when a customer gave none.

= 1.5.6 =
* Works with WooCommerce Shipment Tracking: every AliExpress tracking number is added to the order's Shipment Tracking list too (a second parcel is appended to the first). Customers see Lantern's tracking once; Shipment Tracking's own block shows only for numbers added by hand.
* Shipped email for a later parcel says more of the order is on its way and lists every parcel so far.

= 1.5.5 =
* Orders: a second AliExpress order for the same shop order (an item left out earlier) is now really placed. Each AliExpress order gets its own reference (1234, 1234-2); before, AliExpress handed back the first order.
* Tracking stays with the right order line after a supplier change.

= 1.5.4 =
* Lantern tab: switches and labels line up (WooCommerce panel styles no longer push them aside).
* Change supplier syncs stock and prices from the new seller right away.

= 1.5.3 =
* Product edit screen: new Lantern tab with the AliExpress product and seller links, last sync and Sync now, per-product switches (sync, keep my prices, keep my stock), shipping options, and every variant with price, cost, margin, stock and price lock.
* Change supplier: link a product to another AliExpress product. Every variant is matched first or nothing changes; open orders get a note and order from the new seller.

= 1.5.2 =
* Settings: every field, menu and choice the same height, with even spacing and labels above.

= 1.5.1 =
* Order window: compact, one row per item with stock and shipping side by side, address on one line.
* After ordering, a Pay on AliExpress button opens the new AliExpress order.
* The order window in every language.

= 1.5.0 =
* Order now opens an order window: the customer address, every item with its AliExpress stock and a shipping choice (your setting picked by default), and what cannot be ordered says why.
* Order only the items that can be ordered; the rest stay in To order.
* AliExpress codes like DELIVERY_NOT_AVAILABLE_TO_YOUR_ADDRESS are shown in plain words.

= 1.4.2 =
* Import preview: the variant table keeps its size when the specifications are open; buttons stay at the bottom.

= 1.4.1 =
* Fix: the import preview did not open when every change-log row belonged to a deleted product.

= 1.4.0 =
* Import preview fits the screen, no page scrolling.
* Edit before importing: pick the main image and drop images, rename variants, set your own price per variant (locked against sync), edit or remove specifications.
* One button: Import as draft, or Import and publish with a confirmation.
* Clear warning when the seller does not deliver to your country; variants shipping from outside the EU and China are left out for EU shops.

= 1.3.1 =
* Background sync paces its requests (about one a second) and stops after three failures in a row, to try again next run.

= 1.3.0 =
* Sync stock and Sync prices are now two separate switches.
* Price guard: when the AliExpress cost jumps more than 30% (you choose), the price is kept and shown in the change log. Sync now on the product takes the new price.

= 1.2.7 =
* The WP-Cron note only shows when Lantern jobs are really late, not on shops that run a real cron job.

= 1.2.6 =
* Fix: no script errors on the Lantern screens when another plugin loads WooCommerce admin scripts there.

= 1.2.5 =
* Fix: the Lantern home screen, order list and tracking no longer stop on shops that have refunds.

= 1.2.4 =
* Moving from AliNext: simple products keep their AliExpress variant id, also when AliNext kept it on a leftover variation row.

= 1.2.3 =
* Moving from AliNext keeps the right AliExpress order number on every ordered item (AliNext stores it as a list).
* Moving from AliDropship keeps working store links and the store id.

= 1.2.2 =
* The AliExpress connection renews by itself a week before it runs out, and retries twice a day.
* You only see a notice when it cannot renew: one small notice with a Renew connection button, and Later to hide it for a day.

= 1.2.1 =
* New Lantern icon in the admin menu, the plugin header and the plugin list.

= 1.2.0 =
* Chrome extension support: create a connection code under Settings > Connection and use LAFU Lantern for AliExpress to see your price on AliExpress and import from the page you are on.

= 1.1.0 =
* Orders: the address is checked before it goes to AliExpress (missing fields, Latin letters only), accents are removed, the region is sent by name, phone numbers are sent the way AliExpress wants them, and a shop phone can be used when the customer gave none.
* Orders: customer tax ID for Brazil and Chile (required) and Mexico and South Korea (optional), typed in the order box or read from common checkout fields.
* Email to the shop admin a week before the AliExpress connection would run out, or when AliExpress refuses it.
* Home shows what to fix first: HTTPS, permalinks, cron, WooCommerce version.

= 1.0.1 =
* Tracking: a parcel AliExpress reports under two numbers (first mile and the courier in your country) shows once, with the courier's number.
* Admin screens answer in the admin's own language.
* The tracking number label is translated on the customer's order page.

= 1.0.0 =
* New look: Home with setup steps, Find products, Products, Orders and Settings.
* Find: paste a product link, filter by category, browse AliExpress collections with local stock first, grid or list, bulk import.
* Import preview: pick variants, edit the title, choose category and draft or published; import settings for images, description, specifications and variants.
* Orders: Orders view by state, bulk action in the WooCommerce orders list, automatic ordering when paid (off by default), shipping rule, note to the seller, AliExpress column in the orders list, payment link with time left.
* Tracking: hourly check, parcels with courier, estimated delivery and events on the customer's order page, "on its way" email, tracking in order emails, guest tracking page shortcode, optional auto-complete.
* Delivery estimate on product pages (optional).
* Prices and shipping in your shop's currency.
* The unbranded-charger rule can be turned off.

= 0.1.0 =
* First release: search and import as drafts, price rules with shipping and EU duty, scheduled price and stock sync with a change log, AliExpress orders with tracking, Tukes import rule, migration from AliNext and AliDropship.
