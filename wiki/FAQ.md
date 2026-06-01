# FAQ

**Does it change my products, prices or stock?**
No. The module only reads the catalog to build the search index.

**What happens if Mibizum is down?**
Search falls back to native PrestaShop search. The customer always sees results,
never an error. By design, the module never breaks the shop.

**Do I have to wait for indexing to finish?**
No. It runs in the background, drained by the webcron.

**Why two API keys?**
The private key (write) lives only on the server, encrypted. The public key (read)
is the only one that reaches the browser, in the widget snippet. The customer
facing key can never modify anything.

**Where are the keys stored?**
Encrypted in the database (AES-256). The private key is never sent to the browser
or written to logs.

**A product is missing from search. Why?**
Make sure it is active, visible in search, associated to the shop and priced, then
reindex (Resync all products).

**Does it work with multiple languages or shops?**
Yes. One Mibizum data source per shop and language. See [[Multistore]].

**Which PrestaShop versions are supported?**
1.6, 1.7 and 8.x. On 1.7 and 8.x search uses the product search provider; on 1.6 a
legacy override handles it. The fallback to native search applies on every version.

**How do I fully uninstall it?**
Modules, Module Manager, Uninstall: it removes the configuration and tables and the
badge admin pages. The store keeps using native search afterwards.

**Is the module paid?**
The module is free and open source (MIT). It needs a Mibizum account to work.
