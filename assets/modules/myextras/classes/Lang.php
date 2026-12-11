<?php
/**
 * MyExtrasLang — stringhe tradotte per i messaggi generati sul server.
 * Le stringhe arrivano dai file lang/*.php (caricati da MyExtras::loadLang()).
 *
 * Modalità "deferred": durante l'aggiornamento del catalogo i messaggi finiscono nella cache, che è
 * condivisa da tutti gli amministratori. In quella fase t() non traduce ma restituisce un segnaposto
 * (chiave + parametri); render() lo traduce al momento di mostrarlo, nella lingua di chi guarda.
 */
class MyExtrasLang
{
    const OPEN = "\xE2\x9F\xA6";  // ⟦
    const CLOSE = "\xE2\x9F\xA7"; // ⟧

    public static $s = array();
    public static $deferred = false;

    /** t('key', arg1, arg2…) → sprintf sulla stringa tradotta (o sulla chiave, se manca). */
    public static function t($key)
    {
        $args = func_get_args();
        array_shift($args);
        if (self::$deferred) {
            // json_encode escapa i caratteri non ASCII: i segnaposto annidati nei parametri non contengono ⟦ ⟧ "nudi"
            return self::OPEN . json_encode(array($key, $args)) . self::CLOSE;
        }
        return self::format($key, $args);
    }

    /** Traduce gli eventuali segnaposto presenti in una stringa (anche annidati nei parametri). */
    public static function render($str)
    {
        if (!is_string($str) || strpos($str, self::OPEN) === false) {
            return $str;
        }
        $re = '/' . preg_quote(self::OPEN, '/') . '(.*?)' . preg_quote(self::CLOSE, '/') . '/su';
        return preg_replace_callback($re, function ($m) {
            $d = json_decode($m[1], true);
            if (!is_array($d) || !isset($d[0])) {
                return $m[0];
            }
            return MyExtrasLang::format((string)$d[0], isset($d[1]) ? (array)$d[1] : array());
        }, $str);
    }

    public static function format($key, array $args)
    {
        $f = isset(self::$s[$key]) ? self::$s[$key] : $key;
        foreach ($args as $i => $a) {
            $args[$i] = self::render($a);
        }
        return $args ? vsprintf($f, $args) : $f;
    }
}
