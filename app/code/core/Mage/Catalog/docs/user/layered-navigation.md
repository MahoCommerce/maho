---
description: How layered navigation filters combine values, exclude values and order the values.
admin_pages: [catalog_product_attribute]
---

# Layered Navigation Filters

A layered navigation filter is the attribute filter in the left column of a category or search
result page, such as Color, Brand or Connectivity. This page explains the settings of one filter.
The settings are in **Catalog > Attributes > Manage Attributes**, in the **Properties** tab of a
product attribute.

The filter settings appear for the **Dropdown** and **Multiple Select** input types. The attribute
must also be **Filterable** in layered navigation.

## Filter logic

**Filter Logic** decides which products the selected values of a filter keep.

- **Any Selected Value** is the default. A product with any selected value matches. "Nike or
  Adidas" shows both brands.
- **Every Selected Value** requires every selected value. "Bluetooth and USB-C" shows only
  products that have both. This option needs **Allow Multiple Selections in Layered
  Navigation**. If you turn that setting off, the filter changes to **Any Selected Value**.
- **Exclude Selected Values** removes the products that have a selected value. The filter says
  "Select values to exclude", and the active filters block shows a crossed circle before an
  excluded value. It works with one value, and with several values when **Allow Multiple Selections** is on.

A Dropdown attribute on simple products holds one value, so **Every Selected Value** with two
values returns no products. Use it for Multiple Select attributes and for configurable products
whose children carry different values.

The logic between different filters is always AND. A product must match the selected color and
the selected brand.

## Order the values

**Filter Values Order** sets the order of the values inside the filter.

- **Position** keeps the order of the attribute options.
- **Name** sorts the values with the store locale's collation, and numbers sort naturally.
- **Product Count** puts the values with the most products first. Values with the same count keep
  the attribute option order.

## Counts

The number next to a value depends on the Filter Logic.

- With **Any Selected Value**, a value counts the products that have it among the results of the
  other filters. The selected values are in the active filters block.
- With **Every Selected Value**, a value counts the products that have it together with the
  selected values: the products that stay after the click. With **Filterable (with results)**, a
  value that no product has together with the selection does not show. **Filterable (no
  results)** shows it with a count of 0.
- With **Exclude Selected Values**, a value counts the products that have it among the current
  results: the products that the click removes.

The count obeys **Display Product Count** in **System > Configuration > Catalog > Catalog >
Layered Navigation**.

## SEO

A filtered page is `NOINDEX,FOLLOW` and filter links carry `rel="nofollow"` by default. **Every
Selected Value** and **Exclude Selected Values** multiply the possible filter combinations, so
keep **Maximum Selected Filters** in **System > Configuration > Catalog > Catalog > Layered
Navigation** at a value that fits the store. A request that selects more values than the limit
gets a 404 page.

## Limits

- The settings apply to attribute filters. The price and category filters keep their own
  behavior.
