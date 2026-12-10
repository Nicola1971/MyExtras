<?php
/* MyExtras — Italiano */
$_Lang['store_name'] = 'MyExtras';
$_Lang['category'] = 'Categorie';
$_Lang['all'] = 'Tutti';
$_Lang['updates_available'] = 'Aggiornamenti disponibili';
$_Lang['type_snippet'] = 'Snippet';
$_Lang['type_plugin'] = 'Plugin';
$_Lang['type_module'] = 'Moduli';
$_Lang['type_package'] = 'Pacchetti';

$_Lang['install'] = 'Installa';
$_Lang['reinstall'] = 'Reinstalla';
$_Lang['update'] = 'Aggiorna';
$_Lang['installed'] = 'installato';
$_Lang['installed2'] = 'Installato';
$_Lang['alert_overwrite'] = "L'installazione sovrascriverà la versione presente. Continuare?";
$_Lang['more'] = 'dettagli';
$_Lang['version'] = 'Versione';
$_Lang['date'] = 'Rilasciato';
$_Lang['author'] = 'Autore';
$_Lang['downloads'] = 'Download';
$_Lang['homepage'] = 'Repository / sito';
$_Lang['search'] = 'Cerca';
$_Lang['sort'] = 'Ordina';
$_Lang['sort_name'] = 'Nome';
$_Lang['sort_date'] = 'Data release (più recenti)';
$_Lang['no_packages'] = 'Nessun pacchetto in questa categoria.';
$_Lang['loading'] = 'Caricamento del catalogo…';
$_Lang['install_error'] = 'Installazione non riuscita';
$_Lang['install_ok'] = 'installato';
$_Lang['refresh'] = 'Aggiorna catalogo';
$_Lang['catalog_updated'] = 'Catalogo aggiornato';
$_Lang['from_cache'] = 'dalla cache';
$_Lang['sources'] = 'Sorgenti';
$_Lang['no_sources'] = 'Nessuna sorgente configurata (scheda Configurazione del modulo)';

$_Lang['install_file'] = 'Installa da file';
$_Lang['choose_file_msg'] = 'Scegli un pacchetto ZIP da caricare e installare';
$_Lang['install_file_btn'] = 'Installa';
$_Lang['install_file_success'] = 'Installazione riuscita';

$_Lang['error_token'] = 'Token di sicurezza scaduto: ricarica la pagina.';
$_Lang['error_not_in_catalog'] = 'Pacchetto o versione non presenti nel catalogo. Aggiorna il catalogo e riprova.';
$_Lang['error_download'] = 'Download non riuscito';
$_Lang['error_upload'] = 'Caricamento non riuscito';
$_Lang['error_upload_disabled'] = "L'installazione da file è disattivata.";

// messaggi lato server
$_Lang['err_invalid_json'] = 'JSON non valido da %s';
$_Lang['err_write'] = 'Impossibile scrivere %s';
$_Lang['err_not_zip'] = 'Il file scaricato non è uno ZIP valido (%s)';
$_Lang['err_rate_limit'] = 'Limite di richieste API GitHub raggiunto:';
$_Lang['err_rate_retry_1'] = 'nuovo tentativo tra %d minuto.';
$_Lang['err_rate_retry_n'] = 'nuovo tentativo tra %d minuti.';
$_Lang['err_rate_no_token'] = "Senza token il limite è di 60 richieste l'ora: imposta un github_token nella configurazione del modulo.";
$_Lang['err_invalid_url'] = 'URL non valido: %s';
$_Lang['err_no_transport'] = 'Né cURL né allow_url_fopen sono disponibili';
$_Lang['err_network'] = 'Errore di rete: %s (%s)';
$_Lang['err_ssl_hint'] = 'su WAMP/XAMPP configura curl.cainfo in php.ini (cacert.pem).';
$_Lang['err_http'] = 'HTTP %s da %s';
$_Lang['err_no_sources'] = 'Nessuna sorgente configurata: imposta github_users, github_repos o json_sources nella configurazione del modulo.';
$_Lang['err_mkdir'] = 'Impossibile creare la cartella %s';
$_Lang['err_checksum'] = 'Checksum SHA-256 non corrispondente: il pacchetto è stato alterato o il catalogo non è aggiornato.';
$_Lang['err_no_zip_ext'] = 'Estensione PHP zip non disponibile';
$_Lang['err_zip_open'] = 'Impossibile aprire lo ZIP';
$_Lang['err_zip_path'] = 'Percorso non consentito nello ZIP: %s';
$_Lang['err_zip_extract'] = 'Estrazione dello ZIP non riuscita';
$_Lang['err_structure'] = 'Struttura del pacchetto non riconosciuta: servono le cartelle assets/ e/o install/';
$_Lang['err_dir_not_writable'] = 'Cartella non scrivibile: %s';
$_Lang['err_copy'] = 'Copia non riuscita: %s';
$_Lang['err_catalog'] = 'Catalogo %s: %s';
$_Lang['err_catalog_local'] = 'Catalogo locale non trovato: %s';
$_Lang['err_catalog_format'] = 'JSON non valido o senza "packages"';
$_Lang['err_catalog_item'] = 'pacchetto #%s senza id o versions, ignorato';
