<?php
/**
 * MyExtrasLang — stringhe tradotte per i messaggi generati sul server.
 * Le stringhe arrivano dai file lang/*.php (caricati da MyExtras::loadLang()).
 */
class MyExtrasLang
{
    public static $s = array();

    /** t('key', arg1, arg2…) → sprintf sulla stringa tradotta (o sulla chiave, se manca). */
    public static function t($key)
    {
        $f = isset(self::$s[$key]) ? self::$s[$key] : $key;
        $args = func_get_args();
        array_shift($args);
        return $args ? vsprintf($f, $args) : $f;
    }
}
