# Changelog

All notable changes to the Emporiqa PrestaShop module are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

Entries were reconstructed on 2026-09-02 from the module's own release commits.
Until then this module was the only Emporiqa integration shipping without a
changelog, which left 1.2.5 through 1.2.8 with no recorded rationale even though
the work was real. Upgrade scripts exist for 1.2.0, 1.2.3, 1.2.4, 1.3.0,
1.3.1, 1.3.3, 1.6.0 and 1.6.1 only; the other releases need no data migration.

## [1.6.1] - 2026-12-31

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

Every shop of a multistore install now has its own prices, exchange rates and
minimum quantities (combinations too) in its chat, and what you remove from
one shop stays in the chat of the others. Prices your shop hides from visitors
stay out of the chat, a pack shows the same stock as its product page, a shop
with stock management off sells everything in the chat too, and the chat keeps
to a product's minimum quantity (with several shops, hidden prices, packs or
stock management off, run **Sync All** once after the update).

## [1.6.0] - 2026-12-31

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

The chat now knows every value of a product feature and the Summary of the
product page (run **Sync products** once after the update), and it handles
products with a customer's text or file in the cart. Its cart shows sizes and
colours and your customer group's prices, and a chat sale is also counted when
the payment provider confirms the order.

## [1.5.0] - 2026-12-11

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer. Includes the changes
prepared for 1.4.1, which was never released.

