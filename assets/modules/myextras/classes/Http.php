<?php
/**
 * MyExtrasHttp — client HTTP minimale (cURL con fallback su stream PHP).
 *
 * - User-Agent sempre impostato (l'API GitHub rifiuta le richieste senza UA)
 * - verifica SSL attiva per default
 * - controllo del codice HTTP: un 404 non viene mai salvato come ZIP
 * - il token GitHub viene inviato solo agli host GitHub
 */
class MyExtrasHttp
{
    const UA = 'EvoMyExtras/1.0 (+https://github.com/evocms-community/evolution)';

    public $lastError = '';
    public $lastCode = 0;
    public $lastHeaders = array();
    /** Timestamp fino a cui l'API GitHub non va più interrogata (limite raggiunto) */
    public $limitedUntil = 0;

    private $token;
    private $sslVerify;
    private $timeout;

    public function __construct($token = '', $sslVerify = true, $timeout = 20)
    {
        $this->token = trim((string)$token);
        $this->sslVerify = (bool)$sslVerify;
        $this->timeout = (int)$timeout;
    }

    public function hasToken()
    {
        return $this->token !== '';
    }

    /** GET che restituisce il corpo (string) se 2xx, altrimenti null. */
    public function get($url, $accept = 'application/json')
    {
        $res = $this->request($url, $accept, null);
        return $res === false ? null : $res;
    }

