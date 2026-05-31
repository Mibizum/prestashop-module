# Mibizum Search for PrestaShop

Privacy first search for PrestaShop. Connects a shop to the
[Mibizum](https://mibizum.io) search engine: it indexes the catalog in the
background, replaces the native product search with engine results (with an
automatic fallback to native search), and adds an instant search widget.

> **Safe by design.** The module never breaks the shop. If you disable it, leave
> a key half set, or the engine does not respond, the shop keeps working and
> search falls back to native PrestaShop search on its own. Nothing is published
> until the connection is enabled and the keys are present.

**One module for every version: PrestaShop 1.6, 1.7 and 8.x, on PHP 5.6 through
8.x.** See [Compatibility](#compatibility).

This package holds the PrestaShop module. The shippable module is the inner
[`mibizumsearch/`](mibizumsearch/) folder (PrestaShop requires the zip root
folder name to equal the main class name lowercased). Distribution: PrestaShop
Addons and a `.zip`.

## Feature contract

- **Background indexing.** Products are published to Mibizum on save, on stock
  change and on delete, via a queue drained by a webcron task. The web request is
  never blocked.
- **Native search override with fallback.** The product search results are served
  by the Mibizum engine, consistent with the widget, through the PrestaShop 1.7 /
  8.x product search provider plus a legacy override for older versions. Any
  engine error or timeout falls back to native search.
- **Instant search widget.** The merchant pastes the snippet from the Mibizum
  panel; it is injected verbatim into the page head.
- **Badges.** System badges (out of stock, last units, on sale, new, featured),
  per category and per feature or attribute. Labels travel inside the indexed
  document.
- **Multi shop and multi language.** PrestaShop has native multistore and
  multilang: one Mibizum data source per shop and language, each indexed in its
  own translated context.
- **First run setup wizard.** Guided connect, index and widget steps.

## Screenshots

| Module configuration | Setup wizard |
|---|---|
| [![Configuration](assets/screenshots/en/module-config.png)](assets/screenshots/en/module-config.png) | [![Wizard](assets/screenshots/en/wizard.png)](assets/screenshots/en/wizard.png) |

| System badges | Badge look editor |
|---|---|
| [![System badges](assets/screenshots/en/badges-system.png)](assets/screenshots/en/badges-system.png) | [![Badge editor](assets/screenshots/en/badges-system-edit.png)](assets/screenshots/en/badges-system-edit.png) |

Storefront search served by the engine, with the native theme tiles:

[![Storefront search](assets/screenshots/en/storefront-search.png)](assets/screenshots/en/storefront-search.png)

More in the [wiki](https://github.com/Mibizum/prestashop-module/wiki).

## Two API keys

| Key | Scope | Where it lives |
|-----|-------|----------------|
| Indexer | write | Server side, stored encrypted, never sent to the browser |
| Search  | read  | Used by the server side override and embedded in the public widget snippet |

## Compatibility

One module covers the whole range. The code is written to be PHP 5.6 safe, so the
same module runs unchanged on the oldest supported PHP and on the latest PHP 8.x.
No client is left out.

| | Supported |
|---|---|
| **PrestaShop** | 1.6.x, 1.7.x and 8.x |
| **PHP** | 5.6, 7.0 to 7.4, and 8.0 through 8.x |

Verified live on PrestaShop 1.6.1.24 (PHP 5.6) and PrestaShop 8.1.7 (PHP 8.1).

You also need a webcron (the official **Cron tasks** module or a system cron) to
drain the index queue, and a Mibizum account with a data source and the two API
keys.

## Install

From the back office: Modules, upload the `.zip`, install. Or download from
PrestaShop Addons. After install, open the module configuration to connect the
shop. The shop keeps using native search until the connection is enabled and the
keys are present.

## Documentation

Full guides live at
[docs.mibizum.io/prestashop](https://docs.mibizum.io/prestashop) and in the
project [wiki](https://github.com/Mibizum/prestashop-module/wiki).

## License

[MIT](mibizumsearch/LICENSE).
