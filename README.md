# IRIOS Media for PrestaShop

This is a PrestaShop module that connects a PrestaShop store with IRIOS Media, a retail media network. A retail media
network lets brands advertise inside a retailer's online store. With this module, your store can:

- send shopper events (what shoppers view, search and add to the cart) to IRIOS Media, only with their consent;
- show Sponsored Products, which are ads that look like normal products in the search results and the search bar;
- show display ads, with an image or a video;
- offer push notifications from brands.

It works with PrestaShop 8.1 and later and PrestaShop 9, with the Classic and Hummingbird themes and the themes based
on them. The module is covered by unit tests ([Tests](#tests)). What each version brings is in the
[CHANGELOG](CHANGELOG.md).

## Setup checklist

This is the whole setup, in order. Each step links to the section that explains it in detail.

1. **Get your values from IRIOS Media.** For each IRIOS Media store, you need the IRIOS Media domain, the Store ID,
   and the ad unit ID and auth of every ad unit (Sponsored Products, Display, push). An *ad unit* is a space for ads
   that IRIOS Media creates for you; its ID and auth tell the module which ads to ask for.
2. **Install** the module ([Installation](#installation)).
3. **Fill in General** in Modules → Module Manager → IRIOS Media → Configure: Enable IRIOS Media, IRIOS Media domain,
   Store ID and Consent ([Configuration reference](#configuration-reference)). With several shops (multistore), set
   them for each shop.
4. **Set up consent** ([Consent](#consent)): check that your cookie module sets Google Consent Mode v2, or make your
   consent platform call `window.IriosPrestaShop.setConsent()`.
5. **Mark your sensitive categories**, if the store sells health products, in General → Privacy
   ([Sensitive categories](#sensitive-categories)).
6. **Turn on Sponsored Products, Display and Push Notifications** on the same page: enable the ones you want and fill
   in their ad units.
7. **Check push notifications.** Open `https://<store>/irios-sw` and check that it answers JavaScript with no
   redirect. Then give IRIOS Media that path, `/irios-sw`, with the leading slash
   ([Push notifications](#push-notifications)).
8. **Give the sync service access.** Turn on the Webservice, create a key for IRIOS Media and send it to them
   ([Purchases and customers](#purchases-and-customers-irios-media-sync-service)).
9. **Clear the cache** (Advanced Parameters → Performance → Clear cache, and your CDN or cache module if you have one),
   then check the storefront ([Verification and troubleshooting](#verification-and-troubleshooting)).

## Installation

You need:

- PrestaShop 8.1 or later, or PrestaShop 9;
- PHP 7.2.5 or later (PHP 8 or later recommended: on PHP 7 a phone number is matched only when it is written in
  international format, see [Events](#events));
- friendly URLs on (Shop Parameters → Traffic & SEO → Friendly URL), as they are by default: the push service worker
  is served at `/irios-sw`;
- HTTPS, for push notifications.

Steps:

1. Download `iriosmedia-<version>.zip` from the [releases](https://github.com/IRIOSMedia/iriosmedia-prestashop/releases)
   of this repository. Use the zip of the release, not GitHub's "Source code" zip: only the release zip has the
   folder layout PrestaShop expects and the libraries the module needs.
2. In the back office, go to Modules → Module Manager → **Upload a module** and drop the zip.
3. With several shops (multistore), choose **All shops** at the top of the back office before uploading, so the module
   is enabled in every shop; or, afterwards, enable it in each shop from Module Manager.
4. Click **Configure** and fill in the settings ([Configuration reference](#configuration-reference)).

Installing creates the module's own tables (`ps_iriosmedia_*`, with your table prefix). It does not change any table of
PrestaShop. Uninstalling deletes those tables and the module's settings.

### Compatibility

| | Tested |
|---|---|
| PrestaShop | 8.1, 8.2, 9.0, 9.1, 9.2 |
| Themes | Classic, Hummingbird |
| PHP | 7.2.5 to 8.5 |
| Checkout | PrestaShop's own checkout, with any payment module |

A payment module may create the order from the payment provider's own request (a notification without the shopper's
browser). That works too: the module notes the shopper's consent on their cart while they shop, and the order takes it
from there.

### Themes other than Classic and Hummingbird

The module finds the parts of the page by their CSS selectors. Classic, Hummingbird and the themes based on them need
nothing. A theme that names them differently can change them, without waiting for a new version of the module, with
the hook `actionIriosMediaSelectors` in a module of its own:

```php
public function hookActionIriosMediaSelectors(array $params)
{
    $params['selectors']['sidebar'] = '.my-theme-sidebar';
}
```

| Selector | What it is | Default | Needed for |
|---|---|---|---|
| `grid` | The product listing of a category or of the search results | `#js-product-list .products` | Sponsored Products in the results, and the category positions of Display |
| `item` | One product of that listing | `.js-product-miniature, .product-miniature` | The same |
| `listingControls` | What goes below the listing (pagination) | `.pagination, .products__pagination, #js-product-list-bottom, .up` | Category: bottom |
| `sidebar` | The left column of a category page | `#left-column` | Category: sidebar |
| `productTabs` | The description of a product page | `.product-page .tabs, #product .tabs, #product_accordion, .product__accordion` | Product: description |
| `related` | The related products of a product page | `.product-accessories, .featured-products, .product-accessories__list` | Product: related |

If you place every Display placement by hand ([Display](#display-image-and-video)), you only need `grid` and `item`,
and only for Sponsored Products.

## Configuration reference

All settings are in Modules → Module Manager → IRIOS Media → **Configure**, in one page with four groups: General
(with Privacy), Sponsored Products, Display (Image and Video) and Push Notifications. The page is in English, whatever
the language of your back office; what shoppers read (the "Sponsored" label and "About this ad") is shown in the
language of each page.

When you save, every value is checked. If something is wrong, **nothing is saved** and the page says what to fix. A
group cannot be enabled without what it needs (for example, Enable Sponsored Products without any position).

With several shops, the settings follow the shop selected at the top of the back office: each shop is a store of its
own in IRIOS Media, with its own Store ID.

| Group | Setting | What it does | Default |
|---|---|---|---|
| General | Version | The installed version (read only) | |
| | Enable IRIOS Media | Sends the shopper events to IRIOS Media (only with consent) and shows its ads. Without it, or without the IRIOS Media domain and the Store ID, the store stays exactly as without the module | No |
| | IRIOS Media domain | The domain IRIOS Media gives you, without `https://` or a path, for example `example.iriosmedia.online` | |
| | Store ID | The number of the store in IRIOS Media | |
| | Consent | Where the shopper's consent comes from ([Consent](#consent)) | Google Consent Mode v2 |
| | Tell me about new versions | Shows a notice on this page when there is a newer release ([Version and updates](#version-and-updates)) | Yes |
| Privacy | Sensitive categories | Categories whose pages and purchases are never tied to a person ([Sensitive categories](#sensitive-categories)) | None |
| | Treat all searches as sensitive | No search events, and the ads of searches without identifiers | No |
| Sponsored Products | Enable Sponsored Products | Product ads in the search results and the search bar | No |
| | Search results positions | Rows of Position (1–50), Ad unit ID and Auth | |
| | Sponsored label | The label of the sponsored cards. Empty: "Sponsored" in the language of the page | Empty |
| Display (Image and Video) | Enable Display | Image and video ads | No |
| | Placements | Rows of Tag, Format, Device, Ad unit ID, Auth and Position | |
| | Grid: after product | For "Category: in grid": the placement goes after this product of the listing | 6 |
| Push Notifications | Enable Push Notifications | Asks shoppers to subscribe to brand notifications | No |
| | Ad unit ID, Ad unit auth | The push ad unit | |
| | When to ask for permission | After a purchase, or after a number of pages of the visit | After a purchase |
| | Number of pages | With "After a number of pages" | 2 |
| | Ask again after (days) | After a "no", how long until the shopper is invited again (0: every visit) | 30 |

## Consent

IRIOS Media identifies shoppers to measure and personalise ads only when they consent. **Without consent**, there are
still ads, but they are contextual: no IRIOS Media cookies, no identifiers and no events. **With consent**, the IRIOS
Media tracker loads on that same page, the events are sent and the ads are asked for with the shopper's identifiers.

PrestaShop has no cookie notice of its own: each store uses a cookie module. Choose in **Consent** how the module hears
the shopper's answer:

| Option | When to use it |
|---|---|
| **Google Consent Mode v2 (recommended)** | Your cookie module sets Google Consent Mode v2. Most of them do (iubenda, Cookiebot, Axeptio, idnovate's and others), because Google requires it for its own ads. Nothing else to do |
| **External consent platform** | Your consent platform does not set Google Consent Mode, or you want to decide yourself. It must call `window.IriosPrestaShop.setConsent(true)` when the shopper accepts advertising cookies and `setConsent(false)` when they refuse or withdraw them |
| **Always (consent handled elsewhere)** | Consent is collected and applied somewhere else, for example before the shopper can reach the store |

**Google Consent Mode v2.** The module reads the consent commands your cookie module adds to `dataLayer`. The shopper
consents when `ad_storage` is `granted` and neither `ad_user_data` nor `ad_personalization` is `denied` (a module that
does not set these two is judged by `ad_storage` alone). Until the shopper answers there is no consent. Only the
shopper's answer (a consent `update`) can withdraw consent; a default of `denied`, which many modules set again on every
page before they apply the answer they kept, is not a withdrawal. A store outside the EU whose default is `granted`
counts as consent.

**External consent platform.** For example, with OneTrust, when its consent changes:

```html
<script>
  function OptanonWrapper() {
    var ads = (window.OnetrustActiveGroups || '').indexOf('C0004') !== -1;
    window.IriosPrestaShop.setConsent(ads);
  }
</script>
```

The call works even before the module's script has loaded: the page keeps it and applies it as soon as the script
runs.

In both cases the answer is kept in the cookie `irios_consent` (`1` or `0`), which the store also reads: for the
visitor's identifiers, for the order and for the customer's latest answer.

### Consent withdrawn

When a shopper withdraws consent, the module stops the tracker, deletes the IRIOS Media cookies and the push
subscription of that browser, and tells the store, which records the withdrawal. The sync service then asks IRIOS
Media to erase that browser and, if the shopper was logged in, that customer. A logged-in customer's latest answer
becomes "no", so they are not sent to IRIOS Media anymore. The store keeps withdrawals for 90 days only: they are a
mailbox for the sync service, not an archive.

A registered customer who had said yes and then buys without consent, for example from another browser where they
never accepted the cookies, withdraws it too: the order is sent without identifiers and the store records a withdrawal
of that customer, so that IRIOS Media erases them.

## Page type

Every ad request says what kind of page it comes from. The module sets it from the page:

| Page | Page type |
|---|---|
| Home page | `HOMEPAGE` |
| Search results | `SEARCH`, with the search |
| Search bar dropdown | `SEARCH_BAR`, with what was typed |
| Category | `CATEGORY`, with its path (for example Clothes > Men) |
| Product page | `PRODUCT_DETAIL`, with the path of its deepest category |
| Brand, supplier, best sellers, new products, prices drop | `MERCHANDISING` |
| Cart and checkout | `CHECKOUT` |
| Order confirmation | `CONFIRMATION` |

Other pages (CMS pages, the contact page…) have no page type, and no ads are asked for there unless a placement placed
by hand says its page type ([Display](#display-image-and-video)).

The language of the ads is the language of the page. In a store with several languages, the ads of each page are
asked for in its language.

## Events

With consent, and not on sensitive pages, the module sends these events to IRIOS Media:

| Event | When |
|---|---|
| `page-view` | Every page |
| `category-view` | A category page, with its path |
| `search` | A search results page, with the search |
| `product-view` | A product page, with the combination shown, and again for each combination the shopper chooses |
| `add-to-cart`, `remove-from-cart` | Adding, removing or changing a quantity, with the difference |
| `cart-view` | The cart page, with its lines |
| `checkout-step` | The checkout |

The product of an event is the one sent to the IRIOS Media catalog: `12` for a product without combinations, `12-34`
for its combination 34. Prices are as the shopper sees them.

The cart events are worked out by the store, around PrestaShop's own cart update, so they are right whatever theme or
module changes the cart. They wait in the module's own table until the shopper's browser picks them up (at most an
hour and 20 events per cart).

For a logged-in customer, the events and ads carry their identifiers: their customer ID, the SHA-256 of their email
(trimmed and lowercased) and the SHA-256 of their phone in international format (E.164). The phone is the mobile
phone, or else the phone, of the invoice address of their latest order or, without orders, of their first address,
with that address's country. A phone that cannot be converted with certainty is not sent, because hashed wrong it would
be someone else's. Converting a phone needs PHP 8; on PHP 7 only phones already written in international format
(`+34 600…`) are sent.

## Sensitive categories

What a shopper looks at or buys in a health category can reveal their health. The GDPR treats that as a special
category of data (art. 9), and the Digital Services Act does not allow ads based on profiles built with it (art.
26.3). Mark those categories in General → Privacy → **Sensitive categories**:

- on the pages of those categories and their products, no events are sent and the ads are asked for without
  identifiers;
- the cart events leave out their products;
- orders with any of their products are never sent to IRIOS Media.

Marking a category covers all its subcategories, also the ones created later. A product is sensitive if any of its
categories is. If you also turn on **Treat all searches as sensitive**, no search events are sent and the ads of the
search results and the search bar go without identifiers.

The categories are shown as a folded tree: open it with **Show categories**, find a category with the filter, and check
it. Its subcategories show as "included". A marked category that you later delete is removed from the list when you
save.

## Sponsored Products

Sponsored Products are product ads that look like the store's own products. In the search results, each one goes in
its position with the theme's own product card, with today's price and stock, plus a "Sponsored" label and an ⓘ that
opens **About this ad**. The organic result of the same product is hidden, so it is not shown twice. While the ads load,
the results wait at most 1.5 seconds; then they show, with or without ads.

In **Search results positions**, add one row per ad: its position (1 is the first product, counted left to right,
row by row), the ad unit ID and its auth. The same ad unit can take several positions.

The ads stay where they are when the shopper filters or sorts the results (with the Faceted search module) and are
not repeated on the next pages. A search with no results shows the ads above the "no results" notice.

The search bar of Classic and Hummingbird lists products as the shopper types. There, at most one ad is shown, at the
top of the list: the one of the lowest position.

## Display (Image and Video)

Display placements show an image or video ad. Each row of **Placements** is one ad unit of IRIOS Media:

- **Tag:** its name, in lowercase letters, numbers, `-` or `_`. Use the name of its ad unit in IRIOS Media
  (`plp-top`, `plp-top-mobile`…): choosing a position with the tag empty fills it in.
- **Format:** Image or Video, as the ad unit in IRIOS Media.
- **Device:** All, Desktop (from 768 px wide) or Mobile. One spot can have a row per device, for example `plp-top`
  (970×250) for desktop and `plp-top-mobile` (300×250) for phones.
- **Ad unit ID** and **Auth**.
- **Position:** where it goes by itself, or Manual only.

| Position | Where | Ad unit name |
|---|---|---|
| Category: top | Above the products of a category | `plp-top` |
| Category: in grid | Inside the listing, after product N (Grid: after product), the full width | `plp-in-grid` |
| Category: bottom | After the products and the pagination | `plp-bottom` |
| Category: sidebar | At the end of the left column (desktop only) | `plp-sidebar` |
| Product: description | Before the product description | `pdp-main` |
| Product: related | Before the related products | `pdp-secondary` |

A placement with no ad takes no room. A banner wider than its spot is scaled down to fit, never up.

**Placing a placement by hand.** The home page has no automatic position, because every home page is different: place
its placements (`home-main`, `home-secondary` and their `-mobile`) by hand. You can place any placement by hand, in two
ways:

- in a template of your theme, with the module's widget:

  ```smarty
  {widget name='iriosmedia' tag='home-main'}
  {widget name='iriosmedia' tag='home-main-mobile'}
  ```

- in any HTML content (a CMS page, the Custom text block module, a category description…), with an empty element:

  ```html
  <div data-irios-display="home-main"></div>
  <div data-irios-display="home-main-mobile"></div>
  ```

Put both rows of a spot (desktop and mobile) together: each one shows only on its device. On a page without a page
type (a CMS landing page, for example) add the page type the ads are for, or no ads are asked for there:
`page_type='MERCHANDISING'` in the widget, or `data-irios-page-type="MERCHANDISING"` in the element. The page types you
can use there are `HOMEPAGE`, `MERCHANDISING`, `CHECKOUT`, `CONFIRMATION`, `AI_ASSISTANT` and `PROMOTIONS`.

## Push notifications

With consent, the module invites shoppers to receive brand notifications in their browser: after a purchase (on the
order confirmation page) or after a number of pages of the visit, at most once per visit and never on a sensitive
page. If the shopper says no (NO in the invitation, or the browser prompt closed without allowing), they are not
invited again until **Ask again after (days)** have passed; a shopper who leaves without answering is invited again on
the next visit.

The notifications need a *service worker*, a small script the browser keeps for your store. The module serves it at
`https://<store>/irios-sw`: at the root, so that it covers every page. It is `/irios-sw` and not `/irios-sw.js` because
PrestaShop never routes an address that ends in `.js`. Open it in a browser: it must answer JavaScript, with no
redirect. Then send IRIOS Media that path, **`/irios-sw`**, with the leading slash, to set it as your store's service
worker. If your store is in a folder (`https://example.com/shop/`), the path is `/shop/irios-sw`.

Testing tip: a browser that already answered is not asked again. To see the invitation again, clear the site's data
and reset its notification permission.

## Purchases and customers (IRIOS Media sync service)

The *sync service* is a service run by IRIOS Media. It reads your catalog, purchases and customers and sends them to
IRIOS Media. You need this section to give it access.

The module itself does not send purchases or customers. It gives them to the sync service through its own resource of
PrestaShop's Webservice, `iriosmedia`, read only, with the shopper's identifiers **already hashed in the store**: the
SHA-256 of the normalized email and of the phone in E.164, with the same rules as the storefront. So names, emails,
phones, addresses and IP addresses never leave PrestaShop. The same resource gives the catalog, with each product's
public link, image and the price shoppers see in each language, which PrestaShop's own Webservice does not give.

### Create the Webservice key

1. Go to Advanced Parameters → **Webservice** and turn on **Enable PrestaShop's webservice**. Save.
2. Click **Add new webservice key**. Click **Generate** for the key, set Key description to `IRIOS Media`, and leave
   Status on.
3. In Permissions, tick only **View (GET)** of the resource **iriosmedia**. The key needs nothing else: not orders,
   customers or addresses, nor the catalog resources of PrestaShop.
4. With several shops, tick the shops IRIOS Media works with in Shop association.
5. Save.
6. Check it: `curl -u "<key>:" "https://<store>/api/iriosmedia/v1/sync"` should answer JSON with your Store ID. If it
   answers 401, the key or its permission is wrong; if 404, check that friendly URLs are on, or try
   `https://<store>/webservice/dispatcher.php?url=iriosmedia/v1/sync`.

If your server is nginx, PrestaShop's `.htaccess` rules do not apply: make `/api/` go to `webservice/dispatcher.php`
as PrestaShop's documentation for nginx explains.

### What the sync API gives

The API has its own version, the `v1` in the path. A change that could break the sync service will come as a new
version (`v2`), and `v1` keeps working until the sync service no longer uses it.

| Endpoint (`/api/iriosmedia/...`) | Returns |
|---|---|
| `v1/sync` | Where the module sends its [stock notices](#stock-notices) and the secret it signs them with, the shop's languages, whether its prices include tax, its currency and time zone, and the module's version |
| `v1/categories` | The category tree below Home, with names in every language |
| `v1/products?updated_since=&cursor=&limit=` | The catalog: each product with its combinations, price, stock, brand (the PrestaShop brand), deepest category, attributes, and its name, description, link and image in every language |
| `v1/orders?updated_since=&cursor=&limit=` | Paid orders (PrestaShop's "valid" orders: payment accepted and after): amounts, payment and shipping method, lines. Only with consent: the hashed identifiers, the IRIOS browser ID and the invoice country, region and postcode. Never an order with a product of a sensitive category |
| `v1/orders/{id}` | One paid order (not found if it has a sensitive product) |
| `v1/customers?updated_since=&cursor=&limit=` | Registered customers whose latest answer about consent is yes, with or without orders: customer ID, hashed identifiers, country, region and postcode |
| `v1/revocations?updated_since=&cursor=&limit=` | Consent withdrawals, oldest first |

Lists are ordered by update time and paginated with `next_cursor`. Dates are in UTC.

A customer's latest answer is the most recent of these: consent given on the storefront while logged in, consent
withdrawn, or the answer at each order. For a customer with none of these yet, the consent of their most recent order
counts. Buying without consent counts as a "no" (after a "yes", it is a withdrawal). A customer does not need to buy anything to be sent: one who
registers and accepts the cookies is sent at the next read of the sync service.

**Amounts of an order.** In the order currency, with two decimals. IRIOS Media wants the amounts without tax and all
the tax apart:

| Field | What it is |
|---|---|
| `total` | What the shopper paid |
| `tax` | All the tax |
| `subtotal_excl_tax`, `subtotal_incl_tax` | The lines before discounts, without shipping |
| `shipping_excl_tax`, `shipping_tax` | Shipping (with gift wrapping), less free shipping vouchers |
| `discount_excl_tax`, `discount_incl_tax` | The vouchers, as a positive amount, without the free shipping part |

So `subtotal_excl_tax - discount_excl_tax + shipping_excl_tax + tax = total`. PrestaShop keeps vouchers per order, not
per line, so each line gets its share in proportion to its amount (`row_discount_excl_tax`,
`price_after_discounts_excl_tax`).

When an order is placed, the module records whether there was consent and, with consent, the IRIOS browser ID. It
keeps both in its own table, `ps_iriosmedia_order`; PrestaShop's tables are not altered.

### Stock notices

**Stock changes from sales reach IRIOS Media within seconds.** When an order is placed, the module tells the sync
service which products it took stock from (only their IDs), so a product that runs out stops being advertised right
away instead of at the next periodic read. There is nothing to configure: the notice goes to
`https://<IRIOS Media domain>/v1/webhooks/prestashop/<Store ID>`, signed with a secret the module generates and the
sync service reads from `v1/sync`. It has a 2-second timeout and never stops an order: if it fails, it is written in
Advanced Parameters → Logs and the periodic read still catches the change. Stock changes made in the back office are
picked up by the periodic read.

### What to send IRIOS Media

Send these through a secure channel:

- the store's URL and, with several shops, the shop of each IRIOS Media store;
- the Webservice key;
- the service worker path (`/irios-sw`, see [Push notifications](#push-notifications)).

If you delete the key or untick its permission, the sync service stops reading the store until you send a new one.

## Verification and troubleshooting

On the storefront, give consent and check these points:

1. The page source has `<script type="application/json" id="irios-config">` and the script
   `modules/iriosmedia/views/js/irios.js`. If they are missing, the module is not enabled, the domain or Store ID is
   empty for that shop, or the page comes from a cache filled before the setup (clear it).
2. In DevTools → Network, you see `…module/iriosmedia/context` (or `?fc=module&module=iriosmedia&controller=context`)
   and requests to the IRIOS Media domain. The first one carries the shopper's consent and identifiers and is never
   cached.
3. `window.IriosPrestaShop` exists in the console.
4. A search with sponsored products shows them with the "Sponsored" label, and the Display placements show their ads.
   A placement with no ad leaves no gap, so an empty campaign looks like no ads.
5. `https://<store>/irios-sw` answers JavaScript with no redirect.

| Symptom | Cause and fix |
|---|---|
| Nothing on the storefront after saving | A cache module, a proxy or a CDN still serves the old pages. Clear it. |
| No events, contextual ads only | There is no consent: the cookie module does not set Google Consent Mode v2 (check `dataLayer` in the console for `consent` commands), or the consent platform does not call `setConsent(true)`. It can also be a sensitive page. |
| Consent not picked up, or the same for every shopper | A cache module or CDN caches the module's `context` address. Exclude it: it is sent as private and never cached. |
| No ads on a page | That page type has no ad units in IRIOS Media, the page has no type (a CMS page without a page type), or no campaign is running. |
| `irios.js` changed or broken by an optimizer | JS combining and deferring of PrestaShop (CCC) handle it. Third-party "defer/minify/inline JS" modules must leave it and the `irios-config` block untouched. |
| `/irios-sw` gives 404 | Friendly URLs are off, or Enable Push Notifications is off. |
| Push prompt never shown | Push is not fully set up, there is no HTTPS, the browser blocked notifications, the page is sensitive, or the shopper was already asked. |
| Sync service gets 401 | See [Create the Webservice key](#create-the-webservice-key). |

## Version and updates

The installed version is shown at the top of the Configure page. With **Tell me about new versions** on, the page asks
GitHub for the latest release of this module (from your browser, at most twice a day, sending nothing about the store)
and shows a notice with a link to its notes when there is a newer one.

To update, upload the zip of the new release in Modules → Module Manager → Upload a module: PrestaShop replaces the
module and keeps its settings and tables. Each version of the [CHANGELOG](CHANGELOG.md) says if anything else is
needed.

## Development

### Local store (Docker)

`docker-compose.yml` runs a PrestaShop store with its sample data and this repository's module mounted in
`modules/iriosmedia`:

```bash
cp .env.example .env   # then set the passwords
docker compose up -d   # the first start installs PrestaShop (a few minutes)
docker compose exec -u www-data prestashop php bin/console prestashop:module install iriosmedia
```

The store is at http://localhost:8090 and its back office at http://localhost:8090/admin-dev. To try PrestaShop 8,
start it with `PS_IMAGE=prestashop/prestashop:8.2.9-7.4-apache` after `docker compose down -v`. Run PrestaShop's console
as `www-data`: run as root, it leaves the cache unwritable for the web server.

The module needs libphonenumber in `iriosmedia/vendor` (the release zip has it): copy it there from the root
`vendor` after `composer install`, or run `bin/package.sh` and take it from the zip.

### Storefront JS

The storefront JS is written as modules in `js/src` and built into `iriosmedia/views/js/irios.js` (`npm run
build:js`), a single ES5 script with no dependencies. The built file is committed, so the zip serves what the tests
ran against.

### Package and release

`bin/package.sh <version>` builds `dist/iriosmedia-<version>.zip`. A tag `x.y.z` (without `v`) publishes the release
with that zip and the CHANGELOG section of that version as its notes; without a section, there is no release.

### Tests

```bash
npm ci && npm test                         # storefront and back office JS (vitest + jsdom), and lint
composer install && vendor/bin/phpunit     # the module's PHP
```

The JS tests run the built `irios.js` on pages with the markup of Classic and Hummingbird.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