### Added
- An `orders_by_email` action for Emporiqa (`controllers/front/action.php`,
  `?key=orders_by_email`), on the same signed endpoint and replay window
  as `customer_info`, so your team sees a customer's orders next to their
  email in Emporiqa without asking for an order reference. Given an email
  address, it answers the 10 newest orders placed with it in the shops you
  sync, at most two years back (reference, date, status, status in the
  order's language, total paid, currency). These are exactly the orders
  Order status opens with that email: the order's customer email equal to
  it, case aside, never a partial match (`%` and `_` are plain
  characters), guest and account orders alike. A split checkout is one
  order. Never a name, an address, a customer or order ID, or the email
  itself. Limited to 10 calls per email address and 300 per shop in 10
  minutes, counted apart from Order status. Emporiqa calls it only for
  stores whose owner switches order lookups by email address on.
- Every signed answer of the actions endpoint names the module version
  (`X-Emporiqa-Plugin-Version`, as sync requests already did), the
  connection check included, so Emporiqa knows which actions your shop
  answers without waiting for a sync. Unsigned answers do not carry it.

### Changed
- A clearer module description in the Module Manager, and clearer wording
  on the one-click Connect step and the chat page snippet (English,
  French and German).
- README (English and French): the product tour link, your team's inbox
  in the Emporiqa dashboard, and a link to the pricing page in place of
  the listed rates.

### Fixed
- A failed action wrote the error's message to the PrestaShop log, and a
  database error quotes its query, which can hold a shopper's email or
  order reference. The log now keeps only the error's type, code, file and
  line.

No upgrade script; nothing is migrated.

## [1.4.0] - 2026-11-09

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Added
- Settings tab: a new section, Put the chat on your pages (folded, shown
  once the module is connected). It gives three snippets to copy into a CMS
  page or a product description: a question link, a link that opens the
  chat, and a chat page that shows the chat inside the page instead of in
  the corner. PrestaShop's editor keeps them working. A question link
  sends its question with one click once your shop is listed under Site
  lock in Emporiqa (Settings > Security); otherwise it fills the question
  in. The module adds nothing to your storefront by itself.

### Fixed
- The storefront page no longer contains the per-shopper key that lets
  the chat fill a cart, so a page cached by a page-cache module (JPresta
  Page Cache, LiteSpeed, Varnish and the like) holds no cart key from
  this module. Each shopper gets their own key the first time the chat uses their
  cart, with no extra step and no error shown.

No upgrade script; nothing is migrated.

## [1.3.5] - 2026-10-26

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Fixed
- After a sync, the Sync tab no longer says the chat goes live by itself
  once the first product is ready. The chat appears on your shop once you
  press Go live in your Emporiqa dashboard.

### Changed
- The module description calls Emporiqa an AI shop assistant instead of
  an AI salesperson, in English, French and German.

No upgrade script; nothing is migrated.

## [1.3.4] - 2026-10-08

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Security
- Connecting the shop to Emporiqa, and opening or saving the module's
  settings, now needs the module's Configure permission. Before, an
  employee whose profile could only see the Emporiqa menu entry or the
  module list could run the one-click connect and replace your store ID
  and secret. Administrators and profiles that already configure the
  module see no change; anyone else is told permission is denied.
- The answers the module keeps so that Emporiqa can safely retry a call
  (an order's details, a customer's name and orders) are deleted once the
  10-minute retry window is over, also on a shop whose chat goes quiet.
  Before, the last answers could stay in the database until the next chat
  lookup.
- The script that hands the signed-in customer's token to the chat only
  answers the chat's private channel. It no longer falls back to a page-wide
  message that other scripts on the page could read.

### Fixed
- Add to cart from the chat makes the same checks as your shop's own cart:
  a product not sold in the current shop, not visible to the shopper's
  customer group, not available for order, set to Visibility "Nowhere",
  or out of stock (unless it can be ordered out of stock) is not added,
  and a combination must belong to the product in the current shop. The
  quantity already in the cart counts towards the stock.
- Order status refuses a customer ID that is not a plain number,
  as the customer info and customer prices actions already did, instead
  of reading it as another number.

No upgrade script; nothing is migrated.

## [1.3.3] - 2026-10-07

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Added
- A `customer_info` action for Emporiqa (`controllers/front/action.php`,
  `?key=customer_info`), on the same signed endpoint, replay window and
  fail-closed rate limits as `customer_prices` (30 calls per customer and
  600 per shop in 10 minutes). Given a signed-in customer, it answers the
  name and email on their account and their 10 newest orders in the shops
  you sync (reference, date, status, status in the order's language, total
  paid, currency), so the chat can answer "Where is my order?" with the
  latest order without asking for a number, and hand a conversation to
  your team with the shopper's details. A split checkout is one order.
  Never another customer's orders, a guest order placed with the same
  email, an address, a phone or a group. An unknown, disabled, deleted or
  guest customer is `not_found`.
- The `actionEmporiqaCustomerInfo` hook runs after that answer is built, so
  a module can remove fields or add its own under `extra` (README has an
  example). The upgrade creates it.

### Fixed
- Product links are the URL your storefront uses, in every shop and
  language. On PrestaShop 8, whose default product URL carries the
  category (`/en/keyboards/72-…`), the links were sent without it, which
  PrestaShop redirects, so Emporiqa did not recognise the product a
  shopper was looking at. A link also took its product's URL name in the
  language of whoever ran the sync, not in its own language. Run Sync
  products once after updating to correct the links already sent; nothing
  is re-indexed for it.
- On a multistore install, a combination is sent only for the shops that
  sell it, and a combination no synced shop sells is not sent. The
  product's stock in a shop counts only the combinations sold there, and
  in a shop that sells none of them it is the product's own stock.
- A product set to Visibility "Nowhere" is no longer synced and is removed
  from Emporiqa when you save it, as the chat's customer prices already
  treated it. Catalog only and Search only products are still synced.

The upgrade script creates the `actionEmporiqaCustomerInfo` hook; nothing
else is migrated.

## [1.3.2] - 2026-10-06

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Added
- The Order status answer carries the whole order, as the shopper's order
  page shows it, once the order is proven (reference and email, or the
  signed-in customer's own order): the order reference, the customer's
  name, the currency, up to 50 items (name as ordered, reference,
  quantity, unit and line price, combination), the totals (products,
  shipping, gift wrapping as fees, tax, discounts, total paid), the payment method and whether it
  is paid, the carrier and its delivery time, and the delivery and invoice
  addresses. Amounts are in the order's currency, tax included unless the
  customer's group is shown prices tax excluded; the total is always what
  the customer pays. A split checkout counts as one order. No ids and no
  email are sent. No upgrade script: nothing to migrate.
- The `actionEmporiqaOrderStatus` hook runs after all of this is filled, so
  a module can change any of it, and `extra` is the place for fields of
  your own (README has an example).

### Unchanged
- The endpoint, its signing, the request_id replay, the rate limits and the
  proof an order needs. The old order tracking answers exactly as before.

## [1.3.1] - 2026-10-05

For PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### Added
- A `customer_prices` action for Emporiqa (`controllers/front/action.php`,
  `?key=customer_prices`), on the same signed endpoint, replay window and
  fail-closed rate limits as `order_status` (30 calls per customer and 600
  per shop in 10 minutes). Given a signed-in customer and up to 20 product
  or combination ids, it answers what that customer pays, computed by
  PrestaShop as that customer: their groups and group reductions, their own
  specific prices, catalog price rules, volume discounts as the cart charges
  them, tax for the requested country as their group displays prices, each
  entry saying whether its prices include tax. Cart rules and vouchers are
  not part of it. It never touches the customer's cart or session, answers
  prices only (no name, email or group), leaves out what the customer
  cannot see or buy, and answers `not_found` for an unknown, disabled or
  guest customer.

### Changed
- A combination is sent without the description, categories and brand of
  its product, which Emporiqa already takes from the product, and without
  the fields that only describe a product with combinations. Syncing a
  product with many combinations sends less and does less work.

### Fixed
- Prices are sent with exactly the digits PrestaShop computed (17.925, not
  17.925000000000001), also on servers whose PHP settings write more.
- The chat always quotes the price a visitor sees in your shop. A sync started
  while a signed-in customer was browsing could send that customer's group
  discount, personal price or delivery country instead, and a sync from a
  command-line import could fail.
- When the Visitor group shows prices tax excluded, the chat quotes them tax
  excluded too, as your shop displays them.
- A product with combinations quotes its default combination's price, as
  its product page does, not the first combination's.
- On a multistore install, a combination not available in one shop no longer
  shows a price of 0.00 there; the product shows that shop's own price.
- Disabled and deleted currencies are no longer sent, nor a currency a shop
  has no exchange rate for (PrestaShop prices it at 0.00 there).
- Deleting a catalog price rule, or narrowing what it covers, now refreshes
  the products it covered, so the chat stops quoting the rule's discount.
  This works from the Catalog price rules page, in bulk too, and from any
  other place a rule is deleted. A rule covering more than 100 products
  asks for a full sync in the log instead.
- A promotion with start and end dates is refreshed when it starts and when it
  ends. Visits to your shop check for that at most every 15 minutes, and only
  one visit does the work; up to 100 products go out per visit, oldest change
  first, and the next visit continues. A check whose sending fails is
  retried on the next one.
- Volume discount prices keep the precision your cart multiplies by, so the
  price the chat quotes for a quantity matches the cart (50 at 17.925 is
  896.25, not 896.50, or 896.50 when your shop rounds each item), on
  PrestaShop 8 and 9 alike.
- A shop with no web address (for example one left over from a removed shop)
  is no longer synced, so the chat no longer gets product links without a
  domain. Two shops whose names read alike no longer share one channel.
- Adding to the cart from the chat works on pages served by a full-page
  cache module. The cached page holds the cart token of the visitor it was
  rendered for, so the cart refused everyone else ("Security check
  failed"). The refusal now carries the visitor's own token and the chat
  retries once with it (`code: invalid_token`); a refused request still
  changes nothing. Cart requests from the chat run one at a time. The
  upgrade clears the CCC cache, which would otherwise keep serving the
  previous cart script.
- The Sync tab works on shops behind a proxy or CDN that ends HTTPS and
  forwards plain HTTP (Cloudflare, a load balancer). The buttons posted to an
  `http://` address, which the browser blocks on an `https://` page, so every
  sync stopped at "The sync could not start." with no reason. The address
  now follows PrestaShop's own HTTPS detection, which reads
  `X-Forwarded-Proto`.
- A sync where one batch failed and its automatic retry succeeded now
  completes. The failed attempt still counted as a failed batch, so the sync
  ended with "batch(es) failed" although everything had been sent. A batch
  that fails twice still stops the sync from completing, so nothing is
  deleted on Emporiqa.

### Security
- The Webhook URL in the settings must be an https address on Emporiqa's
  host, as one-click connect already required.

## [1.3.0] - 2026-10-05

Tested on PrestaShop 8.1 to 9.2. Needs PHP 8.0 or newer.

### In short
- Order tracking works as in 1.2.8 and stays on. It also works with
  Emporiqa's ready-made rules: the new Order status rule replaces it, and the
  settings page shows each rule as On or Not added.
- On a multistore install you choose which shops show the chat.
- A full-page cache can no longer hand one shopper's identity to another in
  the chat.
- The configuration page is clearer and available in French and German.

### Added
- Tracking numbers from PrestaShop 9.2's improved shipments: order lookups
  read `{prefix}shipment` too (by order, skipping deleted and cancelled
  shipments), alongside the OrderCarrier number, each with its carrier and
  tracking link. Before 9.2 the table does not exist and is not queried.
- Ready-made rules: an `order_status` endpoint for Emporiqa
  (`controllers/front/action.php`, `?key=order_status`), read-only, signed
  both ways with per-purpose HKDF keys, deduped on `request_id` for 10
  minutes. One answer for an unknown order and a wrong email; missing fields
  are rejected before the lookup. A new `actionEmporiqaOrderStatus` hook can
  adjust the answer. The same controller (`?key=verify`) answers the connect
  origin proof and the endpoint challenge.
- Ready-made rules show once Emporiqa says the store has them. `/connect/exchange`
  and the Test connection dry run answer `rules_available` and `live_rules`;
  the module keeps them (`EMPORIQA_RULES_AVAILABLE`, `EMPORIQA_LIVE_RULES`),
  so a connected shop learns it on its next Test connection without
  reconnecting. Then the settings page lists the supported rules, each On or
  Not added with an Open in Emporiqa link, and suggests switching the old order
  tracking off once Order status is on. No reconnect is needed after the
  upgrade: the section shows the module's Order status address with a Copy
  button; Emporiqa usually finds it by itself when the rule is added, and
  otherwise the owner pastes it into the rule, where Emporiqa confirms it
  through the existing `?key=verify` action. Until Emporiqa has said so (a
  shop not connected yet, or not tested since the upgrade), none of it shows
  and order tracking keeps its own visible section.
- The Sync tab shows when products and pages were last fully synced, whether
  that sync completed, and whether automatic updates are getting through.
- Sync webhooks carry the scheme-2 `X-Emporiqa-Webhook-Signature` beside the
  old `X-Webhook-Signature`, plus `X-Emporiqa-Plugin-Version`.
- Connect sends the actions base URL, keeps the PKCE verifier until the
  exchange returns, and shows the text of a 409 (an owner must confirm a move).
- Multistore: a Shops setting (under Shops and languages) chooses which shops
  are synced and show the chat, and shows each shop's Emporiqa channel key.
  Settings stay global (one Emporiqa store, one channel per shop), and the
  page now says so when the back office is in a single-shop or group context.

### Changed
- Requires PHP 8.0 or newer, as the PrestaShop coding standard's trailing
  commas in argument and parameter lists do. 1.2.6 to 1.2.8 already failed to
  load on PHP 7.x for that reason. On PHP 7 the module now loads without a
  fatal error: install refuses with "Emporiqa needs PHP 8.0 or newer", the
  configuration page shows the same message, and an installed copy does
  nothing on the storefront.
- The customer token is no longer written into the page. A logged-in shopper's
  token comes from an uncached endpoint (`/module/emporiqa/token`) when the chat
  opens, and now carries `aud`, so a full-page cache can never hand one
  customer's identity to another. A guest is answered without any request, and
  a page view that never opens the chat makes none either. A signed-in
  shopper's token is reused for at most five minutes, so a tab left open
  never hands the chat an expired one.
- Order tracking stays on by default on new installs and keeps its value on
  upgrade. It moves under Advanced, as deprecated, only where ready-made rules
  are offered. A missing email is still refused before the lookup, with the
  same 400 "Email verification required." as 1.2.8.
- The customer token travels to embed.js on a `MessageChannel` port instead
  of `window.postMessage`, so other scripts on the page no longer see it. A
  request without a port (an older embed.js) is still answered on the window.
  A non-2xx token answer is never reused, and the script loads deferred.
- The cart and token scripts and their config go through PrestaShop's asset
  manager (`registerJavascript`, `Media::addJsDef`) instead of inline tags;
  the header template keeps only the widget script. The `frame-ancestors`
  CSP `<meta>` is gone: browsers ignore that directive in a `<meta>`.
- Settings page wording: shops are listed as "shown in Emporiqa as ..."
  instead of "channel ...", and languages as "English (en-US)" instead of
  PrestaShop's "English (English)". Module buttons keep their case on
  PrestaShop 8, the logo no longer sits under the page subtitle on
  PrestaShop 8, and the header wraps on narrow screens.
- The manual sync pages by product id instead of OFFSET, so a product disabled
  mid-sync can no longer shift the pages, skip a live product, and get that
  product deleted when the session completes.
- The configuration page is reorganised: Shops and Languages have their own
  section next to the connection, the sync toggles are named Auto-sync
  products and Auto-sync pages, Sync All is the main sync button, and every
  help text says where to click next. The welcome card no longer says the tab
  can be closed during the first sync: the sync runs from the open tab.
- The configuration page ships with French and German translations
  (`translations/fr.php`, `translations/de.php`). They also cover the sync
  log, the Test connection results and the one-click connect errors, which
  were English only.
- Test connection shows its sample product and page data under a collapsed
  Technical details toggle instead of in the result.
- The back-office CSS and JS URLs carry the module version and file time, so
  browsers load the new files after an update.

### Fixed
- Install brings every module table up to the current schema
  (`EmporiqaSchema::ensure()`, shared with the 1.3.0 upgrade): a table kept
  from an older version gets its missing columns and indexes, so a leftover
  `emporiqa_connect_nonce` no longer breaks one-click connect with "Unknown
  column `exchanging_at`".
- Uninstall from a single-shop or group context removes the module's
  settings for every shop and group, not only the current one.
- A language unticked under Shops and languages is neither synced nor
  offered: its storefront pages show no chat, as with an unticked shop.
- Saving settings drops language codes that are not active PrestaShop
  languages.
- The chat language is chosen among the languages of the shop being viewed,
  so another shop's language, or a deactivated one, is never offered.
- `order_status` only finds orders placed in the shops chosen under Shops and
  languages, and for a reference shared by a split checkout it reports the newest
  order with every order's tracking.
- A signed-in shopper can look up a guest order they placed by giving its
  email, as they could when signed out.
- `order_status` is rate limited per order number and per email (10 per 10
  minutes) and per shop (300), answered with a signed 429 `rate_limited`
  whose `data.scope` says which limit was hit (`value` or `store`), with a
  `Retry-After` header giving the seconds until the window ends.
- `order_status`, `verify` and legacy order tracking answer while the shop is
  in maintenance mode or geo-blocks the caller's country.
- One-click connect always sends an https actions URL, or says why it can't.
- A shop selection that no longer matches any active shop syncs nothing and
  shows a warning, instead of silently widening to every shop.
- Product, page and order webhooks are sent after the response (PHP-FPM and
  LiteSpeed), and product and page webhooks stop for the rest of the request
  after Emporiqa fails to answer once. `order.completed` is sent after the
  response both at checkout and on a later paid status, goes out before the
  product and page webhooks, is never skipped by that stop, and one Emporiqa
  does not accept is sent again on the order's next paid status.
- PrestaShop's cookie is written before the response is finished early, so a
  login, a new cart or a back-office change made in that request is kept.
- The cart API answers JSON on an error as well as an exception.
- Test connection warns when this server's clock is more than 2 minutes off
  Emporiqa's (Emporiqa refuses signatures more than 5 minutes off), and a sync
  refused for a clock more than 5 minutes off logs that once a day.
- On PHP 7, a 1.3.0 upgrade stops with "Emporiqa 1.3.0 needs PHP 8.0 or
  newer" instead of a bare failure, uninstall still removes the settings and
  tables, and the order status and customer token endpoints answer instead of
  failing to parse.
- Legacy order tracking only finds orders placed in the shops chosen under
  Shops and languages.
- No `curl_close()` calls, deprecated in PHP 8.5 and a no-op since 8.0.
- On PHP 7 the cart API and legacy order tracking answer a JSON 503, and
  one-click connect returns to the settings page (which says PHP 8 is
  needed), instead of a fatal error: their controllers stay PHP 7 parseable
  and load the PHP 8 bodies from `classes/` only on PHP 8.
- One-click connect waits up to 20 seconds for `/connect/exchange` (was 10),
  well past the 4 seconds Emporiqa now gives its origin proof in total, so a
  slow shop no longer keeps its old secret after Emporiqa issued a new one.
- The cart API is POST only and answers `Cache-Control: no-store, private`.
- Legacy order tracking is rate limited like `order_status` (per order
  number, per email and per shop), answering 429 with `Retry-After`.
- The sync AJAX compares its token in constant time and also requires the
  employee's configure permission on the module.
- The storefront no longer loads a `Shop` object per shop on every page view
  to build the channel map; a single-shop install reads no shop list at all.
- The `{prefix}shipment` existence check is one `SHOW TABLES LIKE` per
  request instead of an `information_schema` query per order lookup.
- One JSON response helper (`EmporiqaJsonResponse`) replaces eight copies of
  the "clear buffers, send JSON, exit" block.
- The Test connection button is re-enabled after every answer.
- The manual sync retries a failed batch once before moving on.
- An error (not only an exception) in a deferred sync is logged instead of
  breaking the request's shutdown.

### Upgrade notes
- The upgrade clears PrestaShop's Smarty and CCC caches. **If you use a
  full-page cache module** (or a CDN that caches HTML), purge it after
  upgrading: cached pages still carry the 1.2.x header markup.
- Order tracking keeps working as it did: it stays offered, and a flag still
  carrying the 1.0.x `0` is set to 1, since 1.1 to 1.2.8 answered regardless
  of it and 1.3.0 is the first version to read it. Ready-made rules stay
  hidden until the next connect or Test connection says Emporiqa offers them.
- **Downgrading to 1.2.8 needs a reconnect.** Once 1.3.0 has synced, Emporiqa
  refuses the old signature for this store, so a 1.2.8 rollback cannot sync
  until you click Connect again.

### Known issues (deferred)
- Legacy order tracking (`controllers/front/ordertracking.php`) has no replay
  dedupe.
- The cart API token is still in the page HTML (now through
  `Media::addJsDef`), so a full-page cache must not cache pages per visitor.
- `On` / `Not added` on the ready-made rules panel is as fresh as the last
  connect or Test connection.
- `emporiqa.php`, the upgrade scripts and the controller shells keep no
  trailing commas in calls and parameters, which the coding standard asks
  for: they must parse on PHP 7.2.
- The multistore guard in `uninstallDb()` is dead code: it runs after
  PrestaShop has already removed the module's shop rows.

## [1.2.8] - 2026-08-22

### Added
- Order tracking now returns `carrier_delay`, PrestaShop's own per-carrier
  delivery-time text, so the chat can tell a shopper how long a carrier usually
  takes instead of only where the parcel is.

### Fixed
- The carrier is loaded in the order's language, with a shop-agnostic fallback,
  so the carrier name and tracking link survive cross-shop lookups in multistore.

## [1.2.7] - 2026-07-09

### Security
- **A full sync can no longer finalize after a failed batch.** `sync.complete`
  tells Emporiqa to drop anything it did not see in the session, so one failed
  batch could remove products that still exist in the shop from the chat's
  index. The sync now stops and asks the merchant to re-run it. Nothing in the
  PrestaShop catalog was ever modified; this affected only the chat's index.
- **Guest carts are CSRF-protected** with a per-visitor token.

### Changed
- Brought the codebase to the PrestaShop coding standard required for
  marketplace validation.

## [1.2.6] - 2026-06-21

### Added
- **Quantity-based volume pricing** syncs for products and combinations. Each
  price entry gains an optional `tier_prices` list of `{min_quantity, price}`,
  computed by PrestaShop at each break, scoped to the public customer group,
  default country, and the entry's shop and currency. Group-, customer- and
  country-restricted B2B tiers are deliberately excluded, and a payload without
  quantity discounts stays byte-identical.

### Changed
- Documented tier pricing and the 1.2.5 order-tracking shipping fields in
  `README.md` and `README-FR.md`.

## [1.2.5] - 2026-06-19

### Added
- Order tracking returns `carrier`, `tracking_number` and `tracking_url`. The
  tracking URL is composed from the carrier's URL template using core's `@`
  placeholder, and a carrier name stored as the literal `0` sentinel resolves to
  the shop name, matching PrestaShop core behaviour.

### Changed
- Coding-standard alignment for marketplace validation: const visibility,
  unqualified `Exception`, trailing commas in multiline calls.

## [1.2.4] - 2026-06-05

### Security
- Hardened the chat session id path, which cleared a static-analysis false
  positive that misread the `Hook::exec` dispatcher as an OS command sink.
  `getEmporiqaSessionId()` now rebuilds the `emporiqa_sid` cookie value by
  construction from a whitelist rather than passing the raw string, and
  `hookActionValidateOrder` attaches the session id to the order payload after
  the `actionEmporiqaFormatOrder` hook, so the cookie value never flows through
  hook dispatch. Behaviour is unchanged and the webhook payload still carries
  `emporiqa_session_id`.

## [1.2.3] - 2026-06-05

### Added
- A lightweight `product.availability` event for stock-only changes
  (`actionUpdateQuantity`, `actionProductOutOfStock`) instead of a full product
  re-sync.
- `condition`, `is_virtual`, `available_for_order` and `max_order_quantities`
  on product and combination payloads.
- `README-FR.md`, the French module README.

### Fixed
- Currency-scoped specific prices are resolved per currency, so a
  currency-targeted promotion is no longer dropped.

## [1.2.1] - 2026-05-29

### Security
- `frame-ancestors` Content-Security-Policy header on storefront pages.
- `pSQL()` applied to the `emporiqa_sid` cookie read.
- `display_errors` suppressed during module upgrade.

### Fixed
- Structured error handling around `initSync()`, and a generic JS message on a
  failed sync request rather than a raw error.
- `uniqid()` fallback in `generateUuid()` when `random_int()` fails.
- Corrected the minimum-PrestaShop comments from 8.0+ to 8.1+.

## [1.2.0] - 2026-05-26

### Added
- **One-click Connect.** A signed handshake links the shop to Emporiqa in one
  click, through the new `AdminEmporiqaConnect` controller. Manual credential
  paste stays available for HTTP-only sites.
- Wider catalog-change coverage: SpecificPrice, Currency, Tax, TaxRulesGroup,
  CartRule, ProductOutOfStock, Category, Manufacturer, Image and Language hooks
  now re-sync the affected entities automatically.
- A "Send my catalog" welcome card on the Sync tab after a successful connect.
- `upgrade-1.2.0.php` for the in-place 1.1.1 to 1.2.0 upgrade (tab, nonce table,
  new hooks).

### Changed
- The synchronous webhook send is capped at 1.5s total and 500ms connect, down
  from 4s, so saving a product in the admin stays fast.
- Settings page rewritten in plain language with grouped sections.
- Minimum PrestaShop raised to 8.1.0, matching the tested floor and the
  marketplace claim.

## [1.1.1] - 2026-05-18

### Fixed
- **Multistore sync.** Page and product formatters reload each entity scoped to
  the channel's shop, so a sync produces correct data regardless of which shop
  the admin has selected. Previously, running the admin AJAX in a shop where a
  page or product had no translations produced payloads with empty titles, links
  and categories, and the webhook API rejected page batches with a `dict_type`
  validation error. Category paths are resolved with a nested-set query scoped
  by shop, independent of the request's shop context.

## [1.1.0] - 2026-04-15

### Changed
- "Webhook Secret" renamed to "Connection Secret" throughout the UI.
- Sync toggles, languages, webhook URL and batch size merged into the Advanced
  section; Test Connection moved to the Sync tab.
- Order tracking and in-chat cart operations are always enabled.
- Order tracking always enforces customer email verification.

### Added
- Order Tracking URL with a Copy button in Connection Settings.

### Fixed
- Save button visibility on the configuration page.
- Browser autocomplete disabled on the Store ID and Connection Secret fields.
