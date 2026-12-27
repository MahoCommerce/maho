---
title: Feed Manager
description: Export your Maho product catalog to Google Shopping, Facebook, Pinterest, Idealo and more with visual mapping builders and automated feed scheduling.
---

# Feed Manager <span class="version-badge">v26.3+</span>

---

## 1. Introduction

Welcome to **Maho FeedManager** - a powerful module for exporting your product catalog to shopping platforms and marketplaces. Whether you're selling on Google Shopping, Facebook, Pinterest, or regional platforms like Idealo and Trovaprezzi, FeedManager makes it easy to create, customize, and automate your product feeds.

### Supported Platforms

| Platform | Format |
|---|---|
| **Google Shopping** | XML (Atom) |
| **Google Local Inventory** | XML or CSV |
| **Facebook / Meta** | XML or CSV |
| **Bing Shopping** | XML or CSV |
| **Pinterest** | XML or CSV |
| **Idealo** | CSV (EU markets) |
| **Trovaprezzi** | XML (Italy) |
| **OpenAI Commerce** | JSONL or CSV |
| **Custom** | XML, CSV, JSON, or JSONL |

### Key Features

- **Visual Mapping Builders** - Drag-and-drop interface for XML, CSV, and JSON feeds
- **Category Taxonomy Mapping** - Map store categories to platform taxonomies (e.g., Google Product Categories)
- **Dynamic Rules** - Conditional logic for computed values (price tiers, stock labels, etc.)
- **Configurable Variant Handling** - "Use Parent" attribute resolution lets simple children of configurables inherit values from the parent (bundle, grouped, virtual, and downloadable products are exported as standalone entries)
- **Transformers** - Modify data on-the-fly (price adjustments, text formatting)
- **Formats & Regional Settings** - Per-feed price formatting, currency, and tax configuration
- **Automated Scheduling** - Hourly, daily, or custom generation schedules
- **SFTP/FTP Uploads** - Automatically push feeds to destinations
- **Failure Notifications** - Email and admin inbox alerts when feeds fail

---

## 2. Getting Started

### Accessing FeedManager

Navigate to **Catalog > Feed Manager** in your Maho admin panel. You'll see four main sections:

- **Feeds** - Manage your product feeds
- **Dynamic Rules** - Create conditional attribute rules
- **Category Mapping** - Map store categories to platform taxonomies
- **Destinations** - Configure SFTP/FTP upload targets

### Module Configuration

Go to **System > Configuration > Catalog > Feed Manager** to configure:

| Setting | Description | Default |
|---|---|---|
| Enable Module | Turn FeedManager on/off. When it is off, the schedule generates no feed, and the Generate buttons and the `feed:generate` commands refuse to generate one | Yes |
| Output Directory | Where feed files are saved (relative to `media/`) | `feeds` |
| Batch Size | Products processed per batch (lower = less memory) | 500 |
| Log Retention (Days) | How long to keep generation logs | 30 |
| Error Threshold (%) | Max percentage of products that can fail before aborting generation. Set to 0 to disable. | 10 |

---

## 3. Creating Your First Feed

### Step 1: Basic Settings

Click **"Add New Feed"** and fill in the General tab:

| Field | Description |
|---|---|
| Feed Name | A friendly name (e.g., "Google Shopping - Main Store") |
| Feed Template | Combined platform and format selector (e.g., "Google Shopping - XML") |
| Store View | Which store's products and prices to export |
| Filename | Output filename (without extension) |
| Enabled | Turn the feed on or off |

The General tab also includes **Schedule**, **Upload Settings** (destination, auto-upload, gzip compression), and **Notification** settings.

### Step 2: Product Selection

In the **Filters** tab, configure which products to include:

