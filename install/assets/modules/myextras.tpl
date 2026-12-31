//<?php
/**
 * MyExtras
 *
 * Extras manager for GitHub repositories and JSON catalogs
 *
 * @category    module
 * @version     1.7.8
 * @author      Author: Nicola Lambathakis http://www.tattoocms.it/
 * @icon        fa fa-github
 * @internal    @properties &store_name=Module title;string;MyExtras &module_icon=Module icon (Font Awesome classes);string;fa fa-github &github_users=GitHub users/organizations (comma separated);string; &github_topic=Required GitHub topic (empty: repos with evo-extra.json);string;evo-extra &github_repos=Extra repositories (owner/repo, comma separated);string; &github_token=GitHub token (optional, read-only);string; &show_private=Show your private repositories (requires token, only: private ones only, public ones from JSON catalogs);list;yes,no,only;no &favorites=Favorite extras (owner/repo or JSON package id, comma separated);string; &favorite_topic=GitHub topic that marks favorites;string;evo-extra-fav &include_branches=Offer the default branch when there are no releases/tags;list;yes,no;no &json_sources=JSON catalogs (URL or path from site root, comma separated);string;https://www.tattoocms.it/extraspackages.json &auto_refresh=Catalog refresh on open (background: show cache and update in background, manual: only with the Refresh button, auto: wait for the update);list;background,manual,auto;background &cache_ttl=Catalog cache lifetime (seconds);string;3600 &install_log=Write installs to the system log (errors are always logged);list;yes,no;no &error_ttl=Cache lifetime after errors (seconds);string;300 &missing_image=Missing image (type: default image for the element type, avatar: GitHub owner avatar);list;type,avatar;type &max_versions=Versions shown per package;string;10 &copy_dirs=Package folders copied to the site;string;assets &copy_all=Allow packages to install outside the allowed folders (yes: copies every package folder, e.g. manager/, as the original Extras does, no: MyExtras warns when a package has other folders);list;yes,no;yes &ssl_verify=Verify SSL certificates;list;yes,no;yes &admin_users=Users who can install and uninstall (manager usernames, comma separated, empty: everyone);string; &private_users=Users who can see private repositories (manager usernames, comma separated, empty: everyone);string; &allow_upload=Allow install from ZIP file;list;yes,no;yes &sort_default=Default sort order (name: A-Z, name_desc: Z-A, date: newest first, date_asc: oldest first);list;name,name_desc,date,date_asc;name &new_days=New extras category (days since the latest release, 0: off);string;30 &sources_display=Sources panel (hidden: no panel, list: configured sources, filter: sources as a filter);list;hidden,list,filter;hidden
 * @internal    @guid myextras7b3e2f91c0d84a5e
 * @internal    @shareparams 0
 * @internal    @dependencies requires files located at /assets/modules/myextras/
 * @internal    @modx_category Manager and Admin
 * @internal    @installset base
 * @lastupdate  31/12/2026
 * @documentation https://github.com/Nicola1971/MyExtras/
 * @reportissues https://github.com/Nicola1971/MyExtras/issues
 */

include_once(MODX_BASE_PATH . 'assets/modules/myextras/core.php');
