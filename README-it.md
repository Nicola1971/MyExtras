# MyExtras

**ulteriori info e instruzioni**: https://www.tattoocms.it/extras/modules/myextras.html

[English](README.md) | **Italiano**

**Gestore di extras per Evolution CMS 1.4.x e 3.x (extras legacy)**

MyExtras è un fork del modulo **Extras** (Store) di Evolution CMS, di Bumkaka & Dmi3yy, pensato per gli
sviluppatori che installano spesso i propri extras, o extras che non sono presenti nel catalogo ufficiale.
Invece di usare il server `extras`, legge i pacchetti direttamente dai **repository GitHub**, tuoi o di
altri sviluppatori, e da **cataloghi JSON** pubblicati su un sito, e li installa con lo stesso installer di Extras.

Su Evolution 3.x MyExtras installa solo gli extras legacy: vedi [Evolution 3.x](#evolution-3x).

## Funzionalità principali

- **I tuoi repository GitHub**: mostra i repository di uno o più utenti o organizzazioni, filtrati per topic, con
  le versioni prese da release e tag. Un piccolo manifest facoltativo (`evo-extra.json`) indica tipo, nome,
  categoria e immagine ([dettagli](#preparare-un-repository-github)).
- **Repository di altri sviluppatori**: basta indicarli come `owner/repo`, anche senza topic né manifest.
- **Repository privati**, con un token GitHub in sola lettura ([dettagli](#repository-privati)).
- **Cataloghi JSON** su un sito o in un file del sito, con verifica SHA-256 facoltativa degli ZIP
  ([dettagli](#catalogo-json-su-un-sito)).
- **Preferiti**: gli extras che usi in ogni progetto, con una categoria dedicata e l'installazione in un solo clic
  di quelli che mancano ([dettagli](#preferiti)).
- **Installa con opzioni**: ogni extra si installa con l'installer veloce; dalla finestra dei dettagli puoi aprire
  l'installer con opzioni per vedere e scegliere gli elementi di un pacchetto ([dettagli](#installa-con-opzioni)).
- **In evidenza**: chi pubblica un catalogo può mettere in evidenza alcuni extras (nuovi o particolarmente
  interessanti) con `"featured": true`; hanno una categoria dedicata e un'icona sulla scheda.
- **Novità**: una categoria automatica con gli extras la cui ultima versione è uscita negli ultimi giorni (30 di
  default). Aprendola, l'elenco passa all'ordine dal più recente; uscendo torna l'ordinamento di prima.
- **Aggiornamenti**: riconosce gli extras già installati e la loro versione, e raccoglie in una categoria quelli
  per cui esiste una versione più recente. Come *Novità*, si apre con le release più recenti in cima.
- **Widget nella dashboard** (pacchetto separato, facoltativo): elenca gli extras da aggiornare nella pagina iniziale
  del manager, con un link al modulo ([dettagli](#widget-della-dashboard)).
- **Catalogo veloce**: si apre subito dalla cache e si aggiorna in secondo piano; rispetta i limiti dell'API GitHub
  ([dettagli](#limite-di-richieste-github-e-token)).
- **Ricerca, ordinamento e filtri**: ordinamento per nome o per data dell'ultima release, nei due sensi, filtro per tipo di
  elemento (snippet, plugin, moduli…);
  facoltativamente, con un clic su una fonte nel riquadro *Sorgenti* si vedono solo i suoi extras. Le fonti sono
  divise in utenti/organizzazioni GitHub, extra repository (per proprietario) e cataloghi JSON, e anche ogni
  gruppo funziona da filtro.
- **Disinstallazione**: un pulsante rosso sugli extras installati elenca gli elementi del pacchetto presenti nel
  manager (anche le copie disattivate dei plugin aggiornati) e, facoltativamente, i file del pacchetto copiati nel
  sito. I template ancora usati da documenti non vengono tolti, le TV in uso chiedono una conferma in più, le
  cartelle vengono tolte solo se restano vuote. Facoltativamente (casella, non selezionata di default) prima
  viene salvata una copia di backup in `assets/cache/myextras/backup/`.
- **README**: la finestra dei dettagli può mostrare il README dell'extra (dal repository GitHub, oppure dal campo
  `readme` di un catalogo JSON, o dal repository GitHub indicato come sua `homepage`).
- **Stesso extra in più fonti** (per esempio un fork): la scheda mostra una piccola icona e la finestra dei
  dettagli elenca le altre fonti.
- **Installazione più sicura** rispetto all'originale: il server scarica solo pacchetti presenti nel catalogo e
  copia nel sito solo le cartelle consentite ([dettagli](#sicurezza-differenze-dalloriginale)).
- **Siti dei clienti**: solo gli utenti che scegli possono installare e disinstallare; gli altri vedono il catalogo in
  sola lettura ([dettagli](#siti-dei-clienti-utenti-in-sola-lettura)).
- **Convive con Extras**: usa cartella, cache e GUID propri, quindi lo Store originale resta disponibile.
- Interfaccia e messaggi in **italiano, inglese, tedesco, spagnolo, francese, olandese, russo e ucraino**, secondo
  la lingua del manager (su Evolution 1.4 e 3.x). Le altre lingue usano l'inglese.

## Installazione

1. Carica lo ZIP dal pannello "Installa da file" dello Store originale **oppure** copia a mano
   `assets/modules/myextras/` nel sito e crea un modulo con il codice di
   `install/assets/modules/myextras.tpl` (tutto ciò che segue il docblock) e le proprietà indicate in `@properties`.
2. Apri il modulo → scheda **Configurazione** e imposta le sorgenti.

## Configurazione

| Parametro (scheda Configurazione) | Default | Descrizione |
|---|---|---|
| Module title | MyExtras | Titolo mostrato nel modulo |
| Module icon | fa fa-github | Icona accanto al titolo del modulo: classi Font Awesome, per esempio `fa fa-heart` |
| GitHub users/organizations | Nicola1971 | Utenti o organizzazioni GitHub, separati da virgola |
| Required GitHub topic | evo-extra | Topic richiesto sui repository. **Vuoto** = tutti i repository che hanno un `evo-extra.json` (più lento: legge il manifest di ogni repo) |
| Extra repositories | | Repository aggiuntivi `owner/repo` (inclusi senza filtro topic; con token anche privati) |
| Show your private repositories | no | Mostra anche i tuoi repository **privati** con il topic richiesto (serve **GitHub token**; vedi sotto) |
| GitHub token | | Token GitHub in sola lettura (facoltativo). Alza il limite API da 60 a 5000 richieste/ora e permette i repo privati |
| Offer the default branch when there are no releases/tags | no | Se un repo non ha release né tag, offre lo ZIP del branch principale come versione `dev-main` |
| JSON catalogs | | Cataloghi JSON: URL (`https://…/packages.json`) o percorso dalla root del sito (`assets/files/packages.json`) |
| Catalog refresh on open | background | Aggiornamento del catalogo all'apertura: `background` = mostra subito la cache e, se è scaduta, la aggiorna in secondo piano; `manual` = solo con il pulsante "Aggiorna catalogo"; `auto` = attende l'aggiornamento prima di mostrare l'elenco |
| Favorite extras | | Extras preferiti: `owner/repo` per GitHub o `id` per i pacchetti dei cataloghi JSON, separati da virgola (vedi *Preferiti*) |
| GitHub topic that marks favorites | evo-extra-fav | Topic GitHub che rende preferito un repository |
| Catalog cache lifetime | 3600 | Secondi di validità della cache del catalogo (il pulsante "Aggiorna catalogo" la ignora) |
| Cache lifetime after errors | 300 | Se l'ultimo aggiornamento ha avuto errori, la cache vale solo questi secondi |
| Write installs to the system log | no | `yes` = le installazioni riuscite vengono scritte nel registro di sistema di Evo. Gli errori di installazione vengono registrati sempre |
| Missing image | type | Immagine degli extras che non ne hanno una (o la cui immagine non si carica): `type` = immagine predefinita del tipo di elemento (snippet, plugin, modulo…), `avatar` = avatar del proprietario GitHub |
| Versions shown per package | 10 | Versioni mostrate per pacchetto nella tendina |
| Package folders copied to the site | assets | Cartelle del pacchetto copiate nella root del sito; accetta anche sottocartelle (vedi *Patch del core e temi del manager*) |
| Allow packages to install outside the allowed folders | no | `yes` = tutte le cartelle del pacchetto vengono copiate nel sito (es. `manager/`, `core/`), come fa l'Extras originale: serve per le patch del core e i temi del manager. `install/`, le cartelle nascoste (`.github`…) e i file nella radice del pacchetto (README, LICENSE…) non vengono mai copiati |
| Verify SSL certificates | yes | Verifica dei certificati HTTPS (vedi nota WAMP) |
| Allow install from ZIP file | yes | Mostra il riquadro "Installa da file" |
| Users who can install and uninstall | | Nomi utente del manager, separati da virgola. Vuoto = tutti. Gli altri utenti vedono il catalogo in sola lettura (vedi *Siti dei clienti*) |
| Users who can see private repositories | | Nomi utente del manager, separati da virgola. Vuoto = tutti. Gli altri utenti non vedono gli extras dei repository privati né il riquadro Sorgenti; indipendente dal parametro precedente |
| New extras category (days since the latest release, 0: off) | 30 | La categoria *Novità* elenca gli extras la cui ultima versione è uscita negli ultimi N giorni. `0` = nessuna categoria *Novità* |
| Default sort order | name | Ordine iniziale dell'elenco: `name` (A-Z), `name_desc` (Z-A), `date` (data dell'ultima release, più recenti prima) o `date_asc` (più vecchie prima). La scelta fatta con il selettore viene ricordata nel browser |
| Sources panel | hidden | Cosa mostra il riquadro *Sorgenti*: `hidden` = nessun riquadro (il pulsante *Aggiorna catalogo* è nella barra, la data dell'ultimo aggiornamento nel suo suggerimento), `list` = le fonti configurate, `filter` = le fonti come filtro, divise in utenti/organizzazioni GitHub, extra repository (per proprietario) e cataloghi JSON. `filter` è utile soprattutto con cataloghi JSON di siti diversi |

Nell'ordine per data contano data e ora dell'ultima versione: per GitHub data e ora di pubblicazione della release
(i tag senza release non hanno data e finiscono in fondo), per i cataloghi JSON il campo `date`. È consigliato
`AAAA-MM-GG`, ma vengono convertiti anche `GG-MM-AAAA`, `GG/MM/AAAA`, `GG.MM.AAAA` (giorno prima del mese, come nei
TV data di Evo), `AAAA/MM/GG`, con o senza ora, i timestamp Unix e le date in inglese ("11 Dec 2026"); le date non
riconosciute contano come mancanti. Se il campo `date` contiene anche l'ora (`2026-12-22 15:30`), le release dello stesso
giorno vengono ordinate anche per ora; senza ora valgono come mezzanotte. Nel modulo le date sono mostrate nel formato scelto nella configurazione di
sistema di Evo ("Formato data").

## Preparare un repository GitHub

Struttura (la stessa degli extras Evo standard):

```
evo-extra.json                        ← facoltativo, metadati per lo store
assets/modules/myextras/…             ← copiato nel sito
install/assets/modules/myextras.tpl   ← letto dall'installer (docblock @name, @version, @properties…)
```

1. Aggiungi al repository il topic `evo-extra` (o quello impostato in **Required GitHub topic**): campo *Topics* nelle impostazioni *About* del repository.
2. Pubblica una **release** con tag `v1.2` o `1.2`. Se alla release è allegato un `.zip` viene usato quello,
   altrimenti lo ZIP generato da GitHub per il tag. Senza release vengono usati i tag.
3. Facoltativo: `evo-extra.json` nella root del branch principale. Questo è quello di MyExtras, con in più i campi
   facoltativi `image` e `favorite` (esempio anche in `assets/modules/myextras/examples/evo-extra.json`):

```json
{
  "name": "MyExtras",
  "type": "module",
  "name_in_evo": "MyExtras",
  "category": "Manager",
  "description": "Extras manager for GitHub repositories and JSON catalogs (fork of the Extras module)",
  "author": "Nicola1971",
  "image": "assets/modules/myextras/thumb.webp",
  "favorite": true
}
```

| Campo | Significato |
|---|---|
| `name` | Nome mostrato nello store. Se manca: il nome del repository |
| `type` | Tipo di elemento: `snippet`, `chunk`, `plugin`, `module`, `template`, `tv`, oppure `bundle` per un pacchetto con più tipi di elementi (`package`, usato fino alla 1.6.0, resta accettato). Se manca (o manca il manifest), MyExtras legge i file `.tpl` in `install/assets/…` del branch principale: l'elemento con il nome del repository dà tipo, nome e versione installata (es. FormLister, uno snippet con un plugin di aiuto, è uno snippet); se non c'è, elementi di un solo tipo danno quel tipo, ed elementi di tipi diversi fanno un `bundle` il cui elemento principale si sceglie nell'ordine module > plugin > snippet > template > chunk > tv. Senza file `.tpl` l'extra compare come **Altro**. Tutti i tipi usano l'installazione veloce; l'installer con opzioni si apre dalla finestra dei dettagli (vedi *Installa con opzioni*). Maiuscole e plurali sono ignorati (`Plugins` = `plugin`); qualsiasi altro valore (es. `Widgets`) rende l'extra **Altro** e, se non ha una `category`, diventa la sua categoria |
| `name_in_evo` | Nome esatto dell'elemento nel manager, usato per riconoscere se l'extra è installato, con quale versione, e se c'è un aggiornamento. Se manca: `name`. È accettato anche `name_in_modx`, il nome usato dallo Store originale |
| `category` | Categoria d'uso, testo libero: è il gruppo in cui l'extra compare nella colonna delle categorie. Per esempio le categorie di Extras: *Widgets*, *Resources*, *Users*, *Commerce*, *Gallery*, *Manager*, *Core*… Se manca, l'extra va nella categoria **Senza categoria** (il tipo di elemento ha un suo filtro) |
| `description` | Descrizione breve. Se manca: la descrizione del repository su GitHub |
| `author` | Autore. Se manca: il proprietario del repository |
| `image` | Miniatura facoltativa: URL assoluto o percorso nel repository (vedi *Immagine dell'extra*). Senza immagine la scheda mostra l'immagine predefinita del tipo di elemento, oppure l'avatar GitHub del proprietario (vedi *Missing image*) |
| `favorite` | `true` per segnare l'extra come preferito su tutti i siti che usano il repository. `false`, `"false"`, `"no"`, `"off"`, `"0"` e `""` valgono no |
| `featured` | `true` per mostrare l'extra nella categoria **In evidenza**, su tutti i siti che usano il repository (stessi valori sì/no di `favorite`) |
| `hidden` | `true` per escludere il repository dallo store |
| `asset` | Nome (o pattern, es. `*-install.zip`) dell'asset da usare quando una release ne ha più di uno |
| `version` | Versione da mostrare quando si usa il branch principale (repository senza release né tag) |
| `element_type` | Solo per i `bundle`, e non riguarda le categorie: indica il **tipo dell'elemento** (`snippet`, `chunk`, `plugin`, `module`, `template` o `tv`) il cui nome è in `name_in_evo`, così il modulo può riconoscere la versione installata. Esempio: un pacchetto con uno snippet principale più chunk e TV → `"type": "bundle"`, `"element_type": "snippet"`, `"name_in_evo": "NomeSnippet"` |

### Immagine dell'extra

L'immagine è facoltativa. Se la usi, mettila nella cartella dell'extra dentro `assets/`, per esempio
`assets/modules/nomeextra/thumb.webp`, `assets/snippets/nomeextra/thumb.webp` o
`assets/plugins/nomeextra/thumb.webp`, e indica quel percorso in `image`.

- Il percorso relativo viene trasformato nell'indirizzo `raw.githubusercontent.com` del branch principale,
  quindi l'immagine deve essere presente sul branch principale.
- Viene installata insieme all'extra, ma resta nella sua cartella: nessuna cartella nuova nella root del sito,
  con MyExtras come con lo Store originale. Lo Store originale invece copia nella root del sito cartelle come
  `docs/`: per questo è meglio non tenere l'immagine lì.
- Formati: quelli supportati dal browser (PNG, JPG, GIF, WebP, AVIF). WebP è il più leggero. Conviene usare la
  stessa proporzione per tutti gli extras (per esempio 600×300 px) e restare sotto i 50–80 KB.
- **Repository privati**: il browser non può leggere l'immagine da `raw` senza token, quindi indica un URL
  assoluto pubblico, per esempio un'immagine sul tuo sito.

La versione installata viene letta, come nello Store originale, dal `<strong>x.y</strong>` all'inizio della
descrizione dell'elemento (l'installer lo scrive dal `@version` del `.tpl`). Il confronto usa `version_compare`
(quindi 1.10 > 1.9).

## Preferiti

Pensati per gli extras che installi in quasi tutti i progetti. Un extra è preferito se:

- è elencato nel parametro **Favorite extras**: `owner/repo` per un repository GitHub (anche di altri sviluppatori:
  se non fa già parte del catalogo viene aggiunto automaticamente, come se fosse in **Extra repositories**) oppure l'`id`
  di un pacchetto di un catalogo JSON;
- il repository ha il topic indicato in **GitHub topic that marks favorites** (default `evo-extra-fav`)
  oppure il suo `evo-extra.json` contiene `"favorite": true`;
- nel catalogo JSON il pacchetto ha `"favorite": true`.

I preferiti compaiono nella categoria **Preferiti** e hanno una ★ sulla scheda. Il pulsante
**Installa i preferiti mancanti** mostra l'elenco, chiede conferma e installa uno dopo l'altro, all'ultima versione,
i preferiti non ancora installati, con l'esito di ciascuno.

Su un sito nuovo basta copiare la riga di **Favorite extras** nella configurazione del modulo.

I preferiti li sceglie chi usa il modulo. Gli extras **In evidenza**, invece, li sceglie chi pubblica il catalogo o
il repository (`"featured": true`) e sono gli stessi per tutti quelli che usano quella sorgente: una vetrina per
extras nuovi o particolarmente interessanti, con una categoria dedicata e un'icona blu sulla scheda.

## Installa con opzioni

Ogni extra viene installato con l'installer veloce, che installa tutti gli elementi del pacchetto. Per vedere cosa
contiene un pacchetto e scegliere quali elementi installare (utile con i bundle, per esempio un template con molti
chunk, TV, plugin e moduli), apri la finestra dei dettagli e fai clic su **Installa con opzioni**: si apre
l'installer con opzioni dell'Extras originale.

È utile anche negli aggiornamenti: puoi escludere gli elementi che hai personalizzato, per esempio dei chunk
modificati, così l'aggiornamento non li sovrascrive. La scelta vale solo per gli elementi del manager (snippet,
chunk, template, TV, plugin, moduli): i file del pacchetto in `assets/` vengono copiati sempre, quindi fai una
copia dei file personalizzati prima di aggiornare.

## Limite di richieste GitHub e token

Senza token GitHub concede **60 richieste API all'ora** per indirizzo IP. Ogni aggiornamento del catalogo ne usa
1 per l'elenco dei repository più 1–2 per repository (release, e tag se non ci sono release): con 20–30 repository
il limite si esaurisce in uno o due aggiornamenti. I repository senza `type` nel manifest usano una richiesta in più
per leggere l'elenco dei file, solo la prima volta e dopo nuovi commit. I manifest `evo-extra.json`, i file `.tpl` e i
download degli ZIP pubblici non contano nel limite.

Quando GitHub segnala il limite, il modulo smette subito di interrogare l'API, mostra il catalogo in cache e
indica tra quanti minuti riproverà; fino ad allora anche "Aggiorna catalogo" usa la cache.

Con un token il limite sale a **5000 richieste all'ora**. Per crearlo:

1. GitHub → foto profilo → **Settings** → **Developer settings** → **Personal access tokens** → **Fine-grained tokens** → **Generate new token**.
2. Nome (es. "MyExtras"), scadenza a scelta, **Repository access: Public repositories (read-only)**. Non servono altri permessi.
   Per i repository privati scegli invece *Only select repositories* e concedi **Contents: Read-only**.
3. Copia il token (inizia con `github_pat_`) nel parametro **GitHub token** del modulo.

### Repository privati

Il token deve poter leggere i repository privati: in **Repository access** scegli *Only select repositories*
(consigliato: solo quelli da mostrare nello store) o *All repositories*, e in **Repository permissions**
imposta **Contents: Read-only**. Un token creato con *Public repositories (read-only)* non vede i privati
e GitHub risponde 404 come se non esistessero.

Poi puoi:
- attivare **Show your private repositories**: MyExtras aggiunge i tuoi repository privati che hanno il topic richiesto
  (se **GitHub users/organizations** è impostato, solo quelli di quegli account);
- oppure elencarli uno per uno in **Extra repositories** (`owner/repo`), senza bisogno del topic.

Il token è salvato in chiaro nella configurazione del modulo (database): limita l'accesso ai soli repository
necessari e usa token diversi per siti diversi, così puoi revocarne uno senza toccare gli altri.


## Catalogo JSON su un sito

Esempio completo in `assets/modules/myextras/examples/packages.json`. Il file contiene un elenco `packages`;
per ogni pacchetto:

| Campo | Significato |
|---|---|
| `id` | **Obbligatorio.** Identificativo univoco nel catalogo; è anche quello da usare in **Favorite extras** |
| `title` | Nome mostrato nello store. Se manca: `id` |
| `type`, `name_in_evo`, `element_type`, `category`, `description`, `author`, `image`, `favorite`, `featured` | Come nel manifest `evo-extra.json` (vedi sopra). Qui `image` deve essere un URL assoluto |
| `homepage` | Link mostrato nei dettagli dell'extra (repository o pagina del progetto) |
| `readme` | Facoltativo: URL di un file Markdown mostrato dal pulsante *README*. Link e immagini relativi vengono risolti a partire dalla cartella del file |
| `versions` | **Obbligatorio.** Elenco delle versioni, dalla più recente: `version` (obbligatorio; una `v` iniziale viene ignorata, `v1.2` = `1.2`), `file` (obbligatorio, URL dello ZIP), `date` (usata per l'ordinamento per data; formati: vedi *Configurazione*), `sha256` (facoltativo: se indicato, lo ZIP scaricato viene verificato) |

Nei cataloghi remoti `file` può essere relativo all'URL del catalogo; nei cataloghi locali deve essere un URL
assoluto. Le versioni con un `file` senza dominio o senza percorso (es. `""` o `"https://"`, tipici di un campo vuoto)
vengono ignorate, così come i valori di `image` e `homepage` senza percorso (es. solo l'indirizzo del sito): la scheda
resta senza immagine / senza link.

## Widget della dashboard

Il widget che elenca nella dashboard del manager gli extras da aggiornare è un pacchetto separato,
**[DashboardMyExtras](https://github.com/Nicola1971/DashboardMyExtras)** (richiede MyExtras 1.7.1 o successivo): si
installa da MyExtras come qualsiasi altro extra. Widget e modulo hanno versioni proprie, così si aggiorna l'uno senza
l'altro.

Nella 1.7.0 il widget era compreso nel pacchetto del modulo (plugin *MyExtrasWidget*). Dalla 1.7.1 quel plugin non
mostra più nulla: dopo aver installato DashboardMyExtras puoi eliminarlo.

Per chi sviluppa un widget, il modulo offre una piccola interfaccia di dati (niente HTML, nessuna richiesta di rete:
legge il catalogo in cache):

```php
define('MYX_WIDGET', true);
require_once MODX_BASE_PATH . 'assets/modules/myextras/core.php';
$mod = MyExtras::findModule($modx);   // null: modulo assente, disattivato o non consentito a questo utente
$p   = $modx->parseProperties($mod['properties'], $mod['guid'], 'module');
$myx = new MyExtras($modx, is_array($p) ? $p : array());
$d   = $myx->dashboardData();         // null: l'utente non può installare e disinstallare
```

`$d` contiene `api` (versione dell'interfaccia, ora `1`), `updated` (timestamp del catalogo, `0` = nessun catalogo),
`when` ("Catalogo aggiornato: …" tradotto), `can_check` (il catalogo si può aggiornare in secondo piano) e `updates`:
una voce per extra con `id`, `title`, `type`, `type_label`, `installed`, `version`, `date`, `date_display`. Un POST a
`$myx->moduleUrl($mod['id']) . '&action=widget'` aggiorna il catalogo se è scaduto e risponde con gli stessi dati in
JSON (più `result`). `$myx->text($chiave)` restituisce le stringhe tradotte del modulo.

## Siti dei clienti (utenti in sola lettura)

Per lasciare MyExtras sul sito di un cliente, per gli aggiornamenti dei tuoi extras, senza che il cliente possa
installare o disinstallare nulla, imposta **Users who can install and uninstall** con il tuo nome utente del
manager (o più nomi, separati da virgola). Gli altri utenti vedono il catalogo in sola lettura: niente Installa,
Aggiorna, Reinstalla, Disinstalla, *Installa con opzioni*, *Installa i preferiti mancanti* e *Installa da file*;
vedono comunque quali extras sono installati e quali aggiornamenti ci sono. Il controllo è fatto sul server per
ogni azione, non solo nascondendo i pulsanti.

A parte, **Users who can see private repositories** nasconde a tutti gli altri gli extras dei repository privati (e
il riquadro Sorgenti, che elenca i repository). I due parametri sono indipendenti: per esempio un cliente può
installare e aggiornare i tuoi extras pubblici senza vedere quelli privati, oppure vedere tutto in sola lettura.

La protezione vale solo se il ruolo del cliente non può modificare i moduli: nei ruoli di Evo lascia *Esegui
modulo* e togli *Modifica modulo*, altrimenti il cliente può cambiare la configurazione (e leggere il token GitHub).
Per limitare anche gli extras installabili, imposta solo le tue fonti (il tuo utente GitHub, il tuo catalogo JSON).

Su Evolution 3.5 puoi anche scegliere quali ruoli possono eseguire MyExtras (ruolo → scheda *Moduli*): Evo decide chi
apre il modulo, questi parametri decidono cosa può fare ciascun utente al suo interno.

## Sicurezza (differenze dall'originale)

- Il browser invia solo **id pacchetto e versione**: l'URL dello ZIP è ricavato sul server dal catalogo.
  Lo Store originale scaricava qualsiasi URL passato in `?file=`.
- Token anti-CSRF su installazione, upload e aggiornamento del catalogo.
- Download con verifica SSL, controllo del codice HTTP e della firma ZIP (un 404 o una pagina d'errore non
  vengono più installati), SHA-256 facoltativo.
- Protezione "zip slip" (percorsi con `..` o assoluti rifiutati).
- Nel sito vengono copiate solo le cartelle in **Package folders copied to the site**: `.github/`, `docs/`, `src/`… restano fuori, a meno che **Allow packages to install outside the allowed folders** sia attivo.
- Il token GitHub viene inviato solo a `api.github.com` e `raw.githubusercontent.com`.
- Ogni installazione e disinstallazione viene registrata nel registro eventi del sistema (gli errori sempre, le operazioni riuscite solo se *Write installs to the system log* è attivo).

Resta vero che installare un extra significa eseguire codice PHP sul sito: includi solo sorgenti di cui ti fidi.
Il token è salvato in chiaro nelle proprietà del modulo: usa un token *fine-grained* in sola lettura.

## Nota WAMP / XAMPP

Se compare un errore di certificato SSL, PHP non trova i certificati CA: scarica `cacert.pem`
(https://curl.se/docs/caextract.html) e imposta in `php.ini` `curl.cainfo` e `openssl.cafile` con il suo percorso.
Disattivare **Verify SSL certificates** funziona ma è sconsigliato.

## Patch del core e temi del manager

Di default MyExtras copia nel sito solo le cartelle elencate in **Package folders copied to the site**
(`assets`). Una patch del core (`manager/includes/…`) o un tema del manager (`manager/media/style/nome-tema/…`)
ha bisogno anche di altre cartelle: imposta **Allow packages to install outside the allowed folders** a `yes` e
MyExtras copia tutte le cartelle del pacchetto, come fa l'Extras originale. I file vengono sovrascritti senza
chiedere conferma: prima di installare una patch del core fai una copia del sito.

Il pacchetto mantiene nello ZIP la struttura del sito (`manager/…`, `assets/…`). Un pacchetto senza elementi da
installare nel manager (senza cartella `install/`) non apre la finestra con le opzioni di installazione: MyExtras
copia i file e mostra l'esito.

## Evolution 3.x

Su Evolution 3.x MyExtras installa gli **extras legacy**, gli stessi della 1.4: pacchetti con la struttura
`install/assets/…` (snippet, plugin, moduli, chunk, template e TV) e i loro file in `assets/`. Usa l'installer della
1.4 attraverso l'API legacy `$modx->db`, che Evo 3 mantiene, e invia con ogni richiesta il token CSRF del manager
di Evo 3 (`_token`).

I pacchetti di Evo 3 basati su Composer (`composer.json`, `core/custom/packages`, service provider, migrazioni)
non sono supportati: vanno installati come previsto da Evo 3. Aggiungere `core` a
**Package folders copied to the site** copierebbe solo i loro file, senza la parte Composer e la registrazione
di cui hanno bisogno.