- **Exclude Disabled** - Skip disabled products
- **Exclude Out of Stock** - Skip products that the storefront shows as out of stock. A configurable, grouped or bundle product is out of stock when no child is in stock
- **Product Types** - Select which product types to include (simple, configurable, grouped, bundle, virtual, downloadable)
- **Product Conditions** - Standard rule conditions for advanced filtering (see [Product Filtering](#10-product-filtering))

!!! info "How Each Product Type Is Exported"
    All six product types are fully supported and each selected product becomes a single feed entry. Inclusion is driven entirely by the **Product Types** multiselect:

    | Product Type | Export Behaviour |
    |---|---|
    | **Simple** | Exported as a single feed entry. Children of configurables can pull values from the parent via the [Use Parent](#5-using-parent-product-data) feature in attribute mapping. |
    | **Configurable** | Exported as a single feed entry. To export the simple variants underneath instead (or as well), select **Simple** in the Product Types filter - the simples are then enriched with parent-product data automatically. See [Section 5](#5-using-parent-product-data). |
    | **Grouped** | Exported as a single feed entry for the grouped product itself. Its associated simple products are *not* expanded automatically - include them via the Simple type filter if you need them. |
    | **Bundle** | Exported as a single feed entry for the bundle product itself. Bundle selections are *not* expanded into separate feed entries. |
    | **Virtual** | Exported as a single feed entry, like simple products. |
    | **Downloadable** | Exported as a single feed entry, like simple products. |

    **Tip:** the most common Google Shopping setup is to select **Simple** only - this exports each variant as its own item with `item_group_id` linking it back to the configurable parent.

### Step 3: Attribute Mapping

The **Mapping** tab is where you define your feed structure. See the [Mapping Builders](#4-mapping-builders) section for details.

### Step 4: Preview & Generate

Use the **Preview** button to test your feed. It shows the first products that the feed exports, with the filters and the store view of the saved feed. It looks at the first 1000 products only, so a feed with a strict filter can show an empty preview. When satisfied, click **"Generate Now"** to create the full feed.

---

## 4. Mapping Builders

FeedManager provides visual builders for each output format. All builders share the same powerful options for data sources.

<figure markdown="span">
![The XML Builder on a Google Shopping feed's Feed Content tab](images/feed-manager-xml-builder.webp)
<figcaption>The XML Builder with the Google Shopping template structure</figcaption>
</figure>

### Data Source Types

| Source Type | Description | Example |
|---|---|---|
| **Attribute** | Product attribute value | `name`, `price`, `sku` |
| **Static** | Fixed text value | `new`, `AU`, `in stock` |
| **Rule** | Code of one of your [Dynamic Rules](#7-dynamic-rules) | `price_tier` |
| **Combined** | Template with multiple values | `{{brand}} - {{name}}` |
| **Category Taxonomy** | Mapped platform category from [Category Mapping](#6-category-mapping) | `google`, `facebook` |

### Computed Values

The **Attribute** source also lists values that Maho calculates for each product, so you do not need a Dynamic Rule for them:

| Attribute | Group | Value |
|---|---|---|
| **Availability (in stock / out of stock)** | Feed Attributes | `in stock` or `out of stock`, for example for Facebook, Bing and Pinterest |
| **Availability (in_stock / out_of_stock)** | Feed Attributes | `in_stock` or `out_of_stock`, for example for Google and OpenAI |
| **Identifier Exists** | Feed Attributes | `yes` when the product has a value in the attribute `gtin` or `mpn`, otherwise `no`. With **Use Parent**, the values of the parent count too |
| **Sale Price** | Price | The current price when it is lower than the regular price, otherwise empty. It follows the **Tax Mode** and the price format of the feed |

!!! tip "Category Taxonomy Source"
    When you select "Category Taxonomy" as the source type, set the source value to the platform code (e.g., `google`). FeedManager will automatically look up the deepest mapped category for each product and output the platform's category path. See [Category Mapping](#6-category-mapping) for setup.

### XML Structure Builder

Build nested XML structures with full control over elements, attributes, CDATA, and namespaces.

!!! example "Google Shopping Item"
    ```xml
    <item>
      <g:id>SKU123</g:id>
      <g:title><![CDATA[Product Name Here]]></g:title>
      <g:price>29.99 AUD</g:price>
      <g:availability>in stock</g:availability>
      <g:shipping>
        <g:country>AU</g:country>
        <g:price>9.95 AUD</g:price>
      </g:shipping>
    </item>
    ```

### CSV Column Builder

Define columns, their order, and data sources. Configure delimiter (comma, tab, pipe) and text enclosure.
With the enclosure "None", values have no quotes. A value must not hold the delimiter or a line break.

!!! example "CSV Output"
    ```csv
    id,title,description,price,availability,link
    SKU123,"Product Name","Product description here",29.99,in stock,https://store.com/product
    ```

### JSON Structure Builder

Create nested JSON objects with arrays and proper data types.

!!! example "JSON Output"
    ```json
    {
      "products": [
        {
          "id": "SKU123",
          "title": "Product Name",
          "price": 29.99,
          "variants": [
            {"size": "S", "color": "Red"},
            {"size": "M", "color": "Blue"}
          ]
        }
      ]
    }
    ```

---

## 5. Using Parent Product Data

When exporting configurable product children, you often need data from the parent product. FeedManager's **"Use Parent"** feature handles this elegantly.

!!! note "Configurable Products Only"
    The **Use Parent** feature applies to configurable products only - it works by looking up a simple product's configurable parent via `catalog_product_super_link`. Bundle and grouped products are exported as standalone entries (see the table in [Step 2](#step-2-product-selection)) - their child/associated products are not automatically pulled in or merged, and the Use Parent dropdown has no effect on them.

### Use Parent Modes

| Mode | Behavior | Best For |
|---|---|---|
| **Never** | Always use child product's value | SKU, variant-specific attributes |
| **If Empty** | Use parent's value only if child's is empty | Description, brand, images |
| **Always** | Always use parent's value, ignore child's | URL, main product image, category |

!!! example "Configurable T-Shirt with Size Variants"
    You have a configurable T-shirt with children for each size. Here's how to map attributes:

    | Attribute | Use Parent | Reason |
    |---|---|---|
    | SKU | Never | Each variant has its own SKU |
    | Name | If Empty | Use parent name if child doesn't have one |
    | Description | Always | All variants share the same description |
    | URL | Always | Link to main configurable page, not child |
    | Image | If Empty | Use child image if available, else parent's |
    | Price | Any | Every mode gives the price that checkout charges for the variant (see [Variant prices](#variant-prices)) |
    | Size | Never | Variant-specific attribute |
    | Color | Never | Variant-specific attribute |
    | item_group_id | Always | Resolves to the parent configurable's SKU |

!!! tip "Item Group ID"
    The Google, Facebook, Bing, and Pinterest mapping templates ship with an `item_group_id` field pre-configured as `sku` with **Use Parent: Always**. When you export simple children of configurables, this resolves to the parent's SKU, telling these platforms that the variants belong to the same item. The field is part of the default mapping - you can edit or remove it like any other.

### Variant prices <span class="version-badge">v26.9.3+</span> { #variant-prices }

The store does not use the price of a child of a configurable product. Checkout charges the price of the parent plus the option prices of the selected values (see [Configurable Product Prices](configurable-product-prices.md)). For each variant, the feed sends the price that checkout charges for that variant, so the feed price matches the product page and checkout.

- `price`, `final_price`, `regular_price` and `special_price` are the same field of the parent, plus the option prices of the values of the child.
- `special_from_date`, `special_to_date` and `sale_price_effective_date` come from the parent.
- The **Tax Mode** of the feed uses the tax class of the parent, as checkout does.
- A Dynamic Rule reads the same prices.

The price, the special price and the dates of the child have no effect. **Use Parent** has no effect on these fields either: every mode gives the same value.

---

## 6. Category Mapping

Most shopping platforms require products to be categorized using their own taxonomy. For example, Google Shopping uses the **Google Product Taxonomy** with over 6,000 categories. FeedManager lets you map your store categories to platform categories once, and all feeds using that platform will automatically use the correct values.

### Accessing Category Mapping

Navigate to **Catalog > Feed Manager > Category Mapping**. Select a platform from the dropdown at the top to begin mapping.

### How It Works

1. **Select a platform** from the dropdown (e.g., Google, Facebook, Bing)
2. Your store's category tree is displayed on the left
3. For each category, type into the search field to find the matching platform category
4. The search queries the bundled taxonomy file and shows matching results in a dropdown
5. Click a result to apply the mapping

Mappings are **global per platform** - once you map a category for Google, all Google Shopping feeds will use that mapping automatically via the "Category Taxonomy" source type.

### Taxonomy Search

The search field supports multi-word queries. For example, typing `tennis shoes` will match any taxonomy entry containing both words. Results show the full category path and ID:

!!! example "Searching for 'tennis'"
    Results might include:

    - `3854` - Sporting Goods > Athletics > Tennis
    - `3855` - Sporting Goods > Athletics > Tennis > Tennis Racquets
    - `3856` - Sporting Goods > Athletics > Tennis > Tennis Balls
    - `1648` - Apparel > Shoes > Athletic Shoes > Tennis Shoes

### Bulk Mapping

To quickly apply the same platform category to multiple store categories:

1. Map one category first, then click its **Copy** button
2. The page enters **Bulk Mode** - the source row highlights in blue
3. Click any other category row to apply the same mapping
4. Use **Shift+Click** to apply to a range of categories
5. Press **Escape** or click "Exit Bulk Mode" to finish

### Auto-Map Unmapped

Click the **"Auto-Map Unmapped"** button to automatically match unmapped store categories to platform taxonomy entries by name. This uses a simple name-based search and takes the first result, so it's best used as a starting point that you then review and correct manually.

### Using Category Mappings in Feeds

In your feed's attribute mapping, set the source type to **"Category Taxonomy"** and the source value to the platform code (e.g., `google`). FeedManager will automatically find the deepest (most specific) mapped category for each product and output the platform's category path.

!!! example "Google Product Category Mapping"
    | Feed Attribute | Source Type | Source Value |
    |---|---|---|
    | google_product_category | Category Taxonomy | google |

    If a product belongs to the store category "Tennis Racquets" which is mapped to Google's `Sporting Goods > Athletics > Tennis > Tennis Racquets`, the feed will output that full path.

### Supported Taxonomies

| Platform | Taxonomy |
|---|---|
| Google Shopping | Google Product Taxonomy (bundled) |
| Facebook / Meta | Google Product Taxonomy (Facebook uses the same taxonomy) |
| Bing Shopping | Google Product Taxonomy (Bing accepts Google-formatted feeds) |
| Pinterest | Google Product Taxonomy |
| Idealo | Google Product Taxonomy |
| Trovaprezzi | Google Product Taxonomy |

---

## 7. Dynamic Rules

Dynamic Rules let you create conditional, computed values based on product attributes. Think of them as "IF-THEN-ELSE" logic for your feed data.

### How Dynamic Rules Work

A Dynamic Rule consists of multiple **output rows**, evaluated top-to-bottom. The first row whose conditions match determines the output. If no conditions match, the last row (usually a default) is used.

### Rules and Feeds

Every Dynamic Rule is yours. Maho installs no rules, and the default fields of the platforms do not use one. The default stock field of each platform reads the **In Stock** value of the product.

- You cannot delete a rule that a feed uses, disable it or change its code. The message names the feeds.
- If a feed uses a rule that does not exist, the generation stops and the message names the rule.
- If a feed uses a rule that is disabled, the field is empty and the log of the feed names the rule.

Earlier versions installed the rules `stock_status`, `availability`, `identifier_exists` and `sale_price`. The [computed values](#computed-values) replace them. The upgrade deletes each rule that you never saved, and changes the feeds that use it to the computed value. It keeps a rule that you saved as your own rule, and the feeds continue to use it.

The output attribute **Sale Price** gives the current price when it is lower than the regular price (see [Default Prices](#default-prices)), otherwise nothing. For a price field, the default price fields of the platforms or the computed value **Sale Price** are the better choice: a Dynamic Rule gives a price as the store saves it and does not follow the **Tax Mode** of the feed.

### Conditions

Dynamic Rules use the standard Maho rule conditions widget - the same interface used by Catalog Price Rules and Cart Price Rules. Each rule's **Conditions** tab lets you build conditions using a visual, point-and-click interface.

Available condition operators include:

| Operator | Description |
|---|---|
| is / is not | Exact match |
| equals or greater than / equals or less than | Numeric comparison |
| greater than / less than | Strict numeric comparison |
| contains / does not contain | Substring match |
| is one of / is not one of | Match against a list of values |

The **Special Attributes** group of the condition list holds values that are not product attributes:

| Condition | Description |
|---|---|
| Stock Availability | In Stock or Out of Stock, as the storefront shows it |
| Quantity | Stock quantity |
| Product Type, Attribute Set, Category | How the product is set up in the catalog |

### Creating Custom Rules

!!! example "Custom Label for High-Value Products"
    Create a rule to label products based on price tiers for Google Shopping custom labels:

    | Row | Condition | Output Type | Output Value |
    |---|---|---|---|
    | 1 | price greater than 500 | Static | premium |
    | 2 | price greater than 100 | Static | mid-range |
    | 3 | (default) | Static | budget |

!!! example "Limited Stock Warning"
    Show "limited_availability" when stock is low:

    | Row | Conditions | Output |
    |---|---|---|
    | 1 | Stock Availability is Out of Stock | "out of stock" |
    | 2 | Quantity equals or less than 10, Quantity greater than 0 | "limited availability" |
    | 3 | (default) | "in stock" |

!!! example "Image Fallback"
    Use a specific image attribute if available, otherwise fall back to base image:

    | Row | Condition | Output Type | Output |
    |---|---|---|---|
    | 1 | google_image is not empty | Attribute | google_image |
    | 2 | facebook_image is not empty | Attribute | facebook_image |
    | 3 | (default) | Attribute | image |

---

## 8. Transformers

Transformers modify attribute values before they're added to your feed. You can chain multiple transformers together.

### Available Transformers

Transformers are grouped by category in the UI.

**Text Formatting:**

| Transformer | Description | Options |
|---|---|---|
| `uppercase` | Convert to UPPERCASE | - |
| `lowercase` | Convert to lowercase | - |
| `capitalise` | Capitalise text | mode (title, first, sentence) |
| `strip_tags` | Remove HTML tags | allowed_tags, decode_entities |
| `truncate` | Limit text length | max_length, suffix, word_boundary |
| `replace` | Find & replace text | search, replace, is_regex, case_sensitive |

**Values & Defaults:**

| Transformer | Description | Options |
|---|---|---|
| `default_value` | Fallback if empty | default, empty_includes_zero |
| `map_values` | Replace values by mapping | mapping (key=value pairs), default, case_sensitive |
| `conditional` | Output different values based on conditions | condition_field, operator, compare_value, true_value, false_value |

**Numbers & Prices:**

| Transformer | Description | Options |
|---|---|---|
| `format_price` | Format as currency | currency, decimals, decimal_separator, thousands_separator, skip_if_empty |
| `round` | Round numeric values | precision, mode (round, ceil, floor) |

**Dates & URLs:**

| Transformer | Description | Options |
|---|---|---|
| `format_date` | Format date/time values | output_format, input_format, timezone |
| `url_encode` | Encode values for URLs | encode_type (path, query, full) |

**Advanced:**

| Transformer | Description | Options |
|---|---|---|
| `prepend_append` | Add text before/after value | prepend, append, skip_if_empty |

### Transformer Syntax

Chain transformers using the pipe character: `transformer1|transformer2:option=value`

!!! example "Clean Product Description for Google"
    Google Shopping has specific requirements for descriptions:

    ```
    strip_tags|truncate:max_length=5000,suffix=...
    ```

    This removes HTML tags and limits the result to 5000 characters, including the "..." suffix.

    If the suffix is longer than the maximum length, it is omitted and the text is truncated to the limit. A zero or negative maximum length produces an empty string.

!!! example "Format Price for Google Shopping"
    Format a price with 2 decimals and currency suffix:

    ```
    format_price:decimals=2,currency=AUD
    ```

    **Input:** 295 --> **Output:** 295.00 AUD

!!! example "Map Stock Status Values"
    Convert numeric stock status to text:

    ```
    map_values:1=in stock,0=out of stock
    ```

    **Input:** 1 --> **Output:** in stock

!!! example "Combine Brand and Name"
    Create a formatted title:

    ```
    combine_fields:template={{brand}} - {{name}} ({{color}})
    ```

    **Output:** Nike - Air Max 90 (Black)

!!! example "Google Shopping Title Optimization"
    Format title with brand prefix and length limit:

    ```
    combine_fields:template={{brand}} {{name}}|truncate:max_length=150
    ```

!!! example "Round and Format a Price"
    Chain rounding with price formatting:

    ```
    round:precision=2,mode=ceil|format_price:currency=EUR,decimal_separator=','
    ```

    **Input:** 29.993 --> **Output:** 30,00 EUR

!!! example "Date Formatting"
    Format a date for feed output:

    ```
    format_date:output_format=Y-m-d
    ```

!!! example "Prepend/Append Text"
    Add prefix and suffix to a value:

    ```
    prepend_append:prepend=https://store.com/,append=?utm_source=feed
    ```

---

## 9. Formats & Regional Settings

Each feed has its own formatting and regional settings, configured in the **Mapping** tab under **Formats & Regional Settings**. These control how prices, numbers, and URLs are formatted in the output.

### Number Format Presets

Select a preset to quickly configure decimal and thousands separators, or choose "Custom" to set them manually.

| Preset | Format | Example |
|---|---|---|
| English | Period decimal, comma thousands | 1,234.56 |
| European | Comma decimal, period thousands | 1.234,56 |
| Swiss | Period decimal, apostrophe thousands | 1'234.56 |
| Indian | Period decimal, comma thousands | 1,23,456.78 |
| Custom | Manually configure separators | - |

### Price Settings

| Setting | Description | Default |
|---|---|---|
| Price Currency | Currency code used for price output | Store's base currency |
| Price Decimals | Number of decimal places | 2 |
| Price Decimal Point | Character for decimal point (`.` or `,`) | `.` |
| Price Thousands Separator | Character for thousands grouping (or empty for none) | (empty) |
| Append Currency to Prices | Add currency code suffix to prices (e.g., "295.00 AUD") | Yes |

### Default Prices

The default price fields of every platform export the current price, which is the price that the store charges now. A sale is a current price below the regular price. The current price includes an active special price and an active catalog price rule. Expired or future special-price attributes do not activate a sale on their own.

| Platform | During a sale | Without a sale |
|---|---|---|
| Google, Google Local Inventory, Facebook, Bing, Pinterest, OpenAI | `price` is the regular price, `sale_price` is the current price | `price` is the current price, `sale_price` is empty |
| Trovaprezzi | `Price` is the current price, `OriginalPrice` is the regular price | `Price` is the current price, `OriginalPrice` is empty |
| Idealo | `price` is the current price, `formerPrice` is the regular price | `price` is the current price, `formerPrice` is empty |

These defaults use the **Current Price** transformer with the combined source `["{{regular_price}}","{{final_price}}"]`. When the [price history](price-history.md) is on for the store of the feed, `regular_price` is the price that the store crosses out: the lowest price of the period before the reduction. A reduction that the store hides has no sale price. Select the output field in **Price Field**:

| Price Field | During a sale | Without a sale |
|---|---|---|
| Price | Regular price | Current price |
| Sale Price | Current price | Empty |
| Current Price | Current price | Current price |
| Original Price | Regular price | Empty |

The transformer compares the amounts at the two decimal places it exports. It uses a decimal point and no thousands separator, including when the feed's regional settings use another number format. **Currency Code** adds the feed currency code, as in `25.00 USD`. Trovaprezzi and Idealo omit it. Missing or invalid current amounts leave the field empty.

The default sale dates are empty: `sale_price_effective_date`, and `sale_price_start_date` and `sale_price_end_date` for OpenAI. Regenerate the feed when prices or promotions change, including at the start and end of a promotion. A generated file keeps its prices until it is replaced.

Existing saved columns, XML structures and custom mappings keep their configuration. To adopt the new defaults, review the price and sale date mappings. Loading a preset replaces the whole set of columns or XML structure, so preserve other custom mappings before doing so.

!!! example "Google Shopping (Australia)"
    Google requires prices in the format `XX.XX CUR`:

    | Setting | Value |
    |---|---|
    | Preset | English |
    | Currency | AUD |
    | Decimals | 2 |
    | Append Currency | Yes |

    **Output:** `295.00 AUD`

!!! example "Idealo (Germany)"
    Idealo expects European number formatting:

    | Setting | Value |
    |---|---|
    | Preset | European |
    | Currency | EUR |
    | Decimals | 2 |
    | Append Currency | No |

    **Output:** `295,00`

### Other Output Settings

| Setting | Description | Default |
|---|---|---|
| Tax Mode | Include or exclude tax from prices | Include Tax |
| Exclude Category from URL | Use direct product URLs without category path | Yes |
| No Image URL | Fallback image URL when a product has no image | (empty) |

---

## 10. Product Filtering

Use the **Product Conditions** widget in the Filters tab to precisely control which products appear in your feed. This uses the same rule conditions interface as Catalog Price Rules and Cart Price Rules.

### How Conditions Work

The conditions widget uses a visual, point-and-click interface:

1. Click the green **+** button to add a new condition
2. Select a product attribute (e.g., price, category, SKU)
3. Choose an operator (is, is not, greater than, contains, etc.)
4. Set the comparison value

Conditions can be nested with **ALL** (AND) or **ANY** (OR) logic using the "If ALL/ANY of these conditions are TRUE" selector.

!!! example "Export Specific Categories with Price Threshold"
    **If ALL of these conditions are TRUE:**

    - Category **is one of** 10, 15
    - Price **greater than** 20

### Common Filter Patterns

| Use Case | Condition Setup |
|---|---|
| Only products with images | image **is not empty** |
| Exclude certain brands | brand **is not one of** Brand1, Brand2 |
| Only visible products | visibility **is one of** Catalog, Catalog/Search |
| Minimum price threshold | price **greater than** 10 |
| In-stock only | Stock Availability **is** In Stock |

!!! tip "Product Types Filter"
    For filtering by product type, use the dedicated **Product Types** multiselect field in the Filters tab instead of a condition. This provides a cleaner interface for selecting simple, configurable, grouped, bundle, virtual, or downloadable products.

---

## 11. Upload Destinations

Automatically upload generated feeds to SFTP/FTP servers.

### Creating a Destination

Navigate to **Catalog > Feed Manager > Destinations** and click "Add New Destination".

| Field | Description |
|---|---|
| Name | Friendly name for the destination |
| Type | SFTP or FTP |
| Host | Server hostname or IP |
| Port | Connection port (22 for SFTP, 21 for FTP) |
| Username | Login username |
| Auth Type | Password or Private Key |
| Remote Path | Directory path on remote server |

### Linking Feeds to Destinations

In your feed's General tab, select the destination and enable "Auto Upload" to automatically push the feed after each generation. The upload follows every generation: the **Generate** buttons of the admin, the cron, `feed:generate` and `feed:generate:all`. The log of the generation shows the result of the upload.

When a feed has a destination and its upload did not succeed or did not run, the dialog that shows the generated feed has an **Upload Now** button. It sends the newest file of the feed to the destination and writes the result on the newest log.

---

## 12. Notifications

FeedManager can alert you when feed generation or upload fails. Notifications are configured **per-feed** in the feed edit form.

### Notification Settings

| Setting | Options | Description |
|---|---|---|
| Notification Method | None, Email Only, Admin Inbox Only, Both | How to deliver failure alerts |
| Notification Frequency | Every Failure, Once Until Success | How often to send alerts |
| Notification Email | (text field) | Recipient email(s), comma-separated. Defaults to store general contact. |

### Notification Methods

| Method | Behavior |
|---|---|
| **None** | No notifications sent (default) |
| **Email Only** | Sends an email with feed name, failure type, and error details |
| **Admin Inbox Only** | Adds a critical-level notification to the Maho admin inbox |
| **Both** | Sends both email and admin inbox notification |

### Notification Frequency

| Frequency | Behavior |
|---|---|
| **Every Failure** | Sends a notification on every failed generation or upload |
| **Once Until Success** | Sends one notification on the first failure, then suppresses further alerts until the feed generates successfully. After a success, alerts are re-enabled for the next failure. |

### What Triggers Notifications

- **Generation failure** - Feed generation encounters errors (validation, product processing, etc.)
- **Upload failure** - Feed file fails to upload to a configured destination
- **Timeout** - Feed generation is stuck for more than 30 minutes

!!! tip "'Once Until Success' for Scheduled Feeds"
    If a feed runs hourly and fails repeatedly due to a configuration issue, "Once Until Success" prevents your inbox from being flooded. You'll get one alert, fix the issue, and the next successful run resets the flag automatically.

---

## 13. Scheduling & Automation

### Schedule Options

| Schedule | Description |
|---|---|
| Hourly | Generate every hour |
| Every 6 Hours | Generate four times per day |
| Daily | Generate once per day at midnight |
| Twice Daily | Generate at midnight and noon |
| Manual Only | No automatic generation |

### Cron Jobs

FeedManager registers these cron jobs:

- **feedmanager_generate_scheduled** - Runs hourly, generates feeds based on their schedules
- **feedmanager_cleanup_logs** - Runs daily at 3:30 AM, removes old logs

!!! warning "Cron Must Be Running"
    Scheduled generation requires Maho's cron system to be properly configured. Verify cron is running:

    ```bash
    ./maho cron:run
    ```

---

## 14. CLI Commands

FeedManager provides command-line tools for automation and debugging.

### Available Commands

```bash
# List all feeds with status
./maho feed:list

# Generate a specific feed
./maho feed:generate 4

# Generate all enabled feeds
./maho feed:generate:all

# Generate all feeds (including disabled)
./maho feed:generate:all --include-disabled

# Validate a feed without regenerating
./maho feed:validate 4
```

A feed that is already being generated, from the admin, the cron or another command, is not generated a second time. `feed:generate` shows the error "Feed '...' is already being generated" and ends with a failure exit code. `feed:generate:all` skips the feed with the same message and does not count it as a failure. A generation that runs for more than 30 minutes counts as stuck and does not block a new one. The hourly cron marks it as failed and sends the timeout notification.

!!! example "Cron Script for Custom Scheduling"
    Add to your system crontab for custom generation times:

    ```bash
    # Generate Google feed at 2 AM and 2 PM daily
    0 2,14 * * * cd /var/www/html && ./maho feed:generate 4

    # Generate all feeds every 4 hours
    0 */4 * * * cd /var/www/html && ./maho feed:generate:all
    ```

---

## 15. Troubleshooting

### Common Issues

!!! warning "Feed shows 0 products"
    - Check your filter conditions - they may be too restrictive
    - Verify "Exclude Disabled" and "Exclude Out of Stock" settings
    - Ensure products exist in the selected store view
    - Check the Product Types selection in the Filters tab

!!! warning "Feed generation times out"
    - Reduce batch size in System Configuration
    - Use CLI command instead of admin interface for large catalogs
    - Enable gzip compression to reduce file size

!!! warning "SFTP upload fails"
    - Verify credentials by testing connection
    - Check remote directory exists and is writable
    - Ensure server's IP is whitelisted on destination
    - Check PHP has required extensions (ssh2 for SFTP)

!!! warning "Dynamic Rule not working"
    - Verify that the rule is enabled
    - Check condition operators and values
    - Use Preview to test with sample products
    - Ensure attribute code matches exactly (case-sensitive)

!!! warning "Category Taxonomy shows empty in feed"
    - Verify you've mapped categories for the correct platform under Catalog > Feed Manager > Category Mapping
    - Check the source value is set to the platform code (e.g., `google`)
    - Ensure the product belongs to at least one mapped category
    - Use Preview to check individual product output

### Checking Logs

Generation logs are stored in the database and viewable in the feed's Logs tab. System errors are logged to:

```
var/log/system.log
var/log/exception.log
```

### Getting Help

For issues or feature requests, visit: [github.com/MahoCommerce/maho](https://github.com/MahoCommerce/maho)
