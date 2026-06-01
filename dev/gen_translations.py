#!/usr/bin/env python3
"""Generate PrestaShop legacy module translation files (translations/<iso>.php).

Extracts every $this->l('...') string from the module (handling concatenated
literals), computes the exact lookup key PrestaShop uses
(strtolower('<{module}prestashop>' + source) + '_' + md5(string)), and writes one
file per locale. Dev tool; not shipped inside the module zip.
"""
import re
import os
import hashlib

MODULE = 'mibizumsearch'
ROOT = os.path.join(os.path.dirname(__file__), '..', MODULE)

# Source name used in the translation key, per file. PrestaShop's lookup
# (Translate::getModuleTranslation) lowercases the full source. Its "strip
# controller" branch is case-sensitive against lowercase "controller", and
# get_class() returns "...Controller" (capital C), so that branch never fires:
# the key uses the full lowercased class name, with "controller".
FILES = {
    'mibizumsearch.php': 'mibizumsearch',
    'controllers/admin/AdminMibizumNatureBadgeController.php': 'adminmibizumnaturebadgecontroller',
    'controllers/admin/AdminMibizumAttributeBadgeController.php': 'adminmibizumattributebadgecontroller',
    'controllers/admin/AdminMibizumSystemBadgeController.php': 'adminmibizumsystembadgecontroller',
    'controllers/admin/AdminMibizumWizardController.php': 'adminmibizumwizardcontroller',
}

# Smarty templates: source = basename without .tpl (see smartyTranslate).
TPL_FILES = {
    'views/templates/admin/wizard.tpl': 'wizard',
}

LOCALES = ['es', 'de', 'fr', 'it', 'pt']

