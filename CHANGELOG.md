# Changelog

Every version of the IRIOS Media module for PrestaShop. Each one says whether anything has to be done when updating;
when nothing is said, uploading the new zip is enough.

## 1.0.0 - 2026-12-18

First version of the module.

### Added

- Shopper events (page, category, search, product with its combinations, cart and checkout), sent to IRIOS Media only
  with the shopper's consent, and never from pages of sensitive categories.
- Consent from Google Consent Mode v2 (the default: works with the cookie modules that set it), from an external
  consent platform (`window.IriosPrestaShop.setConsent(true | false)`) or always granted. Withdrawing consent erases
  the shopper in IRIOS Media. With Google Consent Mode v2, a page stores the shopper's answer only when the banner
  gives a new one, and follows the answer another tab of the same browser stored, so two open tabs with different
  answers never undo each other.
- A registered customer who had said yes and then buys without consent, for example from another browser where they
  never accepted the cookies, withdraws it: the module records a withdrawal of that customer, so IRIOS Media erases
  them.
- Sponsored Products in the search results, with the theme's own product card, and in the search bar's dropdown.
- Display (image and video) in the automatic positions of categories and product pages, and placed by hand with
  `{widget name='iriosmedia' tag='…'}` or `<div data-irios-display="…"></div>`.
- Push notifications, with the service worker served at `/irios-sw`.
- "About this ad" on every ad, in English, Spanish, French, Italian, German and Portuguese.
- Sensitive categories and the option to treat every search as sensitive.
- The sync API for the IRIOS Media sync service, as a resource of PrestaShop's Webservice: catalog, categories, paid
  orders, customers who consented and consent withdrawals, with the email and phone hashed in the store.
- Stock notices to the IRIOS Media sync service when an order is placed.
- New version notice on the Configure page.
- Works with PrestaShop 8.1 and later and 9, with the Classic and Hummingbird themes.
