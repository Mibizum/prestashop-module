# Multistore and multi language

PrestaShop is multistore and multilang out of the box. Mibizum maps **each shop
plus language pair to one data source (catalog)**. Each pair has translated
attributes, its price and its URLs, so each one has its own search index and
badges.

| PrestaShop | Mibizum |
|------------|---------|
| Each shop | Its connection (keys, URL) |
| Each language of a shop | Its own data source (catalog), by slug |

## How to configure it

- The **connection** (Enable, API URL, private key, public key) is **per shop**.
  Switch the shop context at the top of the back office and fill it for each shop.
- The **data source slug** and the **widget snippet** are **per shop and
  language**: the form shows one field per language. Give each language its own
  slug to keep the catalogs separate.

Scopes that share the same key + URL + slug are treated as the same catalog, so a
single shop, single language store is configured once.

## Indexing fan out

Every saved product (or stock change) is published to each connected shop and
language, mapped in that context (translated name, shop price, shop URL).

## Per scope search and widget

The search override and the widget query the current shop and language catalog
with its own public key. The Indexing panel shows a **Connected data sources**
table.

> If a shop has several languages and you only set one slug, the other languages
> publish to the account default catalog. Give each language its own slug to keep
> them in their own index.
