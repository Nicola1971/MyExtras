<?php
/* MyExtras — English */
$_Lang['store_name'] = 'MyExtras';
$_Lang['category'] = 'Categories';
$_Lang['all'] = 'All';
$_Lang['updates_available'] = 'Updates available';
$_Lang['type_snippet'] = 'Snippets';
$_Lang['type_plugin'] = 'Plugins';
$_Lang['type_module'] = 'Modules';
$_Lang['type_package'] = 'Packages';

$_Lang['install'] = 'Install';
$_Lang['reinstall'] = 'Reinstall';
$_Lang['update'] = 'Update';
$_Lang['installed'] = 'installed';
$_Lang['installed2'] = 'Installed';
$_Lang['alert_overwrite'] = 'Installing this extra will overwrite the existing one. Continue?';
$_Lang['more'] = 'more';
$_Lang['version'] = 'Version';
$_Lang['date'] = 'Released';
$_Lang['author'] = 'Author';
$_Lang['downloads'] = 'Downloads';
$_Lang['homepage'] = 'Repository / home page';
$_Lang['search'] = 'Search';
$_Lang['sort'] = 'Sort';
$_Lang['sort_name'] = 'Name';
$_Lang['sort_date'] = 'Release date (newest)';
$_Lang['no_packages'] = 'No packages in this category.';
$_Lang['loading'] = 'Loading catalog…';
$_Lang['install_error'] = 'Installation failed';
$_Lang['install_ok'] = 'installed';
$_Lang['refresh'] = 'Refresh catalog';
$_Lang['catalog_updated'] = 'Catalog updated';
$_Lang['from_cache'] = 'from cache';
$_Lang['sources'] = 'Sources';
$_Lang['no_sources'] = 'No source configured (module Configuration tab)';

$_Lang['install_file'] = 'Install from file';
$_Lang['choose_file_msg'] = 'Choose a ZIP package to upload and install';
$_Lang['install_file_btn'] = 'Install';
$_Lang['install_file_success'] = 'Installation successful';

$_Lang['error_token'] = 'Security token expired: reload the page.';
$_Lang['error_not_in_catalog'] = 'Package or version not found in the catalog. Refresh the catalog and try again.';
$_Lang['error_download'] = 'Download failed';
$_Lang['error_upload'] = 'Upload failed';
$_Lang['error_upload_disabled'] = 'Installing from file is disabled.';

// server-side messages
$_Lang['err_invalid_json'] = 'Invalid JSON from %s';
$_Lang['err_write'] = 'Cannot write %s';
$_Lang['err_not_zip'] = 'The downloaded file is not a valid ZIP (%s)';
$_Lang['err_rate_limit'] = 'GitHub API rate limit reached:';
$_Lang['err_rate_retry_1'] = 'retrying in %d minute.';
$_Lang['err_rate_retry_n'] = 'retrying in %d minutes.';
$_Lang['err_rate_no_token'] = 'Without a token the limit is 60 requests per hour: set a github_token in the module configuration.';
$_Lang['err_invalid_url'] = 'Invalid URL: %s';
$_Lang['err_no_transport'] = 'Neither cURL nor allow_url_fopen is available';
$_Lang['err_network'] = 'Network error: %s (%s)';
$_Lang['err_ssl_hint'] = 'on WAMP/XAMPP set curl.cainfo in php.ini (cacert.pem).';
$_Lang['err_http'] = 'HTTP %s from %s';
$_Lang['err_no_sources'] = 'No source configured: set github_users, github_repos or json_sources in the module configuration.';
$_Lang['err_mkdir'] = 'Cannot create folder %s';
$_Lang['err_checksum'] = 'SHA-256 checksum mismatch: the package was altered or the catalog is out of date.';
$_Lang['err_no_zip_ext'] = 'PHP zip extension not available';
$_Lang['err_zip_open'] = 'Cannot open the ZIP file';
$_Lang['err_zip_path'] = 'Path not allowed in the ZIP: %s';
$_Lang['err_zip_extract'] = 'ZIP extraction failed';
$_Lang['err_structure'] = 'Unrecognized package structure: assets/ and/or install/ folders are required';
$_Lang['err_dir_not_writable'] = 'Folder not writable: %s';
$_Lang['err_copy'] = 'Copy failed: %s';
$_Lang['err_catalog'] = 'Catalog %s: %s';
$_Lang['err_catalog_local'] = 'Local catalog not found: %s';
$_Lang['err_catalog_format'] = 'invalid JSON or missing "packages"';
$_Lang['err_catalog_item'] = 'package #%s has no id or versions, skipped';