    /** GET + json_decode; null se errore o JSON non valido. */
    public function getJson($url, $accept = 'application/vnd.github+json')
    {
        $body = $this->get($url, $accept);
        if ($body === null) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            $this->lastError = MyExtrasLang::t('err_invalid_json', $url);
            return null;
        }
        return $data;
    }

    /** Scarica un file in $dest. Verifica codice HTTP e firma ZIP. */
    public function downloadZip($url, $dest, $accept = 'application/octet-stream')
    {
        $fh = @fopen($dest, 'wb');
        if (!$fh) {
            $this->lastError = MyExtrasLang::t('err_write', $dest);
            return false;
        }
        $ok = $this->request($url, $accept, $fh);
        fclose($fh);
        if ($ok === false) {
            @unlink($dest);
            return false;
        }
        $sig = (string)@file_get_contents($dest, false, null, 0, 4);
        if ($sig !== "PK\x03\x04") {
            @unlink($dest);
            $this->lastError = MyExtrasLang::t('err_not_zip', $url);
            return false;
        }
        return true;
    }

    /** Messaggio leggibile per l'ultimo errore, con il caso "rate limit" di GitHub. */
    public function describeError()
    {
        return $this->lastError;
    }

    /** Host dell'API GitHub soggetti al limite di richieste (modificabile solo per test) */
    public static $apiHosts = array('api.github.com');

    private function isApiUrl($url)
    {
        return in_array(strtolower((string)parse_url($url, PHP_URL_HOST)), self::$apiHosts, true);
    }

    public function isLimited()
    {
        return $this->limitedUntil > time();
    }

    /** Messaggio per il limite API; l'attesa è relativa, così non dipende dal fuso orario di PHP. */
    public function limitMessage()
    {
        $min = max(1, (int)ceil(($this->limitedUntil - time()) / 60));
        return MyExtrasLang::t('err_rate_limit') . ' '
            . MyExtrasLang::t($min == 1 ? 'err_rate_retry_1' : 'err_rate_retry_n', $min)
            . ($this->hasToken() ? '' : ' ' . MyExtrasLang::t('err_rate_no_token'));
    }

    /** Dopo una risposta: riconosce il limite primario (x-ratelimit-remaining: 0) e quello secondario (retry-after). */
    private function detectLimit($url)
    {
        if (!$this->isApiUrl($url)) {
            return;
        }
        if ($this->lastCode != 403 && $this->lastCode != 429) {
            return;
        }
        $h = $this->lastHeaders;
        if (isset($h['retry-after']) && (int)$h['retry-after'] > 0) {
            $this->limitedUntil = time() + (int)$h['retry-after'];
        } elseif (isset($h['x-ratelimit-remaining']) && $h['x-ratelimit-remaining'] === '0') {
            $reset = isset($h['x-ratelimit-reset']) ? (int)$h['x-ratelimit-reset'] : 0;
            $this->limitedUntil = $reset > time() ? $reset : time() + 60;
        } else {
            return;
        }
        $this->lastError = $this->limitMessage();
    }

    // ------------------------------------------------------------------

    private function headersFor($url, $accept)
    {
        $h = array('Accept: ' . $accept);
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($this->token !== '' && in_array($host, array_merge(self::$apiHosts, array('raw.githubusercontent.com')), true)) {
            $h[] = 'Authorization: Bearer ' . $this->token;
        }
        if (in_array($host, self::$apiHosts, true)) {
            $h[] = 'X-GitHub-Api-Version: 2022-11-28';
        }
        return $h;
    }

    /**
     * @param resource|null $sink se presente, il corpo viene scritto lì
     * @return string|bool corpo (o true se $sink) in caso di 2xx, false altrimenti
     */
    private function request($url, $accept, $sink)
    {
        $this->lastError = '';
        $this->lastCode = 0;
        $this->lastHeaders = array();

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'https' && $scheme !== 'http') {
            $this->lastError = MyExtrasLang::t('err_invalid_url', $url);
            return false;
        }
        // limite API raggiunto: nessuna richiesta all'API finché non si azzera
        if ($this->isLimited() && $this->isApiUrl($url)) {
            $this->lastCode = 429;
            $this->lastError = $this->limitMessage();
            return false;
        }

        if (function_exists('curl_init')) {
            return $this->requestCurl($url, $accept, $sink);
        }
        if (ini_get('allow_url_fopen')) {
            return $this->requestStream($url, $accept, $sink);
        }
        $this->lastError = MyExtrasLang::t('err_no_transport');
        return false;
    }

    private function requestCurl($url, $accept, $sink)
    {
        $ch = curl_init($url);
        $headers = array();
        $opts = array(
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_HTTPHEADER     => $this->headersFor($url, $accept),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $sink ? 120 : $this->timeout,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
        );
        // Solo http/https, anche nei redirect
        if (defined('CURLOPT_PROTOCOLS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($sink) {
            $opts[CURLOPT_FILE] = $sink;
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $this->lastCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->lastHeaders = $headers;
        if ($body === false) {
            $this->lastError = MyExtrasLang::t('err_network', curl_error($ch), $url);
            if ($this->sslVerify && stripos($this->lastError, 'certificate') !== false || stripos($this->lastError, 'SSL') !== false) {
                $this->lastError .= ' — ' . MyExtrasLang::t('err_ssl_hint');
            }
            curl_close($ch);
            return false;
        }
        curl_close($ch);
        if ($this->lastCode < 200 || $this->lastCode >= 300) {
            $this->lastError = MyExtrasLang::t('err_http', $this->lastCode, $url);
            $this->detectLimit($url);
            return false;
        }
        return $sink ? true : (string)$body;
    }

    private function requestStream($url, $accept, $sink)
    {
        $ctx = stream_context_create(array(
            'http' => array(
                'method'          => 'GET',
                'header'          => implode("\r\n", $this->headersFor($url, $accept)),
                'user_agent'      => self::UA,
                'follow_location' => 1,
                'max_redirects'   => 5,
                'timeout'         => $sink ? 120 : $this->timeout,
                'ignore_errors'   => true,
            ),
            'ssl' => array(
                'verify_peer'      => $this->sslVerify,
                'verify_peer_name' => $this->sslVerify,
            ),
        ));
        $in = @fopen($url, 'rb', false, $ctx);
        if (!$in) {
            $err = error_get_last();
            $this->lastError = MyExtrasLang::t('err_network', $err ? $err['message'] : '?', $url);
            return false;
        }
        $meta = stream_get_meta_data($in);
        $raw = isset($meta['wrapper_data']) ? (array)$meta['wrapper_data'] : array();
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $this->lastCode = (int)$m[1];   // l'ultima riga di stato vince (dopo i redirect)
                $this->lastHeaders = array();
            } elseif (($p = strpos($line, ':')) !== false) {
                $this->lastHeaders[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
            }
        }
        if ($this->lastCode < 200 || $this->lastCode >= 300) {
            fclose($in);
            $this->lastError = MyExtrasLang::t('err_http', $this->lastCode, $url);
            $this->detectLimit($url);
            return false;
        }
        if ($sink) {
            stream_copy_to_stream($in, $sink);
            fclose($in);
            return true;
        }
        $body = stream_get_contents($in);
        fclose($in);
        return (string)$body;
    }
}
