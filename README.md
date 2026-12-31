# MyExtras

**Extras manager for Evolution CMS 1.4.x and 3.x (legacy extras)**

MyExtras is a fork of the Evolution CMS **Extras** module (Store) by Bumkaka & Dmi3yy, made for developers who often
install their own extras, or extras that are not in the official catalog. Instead of the `extras` server, it reads
packages directly from **GitHub repositories**, yours or other developers', and from **JSON catalogs** published on a
website, and installs them with the same installer as Extras. On Evolution 3.x it installs legacy extras only.

[MakeExtras](https://github.com/Nicola1971/MakeExtras) creates the extras, [MyRepo](https://github.com/Nicola1971/MyRepo)
publishes them, MyExtras installs them.

**more info and instructions:** https://www.tattoocms.it/extras/modules/myextras.html

## Main features

- **Your GitHub repositories**: the repositories of one or more users or organizations, filtered by topic, with versions
  taken from releases and tags. An optional manifest (`evo-extra.json`) sets type, name, category and image.
- **Other developers' repositories**, listed as `owner/repo`, and **private repositories** with a read-only token
  (optionally only the private ones, with the public extras in a JSON catalog).
- **JSON catalogs** on a website or in a file on the site, with optional SHA-256 verification of the ZIP files.
- **Favorites**, with their own category and one-click installation of the missing ones.
- **Featured** and **New** categories, and **Updates**: installed extras with a newer release, compared by release date.
- **Install with options**: the installer of the original Extras, to choose the elements of a package.
- **Uninstall**, with an optional backup copy.
- **README** and **release notes** of the latest version in the details window, useful before an update.
- **Fast catalog**: opens from the cache, refreshes in the background, respects the GitHub API limits.
- **Search, sorting and filters** by name, release date, element type and source.
- **Client sites**: only the users you choose can install and uninstall; the others see the catalog read-only.
- **Safer installation**: only packages listed in the catalog. Documentation and test folders of the packages are not copied.
  When you give a client access to the module, set *Allow packages to install outside the allowed folders* to
  **no**: only `assets/` is copied, and MyExtras lists the other folders of a package, e.g. `manager/`, before installing it.
- **Dashboard widget**: separate package, [DashboardMyExtras](https://www.tattoocms.it/extras/dashboard-widgets/dashboardmyextras.html).
- **Coexists with Extras**: own folder, cache and GUID.
- Interface in English, Italian, German, Spanish, French, Dutch, Russian and Ukrainian.

## History

The idea started in 2016 with [MyGitX](https://github.com/Nicola1971/MyGitX), a small MODX Evolution module to list your
GitHub repositories and download them, first to your computer and then into the site with the old PackageManager
(later replaced by Extras).
