# Configuration

Configure the module under **Modules, Module Manager, Mibizum Search, Configure**.
With multistore active, each field respects the shop context selected at the top
(see [[Multistore]]).

## Connection

| Field | Value |
|-------|-------|
| Enable Mibizum | `No` until the keys are set, then `Yes`. |
| API URL | `https://app.mibizum.io` |
| Private API key | Write key. Stored encrypted, never sent to the browser. |
| Public API key | Read key. Used by the override and the public widget. Stored encrypted. |
| Data source slug | The catalog slug (e.g. `products`), per language. Empty uses the account first data source. |

Key fields show empty; leave them blank to keep the current key.

## First connect and reindex

1. Paste the API URL, both keys and the slug. Leave **Enable Mibizum = No**. Save.
2. Set **Enable Mibizum = Yes**. Save.
3. In the **Indexing** panel, click **Resync all products**, then **Drain queue
   now**, or let the webcron drain the queue.

## Indexing panel

At the top of the configuration page:

- **Products in the index** (approximate) and **Pending in queue** (live counters).
- **Resync all products** and **Drain queue now**.
- The **webcron URL** with its token.
- A **Connected data sources** table (shop x language with slug and status).

## Storefront widget

- **Show the instant search widget** and **Widget snippet** (pasted from the
  Mibizum panel, per language). Injected verbatim in the head. Empty means no
  widget.

## Indexing (advanced)

`Batch size` (max 500), `Max attempts`, `Timeout (seconds)`. Sensible defaults.

## The fallback

When a customer searches, the module asks Mibizum for results. If the engine does
not respond, times out, the query is empty, or there are no results, it falls back
to native PrestaShop search. The customer always sees results, never an error.