# english -> per-locale translation (es, de, fr, it, pt). Proper diacritics on
# purpose; the non-ASCII scan excludes translations/. No em-dash or en-dash.
T = {
    "API URL": ("URL de la API", "API-URL", "URL de l'API", "URL API", "URL da API"),
    "Active": ("Activo", "Aktiv", "Actif", "Attivo", "Ativo"),
    "Are you sure? The module will stop indexing and the shop will fall back to native PrestaShop search. Your products are not affected.": ("¿Seguro? El módulo dejará de indexar y la tienda volverá a la búsqueda nativa de PrestaShop. Tus productos no se ven afectados.", "Sind Sie sicher? Das Modul stoppt die Indexierung und der Shop wechselt zur nativen PrestaShop-Suche zurück. Ihre Produkte sind nicht betroffen.", "Êtes-vous sûr ? Le module cessera l'indexation et la boutique reviendra à la recherche native de PrestaShop. Vos produits ne sont pas affectés.", "Sei sicuro? Il modulo interromperà l'indicizzazione e il negozio tornerà alla ricerca nativa di PrestaShop. I tuoi prodotti non vengono modificati.", "Tem a certeza? O módulo deixa de indexar e a loja volta à pesquisa nativa do PrestaShop. Os seus produtos não são afetados."),
    "Background color": ("Color de fondo", "Hintergrundfarbe", "Couleur de fond", "Colore di sfondo", "Cor de fundo"),
    "Badge": ("Distintivo", "Badge", "Badge", "Badge", "Selo"),
    "Badges": ("Distintivos", "Badges", "Badges", "Badge", "Selos"),
    "Batch size": ("Tamaño del lote", "Stapelgröße", "Taille du lot", "Dimensione del lotto", "Tamanho do lote"),
    "Categories": ("Categorías", "Kategorien", "Catégories", "Categorie", "Categorias"),
    "Category badge": ("Distintivo de categoría", "Kategorie-Badge", "Badge de catégorie", "Badge di categoria", "Selo de categoria"),
    "Category badges": ("Distintivos de categoría", "Kategorie-Badges", "Badges de catégorie", "Badge di categoria", "Selos de categoria"),
    "Category filter": ("Filtro de categorías", "Kategoriefilter", "Filtre de catégories", "Filtro categorie", "Filtro de categorias"),
    "Color": ("Color", "Farbe", "Couleur", "Colore", "Cor"),
    "Connected": ("Conectado", "Verbunden", "Connecté", "Connesso", "Ligado"),
    "Connected data sources": ("Fuentes de datos conectadas", "Verbundene Datenquellen", "Sources de données connectées", "Origini dati connesse", "Fontes de dados ligadas"),
    "Connection": ("Conexión", "Verbindung", "Connexion", "Connessione", "Ligação"),
    "Data source slug": ("Slug de la fuente de datos", "Datenquellen-Slug", "Slug de la source de données", "Slug origine dati", "Slug da fonte de dados"),
    "Default: https://app.mibizum.io": ("Por defecto: https://app.mibizum.io", "Standard: https://app.mibizum.io", "Par défaut : https://app.mibizum.io", "Predefinito: https://app.mibizum.io", "Predefinição: https://app.mibizum.io"),
    "Delete selected": ("Eliminar seleccionados", "Ausgewählte löschen", "Supprimer la sélection", "Elimina selezionati", "Eliminar selecionados"),
    "Delete the selected items?": ("¿Eliminar los elementos seleccionados?", "Ausgewählte Einträge löschen?", "Supprimer les éléments sélectionnés ?", "Eliminare gli elementi selezionati?", "Eliminar os itens selecionados?"),
    "Display": ("Visualización", "Anzeige", "Affichage", "Visualizzazione", "Apresentação"),
    "Drain done: %1$d sent, %2$d deleted, %3$d failed.": ("Vaciado completado: %1$d enviados, %2$d eliminados, %3$d fallidos.", "Abarbeitung fertig: %1$d gesendet, %2$d gelöscht, %3$d fehlgeschlagen.", "Vidage terminé : %1$d envoyés, %2$d supprimés, %3$d échoués.", "Svuotamento completato: %1$d inviati, %2$d eliminati, %3$d falliti.", "Esvaziamento concluído: %1$d enviados, %2$d eliminados, %3$d falhados."),
    "Drain failed.": ("El vaciado falló.", "Abarbeitung fehlgeschlagen.", "Le vidage a échoué.", "Svuotamento non riuscito.", "O esvaziamento falhou."),
    "Drain queue now": ("Vaciar la cola ahora", "Warteschlange jetzt abarbeiten", "Vider la file maintenant", "Svuota la coda ora", "Esvaziar a fila agora"),
    "Enable Mibizum": ("Activar Mibizum", "Mibizum aktivieren", "Activer Mibizum", "Attiva Mibizum", "Ativar o Mibizum"),
    "Fallback label": ("Etiqueta alternativa", "Ausweich-Beschriftung", "Libellé de repli", "Etichetta di riserva", "Rótulo alternativo"),
    "Feature": ("Característica", "Eigenschaft", "Caractéristique", "Caratteristica", "Característica"),
    "Feature and attribute badges": ("Distintivos de característica y atributo", "Eigenschafts- und Attribut-Badges", "Badges de caractéristique et d'attribut", "Badge di caratteristica e attributo", "Selos de característica e atributo"),
    "Feature badge": ("Distintivo de característica", "Eigenschafts-Badge", "Badge de caractéristique", "Badge caratteristica", "Selo de característica"),
    "Feature badges": ("Distintivos de característica", "Eigenschafts-Badges", "Badges de caractéristique", "Badge caratteristica", "Selos de característica"),
    "Featured": ("Destacado", "Hervorgehoben", "En vedette", "In evidenza", "Em destaque"),
    "Featured badge": ("Distintivo de destacado", "Hervorgehoben-Badge", "Badge en vedette", "Badge in evidenza", "Selo de destaque"),
    "Featured label": ("Etiqueta de destacado", "Beschriftung für Hervorgehoben", "Libellé en vedette", "Etichetta in evidenza", "Rótulo de destaque"),
    "HTTP timeout per request.": ("Tiempo de espera HTTP por petición.", "HTTP-Timeout pro Anfrage.", "Délai HTTP par requête.", "Timeout HTTP per richiesta.", "Tempo limite HTTP por pedido."),
    "ID": ("ID", "ID", "ID", "ID", "ID"),
    "Icon URL": ("URL del icono", "Icon-URL", "URL de l'icône", "URL icona", "URL do ícone"),
    "Private API key": ("Clave privada", "Privater API-Schlüssel", "Clé d'API privée", "Chiave API privata", "Chave API privada"),
    "Indexing": ("Indexación", "Indexierung", "Indexation", "Indicizzazione", "Indexação"),
    "Label": ("Etiqueta", "Beschriftung", "Libellé", "Etichetta", "Rótulo"),
    "Language": ("Idioma", "Sprache", "Langue", "Lingua", "Idioma"),
    "Last units": ("Últimas unidades", "Letzte Einheiten", "Dernières unités", "Ultime unità", "Últimas unidades"),
    "Last units badge": ("Distintivo de últimas unidades", "Badge für letzte Einheiten", "Badge dernières unités", "Badge ultime unità", "Selo de últimas unidades"),
    "Last units label": ("Etiqueta de últimas unidades", "Beschriftung für letzte Einheiten", "Libellé dernières unités", "Etichetta ultime unità", "Rótulo de últimas unidades"),
    "Last units threshold": ("Umbral de últimas unidades", "Schwelle für letzte Einheiten", "Seuil dernières unités", "Soglia ultime unità", "Limite de últimas unidades"),
    "Leave empty to pick automatically.": ("Déjalo vacío para elegir automáticamente.", "Leer lassen, um automatisch zu wählen.", "Laisser vide pour choisir automatiquement.", "Lascia vuoto per scegliere automaticamente.", "Deixe vazio para escolher automaticamente."),
    "Lower wins when several badges match a product.": ("El más bajo gana cuando varios distintivos coinciden con un producto.", "Niedriger gewinnt, wenn mehrere Badges auf ein Produkt zutreffen.", "Le plus bas l'emporte lorsque plusieurs badges correspondent à un produit.", "Il più basso vince quando più badge corrispondono a un prodotto.", "O mais baixo vence quando vários selos correspondem a um produto."),
    "Lowercase identifier, letters, numbers and dashes.": ("Identificador en minúsculas: letras, números y guiones.", "Bezeichner in Kleinbuchstaben, Buchstaben, Zahlen und Bindestriche.", "Identifiant en minuscules : lettres, chiffres et tirets.", "Identificatore minuscolo: lettere, numeri e trattini.", "Identificador em minúsculas: letras, números e hífenes."),
    "Manage the badges shown over the search results and on the storefront widget.": ("Gestiona los distintivos que se muestran en los resultados de búsqueda y en el widget de la tienda.", "Verwalten Sie die Badges, die über den Suchergebnissen und im Shop-Widget angezeigt werden.", "Gérez les badges affichés sur les résultats de recherche et le widget de la boutique.", "Gestisci i badge mostrati sui risultati di ricerca e nel widget del negozio.", "Faça a gestão dos selos mostrados nos resultados de pesquisa e no widget da loja."),
    "Max attempts": ("Intentos máximos", "Maximale Versuche", "Tentatives maximales", "Tentativi massimi", "Tentativas máximas"),
    "Mibizum Search": ("Mibizum Search", "Mibizum Search", "Mibizum Search", "Mibizum Search", "Mibizum Search"),
    "Mibizum category badges": ("Mibizum: distintivos de categoría", "Mibizum: Kategorie-Badges", "Mibizum : badges de catégorie", "Mibizum: badge di categoria", "Mibizum: selos de categoria"),
    "Mibizum feature badges": ("Mibizum: distintivos de característica", "Mibizum: Eigenschafts-Badges", "Mibizum : badges de caractéristique", "Mibizum: badge caratteristica", "Mibizum: selos de característica"),
    "Mibizum system badges": ("Mibizum: distintivos de sistema", "Mibizum: System-Badges", "Mibizum : badges système", "Mibizum: badge di sistema", "Mibizum: selos de sistema"),
    "New": ("Nuevo", "Neu", "Nouveau", "Nuovo", "Novo"),
    "New badge": ("Distintivo de nuevo", "Neu-Badge", "Badge nouveau", "Badge nuovo", "Selo de novo"),
    "New for how many days": ("Días que se considera nuevo", "Wie viele Tage als neu", "Nombre de jours considéré comme nouveau", "Per quanti giorni è nuovo", "Durante quantos dias é novo"),
    "New label": ("Etiqueta de nuevo", "Beschriftung für Neu", "Libellé nouveau", "Etichetta nuovo", "Rótulo de novo"),
    "No": ("No", "Nein", "Non", "No", "Não"),
    "Not configured": ("Sin configurar", "Nicht konfiguriert", "Non configuré", "Non configurato", "Não configurado"),
    "On sale": ("En oferta", "Im Angebot", "En promotion", "In offerta", "Em promoção"),
    "On sale badge": ("Distintivo de oferta", "Angebot-Badge", "Badge promotion", "Badge offerta", "Selo de promoção"),
    "On sale label": ("Etiqueta de oferta", "Beschriftung für Angebot", "Libellé promotion", "Etichetta offerta", "Rótulo de promoção"),
    "One Mibizum data source per shop and language.": ("Una fuente de datos Mibizum por tienda e idioma.", "Eine Mibizum-Datenquelle pro Shop und Sprache.", "Une source de données Mibizum par boutique et langue.", "Un'origine dati Mibizum per negozio e lingua.", "Uma fonte de dados Mibizum por loja e idioma."),
    "Optional. Limit the badge to products in these categories. Leave empty for all.": ("Opcional. Limita el distintivo a los productos de estas categorías. Déjalo vacío para todas.", "Optional. Begrenzt das Badge auf Produkte in diesen Kategorien. Leer lassen für alle.", "Facultatif. Limite le badge aux produits de ces catégories. Laisser vide pour toutes.", "Facoltativo. Limita il badge ai prodotti di queste categorie. Lascia vuoto per tutte.", "Opcional. Limita o selo aos produtos destas categorias. Deixe vazio para todas."),
    "Out of stock": ("Sin stock", "Nicht vorrätig", "En rupture de stock", "Esaurito", "Sem stock"),
    "Out of stock badge": ("Distintivo de sin stock", "Nicht-vorrätig-Badge", "Badge rupture de stock", "Badge esaurito", "Selo de sem stock"),
    "Out of stock label": ("Etiqueta de sin stock", "Beschriftung für nicht vorrätig", "Libellé rupture de stock", "Etichetta esaurito", "Rótulo de sem stock"),
    "Paste the snippet from the Mibizum panel. It is injected verbatim in the page head.": ("Pega el snippet del panel de Mibizum. Se inyecta tal cual en la cabecera de la página.", "Fügen Sie den Snippet aus dem Mibizum-Panel ein. Er wird unverändert in den Seitenkopf eingefügt.", "Collez le snippet depuis le panneau Mibizum. Il est injecté tel quel dans l'en-tête de la page.", "Incolla lo snippet dal pannello Mibizum. Viene inserito così com'è nell'intestazione della pagina.", "Cole o snippet do painel Mibizum. É inserido tal e qual no cabeçalho da página."),
    "Pending in queue:": ("Pendientes en la cola:", "In der Warteschlange:", "En attente dans la file :", "In coda:", "Pendentes na fila:"),
    "Position": ("Posición", "Position", "Position", "Posizione", "Posição"),
    "Priority": ("Prioridad", "Priorität", "Priorité", "Priorità", "Prioridade"),
    "Privacy first search: background indexing, an instant search widget, and a native search override with automatic fallback to native search.": ("Búsqueda centrada en la privacidad: indexación en segundo plano, widget de búsqueda instantánea y sustitución de la búsqueda nativa con vuelta automática a la búsqueda nativa.", "Datenschutzorientierte Suche: Hintergrundindexierung, ein Sofortsuche-Widget und eine Überlagerung der nativen Suche mit automatischem Rückfall auf die native Suche.", "Recherche respectueuse de la vie privée : indexation en arrière-plan, widget de recherche instantanée et remplacement de la recherche native avec repli automatique vers la recherche native.", "Ricerca attenta alla privacy: indicizzazione in background, un widget di ricerca istantanea e una sostituzione della ricerca nativa con ritorno automatico alla ricerca nativa.", "Pesquisa que respeita a privacidade: indexação em segundo plano, um widget de pesquisa instantânea e substituição da pesquisa nativa com regresso automático à pesquisa nativa."),
    "Products in the index:": ("Productos en el índice:", "Produkte im Index:", "Produits dans l'index :", "Prodotti nell'indice:", "Produtos no índice:"),
    "Products in these categories get this badge.": ("Los productos de estas categorías reciben este distintivo.", "Produkte in diesen Kategorien erhalten dieses Badge.", "Les produits de ces catégories reçoivent ce badge.", "I prodotti di queste categorie ricevono questo badge.", "Os produtos destas categorias recebem este selo."),
    "Products per drain cycle (1 to 500).": ("Productos por ciclo de vaciado (1 a 500).", "Produkte pro Abarbeitungszyklus (1 bis 500).", "Produits par cycle de vidage (1 à 500).", "Prodotti per ciclo di svuotamento (1 a 500).", "Produtos por ciclo de esvaziamento (1 a 500)."),
    "Read scope (search). Used by the search override and the widget snippet, so it is safe to expose. Leave blank to keep the current key.": ("Ámbito de lectura (búsqueda). La usan la sustitución de búsqueda y el snippet del widget, así que es segura de exponer. Déjalo en blanco para mantener la clave actual.", "Lesezugriff (Suche). Wird von der Suchüberlagerung und dem Widget-Snippet verwendet, daher ist die Offenlegung unbedenklich. Leer lassen, um den aktuellen Schlüssel zu behalten.", "Portée de lecture (recherche). Utilisée par le remplacement de recherche et le snippet du widget, donc son exposition est sans risque. Laisser vide pour conserver la clé actuelle.", "Ambito di lettura (ricerca). Usata dalla sostituzione della ricerca e dallo snippet del widget, quindi è sicuro esporla. Lascia vuoto per mantenere la chiave attuale.", "Âmbito de leitura (pesquisa). Usada pela substituição da pesquisa e pelo snippet do widget, por isso pode ser exposta com segurança. Deixe em branco para manter a chave atual."),
    "Resync all products": ("Resincronizar todos los productos", "Alle Produkte neu synchronisieren", "Resynchroniser tous les produits", "Risincronizza tutti i prodotti", "Ressincronizar todos os produtos"),
    "Resync could not run. Check the connection and keys.": ("No se pudo resincronizar. Comprueba la conexión y las claves.", "Neusynchronisierung fehlgeschlagen. Prüfen Sie Verbindung und Schlüssel.", "La resynchronisation n'a pas pu s'exécuter. Vérifiez la connexion et les clés.", "Impossibile risincronizzare. Controlla la connessione e le chiavi.", "Não foi possível ressincronizar. Verifique a ligação e as chaves."),
    "Resync started: %1$d products queued, %2$d sent in this pass. The rest drain via the cron.": ("Resincronización iniciada: %1$d productos en cola, %2$d enviados en esta pasada. El resto se vacía mediante el cron.", "Neusynchronisierung gestartet: %1$d Produkte in der Warteschlange, %2$d in diesem Durchlauf gesendet. Der Rest wird per Cron abgearbeitet.", "Resynchronisation lancée : %1$d produits en file, %2$d envoyés lors de ce passage. Le reste est vidé via le cron.", "Risincronizzazione avviata: %1$d prodotti in coda, %2$d inviati in questo passaggio. Il resto viene svuotato tramite il cron.", "Ressincronização iniciada: %1$d produtos em fila, %2$d enviados nesta passagem. O resto é esvaziado pelo cron."),
    "Retries before a queued item is dropped.": ("Reintentos antes de descartar un elemento en cola.", "Wiederholungen, bevor ein Eintrag in der Warteschlange verworfen wird.", "Nouvelles tentatives avant qu'un élément en file ne soit abandonné.", "Tentativi prima che un elemento in coda venga scartato.", "Tentativas antes de descartar um item em fila."),
    "Save": ("Guardar", "Speichern", "Enregistrer", "Salva", "Guardar"),
    "Public API key": ("Clave pública", "Öffentlicher API-Schlüssel", "Clé d'API publique", "Chiave API pubblica", "Chave API pública"),
    "Settings updated. The shop falls back to native search until the connection is enabled with valid keys.": ("Ajustes guardados. La tienda usa la búsqueda nativa hasta que la conexión esté activada con claves válidas.", "Einstellungen gespeichert. Der Shop nutzt die native Suche, bis die Verbindung mit gültigen Schlüsseln aktiviert ist.", "Réglages enregistrés. La boutique utilise la recherche native jusqu'à ce que la connexion soit activée avec des clés valides.", "Impostazioni salvate. Il negozio usa la ricerca nativa finché la connessione non è attivata con chiavi valide.", "Definições guardadas. A loja usa a pesquisa nativa até a ligação ser ativada com chaves válidas."),
    "Shape": ("Forma", "Form", "Forme", "Forma", "Forma"),
    "Shop": ("Tienda", "Shop", "Boutique", "Negozio", "Loja"),
    "Show the instant search widget": ("Mostrar el widget de búsqueda instantánea", "Sofortsuche-Widget anzeigen", "Afficher le widget de recherche instantanée", "Mostra il widget di ricerca istantanea", "Mostrar o widget de pesquisa instantânea"),
    "Shown when a product has no value for the feature. Leave empty to skip those products.": ("Se muestra cuando un producto no tiene valor para la característica. Déjalo vacío para omitir esos productos.", "Wird angezeigt, wenn ein Produkt keinen Wert für die Eigenschaft hat. Leer lassen, um diese Produkte zu überspringen.", "Affiché lorsqu'un produit n'a pas de valeur pour la caractéristique. Laisser vide pour ignorer ces produits.", "Mostrato quando un prodotto non ha valore per la caratteristica. Lascia vuoto per saltare quei prodotti.", "Apresentado quando um produto não tem valor para a característica. Deixe vazio para ignorar esses produtos."),
    "Slug": ("Slug", "Slug", "Slug", "Slug", "Slug"),
    "Status": ("Estado", "Status", "Statut", "Stato", "Estado"),
    "Storefront widget": ("Widget de la tienda", "Shop-Widget", "Widget de la boutique", "Widget del negozio", "Widget da loja"),
    "System badge look": ("Aspecto del distintivo de sistema", "Aussehen des System-Badges", "Apparence du badge système", "Aspetto del badge di sistema", "Aparência do selo de sistema"),
    "System badges": ("Distintivos de sistema", "System-Badges", "Badges système", "Badge di sistema", "Selos de sistema"),
    "Text color": ("Color del texto", "Textfarbe", "Couleur du texte", "Colore del testo", "Cor do texto"),
    "The product value for this feature becomes the badge label.": ("El valor del producto para esta característica se convierte en la etiqueta del distintivo.", "Der Produktwert für diese Eigenschaft wird zur Badge-Beschriftung.", "La valeur du produit pour cette caractéristique devient le libellé du badge.", "Il valore del prodotto per questa caratteristica diventa l'etichetta del badge.", "O valor do produto para esta característica torna-se o rótulo do selo."),
    "Timeout (seconds)": ("Tiempo de espera (segundos)", "Timeout (Sekunden)", "Délai (secondes)", "Timeout (secondi)", "Tempo limite (segundos)"),
    "Webcron URL:": ("URL del webcron:", "Webcron-URL:", "URL du webcron :", "URL webcron:", "URL do webcron:"),
    "Widget snippet": ("Snippet del widget", "Widget-Snippet", "Snippet du widget", "Snippet del widget", "Snippet do widget"),
    "Wire this to the Cron tasks module or a system cron. Add &full=1 for a full reindex.": ("Conéctalo al módulo Tareas Cron o a un cron del sistema. Añade &full=1 para una reindexación completa.", "Verbinden Sie dies mit dem Modul Cron-Aufgaben oder einem System-Cron. Fügen Sie &full=1 für eine vollständige Neuindexierung hinzu.", "Reliez ceci au module Tâches Cron ou à un cron système. Ajoutez &full=1 pour une réindexation complète.", "Collega questo al modulo Attività Cron o a un cron di sistema. Aggiungi &full=1 per una reindicizzazione completa.", "Ligue isto ao módulo Tarefas Cron ou a um cron do sistema. Adicione &full=1 para uma reindexação completa."),
    "Write scope (indexing). Stored encrypted, never sent to the browser. If it is ever exposed, regenerate it in the Mibizum panel. Leave blank to keep the current key.": ("Ámbito de escritura (indexación). Se guarda cifrada y nunca se envía al navegador. Si se expone, regenérala en el panel de Mibizum. Déjalo en blanco para mantener la clave actual.", "Schreibzugriff (Indexierung). Verschlüsselt gespeichert, niemals an den Browser gesendet. Falls er offengelegt wird, im Mibizum-Panel neu generieren. Leer lassen, um den aktuellen Schlüssel zu behalten.", "Portée d'écriture (indexation). Stockée chiffrée, jamais envoyée au navigateur. Si elle est exposée, régénérez-la dans le panneau Mibizum. Laisser vide pour conserver la clé actuelle.", "Ambito di scrittura (indicizzazione). Memorizzata cifrata, mai inviata al browser. Se viene esposta, rigenerala nel pannello Mibizum. Lascia vuoto per mantenere la chiave attuale.", "Âmbito de escrita (indexação). Guardada cifrada, nunca enviada ao navegador. Se for exposta, regenere-a no painel Mibizum. Deixe em branco para manter a chave atual."),
    "Yes": ("Sí", "Ja", "Oui", "Sì", "Sim"),
    "Set up Mibizum Search": ("Configurar Mibizum Search", "Mibizum Search einrichten", "Configurer Mibizum Search", "Configura Mibizum Search", "Configurar o Mibizum Search"),
    "This wizard will connect this store": ("Este asistente conectará esta tienda", "Dieser Assistent verbindet diesen Shop", "Cet assistant connectera cette boutique", "Questa procedura guidata collegherà questo negozio", "Este assistente vai ligar esta loja"),
    "to Mibizum: create or sign in to your account, get the keys, and run the first index.": ("a Mibizum: crea o inicia sesión en tu cuenta, obtén las claves y lanza la primera indexación.", "mit Mibizum: Konto erstellen oder anmelden, Schlüssel holen und die erste Indexierung starten.", "à Mibizum : créez votre compte ou connectez-vous, récupérez les clés et lancez la première indexation.", "a Mibizum: crea o accedi al tuo account, ottieni le chiavi e avvia la prima indicizzazione.", "ao Mibizum: crie ou inicie sessão na sua conta, obtenha as chaves e lance a primeira indexação."),
    "The storefront widget is configured separately, from the module settings.": ("El widget de la tienda se configura aparte, desde los ajustes del módulo.", "Das Shop-Widget wird separat in den Moduleinstellungen konfiguriert.", "Le widget de la boutique se configure séparément, depuis les réglages du module.", "Il widget del negozio si configura a parte, dalle impostazioni del modulo.", "O widget da loja configura-se à parte, nas definições do módulo."),
    "Continue": ("Continuar", "Weiter", "Continuer", "Continua", "Continuar"),
    "Configure manually": ("Configurar manualmente", "Manuell konfigurieren", "Configurer manuellement", "Configura manualmente", "Configurar manualmente"),
    "Later": ("Más tarde", "Später", "Plus tard", "Più tardi", "Mais tarde"),
    "Sign in or create your Mibizum account. When the keys are issued they are saved here, encrypted.": ("Inicia sesión o crea tu cuenta de Mibizum. Cuando se emitan las claves se guardan aquí, cifradas.", "Melden Sie sich an oder erstellen Sie Ihr Mibizum-Konto. Sobald die Schlüssel ausgestellt sind, werden sie hier verschlüsselt gespeichert.", "Connectez-vous ou créez votre compte Mibizum. Lorsque les clés sont émises, elles sont enregistrées ici, chiffrées.", "Accedi o crea il tuo account Mibizum. Quando le chiavi vengono emesse vengono salvate qui, cifrate.", "Inicie sessão ou crie a sua conta Mibizum. Quando as chaves são emitidas são guardadas aqui, cifradas."),
    "If this does not load, you can": ("Si esto no carga, puedes", "Wenn das nicht lädt, können Sie", "Si cela ne se charge pas, vous pouvez", "Se non si carica, puoi", "Se isto não carregar, pode"),
    "configure manually": ("configurar manualmente", "manuell konfigurieren", "configurer manuellement", "configurare manualmente", "configurar manualmente"),
    "Connection saved. Indexing your catalog in the background.": ("Conexión guardada. Indexando tu catálogo en segundo plano.", "Verbindung gespeichert. Ihr Katalog wird im Hintergrund indexiert.", "Connexion enregistrée. Indexation de votre catalogue en arrière-plan.", "Connessione salvata. Indicizzazione del catalogo in background.", "Ligação guardada. A indexar o seu catálogo em segundo plano."),
    "All set. Your search now uses the Mibizum engine.": ("Todo listo. Tu búsqueda ya usa el motor de Mibizum.", "Fertig. Ihre Suche verwendet jetzt die Mibizum-Engine.", "C'est prêt. Votre recherche utilise maintenant le moteur Mibizum.", "Tutto pronto. La tua ricerca ora usa il motore Mibizum.", "Tudo pronto. A sua pesquisa já usa o motor Mibizum."),
    "Go to settings": ("Ir a los ajustes", "Zu den Einstellungen", "Aller aux réglages", "Vai alle impostazioni", "Ir para as definições"),
    "Connection saved.": ("Conexión guardada.", "Verbindung gespeichert.", "Connexion enregistrée.", "Connessione salvata.", "Ligação guardada."),
    "No keys received from Mibizum.": ("No se recibieron claves de Mibizum.", "Keine Schlüssel von Mibizum erhalten.", "Aucune clé reçue de Mibizum.", "Nessuna chiave ricevuta da Mibizum.", "Não foram recebidas chaves do Mibizum."),
    "Could not save the connection.": ("No se pudo guardar la conexión.", "Verbindung konnte nicht gespeichert werden.", "Impossible d'enregistrer la connexion.", "Impossibile salvare la connessione.", "Não foi possível guardar a ligação."),
    "Indexing could not start.": ("No se pudo iniciar la indexación.", "Indexierung konnte nicht gestartet werden.", "L'indexation n'a pas pu démarrer.", "L'indicizzazione non è potuta partire.", "A indexação não pôde iniciar."),
    "Welcome to Mibizum Search.": ("Te damos la bienvenida a Mibizum Search.", "Willkommen bei Mibizum Search.", "Bienvenue sur Mibizum Search.", "Benvenuto in Mibizum Search.", "Bem-vindo ao Mibizum Search."),
    "Run the setup wizard to connect your store, or fill in the connection below.": ("Ejecuta el asistente de configuración para conectar tu tienda, o rellena la conexión más abajo.", "Führen Sie den Einrichtungsassistenten aus, um Ihren Shop zu verbinden, oder füllen Sie die Verbindung unten aus.", "Lancez l'assistant de configuration pour connecter votre boutique, ou remplissez la connexion ci-dessous.", "Esegui la procedura guidata per connettere il negozio, o compila la connessione qui sotto.", "Execute o assistente de configuração para ligar a sua loja, ou preencha a ligação abaixo."),
    "Start setup": ("Empezar configuración", "Einrichtung starten", "Démarrer la configuration", "Avvia configurazione", "Iniciar configuração"),
    "Mibizum setup": ("Configuración de Mibizum", "Mibizum-Einrichtung", "Configuration de Mibizum", "Configurazione Mibizum", "Configuração do Mibizum"),
    "The setup service could not be loaded right now.": ("El servicio de configuración no se pudo cargar ahora mismo.", "Der Einrichtungsdienst konnte gerade nicht geladen werden.", "Le service de configuration n'a pas pu être chargé pour le moment.", "Il servizio di configurazione non è stato caricato al momento.", "O serviço de configuração não pôde ser carregado neste momento."),
    "Retry": ("Reintentar", "Erneut versuchen", "Réessayer", "Riprova", "Tentar novamente"),
    "Connecting to the setup service...": ("Conectando con el servicio de configuración...", "Verbindung zum Einrichtungsdienst wird hergestellt...", "Connexion au service de configuration...", "Connessione al servizio di configurazione...", "A ligar ao serviço de configuração..."),
    "Back to Mibizum Search": ("Volver a Mibizum Search", "Zurück zu Mibizum Search", "Retour à Mibizum Search", "Torna a Mibizum Search", "Voltar ao Mibizum Search"),
}

