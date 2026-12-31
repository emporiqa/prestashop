<?php
/**
 * Emporiqa Product Formatter
 *
 * Formats PrestaShop product and combination data into the consolidated
 * payload structure expected by the Emporiqa webhook API.
 * One event per product contains ALL channels and ALL languages
 * in nested channel→language maps.
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class EmporiqaProductFormatter
{
    private static $categoryLangCache = [];
    private static $manufacturerCache = [];
    private static $imageTypeCache = [];
    private static $currencyObjCache = [];
    private static $categoryRewriteCache = [];
    private static $taxCalculators = [];

    /** @var EmporiqaChannelResolver */
    private $channelResolver;

    /** @var Context */
    private $context;

    /** @var int the tax address of withPriceContext, 0 for the context country */
    private $taxAddressId = 0;

    /** @var array<string, Product> the product of the format() running, per shop and language, for its links */
    private $linkProducts = [];

    public function __construct(EmporiqaChannelResolver $channelResolver, Context $context)
    {
        $this->context = $context;
        $this->channelResolver = $channelResolver;
    }

    public static function clearBatchCaches()
    {
        self::$categoryLangCache = [];
        self::$manufacturerCache = [];
        self::$currencyObjCache = [];
        self::$categoryRewriteCache = [];
        self::$taxCalculators = [];
    }

    /**
     * Format a product (and its combinations) for the webhook payload.
     * Includes all assigned channels with per-channel data.
     *
     * @param Product $product The product
     * @param string|null $syncSessionId Optional sync session ID
     *
     * @return array Array of formatted payload items (parent + variations)
     */
    public function format(Product $product, $syncSessionId = null)
    {
        $this->linkProducts = [];
        $productId = (int) $product->id;
        // Use the merchant's Reference field as SKU when set so that customers
        // who type the reference shown on the storefront page (e.g. "2332")
        // resolve to the right product. Fall back to the namespaced ID when
        // the merchant hasn't filled it in.
        $reference = trim((string) $product->reference);
        $parentSku = $reference !== '' ? $reference : 'product-' . $productId;

        $allContexts = $this->channelResolver->getShopContexts();
        $productChannels = $this->channelResolver->getProductChannels($productId);

        if (empty($productChannels)) {
            return [];
        }

        // Filter to only channels this product is assigned to
        $contexts = [];
        foreach ($allContexts as $channelKey => $ctx) {
            if (in_array($channelKey, $productChannels, true)) {
                $contexts[$channelKey] = $ctx;
            }
        }

        if (empty($contexts)) {
            return [];
        }

        // Shared fields (not channel/language-dependent)
        $brand = $this->getProductBrand($product);
        $defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');

        // Collect all unique languages across all channels, then fetch combinations once per language
        $allLangIds = [];
        foreach ($contexts as $ctx) {
            foreach ($ctx['languages'] as $iso => $langId) {
                $allLangIds[$iso] = $langId;
            }
        }

        // Ensure default language is included for grouping
        $defaultIso = null;
        foreach ($allLangIds as $iso => $langId) {
            if ($langId === $defaultLangId) {
                $defaultIso = $iso;
                break;
            }
        }
        if ($defaultIso === null) {
            $defaultIso = '__default';
            $allLangIds[$defaultIso] = $defaultLangId;
        }

        $combinationsByLang = [];
        $hasCombinations = false;
        foreach ($allLangIds as $iso => $langId) {
            $combos = $this->getCombinations($product, $langId);
            if (!empty($combos)) {
                $hasCombinations = true;
            }
            $combinationsByLang[$iso] = $combos;
        }

        // Group combinations by product_attribute ID (prefer default language, fallback to any)
        $groupedCombinations = [];
        if ($hasCombinations) {
            $groupingSource = !empty($combinationsByLang[$defaultIso])
                ? $combinationsByLang[$defaultIso]
                : null;
            if ($groupingSource === null) {
                foreach ($combinationsByLang as $combos) {
                    if (!empty($combos)) {
                        $groupingSource = $combos;
                        break;
                    }
                }
            }
            if ($groupingSource) {
                foreach ($groupingSource as $combo) {
                    $paId = (int) $combo['id_product_attribute'];
                    if (!isset($groupedCombinations[$paId])) {
                        $groupedCombinations[$paId] = [];
                    }
                    $groupedCombinations[$paId][] = $combo;
                }
            }
        }

        $hasVariations = count($groupedCombinations) > 0;
        $combinationShops = $hasVariations ? $this->getCombinationShopIds($productId) : [];

        // Build per-channel data
        $channelKeys = [];
        $allNames = [];
        $allDescriptions = [];
        $allLinks = [];
        $allAttributes = [];
        $allCategories = [];
        $allBrands = [];
        $allPrices = [];
        $allAvailabilities = [];
        $allStocks = [];
        $allImages = [];
        $allVariationAttributes = [];
        $allMinQty = [];
        $availableForOrder = false;
        $combinationImages = [];
        $combinationData = [];

        foreach ($this->channelResolver->eachShop($contexts) as $channelKey => $ctx) {
            $channelKeys[] = $channelKey;
            $shopId = $ctx['shop_id'];

            // Reload Product scoped to this shop so translation arrays
            // (name/description/link_rewrite/features) populate correctly even
            // when the admin AJAX is running under a shop where this product
            // has no rows in ps_product_lang.
            $shopProduct = new Product($productId, false, null, $shopId);
            if (!Validate::isLoadedObject($shopProduct)) {
                $shopProduct = $product;
            }

            // Names, descriptions, links, attributes per language
            $names = [];
            $descriptions = [];
            $links = [];
            $attributes = [];
            $categories = [];

            $shopLink = new Link(null, null);

            // The combinations this shop sells: one without a row in it is not
            // offered there.
            $shopPaIds = [];
            foreach (array_keys($groupedCombinations) as $paId) {
                if (isset($combinationShops[$paId][$shopId])) {
                    $shopPaIds[] = $paId;
                }
            }

            foreach ($ctx['enabled_languages'] as $iso) {
                $langId = isset($ctx['languages'][$iso]) ? $ctx['languages'][$iso] : null;
                if (!$langId) {
                    continue;
                }

                $name = is_array($shopProduct->name) ? ($shopProduct->name[$langId] ?? reset($shopProduct->name)) : $shopProduct->name;
                $names[$iso] = $name ?: '';

                $desc = is_array($shopProduct->description) ? ($shopProduct->description[$langId] ?? reset($shopProduct->description)) : $shopProduct->description;
                $short = is_array($shopProduct->description_short) ? ($shopProduct->description_short[$langId] ?? reset($shopProduct->description_short)) : $shopProduct->description_short;
                $descriptions[$iso] = self::withSummary((string) $short, $desc ?: '');

                $links[$iso] = $this->getProductLink($shopLink, $shopProduct, $langId, $shopId);

                $featureMap = self::featureMap($this->getFeatures($shopProduct, $langId));
                $attributes[$iso] = !empty($featureMap) ? $featureMap : new stdClass();

                $categories[$iso] = $this->getCategoryPaths($shopProduct, $langId, $shopId);
            }

            // Empty PHP arrays serialize as JSON []; the API expects {} (dict).
            $allNames[$channelKey] = !empty($names) ? $names : new stdClass();
            $allDescriptions[$channelKey] = !empty($descriptions) ? $descriptions : new stdClass();
            $allLinks[$channelKey] = !empty($links) ? $links : new stdClass();
            $allAttributes[$channelKey] = !empty($attributes) ? $attributes : new stdClass();
            $allCategories[$channelKey] = !empty($categories) ? $categories : new stdClass();
            $allBrands[$channelKey] = $brand;

            // Images — use shop domain for URLs (list, [] is valid JSON)
            $allImages[$channelKey] = $this->getProductImages($shopProduct, $ctx['domain']);

            // Prices per channel's currencies (shop-aware for multi-shop). The
            // parent quotes the shop's default combination, as its storefront does.
            $parentPaId = null;
            if ($hasVariations) {
                $defaultPaId = (int) $shopProduct->cache_default_attribute;
                if ($shopPaIds) {
                    $parentPaId = in_array($defaultPaId, $shopPaIds, true) ? $defaultPaId : $shopPaIds[0];
                } else {
                    // Priced as a combination with no row here, which falls
                    // back to the shop's base price.
                    $parentPaId = isset($groupedCombinations[$defaultPaId]) ? $defaultPaId : key($groupedCombinations);
                }
            }
            $allPrices[$channelKey] = $this->buildPriceEntries($shopProduct, $parentPaId, $ctx['currencies'], $shopId, true);

            // Stock & availability per shop: the sum of the combinations it
            // sells; with none sold there, the product is sold as a simple one.
            if ($shopPaIds) {
                $parentAvailability = 'out_of_stock';
                $parentStock = 0;
                foreach ($shopPaIds as $paId) {
                    $qty = $this->getStockQuantity($productId, $shopId, $paId);
                    $parentStock += $qty;
                    $parentAvailability = self::bestStatus($parentAvailability, $this->getAvailabilityStatus($shopProduct, $qty, $paId, $shopId));
                }
            } else {
                $parentStock = $this->getStockQuantity($productId, $shopId);
                $parentAvailability = $this->getAvailabilityStatus($shopProduct, $parentStock, null, $shopId);
            }

            $allAvailabilities[$channelKey] = $parentAvailability;
            $allStocks[$channelKey] = $parentStock;

            // Variation attribute names per language for this channel
            if ($hasVariations) {
                $varAttrs = [];
                foreach ($ctx['enabled_languages'] as $iso) {
                    if (!isset($combinationsByLang[$iso]) || empty($combinationsByLang[$iso])) {
                        // Language has no combination translations — fall back to default language
                        if (isset($combinationsByLang[$defaultIso]) && !empty($combinationsByLang[$defaultIso])) {
                            $fallbackGrouped = [];
                            foreach ($combinationsByLang[$defaultIso] as $combo) {
                                $cPaId = (int) $combo['id_product_attribute'];
                                if (!in_array($cPaId, $shopPaIds, true)) {
                                    continue;
                                }
                                if (!isset($fallbackGrouped[$cPaId])) {
                                    $fallbackGrouped[$cPaId] = [];
                                }
                                $fallbackGrouped[$cPaId][] = $combo;
                            }
                            $varAttrs[$iso] = $this->getVariationAttributeNames($fallbackGrouped);
                        } else {
                            $varAttrs[$iso] = [];
                        }
                        continue;
                    }
                    $langGrouped = [];
                    foreach ($combinationsByLang[$iso] as $combo) {
                        $cPaId = (int) $combo['id_product_attribute'];
                        if (!in_array($cPaId, $shopPaIds, true)) {
                            continue;
                        }
                        if (!isset($langGrouped[$cPaId])) {
                            $langGrouped[$cPaId] = [];
                        }
                        $langGrouped[$cPaId][] = $combo;
                    }
                    $varAttrs[$iso] = $this->getVariationAttributeNames($langGrouped);
                }
                $allVariationAttributes[$channelKey] = $varAttrs;
            }

            $allMinQty[$channelKey] = max(1, (int) $shopProduct->minimal_quantity);
            // One value for all shops: a shop that does not sell the product
            // refuses it in its own cart.
            $availableForOrder = $availableForOrder || $shopProduct->available_for_order;

            foreach ($shopPaIds as $paId) {
                if (!isset($combinationImages[$paId])) {
                    $combinationImages[$paId] = Image::getImages($defaultLangId, $productId, $paId) ?: [];
                }
                $combinationData[$paId][$channelKey] = $this->combinationInShop(
                    $shopProduct,
                    $paId,
                    $groupedCombinations[$paId],
                    $combinationsByLang,
                    $combinationImages[$paId],
                    $ctx,
                );
                $minQty = $combinationShops[$paId][$shopId];
                $combinationData[$paId][$channelKey]['min_order_quantities'] = $minQty < 1 ? $allMinQty[$channelKey] : $minQty;
            }
        }

        // Per-channel maximum order quantity. Mirrors the `min_order_quantities`
        // shape. PrestaShop core has NO native max-per-order field, so this is a
        // placeholder that always emits null (= no limit) for every channel. A
        // future custom field (e.g. a per-shop column) can fill these in later.
        $allMaxQty = [];
        foreach ($channelKeys as $ck) {
            $allMaxQty[$ck] = null;
        }

        $parentData = [
            'identification_number' => 'product-' . $productId,
            'sku' => $parentSku,
            'channels' => $channelKeys,
            'names' => $allNames,
            'descriptions' => $allDescriptions,
            'links' => $allLinks,
            'attributes' => $allAttributes,
            'categories' => $allCategories,
            'brands' => $allBrands,
            'prices' => $allPrices,
            'availability_statuses' => $allAvailabilities,
            'stock_quantities' => $allStocks,
            'images' => $allImages,
            'min_order_quantities' => $allMinQty,
            'max_order_quantities' => $allMaxQty,
            'available_for_order' => $availableForOrder,
            'condition' => !empty($product->condition) ? (string) $product->condition : null,
            'is_virtual' => (bool) $product->is_virtual,
            'parent_sku' => null,
            'is_parent' => $hasVariations,
            'variation_attributes' => !empty($allVariationAttributes) ? $allVariationAttributes : new stdClass(),
        ];

        if ($syncSessionId) {
            $parentData['sync_session_id'] = $syncSessionId;
        }

        $result = [$parentData];

        // A combination sold in none of these shops is not sent.
        foreach ($groupedCombinations as $paId => $comboGroup) {
            if (isset($combinationData[$paId])) {
                $result[] = $this->formatCombination($paId, $comboGroup, $combinationData[$paId], $parentData);
            }
        }

        return $result;
    }

    /**
     * Build the lightweight "product.availability" payloads for a product.
     *
     * Mirrors the channel resolution, SKU scheme, per-channel availability
     * status and stock-quantity logic of `format()` EXACTLY, but skips the
     * heavy fields (names, descriptions, prices, images, categories). Used
     * by the stock-only hook path so a bare quantity tick doesn't rebuild
     * and re-ship the whole product.
     *
     * Returns the `product-{id}` entry, then one per combination
     * (`variation-{paId}`). The product's own entry is the aggregate of its
     * combinations, as in the full event: Emporiqa's search leaves out
     * products whose stored availability is out of stock. Each entry is the
     * SHARED availability contract:
     *   identification_number, sku, availability_statuses{}, stock_quantities{}
     *
     * @param Product $product
     *
     * @return array<int, array> List of availability payload entries (may be empty)
     */
    public function formatAvailability(Product $product)
    {
        $productId = (int) $product->id;

        $reference = trim((string) $product->reference);
        $parentSku = $reference !== '' ? $reference : 'product-' . $productId;

        $allContexts = $this->channelResolver->getShopContexts();
        $productChannels = $this->channelResolver->getProductChannels($productId);
        if (empty($productChannels)) {
            return [];
        }

        $contexts = [];
        foreach ($allContexts as $channelKey => $ctx) {
            if (in_array($channelKey, $productChannels, true)) {
                $contexts[$channelKey] = $ctx;
            }
        }
        if (empty($contexts)) {
            return [];
        }

        // Group combinations by product_attribute id. Only paIds + references
        // are needed here, so a single language pass is enough. Prefer the
        // default language; if it yields nothing (a product whose attributes
        // lack default-language names — getAttributeCombinations inner-joins
        // attribute_lang) fall back to any active language so a product with
        // combinations is never misread as simple, mirroring format().
        $defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $combos = $this->getCombinations($product, $defaultLangId);
        if (empty($combos)) {
            foreach ($contexts as $ctx) {
                foreach ($ctx['languages'] as $langId) {
                    $combos = $this->getCombinations($product, (int) $langId);
                    if (!empty($combos)) {
                        break 2;
                    }
                }
            }
        }
        $groupedCombinations = [];
        if (!empty($combos)) {
            foreach ($combos as $combo) {
                $paId = (int) $combo['id_product_attribute'];
                if (!isset($groupedCombinations[$paId])) {
                    $groupedCombinations[$paId] = $combo;
                }
            }
        }
        $hasVariations = count($groupedCombinations) > 0;
        $combinationShops = $hasVariations ? $this->getCombinationShopIds($productId) : [];

        $result = [];
        $parentAvailabilities = [];
        $parentStocks = [];

        foreach ($groupedCombinations as $paId => $combo) {
            $comboAvailabilities = [];
            $comboStocks = [];
            foreach ($contexts as $channelKey => $ctx) {
                $shopId = $ctx['shop_id'];
                if (!isset($combinationShops[$paId][$shopId])) {
                    continue;
                }
                $qty = $this->getStockQuantity($productId, $shopId, $paId);
                $status = $this->getAvailabilityStatus($product, $qty, $paId, $shopId);
                $comboStocks[$channelKey] = $qty;
                $comboAvailabilities[$channelKey] = $status;
                $parentStocks[$channelKey] = ($parentStocks[$channelKey] ?? 0) + $qty;
                $parentAvailabilities[$channelKey] = self::bestStatus($parentAvailabilities[$channelKey] ?? 'out_of_stock', $status);
            }
            if (empty($comboStocks)) {
                continue;
            }

            $comboReference = isset($combo['reference']) ? trim((string) $combo['reference']) : '';
            $result[] = [
                'identification_number' => 'variation-' . (int) $paId,
                'sku' => $comboReference !== '' ? $comboReference : 'variation-' . (int) $paId,
                'availability_statuses' => $comboAvailabilities,
                'stock_quantities' => $comboStocks,
            ];
        }

        // A shop that sells no combination sells the product as a simple one.
        foreach ($contexts as $channelKey => $ctx) {
            if (!isset($parentStocks[$channelKey])) {
                $parentStocks[$channelKey] = $this->getStockQuantity($productId, $ctx['shop_id']);
                $parentAvailabilities[$channelKey] = $this->getAvailabilityStatus($product, $parentStocks[$channelKey], null, $ctx['shop_id']);
            }
        }
        array_unshift($result, [
            'identification_number' => 'product-' . $productId,
            'sku' => $parentSku,
            'availability_statuses' => $parentAvailabilities,
            'stock_quantities' => $parentStocks,
        ]);

        return $result;
    }

    /**
     * What one shop shows of a combination, under format()'s keys. Runs with
     * that shop as PrestaShop's current one.
     *
     * @param Product $shopProduct the product loaded for this shop
     * @param int $paId
     * @param array $comboGroup the combination's rows in the grouping language
     * @param array $combinationsByLang rows of every combination per language
     * @param array $combinationImages the combination's own images
     * @param array $ctx the shop's context
     *
     * @return array<string, mixed>
     */
    private function combinationInShop(Product $shopProduct, $paId, array $comboGroup, array $combinationsByLang, array $combinationImages, array $ctx)
    {
        $productId = (int) $shopProduct->id;
        $shopId = $ctx['shop_id'];
        $shopLink = new Link(null, null);

        $defaultAttributes = [];
        foreach ($comboGroup as $combo) {
            $groupName = $combo['group_name'] ?? '';
            $attrName = $combo['attribute_name'] ?? '';
            if ($groupName && $attrName !== '') {
                $defaultAttributes[$groupName] = $attrName;
            }
        }

        $names = [];
        $links = [];
        $attributes = [];

        foreach ($ctx['enabled_languages'] as $iso) {
            $langId = isset($ctx['languages'][$iso]) ? $ctx['languages'][$iso] : null;
            if (!$langId) {
                continue;
            }

            $name = is_array($shopProduct->name) ? ($shopProduct->name[$langId] ?? reset($shopProduct->name)) : $shopProduct->name;

            $langAttributes = [];
            if (isset($combinationsByLang[$iso])) {
                foreach ($combinationsByLang[$iso] as $lc) {
                    if ((int) $lc['id_product_attribute'] === (int) $paId) {
                        $gn = $lc['group_name'] ?? '';
                        $an = $lc['attribute_name'] ?? '';
                        if ($gn && $an !== '') {
                            $langAttributes[$gn] = $an;
                        }
                    }
                }
            }

            $attrForSuffix = !empty($langAttributes) ? $langAttributes : $defaultAttributes;
            if (!empty($attrForSuffix)) {
                $name .= ' - ' . implode(' / ', array_values($attrForSuffix));
            }
            $names[$iso] = $name ?: '';

            $links[$iso] = $this->getProductLink($shopLink, $shopProduct, $langId, $shopId, $paId);

            $attributes[$iso] = !empty($langAttributes) ? $langAttributes : (!empty($defaultAttributes) ? $defaultAttributes : new stdClass());
        }

        if (!empty($combinationImages)) {
            $images = [];
            $imageTypeName = $this->getImageTypeName('large');
            foreach ($combinationImages as $img) {
                $images[] = $ctx['domain'] . '/img/p/' . $this->getImagePath($img['id_image']) . '-' . $imageTypeName . '.jpg';
            }
        } else {
            $images = $this->getProductImages($shopProduct, $ctx['domain']);
        }

        $stock = $this->getStockQuantity($productId, $shopId, $paId);

        // Empty PHP arrays serialize as JSON []; the API expects {} (dict).
        return [
            'names' => !empty($names) ? $names : new stdClass(),
            'links' => !empty($links) ? $links : new stdClass(),
            'attributes' => !empty($attributes) ? $attributes : new stdClass(),
            'prices' => $this->buildPriceEntries($shopProduct, $paId, $ctx['currencies'], $shopId),
            'availability_statuses' => $this->getAvailabilityStatus($shopProduct, $stock, $paId, $shopId),
            'stock_quantities' => $stock,
            'images' => array_values(array_unique($images)),
        ];
    }

    /**
     * @param int $paId
     * @param array $comboGroup the combination's rows in the grouping language
     * @param array<string, array> $perShop channel key => combinationInShop()
     * @param array $parentData the product's own payload
     *
     * @return array
     */
    private function formatCombination($paId, array $comboGroup, array $perShop, array $parentData)
    {
        $reference = '';
        if (!empty($comboGroup[0]['reference'])) {
            $reference = $comboGroup[0]['reference'];
        }

        // PrestaShop core has NO native max-per-order field, so this is a
        // placeholder that always emits null (= no limit) for every channel
        // unless a future custom field is added.
        $allMaxQty = [];
        foreach (array_keys($perShop) as $ck) {
            $allMaxQty[$ck] = null;
        }

        // Emporiqa stores a combination as a lean row: descriptions, categories
        // and brands come from the parent, and variation_attributes / is_parent
        // are fixed for a combination, so they are not sent. The product-level
        // flags are the parent's.
        $data = [
            'identification_number' => 'variation-' . $paId,
            'sku' => $reference ?: 'variation-' . $paId,
            'channels' => array_keys($perShop),
        ];
        foreach ($perShop as $channelKey => $shopData) {
            foreach ($shopData as $field => $value) {
                $data[$field][$channelKey] = $value;
            }
        }
        $data['max_order_quantities'] = $allMaxQty;
        foreach (['available_for_order', 'condition', 'is_virtual'] as $flag) {
            $data[$flag] = $parentData[$flag];
        }
        $data['parent_sku'] = $parentData['sku'];
        if (isset($parentData['sync_session_id'])) {
            $data['sync_session_id'] = $parentData['sync_session_id'];
        }

        return $data;
    }

    /**
     * Feature name => value. A feature with several values comes as one row
     * per value and is sent as one text, in the order the product page lists
     * them: PrestaShop 8 sorts them there, 9 already in its query. With "All
     * shops" or a shop group chosen, PrestaShop returns every row once per
     * shop, so each value is taken once.
     *
     * @param array $features Product::getFrontFeatures() rows
     *
     * @return array<string, string>
     */
    private static function featureMap(array $features)
    {
        $values = [];
        foreach ($features as $feature) {
            $name = $feature['name'] ?? '';
            $value = $feature['value'] ?? '';
            if ($name && $value !== '') {
                $values[$name][$value] = $value;
            }
        }

        return array_map(function (array $list) {
            if (version_compare(_PS_VERSION_, '9.0.0', '<')) {
                sort($list, SORT_NATURAL);
            }

            return implode(', ', $list);
        }, $values);
    }

    /**
     * The description, after the product page's Summary unless its text
     * already holds it.
     *
     * @param string $summary
     * @param string $description
     *
     * @return string
     */
    private static function withSummary($summary, $description)
    {
        $text = function ($html) {
            return preg_replace('/\s+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        };
        $summaryText = (string) $text($summary);
        if ($summaryText === '' || strpos((string) $text($description), $summaryText) !== false) {
            return $description;
        }

        return trim($summary . "\n" . $description);
    }

    /**
     * The combinations of every shop: PrestaShop returns only those of the
     * shop chosen in the back office, and what is not sent is deleted at the
     * end of a full sync. Which shop sells which is getCombinationShopIds().
     *
     * @param Product $product
     * @param int $langId
     *
     * @return array
     */
    private function getCombinations(Product $product, $langId)
    {
        return $this->channelResolver->inAllShops(function () use ($product, $langId) {
            return $product->getAttributeCombinations($langId);
        });
    }

    /**
     * The product's features. PrestaShop reads those of the chosen shop and
     * keeps the first answer for every shop, so they are read for all shops.
     *
     * @param Product $product
     * @param int $langId
     *
     * @return array
     */
    private function getFeatures(Product $product, $langId)
    {
        return $this->channelResolver->inAllShops(function () use ($product, $langId) {
            return $product->getFrontFeatures($langId);
        }) ?: [];
    }

    /**
     * The product's URL in one shop and language, as that shop's storefront
     * builds it: the product loaded in that language and shop (Link reads
     * the rewrite of a product loaded in all languages in the context
     * language), with its default category's rewrite in that shop, which
     * PrestaShop 8's default product route puts in the path ({category:/}).
     * Product sets that rewrite itself only when loaded in one language, and
     * from the context shop, so it is replaced; '' leaves the segment out.
     *
     * @param Link $link
     * @param Product $shopProduct the product loaded for $shopId
     * @param int $langId
     * @param int $shopId
     * @param int|null $paId a combination, for its own URL
     *
     * @return string
     */
    private function getProductLink(Link $link, Product $shopProduct, $langId, $shopId, $paId = null)
    {
        $key = (int) $shopProduct->id . '-' . (int) $shopId . '-' . (int) $langId;
        if (!isset($this->linkProducts[$key])) {
            $linkProduct = new Product((int) $shopProduct->id, false, (int) $langId, (int) $shopId);
            if (!Validate::isLoadedObject($linkProduct)) {
                $linkProduct = $shopProduct;
            }
            $linkProduct->category = $this->getCategoryRewrite((int) $linkProduct->id_category_default, (int) $langId, (int) $shopId);
            $this->linkProducts[$key] = $linkProduct;
        }

        return $link->getProductLink($this->linkProducts[$key], null, null, null, (int) $langId, (int) $shopId, $paId);
    }

    /**
     * A category's link_rewrite in one language and shop, '' when it has
     * none there: Category::getLinkRewrite reads the context shop and
     * caches without the shop.
     *
     * @return string
     */
    private function getCategoryRewrite($categoryId, $langId, $shopId)
    {
        if ($categoryId <= 0) {
            return '';
        }
        $key = $categoryId . '-' . $langId . '-' . $shopId;
        if (!isset(self::$categoryRewriteCache[$key])) {
            self::$categoryRewriteCache[$key] = (string) Db::getInstance()->getValue(
                'SELECT `link_rewrite` FROM `' . _DB_PREFIX_ . 'category_lang`'
                . ' WHERE `id_category` = ' . (int) $categoryId . ' AND `id_lang` = ' . (int) $langId
                . ' AND `id_shop` = ' . (int) $shopId,
            );
        }

        return self::$categoryRewriteCache[$key];
    }

    /**
     * The shops that sell each combination of the product (its
     * product_attribute_shop rows), with its minimum quantity there.
     *
     * @return array<int, array<int, int>> combination id => shop id => minimum
     */
    private function getCombinationShopIds($productId)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT pas.`id_product_attribute`, pas.`id_shop`, pas.`minimal_quantity` FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'product_attribute` pa ON pa.`id_product_attribute` = pas.`id_product_attribute`'
            . ' WHERE pa.`id_product` = ' . (int) $productId,
        );
        $shops = [];
        foreach ($rows ?: [] as $row) {
            $shops[(int) $row['id_product_attribute']][(int) $row['id_shop']] = (int) $row['minimal_quantity'];
        }

        return $shops;
    }

    /**
     * A product is as available as its most available combination.
     */
    private static function bestStatus($one, $other)
    {
        foreach (['available', 'backorder'] as $status) {
            if ($one === $status || $other === $status) {
                return $status;
            }
        }

        return 'out_of_stock';
    }

    private function getAvailabilityStatus(Product $product, $stock, $paId = null, $shopId = null)
    {
        if ($stock > 0) {
            return 'available';
        }
        // With its stock management off, PrestaShop sells everything.
        if (!Configuration::get('PS_STOCK_MANAGEMENT', null, null, $shopId)) {
            return 'available';
        }

        $outOfStockBehavior = $this->getOutOfStockBehavior((int) $product->id, $paId, $shopId);
        if ($outOfStockBehavior === 1) {
            return 'backorder';
        }
        if ($outOfStockBehavior === 2) {
            $globalAllow = (bool) Configuration::get('PS_ORDER_OUT_OF_STOCK', null, null, $shopId);

            return $globalAllow ? 'backorder' : 'out_of_stock';
        }

        return 'out_of_stock';
    }

    private function getOutOfStockBehavior($productId, $paId = null, $shopId = null)
    {
        if ($shopId === null) {
            $shopId = (int) $this->context->shop->id;
        }
        $sql = new DbQuery();
        $sql->select('out_of_stock');
        $sql->from('stock_available');
        $sql->where('id_product = ' . (int) $productId);
        $sql->where('id_product_attribute = ' . ($paId ? (int) $paId : 0));
        $sql->where('id_shop = ' . (int) $shopId);

        $result = Db::getInstance()->getValue($sql);

        // Fallback for shared stock (shop group level, where id_shop = 0)
        if ($result === false) {
            $sql2 = new DbQuery();
            $sql2->select('out_of_stock');
            $sql2->from('stock_available');
            $sql2->where('id_product = ' . (int) $productId);
            $sql2->where('id_product_attribute = ' . ($paId ? (int) $paId : 0));
            $sql2->where('id_shop = 0');
            $result = Db::getInstance()->getValue($sql2);
        }

        return $result !== false ? (int) $result : 2;
    }

    private function getStockQuantity($productId, $shopId, $paId = null)
    {
        // PrestaShop counts a pack from its own stock, from the products in
        // it or from both, as set for the pack and the shop.
        if (Pack::isPack((int) $productId)) {
            foreach ($this->channelResolver->eachShop([['shop_id' => $shopId]]) as $shop) {
                // These entries are of the shop asked before this one.
                Cache::clean('StockAvailable::getQuantityAvailableByProduct_*-0');

                return (int) Product::getQuantity((int) $productId, $paId ? (int) $paId : null);
            }
        }

        return (int) StockAvailable::getQuantityAvailableByProduct(
            (int) $productId,
            $paId ? (int) $paId : 0,
            (int) $shopId,
        );
    }

    private function getCategoryPaths(Product $product, $langId = null, $shopId = null)
    {
        $productId = (int) $product->id;
        if ($langId === null) {
            $langId = (int) Configuration::get('PS_LANG_DEFAULT');
        }
        if (!$shopId) {
            $shopId = (int) Configuration::get('PS_SHOP_DEFAULT');
        }

        $cacheKey = $productId . '-' . $shopId . '-' . $langId;
        if (isset(self::$categoryLangCache[$cacheKey])) {
            return self::$categoryLangCache[$cacheKey];
        }

        $categoryIds = Product::getProductCategories($productId);
        if (empty($categoryIds)) {
            self::$categoryLangCache[$cacheKey] = [];

            return [];
        }

        $paths = [];

        foreach ($categoryIds as $categoryId) {
            $catCacheKey = 'cat-' . (int) $categoryId . '-' . $shopId . '-' . $langId;
            if (isset(self::$categoryLangCache[$catCacheKey])) {
                $path = self::$categoryLangCache[$catCacheKey];
                if ($path !== '') {
                    $paths[] = $path;
                }
                continue;
            }

            // Look up the leaf node's tree position to walk the ancestor chain
            // via nleft/nright. Avoids relying on PrestaShop's Category object
            // which inherits the current request's shop context.
            $leaf = Db::getInstance()->getRow(
                'SELECT nleft, nright FROM ' . _DB_PREFIX_ . 'category WHERE id_category = ' . (int) $categoryId,
            );
            if (!$leaf) {
                self::$categoryLangCache[$catCacheKey] = '';
                continue;
            }

            $rows = Db::getInstance()->executeS(
                'SELECT cl.name FROM ' . _DB_PREFIX_ . 'category c'
                . ' INNER JOIN ' . _DB_PREFIX_ . 'category_lang cl'
                . '   ON c.id_category = cl.id_category'
                . '   AND cl.id_shop = ' . (int) $shopId
                . '   AND cl.id_lang = ' . (int) $langId
                . ' WHERE c.nleft <= ' . (int) $leaf['nleft']
                . '   AND c.nright >= ' . (int) $leaf['nright']
                . '   AND c.level_depth >= 2'
                . ' ORDER BY c.level_depth ASC',
            );

            $segments = [];
            if ($rows) {
                foreach ($rows as $row) {
                    if (!empty($row['name'])) {
                        $segments[] = $row['name'];
                    }
                }
            }

            $path = !empty($segments) ? implode(' > ', $segments) : '';
            self::$categoryLangCache[$catCacheKey] = $path;
            if ($path !== '') {
                $paths[] = $path;
            }
        }

        $result = array_values(array_unique($paths));
        self::$categoryLangCache[$cacheKey] = $result;

        return $result;
    }

    private function buildPriceEntries(Product $product, $paId = null, $currencies = null, $shopId = null, $isParent = false)
    {
        // The synced price is what an anonymous visitor in the shop's default
        // country pays, whoever's request runs the sync: one at the end of a
        // storefront request with a signed-in customer (their group discount,
        // their own negotiated price, their delivery country), or a CLI import
        // with no employee and no cart, where getPriceStatic throws.
        return $this->withPriceContext(
            new Customer(),
            new Country((int) Configuration::get('PS_COUNTRY_DEFAULT')),
            0,
            function () use ($product, $paId, $currencies, $shopId, $isParent) {
                if (!$this->showsPrice($product)) {
                    return [];
                }
                $managers = Shop::isFeatureActive() ? $this->setShopTaxes((int) $product->id) : [];
                try {
                    return $this->priceEntriesInContext((int) $product->id, $paId, $currencies, $shopId, $isParent);
                } finally {
                    foreach ($managers as $manager) {
                        $manager->tax_calculator = null;
                    }
                }
            },
        );
    }

    /**
     * PrestaShop reads the tax switch (PS_TAX) once per request: every shop is
     * then priced with or without taxes like the first one that asked. This
     * gives the product's tax managers the current shop's own calculator.
     *
     * @param int $productId
     *
     * @return TaxRulesTaxManager[] the managers to reset after pricing
     */
    private function setShopTaxes($productId)
    {
        $visitor = Address::initialize(null, true);
        $address = new Address();
        $address->id_country = (int) $visitor->id_country;
        $address->id_state = (int) $visitor->id_state;
        $address->postcode = $visitor->postcode;

        $managers = [];
        $ruleGroups = [
            (int) Product::getIdTaxRulesGroupByIdProduct($productId, $this->context),
            (int) Configuration::get('PS_ECOTAX_TAX_RULES_GROUP_ID'),
        ];
        foreach (array_unique($ruleGroups) as $ruleGroupId) {
            $manager = TaxManagerFactory::getManager($address, $ruleGroupId);
            // Another module can bring its own.
            if (!$manager instanceof TaxRulesTaxManager) {
                continue;
            }
            $managers[] = $manager;
            if (!Configuration::get('PS_TAX')) {
                $manager->tax_calculator = new TaxCalculator([]);
            } elseif (!$manager->getTaxCalculator()->taxes) {
                $manager->tax_calculator = $this->taxCalculator($address, $ruleGroupId);
            }
        }

        return $managers;
    }

    /**
     * TaxRulesTaxManager::getTaxCalculator() without its tax switch.
     *
     * @param Address $address
     * @param int $ruleGroupId
     *
     * @return TaxCalculator
     */
    private function taxCalculator(Address $address, $ruleGroupId)
    {
        $postcode = $address->postcode ?: 0;
        $key = $address->id_country . '-' . $address->id_state . '-' . $postcode . '-' . $ruleGroupId;
        if (isset(self::$taxCalculators[$key])) {
            return self::$taxCalculators[$key];
        }

        $zip = "'" . pSQL($postcode) . "'";
        $rules = Db::getInstance()->executeS(
            'SELECT tr.`id_tax`, tr.`behavior` FROM `' . _DB_PREFIX_ . 'tax_rule` tr'
            . ' JOIN `' . _DB_PREFIX_ . 'tax_rules_group` trg ON trg.`id_tax_rules_group` = tr.`id_tax_rules_group`'
            . ' WHERE trg.`active` = 1 AND tr.`id_tax_rules_group` = ' . (int) $ruleGroupId
            . ' AND tr.`id_country` = ' . (int) $address->id_country
            . ' AND tr.`id_state` IN (0, ' . (int) $address->id_state . ')'
            . ' AND (' . $zip . ' BETWEEN tr.`zipcode_from` AND tr.`zipcode_to`'
            . ' OR (tr.`zipcode_to` = 0 AND tr.`zipcode_from` IN (0, ' . $zip . ')))'
            . ' ORDER BY tr.`zipcode_from` DESC, tr.`zipcode_to` DESC, tr.`id_state` DESC, tr.`id_country` DESC'
        ) ?: [];

        // The most specific rule says how the taxes combine.
        $taxes = [];
        foreach ($rules as $rule) {
            $taxes[] = new Tax((int) $rule['id_tax']);
            if ((int) $rule['behavior'] === 0) {
                break;
            }
        }

        return self::$taxCalculators[$key] = new TaxCalculator($taxes, $rules ? (int) $rules[0]['behavior'] : 0);
    }

    /**
     * Whether the product page shows a price to the customer withPriceContext
     * set, as PrestaShop decides it: ProductPresentationSettings::shouldShowPrice()
     * and the product's own "Show price".
     *
     * @param Product $product loaded for the current shop
     *
     * @return bool
     */
    public function showsPrice(Product $product)
    {
        // null: not readable, which counts as shown.
        return !in_array($product->show_price, [false, 0, '0'], true)
            && Configuration::showPrices()
            && (!Configuration::get('PS_CATALOG_MODE') || Configuration::get('PS_CATALOG_MODE_WITH_PRICES'));
    }

    /**
     * Run $compute with prices as $customer sees them in $country.
     *
     * getPriceStatic reads the customer group (Group::getCurrent), the
     * customer-specific prices and the tax address from the GLOBAL context,
     * so they are swapped on the module's context, which is the instance
     * those reads resolve to, and always put back. The empty cart keeps the
     * customer's real cart (its quantities, its address) out of the prices.
     *
     * @param Customer $customer a new Customer() for a visitor
     * @param Country $country the tax and price-rule country
     * @param int $idAddress the customer's address in that country, 0 for none
     * @param callable $compute
     *
     * @return mixed what $compute returns
     */
    public function withPriceContext(Customer $customer, Country $country, $idAddress, callable $compute)
    {
        $context = $this->context;
        $saved = [$context->customer, $context->cart, $context->country, $this->taxAddressId];
        $context->customer = $customer;
        $context->cart = new Cart();
        $context->country = $country;
        $this->taxAddressId = (int) $idAddress;
        try {
            return $compute();
        } finally {
            [$context->customer, $context->cart, $context->country, $this->taxAddressId] = $saved;
        }
    }

    /**
     * Price entries, one per currency, under the context withPriceContext set.
     * current_price, regular_price and the tiers are what the shop displays
     * to the context's customer group: tax included unless the group shows
     * prices tax excluded.
     *
     * @param int $productId
     * @param int|null $paId
     * @param array|null $currencies
     * @param int|null $shopId
     * @param bool $isParent
     *
     * @return array
     */
    public function priceEntriesInContext($productId, $paId, $currencies, $shopId, $isParent)
    {
        if ($currencies === null) {
            $currencies = Currency::getCurrencies(true);
        }
        if (empty($currencies)) {
            $default = Currency::getDefaultCurrency();
            $currencies = $default ? [['id_currency' => $default->id, 'iso_code' => $default->iso_code]] : [];
        }

        $address = $this->taxAddressId ?: null;
        $useTax = Group::getPriceDisplayMethod((int) Group::getCurrent()->id) != PS_TAX_EXC;

        $entries = [];

        foreach ($currencies as $currency) {
            $iso = is_array($currency) ? $currency['iso_code'] : $currency->iso_code;
            $currId = (int) (is_array($currency) ? $currency['id_currency'] : $currency->id);

            // Per shop: a shop can have its own exchange rate.
            $currencyKey = $currId . '-' . (int) $shopId;
            if (!isset(self::$currencyObjCache[$currencyKey])) {
                self::$currencyObjCache[$currencyKey] = is_array($currency) ? new Currency($currId) : $currency;
            }
            $currencyObj = self::$currencyObjCache[$currencyKey];

            // Compute the price in THIS currency's own context. getPriceStatic
            // reads the currency from the context to (a) match currency-scoped
            // specific prices — a promo or price override set for one currency
            // only — and (b) convert the base price. Computing once in the
            // default currency and mathematically converting (the previous
            // approach) silently dropped currency-targeted promotions: the chat
            // would quote the undiscounted converted price.
            $priceContext = $this->context->cloneContext();
            $priceContext->currency = $currencyObj;

            // null: this combination has no row in this shop (a multi-shop store
            // that did not associate it here). The parent then shows the shop's
            // base price, as its storefront does (false = no combination impact);
            // a combination gets no price in this channel rather than a 0.
            $candidates = ($isParent && $paId) ? [$paId, false] : [$paId];
            $pricedPaId = $paId;
            $rawInc = null;
            $specificPrice = null;
            foreach ($candidates as $pricedPaId) {
                $rawInc = Product::getPriceStatic(
                    (int) $productId, true, $pricedPaId, 2, null, false, true, 1, false,
                    null, null, $address, $specificPrice, true, true, $priceContext,
                );
                if ($rawInc !== null) {
                    break;
                }
            }
            if ($rawInc === null) {
                continue;
            }
            $currentInc = (float) $rawInc;
            $currentExc = (float) Product::getPriceStatic(
                (int) $productId, false, $pricedPaId, 2, null, false, true, 1, false,
                null, null, $address, $specificPrice, true, true, $priceContext,
            );
            $current = $useTax ? $currentInc : $currentExc;
            $regular = (float) Product::getPriceStatic(
                (int) $productId, $useTax, $pricedPaId, 2, null, false, false, 1, false,
                null, null, $address, $specificPrice, true, true, $priceContext,
            );

            $entry = [
                'currency' => $iso,
                'current_price' => $current,
                'regular_price' => $regular,
            ];

            if (abs($currentInc - $currentExc) > 0.001) {
                $entry['price_incl_tax'] = $currentInc;
                $entry['price_excl_tax'] = $currentExc;
            }

            $tiers = $this->buildTierPrices($productId, $pricedPaId, $shopId, $currId, $priceContext, $current, $useTax);
            if (!empty($tiers)) {
                $entry['tier_prices'] = $tiers;
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * Map PrestaShop quantity-based specific prices (volume discounts) into the
     * `tier_prices` array the assistant uses to quote "from X; Y each at 10+".
     *
     * Only the tiers of the context withPriceContext set are exposed: its
     * customer (none for a visitor), that customer's group and its country,
     * scoped to this shop and currency, so a sync never carries a group- or
     * country-restricted B2B tier. Each tier's unit price is computed by
     * PrestaShop itself at the break quantity, with the same arguments as
     * `current_price` (tax as displayed, reductions on, the currency-scoped
     * context), so base and tier prices are comparable. Returns [] when the
     * product has no quantity discounts, leaving non-tiered payloads
     * byte-identical.
     *
     * @param int $productId
     * @param int|false|null $paId Combination id, null for the base product,
     *                             false for the base price without a combination
     * @param int|null $shopId
     * @param int $currId
     * @param Context $priceContext Currency-scoped context matching current_price
     * @param float $current The qty=1 price (to drop no-op tiers)
     * @param bool $useTax whether current_price includes tax
     *
     * @return array List of ['min_quantity' => int, 'price' => float]
     */
    private function buildTierPrices($productId, $paId, $shopId, $currId, $priceContext, $current, $useTax)
    {
        if (!SpecificPrice::isFeatureActive()) {
            return [];
        }

        $idShop = (int) ($shopId ?: $this->context->shop->id);
        $idCountry = (int) $this->context->country->id;
        $idGroup = (int) Group::getCurrent()->id;

        $discounts = SpecificPrice::getQuantityDiscounts(
            (int) $productId,
            $idShop,
            (int) $currId,
            $idCountry,
            $idGroup,
            // false = the product's own price, no combination: its tiers are the
            // product-wide rows only.
            $paId === false ? 0 : ($paId ? (int) $paId : null),
            false,
            (int) $this->context->customer->id,
        );

        if (empty($discounts)) {
            return [];
        }

        $decimals = (int) Configuration::get('PS_ROUND_TYPE') === Order::ROUND_ITEM ? 2 : 6;
        $tiers = [];
        $seen = [];
        foreach ($discounts as $row) {
            $fromQty = (int) $row['from_quantity'];
            if ($fromQty <= 1 || isset($seen[$fromQty])) {
                continue;
            }
            $seen[$fromQty] = true;

            // PrestaShop applies the break's tax, reduction type and date window
            // here, with the same arguments as current_price except the quantity
            // and the precision. The unit price has the precision the cart
            // multiplies by the quantity: 6 decimals when the shop rounds per
            // line or per total (50 x 17.925 = 896.25), the cent when it rounds
            // each item (50 x 17.93 = 896.50).
            $specificPrice = null;
            $unit = (float) Product::getPriceStatic(
                (int) $productId, $useTax, $paId, $decimals, null, false, true, $fromQty, false,
                null, null, $this->taxAddressId ?: null, $specificPrice, true, true, $priceContext,
            );

            // Defensive: getQuantityDiscounts already excludes out-of-window
            // breaks (it date-filters internally), and getPriceStatic also honors
            // the window, so any break that resolves to the qty=1 price isn't an
            // active discount. Drop those: a tier that doesn't actually change the
            // price is noise to the assistant.
            if ($unit > 0 && abs($unit - (float) $current) > 0.005) {
                $tiers[] = ['min_quantity' => $fromQty, 'price' => $unit];
            }
        }

        usort($tiers, function ($a, $b) {
            return $a['min_quantity'] - $b['min_quantity'];
        });

        return $tiers;
    }

    private function getProductBrand(Product $product)
    {
        $manufacturerId = (int) $product->id_manufacturer;
        if ($manufacturerId <= 0) {
            return '';
        }

        if (isset(self::$manufacturerCache[$manufacturerId])) {
            return self::$manufacturerCache[$manufacturerId];
        }

        $name = Manufacturer::getNameById($manufacturerId);
        $result = $name ?: '';
        self::$manufacturerCache[$manufacturerId] = $result;

        return $result;
    }

    private function getProductImages(Product $product, $domain = null)
    {
        $defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $images = Image::getImages($defaultLangId, (int) $product->id);
        $urls = [];

        $imageTypeName = $this->getImageTypeName('large');
        foreach ($images as $img) {
            $imageId = $img['id_image'];
            if ($domain) {
                $url = $domain . '/img/p/' . $this->getImagePath($imageId) . '-' . $imageTypeName . '.jpg';
            } else {
                $context = $this->context;
                $linkRewrite = is_array($product->link_rewrite)
                    ? ($product->link_rewrite[$defaultLangId] ?? reset($product->link_rewrite))
                    : $product->link_rewrite;
                $url = $context->link->getImageLink(
                    $linkRewrite,
                    (int) $product->id . '-' . $imageId,
                    $imageTypeName,
                );
                $url = (strpos($url, 'http') === 0) ? $url : 'https://' . $url;
            }
            $urls[] = $url;
        }

        return $urls;
    }

    /**
     * Convert image ID to file path segments (e.g. 123 → 1/2/3/123).
     */
    private function getImagePath($imageId)
    {
        $id = (string) $imageId;
        $parts = [];
        for ($i = 0; $i < strlen($id); ++$i) {
            $parts[] = $id[$i];
        }
        $parts[] = $id;

        return implode('/', $parts);
    }

    private function getImageTypeName($type)
    {
        if (isset(self::$imageTypeCache[$type])) {
            return self::$imageTypeCache[$type];
        }

        $name = ImageType::getFormattedName($type);
        self::$imageTypeCache[$type] = $name;

        return $name;
    }

    private function getVariationAttributeNames(array $groupedCombinations)
    {
        $names = [];
        $firstGroup = reset($groupedCombinations);
        if ($firstGroup) {
            foreach ($firstGroup as $combo) {
                $groupName = $combo['group_name'] ?? '';
                if ($groupName && !in_array($groupName, $names, true)) {
                    $names[] = $groupName;
                }
            }
        }

        return $names;
    }
}
