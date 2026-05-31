# Mibizum Search for PrestaShop

Connects a PrestaShop store to the Mibizum search engine. It indexes the catalog
in the background, replaces the native product search with engine results (with an
automatic fallback to native search), and adds an instant search widget.

**Safe by design:** the module never breaks the shop. Disabling it, leaving it
unconfigured, or any engine error always falls back to native PrestaShop search.
Nothing is published until the connection is enabled and the keys are present.

## Pages

- [[Installation]]
- [[Configuration]]
- [[Badges]]
- [[Multistore]]
- [[Troubleshooting]]
- [[FAQ]]

## Two API keys

- **Indexer** (write): server side, stored encrypted, never sent to the browser.
- **Search** (read): used by the server side override and embedded in the public
  widget snippet.

## Requirements

- PrestaShop 1.6, 1.7 or 8.x
- PHP 5.6 or newer (through PHP 8.x)
- A webcron (the official Cron tasks module or a system cron)
- A Mibizum account with a data source and the two API keys

Full guides: https://docs.mibizum.io/prestashop
