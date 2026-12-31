---
title: Price history and reduced prices (EU Omnibus Directive)
description: Record the prices that shoppers see, and cross out the lowest price of the 30 days before a reduction, as the EU Omnibus Directive and ECJ C-330/23 require.
admin_pages: [catalog_pricehistory, catalog_product/edit, system_config/edit]
---

# Price history and reduced prices (EU Omnibus Directive) <span class="version-badge">v27.1+</span>

The `Maho_PriceHistory` module records the price that shoppers see for each product. When the store announces a reduction, it crosses out the lowest price of the period before the reduction, and it computes the discount from that price.

!!! info "Why this exists"
    The **EU Omnibus Directive (2019/2161)** added Article 6a to the Price Indication Directive. A shop that announces a price reduction must show the prior price: the lowest price that it applied in the **30 days** before the reduction. The **Court of Justice of the EU (case C-330/23, 26 September 2024)** decided that the announced reduction itself, for example a percentage, must be computed from that prior price. A separate notice next to a higher crossed-out price is not enough.

!!! warning "Not legal advice"
    Maho gives you a tool. Confirm the rules for each country where you sell with your own counsel.

## What the shopper sees

With the history on, a product with a special price or a catalog price rule shows:

| Situation | Crossed-out price | Discount badge |
|---|---|---|
| The final price is below the lowest price of the period | The lowest price of the period | Computed from the lowest price |
| The final price is not below the lowest price of the period | None | None |
| The history is shorter than the period | None, or the lowest recorded price (see [When the history is shorter than the period](#when-the-history-is-shorter-than-the-period)) | Same as the crossed-out price |

Example: a product costs €100 for months. On 1 March its special price is €90. On 10 March the special price goes down to €80. The page crosses out **€90**, not €100, and the badge shows **-11%**.

A notice follows the crossed-out price: **"Lowest price in the 30 days before the reduction: €90.00"**. When the history is shorter than the period, the notice is **"Lowest recorded price before the reduction"**, because the store cannot name 30 days. The notice has no amount for a product with options, because an option changes the crossed-out price on the page.

![A product page that crosses out €39.00, with the discount of 10 % and the notice about the lowest price of the 30 days before the reduction](images/price-history-storefront.webp)

The same price shows on the product page and its Markdown version, in the category and search lists, in widgets, in the related products, in the price alert and stock alert emails, in the RSS feed of special prices, in the product page script that updates the price when the shopper selects an option, in the [REST and GraphQL API](#api) and in the [Feed Manager](feed-manager.md) feeds.

## Enable the history

1. Go to **System > Configuration > Catalog > Catalog**.
2. Open **Price History and Reduced Prices (EU Omnibus Directive)**.
3. Set **Enable** to **Yes**. Set it for each store view that sells to the EU, or at the default scope.
4. Click **Save**.
5. Go to **System > Index Management** and reindex **Reference Prices**. The store records the current price of every product.

![The Price History and Reduced Prices section of the configuration, with Enable set to Yes](images/price-history-configuration.webp)

!!! tip "Fill the history first"
    With **Enable** on, the store hides almost every reduction until the history covers the period. To prevent this, set **Crossed-Out Price** to **Record and report only** for the first 30 days, then change it to **Cross out the lowest price of the period**. In these 30 days, the store keeps its regular crossed-out prices, and you stay responsible for them.

The history starts when you enable it. A product that is already reduced at that moment shows no crossed-out price until its final price changes, because the store does not know the price before the reduction. For any other product, the store shows no crossed-out price until the product has a full period of history, unless you change [When the History Is Shorter Than the Period](#when-the-history-is-shorter-than-the-period).

!!! tip
    Keep the **Product Prices** index on **Update on Save**. The history records a price when the price index changes. When the index waits for a manual update, the product page can show a price that the history does not have yet. The configuration page shows a warning in that case.

## Settings

| Setting | Scope | Default | What it does |
|---|---|---|---|
| **Enable** | Store view | No | Records the prices of the website of the store view and changes the prices that it shows. |
| **Period (days)** | Website | 30 | The number of days before a reduction in which the store finds the lowest price. The EU Omnibus Directive requires at least 30. The configuration page shows a warning for a shorter period. |
| **Customer Groups** | Website | NOT LOGGED IN, General | Select every group of consumers. The store records a history for each one. A group that you do not select, such as wholesale, keeps the regular crossed-out price, which the directive does not allow for consumers. |
| **Crossed-Out Price** | Store view | Cross out the lowest price of the period | **Cross out the lowest price of the period** changes the crossed-out price and the discount. **Record and report only** changes no price. It only fills the history and the report. |
| **When the History Is Shorter Than the Period** | Website | Show no crossed-out price | See below. |
| **Show the Lowest Price Notice** | Store view | Yes | Shows "Lowest price in the 30 days before the reduction" after a crossed-out price. |
| **Show the Amount in the Notice** | Store view | Yes | Adds the amount: "Lowest price in the 30 days before the reduction: €90.00". The Polish authority requires the amount in the notice. |
| **Show the Lowest Price Notice**, with **Record and report only** | Store view | No | Shows the same text, without an amount, under your own crossed-out price. See [The notice with Record and report only](#the-notice-with-record-and-report-only). |
| **Keep the History (days)** | Global | 365 | The store deletes older rows every night. It always keeps two periods, and the price in effect at the start of the kept history. |

A change of **Period (days)**, **Customer Groups** or **When the History Is Shorter Than the Period** marks the **Reference Prices** index as outdated. Until you reindex it, the store shows no crossed-out price on the websites that the change affects. With **Record and report only**, the store continues to show your own crossed-out price.

### When the history is shorter than the period

A product has a short history in the first days after you enable the history, and when it is new.

- **Show no crossed-out price**: the store shows only the final price. This is the safe choice.
- **Use the recorded part of the period**: the store crosses out the lowest price that it recorded. Some member states allow a shorter period for a product that is on the market for less than 30 days. Check the rule of your country before you use this choice.

### The notice with Record and report only

Use this notice when your regular price is already the lowest price of the period. For example, your ERP calculates it.

1. Set **Crossed-Out Price** to **Record and report only**.
2. Set **Show the Lowest Price Notice** to **Yes**.

The store shows **"Lowest price in the 30 days before the reduction."** under your crossed-out price. The notice has no amount. Your prices and your discount do not change.

!!! warning "You are responsible for this text"
    Maho does not calculate your crossed-out price. If it is higher than the lowest price of the period, it does not comply with the directive, even with the notice.

If a product has no lowest price in the history yet, the store shows the notice. This is normal in the first days after you enable the history.

The store hides the notice in these cases:

- The history has a lower price than your crossed-out price. To find these products, open the [Price Reductions](#price-reductions) report and look for **Yes** in **Regular Price Above the Lowest Price**.
- The history has a price for the product, but it does not have the current reduction yet.
- The **Reference Prices** index is outdated.
- The customer group of the shopper is not in **Customer Groups**.

For a **configurable product**, the store checks only the price of the parent. If an option changes the price, check the price of each variant yourself.

### Other announcements of a reduction

The directive applies to every announcement of a reduction, not only to the price.

- The **Catalog On Sale Products** widget and the RSS feed of special prices leave out a product whose reduction the store hides.
- A "Sale" category, a banner such as "Black Friday -30%" and the name of a catalog price rule that shoppers see are also announcements. The store cannot check them. Use the [Reductions](#price-reductions) report to find each hidden reduction, and remove the product from those places, or remove the reduction.
- A **coupon code for everyone**, such as "20% off with code XYZ", is also an announcement. The store does not record the price with a coupon, so it cannot check it. Compare the discount with the lowest price of the period yourself. The price with the code can also count as the lowest price for a later reduction.

## How the store finds the lowest price

- The store records the prices of the **product price index** for each website and each customer group in **Customer Groups**. These prices already include the dates of the special price and the catalog price rules.
- It adds a row only when a price changes. A product save, a mass update, an import, a catalog price rule and the nightly price reindex all update the index.
- A special price that starts or ends on a date changes the index at the nightly reindex. The history records the change at that time. Between midnight and that reindex, the page shows the new price with no crossed-out price.
- The reduction starts when the store starts to show the current final price below the regular price. A change of the regular price alone does not start a new reduction. The period is the number of days before that time, in UTC. The lowest price is the lowest final price that was in effect at any moment of the period, the price that was in effect when the period started included.
- When the store stops recording a website or a customer group, and a price changes in that time, the history of that product starts again. The history cannot show a price that the store did not record.
- A **configurable product** has a history for the price of the parent and for the price of each option. When the shopper selects a variant, the page crosses out the lowest price of that variant. It hides the crossed-out price, the discount and the notice when the store must announce no reduction for that variant. The history of a variant starts when its last option value appears on the product.
- When a website calculates its prices with a **currency rate** (**Catalog Price Scope** set to **Website**), a change of the rate changes the final price. For the history, this is a new price, so a running reduction can disappear. Set the prices of the website by hand to prevent this.
- A **bundle** crosses out the lowest price of its lowest configuration, next to the "From" price, while its **Special Price** runs. The price with the selected options shows no crossed-out price. Without the price history, a bundle never shows a crossed-out price.
- A **grouped product** shows no crossed-out price. Each product of a grouped product shows its own price box with its own history.

## The warning next to the special price

On the product edit page, a warning appears under **Special Price** when you type a price that gives no reduction today: a price that is not below the lowest price of the last 30 days, or any price while the history is shorter than the period. The warning names the website and the lowest price. You can still save the product. A special price that starts on a later date has another period, so look at the **Price History** tab when it starts. The warning does not appear for a bundle, whose special price is a percentage. It also does not appear with **Record and report only**, because the store then shows its regular crossed-out price.

![The Prices tab of a product, with a warning for each website under a special price of 45](images/price-history-warning.webp)

## Reports

### Price reductions

**Reports > Products > Price Reductions** lists each product, website and customer group whose final price is below its regular price. For each row:

- **Lowest Price of the Period** and **Crossed-Out Price**.
- **Rule Result**: **Allowed, from the lowest price**, **Not allowed: not below the lowest price**, **Not allowed: reduced since the history started** or **Not allowed: history shorter than the period**.
- For a bundle, **Final Price** is the lowest configuration price, and **Regular Price** is empty. The report does not list single variants of a configurable product.
- With **Record and report only**, **Rule Result** is what the rule allows. The store keeps its own crossed-out price.
- **Regular Price Above the Lowest Price**: **Yes** when the regular price is above the lowest price. Without the history, the store would cross out a price that the directive does not allow.

Click a row to open the **Price History** tab of the product. Export the list as CSV or Excel XML.

![Reports > Products > Price Reductions, with the Rule Result column](images/price-reductions-report.webp)

### Analytics

**Reports > Analytics** has the data **Price reductions**, with two ready-made reports: **Price reductions** and **Price reductions that are not allowed**. Group the reduced products by rule result, product type, website or customer group. It shows no price amounts, because the websites can have different currencies. The page about [report metrics](report-metrics.md#price-reductions) explains each metric.

### All recorded prices

**Reports > Products > Price History** lists every recorded row. To see the prices of one product, filter the **SKU** column. Export the list as CSV or Excel XML.

![Reports > Products > Price History, filtered by SKU](images/price-history-report.webp)

!!! warning "Export the history before you delete"
    The store deletes the history of a product, a website or a customer group when you delete that product, website or customer group. It also deletes the rows that are older than **Keep the History (days)**. If you need the history as evidence for a regulator, export it first.

### Product tab

The **Price History** tab of the product edit page shows, for each website and customer group:

- What the store shows now, for example "The rule allows the store to cross out €90.00, the lowest price of the period, next to €80.00."
- A chart of the last 90 days with the final price, the regular price and the lowest price of the period.
- The last 100 recorded rows.

![The Price History tab of a product, with what the store crosses out and a chart for each customer group](images/price-history-product-tab.webp)

The admin role needs the **Reports > Products > Price History** resource to see the tab.

## API

The product resource of the REST and GraphQL API has four fields:

| Field | Meaning |
|---|---|
| `referencePrice` | The price that the storefront crosses out next to `finalPrice`. It is absent (null) when the store announces no reduction. For a bundle, it goes next to `minimalPrice`. |
| `discountPercent` | The discount that the storefront shows, in percent of `referencePrice`. |
| `lowestPrice` | The lowest price of the period before the current price. |
| `lowestPricePeriodDays` | The length of the period, in days. It is absent when the history is off, or shorter than the period. |

Without the history, `referencePrice` is the regular price when the product has a reduction. The variants of a configurable product, the grouped products and the related, up-sell and cross-sell products have `referencePrice` too. A headless storefront must cross out `referencePrice`, never `price`.

Two endpoints are for admins and API tokens with the **Price History** permissions:

- `GET /api/rest/v2/products/{id}/price-history`: the recorded rows of a product, newest first.
- `GET /api/rest/v2/price-history/noncompliant-products`: the products whose regular price is above the lowest price of the period. The admin assistant can answer "which products do not comply with the Omnibus Directive" with it.

## Feeds

With the history on, the **regular price** of the [Feed Manager](feed-manager.md) is the price that the store crosses out. The default price fields of Google, Facebook, Bing, Pinterest, OpenAI, Idealo and Trovaprezzi then export the lowest price of the period as the price before the sale, and no sale price when the store hides the reduction. Each variant of a configurable product exports its own lowest price. A bundle exports no sale price.
