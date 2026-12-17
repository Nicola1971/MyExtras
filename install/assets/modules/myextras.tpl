//<?php
/**
 * MyExtras
 *
 * Extras manager for GitHub repositories and JSON catalogs (fork of the Extras module)
 *
 * @category    module
 * @version     1.6.0
 * @internal    @properties &store_name=Module title;string;MyExtras &module_icon=Module icon (Font Awesome classes);string;fa fa-github &github_users=GitHub users/organizations (comma separated);string;Nicola1971 &github_topic=Required GitHub topic (empty = repos with evo-extra.json);string;evo-extra &github_repos=Extra repositories (owner/repo, comma separated);string; &github_token=GitHub token (optional, read-only);string; &show_private=Show your private repositories (requires token);list;0,1;0 &favorites=Favorite extras (owner/repo or JSON package id, comma separated);string; &favorite_topic=GitHub topic that marks favorites;string;evo-extra-fav &include_branches=Offer the default branch when there are no releases/tags;list;0,1;0 &json_sources=JSON catalogs (URL or path from site root, comma separated);string; &auto_refresh=Catalog refresh on open (background = show cache and update in background, manual = only with the Refresh button, auto = wait for the update);list;background,manual,auto;background &cache_ttl=Catalog cache lifetime (seconds);string;3600 &install_log=Write installs to the system log (errors are always logged);list;1,0;1 &error_ttl=Cache lifetime after errors (seconds);string;300 &missing_image=Missing image (type = default image for the element type, avatar = GitHub owner avatar);list;type,avatar;type &max_versions=Versions shown per package;string;10 &copy_dirs=Package folders copied to the site;string;assets &copy_all=Allow packages to install outside the allowed folders (copies every package folder, e.g. manager/, as the original Extras does);list;1,0;0 &ssl_verify=Verify SSL certificates;list;1,0;1 &allow_upload=Allow install from ZIP file;list;1,0;1 &sort_default=Default sort order (name = A-Z, name_desc = Z-A, date = newest first, date_asc = oldest first);list;name,name_desc,date,date_asc;name &new_days=New extras category (days since the latest release, 0 = off);string;30 &sources_display=Sources panel (hidden = no panel, list = configured sources, filter = sources as a filter);list;hidden,list,filter;hidden
 * @internal    @guid myextras7b3e2f91c0d84a5e
 * @internal    @shareparams 0
 * @internal    @dependencies requires files located at /assets/modules/myextras/
 * @internal    @modx_category Manager and Admin
 * @internal    @installset base
 * @lastupdate  10/12/2026
 */

include_once(MODX_BASE_PATH . 'assets/modules/myextras/core.php');
