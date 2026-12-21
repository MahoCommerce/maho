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
- `getCrossedOutPriceLabel()` returns "Regular Price:" or "Lowest price in the 30 days before the reduction:".

## Update a theme

A theme with its own `catalog/product/price.phtml` must do two things:

1. Use `getCrossedOutPrice()` in place of `getPrice()` for the old price and the discount.
2. Tell the block that the template shows this price:

```php
<?php $this->setData('shows_crossed_out_price', true) ?>
```

The block keeps its data between two products, so set the value to `false` at the start of the template. Without this value, the store does not add the lowest price note.

## Events

| Event | Use |
|---|---|
| `catalog_product_reduction_ids_filter` | Dispatch it before you show a list of reduced products. The price history removes the products whose reduction the store hides. |
| `catalog_product_customer_group_set_after` | Dispatch it after you set the customer group of a loaded product. The price history then sets the crossed-out price for that group. |
