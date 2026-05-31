# Local test environment

Run a real PrestaShop store with this module mounted live, for development and
testing.

## Docker

A dedicated, throwaway stack: PrestaShop + MariaDB, with this module mounted and
PrestaShop auto installed.

```bash
cd packages/adapter-prestashop/dev
docker compose up -d
docker compose logs -f prestashop      # watch the auto install (first boot takes a few minutes)
```

- Storefront:  http://localhost:8089
- Back office: http://localhost:8089/admin-dev  (admin@example.com / admin1234)
- Reset everything:  `docker compose down -v`

The module is mounted from the package, so code edits are reflected immediately
(no rebuild). The first boot installs PrestaShop, which can take a few minutes;
wait until the logs show it is ready before opening the back office.

## Install the module

1. Back office, **Modules**, search "Mibizum Search".
2. **Install**, then **Configure** to open the settings screen.

On PrestaShop 1.7.8+ and 8.x you can also install it from the container shell:

```bash
docker compose exec prestashop php bin/console prestashop:module install mibizumsearch
```

## Test across versions

We target PrestaShop 1.6, 1.7 and 8.x. Each image bundles the matching PHP, so
this is also how the PHP floor (1.6 runs on PHP 5.6) gets exercised.

```bash
docker compose down -v
PS_VERSION=8.1      docker compose up -d   # default
PS_VERSION=1.7.8.8  docker compose up -d
PS_VERSION=1.6.1.24 docker compose up -d
```

## Connecting to Mibizum

In the module configuration:

1. Set the **API URL**, the **indexer key**, the **search key** and the **data
   source slug** (per language), tick **Enable Mibizum**, and save.
2. Later phases add the reindex panel and the storefront widget.

Until real keys are entered the store behaves exactly as stock PrestaShop (native
search), by design.
