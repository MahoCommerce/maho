---
description: How to add a field to categories - category attributes, category attribute sets, the set of each category, and how a field shows on the category page.
admin_pages: [eav_attribute, eav_set, catalog_category]
---

# Category Attributes and Attribute Sets <span class="version-badge">v27.1+</span>

A category attribute is a field of a category, such as **Name** or **Description**. You can add
your own attributes, for example a brand story or a season. An attribute set is a list of
attributes in groups. Each group is a tab on the category page in the admin. Each category uses
one attribute set.

## Add an attribute

1. Go to **System > Attributes > Categories**.
2. Click **Add**.
3. On the **Properties** tab, enter the **Attribute Code**. Use only lowercase letters, numbers and
   underscores, and start with a letter. You cannot change the code later.
4. Select the **Input Type**: Text Field, Text Area, Date, Yes/No, Multiple Select, Dropdown or
   Image. You cannot change the input type later.
5. Select the **Scope**. **Store View** lets each store view have its own value. **Website** gives
   all the store views of a website one value, and each website can have its own value.
   **Global** gives all the websites one value.
6. On the **Manage Label / Options** tab, enter the label. For a Dropdown or a Multiple Select,
   add the options.
7. Click **Save**.

A new attribute goes into the first group of the **Default** set, so the category page shows it
at once. To move it to another tab or to add it to another set, edit the set.

The grid lists only the attributes that you added. The standard fields of a category, such as
**Name** and **Description**, keep their place on the category page.

## Put the attribute on a tab

1. Go to **System > Attributes > Categories** and click **Attribute Sets**.
2. Click the set, for example **Default**.
3. Drag the attribute from **Unassigned Attributes** to a group. To make a new tab, click **Add**
   above the groups.
4. Click **Save**.

![The Collection set, with the Collection Details group and its three attributes](images/category-attribute-set.webp)

The groups of the set are the tabs of the category page. A group with no attributes shows no tab.

## Use more than one set

Make a set for each kind of category. For example, a **Brand** set adds a country of origin and a
brand story, and the **Default** set does not show them.

1. Go to **System > Attributes > Categories**, click **Attribute Sets**, and click **Add**.
2. Enter the name, and select the set in **Based On**. The new set starts with the groups and the
   attributes of that set.
3. Click **Save**, then change the groups and the attributes.

When a store has more than one category set, the first tab of a category shows the
**Attribute Set** field. A new category starts with the set of its parent. When you select another
set, the page shows the fields of that set at once, and keeps the values that you entered.

![A category with the Collection set. The Collection Details group is a tab](images/category-attribute-set-field.webp)

You can also change the set of a saved category. When the new set does not have some attributes of
the old set, the page asks first and names them. When you save, the category loses its values of
these attributes.

Do not take an attribute out of a set by mistake. Every night, the store deletes the value of an
attribute that is not in the set of its category. When a save of the set page takes an attribute
out, the page asks first, and names the number of categories that have a value.

You cannot delete the default set. When you delete another set, its categories move to the default
set.

## Show a field only when another field has a value

A condition shows a field only when other fields of the same form have some values. For example, a
field **Brand Logo** can show only when the field **Is Brand** is **Yes**.

1. Open the attribute in **System > Attributes > Categories**.
2. Go to the **When the Field Shows** section.
3. Click **Add**, then select the field that decides and the values that show the field. Hold the
   Ctrl or Cmd key to select more than one value.
4. For more than one row, select in **Show the field when** if each row, at least one row, no row
   or exactly one row must match.
5. Click **Save**.

A condition can read a field with a list of values, such as a **Dropdown**, a **Yes/No** field, or a
standard field such as **Display Mode**. It can also read a **Text Field**, a **Text Area** or a
**Date**, with the value **Any Value**: the condition then asks only whether the field has a value.
A field that a condition reads cannot have a condition of its own, and you cannot delete it while a
condition reads it.

When the condition hides a field, the edit page does not show it, and the field is not required. The
field keeps its value, so the value comes back when the condition shows the field again. The table
of values on the storefront does not show a hidden field. The API applies the same rule. A field on
another tab reads the saved value of the field that decides, not the value that you just changed.
Save the category to update it.

The section **When the Field Is Required** works in the same way, and makes an optional field
required only when the other fields have some values. It can read a field that has a condition of
its own.

## Show the attribute on the category page

Set **Visible on Frontend** to **Yes** in the **Frontend Properties** of the
attribute. The category page then shows the attribute and its value in a table under the category
description. A category with no value for the attribute does not show it.

A **Text Area** value shows under the table, with the label of the attribute as its title, because a
long text does not fit in a table.

Each group of the set is a table of its own, in the order of the groups. The table of the first
group has the title **Additional Information**. Each other table has the name of its group, in the
language of the store view. In each table, the attributes follow the order of the group. To change
the order, drag the attribute in the set.

![A category page with the Additional Information table, the Collection Details table and the Collection Story text](images/category-attributes-storefront.webp)

The table shows HTML only when **Allow HTML Tags on Frontend** or **Enable WYSIWYG** is **Yes**.
It does not show Image attributes. To show an image, such as a brand logo, a developer adds it to
the category template of the theme with `Mage::helper('eav')->getImageSet($category, 'brand_logo')`.
This call gives no image when the condition of the attribute hides the field.

## Translate the name of a group

The name of a group is the title of its tab in the admin, and the title of its table on the
category page. You can give the table a different title in each language.

1. On the set page, click the group, then click **Rename**. To make a new group, click **Add**.
2. In **Admin**, enter the name that the admin shows. Two groups of one set cannot have the same
   name.
3. In the row of each store view, enter the name in the language of that store view. If you leave a
   row empty, the store view shows the **Admin** name.
4. Click **Save** in the window, then click **Save** on the set page.

## Import

The category import file can set the set of each category in the `_attribute_set` column. A new
category without a value takes the set of its parent. The import refuses a value of an attribute
that is not in the set of the category. [Category Import/Export](category-import-export.md) has
the details.

## The API

The categories of the REST and GraphQL API have two more fields. Only an admin and an API token can
read them:

- `attributeSetId`: the set of the category. A new category without one takes the set of its
  parent. An update can change the set, as for a product. The next night, the store deletes the
  values of the attributes that are not in the new set.
- `customAttributes`: the values of the attributes that you added, by attribute code. A write
  takes only the attributes of the set of the category. A Dropdown is an option ID, a Multiple
  Select a list of option IDs, and a Yes/No `true` or `false`. Only a
  read of one category by its ID and the response of a create or an update have this field. The
  list of categories, the children of a category and a read by URL key do not have it.

To find the attribute codes and the option IDs, read `GET /api/rest/v2/attributes?entityType=catalog_category`.
The same path creates, changes and deletes an attribute and its options, and `/api/rest/v2/attribute-sets`
does the same for the sets, the groups and the labels of a group for each store view. The API follows
the rules of the pages of **System > Attributes**.
