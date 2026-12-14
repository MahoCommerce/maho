---
description: "Split an amount of money over lines or documents with Maho\\Money\\Allocator, so that the parts always add up to the amount and the same input always gives the same parts."
---

# Money allocation <span class="version-badge">v27.1+</span>

A total often goes over several lines: a fixed cart discount over the items, a discount over the fixed product taxes of a row. If each part is rounded alone, the parts can be one cent more or less than the total. `Maho\Money\Allocator` splits the total so that the parts always add up to it.

```php
use Maho\Money\Allocator;

$shares = Allocator::allocate($order->getDiscountAmount(), [
    $item1->getId() => $item1->getRowTotal(),
    $item2->getId() => $item2->getRowTotal(),
], $order->getStore()->getPricePrecision());
```

`$shares` has the same keys as the weights, in the same order. Allocate the base currency amount in a separate call, with its own total and its own weights. Do not convert the parts of one currency into the other.

## How the split works

`allocate()` does these steps:

1. It rounds the total half up to the precision, the same as `Mage_Core_Model_Store::roundPrice()`.
2. It gives each key its share of the total, in proportion to its weight, rounded down.
3. It gives the units that are left, one at a time, to the keys with the largest fractions. When two fractions are equal, the key that comes first in the weights wins.

The allocator splits money with the `brick/money` library, in exact decimals. Call `Maho\Money\Allocator`, not the library: the class converts the floats of Maho and keeps the keys.

The method keeps no state between calls. A second collection of the totals, or a change of currency, gives the same parts for the same input.

| Total  | Weights     | Parts                    |
|--------|-------------|--------------------------|
| 1.00   | `[2, 3, 1]` | `[0.33, 0.50, 0.17]`     |
| 1.00   | `[1, 1, 1]` | `[0.34, 0.33, 0.33]`     |
| -1.00  | `[2, 3, 1]` | `[-0.33, -0.50, -0.17]`  |

## Rules for the input

- A weight must be a finite number. A key with a weight of zero gets zero.
- A negative total gives negative parts: the method splits the absolute value and puts the sign back on each part.
- With negative weights, the positive weights and the negative weights each get their exact share of the total. Then each share is split over its own weights. A total of 3.00 over `[2, -1]` gives `[6.00, -3.00]`.
- When the weights add up to zero, the last weight gets the total.
- A total that rounds to zero gives zero parts, and no weights give no parts.

Other input, such as an infinite weight, throws an exception of `brick/math`. This is an error in the code that calls the method, so do not catch it.

## The precision

Pass `Mage_Core_Model_Store::getPricePrecision()` of the store that the amounts belong to. `roundPrice()` uses the same precision, so the parts agree with the totals of the store. The precision is 2 by default.

## Rounding a sum of floats

A sum of float amounts can miss a half cent by a tiny error: 0.95 + 1.045 is 1.9949999999999999 in PHP, and `round()` gives 1.99. `Allocator::round()` first rounds to 8 decimals, which removes that error, then rounds half up to the precision, so the same sum gives 2.00. `allocate()` rounds its total the same way. Round a sum of exact tax amounts with `Allocator::round()`, not with `round()`, when the result must agree with another rounding of the same amounts.

## When to use it

Use the allocator when the code knows the total and all the weights before it rounds anything. Core uses it for the total based tax calculation, where the taxes of each rate add up to the tax of their sum, for the discount and the gross of the fixed product taxes on sales documents, and for a fixed cart discount when the capacity of each line is known. The tax collectors first compute the exact tax of every item, then round each rate as one group, then apply the rounded taxes.

Do not use it in these cases:

- **One share of an amount.** An invoice or a credit memo takes its share of the amount that earlier documents left: `$store->roundPrice($remaining / $availableQty * $qty)`. The last document takes all of the rest. A split into "this document" and "the rest" keeps only one part, so the allocator adds nothing.
- **Amounts that the code produces one at a time.** The percent discounts run the rules of each item in a chain: the limit of a rule is the price minus the rounded discount of the rule before it. They keep a running rounding that starts again on each collection.
