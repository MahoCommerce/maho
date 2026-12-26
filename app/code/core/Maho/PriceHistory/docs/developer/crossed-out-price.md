---
title: The crossed-out price
description: Show the crossed-out price of a product in a theme or a module, so that the price history can change it for the EU Omnibus Directive.
---

# The crossed-out price <span class="version-badge">v27.1+</span>

A store that records the [price history](../user-guide/price-history.md) crosses out the lowest price of the period before a reduction, not the regular price. Each template or export that shows an old price must ask the product for it.

## Read the price

```php
$crossedOutPrice = $product->getCrossedOutPrice();
$finalPrice = $product->getFinalPrice();

if ($crossedOutPrice !== null && $crossedOutPrice > $finalPrice) {
    $label = Mage::helper('catalog/product')->getCrossedOutPriceLabel($product);
    $percent = round(($crossedOutPrice - $finalPrice) / $crossedOutPrice * 100);
}
```

- `getCrossedOutPrice()` returns the regular price when the history is off. It returns `null` when the store must announce no reduction.
- Never show `getPrice()` as an old price, and never compute a discount from it.
- `getCrossedOutPriceLabel()` returns "Regular Price:", "Lowest price in the 30 days before the reduction:" or, for a short history, "Lowest recorded price before the reduction:".
- With the history in **record and report only** mode, the store keeps its own crossed-out price and the history still sets the reference row on the product. The notice then follows a reduced price without changing the crossed-out price or the discount. `Mage::helper('pricehistory')->isNoticeEnabled()` is true for both display modes when **Show the Lowest Price Notice** is on. When the history has no lowest price for the product yet, the notice shows its text without an amount, when **Show the Notice When No Lowest Price Is Known** is on.
- For a bundle, `getCrossedOutPrice()` returns `null` with the history on. Use `getCrossedOutMinimalPrice()` next to the lowest configuration price.

## Variants of a configurable product

```php
$prices = $product->getPriceModel()->getVariantCrossedOutPrices($product, $children);
```

The result is keyed by the ID of the variant. `null` means that the store must announce no reduction for the variant. The result is empty when the history is off, and then a variant crosses out the regular price of the parent plus its option prices. The storefront script reads the same values from `variantOldPrices` in the configuration of `Product.Config`.

## Update a theme

A theme with its own `catalog/product/price.phtml` must do two things:

1. Use `getCrossedOutPrice()` in place of `getPrice()` for the old price and the discount.
2. Tell the block that the template shows this price:

```php
<?php $this->setData('shows_crossed_out_price', true) ?>
```

The value counts for one render. Without this value, the store does not add the lowest price note.

## Events

| Event | Use |
|---|---|
| `catalog_product_reduction_ids_filter` | Dispatch it before you show a list of reduced products. The price history removes the products whose reduction the store hides. |
| `catalog_product_variant_crossed_out_prices` | Listen to it to set the crossed-out price of each variant in `transport`, under `prices`. |
| `catalog_product_customer_group_set_after` | Dispatch it after you set the customer group of a loaded product. The price history then sets the crossed-out price for that group. |
