# Google Shopping Feed

<p>
  <picture>
    <source media="(prefers-reduced-motion: no-preference)" srcset="docs/images/google-shopping-feed-hero.svg">
    <img src="docs/images/google-shopping-feed-hero.png" alt="An XML feed lists a trainer and a daypack beside a shopping bag with a price tag" width="1280">
  </picture>
</p>

[![Test Extension](https://github.com/run-as-root/Magento-2-Google-Shopping-Feed/actions/workflows/test_extension.yml/badge.svg)](https://github.com/run-as-root/Magento-2-Google-Shopping-Feed/actions/workflows/test_extension.yml)
[![Packagist](https://img.shields.io/packagist/v/run_as_root/ext-magento2-google-shopping-feed?label=Packagist)](https://packagist.org/packages/run_as_root/ext-magento2-google-shopping-feed)

Export products from Magento 2 or Mage-OS to Google Shopping. Each enabled store view gets its own XML feed. Choose the categories to include and list configurable products as individual variants or a single parent product.

## Installation

```sh
composer require run_as_root/ext-magento2-google-shopping-feed
bin/magento setup:upgrade
```

## Generate your first feed

1. Open **Stores → Configuration → run_as_root → Product Feed Exporter**.
2. Enable the exporter and select at least one category in **Category Whitelist**. An empty selection produces an empty feed.
3. Save the configuration, refresh the configuration cache and run the export from the Magento root.

<p><img src="docs/images/admin-configuration.png" alt="Product Feed Exporter settings in the Magento Admin with the exporter enabled, a two-hour cron schedule and Default Category selected in the Category Whitelist" width="900"></p>

```sh
bin/magento cache:clean config
bin/magento run_as_root:product-feed:execute
```

Look in `pub/media/run_as_root/feed/` for `{website_code}_store_{store_code}_feed.xml`. For the default website and store view, open `/media/run_as_root/feed/base_store_default_feed.xml` on your storefront and check the product links and prices before submitting the URL to Google Merchant Center.

Each product becomes an `<item>`. This one has a special price and table rate shipping for Germany and Austria:

```xml
<item>
    <g:id><![CDATA[RAR-MUG]]></g:id>
    <g:title><![CDATA[Enamel Camp Mug]]></g:title>
    <g:description><![CDATA[Enamel steel mug for 350 ml of coffee, light enough for the trail.]]></g:description>
    <g:link><![CDATA[https://shop.example/default/enamel-camp-mug.html]]></g:link>
    <g:image_link><![CDATA[https://shop.example/media/catalog/product/cache/74c1057f7991b4edb2bc7bdaa94de933/m/u/mug_1.jpg]]></g:image_link>
    <g:availability><![CDATA[in_stock]]></g:availability>
    <g:product_type><![CDATA[Office & Kitchen]]></g:product_type>
    <g:price><![CDATA[19.00 EUR]]></g:price>
    <g:sale_price><![CDATA[15.00 EUR]]></g:sale_price>
    <g:mpn><![CDATA[RAR-MUG]]></g:mpn>
    <g:item_group_id><![CDATA[RAR-MUG]]></g:item_group_id>
    <g:shipping>
        <g:country><![CDATA[AT]]></g:country>
        <g:price><![CDATA[7.90 EUR]]></g:price>
    </g:shipping>
    <g:shipping>
        <g:country><![CDATA[DE]]></g:country>
        <g:price><![CDATA[4.90 EUR]]></g:price>
    </g:shipping>
</item>
```

Magento cron refreshes the feeds every two hours by default. Change **Cron Schedule** at the **Default Config** scope.

## Inventory System Compatibility

This module automatically detects and supports both inventory systems:

- **Multi Source Inventory (MSI)**: If MSI modules are installed, the module will use the MSI system for stock management
- **Legacy Catalog Inventory**: If MSI is not available, the module automatically falls back to the legacy catalog inventory system

**MSI Support (Optional)**:
If you want to use MSI features, install the MSI modules:
```
composer require magento/module-inventory-sales magento/module-inventory-sales-api
```

The module will automatically detect MSI availability and use the appropriate inventory system without any configuration changes.

## Features

### Prices

- `g:price` is the regular price (`price` attribute) of the product.
- `g:sale_price` is the final price a guest pays for one item (special price, tier price for quantity 1 and catalog price rules for the NOT LOGGED IN customer group and the store's website). It is only exported when it is still lower than the regular price after currency conversion and rounding.
- Both use the price as entered in the catalog (no tax adjustments) and are converted once from the base currency into the store view currency.
- Configurable products exported as parents use the prices of their cheapest enabled and salable child (on equal final prices, the one with the lower regular price). If no child is salable, all enabled children are considered. Grouped and bundle products are exported as their child products, each with its own prices.
- `g:sale_price_effective_date` is not exported, so Google applies the sale price immediately. The feed is regenerated on every run, so ended sales disappear with the next run.

### Feed contents and refreshes

Each enabled store view gets an [RSS 2.0 feed](https://support.google.com/merchants/answer/14987622?hl=en) with its store name and storefront URL. Product links and category paths use that view’s values. Additional images exclude the base image and hidden gallery entries, including images inherited from a configurable parent.

**Category Whitelist** includes the selected categories and their descendants. **Category Blacklist** removes a category even if you selected both it and its parent. A product assigned to another included category can still appear.

One **Cron Schedule** under **Default Config** applies to all enabled store views. You can enable individual views even when the exporter is disabled at the default scope.

The CLI reports the number of files written. If every view is disabled, the command reports a skipped export and exits successfully. An enabled view with no selected categories writes a file with zero products.

## Technical Specification

### Commands

| group | command | description |
|:------|:--------|:------------|
| run_as_root | `run_as_root:product-feed:execute` | Generates feeds for all enabled store views. |

### Crons

| group | cronjob | description |
|:------|:--------|:------------|
| default | `run_as_root_product_feed_exporter_cron` | Uses `run_as_root_product_feed/general/cron_schedule` (every two hours by default). |

### Data providers

#### `\RunAsRoot\GoogleShoppingFeed\DataProvider\AttributesConfigListProvider`
Builds the list of `AttributeConfigData` objects from `AttributesToImportEnumInterface::ATTRIBUTES`. Each object pairs a product attribute with the handler that supplies its feed value.

#### `\RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlerProvider`
Resolves the handler for an `AttributeConfigData` object.

#### `\RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\AttributeHandlerInterface`
Each handler implements `get(Product $product)` to return the value for one feed attribute.

### Services

#### `\RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedService`
Runs the exporter for each store view under that view's environment.

#### `\RunAsRoot\GoogleShoppingFeed\Service\GenerateFeedForStore`
Skips disabled store views. For each enabled view, `ProductsCollectionProvider` loads products in batches and `ProductToFeedAttributesRowMapper` collects their feed values. `ArrayToXmlConverter` turns the rows into a single XML document.

## Configuration

| tab     | group   | section               | field                 |
|:--------|:--------|:----------------------|:----------------------|
| run_as_root | general | Product Feed Exporter | Enable                |
| run_as_root | general | Product Feed Exporter | Cron Schedule         |
| run_as_root | general | Product Feed Exporter | Category Whitelist    |
| run_as_root | general | Product Feed Exporter | Category Blacklist    |
| run_as_root | general | Product Feed Exporter | Configurable Products Export |

### Configurables Export Options

Use **Configurable Products Export** to choose how the feed represents variants.

- **Child Products (Variants)** (default): Exports every enabled child product of a configurable product as a variant, regardless of the child's visibility. The link points to the parent product and `item_group_id` is the parent SKU
- **Only Parent Products**: Exports the configurable product itself, never its children, with aggregated data:
  - Price / Sale Price: Regular and final price of the enabled and salable child with the lowest final price
  - Stock Status: In-stock if at least one child is available
  - Images: Uses the configurable product's base image
  - Skips configurable products with no available children

You can change this setting per store view. In child mode, each [variant link](https://support.google.com/merchants/answer/6324507?hl=en) opens the parent page with the advertised options selected. Magento swatches use attribute codes in the query string and dropdowns use attribute IDs in the URL fragment. If you use a custom storefront, check that it selects the right options and price when you open a feed link.

A configurable product is an **exportable parent** in a store view when it is enabled, visible individually (Catalog, Search, or Catalog + Search) and assigned to the store view's website.

- Children (simple or virtual) of an exportable parent are exported only through that parent, according to the setting above. They are not exported when the parent itself is not in the feed, for example when it is not assigned to an exported category. The link, `item_group_id` and fallback image come from the parent the child is exported with.
- Children of configurable products that are not exportable parents are treated like any other product.
- All other products, including children of grouped and bundle products, are exported only when they are visible individually, because products that are "Not Visible Individually" have no product page to link to. They are linked to their own product page.
- Children of grouped and bundle products that are also children of an exportable parent get that configurable product's link and `item_group_id`.

Status and visibility are read from the store view value, falling back to the default (All Store Views) value.


## Shipping
The `shipping` attribute is exported from the Magento table rate carrier (`Stores > Configuration > Sales > Delivery Methods > Table Rates`):
* Nothing is exported when the table rate carrier is disabled, and nothing for virtual and downloadable products.
* Each product gets the rate that checkout charges for a cart holding only that product: the table rate row with the highest condition value up to the product's price in a one-item guest cart (`package_value`, `package_value_with_discount`: special price, tier price for a quantity of 1 and catalog price rules of the NOT LOGGED IN group), weight (`package_weight`) or a quantity of 1 (`package_qty`), plus the configured handling fee. Only rows of the store's website are used. Configurable products use the weight of their heaviest enabled child and the price of their cheapest enabled child.
* Rates are exported for the allowed countries of the store, limited to the carrier's "Ship to Specific Countries" when that is set.
* One `<g:shipping>` is exported per country, plus one with `<g:region>` per region that has its own rate. Regions are exported only for countries whose Magento region codes are ISO 3166-2 codes (AU, BE, BR, CA, CH, MX, RO, US); region rows of other countries are not exported separately; instead the country gets the highest of its own rate and those region rates, so no region is under-quoted. A country without its own matching rate is not exported. Rows for specific ZIP codes are skipped. Rows for all countries (`*`) apply to every country, with lower priority than country rows, as in checkout.
* Google accepts at most 100 `<g:shipping>` entries per product. When a product would get more, all rates that come from `*` rows are left out (rates from country rows are kept, cut at 100 if they alone exceed it) and a warning is logged once per store. Add table rate rows for your main countries, or set up shipping in the Merchant Center account, to avoid this.
* This is a single-item cart estimate and Google uses it instead of the account shipping settings. If shipping depends on the cart total or weight of multi-item orders, consider leaving the `shipping` attribute out and setting up order-price or weight-based rates in the Merchant Center account shipping settings instead.

Known limitations:
* `package_value` conditions are matched against the product's price excluding cart price rules. With tax-inclusive catalog prices, checkout compares the tax-excluded subtotal instead, so a product close to a tier boundary can get a different tier.
* Cart price rules (free shipping, free method weight, discounts) are not applied: the feed shows the table rate without them, which may over-quote.
* When the winning rate of a region has a negative price (checkout then offers no table rate there), the region is skipped, so Google applies the country rate to that region.

## Extensability points
### Add new attribute to feed
1. Create new attribute data provider. @see interface `\RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\AttributeHandlerInterface`.
2. Add configuration for new attribute in `\RunAsRoot\GoogleShoppingFeed\Enum\AttributesToImportEnumInterface::ATTRIBUTES`.

### Use a custom shipping data source
The `shipping` attribute only reads the `shipping_tablerate` table. To feed shipping costs from another source (Colissimo, GLS, ...), add a DI `<preference>` for `\RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers\ShippingProvider` pointing to your own class implementing `AttributeHandlerInterface`. Its `get(Product $product)` must return a list of `['country' => 'DE', 'price' => '12.00 EUR']` entries, optionally with a `'region' => 'BY'` key (ISO 3166-2 subdivision code without the country prefix), which is exported as `<g:region>`.

## Google Shopping Feeds Grid

Open **Marketing → run_as_root → Google Shopping Feed** to view the feed grid. It lists each store view’s feed with its file path, the public URL to submit to Google Merchant Center and the time it was last generated. You can also find the XML files in `pub/media/run_as_root/feed/`.

<p><img src="docs/images/admin-feed-grid.png" alt="Google Shopping Feeds grid in the Magento Admin listing the feeds of the default and German store views with path, link for Google, last generated time and store view" width="900"></p>

## Testing

The [Test Extension workflow](.github/workflows/test_extension.yml) runs the unit suite in `src/Test/Unit`. Graycore’s Check Extension workflow compiles the module and runs the [integration tests](Test/Integration) against the supported Magento versions.

To run the export test locally, install the module in a Magento checkout configured for integration tests with a dedicated test database. From `dev/tests/integration`, run

```sh
../../../vendor/bin/phpunit -c phpunit.xml.dist ../../../vendor/run_as_root/ext-magento2-google-shopping-feed/Test/Integration
```
