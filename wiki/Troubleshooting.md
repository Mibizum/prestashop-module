# Troubleshooting and uninstall

## Cron must be running

Changes publish in the background with a webcron. If "Pending in queue" never
drops, check that the webcron URL is wired to the Cron tasks module or a system
cron. As a one off, click **Drain queue now** in the Indexing panel.

## Common issues

| Symptom | Check |
|---------|-------|
| Nothing new in search | Is it enabled with keys set? Is the cron running? Drain the queue. |
| A product is missing | Is it active, visible in search, associated to the shop, and priced? Reindex. |
| Search looks like the old one | The fallback kicked in: the engine did not respond, the public key is missing, or there were no results. |
| Widget not showing | Did you enable the widget and paste the snippet (for the right language)? |
| Changed badges, not visible | Wait for the scheduled reindex, or Drain queue now. |

## Pause (reversible, never breaks the shop)

- **Disable or uninstall the module:** the override, hooks and widget stop; search
  returns to native PrestaShop.
- **Connection off** (not enabled, or missing key/URL): hooks and cron short
  circuit; the override falls back to native.
- The override also falls back to native on any engine error (5xx / network),
  empty query, or no results.

Reversible pause: set **Enable Mibizum = No** and save. Resume with `Yes`.

## Full uninstall

Modules, Module Manager, Mibizum Search, Uninstall. The uninstall removes the
configuration (including the encrypted keys), drops the module tables, and removes
the badge admin pages. Your products are not touched. Either way the store keeps
working: if Mibizum is unavailable, PrestaShop search takes over.
