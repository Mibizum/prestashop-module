# Installation

The module installs disabled: the shop keeps using native PrestaShop search until
you connect it. Pick one method.

## Upload the .zip

Back office, Modules, Module Manager, Upload a module, choose `mibizumsearch.zip`,
install.

## PrestaShop Addons

Find **Mibizum Search** on PrestaShop Addons, add it to your account, then install
it from Modules.

## FTP

Unzip and upload the `mibizumsearch/` folder to `modules/`, then install it from
Modules, Module Manager.

## On install

- The module tables are created (the index queue and the badge tables).
- The product hooks (save, delete, stock change) and the widget hook are
  registered, but change nothing while the module is disconnected.
- Three badge admin pages are added (under Modules).
- Nothing is published yet: the connection is disabled and has no keys.

## Cron

Changes publish in the background with a webcron. The module configuration page
shows a **webcron URL** with a token. Wire it to the official **Cron tasks**
module, or a system cron:

```cron
*/5 * * * * curl -s "https://your-store.com/index.php?fc=module&module=mibizumsearch&controller=cron&token=YOUR_TOKEN" >/dev/null 2>&1
```

Add `&full=1` to force a full reindex.
