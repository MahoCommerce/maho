---
description: How layered navigation filters combine values, exclude values, order the values and show them as a list or as checkboxes.
admin_pages: [catalog_product_attribute]
---

# Layered Navigation Filters

A layered navigation filter is the attribute filter in the left column of a category or search
result page, such as Color, Brand or Connectivity. This page explains the settings of one filter.
The settings are in **Catalog > Attributes > Manage Attributes**, in the **Properties** tab of a
product attribute.

The filter settings appear for the **Dropdown** and **Multiple Select** input types. The attribute
must also be **Filterable** in layered navigation.

## Combine values with OR or AND

**Filter Logic** decides what happens when a shopper selects more than one value of the same
filter.

- **Logical OR** is the default. A product with any selected value matches. "Nike or Adidas"
  shows both brands.
- **Logical AND** requires every selected value. "Bluetooth and USB-C" shows only products that
  have both. AND needs **Allow Multiple Selections in Layered Navigation**.

A Dropdown attribute on simple products holds one value, so AND with two values returns no
products. AND is useful for Multiple Select attributes and for configurable products whose
children carry different values.

The logic between different filters is always AND. A product must match the selected color and
the selected brand.

## Exclude selected values

**Exclude Selected Values** turns the filter around. A product with a selected value is removed
from the result. The active filters block marks the value with "not", for example "not
Bluetooth".

Excluding works with one value or with several values when **Allow Multiple Selections** is on.
It cannot be combined with **Logical AND**.

## Order the values

**Filter Values Order** sets the order of the values inside the filter.

- **Position** keeps the order of the attribute options.
- **Name** sorts the values with the store locale's collation, and numbers sort naturally.
- **Product Count** puts the values with the most products first. Values with the same count keep
  the attribute option order.

## Show a list or checkboxes

**Filter Display** sets how the values show.

- **List** shows one link per value. This is the default.
- **Checkboxes** shows a form with a checkbox per value and an **Apply** button. A shopper can
  select several values and apply them together, without JavaScript. Checkboxes need **Allow
  Multiple Selections in Layered Navigation**.

The checkbox form shows only the values that fit the remaining **Maximum Selected Filters**
budget. A shopper who wants a hidden value removes a selected value first, then the form shows
more.

The active filters block always shows the applied values, so a shopper can remove one value
without opening the filter again.

## Counts

The number next to a value is the number of products that the value adds to the current result.

- With OR, every remaining value counts against the other filters. The selected values are
  already in the active filters block.
- With AND, a value counts only if products have it together with the selected values. With
  **Filterable (with results)**, a value that cannot join the selection does not show;
  **Filterable (no results)** keeps it with a count of 0.
- With excluding, a value counts only among the products that the excluded values left.

The count obeys **Display Product Count** in **System > Configuration > Catalog > Catalog >
Layered Navigation**.

## SEO

A filtered page is `NOINDEX,FOLLOW` and filter links carry `rel="nofollow"` by default. AND and
excluding multiply the possible filter combinations, so keep **Maximum Selected Filters** in
**System > Configuration > Catalog > Catalog > Layered Navigation** at a value that fits the
store. The checkbox form keeps a normal submission inside the limit. A request that still selects
more values than the limit gets a 404 page.

## Limits

- The settings apply to attribute filters. The price and category filters keep their own
  behavior.
- Color and size swatches keep their own template. A theme that overrides the swatch filter
  template must skip items with `getIsSelected()`, as the stock template does.
- A theme that overrides the checkbox filter template must keep the checked state and the
  remaining-budget limit. The stock list template receives no selected items, so it needs no
  change.