CALL = re.compile(r"\$this->l\(")
TPL_CALL = re.compile(r"""\{l\s+s=(['"])((?:\\.|(?!\1).)*)\1""")


def extract_tpl(path):
    """Extract {l s='...' mod=...} strings from a Smarty template."""
    txt = open(path, encoding='utf-8').read()
    out = []
    for q, s in TPL_CALL.findall(txt):
        s2 = s.replace("\\'", "'").replace('\\"', '"').replace('\\\\', '\\')
        if s2:
            out.append(s2)
    return out


def extract(path):
    """Return ordered list of (string) from $this->l(...) calls (concatenation aware)."""
    txt = open(path, encoding='utf-8').read()
    out = []
    for m in CALL.finditer(txt):
        i = m.end()
        depth = 1
        buf = ''
        while i < len(txt) and depth > 0:
            c = txt[i]
            if c in "'\"":
                quote = c
                i += 1
                lit = ''
                while i < len(txt):
                    if txt[i] == '\\':
                        lit += txt[i:i + 2]
                        i += 2
                        continue
                    if txt[i] == quote:
                        break
                    lit += txt[i]
                    i += 1
                buf += lit
                i += 1
                continue
            if c == '(':
                depth += 1
            elif c == ')':
                depth -= 1
                if depth == 0:
                    break
            i += 1
        s = buf.replace("\\'", "'").replace('\\"', '"').replace('\\\\', '\\')
        if s:
            out.append(s)
    return out


