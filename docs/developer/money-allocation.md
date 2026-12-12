---
description: "Split an amount of money over lines or documents with Maho\\Money\\Allocator, so that the parts always add up to the amount and the same input always gives the same parts."
---

# Money allocation <span class="version-badge">v27.1+</span>

A total often goes over several lines or documents: a cart discount over the items, the tax of an order over its partial invoices, a fee over the rows. If each part is rounded alone, the parts can be one cent more or less than the total. `Maho\Money\Allocator` splits the total so that the parts always add up to it.

```php
use Maho\Money\Allocator;

$precision = $order->getOrderCurrency()->getPricePrecision();
$shares = Allocator::allocate($order->getDiscountAmount(), [
    $item1->getId() => $item1->getRowTotal(),
    $item2->getId() => $item2->getRowTotal(),
], $precision);
```

`$shares` has the same keys as the weights, in the same order. Allocate the base currency amount in a separate call, with its own total and its own weights. Do not convert the parts of one currency into the other.

## How the split works

`allocate()` does these steps:

1. It rounds the total half up to the precision, the same as `Mage_Core_Model_Store::roundPrice()`.
2. It gives each key its share of the total, in proportion to its weight, rounded down.
3. It gives the units that are left, one at a time, to the keys with the largest fractions. When two fractions are equal, the key that comes first in the weights wins.

The method keeps no state between calls. A second collection of the totals, or a change of currency, gives the same parts for the same input.

| Total  | Weights     | Parts                    |
|--------|-------------|--------------------------|
| 1.00   | `[2, 3, 1]` | `[0.33, 0.50, 0.17]`     |
| 1.00   | `[1, 1, 1]` | `[0.34, 0.33, 0.33]`     |
| -1.00  | `[2, 3, 1]` | `[-0.33, -0.50, -0.17]`  |
| 0.00   | `[0, 0]`    | `[0.00, 0.00]`           |

## Rules for the input

- A weight must be a finite number of zero or more. A key with a weight of zero gets zero.
- A negative total gives negative parts: the method splits the absolute value and puts the sign back on each part.
- A total that rounds to zero gives zero parts, also when every weight is zero.
- Any other total needs at least one weight above zero.

Any other input throws an `InvalidArgumentException`. This is an error in the code that calls the method, so do not catch it.

## The precision

Get the precision from the currency with `Mage_Directory_Model_Currency::getPricePrecision()`, not from a constant. Each currency uses 2 decimals today, the same as `roundPrice()`. When the precision changes for a currency, `getPricePrecision()` and `roundPrice()` change together, and the callers of the allocator get the change.

## Split over partial documents

To split an order amount over its invoices or credit memos, allocate from the amount that no earlier document took. Use two weights: the quantity of this document, and the quantity that is left after it. Keep the first part.

```php
[$share] = Allocator::allocate($orderAmount - $amountOfEarlierDocuments, [$qty, $qtyLeftAfter], $precision);
```

For the document that takes the last quantity, the second weight is zero. So that document gets all of the amount that is left, and the documents add up to the order.

The allocator splits money with the `brick/money` library, in exact decimals. Call `Maho\Money\Allocator`, not the library: the class converts the floats of Maho and keeps the keys.
