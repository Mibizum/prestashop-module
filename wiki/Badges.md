# Badges

Colored labels shown over result images and on the widget. Labels and colors
travel inside the indexed document, so changing badges schedules a reindex. Each
type has its own admin page (under Modules, or from the configuration page links).

## System badges

Five fixed kinds, computed from product state. The behavior (enabled, label,
threshold, days) lives in the module configuration; the look (color, shape,
position) is edited under **System badges**:

- **Out of stock** when the product has no stock.
- **Last units** when it manages stock and is at or below your threshold.
- **On sale** when the product has an active reduction.
- **New** for products created within the last N days.
- **Featured** for products in the home category.

## Category badges

A badge attached to one or more catalog **categories**. All products in those
categories get the label. At most one per product (lowest priority wins). Created
under **Category badges** with a category tree.

## Feature badges

A badge driven by a PrestaShop **Feature**. The product's value for that feature
becomes the label (for example feature "Material" with value "Cotton" shows the
"Cotton" badge). Zero or more per product, with an optional category filter. A
fallback label can be shown for products with no value.

## Look and order

All types share the same presentation options: background and text color (empty
picks automatically), position over the image, shape (pill, circle, rounded
square), display (icon and text, icon only, text only), and priority (lower wins).

> After saving a badge the module schedules a reindex. If you do not see the change
> right away, click **Drain queue now** or wait for the webcron.