def md5key(source, string):
    escaped = re.sub(r"\\*'", lambda mm: "\\'", string)
    return ('<{' + MODULE + '}prestashop>' + source).lower() + '_' + hashlib.md5(escaped.encode('utf-8')).hexdigest()


def php_escape(s):
    return s.replace('\\', '\\\\').replace("'", "\\'")


def main():
    # collect (source, string) pairs, deduped per source
    pairs = []
    seen = set()
    missing = set()
    sources = [(rel, src, extract) for rel, src in FILES.items()]
    sources += [(rel, src, extract_tpl) for rel, src in TPL_FILES.items()]
    for rel, source, fn in sources:
        for s in fn(os.path.join(ROOT, rel)):
            k = (source, s)
            if k in seen:
                continue
            seen.add(k)
            pairs.append((source, s))
            if s not in T:
                missing.add(s)

    if missing:
        print('MISSING TRANSLATIONS:')
        for s in sorted(missing):
            print('  - ' + s)
        raise SystemExit(1)

    os.makedirs(os.path.join(ROOT, 'translations'), exist_ok=True)
    for idx, iso in enumerate(LOCALES):
        lines = ["<?php", "", "global $_MODULE;", "$_MODULE = array();"]
        for source, s in pairs:
            key = md5key(source, s)
            val = T[s][idx]
            lines.append("$_MODULE['" + php_escape(key) + "'] = '" + php_escape(val) + "';")
        lines.append("")
        path = os.path.join(ROOT, 'translations', iso + '.php')
        open(path, 'w', encoding='utf-8').write("\n".join(lines))
        print('wrote %s (%d entries)' % (path, len(pairs)))


if __name__ == '__main__':
    main()
