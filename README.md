# MyExtras

**more info and instructions**: https://www.tattoocms.it/extras/modules/myextras.html

**English** | [Italiano](README-it.md)

**Extras manager for Evolution CMS 1.4.x and 3.x (legacy extras)**

MyExtras is a fork of the Evolution CMS **Extras** module (Store) by Bumkaka & Dmi3yy, made for developers who
often install their own extras, or extras that are not in the official catalog. Instead of the `extras`
server, it reads packages directly from **GitHub repositories**, yours or other developers', and from
**JSON catalogs** published on a website, and installs them with the same installer as Extras.

On Evolution 3.x MyExtras installs legacy extras only: see [Evolution 3.x](#evolution-3x).

## Main features

- **Your GitHub repositories**: lists the repositories of one or more users or organizations, filtered by topic,
  with versions taken from releases and tags. A small optional manifest (`evo-extra.json`) sets type, name,
  category and image ([details](#preparing-a-github-repository)).
- **Other developers' repositories**: just list them as `owner/repo`, even without topic or manifest.
- **Private repositories**, with a read-only GitHub token ([details](#private-repositories)).
- **JSON catalogs** on a website or in a file on the site, with optional SHA-256 verification of the ZIP files
  ([details](#json-catalog-on-a-website)).
- **Favorites**: the extras you use in every project, with their own category and one-click installation of the
  missing ones ([details](#favorites)).
- **Install with options**: every extra is installed with the fast installer; from the details window you can
  open the installer with options to see and choose the elements of a package ([details](#install-with-options)).
- **Featured**: catalog publishers can highlight extras (new or particularly interesting ones) with
  `"featured": true`; they get their own category and a badge on the card.
- **New**: an automatic category with the extras whose latest version was released in the last days (30 by
  default). Opening it switches the list to newest first; the previous order comes back when you leave it.
- **Updates**: recognizes installed extras and their version, and groups those with a newer version in a
  category. Like *New*, it opens with the newest releases first.
- **Dashboard widget** (separate package, optional): lists the extras to update on the manager home page, with a link
  to the module ([details](#dashboard-widget)).
- **Fast catalog**: opens instantly from the cache and refreshes in the background; respects the GitHub API limits
  ([details](#github-rate-limit-and-token)).
- **Search, sorting and filters**: sort by name or by date of the latest release, in both directions, filter by element type
  (snippets, plugins, modules…); optionally, click a
  source in the *Sources* panel to show only its extras. Sources are grouped into GitHub users/organizations,
  extra repositories (by owner) and JSON catalogs, and each group works as a filter too.
- **Uninstall**: a red button on installed extras lists the package elements found in the manager (also the disabled
  copies of updated plugins) and, optionally, the package files copied to the site. Templates still used by
  documents are not removed, TVs in use need an extra confirmation, folders are removed only if they are left
  empty. Optionally (checkbox, off by default) a backup copy is saved in `assets/cache/myextras/backup/` first.
- **README**: the details window can show the extra's README (from the GitHub repository, or from the `readme`
  field of a JSON catalog, or from the GitHub repository set as its `homepage`).
- **Same extra in more sources** (for example a fork): the card shows a small icon and the details window lists
  the other sources.
- **Safer installation** than the original: the server only downloads packages listed in the catalog and only
  copies the allowed folders to the site ([details](#security-differences-from-the-original)).
- **Client sites**: only the users you choose can install and uninstall; the others see the catalog read-only
  ([details](#client-sites-read-only-users)).
- **Coexists with Extras**: it uses its own folder, cache and GUID, so the original Store stays available.
- Interface and messages in **English, Italian, German, Spanish, French, Dutch, Russian and Ukrainian**, following
  the manager language (on Evolution 1.4 and 3.x). Other languages fall back to English.

## Installation

1. Upload the ZIP from the "Install from file" panel of the original Store, **or** copy
   `assets/modules/myextras/` to the site by hand and create a module with the code of
   `install/assets/modules/myextras.tpl` (everything after the docblock) and the properties listed in `@properties`.
2. Open the module → **Configuration** tab and set the sources.

## Configuration

| Parameter (Configuration tab) | Default | Description |
|---|---|---|
| Module title | MyExtras | Title shown in the module |
| Module icon | fa fa-github | Icon shown next to the module title: Font Awesome classes, e.g. `fa fa-heart` |
| GitHub users/organizations | Nicola1971 | GitHub users or organizations, comma separated |
| Required GitHub topic | evo-extra | Topic required on repositories. **Empty** = all repositories that have an `evo-extra.json` (slower: reads the manifest of every repository) |
| Extra repositories | | Additional repositories as `owner/repo` (included without topic filter; private ones too, with a token) |
| Show your private repositories | no | Also lists your **private** repositories that have the required topic (needs **GitHub token**; see below) |
| GitHub token | | Read-only GitHub token (optional). Raises the API limit from 60 to 5000 requests per hour and gives access to private repositories |
| Offer the default branch when there are no releases/tags | no | If a repository has no releases or tags, offers the ZIP of the default branch as version `dev-main` |
| JSON catalogs | | JSON catalogs: URL (`https://…/packages.json`) or path from the site root (`assets/files/packages.json`) |
| Catalog refresh on open | background | How the catalog is refreshed when the module opens: `background` = shows the cache immediately and, if it has expired, refreshes it in the background; `manual` = only with the "Refresh catalog" button; `auto` = waits for the refresh before showing the list |
| Favorite extras | | Favorite extras: `owner/repo` for GitHub or `id` for JSON catalog packages, comma separated (see *Favorites*) |
| GitHub topic that marks favorites | evo-extra-fav | GitHub topic that makes a repository a favorite |
| Catalog cache lifetime | 3600 | Seconds the catalog cache is valid (the "Refresh catalog" button ignores it) |
| Cache lifetime after errors | 300 | If the last refresh had errors, the cache is only valid for these seconds |
| Write installs to the system log | no | `yes` = successful installations are written to the Evo system log. Installation errors are always logged |
| Missing image | type | Image of the extras without one (or whose image cannot be loaded): `type` = default image of the element type (snippet, plugin, module…), `avatar` = avatar of the GitHub owner |
| Versions shown per package | 10 | Versions shown per package in the drop-down |
| Package folders copied to the site | assets | Package folders copied to the site root; subfolders are accepted too (see *Core patches and manager themes*) |
| Allow packages to install outside the allowed folders | no | `yes` = every folder of the package is copied to the site (e.g. `manager/`, `core/`), as the original Extras does: needed for core patches and manager themes. `install/`, hidden folders (`.github`…) and the files in the package root (README, LICENSE…) are never copied |
| Verify SSL certificates | yes | Verification of HTTPS certificates (see the WAMP note) |
| Allow install from ZIP file | yes | Shows the "Install from file" panel |
| Users who can install and uninstall | | Manager usernames, comma separated. Empty = everyone. The other users see the catalog read-only (see *Client sites*) |
| Users who can see private repositories | | Manager usernames, comma separated. Empty = everyone. The other users do not see the extras of private repositories, nor the Sources panel; independent of the previous parameter |
| New extras category (days since the latest release, 0: off) | 30 | The *New* category lists the extras whose latest version was released in the last N days. `0` = no *New* category |
| Default sort order | name | Initial order of the list: `name` (A-Z), `name_desc` (Z-A), `date` (date of the latest release, newest first) or `date_asc` (oldest first). The choice made with the selector is remembered by the browser |
| Sources panel | hidden | What the *Sources* panel shows: `hidden` = no panel (the *Refresh catalog* button is in the toolbar, the date of the last update in its tooltip), `list` = the configured sources, `filter` = the sources as a filter, grouped into GitHub users/organizations, extra repositories (by owner) and JSON catalogs. `filter` is useful mainly with JSON catalogs from different sites |

When sorting by date, the date and time of the latest version count: for GitHub the publication date and time of the release
(tags without a release have no date and go to the bottom), for JSON catalogs the `date` field. `YYYY-MM-DD` is
recommended, but `DD-MM-YYYY`, `DD/MM/YYYY`, `DD.MM.YYYY` (day before month, as in Evo date TVs), `YYYY/MM/DD`, with
or without time, Unix timestamps and English dates ("11 Dec 2026") are converted too; unrecognized dates count as
missing. If the `date` field also has a time (`2026-12-22 15:30`), releases of the same day are sorted by time too;
without a time they count as midnight. In the module, dates are shown in the format chosen in the Evo system configuration ("Date format").

## Preparing a GitHub repository

Structure (the same as standard Evo extras):

```
evo-extra.json                        ← optional, metadata for the store
assets/modules/myextras/…             ← copied to the site
install/assets/modules/myextras.tpl   ← read by the installer (docblock @name, @version, @properties…)
```

1. Add the topic `evo-extra` to the repository (or the one set in **Required GitHub topic**): *Topics* field in
   the repository's *About* settings.
2. Publish a **release** with tag `v1.2` or `1.2`. If a `.zip` is attached to the release, that one is used,
   otherwise the ZIP that GitHub generates for the tag. Without releases, tags are used.
3. Optional: `evo-extra.json` in the root of the default branch. This is the one of MyExtras, plus the optional
   fields `image` and `favorite` (example also in `assets/modules/myextras/examples/evo-extra.json`):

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

| Field | Meaning |
|---|---|
| `name` | Name shown in the store. If missing: the repository name |
| `type` | Element type: `snippet`, `chunk`, `plugin`, `module`, `template`, `tv`, or `bundle` for a package with several element types (`package`, used up to 1.6.0, is still accepted). If missing (or there is no manifest), MyExtras reads the `.tpl` files in `install/assets/…` of the default branch: the element named like the repository gives type, name and installed version (e.g. FormLister, a snippet plus a helper plugin, is a snippet); if there is none, elements of one type give that type, and elements of different types make a `bundle` whose main element is chosen in the order module > plugin > snippet > template > chunk > tv. Without `.tpl` files the extra is listed as **Other**. All types use the fast installation; the installer with options is available from the details window (see *Install with options*). Case and plural are ignored (`Plugins` = `plugin`); any other value (e.g. `Widgets`) makes the extra **Other** and, if it has no `category`, is used as its category |
| `name_in_evo` | Exact name of the element in the manager, used to detect whether the extra is installed, which version, and whether there is an update. If missing: `name`. `name_in_modx`, the name used by the original Store, is accepted too |
| `category` | Usage category, free text: the group the extra appears in, in the categories column. For example the Extras categories: *Widgets*, *Resources*, *Users*, *Commerce*, *Gallery*, *Manager*, *Core*… If missing, the extra goes to the **Uncategorized** category (the element type has its own filter) |
| `description` | Short description. If missing: the repository description on GitHub |
| `author` | Author. If missing: the repository owner |
| `image` | Optional thumbnail: absolute URL or path in the repository (see *Extra image*). Without an image the card shows the default image of the element type, or the owner's GitHub avatar (see *Missing image*) |
| `favorite` | `true` to mark the extra as a favorite on every site that uses the repository. `false`, `"false"`, `"no"`, `"off"`, `"0"` and `""` mean no |
| `featured` | `true` to show the extra in the **Featured** category, on every site that uses the repository (same yes/no values as `favorite`) |
| `hidden` | `true` to exclude the repository from the store |
| `asset` | Name (or pattern, e.g. `*-install.zip`) of the asset to use when a release has more than one |
| `version` | Version shown when the default branch is used (repository without releases or tags) |
| `element_type` | Only for `bundle`, and unrelated to categories: the **element type** (`snippet`, `chunk`, `plugin`, `module`, `template` or `tv`) whose name is in `name_in_evo`, so that the module can detect the installed version. Example: a package with a main snippet plus chunks and TVs → `"type": "bundle"`, `"element_type": "snippet"`, `"name_in_evo": "SnippetName"` |

### Extra image

The image is optional. If you use one, put it in the extra's folder inside `assets/`, for example
`assets/modules/extraname/thumb.webp`, `assets/snippets/extraname/thumb.webp` or
`assets/plugins/extraname/thumb.webp`, and set that path in `image`.

- The relative path is turned into the `raw.githubusercontent.com` address of the default branch, so the image
  must be on the default branch.
- It is installed together with the extra but stays in its folder: no new folder in the site root, with MyExtras
  as with the original Store. The original Store, on the other hand, copies folders such as `docs/` to the site
  root: that is why it is better not to keep the image there.
- Formats: those supported by the browser (PNG, JPG, GIF, WebP, AVIF). WebP is the lightest. Use the same
  aspect ratio for all extras (for example 600×300 px) and stay under 50–80 KB.
- **Private repositories**: the browser cannot read the image from `raw` without a token, so set a public
  absolute URL, for example an image on your website.

The installed version is read, as in the original Store, from the `<strong>x.y</strong>` at the beginning of the
element's description (the installer writes it from the `@version` of the `.tpl`). Versions are compared with
`version_compare` (so 1.10 > 1.9).

## Favorites

Meant for the extras you install in almost every project. An extra is a favorite if:

- it is listed in **Favorite extras**: `owner/repo` for a GitHub repository (other developers' too: if it is not
  already in the catalog it is added automatically, as if it were in **Extra repositories**) or the `id` of a JSON
  catalog package;
- the repository has the topic set in **GitHub topic that marks favorites** (default `evo-extra-fav`)
  or its `evo-extra.json` contains `"favorite": true`;
- in a JSON catalog, the package has `"favorite": true`.

Favorites appear in the **Favorites** category and have a ★ on their card. The **Install missing favorites**
button shows the list, asks for confirmation and installs the favorites that are not installed yet, one after
the other, at the latest version, showing the result of each.

On a new site, just copy the **Favorite extras** line into the module configuration.

Favorites are chosen by whoever uses the module. **Featured** extras, on the other hand, are chosen by whoever
publishes the catalog or the repository (`"featured": true`) and are the same for everyone using that source: a
showcase for new or particularly interesting extras, with its own category and a blue badge on the card.

## Install with options

Every extra is installed with the fast installer, which installs all the elements of the package. To see what a
package contains and choose which elements to install (useful with bundles, for example a template with many
chunks, TVs, plugins and modules), open the details window and click **Install with options**: the installer with
options of the original Extras opens.

It is also useful when updating: you can leave out the elements you have customized, for example chunks you
have modified, so that the update does not overwrite them. The choice only applies to the manager elements
(snippets, chunks, templates, TVs, plugins, modules): the package files in `assets/` are always copied, so make a
copy of any customized file there before updating.

## GitHub rate limit and token

Without a token, GitHub allows **60 API requests per hour** per IP address. Each catalog refresh uses 1 for the
list of repositories plus 1–2 per repository (releases, and tags when there are no releases): with 20–30
repositories the limit runs out in one or two refreshes. Repositories without `type` in the manifest use one more
request to read the list of files, only the first time and after new commits. `evo-extra.json` manifests, `.tpl`
files and downloads of public ZIP files do not count toward the limit.

When GitHub reports the limit, the module stops calling the API immediately, shows the cached catalog and says
in how many minutes it will try again; until then "Refresh catalog" also uses the cache.

With a token the limit goes up to **5000 requests per hour**. To create one:

1. GitHub → profile picture → **Settings** → **Developer settings** → **Personal access tokens** →
   **Fine-grained tokens** → **Generate new token**.
2. Name (e.g. "MyExtras"), expiration of your choice, **Repository access: Public repositories (read-only)**.
   No other permission is needed. For private repositories choose *Only select repositories* instead and grant
   **Contents: Read-only**.
3. Copy the token (it starts with `github_pat_`) into the module's **GitHub token** parameter.

### Private repositories

The token must be able to read the private repositories: in **Repository access** choose
*Only select repositories* (recommended: only those to show in the store) or *All repositories*, and in
**Repository permissions** set **Contents: Read-only**. A token created with *Public repositories (read-only)*
does not see private repositories, and GitHub answers 404 as if they did not exist.

Then you can:
- enable **Show your private repositories**: MyExtras adds your private repositories that have the required
  topic (if **GitHub users/organizations** is set, only those of these accounts);
- or list them one by one in **Extra repositories** (`owner/repo`), with no topic needed.

The token is stored in plain text in the module configuration (database): limit its access to the repositories
you need and use different tokens for different sites, so you can revoke one without touching the others.

## JSON catalog on a website

Full example in `assets/modules/myextras/examples/packages.json`. The file contains a `packages` list; for each
package:

| Field | Meaning |
|---|---|
| `id` | **Required.** Unique identifier in the catalog; it is also the value to use in **Favorite extras** |
| `title` | Name shown in the store. If missing: `id` |
| `type`, `name_in_evo`, `element_type`, `category`, `description`, `author`, `image`, `favorite`, `featured` | As in the `evo-extra.json` manifest (see above). Here `image` must be an absolute URL |
| `homepage` | Link shown in the extra's details (repository or project page) |
| `readme` | Optional: URL of a Markdown file shown by the *README* button. Relative links and images are resolved from the file's folder |
| `versions` | **Required.** List of versions, newest first: `version` (required; a leading `v` is ignored, `v1.2` = `1.2`), `file` (required, URL of the ZIP), `date` (used when sorting by date; formats: see *Configuration*), `sha256` (optional: if set, the downloaded ZIP is verified) |

In remote catalogs `file` can be relative to the catalog URL; in local catalogs it must be an absolute URL. Versions whose `file`
has no domain or no path (e.g. `""` or `"https://"`, typical of an empty field) are ignored, and so are `image` and
`homepage` values without a path (e.g. just the site address): the card then shows no image / no link.

## Dashboard widget

The widget that lists the extras to update on the manager dashboard is a separate package,
**[DashboardMyExtras](https://github.com/Nicola1971/DashboardMyExtras)** (requires MyExtras 1.7.1 or later): install it
from MyExtras like any other extra. Widget and module have their own versions, so one can be updated without the other.

In MyExtras 1.7.0 the widget was included in the module package (plugin *MyExtrasWidget*). From 1.7.1 that plugin shows
nothing: after installing DashboardMyExtras you can delete it.

For widget developers, the module offers a small data interface (no HTML, no network requests: it reads the cached
catalog):

```php
define('MYX_WIDGET', true);
require_once MODX_BASE_PATH . 'assets/modules/myextras/core.php';
$mod = MyExtras::findModule($modx);   // null: module missing, disabled or not allowed for this user
$p   = $modx->parseProperties($mod['properties'], $mod['guid'], 'module');
$myx = new MyExtras($modx, is_array($p) ? $p : array());
$d   = $myx->dashboardData();         // null: the user cannot install and uninstall
```

`$d` holds `api` (interface version, now `1`), `updated` (catalog timestamp, `0` = no catalog yet), `when` (translated
"Catalog updated: …"), `can_check` (the catalog may be refreshed in the background) and `updates`: one entry per extra
with `id`, `title`, `type`, `type_label`, `installed`, `version`, `date`, `date_display`. A POST to
`$myx->moduleUrl($mod['id']) . '&action=widget'` refreshes the catalog if it has expired and answers with the same data
as JSON (plus `result`). `$myx->text($key)` returns the module's translated strings.

## Client sites (read-only users)

To leave MyExtras on a client's site, for the updates of your extras, without letting the client install or
uninstall anything, set **Users who can install and uninstall** to your manager username (or several, comma
separated). The other users see the catalog read-only: no Install, Update, Reinstall, Uninstall, *Install with
options*, *Install missing favorites* or *Install from file*; they still see which extras are installed and which
updates are available. The check is done on the server for every action, not only by hiding the buttons.

Separately, **Users who can see private repositories** hides the extras of private repositories (and the Sources
panel, which lists the repositories) from everyone else. The two parameters are independent: for example a client
can install and update your public extras without seeing the private ones, or see everything read-only.

This only protects the module if the client's role cannot edit modules: in the Evo role settings, leave *Run
module* and remove *Edit module*, otherwise the client can change the configuration (and read the GitHub token).
To restrict the extras that can be installed, also set only your own sources (your GitHub user, your JSON catalog).

On Evolution 3.5 you can also choose which roles can run MyExtras (role → *Modules* tab): Evo decides who opens the
module, these parameters decide what each user can do inside it.

## Security (differences from the original)

- The browser only sends **package id and version**: the ZIP URL is taken from the catalog on the server.
  The original Store downloaded any URL passed in `?file=`.
- Anti-CSRF token on installation, upload and catalog refresh.
- Downloads with SSL verification and checks on the HTTP status code and the ZIP signature (a 404 or an error
  page is never installed), optional SHA-256.
- "Zip slip" protection (paths with `..` or absolute paths are rejected).
- Only the folders in **Package folders copied to the site** are copied to the site: `.github/`, `docs/`,
  `src/`… stay out, unless **Allow packages to install outside the allowed folders** is on.
- The GitHub token is only sent to `api.github.com` and `raw.githubusercontent.com`.
- Every installation and uninstallation is recorded in the system event log (errors always, successful operations only if *Write installs to the system log* is on).

Installing an extra still means running PHP code on the site: only add sources you trust.
The token is stored in plain text in the module properties: use a read-only *fine-grained* token.

## WAMP / XAMPP note

If an SSL certificate error appears, PHP cannot find the CA certificates: download `cacert.pem`
(https://curl.se/docs/caextract.html) and set `curl.cainfo` and `openssl.cafile` to its path in `php.ini`.
Disabling **Verify SSL certificates** works but is not recommended.

## Core patches and manager themes

By default MyExtras only copies to the site the folders listed in **Package folders copied to the site**
(`assets`). A core patch (`manager/includes/…`) or a manager theme (`manager/media/style/theme-name/…`) also
needs other folders: set **Allow packages to install outside the allowed folders** to `yes` and MyExtras copies
every folder of the package, as the original Extras does. Files are overwritten without asking: make a backup of
the site before installing a core patch.

The package keeps the structure of the site in the ZIP (`manager/…`, `assets/…`). A package without elements to
install in the manager (no `install/` folder) does not open the window with the installation options: MyExtras
copies the files and shows the result.

## Evolution 3.x

On Evolution 3.x MyExtras installs **legacy extras**, the same as on 1.4: packages with the `install/assets/…`
structure (snippets, plugins, modules, chunks, templates and TVs) and their files in `assets/`. It uses the 1.4
installer through the legacy `$modx->db` API, which Evo 3 keeps, and sends the Evo 3 manager CSRF token
(`_token`) with every request.

Evo 3 packages based on Composer (`composer.json`, `core/custom/packages`, service providers, migrations) are
not supported: install them as Evo 3 expects. Adding `core` to **Package folders copied to the site** would only
copy their files, without the Composer part and the registration they need.
