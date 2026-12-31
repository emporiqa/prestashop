# Emporiqa: AI Chatbot for PrestaShop

[Emporiqa](https://emporiqa.com) is the AI shop assistant and help desk for PrestaShop 8.1+ and 9. It answers your customers from your own catalog, in your shop, by email and in messaging apps, and your team steps in when needed.

**On PrestaShop.** It picks the exact combination, with its own price and stock, and adds it to the cart in the chat. It answers in every language of your shop, and on multistore each shop is its own channel. A signed-in customer sees their own prices (customer-group prices and group discounts, specific prices, catalog price rules and quantity discounts), as your shop calculates them, and is greeted by name.

**The AI shop assistant.** Shoppers describe what they need or upload a photo, and it finds matching products in your catalog, compares them with your prices and stock, recommends one and adds it to the cart. Checkout stays on your shop. After the purchase, it answers from your CMS pages and shows customers where their order is, with the carrier's tracking link. It answers in 65 languages, and says so when you don't sell something.

**The help desk.** Every chat, customer email and message is in one Emporiqa dashboard, where everyone sees who has which customer. Anyone on your team can take over a chat and hand it back to the AI. Tickets lists what needs a person, with a reply target for customer emails. Customers can write on WhatsApp, Messenger, Instagram and Telegram: connect your shop's own WhatsApp Business number (through Meta's sign-in, with no separate WhatsApp provider), your Telegram bot, and your Facebook Page with its linked Instagram professional account in your Emporiqa dashboard, and the same assistant answers there with product cards and reply buttons ([WhatsApp](https://emporiqa.com/whatsapp-chatbot/), [all messaging apps](https://emporiqa.com/messaging-apps/)). For customer emails, connect your shop's mailbox (Gmail, Google Workspace, Microsoft 365, Outlook.com, IONOS, Strato, OVHcloud or any IMAP mailbox) and Emporiqa drafts each reply from your catalog and pages, in the customer's language. Your team checks the draft and sends it from your own address. On Gmail, Google Workspace and Microsoft, once you switch order lookups on, your team also sees the PrestaShop order an email names, and with module 1.5.0 or later that customer's recent orders. Automatic replies work on the same three, are off until you switch them on, cover only topics your team has already answered many times without changing the draft, and each waits 10 minutes so anyone can stop it. Emporiqa never refunds, cancels or changes an order.

Pay per conversation, with unlimited team members and no seat fees. Emporiqa is built and run by Rosel Group LTD, an EU software company in Sofia, Bulgaria, founded by Rosen Hristov, a former agency CTO, and stores its data in Germany.

The mailbox and the messaging apps are connected in Emporiqa, not in this module. This module syncs your product catalog and CMS pages to Emporiqa, embeds the chat widget on your storefront, and answers the chat's cart and order status requests.

**Does it work with AI modules for PrestaShop?** Yes. AI modules that write product descriptions or SEO texts in your back office run side by side with it; Emporiqa is the AI chatbot your shoppers talk to. Emporiqa hosts the AI, so there is no OpenAI or other AI provider key to set up, and the AI costs are included.

[![Emporiqa chat on the demo store, answering which headphones are better for long flights, the Sony WH-1000XM5 or the Sennheiser Momentum 4: it picks the Sennheiser for its 60-hour ANC battery, offers to add it to the cart, and shows a comparison table of both with photo, price, brand and battery, above a message box with a photo button and a voice button](docs/images/lead-answer.webp)](https://demo.emporiqa.com)

- **Integration overview**: [emporiqa.com/integrations/prestashop/](https://emporiqa.com/integrations/prestashop/)
- **Full documentation**: [emporiqa.com/docs/prestashop/](https://emporiqa.com/docs/prestashop/) (webhook format reference, hook examples, troubleshooting)
- **Features**: [emporiqa.com/features/](https://emporiqa.com/features/) · **FAQ**: [emporiqa.com/faq/](https://emporiqa.com/faq/) · **Pricing**: [emporiqa.com/pricing/](https://emporiqa.com/pricing/?utm_source=prestashop&utm_medium=readme)
- **Live demo**: [demo.emporiqa.com](https://demo.emporiqa.com) and the [product tour, with chapters](https://emporiqa.com/tour/?utm_source=prestashop&utm_medium=readme). That demo sells electronics; on your shop it answers from your own catalog, whatever you sell. On a cosmetics shop, "a fragrance-free moisturiser for sensitive skin" brings back only the creams your catalog lists as fragrance-free.
- **Put the chat on your pages**: copy a question link, a chat link or a chat page from the module configuration into your CMS pages and product descriptions (see [Configuration](#configuration))

## Requirements

- PrestaShop 8.1+ or 9.x (tested on 8.1 to 9.2)
- PHP 8.0+ on PrestaShop 8.1, PHP 8.1+ on PrestaShop 9. PrestaShop 8.1 also runs on PHP 7.x; this module does not
- An [Emporiqa account](https://emporiqa.com/platform/create-store/), a paid service (see [Pricing](#pricing)). Every store starts with signup credit, and no card is needed to sign up

## Installation

1. Get the module from the [PrestaShop Addons Marketplace](https://addons.prestashop.com/en/support-online-chat/97345-emporiqa-chat-assistant.html) (paid) or from [GitHub](https://github.com/emporiqa/prestashop) (free).
2. In your PrestaShop back office, go to **Modules > Module Manager > Upload a Module** and upload `emporiqa.zip`.
3. Click **Configure** on the Emporiqa module.
4. Click **Connect to Emporiqa**. A new tab opens on emporiqa.com. Create an account (no card required, signup credit to start) or sign in if you already have one, then pick the store you want to connect (or create a new one). The module is connected when you return.
5. On the **Sync** tab, click **Send my catalog** and keep the tab open until the progress bar is full. The module sends your products, combinations and pages.
6. When the sync is done, test the chat in your Emporiqa dashboard and press **Go live**. Shoppers see nothing until you do.

**Set it up and run it from Claude or ChatGPT:** connect Claude, ChatGPT (as a custom connector) or any app that supports MCP connectors, and it creates your store, sets up the chat and walks you through the install. Later it tells you how each store is doing, who is waiting for your team and what customers emailed, and changes your settings; nothing on a live store changes before your yes ([Claude and ChatGPT connector](https://emporiqa.com/claude-chatgpt-connector/), [how to connect it](https://emporiqa.com/docs/ai-assistants/)). You install the module and press Go live yourself.

**On HTTP, or prefer to paste credentials yourself?** Expand **Edit credentials manually** on the Configure page. Paste a **Store ID** and **Connection Secret** from your Emporiqa dashboard under **Settings → Integration**. Both ways connect the module.

**Order status in the chat.** Once connected, the Configure page shows a **Ready-made rules** section. Click **Open in Emporiqa** next to **Order status**, then in Emporiqa click **Try it** to test the rule and **Go live** to switch it on. You do not need to copy anything: Emporiqa fills in your shop's address by itself when you connect in one click. If it ever asks for the address, the **Order status address** field in the same section shows the one to use, with a **Copy** button. The rule answers "Where is my order?" from your PrestaShop orders: a shopper signed in to your shop only gives the order reference, and a guest also gives the order's email. Once the order is proven, the chat can tell the shopper everything their order page shows: status, tracking, the items with their prices, the totals, payment, carrier and delivery time, and the delivery and invoice addresses. When the shopper is signed in, Emporiqa can also ask your shop who they are: the name and email on their account and their 10 newest orders (number, date, status, total) in the shops you sync, so the chat can answer "Where is my order?" with their latest order without asking for a number, and fill in their email in your rules. Only the signed-in shopper's own account and orders are sent, never another customer's, a guest order or an address. If an owner switches on order lookups by email address in Emporiqa, your team also sees, next to a customer's email, the 10 newest orders placed with that address in the last two years in the shops you sync (number, date, status, total), guest and account orders alike: exactly the orders Order status opens with that email, never a name, an address or the email itself. The other ready-made rules in Emporiqa (**Settings > Rules**) pass returns, cancellations, order changes, quotes and invoice requests to your team by email. If you connected with manual credentials and the section does not show yet, click **Test Connection** on the Sync tab. Shops that already set up the older order tracking address keep it working as before; once Order status is on, the note under **Advanced** tells you how to switch the old one off.

**The help desk.** Your team answers chats and customer emails in your Emporiqa dashboard, with unlimited team members and no seat fees. Anyone on the team can take over a chat, transfer it to a colleague, reply with saved replies and hand it back to the AI with a note only the team sees. Each chat that needs someone carries a label with the reason, such as a refund, a complaint or a question the chat could not answer. Mine lists the chats you hold, and New reply marks the ones where the shopper wrote back. If nobody picks up a live request within a few minutes (you choose how many, or switch it off), the chat tells the shopper and answers again, and the request waits for your team's follow-up. The dashboard is in English, German and French, and each person chooses their own language. Alerts reach you by email, Slack, Microsoft Teams, Discord or Google Chat. There is nothing to set up in PrestaShop.

## Configuration

All settings are managed from the module configuration page (**Modules > Emporiqa > Configure**). On a multistore install all shops share these settings and the connection, so give employees the permission to configure this module only if they may manage all the shops.

**Connection Settings**

The recommended path is **Connect to Emporiqa** (one-click handshake, no credentials to paste). For HTTP sites or manual setup, expand **Edit credentials manually**:

| Setting | Description | Default |
|---------|-------------|---------|
| Store ID | Your Emporiqa store identifier (filled automatically by one-click connect) | (none) |
| Connection Secret | HMAC-SHA256 signing secret (filled automatically by one-click connect) | (none) |

**Shops and languages**

| Setting | Description | Default |
|---------|-------------|---------|
| Shops (multistore only) | Shops whose catalog is synced and where the chat is shown. All shops share one Emporiqa store; each shop is a channel | All active shops |
| Languages | Languages included in sync payloads; their pages show the chat. Pages in an unticked language show no chat | All active shop languages |

**Ready-made rules**

| Setting | Description | Default |
|---------|-------------|---------|
| Order status address | The address Emporiqa calls for the Order status rule. Emporiqa fills it in by itself; copy it only if Emporiqa asks for it | auto-generated |
| Order tracking | The older way to answer "Where is my order?", replaced by the Order status rule. It keeps working for shops that already use it, and sits under **Advanced** as *Old order tracking* once ready-made rules show | On |

**Put the chat on your pages** (shown once the module is connected, folded by default)

Three snippets with a **Copy** button: a question link (`<a href="#emporiqa=Is it waterproof?" class="emporiqa-ask">Is it waterproof?</a>`), a link that opens the chat (`<a href="#emporiqa" class="emporiqa-ask">Chat with us</a>`) and a chat page (`<div class="emporiqa-inline"></div>`, the chat inside the page instead of in the corner). Paste them into a CMS page (**Design > Pages**) or a product description, in the editor's **Source code** view: PrestaShop keeps these class-based snippets and removes data- attributes. A question link sends its question at once when your shop is listed under **Site lock** in Emporiqa (**Settings > Security**); otherwise it fills the question in for the shopper to send. The module adds nothing to your storefront by itself. More options: [emporiqa.com/docs/widget-embedding/#open-from-page](https://emporiqa.com/docs/widget-embedding/#open-from-page).

**Advanced**

| Setting | Description | Default |
|---------|-------------|---------|
| Auto-sync products | Send each product change as it is saved | On |
| Auto-sync pages | Send each CMS page change as it is saved | On |
| Webhook URL | Emporiqa webhook endpoint | `https://emporiqa.com/webhooks/sync/` |
| Batch Size | Products/pages per webhook request during bulk sync | 25 |

In-chat cart operations are always on; there is nothing to set up.

## AI disclosure

The chat's default greeting tells the shopper it is the store's AI assistant, in every language the chat speaks. A custom greeting must keep that disclosure; one that drops it is refused when you save it. Section 8.6 of the [Emporiqa Terms](https://emporiqa.com/terms-of-service/) treats removing the disclosure, including through custom CSS or custom code, as a breach.

## Keeping your catalog in sync

The module pushes product, page, and order changes to Emporiqa automatically as they happen via PrestaShop hooks. Per-product changes such as promos and other specific prices (SpecificPrice), catalog price rule edits, image edits, and combination edits re-emit the affected product on their own. A promo with start or end dates is re-sent when it starts and when it ends: storefront visits check for that at most every 15 minutes, up to 100 products per visit, oldest change first, the next visit continuing with the rest. A catalog price rule covering more than 100 products logs a request for a manual sync instead; pure stock/out-of-stock changes emit a compact availability-only update instead of rebuilding the whole product.

Some changes affect the whole catalog (category or brand renames, currency rate refreshes, tax-rate or tax-rules-group edits, cart-rule changes, new languages enabled). Running a synchronous per-product re-sync from those hooks would block the admin request, so the module logs an actionable warning in **Advanced Parameters → Logs** instead and leaves the catalog refresh to a manual run.

Re-run a full sync from the **Sync** tab when:

- You see one of the "catalog-wide change" warnings in the PrestaShop log
- You add a new shop in multi-shop mode (existing products won't carry the new shop's data until something else touches them)
- You change a stock setting of the whole shop: stock management, orders of out-of-stock products, or the default pack stock behavior
- You change who sees prices: catalog mode, or **Show prices** of the Visitor customer group. A price your product page hides from visitors is not sent to Emporiqa
- You switch taxes on or off for the whole shop
- You import products in bulk from a CSV file (PrestaShop sometimes bypasses standard save hooks during bulk imports)
- A custom script, migration, or another module writes catalog data directly to the database
- Emporiqa was unreachable for an extended period (network outage, planned maintenance, expired credentials)

As a safety net, run a full sync once a week to catch any drift that may have built up from background failures.

## Product payload fields

Beyond the fields shown in the [webhook payload reference](https://emporiqa.com/docs/prestashop/), the full product and combination payload carries these PrestaShop-native merchandising and pricing fields:

- `condition`: string or null; PrestaShop's product `condition` (`"new"`, `"used"`, or `"refurbished"`).
- `is_virtual`: boolean; true for digital products with no shipping.
- `available_for_order`: boolean; false for display-only / catalog-mode products. The assistant still describes these but won't add them to the cart.
- `max_order_quantities`: per-channel dict (`{channel: int|null}`) of the maximum allowed per-order quantity. PrestaShop has no native per-order maximum, so this currently always ships `null` (no limit). The field is included for cross-platform contract parity, so a future custom source can populate it.
- `tier_prices`: per-currency list of quantity-based volume discounts (`[{min_quantity, price}]`), present on a price entry only when the product or combination has PrestaShop quantity discounts configured. Each tier reflects the public (guest) shopper's unit price at that break, with the precision the cart multiplies by (6 decimals, or the cent when the shop rounds each item), so the price for a quantity matches the cart total. Group-, customer-, or country-restricted (B2B) tiers are intentionally excluded.

These flags are part of the full product and combination payload, not the lightweight `product.availability` event, which carries only the identification number, SKU, per-channel availability statuses, and stock quantities.

A combination carries no `descriptions`, `categories`, `brands`, `variation_attributes` or `is_parent`: Emporiqa takes the first three from its product and ignores them on a combination.

A product is sent for the shops where it is active and not hidden with **Visibility: Nowhere**; setting a product to Nowhere removes it from Emporiqa. A product closed to visitors by customer group is still sent, and the chat describes it to everyone. On a multistore install, each shop's prices, currencies, exchange rates and minimum quantities are its own, whichever shop is chosen in the back office; a product deleted or switched off in one shop, or a page deleted there, stays in the chat of the others. A combination is sent only for the shops that sell it, and the product's stock in a shop counts only those combinations. A pack's stock is counted as PrestaShop counts it, by the **Pack stock behavior** set for the pack or the shop. The `links` are the product's own URL in each shop and language, built as your storefront builds it (with the category, when your product URL format has one).

## Module structure

```
emporiqa/
├── emporiqa.php                 # Main module class (hooks, install, config)
├── config.xml                   # Module metadata
├── logo.png                     # Module icon
├── classes/
│   ├── EmporiqaActionEndpoint.php    # Ready-made rules endpoint (order_status, customer_prices, customer_info, orders_by_email, verify)
│   ├── EmporiqaCartApiEndpoint.php   # Cart API body (POST only, never cached)
│   ├── EmporiqaCartHandler.php       # In-chat cart operations
│   ├── EmporiqaChannelResolver.php   # Multi-shop → channel mapping
│   ├── EmporiqaConnectHandshake.php  # One-click connect handshake body
│   ├── EmporiqaConnectNonce.php      # One-click connect PKCE verifier store
│   ├── EmporiqaCustomerPrices.php    # What a signed-in customer pays (customer_prices)
│   ├── EmporiqaCustomerInfo.php      # Who a signed-in customer is and their newest orders (customer_info)
│   ├── EmporiqaOrdersByEmail.php     # The newest orders placed with one email address, for your team (orders_by_email)
│   ├── EmporiqaJsonResponse.php      # The one JSON response helper (PHP 7 parseable)
│   ├── EmporiqaLanguageHelper.php    # Language mapping utilities
│   ├── EmporiqaModuleShops.php       # Keeps the module enabled in every shop while an update registers hooks
│   ├── EmporiqaOrderFormatter.php    # Order payload formatting
│   ├── EmporiqaOrderStatus.php       # Order status lookup, dedupe and rate limit
│   ├── EmporiqaOrderTrackingEndpoint.php # Order tracking body (rate limited like order_status)
│   ├── EmporiqaPageFormatter.php     # CMS page payload formatting
│   ├── EmporiqaProductFormatter.php  # Product/combination payload formatting
│   ├── EmporiqaSchema.php            # Module tables, created and repaired on install/upgrade
│   ├── EmporiqaSignatureHelper.php   # HMAC-SHA256 signing & verification
│   ├── EmporiqaSyncService.php       # Bulk sync orchestration
│   ├── EmporiqaTokenEndpoint.php     # Signed customer token for the widget
│   └── EmporiqaWebhookClient.php     # HTTP client for webhook delivery
├── controllers/
│   ├── admin/
│   │   ├── AdminEmporiqaController.php        # Admin menu tab redirect
│   │   └── AdminEmporiqaConnectController.php # One-click connect handshake
│   └── front/
│       ├── action.php                # Ready-made rules endpoint (/module/emporiqa/action)
│       ├── cartapi.php               # Cart API endpoint (/module/emporiqa/cartapi)
│       ├── ordertracking.php         # Order tracking endpoint (/module/emporiqa/ordertracking)
│       └── token.php                 # Customer token endpoint (/module/emporiqa/token)
├── views/
│   ├── css/admin.css                 # Admin configuration styles
│   ├── img/                          # Module images (rectangular logo)
│   ├── js/
│   │   ├── admin-sync.js            # Bulk sync UI with progress tracking
│   │   ├── front-cart-handler.js    # Chat widget cart integration
│   │   └── front-customer-token.js  # Hands the customer token to the widget
│   └── templates/
│       ├── admin/configure.tpl       # Configuration page template
│       ├── admin/sync_tab.tpl        # Sync tab template
│       ├── admin/sync_health_line.tpl # Last full sync line on the Sync tab
│       └── hook/header.tpl           # Widget embed (displayHeader hook)
├── translations/de.php               # German back-office translation
├── translations/fr.php               # French back-office translation
└── upgrade/                          # Version upgrade scripts
```

## Registered PrestaShop hooks

| Hook | Purpose |
|------|---------|
| `displayHeader` | Embeds the chat widget on the storefront; at most every 15 minutes, re-sends the products whose dated promo started or ended |
| `actionProductSave` | Syncs product on create/update |
| `actionProductDelete` | Sends delete event for product and its variations |
| `actionObjectProductDeleteAfter` | Multistore: re-syncs a product deleted in some of its shops only, for the shops that keep it |
| `actionObjectCombination{Add,Update,Delete}After` | Syncs parent product when combinations change |
| `actionObjectCms{Add,Update,Delete}After` | Syncs CMS pages on create/update/delete; a page deleted in one shop only stays in the others |
| `actionValidateOrder` | Captures chat session ID and sends order.completed event |
| `actionOrderStatusPostUpdate` | Sends order.completed for late payment captures |
| `actionUpdateQuantity` | Emits a lightweight `product.availability` event for the product and each of its combinations when stock changes (no full product rebuild), and for the packs that hold it; selling a pack does the same for the products in it |
| `actionProductOutOfStock` | Emits a `product.availability` event on stock-boundary transitions |
| `actionObjectSpecificPrice{Add,Update,Delete}After` | Re-syncs the affected product when a specific price (promo, per-group reduction, quantity-based volume discount) is created, edited or deleted |
| `actionObjectSpecificPriceRule{Update,Delete}Before` | Re-syncs the products a catalog price rule covered, so a deleted or narrowed rule stops showing its discount |
| `actionAdminSpecificPriceRuleController{Delete,Bulkdelete}Before` | Re-syncs those products when a rule is deleted from the Catalog price rules page, before its rows are gone |
| `actionObjectImage{Add,Update,Delete}After` | Re-syncs the affected product when product images change |
| `actionObjectCategory{Update,Delete}After` | Logs an actionable warning so the merchant can run a full sync (catalog-wide impact) |
| `actionObjectManufacturer{Update,Delete}After` | Logs an actionable warning so the merchant can run a full sync (catalog-wide impact) |
| `actionObjectCartRule{Add,Update,Delete}After` | Logs an actionable warning so the merchant can run a full sync (catalog-wide impact) |
| `actionObjectCurrencyUpdateAfter` | Logs an actionable warning so the merchant can run a full sync (catalog-wide price impact) |
| `actionObjectTaxUpdateAfter` / `actionObjectTaxRulesGroupUpdateAfter` | Logs an actionable warning so the merchant can run a full sync (catalog-wide price impact) |
| `actionObjectGroupUpdateAfter` / `actionAdminGroupsControllerChange_show_prices_valBefore` / `actionProductPreferencesPageGeneralSave` | Logs an actionable warning so the merchant can run a full sync (catalog-wide price impact) |
| `actionObjectLanguageAddAfter` | Logs an actionable warning so the merchant can run a full sync (new locale needs back-fill) |

## Extensibility hooks

Developers can hook into the sync pipeline to customize payloads or cancel syncs:

| Hook | Purpose | Key Parameters |
|------|---------|----------------|
| `actionEmporiqaFormatProduct` | Modify product/variation payload before sending | `&$data`, `$product`, `$event_type` |
| `actionEmporiqaFormatPage` | Modify page payload before sending | `&$data`, `$page`, `$event_type` |
| `actionEmporiqaFormatOrder` | Modify the `order.completed` event payload | `&$data`, `$order` |
| `actionEmporiqaShouldSyncProduct` | Conditionally cancel a product sync | `$product`, `$event_type`, `&$should_sync` |
| `actionEmporiqaShouldSyncPage` | Conditionally cancel a page sync | `$page`, `$event_type`, `&$should_sync` |
| `actionEmporiqaWidgetParams` | Modify chat widget embed parameters | `&$params` |
| `actionEmporiqaOrderStatus` | Modify the Order status ready-made rule's answer, or add your own fields under `extra` | `&$data`, `$order` |
| `actionEmporiqaOrderTracking` | Modify the order tracking response | `&$data`, `$order` |
| `actionEmporiqaCustomerInfo` | Modify what Emporiqa learns about a signed-in customer (account name and email, newest orders), or add your own fields under `extra` | `&$data`, `$customer` |

`actionEmporiqaOrderStatus` runs after the module has filled the answer (status, tracking, items, totals, payment, carrier, addresses), so you can change any of it. Put fields of your own under `extra`, which the chat reads when the shopper asks for them: string keys, values that are strings, numbers, booleans or nested lists and objects, at most 30 keys, 3 levels deep and 500 characters a string. Other keys you add are ignored.

```php
public function hookActionEmporiqaOrderStatus(array $params)
{
    $order = $params['order'];
    $params['data']['extra']['gift_message'] = 'Happy birthday';
    $params['data']['extra']['warehouse'] = 'Lyon';
}
```

`actionEmporiqaCustomerInfo` runs after the module has filled `$params['data']`: `customer` (`name`, `first_name`, `last_name`, `email` from the account) and `orders` (up to 10, newest first: `order_number`, `placed_at`, `status_code`, `status_label`, `total`, `currency`). Remove what you do not want Emporiqa to know, or add fields under `extra` with the same limits as above.

```php
public function hookActionEmporiqaCustomerInfo(array $params)
{
    $customer = $params['customer'];
    unset($params['data']['customer']['email']);
    $params['data']['extra']['loyalty_points'] = 120;
}
```

## Pricing

The module is paid on PrestaShop Addons and free on [GitHub](https://github.com/emporiqa/prestashop). Emporiqa is a paid service, billed per conversation with no monthly fee: every store starts with signup credit, and no card is needed to sign up. The help desk is included, with every team member and no seat fees. Pricing: [emporiqa.com/pricing/](https://emporiqa.com/pricing/?utm_source=prestashop&utm_medium=readme)

## Known issues

- The controllers under `controllers/` and `emporiqa.php` keep PHP 7 syntax (no trailing commas in calls or parameters), so a shop left on PHP 7 gets a clean error instead of a fatal one; the PHP 8 code lives in `classes/`.
- The full list, with technical detail, is in [CHANGELOG.md](CHANGELOG.md).

## Support

Email support@emporiqa.com. Emporiqa is built and run by Rosel Group LTD, an EU software company in Sofia, Bulgaria, founded by Rosen Hristov, a former agency CTO. We work with every store ourselves, before and after the sale.

## License

[Academic Free License 3.0 (AFL-3.0)](https://opensource.org/licenses/AFL-3.0)
